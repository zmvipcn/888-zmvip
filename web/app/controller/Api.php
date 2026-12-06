<?php
// [cache-bust-20260411-v2]
namespace app\controller;

use app\BaseController;
use app\model\Users;
use app\model\DailyAssets as Assets;
use app\model\Transfers;
use app\model\UserFriends as Friends;
use think\facade\Db;
use think\facade\Session;
use think\facade\Cache;
use think\Request;
use Exception;

class Api extends BaseController
{
    protected function initialize()
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, X-CSRF-TOKEN, Cookie');
        header('Content-Type: application/json; charset=utf-8');
        
        if (request()->method() === 'OPTIONS') {
            exit;
        }
    }
    
    protected function jsonSuccess($data = null, $message = '操作成功', $code = 200)
    {
        return json([
            'code' => $code,
            'message' => $message,
            'data' => $data
        ]);
    }
    
    protected function jsonError($message = '操作失败', $code = 400)
    {
        return json([
            'code' => $code,
            'message' => $message,
            'data' => null
        ]);
    }
    
    protected function getUserId()
    {
        return Session::get('user_id', 0);
    }
    
    protected function isLoggedIn()
    {
        return $this->getUserId() > 0;
    }
    
    public function csrfToken()
    {
        $token = hash('sha256', time() . mt_rand());
        Session::set('csrf_token', $token);
        return $this->jsonSuccess(['token' => $token]);
    }
    
    public function login(Request $request)
    {
        $username = '';
        $password = '';
        
        $input = file_get_contents('php://input');
        if (!empty($input)) {
            parse_str($input, $data);
            if (isset($data['username'])) {
                $username = $data['username'];
            }
            if (isset($data['password'])) {
                $password = $data['password'];
            }
        }
        
        if (empty($username)) {
            $username = $request->post('username', '');
        }
        if (empty($password)) {
            $password = $request->post('password', '');
        }
        
        if (empty($username)) {
            $username = isset($_POST['username']) ? $_POST['username'] : '';
        }
        if (empty($password)) {
            $password = isset($_POST['password']) ? $_POST['password'] : '';
        }
        
        if (empty($username) || empty($password)) {
            return $this->jsonError('请输入账号和密码');
        }
        
        $user = Users::whereRaw('(id = ? OR username = ? OR phone = ? OR email = ?)', [$username, $username, $username, $username])
            ->where('status', 1)->find();
        
        if (!$user) {
            return $this->jsonError('账号或密码错误');
        }
        
        if (!verifyPassword($password, $user->password)) {
            return $this->jsonError('账号或密码错误');
        }
        
        Session::set('user_id', $user->id);
        Session::set('username', $user->username);
        Session::set('role', $user->role);
        Session::set('real_name', $user->real_name);
        Session::set('login_time', time());
        
        Session::delete('admin_access_verified');
        Session::delete('admin_access_time');
        
        if (!Session::has('csrf_token')) {
            try {
                Session::set('csrf_token', bin2hex(random_bytes(32)));
            } catch (Exception $e) {
                // 如果random_bytes失败，使用备用方法
                Session::set('csrf_token', md5(uniqid(mt_rand(), true)));
            }
        }
        
        return $this->jsonSuccess([
            'user' => [
                'id' => $user->id,
                'username' => $user->username,
                'realName' => $user->real_name,
                'phone' => $user->phone,
                'email' => $user->email,
                'avatar' => $user->avatar,
                'role' => $user->role ?? 'user',
                'createdAt' => $user->created_at
            ],
            'redirect' => '/index/index'
        ], '登录成功');
    }
    
    public function logout()
    {
        Session::clear();
        return $this->jsonSuccess(null, '退出成功');
    }
    
    public function checkLogin()
    {
        if ($this->isLoggedIn()) {
            return $this->jsonSuccess([
                'logged_in' => true,
                'user_id' => $this->getUserId()
            ]);
        }
        return $this->jsonSuccess([
            'logged_in' => false
        ]);
    }
    
    public function userInfo()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $user = Users::find($this->getUserId());
        if (!$user) {
            return $this->jsonError('用户不存在');
        }
        
        return $this->jsonSuccess([
            'id' => $user->id,
            'username' => $user->username,
            'realName' => $user->real_name,
            'phone' => $user->phone,
            'email' => $user->email,
            'avatar' => $user->avatar,
            'role' => $user->role ?? 'user',
            'createdAt' => $user->created_at,
            'signature' => $user->signature,
            'secondPassword' => !empty($user->second_password) ? '1' : ''
        ]);
    }
    
    public function getUserInfoByUsername(Request $request)
    {
        $username = $request->param('username', '');
        
        if (empty($username)) {
            return $this->jsonError('用户名不能为空');
        }
        
        $user = \app\model\Users::whereRaw('(id = ? OR username = ? OR phone = ? OR email = ?)', [$username, $username, $username, $username])
            ->where('status', 1)->find();
        
        if (!$user) {
            return $this->jsonError('用户不存在');
        }
        
        return $this->jsonSuccess([
            'id' => $user->id,
            'username' => $user->username,
            'realName' => $user->real_name,
            'phone' => $user->phone,
            'email' => $user->email,
            'avatar' => $user->avatar,
            'role' => $user->role ?? 'user',
            'createdAt' => $user->created_at,
            'signature' => $user->signature
        ]);
    }
    
    public function getAssets(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $page = $request->get('page', 1);
        $pageSize = 20;
        $userId = $this->getUserId();
        
        // 先刷新资产数据，确保周收益和月收益是最新的
        try {
            \app\service\AssetRefreshService::refreshAllData($userId);
        } catch (\Exception $e) {
            // 忽略刷新错误，继续返回现有数据
        }
        
        $query = \think\facade\Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'desc');
        
        $totalCount = $query->count();
        $totalPages = ceil($totalCount / $pageSize);
        $hasPrev = $page > 1;
        $hasNext = $page < $totalPages;
        
        $assets = $query->page($page, $pageSize)->select()->toArray();
        
        $allAssets = \think\facade\Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'asc')
            ->select()
            ->toArray();
        
        $assetDates = array_column($assets, 'asset_date');
        
        $shanghaiIndexData = [];
        if (!empty($assetDates)) {
            $shanghaiIndexList = \think\facade\Db::table('shanghai_index')
                ->whereIn('index_date', $assetDates)
                ->select()
                ->toArray();
            foreach ($shanghaiIndexList as $item) {
                $shanghaiIndexData[$item['index_date']] = $item['daily_change_rate'];
            }
        }
        
        $netValueData = [];
        if (!empty($assetDates)) {
            $netValueList = \think\facade\Db::table('net_values')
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
            $transferStats = \think\facade\Db::table('transfers')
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
            $allTransferStats = \think\facade\Db::table('transfers')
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
        
        $data = [];
        foreach ($assets as $asset) {
            $data[] = [
                'id' => $asset['id'],
                'userId' => $asset['user_id'],
                'assetDate' => $asset['asset_date'],
                'totalAsset' => (float)$asset['total_asset'],
                'cash' => (float)$asset['cash'],
                'stockValue' => (float)$asset['stock_value'],
                'dailyProfit' => (float)$asset['daily_profit'],
                'dailyRate' => (float)$asset['daily_rate'],
                'weeklyProfit' => (float)($asset['weekly_profit'] ?? 0),
                'monthlyProfit' => (float)($asset['monthly_profit'] ?? 0),
                'netValue' => (float)($asset['net_value'] ?? 1),
                'calculatedDailyProfit' => (float)($asset['calculated_daily_profit'] ?? 0),
                'calculatedDailyRate' => (float)($asset['calculated_daily_rate'] ?? 0),
                'shanghaiIndexRate' => $asset['shanghai_index_rate'] !== null ? (float)$asset['shanghai_index_rate'] : null,
                'createdAt' => $asset['created_at']
            ];
        }
        
        return $this->jsonSuccess([
            'list' => $data,
            'pagination' => [
                'currentPage' => $page,
                'totalPages' => $totalPages,
                'total' => $totalCount,
                'hasPrev' => $hasPrev,
                'hasNext' => $hasNext
            ]
        ]);
    }
    
    public function addAsset(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $assetDate = $request->post('asset_date', date('Y-m-d'));
        $totalAsset = floatval($request->post('total_asset', 0));
        $cash = floatval($request->post('cash', 0));
        $stockValue = floatval($request->post('stock_value', 0));
        $forceAdd = $request->post('force_add', '0') === '1';
        
        $userId = $this->getUserId();
        
        if ($totalAsset > 0) {
            $existing = \think\facade\Db::table('daily_assets')
                ->where('user_id', $userId)
                ->where('asset_date', $assetDate)
                ->find();
            
            if ($existing && !$forceAdd) {
                return $this->jsonSuccess([
                    'exists' => true,
                    'existing_asset' => floatval($existing['total_asset']),
                    'new_asset' => $totalAsset,
                    'asset_date' => $assetDate
                ], '该日期已存在记录');
            }
            
            if ($existing && $forceAdd) {
                $newTotalAsset = floatval($existing['total_asset']) + $totalAsset;
                
                $prevAsset = \think\facade\Db::table('daily_assets')
                    ->where('user_id', $userId)
                    ->where('asset_date', '<', $assetDate)
                    ->order('asset_date', 'desc')
                    ->find();
                
                $dailyProfit = $prevAsset ? ($newTotalAsset - $prevAsset['total_asset']) : 0;
                $dailyRate = $prevAsset && $prevAsset['total_asset'] > 0 
                    ? ($dailyProfit / $prevAsset['total_asset'] * 100) : 0;
                
                $weekAgoAsset = \think\facade\Db::table('daily_assets')
                    ->where('user_id', $userId)
                    ->where('asset_date', '>=', date('Y-m-d', strtotime($assetDate . ' -7 days')))
                    ->order('asset_date', 'asc')
                    ->find();
                $weeklyProfit = $weekAgoAsset ? ($newTotalAsset - $weekAgoAsset['total_asset']) : 0;
                
                $monthAgoAsset = \think\facade\Db::table('daily_assets')
                    ->where('user_id', $userId)
                    ->where('asset_date', '>=', date('Y-m-d', strtotime($assetDate . ' -30 days')))
                    ->order('asset_date', 'asc')
                    ->find();
                $monthlyProfit = $monthAgoAsset ? ($newTotalAsset - $monthAgoAsset['total_asset']) : 0;
                
                \think\facade\Db::table('daily_assets')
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
                
                return $this->jsonSuccess(null, "资产累加成功！原金额 ¥" . number_format($existing['total_asset'], 2) . " + 新增 ¥" . number_format($totalAsset, 2) . " = ¥" . number_format($newTotalAsset, 2));
            }
            
            if (!$existing) {
                $prevAsset = \think\facade\Db::table('daily_assets')
                    ->where('user_id', $userId)
                    ->where('asset_date', '<', $assetDate)
                    ->order('asset_date', 'desc')
                    ->find();
                
                $dailyProfit = $prevAsset ? ($totalAsset - $prevAsset['total_asset']) : 0;
                $dailyRate = $prevAsset && $prevAsset['total_asset'] > 0 
                    ? ($dailyProfit / $prevAsset['total_asset'] * 100) : 0;
                
                $weekAgoAsset = \think\facade\Db::table('daily_assets')
                    ->where('user_id', $userId)
                    ->where('asset_date', '>=', date('Y-m-d', strtotime($assetDate . ' -7 days')))
                    ->order('asset_date', 'asc')
                    ->find();
                $weeklyProfit = $weekAgoAsset ? ($totalAsset - $weekAgoAsset['total_asset']) : 0;
                
                $monthAgoAsset = \think\facade\Db::table('daily_assets')
                    ->where('user_id', $userId)
                    ->where('asset_date', '>=', date('Y-m-d', strtotime($assetDate . ' -30 days')))
                    ->order('asset_date', 'asc')
                    ->find();
                $monthlyProfit = $monthAgoAsset ? ($totalAsset - $monthAgoAsset['total_asset']) : 0;
                
                \think\facade\Db::table('daily_assets')->insert([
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
                
                return $this->jsonSuccess(null, '资产记录保存成功！');
            }
        }
        
        return $this->jsonError('请输入总资产');
    }
    
    public function getNetValueChart(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $period = $request->get('period', '6m');
        $userId = $this->getUserId();
        $today = date('Y-m-d');
        
        // 获取所有交易日（从shanghai_index表获取，只有交易日才有记录）
        $tradingDays = \think\facade\Db::table('shanghai_index')
            ->order('index_date', 'asc')
            ->column('index_date');
        $tradingDaysSet = array_flip($tradingDays);
        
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
        
        $query = \think\facade\Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'asc');
        
        if ($filterDate) {
            $query->where('value_date', '>=', $filterDate);
        }
        
        $netValues = $query->select()->toArray();
        
        $dates = [];
        $netValuesData = [];
        $returns = [];
        
        $baseNetValue = null;
        foreach ($netValues as $nv) {
            // 只保留交易日的数据
            if (!isset($tradingDaysSet[$nv['value_date']])) {
                continue;
            }
            
            $dates[] = substr($nv['value_date'], 5);
            $netValuesData[] = floatval($nv['net_value']);
            
            if ($baseNetValue === null) {
                $baseNetValue = floatval($nv['net_value']);
                $returns[] = 0;
            } else {
                if ($baseNetValue > 0) {
                    $returnRate = round((floatval($nv['net_value']) - $baseNetValue) / $baseNetValue * 100, 2);
                    $returns[] = $returnRate;
                } else {
                    $returns[] = 0;
                }
            }
        }
        
        return $this->jsonSuccess([
            'dates' => $dates,
            'net_values' => $netValuesData,
            'returns' => $returns
        ]);
    }
    
    public function getReturnChart(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        // 先尝试更新今日的净值数据（不强制更新历史）
        try {
            \app\service\NetValueService::updateToday($userId);
        } catch (\Exception $e) {
            // 忽略错误
        }
        
        $period = $request->get('period', 'this_month');
        $startDate = $request->get('start_date', '');
        $endDate = $request->get('end_date', date('Y-m-d'));
        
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
                $firstAsset = \think\facade\Db::table('daily_assets')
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
        $allTradingDays = \think\facade\Db::table('stock_indices')
            ->order('index_date', 'asc')
            ->column('index_date');
        $tradingDaysSet = array_flip($allTradingDays);
        
        // 获取基准日期的净值（起始日期前最后一个交易日）
        $baseNetValue = \think\facade\Db::table('net_values')
            ->where('user_id', $userId)
            ->where('value_date', '<', $startDate)
            ->order('value_date', 'desc')
            ->find();
        $baseNetValueVal = $baseNetValue ? floatval($baseNetValue['net_value']) : 1;
        $baseDate = $baseNetValue ? $baseNetValue['value_date'] : null;
        
        // 获取基准日期的上证指数值（起始日期前最后一个交易日）
        $baseShanghaiIndex = \think\facade\Db::table('stock_indices')
            ->where('index_date', '<', $startDate)
            ->order('index_date', 'desc')
            ->find();
        $baseShanghaiVal = $baseShanghaiIndex ? floatval($baseShanghaiIndex['shanghai_index']) : null;
        
        // 如果上证指数也没有基准值，取时间范围内第一个交易日的指数作为基准
        if ($baseShanghaiVal === null) {
            $firstShanghaiIndex = \think\facade\Db::table('stock_indices')
                ->where('index_date', '>=', $startDate)
                ->order('index_date', 'asc')
                ->find();
            $baseShanghaiVal = $firstShanghaiIndex ? floatval($firstShanghaiIndex['shanghai_index']) : null;
        }
        
        // 获取时间范围内的净值数据
        $netValues = \think\facade\Db::table('net_values')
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
        $stockIndices = \think\facade\Db::table('stock_indices')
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
        $tradingDaysInRange = \think\facade\Db::table('stock_indices')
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
        
        // 从daily_assets表中获取最新的daily_rate作为my_daily_return
        $latestAsset = \think\facade\Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'desc')
            ->find();
        $myDailyReturn = $latestAsset ? floatval($latestAsset['daily_rate']) : 0;
        
        $shanghaiDailyFiltered = array_filter($shanghaiDailyReturns, function($v) { return $v !== null; });
        $shanghaiDailyReturn = !empty($shanghaiDailyFiltered) ? end($shanghaiDailyFiltered) : 0;
        
        $outperform = $myCumulativeReturn - $shanghaiCumulativeReturn;
        
        return $this->jsonSuccess([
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
        ]);
    }
    
    public function getTransfers(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $userId = $this->getUserId();

        // 获取筛选参数
        $filterDate = $request->get('filter_date', '');
        $filterProduct = $request->get('filter_product', '');
        $filterInvestor = $request->get('filter_investor', '');
        $filterType = $request->get('filter_type', '');

        // 构建查询（和网站一致：我作为发起方的资金记录）
        $query = Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u', 't.to_user_id = u.id')
            ->where('t.from_user_id', $userId)
            ->where('t.confirmed', 1);

        // 应用筛选条件
        if ($filterDate) {
            $query->where('t.transfer_date', $filterDate);
        }
        if ($filterProduct) {
            $query->where('t.product_id', $filterProduct);
        }
        if ($filterInvestor) {
            $query->where('t.to_user_id', intval($filterInvestor));
        }
        if ($filterType) {
            $query->where('t.transfer_type', $filterType);
        }

        $userInitiatedTransfers = $query
            ->field('t.*, u.real_name as to_name, u.username as to_username')
            ->order('t.transfer_date', 'desc')
            ->order('t.id', 'desc')
            ->select()
            ->toArray();

        // 计算剩余份额和单价
        $myTransfersCalc = $this->calculateMyTransfersShares($userId, $userInitiatedTransfers);

        $data = [];
        foreach ($userInitiatedTransfers as $transfer) {
            $calcData = $myTransfersCalc[$transfer['id']] ?? [
                'shares' => (float)$transfer['shares'],
                'remaining_shares' => 0,
                'net_value' => (float)$transfer['price_per_share']
            ];
            
            $data[] = [
                'id' => $transfer['id'],
                'fromUserId' => $transfer['from_user_id'],
                'toUserId' => $transfer['to_user_id'],
                'transferType' => $transfer['transfer_type'],
                'amount' => (float)$transfer['amount'],
                'shares' => (float)$calcData['shares'],
                'pricePerShare' => (float)$calcData['net_value'],
                'remainingShares' => (float)$calcData['remaining_shares'],
                'productId' => $transfer['product_id'] ?? '',
                'transferDate' => $transfer['transfer_date'],
                'notes' => $transfer['notes'] ?? '',
                'confirmed' => $transfer['confirmed'],
                'deleteRequested' => $transfer['delete_requested'] ?? 0,
                'toName' => $transfer['to_name'] ?? $transfer['to_username'] ?? ('ID:' . $transfer['to_user_id']),
                'createdAt' => $transfer['created_at'] ?? ''
            ];
        }

        // 获取筛选选项
        $allProducts = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('confirmed', 1)
            ->where('product_id', 'not null')
            ->where('product_id', '<>', '')
            ->field('product_id')
            ->distinct(true)
            ->order('product_id', 'asc')
            ->select()
            ->toArray();

        $allInvestors = Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u', 't.to_user_id = u.id')
            ->where('t.from_user_id', $userId)
            ->where('t.confirmed', 1)
            ->field('t.to_user_id as id, u.real_name, u.username')
            ->distinct(true)
            ->order('u.real_name', 'asc')
            ->select()
            ->toArray();

        return $this->jsonSuccess([
            'transfers' => $data,
            'allProducts' => $allProducts,
            'allInvestors' => $allInvestors
        ]);
    }
    
    private function calculateMyTransfersShares($managerId, $transfers)
    {
        if (empty($transfers)) {
            return [];
        }

        $originalOrder = array_column($transfers, 'id');
        usort($transfers, function($a, $b) {
            if ($a['transfer_date'] !== $b['transfer_date']) {
                return strcmp($a['transfer_date'], $b['transfer_date']);
            }
            return $a['id'] - $b['id'];
        });

        $result = [];
        $investorCache = [];

        foreach ($transfers as $t) {
            $investorId = $t['to_user_id'];
            $transferDate = $t['transfer_date'];
            $productId = $t['product_id'];

            $profitSharing = Db::table('profit_sharing')
                ->where('manager_id', $managerId)
                ->where('investor_id', $investorId)
                ->where('status', 'active')
                ->find();

            if (!$profitSharing) {
                $result[$t['id']] = [
                    'shares' => floatval($t['shares']),
                    'remaining_shares' => 0,
                    'net_value' => floatval($t['price_per_share'])
                ];
                continue;
            }

            $startDate = $profitSharing['start_date'];
            $shareRatio = 0.5;

            if (!isset($investorCache[$investorId])) {
                $investorCache[$investorId] = ['shares' => 0];
            }

            if ($t['transfer_type'] == 'in') {
                $investorCache[$investorId]['shares'] += floatval($t['shares']);
            } else if ($t['transfer_type'] == 'out') {
                $investorCache[$investorId]['shares'] -= floatval($t['shares']);
            }

            $remainingShares = max(0, $investorCache[$investorId]['shares']);

            $latestNetValue = Db::table('net_values')
                ->where('user_id', $managerId)
                ->where('value_date', '<=', $transferDate)
                ->order('value_date', 'desc')
                ->find();

            $netValue = $latestNetValue ? floatval($latestNetValue['net_value']) : floatval($t['price_per_share']);

            $result[$t['id']] = [
                'shares' => floatval($t['shares']),
                'remaining_shares' => $remainingShares,
                'net_value' => $netValue
            ];
        }

        return $result;
    }
    
    public function addTransfer(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $transferType = $request->post('transfer_type');
        $friendId = intval($request->post('friend_id', 0));
        $amount = floatval($request->post('amount', 0));
        $transferDate = $request->post('transfer_date', date('Y-m-d'));
        $notes = $request->post('notes', '');
        $secondPassword = $request->post('second_password');
        
        $userId = $this->getUserId();
        
        if ($friendId <= 0) {
            return $this->jsonError('请选择好友！');
        }
        
        if ($amount <= 0) {
            return $this->jsonError('金额必须大于 0！');
        }
        
        $user = \app\model\Users::find($userId);
        if (empty($user->second_password)) {
            return $this->jsonError('请先设置二次密码！');
        }
        
        if (!password_verify($secondPassword, $user->second_password)) {
            return $this->jsonError('二次密码错误！');
        }
        
        $isSelf = ($friendId == $userId);
        
        if (!$isSelf) {
            $friendship = \think\facade\Db::table('user_friends')
                ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                    [$userId, $friendId, $friendId, $userId])
                ->find();
            
            if (!$friendship) {
                return $this->jsonError('该用户不是您的好友，无法进行资金划转！');
            }
        }
        
        $netValueOnDate = \think\facade\Db::table('net_values')
            ->where('user_id', $userId)
            ->where('value_date', '<=', $transferDate)
            ->order('value_date', 'desc')
            ->find();
        
        $pricePerShare = ($netValueOnDate && floatval($netValueOnDate['net_value']) > 0) 
            ? floatval($netValueOnDate['net_value']) : 1;
        $shares = $amount / $pricePerShare;
        
        $prevShares = \think\facade\Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'desc')
            ->find();
        $remainingShares = ($prevShares ? floatval($prevShares['total_shares']) : 0) + 
            ($transferType === 'in' ? $shares : -$shares);
        
        $confirmed = $isSelf ? 1 : 0;
        $confirmedAt = $isSelf ? date('Y-m-d H:i:s') : null;
        
        \app\model\Transfers::create([
            'from_user_id' => $userId,
            'to_user_id' => $friendId,
            'amount' => $amount,
            'transfer_type' => $transferType,
            'transfer_date' => $transferDate,
            'price_per_share' => $pricePerShare,
            'shares' => $shares,
            'remaining_shares' => $remainingShares,
            'notes' => $notes,
            'confirmed' => $confirmed,
            'confirmed_at' => $confirmedAt,
            'created_at' => date('Y-m-d H:i:s')
        ]);
        
        // 获取好友信息用于日志记录
        $friendUser = \app\model\Users::find($friendId);
        $friendName = $friendUser ? ($friendUser->real_name ?: $friendUser->username) : "ID:{$friendId}";
        $transferTypeText = $transferType === 'in' ? '转入' : '转出';
        $direction = $isSelf ? '自己' : $friendName;
        
        if (!$isSelf) {
            $currentUser = \app\model\Users::find($userId);
            \app\service\NotificationService::notifyTransferPending(
                $friendId,
                $currentUser->real_name ?: $currentUser->username,
                $amount
            );
        }
        
        logOperation('add_transfer', 'transfers', "{$transferTypeText}资金 ¥{$amount}，对方：{$direction}");
        
        if ($isSelf) {
            \app\service\NetValueService::generateForUser($userId);
        }
        
        return $this->jsonSuccess(null, $isSelf ? '资金记录添加成功！' : '资金记录已提交，等待对方确认！');
    }
    
    public function confirmTransfer(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $transferId = intval($request->post('transfer_id', 0));
        $secondPassword = $request->post('second_password', '');
        $userId = $this->getUserId();
        
        if ($transferId <= 0) {
            return $this->jsonError('无效的转账记录！');
        }
        
        $transfer = Db::table('transfers')->where('id', $transferId)->find();
        
        if (!$transfer) {
            return $this->jsonError('转账记录不存在！');
        }
        if ($transfer['from_user_id'] != $userId) {  // from_user_id是基金经理
            return $this->jsonError('您没有权限确认此记录！');
        }
        if ($transfer['confirmed'] == 1) {
            return $this->jsonError('该记录已确认！');
        }
        
        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user || !password_verify($secondPassword, $user['second_password'])) {
            return $this->jsonError('二次密码错误！');
        }
        
        Db::table('transfers')
            ->where('id', $transferId)
            ->update([
                'confirmed' => 1,
                'confirmed_at' => date('Y-m-d H:i:s')
            ]);

        \app\service\NetValueService::generateForUser($transfer['from_user_id']);

        if ($transfer['transfer_type'] === 'in') {
            $existingRelation = Db::table('profit_sharing')
                ->where('manager_id', $userId)  // 基金经理ID
                ->where('investor_id', $transfer['to_user_id'])  // 投资人ID（to_user_id）
                ->find();

            if ($existingRelation) {
                if ($existingRelation['status'] !== 'active') {
                    Db::table('profit_sharing')
                        ->where('id', $existingRelation['id'])
                        ->update([
                            'status' => 'active',
                            'start_date' => $transfer['transfer_date'],
                            'updated_at' => date('Y-m-d H:i:s')
                        ]);
                }
            } else {
                Db::table('profit_sharing')->insert([
                    'manager_id' => $userId,  // 基金经理ID
                    'investor_id' => $transfer['to_user_id'],  // 投资人ID（to_user_id）
                    'share_ratio' => 50,
                    'start_date' => $transfer['transfer_date'],
                    'status' => 'active',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
            }
        }
        
        \app\service\NotificationService::notifyTransferConfirmed(
            $transfer['to_user_id'],  // 通知投资人（to_user_id）
            $user['real_name'] ?: $user['username'],
            $transfer['amount'],
            $transfer['product_id'] ?? ''
        );
        
        logOperation('confirm_transfer', 'transfers', "确认转账 ID: {$transferId}");
        return $this->jsonSuccess(null, '转账已确认！');
    }

    public function rejectTransfer(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $transferId = intval($request->post('transfer_id', 0));
        $secondPassword = $request->post('second_password', '');
        $userId = $this->getUserId();

        if ($transferId <= 0) {
            return $this->jsonError('无效的转账记录！');
        }

        $transfer = Db::table('transfers')->where('id', $transferId)->find();

        if (!$transfer) {
            return $this->jsonError('转账记录不存在！');
        }

        if ($transfer['from_user_id'] != $userId) {  // from_user_id是基金经理
            return $this->jsonError('您没有权限拒绝此记录！');
        }

        if ($transfer['confirmed'] == 1) {
            return $this->jsonError('该记录已确认，无法拒绝！');
        }

        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user || !password_verify($secondPassword, $user['second_password'])) {
            return $this->jsonError('二次密码错误！');
        }

        Db::table('transfers')->where('id', $transferId)->delete();

        logOperation('reject_transfer', 'transfers', "拒绝转账 ID: {$transferId}");
        return $this->jsonSuccess(null, '已拒绝该申请！');
    }

    public function cancelTransfer(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $transferId = intval($request->post('transfer_id', 0));
        $secondPassword = $request->post('second_password', '');
        $userId = $this->getUserId();

        if ($transferId <= 0) {
            return $this->jsonError('无效的转账记录！');
        }

        $transfer = Db::table('transfers')->where('id', $transferId)->find();

        if (!$transfer) {
            return $this->jsonError('转账记录不存在！');
        }

        if ($transfer['to_user_id'] != $userId) {  // to_user_id是投资人
            return $this->jsonError('您没有权限撤销此申请！');
        }

        if ($transfer['confirmed'] == 1) {
            return $this->jsonError('该记录已确认，无法撤销！');
        }

        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user || !password_verify($secondPassword, $user['second_password'])) {
            return $this->jsonError('二次密码错误！');
        }

        Db::table('transfers')->where('id', $transferId)->delete();
        logOperation('cancel_transfer_request', 'transfers', "撤销投资申请 ID: {$transferId}");
        return $this->jsonSuccess(null, '已撤销申请！');
    }
    
    public function cancelDeleteRequest(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $transferId = intval($request->post('transfer_id', 0));
        $secondPassword = $request->post('second_password', '');
        $userId = $this->getUserId();
        
        if ($transferId <= 0) {
            return $this->jsonError('无效的转账记录！');
        }
        
        $transfer = Db::table('transfers')->where('id', $transferId)->find();
        
        if (!$transfer) {
            return $this->jsonError('转账记录不存在！');
        }
        if ($transfer['delete_requester_id'] != $userId) {
            return $this->jsonError('您没有权限撤销此删除申请！');
        }
        if ($transfer['delete_requested'] != 1) {
            return $this->jsonError('该记录没有删除申请！');
        }
        
        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user || !password_verify($secondPassword, $user['second_password'])) {
            return $this->jsonError('二次密码错误！');
        }
        
        Db::table('transfers')
            ->where('id', $transferId)
            ->update([
                'delete_requested' => 0,
                'delete_requested_at' => null,
                'delete_requester_id' => null
            ]);
        
        logOperation('cancel_delete_request', 'transfers', "撤销删除申请 ID: {$transferId}");
        return $this->jsonSuccess(null, '已撤销删除申请！');
    }
    
    public function confirmDeleteTransfer(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $transferId = intval($request->post('transfer_id', 0));
        $secondPassword = $request->post('second_password', '');
        $userId = $this->getUserId();
        
        if ($transferId <= 0) {
            return $this->jsonError('无效的转账记录！');
        }
        
        $transfer = Db::table('transfers')->where('id', $transferId)->find();
        
        if (!$transfer) {
            return $this->jsonError('转账记录不存在！');
        }
        if ($transfer['from_user_id'] != $userId && $transfer['to_user_id'] != $userId) {
            return $this->jsonError('您没有权限确认此删除请求！');
        }
        if ($transfer['delete_requested'] != 1) {
            return $this->jsonError('该记录没有删除请求！');
        }
        
        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user || !password_verify($secondPassword, $user['second_password'])) {
            return $this->jsonError('二次密码错误！');
        }
        
        $isSelf = ($transfer['from_user_id'] == $userId && $transfer['to_user_id'] == $userId);
        
        Db::table('transfers')->where('id', $transferId)->delete();
        \app\service\NetValueService::generateForUser($transfer['from_user_id']);
        logOperation('confirm_delete_transfer', 'transfers', "确认删除转账 ID: {$transferId}");
        
        return $this->jsonSuccess(null, '已删除转账记录！');
    }
    
    public function confirmInvestorChange(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $requestId = intval($request->post('request_id', 0));
        $secondPassword = $request->post('second_password', '');
        $userId = $this->getUserId();
        
        if ($requestId <= 0) {
            return $this->jsonError('无效的请求ID！');
        }
        
        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user || !password_verify($secondPassword, $user['second_password'])) {
            return $this->jsonError('二次密码错误！');
        }
        
        $changeRequest = Db::table('investor_change_requests')
            ->where('id', $requestId)
            ->where('investor_id', $userId)
            ->where('status', 'pending')
            ->find();
        
        if (!$changeRequest) {
            return $this->jsonError('未找到待确认的修改请求！');
        }
        
        Db::table('profit_sharing')
            ->where('id', $changeRequest['investor_rel_id'])
            ->update([
                'share_ratio' => $changeRequest['new_share_ratio'],
                'start_date' => $changeRequest['new_start_date'],
                'notes' => $changeRequest['new_notes'],
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        
        Db::table('investor_change_requests')
            ->where('id', $requestId)
            ->update([
                'status' => 'confirmed',
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        
        \app\service\NotificationService::notifyInvestorChangeConfirmed(
            $changeRequest['manager_id'],
            $user['real_name'] ?? $user['username']
        );
        
        logOperation('confirm_investor_change', 'personal_invest', "确认修改投资人请求 ID: {$requestId}");
        return $this->jsonSuccess(null, '修改请求已确认！');
    }
    
    public function rejectInvestorChange(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $requestId = intval($request->post('request_id', 0));
        $secondPassword = $request->post('second_password', '');
        $userId = $this->getUserId();
        
        if ($requestId <= 0) {
            return $this->jsonError('无效的请求ID！');
        }
        
        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user || !password_verify($secondPassword, $user['second_password'])) {
            return $this->jsonError('二次密码错误！');
        }
        
        $changeRequest = Db::table('investor_change_requests')
            ->where('id', $requestId)
            ->where('investor_id', $userId)
            ->where('status', 'pending')
            ->find();
        
        if (!$changeRequest) {
            return $this->jsonError('未找到待确认的修改请求！');
        }
        
        Db::table('investor_change_requests')
            ->where('id', $requestId)
            ->update([
                'status' => 'rejected',
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        
        \app\service\NotificationService::notifyInvestorChangeRejected(
            $changeRequest['manager_id'],
            $user['real_name'] ?? $user['username']
        );
        
        logOperation('reject_investor_change', 'personal_invest', "拒绝修改投资人请求 ID: {$requestId}");
        return $this->jsonSuccess(null, '修改请求已拒绝！');
    }
    
    public function getFriendList()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $friendRelations = Db::table('user_friends')
            ->where(function($query) use ($userId) {
                $query->where('user_id', $userId)->whereOr('friend_id', $userId);
            })
            ->where('status', 'accepted')
            ->order('created_at', 'desc')
            ->select();
        
        $friendIds = [];
        foreach ($friendRelations as $rel) {
            if ($rel['user_id'] == $userId) {
                $friendIds[] = $rel['friend_id'];
            } else {
                $friendIds[] = $rel['user_id'];
            }
        }
        
        $data = [];
        
        if (!empty($friendIds)) {
            $friends = Db::table('users')
                ->whereIn('id', $friendIds)
                ->select();
            
            foreach ($friends as $friend) {
                $unreadCount = Db::name('chat_messages')
                    ->where('from_user_id', $friend['id'])
                    ->where('to_user_id', $userId)
                    ->where('is_read', 0)
                    ->count();
                
                $lastMessage = Db::name('chat_messages')
                    ->where(function($query) use ($userId, $friend) {
                        $query->where('from_user_id', $userId)->where('to_user_id', $friend['id']);
                    })
                    ->whereOr(function($query) use ($userId, $friend) {
                        $query->where('from_user_id', $friend['id'])->where('to_user_id', $userId);
                    })
                    ->order('created_at', 'desc')
                    ->find();
                
                $lastMessageTime = '';
                $lastMessageContent = '';
                if ($lastMessage) {
                    $lastMessageTime = $lastMessage['created_at'];
                    $messageType = $lastMessage['message_type'] ?? 'text';
                    
                    // 根据消息类型格式化内容
                    if ($messageType === 'image') {
                        $lastMessageContent = '[图片]';
                    } elseif ($messageType === 'video') {
                        $lastMessageContent = '[视频]';
                    } elseif ($messageType !== 'text') {
                        $lastMessageContent = '[文件]';
                    } else {
                        $lastMessageContent = $lastMessage['content'];
                    }
                }
                
                $remark = '';
                foreach ($friendRelations as $rel) {
                    if (($rel['user_id'] == $userId && $rel['friend_id'] == $friend['id']) || 
                        ($rel['friend_id'] == $userId && $rel['user_id'] == $friend['id'])) {
                        $remark = $rel['remark'] ?? '';
                        break;
                    }
                }
                
                $data[] = [
                    'id' => $friend['id'],
                    'username' => $friend['username'],
                    'realName' => $friend['real_name'] ?? '',
                    'avatar' => $friend['avatar'] ?? '',
                    'phone' => $friend['phone'] ?? '',
                    'email' => $friend['email'] ?? '',
                    'signature' => $friend['signature'] ?? '',
                    'remark' => $remark,
                    'status' => $lastMessageContent,
                    'unreadCount' => $unreadCount,
                    'lastMessageTime' => $lastMessageTime,
                    'createdAt' => date('Y-m-d H:i:s')
                ];
            }
        }
        
        $currentUser = Db::table('users')
            ->where('id', $userId)
            ->field('id, username, real_name, avatar, phone, email, created_at')
            ->find();
        
        if ($currentUser) {
            array_unshift($data, [
                'id' => $currentUser['id'],
                'username' => $currentUser['username'],
                'realName' => $currentUser['real_name'] ?? '',
                'avatar' => $currentUser['avatar'] ?? '',
                'phone' => $currentUser['phone'] ?? '',
                'email' => $currentUser['email'] ?? '',
                'status' => '',
                'unreadCount' => 0,
                'createdAt' => $currentUser['created_at'] ?? date('Y-m-d H:i:s'),
                'isSelf' => true
            ]);
        }
        
        return $this->jsonSuccess($data);
    }
    
    public function getMessages(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $friendId = $request->get('friend_id');
        $lastId = $request->get('last_id', 0);
        $userId = $this->getUserId();
        
        $query = Db::name('chat_messages')
            ->where(function($q) use ($userId, $friendId) {
                $q->where('from_user_id', $userId)->where('to_user_id', $friendId);
            })
            ->whereOr(function($q) use ($userId, $friendId) {
                $q->where('from_user_id', $friendId)->where('to_user_id', $userId);
            });
        
        if ($lastId > 0) {
            $query->where('id', '>', $lastId);
            $messages = $query->order('created_at', 'asc')->limit(50)->select();
            // 新消息不需要反转，已经是升序
            $data = [];
            foreach ($messages as $msg) {
                $fromUser = Users::find($msg['from_user_id']);
                
                $content = $msg['content'];
                if ($msg['message_type'] === 'image' && !empty($msg['file_id'])) {
                    $content = '/file/show/' . $msg['file_id'];
                }
                
                $data[] = [
                    'id' => $msg['id'],
                    'fromUserId' => $msg['from_user_id'],
                    'toUserId' => $msg['to_user_id'],
                    'messageType' => $msg['message_type'],
                    'content' => $content,
                    'fileId' => $msg['file_id'] ?? 0,
                    'isRead' => $msg['is_read'],
                    'createdAt' => $msg['created_at'],
                    'fromUser' => $fromUser ? [
                        'id' => $fromUser->id,
                        'username' => $fromUser->username,
                        'realName' => $fromUser->real_name,
                        'avatar' => $fromUser->avatar
                    ] : null
                ];
            }
            // 将好友发送的消息标记为已读
            Db::name('chat_messages')
                ->where('from_user_id', $friendId)
                ->where('to_user_id', $userId)
                ->where('is_read', 0)
                ->update(['is_read' => 1]);
            return $this->jsonSuccess($data);
        } else {
            $messages = $query->order('created_at', 'desc')->limit(50)->select();
            // 将好友发送的消息标记为已读
            Db::name('chat_messages')
                ->where('from_user_id', $friendId)
                ->where('to_user_id', $userId)
                ->where('is_read', 0)
                ->update(['is_read' => 1]);
            $data = [];
            foreach ($messages as $msg) {
                $fromUser = Users::find($msg['from_user_id']);
                
                $content = $msg['content'];
                if ($msg['message_type'] === 'image' && !empty($msg['file_id'])) {
                    $content = '/file/show/' . $msg['file_id'];
                }
                
                $data[] = [
                    'id' => $msg['id'],
                    'fromUserId' => $msg['from_user_id'],
                    'toUserId' => $msg['to_user_id'],
                    'messageType' => $msg['message_type'],
                    'content' => $content,
                    'fileId' => $msg['file_id'] ?? 0,
                    'isRead' => $msg['is_read'],
                    'createdAt' => $msg['created_at'],
                    'fromUser' => $fromUser ? [
                        'id' => $fromUser->id,
                        'username' => $fromUser->username,
                        'realName' => $fromUser->real_name,
                        'avatar' => $fromUser->avatar
                    ] : null
                ];
            }
            return $this->jsonSuccess(array_reverse($data));
        }
    }
    
    public function sendMessage(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $friendId = $request->post('friend_id');
        $content = $request->post('content');
        $messageType = $request->post('message_type', 'text');
        $userId = $this->getUserId();
        
        if (empty($content)) {
            return $this->jsonError('消息内容不能为空');
        }
        
        $id = Db::name('chat_messages')->insertGetId([
            'from_user_id' => $userId,
            'to_user_id' => $friendId,
            'message_type' => $messageType,
            'content' => $content,
            'is_read' => 0,
            'created_at' => date('Y-m-d H:i:s')
        ]);
        
        $message = Db::name('chat_messages')->find($id);
        $fromUser = Users::find($userId);
        
        // 处理图片消息的content格式
        $content = $message['content'];
        if ($message['message_type'] === 'image' && !empty($message['file_id'])) {
            $content = '/file/show/' . $message['file_id'];
        }
        
        // 构建消息数据用于WebSocket推送
        $messageData = [
            'friend_id' => $userId,
            'message' => [
                'id' => $message['id'],
                'fromUserId' => $message['from_user_id'],
                'toUserId' => $message['to_user_id'],
                'messageType' => $message['message_type'],
                'content' => $content,
                'fileId' => $message['file_id'] ?? 0,
                'isRead' => $message['is_read'],
                'createdAt' => $message['created_at'],
                'fromUser' => [
                    'id' => $fromUser->id,
                    'username' => $fromUser->username,
                    'realName' => $fromUser->real_name,
                    'avatar' => $fromUser->avatar
                ]
            ]
        ];
        
        // 使用WebSocket推送消息
        if (class_exists('\\app\\WebSocketHelper')) {
            \app\WebSocketHelper::pushNewMessage($friendId, $messageData);
        }
        
        return $this->jsonSuccess([
            'id' => $message['id'],
            'fromUserId' => $message['from_user_id'],
            'toUserId' => $message['to_user_id'],
            'messageType' => $message['message_type'],
            'content' => $content,
            'fileId' => $message['file_id'] ?? 0,
            'isRead' => $message['is_read'],
            'createdAt' => $message['created_at'],
            'fromUser' => [
                'id' => $fromUser->id,
                'username' => $fromUser->username,
                'realName' => $fromUser->real_name,
                'avatar' => $fromUser->avatar
            ]
        ]);
    }
    
    public function uploadImage(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $friendId = intval($request->post('friend_id', 0));
        
        if ($friendId <= 0) {
            return $this->jsonError('无效的好友ID', 400);
        }
        
        $files = $request->file('images');
        if (!$files) {
            $file = $request->file('image');
            if ($file) {
                $files = [$file];
            }
        }
        
        if (empty($files)) {
            return $this->jsonError('请选择图片', 400);
        }
        
        $uploadDir = root_path('public') . 'uploads/chat/' . date('Ymd') . '/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $messages = [];
        $count = 0;
        $maxImages = 9;
        
        $ossService = new \app\service\OssService();
        $ossEnabled = $ossService->isEnabled();
        $userId = $this->getUserId();
        
        foreach ($files as $file) {
            if ($count >= $maxImages) break;
            
            try {
                $ext = strtolower($file->getOriginalExtension());
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                    continue;
                }
                
                $filename = md5(uniqid(mt_rand(), true)) . '.' . $ext;
                $filepath = $uploadDir . $filename;
                $originalName = $file->getOriginalName();
                $fileSize = $file->getSize();
                $mimeType = $file->getMime();
                
                $file->move($uploadDir, $filename);
                
                if (file_exists($filepath)) {
                    $localUrl = '/uploads/chat/' . date('Ymd') . '/' . $filename;
                    $ossUrl = '';
                    
                    if ($ossEnabled) {
                        $ossPath = 'chat/' . date('Ymd') . '/' . $filename;
                        $ossResult = $ossService->uploadFile($filepath, $ossPath);
                        if ($ossResult['success']) {
                            $ossUrl = $ossResult['url'];
                            // OSS上传成功，删除本地文件
                            @unlink($filepath);
                            $localUrl = $ossUrl;
                        }
                    }
                    
                    $fileId = Db::table('file_management')->insertGetId([
                        'filename' => $filename,
                        'original_name' => $originalName,
                        'file_path' => $localUrl,
                        'oss_path' => $ossUrl ?: null,
                        'file_size' => $fileSize,
                        'file_type' => 'image',
                        'mime_type' => $mimeType,
                        'module' => 'chat',
                        'user_id' => $userId,
                        'is_encrypted' => $ossEnabled ? 1 : 0,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                    
                    $messageId = Db::table('chat_messages')->insertGetId([
                        'from_user_id' => $userId,
                        'to_user_id' => $friendId,
                        'message_type' => 'image',
                        'content' => $localUrl,
                        'file_id' => $fileId,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                    
                    $message = Db::table('chat_messages')->where('id', $messageId)->find();
                    $fromUser = Users::find($userId);
                    
                    // 处理图片消息的content格式
                    $content = $message['content'];
                    if ($message['message_type'] === 'image' && !empty($message['file_id'])) {
                        $content = '/file/show/' . $message['file_id'];
                    }
                    
                    $messages[] = [
                        'id' => $message['id'],
                        'fromUserId' => $message['from_user_id'],
                        'toUserId' => $message['to_user_id'],
                        'messageType' => $message['message_type'],
                        'content' => $content,
                        'fileId' => $message['file_id'] ?? 0,
                        'isRead' => $message['is_read'] ?? 0,
                        'createdAt' => $message['created_at'],
                        'fromUser' => $fromUser ? [
                            'id' => $fromUser->id,
                            'username' => $fromUser->username,
                            'realName' => $fromUser->real_name,
                            'avatar' => $fromUser->avatar
                        ] : null
                    ];
                    
                    // 使用WebSocket推送消息
                    $messageData = [
                        'friend_id' => $userId,
                        'message' => [
                            'id' => $message['id'],
                            'fromUserId' => $message['from_user_id'],
                            'toUserId' => $message['to_user_id'],
                            'messageType' => $message['message_type'],
                            'content' => $content,
                            'fileId' => $message['file_id'] ?? 0,
                            'isRead' => $message['is_read'] ?? 0,
                            'createdAt' => $message['created_at'],
                            'fromUser' => [
                                'id' => $fromUser->id,
                                'username' => $fromUser->username,
                                'realName' => $fromUser->real_name,
                                'avatar' => $fromUser->avatar
                            ]
                        ]
                    ];
                    
                    if (class_exists('\\app\\WebSocketHelper')) {
                        \app\WebSocketHelper::pushNewMessage($friendId, $messageData);
                    }
                    
                    $count++;
                }
            } catch (\Exception $e) {
                continue;
            }
        }
        
        if (empty($messages)) {
            return $this->jsonError('图片上传失败', 400);
        }
        
        return $this->jsonSuccess($messages);
    }
    
    public function getUnreadCount()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $count = Db::name('chat_messages')
            ->where('to_user_id', $userId)
            ->where('is_read', 0)
            ->count();
        
        return $this->jsonSuccess($count);
    }
    
    public function getNotifications(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        // 确保notifications表有product_name字段
        $columns = Db::query("SHOW COLUMNS FROM notifications LIKE 'product_name'");
        if (empty($columns)) {
            Db::execute("ALTER TABLE notifications ADD COLUMN product_name VARCHAR(255) DEFAULT NULL AFTER link");
        }
        
        $page = $request->get('page', 1);
        $userId = $this->getUserId();
        
        $notifications = Db::name('notifications')
            ->where('user_id', $userId)
            ->order('created_at', 'desc')
            ->page($page, 20)
            ->select();
        
        $data = [];
        foreach ($notifications as $notification) {
            $data[] = [
                'id' => $notification['id'],
                'userId' => $notification['user_id'],
                'title' => $notification['title'],
                'content' => $notification['content'],
                'type' => $notification['type'],
                'link' => $notification['link'],
                'product_name' => $notification['product_name'] ?? '',
                'isRead' => $notification['is_read'],
                'createdAt' => $notification['created_at']
            ];
        }
        
        return $this->jsonSuccess($data);
    }
    
    public function markRead(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $id = $request->post('id', 0);
        $userId = $this->getUserId();
        
        if ($id > 0) {
            Db::name('notifications')
                ->where('id', $id)
                ->where('user_id', $userId)
                ->update(['is_read' => 1]);
        } else {
            Db::name('notifications')
                ->where('user_id', $userId)
                ->update(['is_read' => 1]);
        }
        
        return $this->jsonSuccess(null, '标记成功');
    }
    
    public function getInvestors()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $investors = Db::name('investors')
            ->alias('i')
            ->join('users u', 'i.investor_id = u.id')
            ->where('i.manager_id', $userId)
            ->field('i.*, u.username, u.real_name, u.phone, u.email')
            ->select();
        
        $data = [];
        foreach ($investors as $investor) {
            $data[] = [
                'id' => $investor['id'],
                'investorId' => $investor['investor_id'],
                'managerId' => $investor['manager_id'],
                'shareRatio' => (float)$investor['share_ratio'],
                'startDate' => $investor['start_date'],
                'notes' => $investor['notes'],
                'status' => $investor['status'],
                'username' => $investor['username'],
                'realName' => $investor['real_name'],
                'phone' => $investor['phone'],
                'email' => $investor['email'],
                'totalShares' => 0,
                'principal' => 0,
                'totalAsset' => 0,
                'profit' => 0,
                'createdAt' => $investor['created_at']
            ];
        }
        
        return $this->jsonSuccess($data);
    }
    
    public function getFundRecords()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $records = Db::name('personal_invest')
            ->where('investor_id', $userId)
            ->select();
        
        $data = [];
        foreach ($records as $record) {
            $manager = Users::find($record['manager_id']);
            
            $data[] = [
                'managerId' => $record['manager_id'],
                'username' => $manager ? $manager->username : '',
                'realName' => $manager ? $manager->real_name : '',
                'principal' => (float)$record['principal'],
                'shares' => (float)$record['shares'],
                'totalAsset' => (float)($record['total_asset'] ?? 0),
                'profit' => (float)(($record['total_asset'] ?? 0) - $record['principal'])
            ];
        }
        
        return $this->jsonSuccess($data);
    }
    
    public function submitFeedback(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $title = $request->post('title');
        $content = $request->post('content');
        $type = $request->post('type', 'other');
        $userId = $this->getUserId();
        
        if (empty($title) || empty($content)) {
            return $this->jsonError('请填写完整信息');
        }
        
        Db::name('feedback')->insert([
            'user_id' => $userId,
            'title' => $title,
            'content' => $content,
            'type' => $type,
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s')
        ]);
        
        return $this->jsonSuccess(null, '提交成功');
    }
    
    public function getFeedbackList(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        $user = Users::find($userId);
        $isAdmin = ($user->role ?? '') === 'admin';
        
        $query = Db::name('feedback')
            ->alias('f')
            ->leftJoin('users u', 'f.user_id = u.id')
            ->field('f.*, u.username, u.real_name');
        
        if (!$isAdmin) {
            $query->where('f.user_id', $userId);
        }
        
        $feedbackList = $query->order('f.created_at', 'desc')->select()->toArray();
        
        $data = [];
        foreach ($feedbackList as $item) {
            $data[] = [
                'id' => $item['id'],
                'userId' => $item['user_id'],
                'username' => $item['username'] ?? '',
                'realName' => $item['real_name'] ?? '',
                'title' => $item['title'],
                'content' => $item['content'],
                'type' => $item['type'],
                'status' => $item['status'],
                'adminReply' => $item['admin_reply'] ?? '',
                'repliedAt' => $item['replied_at'] ?? '',
                'createdAt' => $item['created_at']
            ];
        }
        
        return $this->jsonSuccess($data);
    }
    
    public function getFeedbackDetail(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $feedbackId = intval($request->get('id', 0));
        if ($feedbackId <= 0) {
            return $this->jsonError('参数错误');
        }
        
        $userId = $this->getUserId();
        $user = Users::find($userId);
        $isAdmin = ($user->role ?? '') === 'admin';
        
        $query = Db::name('feedback')
            ->alias('f')
            ->leftJoin('users u', 'f.user_id = u.id')
            ->field('f.*, u.username, u.real_name')
            ->where('f.id', $feedbackId);
        
        if (!$isAdmin) {
            $query->where('f.user_id', $userId);
        }
        
        $feedback = $query->find();
        if (!$feedback) {
            return $this->jsonError('反馈不存在');
        }
        
        $data = [
            'id' => $feedback['id'],
            'userId' => $feedback['user_id'],
            'username' => $feedback['username'] ?? '',
            'realName' => $feedback['real_name'] ?? '',
            'title' => $feedback['title'],
            'content' => $feedback['content'],
            'type' => $feedback['type'],
            'status' => $feedback['status'],
            'adminReply' => $feedback['admin_reply'] ?? '',
            'repliedAt' => $feedback['replied_at'] ?? '',
            'createdAt' => $feedback['created_at']
        ];
        
        return $this->jsonSuccess($data);
    }
    
    public function verifySecondPassword(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $secondPassword = $request->post('second_password', '');
        $userId = $this->getUserId();
        $user = Users::find($userId);
        
        if (!$user) {
            return $this->jsonError('用户不存在');
        }
        
        if (empty($user->second_password)) {
            return $this->jsonSuccess(null, '无需二次密码');
        }
        
        if (!verifyPassword($secondPassword, $user->second_password)) {
            return $this->jsonError('二次密码错误');
        }
        
        return $this->jsonSuccess(null, '验证成功');
    }
    
    public function setSecondPassword(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $secondPassword = $request->post('second_password', '');
        $confirmSecondPassword = $request->post('confirm_second_password', '');
        
        $userId = $this->getUserId();
        $user = Users::find($userId);
        
        if (!$user) {
            return $this->jsonError('用户不存在');
        }
        
        if (!preg_match('/^\d{6}$/', $secondPassword)) {
            return $this->jsonError('二次密码必须是 6 位纯数字！');
        }
        
        if ($secondPassword !== $confirmSecondPassword) {
            return $this->jsonError('两次输入的二次密码不一致！');
        }
        
        $user->second_password = hashPassword($secondPassword);
        $user->updated_at = date('Y-m-d H:i:s');
        $user->save();
        
        return $this->jsonSuccess(null, '二次密码设置成功！');
    }
    
    public function changeSecondPassword(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $currentSecondPassword = $request->post('current_second_password', '');
        $newSecondPassword = $request->post('second_password', '');
        $confirmSecondPassword = $request->post('confirm_second_password', '');
        
        $userId = $this->getUserId();
        $user = Users::find($userId);
        
        if (!$user) {
            return $this->jsonError('用户不存在');
        }
        
        if (!verifyPassword($currentSecondPassword, $user->second_password)) {
            return $this->jsonError('当前二次密码错误！');
        }
        
        if (!preg_match('/^\d{6}$/', $newSecondPassword)) {
            return $this->jsonError('新二次密码必须是 6 位纯数字！');
        }
        
        if ($newSecondPassword !== $confirmSecondPassword) {
            return $this->jsonError('两次输入的新二次密码不一致！');
        }
        
        $user->second_password = hashPassword($newSecondPassword);
        $user->updated_at = date('Y-m-d H:i:s');
        $user->save();
        
        return $this->jsonSuccess(null, '二次密码修改成功！');
    }
    
    protected function getPushGroup()
    {
        $userId = $this->getUserId();
        if ($userId > 0) {
            $group = Db::name('users')->where('id', $userId)->value('push_group');
            if (in_array($group, ['test', 'early', 'formal'], true)) {
                return $group;
            }
        }
        return 'formal';
    }

    protected function getVisibleAppVersion()
    {
        $group = $this->getPushGroup();
        return Db::name('app_versions')
            ->where('status', 1)
            ->where('platform', 'in', ['android', 'both'])
            ->where('push_' . $group, 1)
            ->order('version_code', 'desc')
            ->order('id', 'desc')
            ->find();
    }

    public function getAppInfo()
    {
        $version = $this->getVisibleAppVersion();
        
        if (!$version) {
            return $this->jsonSuccess([
                'id' => 0,
                'version' => '1.0.0',
                'versionCode' => 1,
                'updateContent' => '',
                'filePath' => '',
                'originalName' => '',
                'status' => 0,
                'forceUpdate' => 0,
                'createdAt' => ''
            ]);
        }
        
        return $this->jsonSuccess([
            'id' => $version['id'],
            'version' => $version['version'],
            'versionCode' => $version['version_code'],
            'updateContent' => $version['update_log'] ?? '',
            'filePath' => $version['file_path'] ?? '',
            'originalName' => $version['oss_path'] ?? '',
            'status' => $version['status'],
            'forceUpdate' => $version['is_force'] ?? 0,
            'createdAt' => $version['created_at']
        ]);
    }
    
    public function downloadApp()
    {
        $versionId = intval(request()->get('id', 0));
        if ($versionId > 0) {
            $latestApp = Db::table('app_versions')
                ->where('id', $versionId)
                ->where('status', 1)
                ->find();
        } else {
            $latestApp = Db::table('app_versions')
                ->where('status', 1)
                ->order('version_code', 'desc')
                ->order('id', 'desc')
                ->find();
        }
        
        if (!$latestApp) {
            echo '暂无可下载的APP版本';
            exit;
        }
        
        $fileName = 'app_v' . $latestApp['version'];
        if (stripos($latestApp['platform'], 'ios') !== false) {
            $fileName .= '.ipa';
        } else {
            $fileName .= '.apk';
        }
        
        $filePath = $latestApp['file_path'];
        
        if (str_starts_with($filePath, 'http')) {
            try {
                $ossPath = $filePath;
                if (strpos($ossPath, 'http://') === 0 || strpos($ossPath, 'https://') === 0) {
                    $urlParts = parse_url($ossPath);
                    $ossPath = ltrim($urlParts['path'], '/');
                }
                
                $tempDir = root_path('runtime') . 'temp/';
                if (!is_dir($tempDir)) {
                    mkdir($tempDir, 0755, true);
                }
                
                $tempFilePath = $tempDir . 'app_download_' . time() . '_' . rand(1000, 9999);
                
                $result = \app\service\OssService::downloadFromOss($ossPath, $tempFilePath, false);
                
                if ($result['success'] && file_exists($tempFilePath)) {
                    if (ob_get_level()) {
                        ob_end_clean();
                    }
                    
                    header('Content-Type: application/vnd.android.package-archive');
                    header('Content-Disposition: attachment; filename="' . $fileName . '"');
                    header('Content-Length: ' . filesize($tempFilePath));
                    header('Pragma: public');
                    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
                    header('Expires: 0');
                    
                    readfile($tempFilePath);
                    
                    @unlink($tempFilePath);
                    exit;
                } else {
                    @unlink($tempFilePath);
                    echo '文件下载失败：' . ($result['message'] ?? '未知错误');
                    exit;
                }
            } catch (\Exception $e) {
                echo '下载异常：' . $e->getMessage();
                exit;
            }
        }
        
        $localFilePath = root_path('public') . $latestApp['file_path'];
        if (!file_exists($localFilePath)) {
            echo 'APP文件不存在';
            exit;
        }
        
        if (ob_get_level()) {
            ob_end_clean();
        }
        
        header('Content-Type: application/vnd.android.package-archive');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Content-Length: ' . filesize($localFilePath));
        header('Pragma: public');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Expires: 0');
        
        readfile($localFilePath);
        exit;
    }
    
    public function getMyDividends()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $latestNetValue = Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'desc')
            ->find();
        $netValueTotalAsset = $latestNetValue ? floatval($latestNetValue['total_asset']) : 0;
        
        $investorRecords = Db::table('profit_sharing')
            ->alias('ps')
            ->join('users u', 'ps.investor_id = u.id')
            ->where('ps.manager_id', $userId)
            ->field('ps.*, u.username, u.real_name')
            ->order('ps.created_at', 'desc')
            ->select()
            ->toArray();
        
        $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;
        $investorTotalAssetSum = 0;
        
        foreach ($investorRecords as &$record) {
            $startDate = $record['start_date'];
            $investorId = $record['investor_id'];
            $shareRatio = floatval($record['share_ratio']) / 100;
            
            $amountIn = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->where('transfer_date', '>=', $startDate)
                ->sum('amount');
            
            $amountOut = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->where('transfer_date', '>=', $startDate)
                ->sum('amount');
            
            $sharesIn = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->where('transfer_date', '>=', $startDate)
                ->sum('shares');
            
            $sharesOut = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->where('transfer_date', '>=', $startDate)
                ->sum('shares');
            
            $principal = floatval($amountIn) - floatval($amountOut);
            $totalShares = floatval($sharesIn) - floatval($sharesOut);
            
            $assetRecords = $this->getInvestorAssetRecords($userId, $investorId, $startDate, $totalShares, $shareRatio, $principal);
            
            if (!empty($assetRecords)) {
                $latestAsset = $assetRecords[0];
                $record['total_asset'] = $latestAsset['total_asset'];
            } else {
                $record['total_asset'] = 0;
            }
            
            $investorTotalAssetSum += $record['total_asset'];
        }
        unset($record);
        
        $myDividendTotalAsset = $netValueTotalAsset - $investorTotalAssetSum;
        
        return $this->jsonSuccess([
            'total_asset' => $myDividendTotalAsset,
            'profit' => $myDividendTotalAsset,
            'net_value_total' => $netValueTotalAsset,
            'investor_total' => $investorTotalAssetSum
        ]);
    }
    
    private function getInvestorAssetRecords($managerId, $investorId, $startDate, $totalShares, $shareRatio, $principal, $productId = '')
    {
        // 获取产品信息（如果有 product_id）
        $productType = 'A'; // 默认类型A
        $dividendRatio = $shareRatio; // 默认使用传入的分成比例
        $feeRatio = 0;
        
        if ($productId) {
            // 从 product_id 中提取产品名称（去掉前面的数字）
            $productName = preg_replace('/^\d+/', '', $productId);
            $product = Db::table('products')->where('name', $productName)->find();
            
            if ($product) {
                $productType = $product['product_type'];
                if ($productType === 'A') {
                    // 类型A使用分红比例
                    $dividendRatio = floatval($product['dividend_ratio']) / 100;
                } else {
                    // 类型B使用手续费比例
                    $feeRatio = floatval($product['dividend_ratio']) / 100;
                }
            }
        }

        $netValues = Db::table('net_values')
            ->where('user_id', $managerId)
            ->where('value_date', '>=', $startDate)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();

        if (empty($netValues)) {
            return [];
        }

        // 获取该投资人的所有资金记录（按日期升序）
        $transferQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $investorId)    // to_user_id是投资人ID
            ->where('confirmed', 1)
            ->where('transfer_date', '>=', $startDate);
        
        // 如果有 product_id 参数，添加过滤条件
        if ($productId) {
            $transferQuery->where('product_id', $productId);
        }
        
        $transfers = $transferQuery
            ->order('transfer_date', 'asc')
            ->field('transfer_date, transfer_type, shares, amount')
            ->select()
            ->toArray();

        // 按日期分组计算转入金额、转出金额、转入份额
        $amountInByDate = [];
        $amountOutByDate = [];
        $sharesInByDate = [];
        $principalByDate = [];
        foreach ($transfers as $t) {
            $date = $t['transfer_date'];
            if (!isset($amountInByDate[$date])) {
                $amountInByDate[$date] = 0;
                $amountOutByDate[$date] = 0;
                $sharesInByDate[$date] = 0;
                $principalByDate[$date] = 0;
            }
            if ($t['transfer_type'] == 'in') {
                $amountInByDate[$date] += floatval($t['amount']);
                $sharesInByDate[$date] += floatval($t['shares']);
                $principalByDate[$date] += floatval($t['amount']);
            } else {
                $amountOutByDate[$date] += floatval($t['amount']);
                $principalByDate[$date] -= floatval($t['amount']);
            }
        }

        $records = [];
        $previousNetValue = null;
        $previousTotalAsset = null;
        $previousShares = 0;
        $previousPrincipal = 0;
        $stoppedRecording = false;

        foreach ($netValues as $index => $nv) {
            $currentDate = $nv['value_date'];
            $currentNetValue = floatval($nv['net_value']);
            
            // 获取当天的转入转出数据
            $todayAmountIn = isset($amountInByDate[$currentDate]) ? $amountInByDate[$currentDate] : 0;
            $todayAmountOut = isset($amountOutByDate[$currentDate]) ? $amountOutByDate[$currentDate] : 0;
            $todaySharesIn = isset($sharesInByDate[$currentDate]) ? $sharesInByDate[$currentDate] : 0;
            $todayNetPrincipalIn = isset($principalByDate[$currentDate]) ? $principalByDate[$currentDate] : 0;
            
            // 如果有新增转入，恢复记录
            if ($todayAmountIn > 0) {
                $stoppedRecording = false;
            }
            
            // 如果已停止记录，跳过该天
            if ($stoppedRecording) {
                continue;
            }
            
            // 计算当前份额
            $currentShares = $previousShares;
            // 计算当前本金（与份额计算逻辑相同）
            $currentPrincipal = $previousPrincipal;
            
            if ($todayAmountIn > 0 || $todayAmountOut > 0) {
                // 有资金流转
                $netAmount = $todayAmountIn - $todayAmountOut;
                
                if ($netAmount > 0) {
                    // 净流入：份额 = 前一天份额 + 当天新增份额
                    $currentShares = $previousShares + $todaySharesIn;
                    // 净流入：本金 = 前一日本金 + 当天转入金额
                    $currentPrincipal = $previousPrincipal + $todayAmountIn;
                } else if ($netAmount < 0) {
                    // 净流出：份额 = 前一天份额 * (1 - 当天转出金额 / 上一个交易日总资产)
                    // 净流出：本金 = 前一日本金 * (1 - 当天转出金额 / 上一个交易日总资产)
                    if ($previousTotalAsset > 0) {
                        $ratio = 1 - $todayAmountOut / $previousTotalAsset;
                        $currentShares = $previousShares * $ratio;
                        $currentPrincipal = $previousPrincipal * $ratio;
                    }
                }
            }
            
            // 计算基金总资产（份额 * 净值）
            $fundTotalAsset = $currentShares * $currentNetValue;
            
            // 根据产品类型计算投资人总资产
            if ($productType === 'A') {
                // 类型A：总资产 = 本金 + (份额 × 净值 - 本金) × 分红比例
                $fundProfit = $fundTotalAsset - $currentPrincipal;
                $investorProfit = $fundProfit * $dividendRatio;
                $investorTotalAsset = $currentPrincipal + $investorProfit;
            } else {
                // 类型B：总资产 = (份额 × 净值) × (1 - 手续费)
                $investorTotalAsset = $fundTotalAsset * (1 - $feeRatio);
            }

            // 判断份额是否为0（保留2位小数后）
            $isZeroShares = round($currentShares, 2) <= 0;

            $record = [
                'date' => $currentDate,
                'net_value' => $currentNetValue,
                'shares' => round($currentShares, 2),
                'principal' => round($currentPrincipal, 2),
                'total_asset' => $investorTotalAsset,
                'daily_profit' => null,
                'daily_rate' => null,
            ];

            // 计算日盈亏和日收益率（第一天不计算）
            if ($previousNetValue !== null && $previousTotalAsset !== null) {
                $dailyProfit = $investorTotalAsset - $previousTotalAsset - $todayNetPrincipalIn;
                
                $dailyRate = $previousTotalAsset > 0
                    ? round($dailyProfit / $previousTotalAsset * 100, 2)
                    : 0;
                
                $record['daily_profit'] = $dailyProfit;
                $record['daily_rate'] = $dailyRate;
            }

            $records[] = $record;

            // 如果份额为0，停止后续记录（当天记录，从第二天起不再记录）
            if ($isZeroShares) {
                $stoppedRecording = true;
            }

            $previousNetValue = $currentNetValue;
            $previousTotalAsset = $investorTotalAsset;
            $previousShares = $currentShares;
            $previousPrincipal = $currentPrincipal;
        }

        // 倒序排列（最新的在前面）
        return array_reverse($records);
    }

    public function deleteAsset(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $assetId = intval($request->post('asset_id', 0));
        $userId = $this->getUserId();

        if ($assetId <= 0) {
            return $this->jsonError('无效的资产记录ID');
        }

        $asset = Assets::where('id', $assetId)
            ->where('user_id', $userId)
            ->find();

        if (!$asset) {
            return $this->jsonError('资产记录不存在');
        }

        $asset->delete();

        return $this->jsonSuccess(null, '删除成功');
    }
    
    public function getSystemConfig()
    {
        $configs = Db::table('system_config')->select()->toArray();
        $settings = [];
        foreach ($configs as $config) {
            $settings[$config['config_key']] = $config['config_value'];
        }
        
        $currentYear = date('Y');
        $icpStartYear = $settings['icp_start_year'] ?? $currentYear;
        $yearRange = $icpStartYear == $currentYear ? $currentYear : $icpStartYear . '-' . $currentYear;
        
        return $this->jsonSuccess([
            'settings' => $settings,
            'year_range' => $yearRange
        ]);
    }
    
    public function updateFriendRemark(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $friendId = $request->post('friend_id', 0);
        $remark = $request->post('remark', '');
        
        if ($friendId <= 0) {
            return $this->jsonError('好友ID无效');
        }
        
        $userId = $this->getUserId();
        
        // 先尝试查找用户作为user_id的记录
        $userFriend = Db::table('user_friends')
            ->where('user_id', $userId)
            ->where('friend_id', $friendId)
            ->where('status', 'accepted')
            ->find();
        
        if ($userFriend) {
            // 如果找到，更新这个记录的remark
            Db::table('user_friends')
                ->where('id', $userFriend['id'])
                ->update(['remark' => $remark]);
        } else {
            // 如果没找到，查找用户作为friend_id的记录
            $userFriend = Db::table('user_friends')
                ->where('user_id', $friendId)
                ->where('friend_id', $userId)
                ->where('status', 'accepted')
                ->find();
            
            if (!$userFriend) {
                return $this->jsonError('好友关系不存在');
            }
            
            // 这种情况下，我们需要确保有一条用户作为user_id的记录
            // 检查是否已经存在
            $existing = Db::table('user_friends')
                ->where('user_id', $userId)
                ->where('friend_id', $friendId)
                ->find();
            
            if (!$existing) {
                // 创建新记录
                Db::table('user_friends')->insert([
                    'user_id' => $userId,
                    'friend_id' => $friendId,
                    'status' => 'accepted',
                    'remark' => $remark,
                    'created_at' => date('Y-m-d H:i:s')
                ]);
            } else {
                // 更新已有的记录
                Db::table('user_friends')
                    ->where('id', $existing['id'])
                    ->update(['remark' => $remark]);
            }
        }
        
        return $this->jsonSuccess(null, '保存成功');
    }
    
    public function setFriendMute(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $friendId = $request->post('friend_id', 0);
        $mute = $request->post('mute', 0);
        
        if ($friendId <= 0) {
            return $this->jsonError('好友ID无效');
        }
        
        $userId = $this->getUserId();
        
        // 先尝试查找用户作为user_id的记录
        $userFriend = Db::table('user_friends')
            ->where('user_id', $userId)
            ->where('friend_id', $friendId)
            ->where('status', 'accepted')
            ->find();
        
        if ($userFriend) {
            // 如果找到，更新这个记录的mute
            Db::table('user_friends')
                ->where('id', $userFriend['id'])
                ->update(['mute' => $mute]);
        } else {
            // 如果没找到，查找用户作为friend_id的记录
            $userFriend = Db::table('user_friends')
                ->where('user_id', $friendId)
                ->where('friend_id', $userId)
                ->where('status', 'accepted')
                ->find();
            
            if (!$userFriend) {
                return $this->jsonError('好友关系不存在');
            }
            
            // 这种情况下，我们需要确保有一条用户作为user_id的记录
            $existing = Db::table('user_friends')
                ->where('user_id', $userId)
                ->where('friend_id', $friendId)
                ->find();
            
            if (!$existing) {
                // 创建新记录
                Db::table('user_friends')->insert([
                    'user_id' => $userId,
                    'friend_id' => $friendId,
                    'status' => 'accepted',
                    'mute' => $mute,
                    'created_at' => date('Y-m-d H:i:s')
                ]);
            } else {
                // 更新已有的记录
                Db::table('user_friends')
                    ->where('id', $existing['id'])
                    ->update(['mute' => $mute]);
            }
        }
        
        return $this->jsonSuccess(['mute' => $mute], '保存成功');
    }
    
    public function getFriendMute(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $friendId = $request->get('friend_id', 0);
        
        if ($friendId <= 0) {
            return $this->jsonError('好友ID无效');
        }
        
        $userId = $this->getUserId();
        
        // 先尝试查找用户作为user_id的记录
        $userFriend = Db::table('user_friends')
            ->where('user_id', $userId)
            ->where('friend_id', $friendId)
            ->where('status', 'accepted')
            ->find();
        
        if (!$userFriend) {
            // 如果没找到，查找用户作为friend_id的记录
            $userFriend = Db::table('user_friends')
                ->where('user_id', $friendId)
                ->where('friend_id', $userId)
                ->where('status', 'accepted')
                ->find();
        }
        
        $mute = 0;
        if ($userFriend) {
            $mute = $userFriend['mute'] ?? 0;
        }
        
        return $this->jsonSuccess(['mute' => $mute]);
    }
    
    public function investorAsset(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $managerId = $this->getUserId();
        $investorId = intval($request->get('id', 0));
        $transferDate = $request->get('date', date('Y-m-d'));
        
        if ($investorId <= 0) {
            return $this->jsonSuccess([
                'total_asset' => 0,
                'previous_date' => null
            ]);
        }
        
        // 查询投资关系
        $profitSharing = Db::table('profit_sharing')
            ->where('manager_id', $managerId)
            ->where('investor_id', $investorId)
            ->where('status', 'active')
            ->find();
        
        if (!$profitSharing) {
            return $this->jsonSuccess([
                'total_asset' => 0,
                'previous_date' => null
            ]);
        }
        
        $startDate = $profitSharing['start_date'];
        $shareRatio = floatval($profitSharing['share_ratio']) / 100;
        
        // 使用getInvestorAssetRecords获取资产记录
        // 先计算本金和总份额
        $amountIn = Db::table('transfers')
            ->where('from_user_id', $managerId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('amount');
        
        $amountOut = Db::table('transfers')
            ->where('from_user_id', $managerId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->where('transfer_date', '>=', $startDate)
            ->sum('amount');
        
        $sharesIn = Db::table('transfers')
            ->where('from_user_id', $managerId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('shares');
        
        $sharesOut = Db::table('transfers')
            ->where('from_user_id', $managerId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->where('transfer_date', '>=', $startDate)
            ->sum('shares');
        
        $principal = floatval($amountIn) - floatval($amountOut);
        $totalShares = floatval($sharesIn) - floatval($sharesOut);
        
        // 获取资产记录
        $assetRecords = $this->getInvestorAssetRecords($managerId, $investorId, $startDate, $totalShares, $shareRatio, $principal);
        
        $totalAsset = 0;
        $previousDate = null;
        
        if (!empty($assetRecords)) {
            // 找到transferDate之前的最新资产记录（不包括transferDate当天）
            foreach ($assetRecords as $record) {
                if ($record['date'] < $transferDate) {
                    $totalAsset = $record['total_asset'];
                    $previousDate = $record['date'];
                    break;
                }
            }
            
            // 如果没有找到transferDate之前的记录，再找等于transferDate的记录
            if ($totalAsset == 0) {
                foreach ($assetRecords as $record) {
                    if ($record['date'] == $transferDate) {
                        $totalAsset = $record['total_asset'];
                        $previousDate = $record['date'];
                        break;
                    }
                }
            }
            
            // 如果还没有找到，使用最新的记录
            if ($totalAsset == 0) {
                $totalAsset = $assetRecords[0]['total_asset'];
                $previousDate = $assetRecords[0]['date'];
            }
        }
        
        return $this->jsonSuccess([
            'total_asset' => round($totalAsset, 2),
            'previous_date' => $previousDate
        ]);
    }

    public function myFundAsset(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $userId = $this->getUserId();
        $managerId = intval($request->get('id', 0));
        $transferDate = $request->get('date', date('Y-m-d'));
        $productId = $request->get('product_id', '');

        if ($managerId <= 0) {
            return $this->jsonSuccess([
                'total_asset' => 0,
                'principal' => 0,
                'shares' => 0,
                'previous_date' => null
            ]);
        }

        // 从产品中获取分红/手续费比例
        $productType = 'A'; // 默认类型A
        $shareRatio = 0.5; // 默认50%
        if ($productId) {
            $productName = preg_replace('/^\d+/', '', $productId);
            $product = Db::table('products')->where('name', $productName)->find();
            if ($product) {
                $productType = $product['product_type'];
                if ($productType === 'A') {
                    $shareRatio = floatval($product['dividend_ratio']) / 100;
                }
            }
        }
        
        // 从资金记录中获取最早的日期作为开始日期（和PersonalInvest.php的detail方法一样）
        $earliestTransferQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('confirmed', 1);
        
        if ($productId) {
            $earliestTransferQuery->where('product_id', $productId);
        }
        
        $earliestTransfer = $earliestTransferQuery
            ->order('transfer_date', 'asc')
            ->find();
        
        $profitSharing = Db::table('profit_sharing')
            ->where('manager_id', $managerId)
            ->where('investor_id', $userId)
            ->where('status', 'active')
            ->find();
        
        $startDate = $earliestTransfer ? $earliestTransfer['transfer_date'] : ($profitSharing ? $profitSharing['start_date'] : '-');
        
        if ($startDate == '-') {
            return $this->jsonSuccess([
                'total_asset' => 0,
                'principal' => 0,
                'shares' => 0,
                'previous_date' => null
            ]);
        }

        // 构建查询条件（和PersonalInvest.php的detail方法一样）
        $amountInQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('confirmed', 1)
            ->where('transfer_type', 'in');

        $amountOutQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('confirmed', 1)
            ->where('transfer_type', 'out');

        $sharesInQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('confirmed', 1)
            ->where('transfer_type', 'in');

        $sharesOutQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('confirmed', 1)
            ->where('transfer_type', 'out');
        
        // 如果有 product_id 参数，添加产品过滤条件
        if ($productId) {
            $amountInQuery->where('product_id', $productId);
            $amountOutQuery->where('product_id', $productId);
            $sharesInQuery->where('product_id', $productId);
            $sharesOutQuery->where('product_id', $productId);
        }

        $amountIn = $amountInQuery->sum('amount');
        $amountOut = $amountOutQuery->sum('amount');
        $sharesIn = $sharesInQuery->sum('shares');
        $sharesOut = $sharesOutQuery->sum('shares');

        $principal = floatval($amountIn) - floatval($amountOut);
        $totalShares = floatval($sharesIn) - floatval($sharesOut);

        $assetRecords = $this->getInvestorAssetRecords($managerId, $userId, $startDate, $totalShares, $shareRatio, $principal, $productId);

        $totalAsset = 0;
        $previousDate = null;

        if (!empty($assetRecords)) {
            foreach ($assetRecords as $record) {
                if ($record['date'] < $transferDate) {
                    $totalAsset = $record['total_asset'];
                    $previousDate = $record['date'];
                    break;
                }
            }
            if ($totalAsset == 0) {
                foreach ($assetRecords as $record) {
                    if ($record['date'] == $transferDate) {
                        $totalAsset = $record['total_asset'];
                        $previousDate = $record['date'];
                        break;
                    }
                }
            }
            if ($totalAsset == 0) {
                $totalAsset = $assetRecords[0]['total_asset'];
                $previousDate = $assetRecords[0]['date'];
            }
        }

        return $this->jsonSuccess([
            'total_asset' => round($totalAsset, 2),
            'principal' => round($principal, 2),
            'shares' => round($totalShares, 2),
            'previous_date' => $previousDate
        ]);
    }
    
    public function getMyInvestors()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $investors = Db::table('profit_sharing')
            ->alias('ps')
            ->join('users u', 'ps.investor_id = u.id')
            ->where('ps.manager_id', $userId)
            ->field('ps.*, u.username, u.real_name, u.phone, u.email')
            ->order('ps.created_at', 'desc')
            ->select()
            ->toArray();

        $data = [];
        foreach ($investors as $investor) {
            $earliestTransfer = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investor['investor_id'])
                ->where('confirmed', 1)
                ->order('transfer_date', 'asc')
                ->find();
            $investor['earliest_transfer_date'] = $earliestTransfer ? $earliestTransfer['transfer_date'] : null;

            $startDate = $investor['start_date'];
            $sharesIn = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investor['investor_id'])
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->where('transfer_date', '>=', $startDate)
                ->sum('shares');

            $sharesOut = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investor['investor_id'])
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->where('transfer_date', '>=', $startDate)
                ->sum('shares');

            $investor['total_shares'] = $sharesIn - $sharesOut;
            
            $shareRatio = floatval($investor['share_ratio']) / 100;
            
            $amountIn = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investor['investor_id'])
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->where('transfer_date', '>=', $startDate)
                ->sum('amount');

            $amountOut = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investor['investor_id'])
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->where('transfer_date', '>=', $startDate)
                ->sum('amount');

            $principal = floatval($amountIn) - floatval($amountOut);
            $totalShares = floatval($investor['total_shares']);
            
            $assetRecords = $this->getInvestorAssetRecords($userId, $investor['investor_id'], $startDate, $totalShares, $shareRatio, $principal);
            
            if (!empty($assetRecords)) {
                $latestAsset = $assetRecords[0];
                $data[] = [
                    'id' => $investor['id'],
                    'investor_id' => $investor['investor_id'],
                    'manager_id' => $investor['manager_id'],
                    'username' => $investor['username'],
                    'real_name' => $investor['real_name'],
                    'phone' => $investor['phone'],
                    'email' => $investor['email'],
                    'start_date' => $investor['start_date'],
                    'share_ratio' => floatval($investor['share_ratio']),
                    'status' => $investor['status'],
                    'principal' => $latestAsset['principal'],
                    'total_shares' => $latestAsset['shares'],
                    'total_asset' => $latestAsset['total_asset'],
                    'profit' => $latestAsset['total_asset'] - $latestAsset['principal'],
                    'created_at' => $investor['created_at']
                ];
            } else {
                $data[] = [
                    'id' => $investor['id'],
                    'investor_id' => $investor['investor_id'],
                    'manager_id' => $investor['manager_id'],
                    'username' => $investor['username'],
                    'real_name' => $investor['real_name'],
                    'phone' => $investor['phone'],
                    'email' => $investor['email'],
                    'start_date' => $investor['start_date'],
                    'share_ratio' => floatval($investor['share_ratio']),
                    'status' => $investor['status'],
                    'principal' => $principal,
                    'total_shares' => $totalShares,
                    'total_asset' => 0,
                    'profit' => 0,
                    'created_at' => $investor['created_at']
                ];
            }
        }
        
        return $this->jsonSuccess($data);
    }
    
    public function getInvestRecords()
    {
        return $this->getMyFundRecords();
    }

    public function getMyFundRecords()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $userId = $this->getUserId();

        // 投资记录：按投资用户+产品名称分组（和网站一致）
        $transfers = Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u', 't.to_user_id = u.id')
            ->where('t.from_user_id', $userId)
            ->where('t.confirmed', 1)
            ->where('t.product_id', 'not null')
            ->where('t.product_id', '<>', '')
            ->field('t.to_user_id as investor_id, t.product_id, u.username, u.real_name')
            ->group('t.to_user_id, t.product_id')
            ->order('t.transfer_date', 'desc')
            ->select()
            ->toArray();

        $latestNetValue = Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'desc')
            ->find();

        $investorRecords = [];
        foreach ($transfers as $transfer) {
            $investorId = $transfer['investor_id'];
            $productId = $transfer['product_id'];

            $profitSharing = Db::table('profit_sharing')
                ->where('manager_id', $userId)
                ->where('investor_id', $investorId)
                ->where('status', 'active')
                ->order('start_date', 'desc')
                ->find();

            if (!$profitSharing) {
                continue;
            }

            $startDate = $profitSharing['start_date'];
            $shareRatio = 0.5;
            if ($productId) {
                $productName = preg_replace('/^\d+/', '', $productId);
                $product = Db::table('products')->where('name', $productName)->find();
                if ($product && $product['product_type'] === 'A') {
                    $shareRatio = floatval($product['dividend_ratio']) / 100;
                }
            }

            $amountIn = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->where('transfer_date', '>=', $startDate)
                ->sum('amount');

            $amountOut = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->where('transfer_date', '>=', $startDate)
                ->sum('amount');

            $sharesIn = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->where('transfer_date', '>=', $startDate)
                ->sum('shares');

            $sharesOut = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->where('transfer_date', '>=', $startDate)
                ->sum('shares');

            $principal = floatval($amountIn) - floatval($amountOut);
            $totalShares = floatval($sharesIn) - floatval($sharesOut);

            $assetRecords = $this->getInvestorAssetRecords($userId, $investorId, $startDate, $totalShares, $shareRatio, $principal, $productId);

            $record = [
                'investor_id' => $investorId,
                'product_id' => $productId,
                'username' => $transfer['username'],
                'real_name' => $transfer['real_name'],
                'shares' => 0,
                'principal' => 0,
                'total_asset' => 0,
                'profit' => 0
            ];

            if (!empty($assetRecords)) {
                $latestAsset = $assetRecords[0];
                $record['shares'] = $latestAsset['shares'];
                $record['principal'] = $latestAsset['principal'];
                $record['total_asset'] = $latestAsset['total_asset'];
                $record['profit'] = $latestAsset['total_asset'] - $latestAsset['principal'];
            }

            $investorRecords[] = $record;
        }

        // 排序：本账号在最前面
        usort($investorRecords, function($a, $b) use ($userId) {
            $aIsSelf = ($a['investor_id'] == $userId);
            $bIsSelf = ($b['investor_id'] == $userId);
            if ($aIsSelf && !$bIsSelf) return -1;
            if (!$aIsSelf && $bIsSelf) return 1;
            if ($a['investor_id'] != $b['investor_id']) return $a['investor_id'] - $b['investor_id'];
            return strcmp($a['product_id'], $b['product_id']);
        });

        return $this->jsonSuccess($investorRecords);
    }

    public function getHoldings()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        // 查询当前用户作为投资人的基金经理（包含自己）
        // 对应网站"对外投资"页面顶部卡片统计数据
        $managerIds = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('confirmed', 1)
            ->group('from_user_id')
            ->column('from_user_id');
        
        $holdings = [];
        
        if (!empty($managerIds)) {
            foreach ($managerIds as $managerId) {
                $manager = Db::table('users')->where('id', $managerId)->field('id, username, real_name')->find();
                if ($manager) {
                    $profitSharing = Db::table('profit_sharing')
                        ->where('manager_id', $managerId)
                        ->where('investor_id', $userId)
                        ->where('status', 'active')
                        ->find();
                    $shareRatio = $profitSharing ? floatval($profitSharing['share_ratio']) / 100 : 1;
                    $startDate = $profitSharing ? $profitSharing['start_date'] : '1970-01-01';
                    
                    $amountIn = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'in')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('amount');
                    
                    $amountOut = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'out')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('amount');
                    
                    $sharesIn = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'in')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('shares');
                    
                    $sharesOut = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'out')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('shares');
                    
                    $principal = floatval($amountIn) - floatval($amountOut);
                    $shares = floatval($sharesIn) - floatval($sharesOut);
                    
                    $assetRecords = $this->getInvestorAssetRecords($managerId, $userId, $startDate, $shares, $shareRatio, $principal);
                    
                    if (!empty($assetRecords)) {
                        $latestAsset = $assetRecords[0];
                        $holdings[] = [
                            'manager_id' => $managerId,
                            'real_name' => $manager['real_name'],
                            'username' => $manager['username'],
                            'principal' => $latestAsset['principal'],
                            'shares' => $latestAsset['shares'],
                            'total_asset' => $latestAsset['total_asset'],
                            'profit' => $latestAsset['total_asset'] - $latestAsset['principal']
                        ];
                    } else {
                        $latestNetValue = Db::table('net_values')
                            ->where('user_id', $managerId)
                            ->order('value_date', 'desc')
                            ->find();
                        $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;
                        
                        $totalAsset = $shares * $currentNetValue;
                        $fundProfit = $totalAsset - $principal;
                        $investorProfit = $fundProfit * $shareRatio;
                        $investorTotalAsset = $principal + $investorProfit;
                        
                        $holdings[] = [
                            'manager_id' => $managerId,
                            'real_name' => $manager['real_name'],
                            'username' => $manager['username'],
                            'principal' => $principal,
                            'shares' => $shares,
                            'total_asset' => $investorTotalAsset,
                            'profit' => $investorProfit
                        ];
                    }
                }
            }
        }
        
        return $this->jsonSuccess($holdings);
    }
    
    public function getProfitDetail()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        // 先刷新资产数据，确保所有收益数据都是最新的
        try {
            \app\service\AssetRefreshService::refreshAllData($userId);
        } catch (\Exception $e) {
            // 忽略刷新错误，继续返回现有数据
        }
        
        $allAssets = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'asc')
            ->select()
            ->toArray();
        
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
            $prevAsset = $asset;
        }
        
        $dailyProfitData = $this->calculateDailyProfit($allAssetsWithDailyProfit);
        $monthlyProfitData = $this->calculateMonthlyProfitList($allAssetsWithDailyProfit);
        $yearlyProfitData = $this->calculateYearlyProfitList($allAssetsWithDailyProfit);
        
        return $this->jsonSuccess([
            'dailyProfitData' => $dailyProfitData,
            'monthlyProfitData' => $monthlyProfitData,
            'yearlyProfitData' => $yearlyProfitData
        ]);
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
                'profit' => $asset['calculated_daily_profit'] ?? $asset['daily_profit']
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
            
            $dailyProfit = isset($asset['calculated_daily_profit']) ? $asset['calculated_daily_profit'] : $asset['daily_profit'];
            $monthlyData[$yearMonth]['profit'] += $dailyProfit;
            $monthlyData[$yearMonth]['days']++;
        }
        
        krsort($monthlyData);
        
        return array_values($monthlyData);
    }
    
    private function calculateYearlyProfitList($assets)
    {
        $yearlyProfits = [];
        
        foreach ($assets as $asset) {
            $year = substr($asset['asset_date'], 0, 4);
            
            if (!isset($yearlyProfits[$year])) {
                $yearlyProfits[$year] = [
                    'year' => $year,
                    'profit' => 0
                ];
            }
            
            $dailyProfit = isset($asset['calculated_daily_profit']) ? $asset['calculated_daily_profit'] : $asset['daily_profit'];
            $yearlyProfits[$year]['profit'] += $dailyProfit;
        }
        
        krsort($yearlyProfits);
        
        return array_values($yearlyProfits);
    }
    
    public function getPersonalInvestStats()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        // 完全复制网站 PersonalInvest.php 的按基金经理+产品分组逻辑
        $transfers = Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u', 't.from_user_id = u.id')
            ->where('t.to_user_id', $userId)
            ->where('t.confirmed', 1)
            ->where('t.product_id', 'not null')
            ->where('t.product_id', '<>', '')
            ->field('t.from_user_id as manager_id, t.product_id, u.username, u.real_name')
            ->group('t.from_user_id, t.product_id')
            ->order('t.transfer_date', 'desc')
            ->select()
            ->toArray();

        $totalAsset = 0;
        $totalPrincipal = 0;
        $totalProfit = 0;
        $totalDailyProfit = 0;

        foreach ($transfers as $transfer) {
            $managerId = $transfer['manager_id'];
            $productId = $transfer['product_id'];
            $manager = Db::table('users')->where('id', $managerId)->field('id, username, real_name')->find();

            if (!$manager) {
                continue;
            }

            // 获取分成比例和开始日期
            $profitSharing = Db::table('profit_sharing')
                ->where('manager_id', $managerId)
                ->where('investor_id', $userId)
                ->where('status', 'active')
                ->order('start_date', 'desc')
                ->find();

            if (!$profitSharing) {
                continue;
            }

            $startDate = $profitSharing['start_date'];
            // 从产品中获取分红/手续费比例
            $shareRatio = 0.5; // 默认50%
            if ($productId) {
                $productName = preg_replace('/^\d+/', '', $productId);
                $product = Db::table('products')->where('name', $productName)->find();
                if ($product && $product['product_type'] === 'A') {
                    $shareRatio = floatval($product['dividend_ratio']) / 100;
                }
            }

            // 计算该基金经理该产品的统计数据
            $amountIn = Db::table('transfers')
                ->where('to_user_id', $userId)
                ->where('from_user_id', $managerId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->where('transfer_date', '>=', $startDate)
                ->sum('amount');

            $amountOut = Db::table('transfers')
                ->where('to_user_id', $userId)
                ->where('from_user_id', $managerId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->where('transfer_date', '>=', $startDate)
                ->sum('amount');

            $sharesIn = Db::table('transfers')
                ->where('to_user_id', $userId)
                ->where('from_user_id', $managerId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->where('transfer_date', '>=', $startDate)
                ->sum('shares');

            $sharesOut = Db::table('transfers')
                ->where('to_user_id', $userId)
                ->where('from_user_id', $managerId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->where('transfer_date', '>=', $startDate)
                ->sum('shares');

            $principal = floatval($amountIn) - floatval($amountOut);
            $shares = floatval($sharesIn) - floatval($sharesOut);

            // 从资产记录列表获取最新日期的数据
            $assetRecords = $this->getInvestorAssetRecords($managerId, $userId, $startDate, $shares, $shareRatio, $principal, $productId);

            if (!empty($assetRecords)) {
                $latestAsset = $assetRecords[0];

                // 计算日盈亏
                $dailyProfit = 0;
                if (count($assetRecords) > 1) {
                    $previousAsset = $assetRecords[1];
                    $dailyProfit = $latestAsset['total_asset'] - $previousAsset['total_asset'];
                }

                $totalAsset += $latestAsset['total_asset'];
                $totalPrincipal += $latestAsset['principal'];
                $totalProfit += $latestAsset['total_asset'] - $latestAsset['principal'];
                $totalDailyProfit += $dailyProfit;
            }
        }
        
        return $this->jsonSuccess([
            'total_asset' => $totalAsset,
            'total_principal' => $totalPrincipal,
            'total_profit' => $totalProfit,
            'total_daily_profit' => $totalDailyProfit
        ]);
    }
    
    public function getMyInvestFunds()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $userId = $this->getUserId();

        // 完全复制网站 PersonalInvest.php 的按基金经理+产品分组逻辑
        $transfers = Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u', 't.from_user_id = u.id')
            ->where('t.to_user_id', $userId)
            ->where('t.confirmed', 1)
            ->where('t.product_id', 'not null')
            ->where('t.product_id', '<>', '')
            ->field('t.from_user_id as manager_id, t.product_id, u.username, u.real_name')
            ->group('t.from_user_id, t.product_id')
            ->order('t.transfer_date', 'desc')
            ->select()
            ->toArray();

        $investRecords = [];
        $totalAsset = 0;
        $totalPrincipal = 0;
        $totalProfit = 0;
        $totalDailyProfit = 0;

        foreach ($transfers as $transfer) {
            $managerId = $transfer['manager_id'];
            $productId = $transfer['product_id'];
            $manager = Db::table('users')->where('id', $managerId)->field('id, username, real_name')->find();

            if (!$manager) {
                continue;
            }

            // 获取该基金经理的最新净值
            $latestNetValue = Db::table('net_values')
                ->where('user_id', $managerId)
                ->order('value_date', 'desc')
                ->find();
            $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;

            // 获取分成比例和开始日期
            $profitSharing = Db::table('profit_sharing')
                ->where('manager_id', $managerId)
                ->where('investor_id', $userId)
                ->where('status', 'active')
                ->order('start_date', 'desc')
                ->find();

            if (!$profitSharing) {
                continue;
            }

            $startDate = $profitSharing['start_date'];
            // 从产品中获取分红/手续费比例
            $shareRatio = 0.5; // 默认50%
            $productName = '';
            if ($productId) {
                $productNameRaw = preg_replace('/^\d+/', '', $productId);
                $product = Db::table('products')->where('name', $productNameRaw)->find();
                if ($product) {
                    $productName = $product['name'];
                    $productType = $product['product_type'];
                    if ($productType === 'A') {
                        $shareRatio = floatval($product['dividend_ratio']) / 100;
                    }
                }
            }

            // 计算该基金经理该产品的统计数据
            $amountIn = Db::table('transfers')
                ->where('to_user_id', $userId)
                ->where('from_user_id', $managerId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->where('transfer_date', '>=', $startDate)
                ->sum('amount');

            $amountOut = Db::table('transfers')
                ->where('to_user_id', $userId)
                ->where('from_user_id', $managerId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->where('transfer_date', '>=', $startDate)
                ->sum('amount');

            $sharesIn = Db::table('transfers')
                ->where('to_user_id', $userId)
                ->where('from_user_id', $managerId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->where('transfer_date', '>=', $startDate)
                ->sum('shares');

            $sharesOut = Db::table('transfers')
                ->where('to_user_id', $userId)
                ->where('from_user_id', $managerId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->where('transfer_date', '>=', $startDate)
                ->sum('shares');

            $principal = floatval($amountIn) - floatval($amountOut);
            $shares = floatval($sharesIn) - floatval($sharesOut);

            // 从资产记录列表获取最新日期的数据
            $assetRecords = $this->getInvestorAssetRecords($managerId, $userId, $startDate, $shares, $shareRatio, $principal, $productId);

            $dailyProfit = 0;
            $itemTotalAsset = 0;
            $itemPrincipal = 0;
            $itemProfit = 0;

            if (!empty($assetRecords)) {
                $latestAsset = $assetRecords[0];

                // 计算日盈亏
                if (count($assetRecords) > 1) {
                    $previousAsset = $assetRecords[1];
                    $dailyProfit = $latestAsset['total_asset'] - $previousAsset['total_asset'];
                }

                $itemTotalAsset = $latestAsset['total_asset'];
                $itemPrincipal = $latestAsset['principal'];
                $itemProfit = $latestAsset['total_asset'] - $latestAsset['principal'];

                $totalAsset += $itemTotalAsset;
                $totalPrincipal += $itemPrincipal;
                $totalProfit += $itemProfit;
                $totalDailyProfit += $dailyProfit;
            }

            $investRecords[] = [
                'manager_id' => $managerId,
                'product_id' => $productId,
                'product_name' => $productName,
                'real_name' => $manager['real_name'],
                'username' => $manager['username'],
                'principal' => $itemPrincipal,
                'shares' => $shares,
                'total_asset' => $itemTotalAsset,
                'profit' => $itemProfit,
                'daily_profit' => $dailyProfit
            ];
        }

        // 排序：本账号在最前面，然后按基金经理ID，再按产品名称
        usort($investRecords, function($a, $b) use ($userId) {
            // 1. 本账号排在最前面
            $aIsSelf = ($a['manager_id'] == $userId);
            $bIsSelf = ($b['manager_id'] == $userId);

            if ($aIsSelf && !$bIsSelf) {
                return -1;
            }
            if (!$aIsSelf && $bIsSelf) {
                return 1;
            }

            // 2. 按基金经理ID排序
            if ($a['manager_id'] != $b['manager_id']) {
                return $a['manager_id'] - $b['manager_id'];
            }

            // 3. 按产品名称排序
            return strcmp($a['product_id'], $b['product_id']);
        });

        return $this->jsonSuccess($investRecords);
    }
    
    public function getPersonalInvestTransfers()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $userId = $this->getUserId();
        
        // 获取筛选参数
        $filterDate = $this->request->get('filter_date', '');
        $filterProduct = $this->request->get('filter_product', '');
        $filterManager = $this->request->get('filter_manager', '');
        $filterType = $this->request->get('filter_type', '');

        // 构建查询
        $query = \think\facade\Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u', 't.from_user_id = u.id')
            ->where('t.to_user_id', $userId)
            ->where('t.confirmed', 1);
        
        // 应用筛选条件
        if ($filterDate) {
            $query->where('t.transfer_date', $filterDate);
        }
        if ($filterProduct) {
            $query->where('t.product_id', $filterProduct);
        }
        if ($filterManager) {
            $query->where('t.from_user_id', intval($filterManager));
        }
        if ($filterType) {
            $query->where('t.transfer_type', $filterType);
        }

        // 分页逻辑
        $page = max(1, intval($this->request->param('page', 1)));
        $pageSize = 20;
        $totalCount = (clone $query)->count();
        $totalPages = ceil($totalCount / $pageSize);
        $offset = ($page - 1) * $pageSize;

        $confirmedTransfers = $query
            ->field('t.*, u.real_name as from_name, u.username as from_username')
            ->order('t.transfer_date', 'desc')
            ->order('t.id', 'desc')
            ->limit($offset, $pageSize)
            ->select()
            ->toArray();
        
        // 获取所有可选的筛选选项
        $allTransferDates = \think\facade\Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('confirmed', 1)
            ->field('transfer_date')
            ->distinct(true)
            ->order('transfer_date', 'desc')
            ->column('transfer_date');
        
        $allTransferProducts = \think\facade\Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('confirmed', 1)
            ->where('product_id', 'not null')
            ->where('product_id', '<>', '')
            ->field('product_id')
            ->distinct(true)
            ->order('product_id', 'asc')
            ->select()
            ->toArray();
        
        $allManagers = \think\facade\Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u', 't.from_user_id = u.id')
            ->where('t.to_user_id', $userId)
            ->where('t.confirmed', 1)
            ->field('t.from_user_id as id, u.real_name, u.username')
            ->distinct(true)
            ->order('u.real_name', 'asc')
            ->select()
            ->toArray();

        // 计算剩余份额
        $transferSharesCalc = $this->calculateConfirmedTransfersShares($userId, $confirmedTransfers);

        // 转换为前端需要的格式
        $transfersList = [];
        foreach ($confirmedTransfers as $record) {
            $transferType = $record['transfer_type'];
            $transferId = $record['id'];
            
            // 获取产品名称
            $productName = $record['product_id'];
            if ($record['product_id']) {
                $productNameRaw = preg_replace('/^\d+/', '', $record['product_id']);
                $product = \think\facade\Db::table('products')->where('name', $productNameRaw)->find();
                if ($product) {
                    $productName = $record['product_id'];
                }
            }
            
            // 获取计算后的剩余份额
            $remainingShares = floatval($record['remaining_shares']);
            $pricePerShare = floatval($record['price_per_share']);
            $shares = floatval($record['shares']);
            
            if (isset($transferSharesCalc[$transferId])) {
                $calc = $transferSharesCalc[$transferId];
                $remainingShares = $calc['remaining_shares'];
                $pricePerShare = $calc['net_value'];
                $shares = $calc['shares'];
            }
            
            $transfersList[] = [
                'id' => $record['id'],
                'product_id' => $record['product_id'],
                'product_name' => $productName,
                'from_user_id' => $record['from_user_id'],
                'to_user_id' => $record['to_user_id'],
                'transfer_date' => $record['transfer_date'],
                'transfer_type' => $transferType,
                'display_type' => $transferType,
                'amount' => floatval($record['amount']),
                'shares' => $shares,
                'remaining_shares' => $remainingShares,
                'price_per_share' => $pricePerShare,
                'notes' => $record['notes'] ?? '',
                'confirmed' => $record['confirmed'],
                'confirmed_at' => $record['confirmed_at'],
                'from_name' => $record['from_name'] ?? $record['from_username'] ?? 'ID:' . $record['from_user_id'],
                'to_name' => '',
                'is_incoming' => $transferType == 'in',
                'created_at' => $record['created_at']
            ];
        }
        
        // 返回结果，包含筛选选项和分页信息
        $result = [
            'transfers' => $transfersList,
            'filter_options' => [
                'dates' => $allTransferDates,
                'products' => $allTransferProducts,
                'managers' => $allManagers
            ],
            'transfer_shares_calc' => $transferSharesCalc,
            'pagination' => [
                'page' => $page,
                'page_size' => $pageSize,
                'total' => $totalCount,
                'total_pages' => $totalPages,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages
            ]
        ];

        return $this->jsonSuccess($result);
    }

    private function calculateConfirmedTransfersShares($investorId, $transfers)
    {
        if (empty($transfers)) {
            return [];
        }

        $result = [];
        
        $managerCache = [];

        foreach ($transfers as $t) {
            $managerId = $t['from_user_id'];
            $transferDate = $t['transfer_date'];
            $transferType = $t['transfer_type'];
            $amount = floatval($t['amount']);
            $cacheKey = $managerId . '_' . $transferDate;

            $profitSharing = \think\facade\Db::table('profit_sharing')
                ->where('manager_id', $managerId)
                ->where('investor_id', $investorId)
                ->where('status', 'active')
                ->find();

            if (!$profitSharing) {
                $result[$t['id']] = [
                    'shares' => floatval($t['shares']),
                    'remaining_shares' => 0,
                    'net_value' => floatval($t['price_per_share'])
                ];
                continue;
            }

            $startDate = $profitSharing['start_date'];
            $shareRatio = 0.5; // 默认50%

            if (!isset($managerCache[$managerId])) {
                $netValues = \think\facade\Db::table('net_values')
                    ->where('user_id', $managerId)
                    ->where('value_date', '>=', $startDate)
                    ->order('value_date', 'asc')
                    ->select()
                    ->toArray();

                if (empty($netValues)) {
                    $managerCache[$managerId] = ['empty' => true];
                    $result[$t['id']] = [
                        'shares' => floatval($t['shares']),
                        'remaining_shares' => 0,
                        'net_value' => floatval($t['price_per_share'])
                    ];
                    continue;
                }

                $netValueMap = [];
                foreach ($netValues as $nv) {
                    $netValueMap[$nv['value_date']] = floatval($nv['net_value']);
                }

                $allTransfers = \think\facade\Db::table('transfers')
                    ->where('to_user_id', $investorId)
                    ->where('from_user_id', $managerId)
                    ->where('confirmed', 1)
                    ->where('transfer_date', '>=', $startDate)
                    ->order('transfer_date', 'asc')
                    ->select()
                    ->toArray();

                $amountInByDate = [];
                $amountOutByDate = [];
                $sharesInByDate = [];
                foreach ($allTransfers as $at) {
                    $date = $at['transfer_date'];
                    if (!isset($amountInByDate[$date])) {
                        $amountInByDate[$date] = 0;
                        $amountOutByDate[$date] = 0;
                        $sharesInByDate[$date] = 0;
                    }
                    if ($at['transfer_type'] == 'in') {
                        $amountInByDate[$date] += floatval($at['amount']);
                        $sharesInByDate[$date] += floatval($at['shares']);
                    } else {
                        $amountOutByDate[$date] += floatval($at['amount']);
                    }
                }

                $assetRecords = [];
                $previousShares = 0;
                $previousTotalAsset = 0;
                $previousPrincipal = 0;

                foreach ($netValues as $nv) {
                    $currentDate = $nv['value_date'];
                    $currentNetValue = floatval($nv['net_value']);

                    $todayAmountIn = isset($amountInByDate[$currentDate]) ? $amountInByDate[$currentDate] : 0;
                    $todayAmountOut = isset($amountOutByDate[$currentDate]) ? $amountOutByDate[$currentDate] : 0;
                    $todaySharesIn = isset($sharesInByDate[$currentDate]) ? $sharesInByDate[$currentDate] : 0;

                    $currentShares = $previousShares;
                    $currentPrincipal = $previousPrincipal;

                    if ($todayAmountIn > 0 || $todayAmountOut > 0) {
                        $netAmount = $todayAmountIn - $todayAmountOut;

                        if ($netAmount > 0) {
                            $currentShares = $previousShares + $todaySharesIn;
                            $currentPrincipal = $previousPrincipal + $todayAmountIn;
                        } else if ($netAmount < 0 && $previousTotalAsset > 0) {
                            $ratio = 1 - $todayAmountOut / $previousTotalAsset;
                            $currentShares = $previousShares * $ratio;
                            $currentPrincipal = $previousPrincipal * $ratio;
                        }
                    }

                    $fundTotalAsset = $currentShares * $currentNetValue;
                    $fundProfit = $fundTotalAsset - $currentPrincipal;
                    $investorProfit = $fundProfit * $shareRatio;
                    $investorTotalAsset = $currentPrincipal + $investorProfit;

                    $assetRecords[$currentDate] = [
                        'shares' => round($currentShares, 2),
                        'total_asset' => round($investorTotalAsset, 2),
                        'net_value' => $currentNetValue
                    ];

                    $previousShares = $currentShares;
                    $previousTotalAsset = $investorTotalAsset;
                    $previousPrincipal = $currentPrincipal;
                }

                $managerCache[$managerId] = [
                    'empty' => false,
                    'netValueMap' => $netValueMap,
                    'assetRecords' => $assetRecords,
                    'runningShares' => [],
                    'runningTotalAsset' => []
                ];
            }

            if ($managerCache[$managerId]['empty']) {
                $result[$t['id']] = [
                    'shares' => floatval($t['shares']),
                    'remaining_shares' => 0,
                    'net_value' => floatval($t['price_per_share'])
                ];
                continue;
            }

            $netValueMap = $managerCache[$managerId]['netValueMap'];
            $assetRecords = $managerCache[$managerId]['assetRecords'];

            if (isset($managerCache[$managerId]['runningShares'][$transferDate])) {
                $baseShares = $managerCache[$managerId]['runningShares'][$transferDate];
                $baseTotalAsset = $managerCache[$managerId]['runningTotalAsset'][$transferDate];
            } else {
                $assetDates = array_keys($assetRecords);
                $previousDate = null;
                foreach ($assetDates as $date) {
                    if ($date < $transferDate) {
                        $previousDate = $date;
                    } else {
                        break;
                    }
                }

                $baseShares = 0;
                $baseTotalAsset = 0;
                if ($previousDate && isset($assetRecords[$previousDate])) {
                    $baseShares = $assetRecords[$previousDate]['shares'];
                    $baseTotalAsset = $assetRecords[$previousDate]['total_asset'];
                }
                
                $managerCache[$managerId]['runningShares'][$transferDate] = $baseShares;
                $managerCache[$managerId]['runningTotalAsset'][$transferDate] = $baseTotalAsset;
            }

            $runningShares = $managerCache[$managerId]['runningShares'][$transferDate];
            $runningTotalAsset = $managerCache[$managerId]['runningTotalAsset'][$transferDate];

            $prevNetValue = 1;
            $prevDateForNv = null;
            $assetDates = array_keys($assetRecords);
            foreach ($assetDates as $date) {
                if ($date <= $transferDate) {
                    $prevDateForNv = $date;
                } else {
                    break;
                }
            }
            if ($prevDateForNv && isset($assetRecords[$prevDateForNv])) {
                $prevNetValue = $assetRecords[$prevDateForNv]['net_value'];
            }

            $currentNetValue = isset($netValueMap[$transferDate]) ? $netValueMap[$transferDate] : 1;

            if ($transferType == 'in') {
                $pricePerShare = $currentNetValue;
                $shares = $amount / $currentNetValue;
                $remainingShares = $runningShares + $shares;
            } else {
                $pricePerShare = $prevNetValue;
                if ($runningTotalAsset > 0) {
                    $shares = $runningShares * ($amount / $runningTotalAsset);
                } else {
                    $shares = 0;
                }
                $remainingShares = $runningShares - $shares;
            }

            $fundTotalAssetAfter = $remainingShares * $currentNetValue;
            $fundProfitAfter = $fundTotalAssetAfter - 0;
            $investorProfitAfter = $fundProfitAfter * $shareRatio;
            $investorTotalAssetAfter = 0 + $investorProfitAfter;

            $managerCache[$managerId]['runningShares'][$transferDate] = $remainingShares;
            $managerCache[$managerId]['runningTotalAsset'][$transferDate] = max($investorTotalAssetAfter, $runningTotalAsset);

            $result[$t['id']] = [
                'shares' => round($shares, 2),
                'remaining_shares' => round($remainingShares, 2),
                'net_value' => $pricePerShare
            ];
        }

        return $result;
    }
    
    public function getProducts()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $allProducts = \think\facade\Db::table('products')
            ->order('product_type', 'asc')
            ->order('sort_order', 'asc')
            ->order('id', 'asc')
            ->select()
            ->toArray();
        
        $userProductStatus = \think\facade\Db::table('user_products')
            ->where('user_id', $userId)
            ->column('status', 'product_id');
        
        $defaultEnabledProducts = ['AA', 'BB', 'A0'];
        
        $result = [];
        foreach ($allProducts as $p) {
            $p['display_name'] = $userId . $p['name'];
            
            if (isset($userProductStatus[$p['id']])) {
                $p['user_status'] = $userProductStatus[$p['id']];
            } else {
                if (in_array($p['name'], $defaultEnabledProducts)) {
                    $p['user_status'] = 1;
                } else {
                    $p['user_status'] = 0;
                }
            }
            
            if ($p['name'] === 'A0') {
                $p['can_disable'] = 0;
            } else {
                $p['can_disable'] = 1;
            }
            
            $result[] = $p;
        }
        
        return $this->jsonSuccess($result);
    }
    
    public function getTTradingNotes()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $keyword = $this->request->get('keyword', '');
        $filterTag = $this->request->get('tag', '');
        $filterStockCode = $this->request->get('stock_code', '');
        $showDrafts = $this->request->get('drafts', 0);
        
        $query = \think\facade\Db::table('trading_notes')
            ->where('user_id', $userId);
        
        if ($showDrafts == 1) {
            $query->where('status', 0);
        } else {
            $query->where('status', 1);
        }
        
        if (!empty($keyword)) {
            $query->where(function($q) use ($keyword) {
                $q->whereLike('title', "%{$keyword}%")
                  ->whereOr()->whereLike('content', "%{$keyword}%")
                  ->whereOr()->whereLike('stock_code', "%{$keyword}%");
            });
        }
        
        if (!empty($filterTag)) {
            $query->whereLike('tags', "%{$filterTag}%");
        }
        
        if (!empty($filterStockCode)) {
            $query->where('stock_code', 'like', "%{$filterStockCode}%");
        }
        
        $total = $query->count();
        $list = $query
            ->order('id', 'desc')
            ->limit(50)
            ->select()
            ->toArray();
        
        $myTags = \think\facade\Db::table('user_tags')
            ->where('user_id', $userId)
            ->order('id', 'asc')
            ->column('name');
        
        return $this->jsonSuccess([
            'notes' => $list,
            'my_tags' => $myTags,
            'total' => $total
        ]);
    }
    

    
    public function getUserInfo()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = intval($this->request->get('user_id', 0));
        if ($userId <= 0) {
            return $this->jsonError('无效的用户ID');
        }
        
        $user = Db::table('users')
            ->where('id', $userId)
            ->field('id, username, real_name, avatar, signature, second_password')
            ->find();
        
        if (!$user) {
            return $this->jsonError('用户不存在');
        }
        
        return $this->jsonSuccess([
            'id' => $user['id'],
            'username' => $user['username'],
            'realName' => $user['real_name'],
            'avatar' => $user['avatar'],
            'signature' => $user['signature'],
            'secondPassword' => $user['second_password']
        ]);
    }
    
    public function checkFriendStatus()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $currentUserId = $this->getUserId();
        $targetUserId = intval($this->request->get('user_id', 0));
        
        if ($targetUserId <= 0) {
            return $this->jsonError('无效的用户ID');
        }
        
        $isFriend = \think\facade\Db::table('user_friends')
            ->where(function($query) use ($currentUserId, $targetUserId) {
                $query->where('user_id', $currentUserId)
                      ->where('friend_id', $targetUserId);
            })
            ->whereOr(function($query) use ($currentUserId, $targetUserId) {
                $query->where('user_id', $targetUserId)
                      ->where('friend_id', $currentUserId);
            })
            ->where('status', 'accepted')
            ->find();
        
        return $this->jsonSuccess([
            'is_friend' => $isFriend ? true : false
        ]);
    }
    
    public function sendFriendRequest()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $currentUserId = $this->getUserId();
        $friendId = intval($this->request->post('friend_id', 0));
        
        if ($friendId <= 0 || $friendId == $currentUserId) {
            return $this->jsonError('无效的用户 ID！');
        }
        
        // 检查是否已经是好友
        $existingFriend = \think\facade\Db::table('user_friends')
            ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                [$currentUserId, $friendId, $friendId, $currentUserId])
            ->where('status', 'accepted')
            ->find();
        
        if ($existingFriend) {
            return $this->jsonError('已经是好友了！');
        }
        
        // 检查是否已经发送过申请
        $existingRequest = \think\facade\Db::table('user_friends')
            ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                [$currentUserId, $friendId, $friendId, $currentUserId])
            ->find();
        
        if ($existingRequest) {
            if ($existingRequest['user_id'] == $friendId && $existingRequest['friend_id'] == $currentUserId) {
                // 对方已经发送过申请，直接接受
                \think\facade\Db::table('user_friends')
                    ->where('id', $existingRequest['id'])
                    ->update(['status' => 'accepted', 'updated_at' => date('Y-m-d H:i:s')]);
                            
                \think\facade\Db::table('user_friends')->insert([
                    'user_id' => $currentUserId,
                    'friend_id' => $friendId,
                    'status' => 'accepted',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
                            
                logOperation('accept_friend', 'friends', "确认好友 ID: {$friendId}");
                return $this->jsonSuccess(null, '好友添加成功！');
            } else {
                return $this->jsonError('好友申请已发送，等待对方确认！');
            }
        }
        
        // 发送新的好友申请
        \think\facade\Db::table('user_friends')->insert([
            'user_id' => $currentUserId,
            'friend_id' => $friendId,
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ]);
        
        $currentUser = \think\facade\Db::table('users')->where('id', $currentUserId)->find();
        \app\service\NotificationService::notifyFriendRequest(
            $friendId, 
            $currentUserId, 
            $currentUser['real_name'] ?: $currentUser['username']
        );
        
        logOperation('send_friend_request', 'friends', "发送好友申请 ID: {$friendId}");
        return $this->jsonSuccess(null, '好友申请已发送，等待对方确认！');
    }
    
    public function getInvestFundDetail(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $userId = $this->getUserId();
        $managerId = intval($request->get('manager_id', 0));
        $productId = $request->get('product_id', '');

        if ($managerId <= 0) {
            return $this->jsonError('无效的基金经理ID');
        }

        // 支持两种场景：
        // 1. 资金管理（我是经理）：检查我是否向该投资人转过账 (from=me, to=managerId)
        // 2. 对外投资（我是投资人）：检查该经理是否向我转过账 (from=managerId, to=me)
        $hasRelationAsManager = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $managerId)
            ->where('confirmed', 1)
            ->find();

        $hasRelationAsInvestor = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('from_user_id', $managerId)
            ->where('confirmed', 1)
            ->find();

        // 也检查profit_sharing表是否有直接的投资关系
        $hasProfitSharing = Db::table('profit_sharing')
            ->where(function($query) use ($userId, $managerId) {
                $query->where(function($q) use ($userId, $managerId) {
                    $q->where('manager_id', $userId)->where('investor_id', $managerId);
                })->whereOr(function($q) use ($userId, $managerId) {
                    $q->where('manager_id', $managerId)->where('investor_id', $userId);
                });
            })
            ->find();

        if (!$hasRelationAsManager && !$hasRelationAsInvestor && !$hasProfitSharing) {
            return $this->jsonError('不存在投资关系');
        }

        // 根据实际关系确定角色
        $isManager = $hasRelationAsManager || ($hasProfitSharing && $hasProfitSharing['manager_id'] == $userId);

        if ($isManager) {
            // 资金管理场景：我是经理(from)，对方是投资人(to)
            $queryFrom = $userId;
            $queryTo = $managerId;
            $netValueUserId = $userId;
        } else {
            // 对外投资场景：我是投资人(to)，对方是经理(from)
            $queryFrom = $managerId;
            $queryTo = $userId;
            $netValueUserId = $managerId;
        }

        $manager = Db::table('users')
            ->where('id', $managerId)
            ->field('id as manager_id, id as investor_id, username, real_name')
            ->find();

        if (!$manager) {
            return $this->jsonError('基金经理不存在');
        }

        // 获取产品信息
        $productName = $productId;
        $productType = 'A';
        $shareRatio = 0.5;
        if ($productId) {
            $productNameRaw = preg_replace('/^\d+/', '', $productId);
            $product = Db::table('products')->where('name', $productNameRaw)->find();
            if ($product) {
                $productName = $productId;
                $productType = $product['product_type'];
                if ($productType === 'A') {
                    $shareRatio = floatval($product['dividend_ratio']) / 100;
                }
            }
        }

        $profitSharing = Db::table('profit_sharing')
            ->where('manager_id', $netValueUserId)
            ->where('investor_id', $isManager ? $managerId : $userId)
            ->where('status', 'active')
            ->find();

        $manager['share_ratio'] = $profitSharing ? $profitSharing['share_ratio'] : 50;
        $manager['start_date'] = $profitSharing ? $profitSharing['start_date'] : '-';

        // 获取最早的交易日期作为startDate，如果没有则使用一个合理的默认日期
        $earliestTransferQuery = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1);
        
        if ($productId) {
            $earliestTransferQuery->where('product_id', $productId);
        }
        
        $earliestTransfer = $earliestTransferQuery
            ->order('transfer_date', 'asc')
            ->find();
        
        if ($profitSharing && !empty($profitSharing['start_date'])) {
            $startDate = $profitSharing['start_date'];
        } else if ($earliestTransfer && !empty($earliestTransfer['transfer_date'])) {
            $startDate = $earliestTransfer['transfer_date'];
        } else {
            // 如果都没有，使用当前日期的前一年
            $startDate = date('Y-m-d', strtotime('-1 year'));
        }

        $latestNetValue = Db::table('net_values')
            ->where('user_id', $netValueUserId)
            ->order('value_date', 'desc')
            ->find();
        $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;

        // 计算查询条件，支持 product_id 过滤
        $amountInQuery = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate);

        $amountOutQuery = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->where('transfer_date', '>=', $startDate);

        $sharesInQuery = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate);

        $sharesOutQuery = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->where('transfer_date', '>=', $startDate);

        // 如果有 product_id，则添加产品过滤
        if ($productId) {
            $amountInQuery->where('product_id', $productId);
            $amountOutQuery->where('product_id', $productId);
            $sharesInQuery->where('product_id', $productId);
            $sharesOutQuery->where('product_id', $productId);
        }

        $amountIn = $amountInQuery->sum('amount');
        $amountOut = $amountOutQuery->sum('amount');
        $sharesIn = $sharesInQuery->sum('shares');
        $sharesOut = $sharesOutQuery->sum('shares');

        $principal = floatval($amountIn) - floatval($amountOut);
        $shares = floatval($sharesIn) - floatval($sharesOut);

        $assetPage = max(1, intval($request->get('asset_page', 1)));
        $transferPage = max(1, intval($request->get('transfer_page', 1)));
        $pageSize = 20;
        
        $shareRatioFinal = floatval($manager['share_ratio']) / 100;
        $allAssetRecords = $this->getInvestorAssetRecords($netValueUserId, $isManager ? $managerId : $userId, $startDate, $shares, $shareRatioFinal, $principal, $productId);
        
        $assetTotal = count($allAssetRecords);
        $assetTotalPages = max(1, ceil($assetTotal / $pageSize));
        $assetPage = min($assetPage, $assetTotalPages);
        $assetOffset = ($assetPage - 1) * $pageSize;
        $assetRecords = array_slice($allAssetRecords, $assetOffset, $pageSize);
        
        $assetPagination = [
            'current_page' => $assetPage,
            'total_pages' => $assetTotalPages,
            'total' => $assetTotal,
            'has_prev' => $assetPage > 1,
            'has_next' => $assetPage < $assetTotalPages
        ];
        
        $latestPrincipal = 0;
        $latestShares = 0;
        $latestTotalAsset = 0;
        $dailyProfit = null;
        $dailyRate = null;
        
        if (!empty($allAssetRecords)) {
            $latestRecord = $allAssetRecords[0];
            $latestShares = $latestRecord['shares'];
            $latestTotalAsset = $latestRecord['total_asset'];
            $latestPrincipal = $latestRecord['principal'];
            if (count($allAssetRecords) > 1) {
                $previousRecord = $allAssetRecords[1];
                $dailyProfit = $latestRecord['total_asset'] - $previousRecord['total_asset'];
                $dailyRate = $previousRecord['total_asset'] > 0
                    ? round(($latestRecord['total_asset'] - $previousRecord['total_asset']) / $previousRecord['total_asset'] * 100, 2)
                    : 0;
            }
        }
        
        $transferTotalQuery = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1);
        
        if ($productId) {
            $transferTotalQuery->where('product_id', $productId);
        }
        
        $transferTotal = $transferTotalQuery->count();

        $transferTotalPages = max(1, ceil($transferTotal / $pageSize));
        $transferPage = min($transferPage, $transferTotalPages);
        $transferOffset = ($transferPage - 1) * $pageSize;

        $transferQuery = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1);
        
        if ($productId) {
            $transferQuery->where('product_id', $productId);
        }

        $transfers = $transferQuery
            ->order('transfer_date', 'desc')
            ->order('created_at', 'desc')
            ->limit($transferOffset, $pageSize)
            ->select()
            ->toArray();
        
        $transferPagination = [
            'current_page' => $transferPage,
            'total_pages' => $transferTotalPages,
            'total' => $transferTotal,
            'has_prev' => $transferPage > 1,
            'has_next' => $transferPage < $transferTotalPages
        ];
        
        // 计算transfer_shares_calc用于正确显示剩余份额
        $transferSharesCalc = $this->calculateConfirmedTransfersShares($queryFrom == $userId ? $queryTo : $queryFrom, $transfers);
        
        return $this->jsonSuccess([
            'investor' => $manager,
            'product_id' => $productId,
            'product_name' => $productName,
            'principal' => $latestPrincipal,
            'shares' => $latestShares,
            'totalAsset' => $latestTotalAsset,
            'profit' => $latestTotalAsset - $latestPrincipal,
            'dailyProfit' => $dailyProfit,
            'dailyRate' => $dailyRate,
            'currentNetValue' => $currentNetValue,
            'assetRecords' => $assetRecords,
            'assetPagination' => $assetPagination,
            'transfers' => $transfers,
            'transferSharesCalc' => $transferSharesCalc,
            'transferPagination' => $transferPagination
        ]);
    }
    
    public function settings(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        $action = $request->post('action', '');
        
        $user = \app\model\Users::find($userId);
        
        if ($action === 'update_profile') {
            $realName = sanitizeInput($request->post('real_name', ''));
            $signature = sanitizeInput($request->post('signature', ''));
            
            if (mb_strlen($signature, 'UTF-8') > 100) {
                return $this->jsonError('个性签名不能超过100个字！');
            }
            
            $updateData = [
                'real_name' => $realName,
                'signature' => $signature,
                'updated_at' => date('Y-m-d H:i:s')
            ];
            
            $user->save($updateData);
            
            logOperation('update_profile', 'settings', '更新个人信息');
            return $this->jsonSuccess(null, '个人信息更新成功！');
        } elseif ($action === 'change_password') {
            $currentPassword = $request->post('current_password', '');
            $newPassword = $request->post('new_password', '');
            $confirmPassword = $request->post('confirm_password', '');
            
            if (!verifyPassword($currentPassword, $user->password)) {
                return $this->jsonError('当前密码错误！');
            } elseif (!validatePassword($newPassword)) {
                return $this->jsonError('新密码必须是 8-16 位字母和数字的组合！');
            } elseif ($newPassword !== $confirmPassword) {
                return $this->jsonError('两次输入的新密码不一致！');
            }
            
            $user->password = hashPassword($newPassword);
            $user->updated_at = date('Y-m-d H:i:s');
            $user->save();
            
            logOperation('change_password', 'settings', '修改密码');
            return $this->jsonSuccess(null, '密码修改成功！');
        } elseif ($action === 'set_second_password') {
            $secondPassword = $request->post('second_password', '');
            $confirmSecondPassword = $request->post('confirm_second_password', '');
            
            if (!validateSecondPassword($secondPassword)) {
                return $this->jsonError('二次密码必须是 6 位纯数字！');
            } elseif ($secondPassword !== $confirmSecondPassword) {
                return $this->jsonError('两次输入的二次密码不一致！');
            }
            
            $user->second_password = hashPassword($secondPassword);
            $user->updated_at = date('Y-m-d H:i:s');
            $user->save();
            
            logOperation('set_second_password', 'settings', '设置二次密码');
            return $this->jsonSuccess(null, '二次密码设置成功！');
        } elseif ($action === 'change_second_password') {
            $currentSecondPassword = $request->post('current_second_password', '');
            $secondPassword = $request->post('second_password', '');
            $confirmSecondPassword = $request->post('confirm_second_password', '');
            
            if (empty($user->second_password)) {
                return $this->jsonError('您还没有设置二次密码！');
            } elseif (!validateSecondPassword($currentSecondPassword)) {
                return $this->jsonError('当前二次密码必须是 6 位纯数字！');
            } elseif (!passwordVerify($currentSecondPassword, $user->second_password)) {
                return $this->jsonError('当前二次密码不正确！');
            } elseif (!validateSecondPassword($secondPassword)) {
                return $this->jsonError('新二次密码必须是 6 位纯数字！');
            } elseif ($secondPassword !== $confirmSecondPassword) {
                return $this->jsonError('两次输入的新二次密码不一致！');
            }
            
            $user->second_password = hashPassword($secondPassword);
            $user->updated_at = date('Y-m-d H:i:s');
            $user->save();
            
            logOperation('change_second_password', 'settings', '修改二次密码');
            return $this->jsonSuccess(null, '二次密码修改成功！');
        }
        
        return $this->jsonError('无效的操作');
    }
    
    public function getStockWatchlist()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $watchlist = Db::table('user_stocks')
            ->alias('us')
            ->leftJoin('stocks s', 'us.stock_code = s.stock_code')
            ->where('us.user_id', $userId)
            ->where('us.is_watchlist', 1)
            ->field('us.*, s.current_price, s.prev_close, s.open_price, s.high_price, s.low_price, 
                     s.change_percent, s.change_amount, s.volume, s.amount, s.last_update')
            ->order('us.created_at', 'desc')
            ->select()
            ->toArray();
        
        return $this->jsonSuccess($watchlist);
    }
    
    public function getStockHoldings()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $holdings = Db::table('v_user_stock_summary')
            ->where('user_id', $userId)
            ->where('total_shares', '>', 0)
            ->order('market_value', 'desc')
            ->select()
            ->toArray();
        
        return $this->jsonSuccess($holdings);
    }
    
    public function getStockTransactions()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $transactions = Db::table('transactions')
            ->where('user_id', $userId)
            ->order('trade_date', 'desc')
            ->order('id', 'desc')
            ->limit(50)
            ->select()
            ->toArray();
        
        return $this->jsonSuccess($transactions);
    }
    
    public function getIndices()
    {
        $indices = [];
        $indexCodes = ['sh000001', 'sz399001', 'sz399006'];
        
        $stockService = \app\service\StockService::getInstance();
        
        foreach ($indexCodes as $code) {
            $indexData = $stockService->getStockData($code);
            if ($indexData) {
                $indices[$code] = $indexData;
            }
        }
        
        return $this->jsonSuccess($indices);
    }
    
    public function searchUser(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $keyword = trim($request->get('keyword', ''));
        
        if (empty($keyword)) {
            return $this->jsonError('请输入搜索关键词');
        }
        
        $userId = $this->getUserId();
        
        $users = Db::table('users')
            ->where('id', '<>', $userId)
            ->where('status', 1)
            ->where(function($query) use ($keyword) {
                $query->where('id', 'like', "%{$keyword}%")
                      ->whereOr('username', 'like', "%{$keyword}%")
                      ->whereOr('phone', 'like', "%{$keyword}%")
                      ->whereOr('email', 'like', "%{$keyword}%")
                      ->whereOr('real_name', 'like', "%{$keyword}%");
            })
            ->limit(20)
            ->select()
            ->toArray();
        
        $data = [];
        foreach ($users as $user) {
            $data[] = [
                'id' => $user['id'],
                'username' => $user['username'],
                'realName' => $user['real_name'] ?? '',
                'avatar' => $user['avatar'] ?? '',
                'phone' => $user['phone'] ?? '',
                'email' => $user['email'] ?? '',
                'signature' => $user['signature'] ?? ''
            ];
        }
        
        return $this->jsonSuccess($data);
    }
    
    public function friends(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $action = $request->post('action', '');
        $userId = $this->getUserId();
        
        if ($action === 'add_friend') {
            $friendId = intval($request->post('friend_id', 0));
            $verification = $request->post('verification', '');
            
            if ($friendId > 0 && $friendId != $userId) {
                $existingFriend = Db::table('user_friends')
                    ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                        [$userId, $friendId, $friendId, $userId])
                    ->where('status', 'accepted')
                    ->find();
                
                if (!$existingFriend) {
                    $existingRequest = Db::table('user_friends')
                        ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                            [$userId, $friendId, $friendId, $userId])
                        ->find();
                        
                    if ($existingRequest) {
                        if ($existingRequest['user_id'] == $friendId && $existingRequest['friend_id'] == $userId) {
                            Db::table('user_friends')
                                ->where('id', $existingRequest['id'])
                                ->update(['status' => 'accepted', 'updated_at' => date('Y-m-d H:i:s')]);
                            
                            Db::table('user_friends')->insert([
                                'user_id' => $userId,
                                'friend_id' => $friendId,
                                'status' => 'accepted',
                                'created_at' => date('Y-m-d H:i:s'),
                                'updated_at' => date('Y-m-d H:i:s')
                            ]);
                            
                            logOperation('accept_friend', 'friends', "确认好友 ID: {$friendId}");
                            return $this->jsonSuccess(null, '好友添加成功！');
                        } else {
                            return $this->jsonError('好友申请已发送，等待对方确认！');
                        }
                    } else {
                        Db::table('user_friends')->insert([
                            'user_id' => $userId,
                            'friend_id' => $friendId,
                            'status' => 'pending',
                            'created_at' => date('Y-m-d H:i:s'),
                            'updated_at' => date('Y-m-d H:i:s')
                        ]);
                        
                        $currentUser = Db::table('users')->where('id', $userId)->find();
                        \app\service\NotificationService::notifyFriendRequest(
                            $friendId, 
                            $userId, 
                            $currentUser['real_name'] ?: $currentUser['username']
                        );
                        
                        logOperation('send_friend_request', 'friends', "发送好友申请 ID: {$friendId}");
                        return $this->jsonSuccess(null, '好友申请已发送，等待对方确认！');
                    }
                } else {
                    return $this->jsonError('已经是好友了！');
                }
            } else {
                return $this->jsonError('无效的用户 ID！');
            }
        } elseif ($action === 'remove_friend') {
            $friendId = intval($request->post('friend_id', 0));
            
            if ($friendId > 0) {
                Db::table('user_friends')
                    ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                        [$userId, $friendId, $friendId, $userId])
                    ->delete();
                
                logOperation('remove_friend', 'friends', "删除好友 ID: {$friendId}");
                return $this->jsonSuccess(null, '好友删除成功！');
            }
        } elseif ($action === 'accept_friend_request') {
            $requestId = intval($request->post('request_id', 0));
            
            if ($requestId > 0) {
                $req = Db::table('user_friends')
                    ->where('id', $requestId)
                    ->where('friend_id', $userId)
                    ->where('status', 'pending')
                    ->find();
                
                if ($req) {
                    Db::table('user_friends')
                        ->where('id', $requestId)
                        ->update(['status' => 'accepted', 'updated_at' => date('Y-m-d H:i:s')]);
                        
                    Db::table('user_friends')->insert([
                        'user_id' => $userId,
                        'friend_id' => $req['user_id'],
                        'status' => 'accepted',
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                    
                    $currentUser = Db::table('users')->where('id', $userId)->find();
                    \app\service\NotificationService::notifyFriendAccepted(
                        $req['user_id'], 
                        $currentUser['real_name'] ?: $currentUser['username']
                    );
                    
                    logOperation('accept_friend_request', 'friends', "同意好友申请 ID: {$req['user_id']}");
                    return $this->jsonSuccess(null, '已同意好友申请！');
                } else {
                    return $this->jsonError('无效的好友申请！');
                }
            }
        } elseif ($action === 'reject_friend_request') {
            $requestId = intval($request->post('request_id', 0));
            
            if ($requestId > 0) {
                Db::table('user_friends')
                    ->where('id', $requestId)
                    ->where('friend_id', $userId)
                    ->delete();
                logOperation('reject_friend_request', 'friends', "拒绝好友申请 ID: {$requestId}");
                return $this->jsonSuccess(null, '已拒绝好友申请！');
            }
        }
        
        return $this->jsonError('无效的操作');
    }
    
    public function getTodoItems(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        $result = [];
        
        // 1. 好友申请
        $friendRequests = Db::table('user_friends')
            ->alias('uf')
            ->leftJoin('users u', 'uf.user_id = u.id')
            ->where('uf.friend_id', $userId)
            ->where('uf.status', 'pending')
            ->field('uf.id, uf.user_id, u.username, u.real_name, u.avatar, uf.created_at')
            ->order('uf.created_at', 'desc')
            ->select()
            ->toArray();
        
        foreach ($friendRequests as $req) {
            $result[] = [
                'type' => 'friend_request',
                'id' => $req['id'],
                'title' => '好友申请',
                'content' => ($req['real_name'] ?: $req['username']) . ' 申请添加您为好友',
                'user_id' => $req['user_id'],
                'username' => $req['username'],
                'real_name' => $req['real_name'],
                'avatar' => $req['avatar'],
                'created_at' => $req['created_at']
            ];
        }
        
        // 2. 资金待处理记录
        $pendingTransfers = Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u1', 't.to_user_id = u1.id')
            ->leftJoin('users u2', 't.from_user_id = u2.id')
            ->where(function($query) use ($userId) {
                // 我发起的待确认转账
                $query->where('t.from_user_id', $userId)
                      ->where('t.confirmed', 0);
            })
            ->whereOr(function($query) use ($userId) {
                // 我作为接收方的待确认转账
                $query->where('t.to_user_id', $userId)
                      ->where('t.confirmed', 0);
            })
            ->whereOr(function($query) use ($userId) {
                // 我发起的删除请求
                $query->where('t.from_user_id', $userId)
                      ->where('t.delete_requested', 1)
                      ->where('t.confirmed', 1);
            })
            ->whereOr(function($query) use ($userId) {
                // 我作为接收方的删除请求
                $query->where('t.to_user_id', $userId)
                      ->where('t.delete_requested', 1)
                      ->where('t.confirmed', 1);
            })
            ->field('t.*, u1.real_name as to_name, u2.real_name as from_name')
            ->order('t.transfer_date', 'desc')
            ->order('t.id', 'desc')
            ->select()
            ->toArray();
        
        foreach ($pendingTransfers as $transfer) {
            // 获取产品名称
            $productName = '';
            if (!empty($transfer['product_id'])) {
                $product = Db::table('products')
                    ->where('name', preg_replace('/^\d+/', '', $transfer['product_id']))
                    ->find();
                if ($product) {
                    $productName = $product['name'];
                }
            }
            
            if ($transfer['confirmed'] == 0) {
                // 待确认转账 - 判断当前用户角色
                
                // 关键字段说明：
                // - from_user_id: 基金经理ID（接收人/确认方）
                // - to_user_id: 投资人ID（发起人/申请方）
                // - 特殊情况：本人操作时 from_user_id == to_user_id
                
                $isSelfOperation = ($transfer['from_user_id'] == $transfer['to_user_id']);
                
                // 判断是否是发起人：
                // 1. 本人操作（from==to）→ 是发起人
                // 2. 非本人操作时，to_user_id是投资人（发起人）
                $isInitiator = $isSelfOperation || ($transfer['to_user_id'] == $userId && !$isSelfOperation);
                
                if ($isInitiator) {
                    // 我是发起人 → 显示"撤销"
                    if ($isSelfOperation) {
                        // 本人操作
                        $result[] = [
                            'type' => 'transfer_pending',
                            'id' => $transfer['id'],
                            'title' => '待确认' . ($transfer['transfer_type'] == 'in' ? '买入' : '赎回'),
                            'content' => '您申请向 ' . ($transfer['to_name'] ?: '用户') . ' ' . 
                                         ($transfer['transfer_type'] == 'in' ? '买入' : '赎回') . 
                                         ' ¥' . number_format($transfer['amount'], 2) . '，等待对方确认',
                            'transfer_id' => $transfer['id'],
                            'transfer_type' => $transfer['transfer_type'],
                            'amount' => $transfer['amount'],
                            'to_name' => $transfer['to_name'],
                            'from_name' => $transfer['from_name'],
                            'from_user_id' => $transfer['from_user_id'],
                            'to_user_id' => $transfer['to_user_id'],
                            'product_name' => $productName,
                            'is_initiator' => true,
                            'created_at' => $transfer['created_at']
                        ];
                    } else {
                        // 投资人发起的申请（对外投资场景）
                        $result[] = [
                            'type' => 'transfer_pending',
                            'id' => $transfer['id'],
                            'title' => '待确认' . ($transfer['transfer_type'] == 'in' ? '买入' : '赎回'),
                            'content' => '您申请向 ' . ($transfer['from_name'] ?: '用户') . ' ' . 
                                         ($transfer['transfer_type'] == 'in' ? '买入' : '赎回') . 
                                         ' ¥' . number_format($transfer['amount'], 2) . '，等待对方确认',
                            'transfer_id' => $transfer['id'],
                            'transfer_type' => $transfer['transfer_type'],
                            'amount' => $transfer['amount'],
                            'to_name' => $transfer['to_name'],
                            'from_name' => $transfer['from_name'],
                            'from_user_id' => $transfer['from_user_id'],
                            'to_user_id' => $transfer['to_user_id'],
                            'product_name' => $productName,
                            'is_initiator' => true,
                            'created_at' => $transfer['created_at']
                        ];
                    }
                } else {
                    // 我是接收人（基金经理）→ 显示"确认+拒绝"
                    $result[] = [
                        'type' => 'transfer_pending',
                        'id' => $transfer['id'],
                        'title' => '待确认' . ($transfer['transfer_type'] == 'in' ? '买入' : '赎回'),
                        'content' => ($transfer['to_name'] ?: '用户') . ' 向您申请' . 
                                     ($transfer['transfer_type'] == 'in' ? '买入' : '赎回') . 
                                     ' ¥' . number_format($transfer['amount'], 2) . '，请确认',
                        'transfer_id' => $transfer['id'],
                        'transfer_type' => $transfer['transfer_type'],
                        'amount' => $transfer['amount'],
                        'to_name' => $transfer['to_name'],
                        'from_name' => $transfer['from_name'],
                        'from_user_id' => $transfer['from_user_id'],
                        'to_user_id' => $transfer['to_user_id'],
                        'product_name' => $productName,
                        'is_initiator' => false,
                        'created_at' => $transfer['created_at']
                    ];
                }
            } elseif ($transfer['delete_requested'] == 1) {
                // 待确认删除
                $isDeleteInitiator = ($transfer['delete_requester_id'] == $userId);
                if ($isDeleteInitiator) {
                    // 我是删除请求发起人
                    $result[] = [
                        'type' => 'delete_request',
                        'id' => $transfer['id'],
                        'title' => '待确认删除',
                        'content' => '您发起的删除转账记录申请等待确认',
                        'transfer_id' => $transfer['id'],
                        'delete_requester_id' => $transfer['delete_requester_id'],
                        'from_user_id' => $transfer['from_user_id'],
                        'to_user_id' => $transfer['to_user_id'],
                        'product_name' => $productName,
                        'is_initiator' => true,
                        'created_at' => $transfer['created_at']
                    ];
                } else {
                    // 我是接收人
                    $result[] = [
                        'type' => 'delete_request',
                        'id' => $transfer['id'],
                        'title' => '待确认删除',
                        'content' => ($transfer['from_name'] ?: '用户') . ' 发起的删除转账记录申请等待确认',
                        'transfer_id' => $transfer['id'],
                        'delete_requester_id' => $transfer['delete_requester_id'],
                        'from_user_id' => $transfer['from_user_id'],
                        'to_user_id' => $transfer['to_user_id'],
                        'product_name' => $productName,
                        'is_initiator' => false,
                        'created_at' => $transfer['created_at']
                    ];
                }
            }
        }
        
        // 3. 对外投资待处理记录
        // 3.1 待确认的投资人变更请求（我发起的或我作为投资人的）
        $pendingChangeRequests = Db::table('investor_change_requests')
            ->alias('r')
            ->leftJoin('users u1', 'r.manager_id = u1.id')
            ->leftJoin('users u2', 'r.investor_id = u2.id')
            ->where('r.status', 'pending')
            ->where(function($query) use ($userId) {
                // 我是投资人（接收方）或我是经理（发起人）
                $query->where('r.investor_id', $userId)
                      ->whereOr('r.manager_id', $userId);
            })
            ->field('r.*, u1.real_name as manager_name, u1.username as manager_username, u2.real_name as investor_name, u2.username as investor_username')
            ->order('r.created_at', 'desc')
            ->select()
            ->toArray();
        
        foreach ($pendingChangeRequests as $req) {
            $isInitiator = ($req['manager_id'] == $userId);
            if ($isInitiator) {
                // 我是经理（发起人）
                $changeContent = "您申请修改与【" . ($req['investor_name'] ?: $req['investor_username']) . "】的投资关系";
            } else {
                // 我是投资人（接收方）
                $changeContent = "【" . ($req['manager_name'] ?: $req['manager_username']) . "】申请修改投资关系";
            }
            
            if ($req['old_share_ratio'] != $req['new_share_ratio']) {
                $changeContent .= "，分成比例从 " . $req['old_share_ratio'] . "% 改为 " . $req['new_share_ratio'] . "%";
            }
            if ($req['old_start_date'] != $req['new_start_date']) {
                $changeContent .= "，开始日期从 " . $req['old_start_date'] . " 改为 " . $req['new_start_date'];
            }
            if (!empty($req['new_notes'])) {
                $changeContent .= "，备注: " . $req['new_notes'];
            }
            
            $result[] = [
                'type' => 'investor_change_request',
                'id' => $req['id'],
                'title' => '待确认变更请求',
                'content' => $changeContent,
                'change_request_id' => $req['id'],
                'manager_id' => $req['manager_id'],
                'manager_name' => $req['manager_name'],
                'manager_username' => $req['manager_username'],
                'investor_id' => $req['investor_id'],
                'investor_name' => $req['investor_name'],
                'investor_username' => $req['investor_username'],
                'is_initiator' => $isInitiator,
                'old_share_ratio' => $req['old_share_ratio'],
                'new_share_ratio' => $req['new_share_ratio'],
                'old_start_date' => $req['old_start_date'],
                'new_start_date' => $req['new_start_date'],
                'old_notes' => $req['old_notes'],
                'new_notes' => $req['new_notes'],
                'created_at' => $req['created_at']
            ];
        }
        
        return $this->jsonSuccess($result);
    }
    
    public function getInvestorDetail(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $userId = $this->getUserId();
        $managerId = intval($request->get('id', 0));

        if ($managerId <= 0) {
            return $this->jsonError('无效的基金经理ID');
        }

        @file_put_contents(__DIR__ . '/../../runtime/api_debug.log', date('Y-m-d H:i:s') . " [getInvestorDetail] userId={$userId} managerId={$managerId} START\n", FILE_APPEND);

        // 双向检测：支持资金管理(我是经理)和对外投资(我是投资人)两种场景
        $hasRelationAsManager = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $managerId)
            ->where('confirmed', 1)
            ->find();

        $hasRelationAsInvestor = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('from_user_id', $managerId)
            ->where('confirmed', 1)
            ->find();

        $hasProfitSharing = Db::table('profit_sharing')
            ->where(function($query) use ($userId, $managerId) {
                $query->where(function($q) use ($userId, $managerId) {
                    $q->where('manager_id', $userId)->where('investor_id', $managerId);
                })->whereOr(function($q) use ($userId, $managerId) {
                    $q->where('manager_id', $managerId)->where('investor_id', $userId);
                });
            })
            ->find();

        if (!$hasRelationAsManager && !$hasRelationAsInvestor && !$hasProfitSharing) {
            @file_put_contents(__DIR__ . '/../../runtime/api_debug.log', date('Y-m-d H:i:s') . " [getInvestorDetail] 不存在投资关系! asManager=" . ($hasRelationAsManager ? 'Y' : 'N') . " asInvestor=" . ($hasRelationAsInvestor ? 'Y' : 'N') . " ps=" . ($hasProfitSharing ? 'Y' : 'N') . "\n", FILE_APPEND);
            return $this->jsonError('不存在投资关系');
        }

        // 根据实际关系确定角色
        $isManager = $hasRelationAsManager || ($hasProfitSharing && $hasProfitSharing['manager_id'] == $userId);

        if ($isManager) {
            $queryFrom = $userId;
            $queryTo = $managerId;
            $netValueUserId = $userId;
        } else {
            $queryFrom = $managerId;
            $queryTo = $userId;
            $netValueUserId = $managerId;
        }

        @file_put_contents(__DIR__ . '/../../runtime/api_debug.log', date('Y-m-d H:i:s') . " [getInvestorDetail] isManager=" . ($isManager ? 'Y' : 'N') . " from={$queryFrom} to={$queryTo}\n", FILE_APPEND);

        $manager = Db::table('users')
            ->where('id', $managerId)
            ->field('id as manager_id, id as investor_id, username, real_name')
            ->find();

        if (!$manager) {
            return $this->jsonError('基金经理不存在');
        }

        $profitSharing = Db::table('profit_sharing')
            ->where('manager_id', $netValueUserId)
            ->where('investor_id', $isManager ? $managerId : $userId)
            ->where('status', 'active')
            ->find();

        $manager['share_ratio'] = $profitSharing ? $profitSharing['share_ratio'] : 50;
        $manager['start_date'] = $profitSharing ? $profitSharing['start_date'] : '-';

        // 获取最早的交易日期作为startDate，如果没有则使用一个合理的默认日期
        $earliestTransfer = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->order('transfer_date', 'asc')
            ->find();
        
        if ($profitSharing && !empty($profitSharing['start_date'])) {
            $startDate = $profitSharing['start_date'];
        } else if ($earliestTransfer && !empty($earliestTransfer['transfer_date'])) {
            $startDate = $earliestTransfer['transfer_date'];
        } else {
            // 如果都没有，使用当前日期的前一年
            $startDate = date('Y-m-d', strtotime('-1 year'));
        }

        $latestNetValue = Db::table('net_values')
            ->where('user_id', $netValueUserId)
            ->order('value_date', 'desc')
            ->find();
        $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;

        $amountIn = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('amount');

        $amountOut = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->where('transfer_date', '>=', $startDate)
            ->sum('amount');

        $sharesIn = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('shares');

        $sharesOut = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->where('transfer_date', '>=', $startDate)
            ->sum('shares');
        
        $principal = floatval($amountIn) - floatval($amountOut);
        $shares = floatval($sharesIn) - floatval($sharesOut);
        
        $assetPage = max(1, intval($request->get('asset_page', 1)));
        $transferPage = max(1, intval($request->get('transfer_page', 1)));
        $pageSize = 20;
        
        $shareRatio = floatval($manager['share_ratio']) / 100;
        $allAssetRecords = $this->getInvestorAssetRecords($netValueUserId, $isManager ? $managerId : $userId, $manager['start_date'], $shares, $shareRatio, $principal);
        
        $assetTotal = count($allAssetRecords);
        $assetTotalPages = max(1, ceil($assetTotal / $pageSize));
        $assetPage = min($assetPage, $assetTotalPages);
        $assetOffset = ($assetPage - 1) * $pageSize;
        $assetRecords = array_slice($allAssetRecords, $assetOffset, $pageSize);
        
        $assetPagination = [
            'current_page' => $assetPage,
            'total_pages' => $assetTotalPages,
            'total' => $assetTotal,
            'has_prev' => $assetPage > 1,
            'has_next' => $assetPage < $assetTotalPages
        ];
        
        $latestPrincipal = 0;
        $latestShares = 0;
        $latestTotalAsset = 0;
        $dailyProfit = null;
        $dailyRate = null;
        
        if (!empty($allAssetRecords)) {
            $latestRecord = $allAssetRecords[0];
            $latestShares = $latestRecord['shares'];
            $latestTotalAsset = $latestRecord['total_asset'];
            $latestPrincipal = $latestRecord['principal'];
            if (count($allAssetRecords) > 1) {
                $previousRecord = $allAssetRecords[1];
                $dailyProfit = $latestRecord['total_asset'] - $previousRecord['total_asset'];
                $dailyRate = $previousRecord['total_asset'] > 0
                    ? round(($latestRecord['total_asset'] - $previousRecord['total_asset']) / $previousRecord['total_asset'] * 100, 2)
                    : 0;
            }
        }
        
        $transferTotal = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->count();

        $transferTotalPages = max(1, ceil($transferTotal / $pageSize));
        $transferPage = min($transferPage, $transferTotalPages);
        $transferOffset = ($transferPage - 1) * $pageSize;

        $transfers = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->order('transfer_date', 'desc')
            ->order('created_at', 'desc')
            ->limit($transferOffset, $pageSize)
            ->select()
            ->toArray();
        
        $transferPagination = [
            'current_page' => $transferPage,
            'total_pages' => $transferTotalPages,
            'total' => $transferTotal,
            'has_prev' => $transferPage > 1,
            'has_next' => $transferPage < $transferTotalPages
        ];
        
        // 计算transfer_shares_calc用于正确显示剩余份额
        $transferSharesCalc = $this->calculateConfirmedTransfersShares($queryFrom == $userId ? $queryTo : $queryFrom, $transfers);
        
        return $this->jsonSuccess([
            'investor' => $manager,
            'principal' => $latestPrincipal,
            'shares' => $latestShares,
            'totalAsset' => $latestTotalAsset,
            'profit' => $latestTotalAsset - $latestPrincipal,
            'dailyProfit' => $dailyProfit,
            'dailyRate' => $dailyRate,
            'currentNetValue' => $currentNetValue,
            'assetRecords' => $assetRecords,
            'assetPagination' => $assetPagination,
            'transfers' => $transfers,
            'transferSharesCalc' => $transferSharesCalc,
            'transferPagination' => $transferPagination
        ]);
    }

    public function getHelpDocs()
    {
        $categoryId = intval($this->request->get('category_id', 0));

        try {
            Db::execute("CREATE TABLE IF NOT EXISTS `help_categories` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `name` varchar(50) NOT NULL DEFAULT '',
                `sort_order` int(11) NOT NULL DEFAULT 0,
                `status` tinyint(1) NOT NULL DEFAULT 1,
                `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            Db::execute("CREATE TABLE IF NOT EXISTS `help_docs` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `category_id` int(11) unsigned NOT NULL DEFAULT 0,
                `title` varchar(200) NOT NULL DEFAULT '',
                `content` text,
                `sort_order` int(11) NOT NULL DEFAULT 0,
                `status` tinyint(1) NOT NULL DEFAULT 1,
                `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_category_id` (`category_id`),
                KEY `idx_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (\Exception $e) {}

        $categories = Db::table('help_categories')
            ->where('status', 1)
            ->order('sort_order', 'asc')
            ->order('id', 'asc')
            ->select()
            ->toArray();

        $query = Db::table('help_docs')
            ->alias('d')
            ->leftJoin('help_categories c', 'd.category_id = c.id')
            ->field('d.id, d.category_id, d.title, d.content, d.created_at, c.name as category_name')
            ->where('d.status', 1)
            ->order('d.sort_order', 'asc')
            ->order('d.id', 'desc');

        if ($categoryId > 0) {
            $query->where('d.category_id', $categoryId);
        }

        $docs = $query->select()->toArray();

        return $this->jsonSuccess([
            'categories' => $categories,
            'docs' => $docs
        ]);
    }

    public function getDonateInfo()
    {
        $configs = Db::table('system_config')
            ->whereIn('config_key', ['donate_title', 'donate_content', 'donate_wechat_qr', 'donate_alipay_qr'])
            ->select()
            ->toArray();

        $settings = [];
        foreach ($configs as $c) {
            $settings[$c['config_key']] = $c['config_value'];
        }

        $baseUrl = $this->request->domain();

        $wechatQr = $settings['donate_wechat_qr'] ?? '';
        if (!empty($wechatQr)) {
            if (strpos($wechatQr, 'http') !== 0 && strpos($wechatQr, '//') !== 0) {
                $wechatQr = rtrim($baseUrl, '/') . '/' . ltrim($wechatQr, '/');
            }
        }

        $alipayQr = $settings['donate_alipay_qr'] ?? '';
        if (!empty($alipayQr)) {
            if (strpos($alipayQr, 'http') !== 0 && strpos($alipayQr, '//') !== 0) {
                $alipayQr = rtrim($baseUrl, '/') . '/' . ltrim($alipayQr, '/');
            }
        }

        return $this->jsonSuccess([
            'title' => $settings['donate_title'] ?? '支持作者',
            'content' => $settings['donate_content'] ?? '',
            'wechat_qr' => $wechatQr,
            'alipay_qr' => $alipayQr
        ]);
    }

    public function getStockData()
    {
        $keyword = $this->request->get('keyword', '');
        $market = $this->request->get('market', '');
        $page = intval($this->request->get('page', 1));
        $pageSize = min(intval($this->request->get('page_size', 30)), 100);

        Db::execute("CREATE TABLE IF NOT EXISTS `stock_data` (
            `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `stock_code` varchar(20) NOT NULL DEFAULT '' COMMENT '股票代码',
            `stock_name` varchar(50) NOT NULL DEFAULT '' COMMENT '股票名称',
            `open_price` decimal(10,3) DEFAULT 0,
            `close_price` decimal(10,3) DEFAULT 0,
            `high_price` decimal(10,3) DEFAULT 0,
            `low_price` decimal(10,3) DEFAULT 0,
            `pre_close` decimal(10,3) DEFAULT 0,
            `change_amount` decimal(10,3) DEFAULT 0,
            `change_percent` decimal(10,3) DEFAULT 0,
            `turnover_rate` decimal(10,3) DEFAULT 0,
            `volume` bigint(20) DEFAULT 0,
            `amount` decimal(18,2) DEFAULT 0,
            `market_cap` decimal(18,2) DEFAULT 0,
            `circulating_cap` decimal(18,2) DEFAULT 0,
            `pe_ratio` decimal(10,2) DEFAULT 0,
            `pb_ratio` decimal(10,2) DEFAULT 0,
            `industry` varchar(50) DEFAULT '',
            `market` varchar(20) DEFAULT '',
            `region` varchar(30) DEFAULT '',
            `trade_date` date DEFAULT NULL,
            `updated_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_code_date` (`stock_code`,`trade_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $query = Db::table('stock_data');

        if (!empty($keyword)) {
            $query->where(function($q) use ($keyword) {
                $q->whereLike('stock_code', "%{$keyword}%")
                  ->whereOr()->whereLike('stock_name', "%{$keyword}%");
            });
        }
        if (!empty($market)) {
            $query->where('market', $market);
        }

        $total = $query->count();
        $list = $query->order('change_percent', 'desc')
            ->page($page, $pageSize)
            ->select()
            ->toArray();

        return $this->jsonSuccess([
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize
        ]);
    }

    public function getTradingNote()
    {
        $id = intval($this->request->get('id', 0));
        if ($id <= 0) {
            return $this->jsonError('无效ID');
        }

        $note = Db::table('trading_notes')->where('id', $id)->find();
        if (!$note) {
            return $this->jsonError('笔记不存在');
        }

        return $this->jsonSuccess($note);
    }

    private static function convertInternalToPublicUrl($url)
    {
        if (empty($url) || strpos($url, 'http') !== 0) {
            return $url;
        }
        if (strpos($url, '-internal.aliyuncs.com') !== false || strpos($url, '-internal.oss-cn-') !== false) {
            $url = str_replace('-internal.aliyuncs.com', '.aliyuncs.com', $url);
            $url = str_replace('-internal.oss-cn-', '.oss-cn-', $url);
        }
        return $url;
    }

    public function getManagerProducts(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $userId = $this->getUserId();
        $managerId = intval($request->get('manager_id', 0));
        $transferType = $request->get('transfer_type', '');

        if ($managerId <= 0) {
            return $this->jsonError('请选择基金经理');
        }

        // 如果选择的是自己，默认返回"基金经理ID+A0"
        if ($managerId == $userId) {
            $defaultProduct = [
                'product_id' => $managerId . 'A0',
                'product_name' => $managerId . 'A0',
                'display_name' => $managerId . 'A0'
            ];
            return $this->jsonSuccess([$defaultProduct]);
        }

        // 获取该投资人在该基金经理下实际有买入记录的产品
        $investedProducts = Db::table('transfers')
            ->where('from_user_id', $managerId)
            ->where('to_user_id', $userId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('product_id', 'not null')
            ->where('product_id', '<>', '')
            ->group('product_id')
            ->column('product_id');

        // 获取基金经理的产品
        $allProducts = Db::table('products')
            ->where('status', 1)
            ->order('product_type', 'asc')
            ->order('sort_order', 'asc')
            ->order('id', 'asc')
            ->select()
            ->toArray();

        $userProductStatus = Db::table('user_products')
            ->where('user_id', $managerId)
            ->column('status', 'product_id');

        // 定义默认启用的产品
        $defaultEnabledProducts = ['AA', 'BB', 'A0'];

        $products = [];
        foreach ($allProducts as $p) {
            $p['display_name'] = $managerId . $p['name'];
            $p['product_name'] = $p['display_name'];
            $p['product_id'] = $p['display_name'];

            // 判断用户状态
            if (isset($userProductStatus[$p['id']])) {
                $p['user_status'] = $userProductStatus[$p['id']];
            } else {
                if (in_array($p['name'], $defaultEnabledProducts)) {
                    $p['user_status'] = 1;
                } else {
                    $p['user_status'] = 0;
                }
            }

            // 如果是买入类型，只返回启用的产品且不包含A0
            if ($transferType === 'in') {
                if ($p['user_status'] == 1 && $p['name'] != 'A0') {
                    $products[] = $p;
                }
            } else {
                // 赎回类型，只返回投资人实际有买入记录的产品
                if (in_array($p['display_name'], $investedProducts)) {
                    $products[] = $p;
                }
            }
        }

        return $this->jsonSuccess($products);
    }
}
