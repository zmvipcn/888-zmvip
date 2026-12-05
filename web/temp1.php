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

        // DEBUG: 写入日志确认代码版本
        @file_put_contents(__DIR__ . '/../../runtime/api_debug.log', date('Y-m-d H:i:s') . " [getTransfers] userId={$userId} START\n", FILE_APPEND);

        // 对应网站Transfers.php: 资金管理-基金经理收到的资金记录
        $confirmedTransfers = \think\facade\Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u', 't.from_user_id = u.id')
            ->where('t.to_user_id', $userId)
            ->where('t.confirmed', 1)
            ->where('t.delete_requested', 0)
            ->field('t.*, u.real_name as from_name, u.username as from_username')
            ->order('t.transfer_date', 'desc')
            ->order('t.id', 'desc')
            ->select()
            ->toArray();

        $pendingTransfers = \think\facade\Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u', 't.from_user_id = u.id')
            ->where('t.to_user_id', $userId)
            ->where('t.confirmed', 0)
            ->field('t.*, u.real_name as from_name, u.username as from_username')
            ->order('t.transfer_date', 'desc')
            ->order('t.id', 'desc')
            ->select()
            ->toArray();

        $deleteRequestedTransfers = \think\facade\Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u', 't.from_user_id = u.id')
            ->where('t.to_user_id', $userId)
            ->where('t.delete_requested', 1)
            ->where('t.confirmed', 1)
            ->field('t.*, u.real_name as from_name, u.username as from_username')
            ->order('t.transfer_date', 'desc')
            ->order('t.id', 'desc')
            ->select()
            ->toArray();

        $allTransfers = array_merge($confirmedTransfers, $pendingTransfers, $deleteRequestedTransfers);

        $data = [];
        foreach ($allTransfers as $transfer) {
            $data[] = [
                'id' => $transfer['id'],
                'fromUserId' => $transfer['from_user_id'],
                'toUserId' => $transfer['to_user_id'],
                'transferType' => $transfer['transfer_type'],
                'amount' => (float)$transfer['amount'],
                'shares' => (float)$transfer['shares'],
                'pricePerShare' => (float)$transfer['price_per_share'],
                'remainingShares' => (float)$transfer['remaining_shares'],
                'transferDate' => $transfer['transfer_date'],
                'notes' => $transfer['notes'] ?? '',
                'confirmed' => $transfer['confirmed'],
                'confirmedAt' => $transfer['confirmed_at'] ?? '',
                'fromName' => $transfer['from_name'] ?? $transfer['from_username'] ?? ('ID:' . $transfer['from_user_id']),
                'toName' => '',
                'createdAt' => $transfer['created_at'] ?? ''
            ];
        }

        @file_put_contents(__DIR__ . '/../../runtime/api_debug.log', date('Y-m-d H:i:s') . " [getTransfers] confirmed=" . count($confirmedTransfers) . " pending=" . count($pendingTransfers) . " deleteReq=" . count($deleteRequestedTransfers) . " total=" . count($data) . "\n", FILE_APPEND);

        return $this->jsonSuccess($data);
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
        if ($transfer['to_user_id'] != $userId) {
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
                ->where('manager_id', $userId)
                ->where('investor_id', $transfer['from_user_id'])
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
                    'manager_id' => $userId,
                    'investor_id' => $transfer['from_user_id'],
                    'share_ratio' => 50,
                    'start_date' => $transfer['transfer_date'],
                    'status' => 'active',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
            }
        }
        
        $fromUser = Db::table('users')->where('id', $transfer['from_user_id'])->find();
        \app\service\NotificationService::create(
            $transfer['from_user_id'],
            'transfer_confirmed',
            '资金转入已确认',
            '【' . ($user['real_name'] ?? $user['username']) . '】已确认您转入的 ¥' . number_format($transfer['amount'], 2) . ' 资金',
            '/transfers'
        );
        
        logOperation('confirm_transfer', 'transfers', "确认转账 ID: {$transferId}");
        return $this->jsonSuccess(null, '已确认转账记录！');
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
    
    public function getAppInfo()
    {
        $version = Db::name('app_versions')
            ->where('status', 1)
            ->where('platform', 'in', ['android', 'both'])
            ->order('version_code', 'desc')
            ->find();
        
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
        $latestApp = Db::table('app_versions')
            ->where('status', 1)
            ->order('created_at', 'desc')
            ->find();
        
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
            ->where('ps.status', 'active')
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
    
    private function getInvestorAssetRecords($managerId, $investorId, $startDate, $totalShares, $shareRatio, $principal)
    {
        $netValues = Db::table('net_values')
            ->where('user_id', $managerId)
            ->where('value_date', '>=', $startDate)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();

        if (empty($netValues)) {
            return [];
        }

        $transfers = Db::table('transfers')
            ->where('from_user_id', $managerId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1)
            ->where('transfer_date', '>=', $startDate)
            ->order('transfer_date', 'asc')
            ->field('transfer_date, transfer_type, shares, amount')
            ->select()
            ->toArray();
        
        if (empty($transfers)) {
            return [];
        }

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
            
            $todayAmountIn = isset($amountInByDate[$currentDate]) ? $amountInByDate[$currentDate] : 0;
            $todayAmountOut = isset($amountOutByDate[$currentDate]) ? $amountOutByDate[$currentDate] : 0;
            $todaySharesIn = isset($sharesInByDate[$currentDate]) ? $sharesInByDate[$currentDate] : 0;
            $todayNetPrincipalIn = isset($principalByDate[$currentDate]) ? $principalByDate[$currentDate] : 0;
            
            if ($todayAmountIn > 0) {
                $stoppedRecording = false;
            }
            
            if ($stoppedRecording) {
                continue;
            }
            
            $currentShares = $previousShares;
            $currentPrincipal = $previousPrincipal;
            
            if ($todayAmountIn > 0 || $todayAmountOut > 0) {
                $netAmount = $todayAmountIn - $todayAmountOut;
                
                if ($netAmount > 0) {
                    $currentShares = $previousShares + $todaySharesIn;
                    $currentPrincipal = $previousPrincipal + $todayAmountIn;
                } else if ($netAmount < 0) {
                    if ($previousTotalAsset > 0) {
                        $ratio = 1 - $todayAmountOut / $previousTotalAsset;
                        $currentShares = $previousShares * $ratio;
                        $currentPrincipal = $previousPrincipal * $ratio;
                    }
                }
            }
            
            $fundTotalAsset = $currentShares * $currentNetValue;
            $fundProfit = $fundTotalAsset - $currentPrincipal;
            $investorProfit = $fundProfit * $shareRatio;
            $investorTotalAsset = $currentPrincipal + $investorProfit;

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

            if ($previousNetValue !== null && $previousTotalAsset !== null) {
                $dailyProfit = $investorTotalAsset - $previousTotalAsset - $todayNetPrincipalIn;
                
                $dailyRate = $previousTotalAsset > 0
                    ? round($dailyProfit / $previousTotalAsset * 100, 2)
                    : 0;
                
                $record['daily_profit'] = $dailyProfit;
                $record['daily_rate'] = $dailyRate;
            }

            $records[] = $record;

            if ($isZeroShares) {
                $stoppedRecording = true;
            }

            $previousNetValue = $currentNetValue;
            $previousTotalAsset = $investorTotalAsset;
            $previousShares = $currentShares;
            $previousPrincipal = $currentPrincipal;
        }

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

        if ($managerId <= 0) {
            return $this->jsonSuccess([
                'total_asset' => 0,
                'principal' => 0,
                'shares' => 0,
                'previous_date' => null
            ]);
        }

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
        $totalShares = floatval($sharesIn) - floatval($sharesOut);

        $assetRecords = $this->getInvestorAssetRecords($managerId, $userId, $startDate, $totalShares, $shareRatio, $principal);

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
