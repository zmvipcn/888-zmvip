<?php

namespace app\controller;

use app\BaseController;
use app\middleware\Auth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;

class NetValue extends BaseController
{
    protected $middleware = [Auth::class];
    
    public function index()
    {
        $userId = Session::get('user_id');
        $pageTitle = '净值管理';
        
        // 先尝试更新今日的净值数据（不强制更新历史）
        try {
            \app\service\NetValueService::updateToday($userId);
        } catch (\Exception $e) {
            // 忽略错误
        }
        
        // 获取所有交易日日期（从shanghai_index表）
        $tradingDates = Db::table('shanghai_index')
            ->column('index_date');
        
        $page = max(1, intval($this->request->get('page', 1)));
        $pageSize = 20;
        
        // 只统计交易日的记录数
        $totalCount = Db::table('net_values')
            ->where('user_id', $userId)
            ->whereIn('value_date', $tradingDates)
            ->count();
            
        $totalPages = ceil($totalCount / $pageSize);
        $offset = ($page - 1) * $pageSize;
        
        // 只查询交易日的净值记录
        $netValues = Db::table('net_values')
            ->where('user_id', $userId)
            ->whereIn('value_date', $tradingDates)
            ->order('value_date', 'desc')
            ->limit($offset, $pageSize)
            ->select()
            ->toArray();
        
        // 只获取交易日的所有净值记录（用于计算日涨跌）
        $allNetValues = Db::table('net_values')
            ->where('user_id', $userId)
            ->whereIn('value_date', $tradingDates)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();
        
        $netValueMap = [];
        foreach ($allNetValues as $nv) {
            $netValueMap[$nv['value_date']] = $nv;
        }
        
        foreach ($netValues as &$nv) {
            $prevDate = null;
            foreach ($allNetValues as $anv) {
                if ($anv['value_date'] < $nv['value_date']) {
                    $prevDate = $anv['value_date'];
                } else {
                    break;
                }
            }
            
            if ($prevDate && isset($netValueMap[$prevDate]) && $netValueMap[$prevDate]['net_value'] > 0) {
                $prevNetValueVal = floatval($netValueMap[$prevDate]['net_value']);
                $currentNetValue = floatval($nv['net_value']);
                $nv['change_rate'] = ($currentNetValue - $prevNetValueVal) / $prevNetValueVal * 100;
            } else {
                $nv['change_rate'] = null;
            }
        }
        unset($nv);
        
        $latestNetValue = !empty($netValues) ? $netValues[0] : null;
        
        $prevNetValue = null;
        if ($latestNetValue) {
            $prevNetValue = Db::table('net_values')
                ->where('user_id', $userId)
                ->where('value_date', '<', $latestNetValue['value_date'])
                ->order('value_date', 'desc')
                ->find();
        }
        
        $pagination = [
            'total' => $totalCount,
            'page_size' => $pageSize,
            'current_page' => $page,
            'total_pages' => $totalPages,
            'has_prev' => $page > 1,
            'has_next' => $page < $totalPages
        ];
        
        $currentUser = getCurrentUser();
        
        $transferPage = max(1, intval($this->request->get('transfer_page', 1)));
        $transferPageSize = 20;
        $transferTotalCount = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('confirmed', 1)
            ->group('transfer_date')
            ->count();
        $transferTotalPages = ceil($transferTotalCount / $transferPageSize);
        $transferOffset = ($transferPage - 1) * $transferPageSize;
        
        $transferStats = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('confirmed', 1)
            ->field('transfer_date, 
                SUM(CASE WHEN transfer_type = "in" THEN amount ELSE 0 END) as total_in,
                SUM(CASE WHEN transfer_type = "out" THEN amount ELSE 0 END) as total_out,
                SUM(CASE WHEN transfer_type = "in" THEN amount ELSE -amount END) as net_amount')
            ->group('transfer_date')
            ->order('transfer_date', 'desc')
            ->limit($transferOffset, $transferPageSize)
            ->select()
            ->toArray();
        
        $transferPagination = [
            'total' => $transferTotalCount,
            'page_size' => $transferPageSize,
            'current_page' => $transferPage,
            'total_pages' => $transferTotalPages,
            'has_prev' => $transferPage > 1,
            'has_next' => $transferPage < $transferTotalPages
        ];
        
        $transferPageParam = 'transfer_page';
        $transferExtraParams = '';
        
        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'netValues' => $netValues,
            'latestNetValue' => $latestNetValue,
            'prevNetValue' => $prevNetValue,
            'pagination' => $pagination,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token'),
            'transferStats' => $transferStats,
            'transferPagination' => $transferPagination,
            'transferPageParam' => $transferPageParam,
            'transferExtraParams' => $transferExtraParams
        ]);
        
        return View::fetch('net_value/index');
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

        $netValues = Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();

        if (empty($netValues)) {
            return json(['code' => 0, 'data' => ['dates' => [], 'net_values' => [], 'returns' => []]]);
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
            foreach ($netValues as $nv) {
                // 只保留交易日且在时间范围内的数据
                if ($nv['value_date'] >= $filterDate && isset($tradingDaysSet[$nv['value_date']])) {
                    $filteredRecords[] = $nv;
                }
            }
        } else {
            // 只保留交易日的数据
            foreach ($netValues as $nv) {
                if (isset($tradingDaysSet[$nv['value_date']])) {
                    $filteredRecords[] = $nv;
                }
            }
        }

        if (empty($filteredRecords)) {
            // 如果过滤后为空，尝试使用所有交易日数据
            foreach ($netValues as $nv) {
                if (isset($tradingDaysSet[$nv['value_date']])) {
                    $filteredRecords[] = $nv;
                }
            }
        }

        $dates = [];
        $netValuesData = [];
        $returns = [];

        $baseNetValue = null;
        foreach ($filteredRecords as $record) {
            $dates[] = $record['value_date'];
            $netValuesData[] = floatval($record['net_value']);

            if ($baseNetValue === null) {
                $baseNetValue = floatval($record['net_value']);
                $returns[] = 0;
            } else {
                if ($baseNetValue > 0) {
                    $returnRate = round((floatval($record['net_value']) - $baseNetValue) / $baseNetValue * 100, 2);
                    $returns[] = $returnRate;
                } else {
                    $returns[] = 0;
                }
            }
        }

        return json([
            'code' => 0,
            'data' => [
                'dates' => $dates,
                'net_values' => $netValuesData,
                'returns' => $returns
            ]
        ]);
    }
}
