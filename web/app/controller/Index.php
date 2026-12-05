<?php

namespace app\controller;

use app\BaseController;
use app\middleware\Auth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;
use app\service\StockService;

class Index extends BaseController
{
    protected $middleware = [Auth::class];
    
    public function index()
    {
        $userId = Session::get('user_id');
        $pageTitle = '总览';
        
        $latestAsset = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'desc')
            ->find();
        
        $latestNetValue = Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'desc')
            ->find();
        
        $holdings = Db::table('v_user_stock_summary')
            ->where('user_id', $userId)
            ->order('market_value', 'desc')
            ->limit(10)
            ->select()
            ->toArray();
        
        $assetTrend = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'desc')
            ->limit(30)
            ->select()
            ->toArray();
        $assetTrend = array_reverse($assetTrend);
        
        $allAssets = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'asc')
            ->select()
            ->toArray();
        
        $dailyProfitData = $this->calculateDailyProfit($allAssets);
        $monthlyProfitData = $this->calculateMonthlyProfitList($allAssets);
        
        $currentYearMonth = date('Y-m');
        $currentMonthProfit = 0;
        foreach ($monthlyProfitData as $monthData) {
            if ($monthData['year_month'] === $currentYearMonth) {
                $currentMonthProfit = $monthData['profit'];
                break;
            }
        }
        
        $currentWeekProfit = 0;
        $currentYear = (int)date('Y');
        $currentMonth = (int)date('n');
        $currentDay = (int)date('j');
        $currentDate = new \DateTime();
        $currentWeekOfMonth = $this->getWeekOfMonth($currentDate);
        
        foreach ($dailyProfitData as $monthData) {
            if ($monthData['year_month'] === $currentYearMonth) {
                if (isset($monthData['calendar'][$currentWeekOfMonth])) {
                    $currentWeekProfit = $monthData['calendar'][$currentWeekOfMonth]['week'] ?? 0;
                }
                break;
            }
        }
        
        $totalAsset = $latestAsset['total_asset'] ?? 0;
        $todayProfit = $latestAsset['daily_profit'] ?? 0;
        $todayRate = $latestAsset['daily_rate'] ?? 0;
        $netValue = $latestNetValue['net_value'] ?? 0;
        
        $currentUser = getCurrentUser();
        
        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'totalAsset' => $totalAsset,
            'todayProfit' => $todayProfit,
            'todayRate' => $todayRate,
            'weeklyProfit' => $currentWeekProfit,
            'monthlyProfit' => $currentMonthProfit,
            'netValue' => $netValue,
            'holdings' => $holdings,
            'assetTrend' => $assetTrend,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token')
        ]);
        
        return View::fetch('index/index');
    }

    public function getNetValueChart()
    {
        $userId = Session::get('user_id');
        $period = $this->request->get('period', '6m');

        // 获取所有交易日（从shanghai_index表获取，只有交易日才有记录）
        $tradingDays = Db::table('shanghai_index')
            ->order('index_date', 'asc')
            ->column('index_date');
        $tradingDaysSet = array_flip($tradingDays);

        $assets = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'asc')
            ->select()
            ->toArray();

        if (empty($assets)) {
            return json(['code' => 0, 'data' => ['dates' => [], 'net_values' => [], 'total_profits' => []]]);
        }

        $today = date('Y-m-d');
        switch ($period) {
            case '1m':
                $filterDate = date('Y-m-d', strtotime('-1 month', strtotime($today)));
                break;
            case '3m':
                $filterDate = date('Y-m-d', strtotime('-3 months', strtotime($today)));
                break;
            case '6m':
                $filterDate = date('Y-m-d', strtotime('-6 months', strtotime($today)));
                break;
            case '1y':
                $filterDate = date('Y-m-d', strtotime('-1 year', strtotime($today)));
                break;
            case 'all':
            default:
                $filterDate = null;
                break;
        }

        $filteredRecords = [];
        if ($filterDate) {
            foreach ($assets as $a) {
                // 只保留交易日且在时间范围内的数据
                if ($a['asset_date'] >= $filterDate && isset($tradingDaysSet[$a['asset_date']])) {
                    $filteredRecords[] = $a;
                }
            }
        } else {
            // 只保留交易日的数据
            foreach ($assets as $a) {
                if (isset($tradingDaysSet[$a['asset_date']])) {
                    $filteredRecords[] = $a;
                }
            }
        }

        if (empty($filteredRecords)) {
            // 如果过滤后为空，尝试使用所有交易日数据
            foreach ($assets as $a) {
                if (isset($tradingDaysSet[$a['asset_date']])) {
                    $filteredRecords[] = $a;
                }
            }
        }

        $dates = [];
        $netValuesData = [];
        $totalProfits = [];

        $cumulativeProfit = 0;
        $prevNetValue = null;
        
        foreach ($filteredRecords as $record) {
            $dates[] = $record['asset_date'];
            
            // 如果net_value为0或null，使用上一个非零值
            $currentNetValue = floatval($record['net_value']);
            if ($currentNetValue <= 0 && $prevNetValue !== null) {
                $currentNetValue = $prevNetValue;
            }
            
            $netValuesData[] = $currentNetValue;
            $prevNetValue = $currentNetValue > 0 ? $currentNetValue : $prevNetValue;
            
            $cumulativeProfit += floatval($record['daily_profit']);
            $totalProfits[] = round($cumulativeProfit, 2);
        }

        return json([
            'code' => 0,
            'data' => [
                'dates' => $dates,
                'net_values' => $netValuesData,
                'total_profits' => $totalProfits
            ]
        ]);
    }
    
    private function getWeekOfMonth(\DateTime $date)
    {
        $firstDayOfMonth = new \DateTime($date->format('Y-m-01'));
        $firstDayWeek = (int)$firstDayOfMonth->format('N');
        
        if ($firstDayWeek < 6) {
            $weekRow = 0;
            for ($dow = 1; $dow < $firstDayWeek; $dow++) {
            }
        } else {
            $weekRow = 0;
        }
        
        $dayOfMonth = (int)$date->format('j');
        $weekRow = 0;
        $dayCount = 0;
        
        for ($d = 1; $d <= $dayOfMonth; $d++) {
            $currentDate = new \DateTime($date->format('Y-m-') . str_pad($d, 2, '0', STR_PAD_LEFT));
            $dayOfWeek = (int)$currentDate->format('N');
            
            if ($dayOfWeek <= 5) {
                $dayCount++;
                if ($dayOfWeek === 5 || $d === $dayOfMonth) {
                    $weekRow++;
                }
            }
        }
        
        return max(0, $weekRow - 1);
    }
    
    private function calculateDailyProfit($assets)
    {
        $monthlyData = [];
        
        foreach ($assets as $asset) {
            $date = $asset['asset_date'];
            $yearMonth = substr($date, 0, 7);
            $day = (int)substr($date, 8, 2);
            
            if (!isset($monthlyData[$yearMonth])) {
                $monthlyData[$yearMonth] = [
                    'year_month' => $yearMonth,
                    'year' => substr($yearMonth, 0, 4),
                    'month' => substr($yearMonth, 5, 2),
                    'days' => []
                ];
            }
            
            $monthlyData[$yearMonth]['days'][$day] = [
                'date' => $date,
                'day' => $day,
                'profit' => $asset['daily_profit']
            ];
        }
        
        foreach ($monthlyData as $yearMonth => &$data) {
            $calendar = [];
            $year = (int)$data['year'];
            $month = (int)$data['month'];
            
            $firstDay = new \DateTime("$year-$month-01");
            $totalDays = (int)$firstDay->format('t');
            
            $firstDayWeek = (int)$firstDay->format('N');
            
            $prevMonth = clone $firstDay;
            $prevMonth->modify('-1 month');
            $prevMonthDays = (int)$prevMonth->format('t');
            $prevYearMonth = $prevMonth->format('Y-m');
            
            $weekRow = 0;
            
            if ($firstDayWeek < 6) {
                $calendar[$weekRow] = [1 => null, 2 => null, 3 => null, 4 => null, 5 => null, 'week' => 0];
                
                for ($dow = 1; $dow < $firstDayWeek; $dow++) {
                    $prevDay = $prevMonthDays - $firstDayWeek + $dow + 1;
                    $prevProfit = 0;
                    if (isset($monthlyData[$prevYearMonth]) && isset($monthlyData[$prevYearMonth]['days'][$prevDay])) {
                        $prevProfit = $monthlyData[$prevYearMonth]['days'][$prevDay]['profit'];
                    }
                    $calendar[$weekRow][$dow] = [
                        'day' => $prevDay,
                        'profit' => $prevProfit,
                        'is_current_month' => false
                    ];
                    $calendar[$weekRow]['week'] += $prevProfit;
                }
            }
            
            for ($d = 1; $d <= $totalDays; $d++) {
                $currentDate = new \DateTime("$year-$month-" . str_pad($d, 2, '0', STR_PAD_LEFT));
                $dayOfWeek = (int)$currentDate->format('N');
                
                if ($dayOfWeek > 5) {
                    continue;
                }
                
                if (!isset($calendar[$weekRow])) {
                    $calendar[$weekRow] = [1 => null, 2 => null, 3 => null, 4 => null, 5 => null, 'week' => 0];
                }
                
                $profit = isset($data['days'][$d]) ? $data['days'][$d]['profit'] : 0;
                $calendar[$weekRow][$dayOfWeek] = [
                    'day' => $d,
                    'profit' => $profit,
                    'is_current_month' => true
                ];
                $calendar[$weekRow]['week'] += $profit;
                
                if ($dayOfWeek === 5) {
                    $weekRow++;
                }
            }
            
            $data['calendar'] = $calendar;
        }
        unset($data);
        
        krsort($monthlyData);
        
        return array_values($monthlyData);
    }
    
    private function calculateMonthlyProfitList($assets)
    {
        $monthlyData = [];
        
        foreach ($assets as $asset) {
            $yearMonth = substr($asset['asset_date'], 0, 7);
            
            if (!isset($monthlyData[$yearMonth])) {
                $monthlyData[$yearMonth] = [
                    'year_month' => $yearMonth,
                    'year' => substr($yearMonth, 0, 4),
                    'month' => substr($yearMonth, 5, 2),
                    'profit' => 0,
                    'days' => 0
                ];
            }
            
            $monthlyData[$yearMonth]['profit'] += $asset['daily_profit'];
            $monthlyData[$yearMonth]['days']++;
        }
        
        krsort($monthlyData);
        
        return array_values($monthlyData);
    }
}
