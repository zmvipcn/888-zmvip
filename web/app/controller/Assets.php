<?php

namespace app\controller;

use app\BaseController;
use app\middleware\Auth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;
use app\service\NetValueService;
use app\service\AssetRefreshService;

class Assets extends BaseController
{
    protected $middleware = [Auth::class];
    
    public function index()
    {
        $userId = Session::get('user_id');
        $pageTitle = '资产总额';
        
        $action = $this->request->post('action');
        $success = '';
        $error = '';
        
        if ($this->request->isPost() && $action) {
            if ($action === 'add_asset') {
                $assetDate = $this->request->post('asset_date', date('Y-m-d'));
                $totalAsset = floatval($this->request->post('total_asset', 0));
                $cash = floatval($this->request->post('cash', 0));
                $stockValue = floatval($this->request->post('stock_value', 0));
                $forceAdd = $this->request->post('force_add', '0') === '1';
                
                if ($totalAsset > 0) {
                    $existing = Db::table('daily_assets')
                        ->where('user_id', $userId)
                        ->where('asset_date', $assetDate)
                        ->find();
                    
                    if ($existing && !$forceAdd) {
                        return json([
                            'exists' => true,
                            'existing_asset' => floatval($existing['total_asset']),
                            'new_asset' => $totalAsset,
                            'asset_date' => $assetDate,
                            'message' => '该日期已存在记录'
                        ]);
                    }
                    
                    if ($existing && $forceAdd) {
                        $newTotalAsset = floatval($existing['total_asset']) + $totalAsset;
                        
                        $prevAsset = Db::table('daily_assets')
                            ->where('user_id', $userId)
                            ->where('asset_date', '<', $assetDate)
                            ->order('asset_date', 'desc')
                            ->find();
                        
                        $dailyProfit = $prevAsset ? ($newTotalAsset - $prevAsset['total_asset']) : 0;
                        $dailyRate = $prevAsset && $prevAsset['total_asset'] > 0 
                            ? ($dailyProfit / $prevAsset['total_asset'] * 100) : 0;
                        
                        $weekAgoAsset = Db::table('daily_assets')
                            ->where('user_id', $userId)
                            ->where('asset_date', '>=', date('Y-m-d', strtotime($assetDate . ' -7 days')))
                            ->order('asset_date', 'asc')
                            ->find();
                        $weeklyProfit = $weekAgoAsset ? ($newTotalAsset - $weekAgoAsset['total_asset']) : 0;
                        
                        $monthAgoAsset = Db::table('daily_assets')
                            ->where('user_id', $userId)
                            ->where('asset_date', '>=', date('Y-m-d', strtotime($assetDate . ' -30 days')))
                            ->order('asset_date', 'asc')
                            ->find();
                        $monthlyProfit = $monthAgoAsset ? ($newTotalAsset - $monthAgoAsset['total_asset']) : 0;
                        
                        Db::table('daily_assets')
                            ->where('id', $existing['id'])
                            ->update([
                                'total_asset' => $newTotalAsset,
                                'cash' => floatval($existing['cash']) + $cash,
                                'stock_value' => floatval($existing['stock_value']) + $stockValue,
                                'daily_profit' => $dailyProfit,
                                'daily_rate' => $dailyRate,
                                'weekly_profit' => $weeklyProfit,
                                'monthly_profit' => $monthlyProfit,
                                'updated_at' => date('Y-m-d H:i:s')
                            ]);
                        
                        logOperation('merge_asset', 'assets', "累加资产记录：{$assetDate}，原金额：{$existing['total_asset']}，新增：{$totalAsset}，合计：{$newTotalAsset}");
                        NetValueService::generateForUser($userId, false);
                        return json(['success' => true, 'message' => "资产累加成功！原金额 ¥" . number_format($existing['total_asset'], 2) . " + 新增 ¥" . number_format($totalAsset, 2) . " = ¥" . number_format($newTotalAsset, 2)]);
                    }
                    
                    if (!$existing) {
                        $prevAsset = Db::table('daily_assets')
                            ->where('user_id', $userId)
                            ->where('asset_date', '<', $assetDate)
                            ->order('asset_date', 'desc')
                            ->find();
                        
                        $dailyProfit = $prevAsset ? ($totalAsset - $prevAsset['total_asset']) : 0;
                        $dailyRate = $prevAsset && $prevAsset['total_asset'] > 0 
                            ? ($dailyProfit / $prevAsset['total_asset'] * 100) : 0;
                        
                        $weekAgoAsset = Db::table('daily_assets')
                            ->where('user_id', $userId)
                            ->where('asset_date', '>=', date('Y-m-d', strtotime($assetDate . ' -7 days')))
                            ->order('asset_date', 'asc')
                            ->find();
                        $weeklyProfit = $weekAgoAsset ? ($totalAsset - $weekAgoAsset['total_asset']) : 0;
                        
                        $monthAgoAsset = Db::table('daily_assets')
                            ->where('user_id', $userId)
                            ->where('asset_date', '>=', date('Y-m-d', strtotime($assetDate . ' -30 days')))
                            ->order('asset_date', 'asc')
                            ->find();
                        $monthlyProfit = $monthAgoAsset ? ($totalAsset - $monthAgoAsset['total_asset']) : 0;
                        
                        Db::table('daily_assets')->insert([
                            'user_id' => $userId,
                            'asset_date' => $assetDate,
                            'total_asset' => $totalAsset,
                            'cash' => $cash,
                            'stock_value' => $stockValue,
                            'daily_profit' => $dailyProfit,
                            'daily_rate' => $dailyRate,
                            'weekly_profit' => $weeklyProfit,
                            'monthly_profit' => $monthlyProfit,
                            'created_at' => date('Y-m-d H:i:s'),
                            'updated_at' => date('Y-m-d H:i:s')
                        ]);
                        
                        logOperation('add_asset', 'assets', "添加资产记录：{$assetDate}");
                        NetValueService::generateForUser($userId, false);
                        return json(['success' => true, 'message' => '资产记录保存成功！']);
                    }
                }
            } elseif ($action === 'delete_asset') {
                $assetId = intval($this->request->post('asset_id', 0));
                $password = $this->request->post('password', '');
                
                if ($assetId > 0) {
                    $user = Db::table('users')->where('id', $userId)->find();
                    $verify = $user ? (new \app\service\MmTradePasswordService())->verify($user, (string) $password) : ['ok' => false, 'message' => '用户不存在！'];
                    
                    if (!$verify['ok']) {
                        $error = (string) $verify['message'];
                    } else {
                        Db::table('daily_assets')
                            ->where('id', $assetId)
                            ->where('user_id', $userId)
                            ->delete();
                        logOperation('delete_asset', 'assets', "删除资产记录 ID: {$assetId}");
                        $success = '资产记录删除成功！';
                    }
                }
            } elseif ($action === 'check_date') {
                $assetDate = $this->request->post('asset_date', '');
                $existing = Db::table('daily_assets')
                    ->where('user_id', $userId)
                    ->where('asset_date', $assetDate)
                    ->find();
                
                return json(['exists' => $existing ? true : false]);
            }
        }
        
        $page = max(1, intval($this->request->get('page', 1)));
        $pageSize = 20;
        $totalCount = Db::table('daily_assets')->where('user_id', $userId)->count();
        $totalPages = ceil($totalCount / $pageSize);
        $offset = ($page - 1) * $pageSize;
        
        $assets = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'desc')
            ->limit($offset, $pageSize)
            ->select()
            ->toArray();
        
        $allAssets = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'asc')
            ->select()
            ->toArray();
        
        $assetDates = array_column($assets, 'asset_date');
        $shanghaiIndexData = [];
        if (!empty($assetDates)) {
            $shanghaiIndexList = Db::table('shanghai_index')
                ->whereIn('index_date', $assetDates)
                ->select()
                ->toArray();
            foreach ($shanghaiIndexList as $item) {
                $shanghaiIndexData[$item['index_date']] = $item['daily_change_rate'];
            }
        }
        
        $netValueData = [];
        if (!empty($assetDates)) {
            $netValueList = Db::table('net_values')
                ->where('user_id', $userId)
                ->whereIn('value_date', $assetDates)
                ->select()
                ->toArray();
            foreach ($netValueList as $item) {
                $netValueData[$item['value_date']] = $item['net_value'];
            }
        }
        
        $transferNetAmountData = [];
        if (!empty($assetDates)) {
            $transferStats = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('confirmed', 1)
                ->whereIn('transfer_date', $assetDates)
                ->field('transfer_date, 
                    SUM(CASE WHEN transfer_type = "in" THEN amount ELSE -amount END) as net_amount')
                ->group('transfer_date')
                ->select()
                ->toArray();
            foreach ($transferStats as $item) {
                $transferNetAmountData[$item['transfer_date']] = floatval($item['net_amount']);
            }
        }
        
        $allAssetDates = array_column($allAssets, 'asset_date');
        $allTransferNetAmountData = [];
        if (!empty($allAssetDates)) {
            $allTransferStats = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('confirmed', 1)
                ->whereIn('transfer_date', $allAssetDates)
                ->field('transfer_date, 
                    SUM(CASE WHEN transfer_type = "in" THEN amount ELSE -amount END) as net_amount')
                ->group('transfer_date')
                ->select()
                ->toArray();
            foreach ($allTransferStats as $item) {
                $allTransferNetAmountData[$item['transfer_date']] = floatval($item['net_amount']);
            }
        }
        
        $prevAsset = null;
        $allAssetsWithDailyProfit = [];
        $allAssetsByDate = [];
        foreach ($allAssets as $i => $asset) {
            $transferNetAmount = $allTransferNetAmountData[$asset['asset_date']] ?? 0;
            if ($prevAsset) {
                $asset['calculated_daily_profit'] = $asset['total_asset'] - $prevAsset['total_asset'] - $transferNetAmount;
                $asset['calculated_daily_rate'] = $prevAsset['total_asset'] > 0 
                    ? ($asset['calculated_daily_profit'] / $prevAsset['total_asset'] * 100) : 0;
            } else {
                $asset['calculated_daily_profit'] = 0;
                $asset['calculated_daily_rate'] = 0;
            }
            $allAssetsWithDailyProfit[] = $asset;
            $allAssetsByDate[$asset['asset_date']] = $asset;
            $prevAsset = $asset;
        }
        
        foreach ($assets as &$asset) {
            $asset['shanghai_index_rate'] = $shanghaiIndexData[$asset['asset_date']] ?? null;
            $asset['net_value'] = $netValueData[$asset['asset_date']] ?? null;
            $asset['transfer_net_amount'] = $transferNetAmountData[$asset['asset_date']] ?? 0;
            // 从索引数组中查找对应的资产记录
            $foundAsset = null;
            foreach ($allAssetsWithDailyProfit as $a) {
                if ($a['asset_date'] === $asset['asset_date']) {
                    $foundAsset = $a;
                    break;
                }
            }
            $asset['calculated_daily_profit'] = $foundAsset ? $foundAsset['calculated_daily_profit'] : 0;
            $asset['calculated_daily_rate'] = $foundAsset ? $foundAsset['calculated_daily_rate'] : 0;
        }
        unset($asset);
        
        $latestAsset = !empty($assets) ? $assets[0] : null;
        
        // 使用计算后的日收益值（考虑转入转出资金）
        $dailyProfitData = calculateDailyProfit($allAssetsWithDailyProfit);
        $monthlyProfitData = calculateMonthlyProfitList($allAssetsWithDailyProfit);
        $yearlyProfitData = calculateYearlyProfitList($allAssetsWithDailyProfit);
        
        $processedDailyCalendar = [];
        if (!empty($dailyProfitData) && isset($dailyProfitData[0]) && isset($dailyProfitData[0]['calendar'])) {
            foreach ($dailyProfitData[0]['calendar'] as $week) {
                $weekDays = [];
                for ($i = 1; $i <= 5; $i++) {
                    if (isset($week[$i]) && $week[$i] !== null) {
                        $dayData = $week[$i];
                        $dayData['day_class'] = $dayData['is_current_month'] ? 'fw-bold text-dark' : 'text-muted';
                        $dayData['color_class'] = $dayData['profit'] > 0 ? 'text-danger' : ($dayData['profit'] < 0 ? 'text-success' : 'text-dark');
                        $dayData['sign'] = $dayData['profit'] >= 0 ? '+' : '';
                        $dayData['formatted_profit'] = formatMoney($dayData['profit']);
                        $weekDays[] = $dayData;
                    } else {
                        $weekDays[] = null;
                    }
                }
                $weekData = [
                    'days' => $weekDays,
                    'week' => $week['week'] ?? 0,
                    'week_class' => ($week['week'] ?? 0) > 0 ? 'text-danger' : (($week['week'] ?? 0) < 0 ? 'text-success' : 'text-dark'),
                    'week_sign' => ($week['week'] ?? 0) >= 0 ? '+' : '',
                    'formatted_week' => formatMoney($week['week'] ?? 0)
                ];
                $processedDailyCalendar[] = $weekData;
            }
        }
        
        $processedMonthCalendar = [];
        if (!empty($monthlyProfitData)) {
            $quarters = [[1,2,3,4], [5,6,7,8], [9,10,11,12]];
            $monthMap = [];
            foreach($monthlyProfitData as $m) {
                $monthMap[substr($m['year_month'], 0, 4) . '-' . substr($m['year_month'], 5, 2)] = $m['profit'];
            }
            $y = !empty($yearlyProfitData) ? ($yearlyProfitData[0]['year'] ?? date('Y')) : date('Y');
            foreach($quarters as $q => $months) {
                $rowMonths = [];
                foreach($months as $m) {
                    $key = $y . '-' . str_pad($m, 2, '0', STR_PAD_LEFT);
                    $profit = isset($monthMap[$key]) ? $monthMap[$key] : 0;
                    $rowMonths[] = [
                        'month' => $m,
                        'profit' => $profit,
                        'color_class' => $profit > 0 ? 'text-danger' : ($profit < 0 ? 'text-success' : 'text-dark'),
                        'sign' => $profit >= 0 ? '+' : '',
                        'formatted_profit' => formatMoney($profit)
                    ];
                }
                $processedMonthCalendar[] = $rowMonths;
            }
        }
        
        $currentYearMonth = date('Y-m');
        $currentMonthProfit = 0;
        foreach ($monthlyProfitData as $monthData) {
            if ($monthData['year_month'] === $currentYearMonth) {
                $currentMonthProfit = $monthData['profit'];
                break;
            }
        }
        
        if ($latestAsset) {
            $latestAsset['monthly_profit'] = $currentMonthProfit;
        }
        
        $pagination = [
            'current_page' => $page,
            'total_pages' => $totalPages,
            'total' => $totalCount,
            'has_prev' => $page > 1,
            'has_next' => $page < $totalPages
        ];
        
        $currentUser = getCurrentUser();
        
        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'assets' => $assets,
            'latestAsset' => $latestAsset,
            'pagination' => $pagination,
            'success' => $success,
            'error' => $error,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token'),
            'dailyProfitData' => $dailyProfitData,
            'monthlyProfitData' => $monthlyProfitData,
            'yearlyProfitData' => $yearlyProfitData,
            'processedDailyCalendar' => $processedDailyCalendar,
            'processedMonthCalendar' => $processedMonthCalendar
        ]);
        
        return View::fetch('assets/index');
    }
    
    private static function updateDailyAssetsNetValue($userId)
    {
        $netValues = Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();
        
        $netValueMap = [];
        foreach ($netValues as $nv) {
            $netValueMap[$nv['value_date']] = floatval($nv['net_value']);
        }
        
        $assets = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->select()
            ->toArray();
        
        foreach ($assets as $asset) {
            $date = $asset['asset_date'];
            $netValue = isset($netValueMap[$date]) ? $netValueMap[$date] : 0;
            
            Db::table('daily_assets')
                ->where('id', $asset['id'])
                ->update([
                    'net_value' => round($netValue, 5),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
        }
    }
    
    public static function updateToday($userId)
    {
        $currentDate = date('Y-m-d');
        $currentTime = date('H:i:s');
        $cutoffTime = '15:00:00';
        $dayOfWeek = date('N', strtotime($currentDate));
        
        if ($dayOfWeek >= 6) {
            return false;
        }
        
        $prevAsset = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->where('asset_date', '<', $currentDate)
            ->order('asset_date', 'desc')
            ->find();
        
        $prevAssetValue = $prevAsset ? floatval($prevAsset['total_asset']) : 0;
        $prevNetValue = $prevAsset ? floatval($prevAsset['net_value']) : 1;
        
        $transferRecords = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('confirmed', 1)
            ->where('transfer_date', $currentDate)
            ->field('transfer_date, SUM(CASE WHEN transfer_type = "in" THEN amount ELSE -amount END) as net_amount')
            ->find();
        
        $transferNetAmount = $transferRecords ? floatval($transferRecords['net_amount']) : 0;
        
        return [
            'prev_asset' => $prevAssetValue,
            'prev_net_value' => $prevNetValue,
            'transfer_net_amount' => $transferNetAmount,
            'current_date' => $currentDate
        ];
    }
    
    /**
     * 获取收益率图表数据
     */
    public function getReturnChart()
    {
        $userId = Session::get('user_id');
        
        // 先尝试更新今日的净值数据（不强制更新历史）
        try {
            \app\service\NetValueService::updateToday($userId);
        } catch (\Exception $e) {
            // 忽略错误
        }
        
        $period = $this->request->get('period', 'this_month');
        $startDate = $this->request->get('start_date', '');
        $endDate = $this->request->get('end_date', date('Y-m-d'));
        
        switch ($period) {
            case 'this_month':
                $startDate = date('Y-m-01');
                break;
            case 'last_month':
                $startDate = date('Y-m-01', strtotime('first day of last month'));
                $endDate = date('Y-m-t', strtotime('last day of last month'));
                break;
            case 'this_year':
                $startDate = date('Y-01-01');
                break;
            case 'all':
                $firstAsset = Db::table('daily_assets')
                    ->where('user_id', $userId)
                    ->order('asset_date', 'asc')
                    ->value('asset_date');
                $startDate = $firstAsset ?: date('Y-01-01');
                break;
            case 'custom':
                break;
            default:
                $startDate = date('Y-m-01');
                break;
        }
        
        // 获取所有交易日（从stock_indices表获取，只有交易日才有记录）
        $allTradingDays = Db::table('stock_indices')
            ->order('index_date', 'asc')
            ->column('index_date');
        $tradingDaysSet = array_flip($allTradingDays);
        
        // 获取基准日期的净值（起始日期前最后一个交易日）
        $baseNetValue = Db::table('net_values')
            ->where('user_id', $userId)
            ->where('value_date', '<', $startDate)
            ->order('value_date', 'desc')
            ->find();
        $baseNetValueVal = $baseNetValue ? floatval($baseNetValue['net_value']) : 1;
        $baseDate = $baseNetValue ? $baseNetValue['value_date'] : null;
        
        // 获取基准日期的上证指数值（起始日期前最后一个交易日）
        $baseShanghaiIndex = Db::table('stock_indices')
            ->where('index_date', '<', $startDate)
            ->order('index_date', 'desc')
            ->find();
        $baseShanghaiVal = $baseShanghaiIndex ? floatval($baseShanghaiIndex['shanghai_index']) : null;
        
        // 如果上证指数也没有基准值，取时间范围内第一个交易日的指数作为基准
        if ($baseShanghaiVal === null) {
            $firstShanghaiIndex = Db::table('stock_indices')
                ->where('index_date', '>=', $startDate)
                ->order('index_date', 'asc')
                ->find();
            $baseShanghaiVal = $firstShanghaiIndex ? floatval($firstShanghaiIndex['shanghai_index']) : null;
        }
        
        // 获取时间范围内的净值数据
        $netValues = Db::table('net_values')
            ->where('user_id', $userId)
            ->where('value_date', '>=', $startDate)
            ->where('value_date', '<=', $endDate)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();
        
        // 构建净值映射（日期 => 净值）
        $netValueMap = [];
        foreach ($netValues as $nv) {
            $netValueMap[$nv['value_date']] = floatval($nv['net_value']);
        }
        
        // 获取时间范围内的上证指数数据（从stock_indices表获取指数值）
        $stockIndices = Db::table('stock_indices')
            ->where('index_date', '>=', $startDate)
            ->where('index_date', '<=', $endDate)
            ->order('index_date', 'asc')
            ->select()
            ->toArray();
        
        // 构建上证指数映射（日期 => 指数值）
        $shanghaiIndexMap = [];
        foreach ($stockIndices as $idx) {
            $shanghaiIndexMap[$idx['index_date']] = floatval($idx['shanghai_index']);
        }
        
        // 获取时间范围内的交易日
        $tradingDaysInRange = Db::table('stock_indices')
            ->where('index_date', '>=', $startDate)
            ->where('index_date', '<=', $endDate)
            ->order('index_date', 'asc')
            ->column('index_date');
        
        $myReturns = [];
        $shanghaiReturns = [];
        $dates = [];
        $myDailyReturns = [];
        $shanghaiDailyReturns = [];
        
        // 记录上一个交易日的净值和指数值，用于计算日涨跌
        $prevNetValue = $baseNetValueVal;
        $prevShanghaiIndex = $baseShanghaiVal;
        
        if (!empty($tradingDaysInRange)) {
            // 标记是否需要跳过第一个交易日（因为我们已经作为基准添加了）
            $skipFirstDate = false;
            
            // 添加基准日期（如果有，且基准日期是交易日），或者如果没有基准日期但有基准净值（设为1）
            if (($baseDate && isset($tradingDaysSet[$baseDate])) || ($baseNetValueVal == 1 && !$baseDate)) {
                if ($baseDate && isset($tradingDaysSet[$baseDate])) {
                    $dates[] = $baseDate;
                } else {
                    // 没有基准日期时，使用时间范围内第一个交易日作为基准日期显示
                    $dates[] = $tradingDaysInRange[0];
                    $skipFirstDate = true;
                }
                $myReturns[] = 0;
                $shanghaiReturns[] = 0;
                $myDailyReturns[] = 0;
                $shanghaiDailyReturns[] = 0;
            }
            
            foreach ($tradingDaysInRange as $index => $date) {
                // 如果已经作为基准添加了第一个交易日，跳过它
                if ($skipFirstDate && $index === 0) {
                    continue;
                }
                $dates[] = $date;
                
                // 计算我的账户累计收益率：当前净值 / 基准净值 - 1
                if (isset($netValueMap[$date]) && $baseNetValueVal && $baseNetValueVal > 0) {
                    $myCumulativeReturn = ($netValueMap[$date] / $baseNetValueVal - 1) * 100;
                    $myReturns[] = round($myCumulativeReturn, 2);
                    
                    // 计算日涨跌
                    if ($prevNetValue && $prevNetValue > 0) {
                        $myDailyReturn = ($netValueMap[$date] / $prevNetValue - 1) * 100;
                        $myDailyReturns[] = round($myDailyReturn, 2);
                    } else {
                        $myDailyReturns[] = 0;
                    }
                    $prevNetValue = $netValueMap[$date];
                } else {
                    $myReturns[] = !empty($myReturns) ? end($myReturns) : 0;
                    $myDailyReturns[] = 0;
                }
                
                // 计算上证指数累计收益率：当前指数值 / 基准指数值 - 1
                if (isset($shanghaiIndexMap[$date]) && $baseShanghaiVal && $baseShanghaiVal > 0) {
                    $shanghaiCumulativeReturn = ($shanghaiIndexMap[$date] / $baseShanghaiVal - 1) * 100;
                    $shanghaiReturns[] = round($shanghaiCumulativeReturn, 2);
                    
                    // 计算日涨跌
                    if ($prevShanghaiIndex && $prevShanghaiIndex > 0) {
                        $shanghaiDailyReturn = ($shanghaiIndexMap[$date] / $prevShanghaiIndex - 1) * 100;
                        $shanghaiDailyReturns[] = round($shanghaiDailyReturn, 2);
                    } else {
                        $shanghaiDailyReturns[] = 0;
                    }
                    $prevShanghaiIndex = $shanghaiIndexMap[$date];
                } else {
                    $shanghaiReturns[] = !empty($shanghaiReturns) ? end($shanghaiReturns) : 0;
                    $shanghaiDailyReturns[] = 0;
                }
            }
        }
        
        $myCumulativeReturn = !empty($myReturns) ? end($myReturns) : 0;
        $shanghaiCumulativeReturn = !empty($shanghaiReturns) ? end($shanghaiReturns) : 0;
        
        // 直接从daily_assets表获取最新的当日涨幅
        $latestAsset = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'desc')
            ->find();
        $myDailyReturn = $latestAsset ? floatval($latestAsset['daily_rate']) : 0;
        
        $shanghaiDailyFiltered = array_filter($shanghaiDailyReturns, function($v) { return $v !== null; });
        $shanghaiDailyReturn = !empty($shanghaiDailyFiltered) ? end($shanghaiDailyFiltered) : 0;
        
        $outperform = $myCumulativeReturn - $shanghaiCumulativeReturn;
        
        return json([
            'code' => 0,
            'data' => [
                'dates' => $dates,
                'my_returns' => $myReturns,
                'shanghai_returns' => $shanghaiReturns,
                'my_daily_returns' => $myDailyReturns,
                'shanghai_daily_returns' => $shanghaiDailyReturns,
                'my_cumulative_return' => round($myCumulativeReturn, 2),
                'shanghai_cumulative_return' => round($shanghaiCumulativeReturn, 2),
                'my_daily_return' => round($myDailyReturn, 2),
                'shanghai_daily_return' => round($shanghaiDailyReturn, 2),
                'outperform' => round($outperform, 2),
                'start_date' => $startDate,
                'end_date' => $endDate
            ]
        ]);
    }
}

/**
 * 计算日收益（按月显示，日历式布局）
 */
function calculateDailyProfit($assets) {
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
        
        // 使用计算后的日收益值（考虑转入转出资金）
        $dailyProfit = isset($asset['calculated_daily_profit']) ? $asset['calculated_daily_profit'] : $asset['daily_profit'];
        
        $monthlyData[$yearMonth]['days'][$day] = [
            'date' => $date,
            'day' => $day,
            'profit' => $dailyProfit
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
        
        $nextMonth = clone $firstDay;
        $nextMonth->modify('+1 month');
        $nextYearMonth = $nextMonth->format('Y-m');
        
        if (isset($calendar[$weekRow]) && count(array_filter($calendar[$weekRow], function($v) { return $v !== null && is_array($v); })) < 5) {
            $filled = false;
            for ($dow = 1; $dow <= 5; $dow++) {
                if (!isset($calendar[$weekRow][$dow]) || $calendar[$weekRow][$dow] === null) {
                    $nextDay = $dow - ($firstDayWeek - 1) + (isset($calendar[$weekRow-1]) && isset($calendar[$weekRow-1][5]) ? 5 : 0);
                    $nextDay = $dow;
                    for ($wr = 0; $wr < $weekRow; $wr++) {
                        for ($d2 = 1; $d2 <= 5; $d2++) {
                            if (isset($calendar[$wr][$d2]) && $calendar[$wr][$d2] !== null) {
                                $nextDay = max($nextDay, $calendar[$wr][$d2]['day'] + ($calendar[$wr][$d2]['is_current_month'] ? 0 : 0));
                            }
                        }
                    }
                    
                    $lastDayInCalendar = 0;
                    foreach ($calendar as $wr => $week) {
                        for ($d2 = 1; $d2 <= 5; $d2++) {
                            if (isset($week[$d2]) && $week[$d2] !== null && $week[$d2]['is_current_month']) {
                                $lastDayInCalendar = max($lastDayInCalendar, $week[$d2]['day']);
                            }
                        }
                    }
                    
                    $nextDay = $dow - $firstDayWeek + $totalDays + 1;
                    while ($nextDay <= 0) $nextDay += 7;
                    
                    $actualNextDay = $nextDay;
                    $nextProfit = 0;
                    if (isset($monthlyData[$nextYearMonth]) && isset($monthlyData[$nextYearMonth]['days'][$actualNextDay])) {
                        $nextProfit = $monthlyData[$nextYearMonth]['days'][$actualNextDay]['profit'];
                    }
                    $calendar[$weekRow][$dow] = [
                        'day' => $actualNextDay,
                        'profit' => $nextProfit,
                        'is_current_month' => false
                    ];
                    $calendar[$weekRow]['week'] += $nextProfit;
                    $filled = true;
                }
            }
        }
        
        $data['calendar'] = $calendar;
    }
    unset($data);
    
    krsort($monthlyData);
    
    return array_values($monthlyData);
}

/**
 * 计算每月收益列表
 */
function calculateMonthlyProfitList($assets) {
    $monthlyProfits = [];
    
    foreach ($assets as $asset) {
        $yearMonth = substr($asset['asset_date'], 0, 7);
        
        if (!isset($monthlyProfits[$yearMonth])) {
            $monthlyProfits[$yearMonth] = [
                'year_month' => $yearMonth,
                'profit' => 0
            ];
        }
        
        // 使用计算后的日收益值（考虑转入转出资金）
        $dailyProfit = isset($asset['calculated_daily_profit']) ? $asset['calculated_daily_profit'] : $asset['daily_profit'];
        $monthlyProfits[$yearMonth]['profit'] += $dailyProfit;
    }
    
    krsort($monthlyProfits);
    
    return array_values($monthlyProfits);
}

/**
 * 计算每年收益列表
 */
function calculateYearlyProfitList($assets) {
    $yearlyProfits = [];
    
    foreach ($assets as $asset) {
        $year = substr($asset['asset_date'], 0, 4);
        
        if (!isset($yearlyProfits[$year])) {
            $yearlyProfits[$year] = [
                'year' => $year,
                'profit' => 0
            ];
        }
        
        // 使用计算后的日收益值（考虑转入转出资金）
        $dailyProfit = isset($asset['calculated_daily_profit']) ? $asset['calculated_daily_profit'] : $asset['daily_profit'];
        $yearlyProfits[$year]['profit'] += $dailyProfit;
    }
    
    krsort($yearlyProfits);
    
    return array_values($yearlyProfits);
}
