<?php

namespace app\controller;

use app\BaseController;
use app\middleware\Auth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;
use app\service\NetValueService;

class Transfers extends BaseController
{
    protected $middleware = [Auth::class];
    
    private function verifyTradePassword($user, string $password): array
    {
        return (new \app\service\MmTradePasswordService())->verify($user, $password);
    }

    public function index()
    {
        $userId = Session::get('user_id');
        $pageTitle = '基金管理';
        $isAdmin = Session::get('role') === 'admin';
        
        $this->ensureProductsTables();
        
        $action = $this->request->post('action');
        $success = '';
        $error = '';
        
        if ($this->request->isPost() && $action) {
            switch ($action) {
                case 'add_transfer':
                    $result = $this->handleAddTransfer($userId);
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    break;

                case 'confirm_transfer':
                    $result = $this->handleConfirmTransfer($userId);
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    break;

                case 'reject_transfer':
                    $result = $this->handleRejectTransfer($userId);
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    break;

                case 'delete_transfer':
                    $result = $this->handleDeleteTransfer($userId);
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    break;

                case 'confirm_delete_transfer':
                    $result = $this->handleConfirmDeleteTransfer($userId);
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    break;

                case 'cancel_transfer':
                    $result = $this->handleCancelTransfer($userId);
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    break;

                case 'cancel_delete_request':
                    $result = $this->handleCancelDeleteRequest($userId);
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    break;

                // 投资人管理相关操作
                case 'edit_investor':
                    $result = $this->handleEditInvestor($userId);
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    break;

                case 'cancel_edit_request':
                    $result = $this->handleCancelEditRequest($userId);
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    break;
                    
                case 'confirm_investor_change':
                    $result = $this->handleConfirmInvestorChange($userId);
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    break;
                    
                case 'reject_investor_change':
                    $result = $this->handleRejectInvestorChange($userId);
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    break;

                case 'remove_investor':
                    $result = $this->handleRemoveInvestor($userId);
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    break;

                case 'toggle_product_status':
                    $productId = intval($this->request->post('product_id', 0));
                    if ($productId > 0) {
                        // 检查产品是否允许被禁用
                        $product = Db::table('products')
                            ->where('id', $productId)
                            ->find();

                        if ($product && $product['name'] === 'A0') {
                            // A0产品不允许用户禁用
                            $error = '该产品为系统必需产品，无法禁用！';
                            break;
                        }

                        // 先获取当前显示的默认状态
                        $defaultEnabledProducts = ['AA', 'BB', 'A0'];
                        $isDefaultEnabled = $product && in_array($product['name'], $defaultEnabledProducts);
                        
                        $existing = Db::table('user_products')
                            ->where('user_id', $userId)
                            ->where('product_id', $productId)
                            ->find();
                            
                        if ($existing) {
                            // 已存在记录，直接切换
                            $newStatus = $existing['status'] == 1 ? 0 : 1;
                            Db::table('user_products')
                                ->where('id', $existing['id'])
                                ->update(['status' => $newStatus, 'updated_at' => date('Y-m-d H:i:s')]);
                        } else {
                            // 首次切换，默认状态是启用就切到禁用，默认禁用就切到启用
                            $newStatus = $isDefaultEnabled ? 0 : 1;
                            Db::table('user_products')->insert([
                                'user_id' => $userId,
                                'product_id' => $productId,
                                'status' => $newStatus,
                                'created_at' => date('Y-m-d H:i:s'),
                                'updated_at' => date('Y-m-d H:i:s')
                            ]);
                        }

                        logOperation('toggle_product_status', 'user_products', "切换产品状态 ID:{$productId}");
                        $success = '产品状态已更新！';
                        return redirect('/transfers/index')->with(['success' => $success]);
                    }
                    break;
            }
        }
        
        $pageSize = 20;
        $page = max(1, intval($this->request->get('page', 1)));
        $offset = ($page - 1) * $pageSize;
        
        // 获取筛选参数
        $filterDate = $this->request->get('filter_date', '');
        $filterProduct = $this->request->get('filter_product', '');
        $filterInvestor = $this->request->get('filter_investor', '');
        $filterType = $this->request->get('filter_type', '');
        
        // 构建查询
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
            $query->where('t.to_user_id', $filterInvestor);
        }
        if ($filterType) {
            $query->where('t.transfer_type', $filterType);
        }
        
        $totalCount = (clone $query)->count();
        $totalPages = ceil($totalCount / $pageSize);

        $userInitiatedTransfers = (clone $query)
            ->field('t.*, u.real_name as to_name')
            ->order('t.transfer_date', 'desc')
            ->order('t.id', 'desc')
            ->limit($offset, $pageSize)
            ->select()
            ->toArray();
        
        // 获取所有可选的筛选选项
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
        
        $pendingTransfers = Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u1', 't.to_user_id = u1.id')
            ->leftJoin('users u2', 't.from_user_id = u2.id')
            ->where(function($query) use ($userId) {
                $query->where('t.from_user_id', $userId)  // from_user_id是基金经理
                      ->where('t.confirmed', 0);
            })
            ->whereOr(function($query) use ($userId) {
                $query->where('t.from_user_id', $userId)  // from_user_id是基金经理
                      ->where('t.delete_requested', 1)
                      ->where('t.confirmed', 1);
            })
            ->field('t.*, u1.real_name as to_name, u2.real_name as from_name')
            ->order('t.transfer_date', 'desc')
            ->order('t.id', 'desc')
            ->limit(20)
            ->select()
            ->toArray();
        
        $currentUser = Db::table('users')->where('id', $userId)->find();

        // 获取最新份额统计
        $latestShares = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'desc')
            ->find();

        // 获取统计数据（累计转入、累计转出）
        $stats = [
            'total_in' => Db::table('transfers')
                ->where('to_user_id', $userId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->sum('amount'),
            'total_out' => Db::table('transfers')
                ->where('to_user_id', $userId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->sum('amount')
        ];

        if (!Session::has('csrf_token')) {
            Session::set('csrf_token', bin2hex(random_bytes(32)));
        }

        // 构建分页额外参数
        $extraParams = '';
        if ($filterDate) {
            $extraParams .= '&filter_date=' . urlencode($filterDate);
        }
        if ($filterProduct) {
            $extraParams .= '&filter_product=' . urlencode($filterProduct);
        }
        if ($filterInvestor) {
            $extraParams .= '&filter_investor=' . urlencode($filterInvestor);
        }
        if ($filterType) {
            $extraParams .= '&filter_type=' . urlencode($filterType);
        }
        
        $pagination = [
            'current_page' => $page,
            'total_pages' => $totalPages,
            'total' => $totalCount,
            'page_size' => $pageSize,
            'has_prev' => $page > 1,
            'has_next' => $page < $totalPages
        ];

        // 获取投资人数据
        $investorsData = $this->getInvestorsData($userId);
        
        // 获取发起的待确认修改请求
        $pendingChangeRequests = Db::table('investor_change_requests')
            ->alias('r')
            ->leftJoin('users u', 'r.investor_id = u.id')
            ->where('r.manager_id', $userId)
            ->where('r.status', 'pending')
            ->field('r.*, u.real_name as investor_name, u.username as investor_username')
            ->order('r.created_at', 'desc')
            ->select()
            ->toArray();

        // 计算"我发起的资金记录"的剩余份额和单价
        $myTransfersCalc = $this->calculateMyTransfersShares($userId, $userInitiatedTransfers);

        // 获取"我的分红"数据
        $myDividends = $this->getMyDividends($userId);

        // 获取用户产品列表
        $userProducts = $this->getUserProducts($userId);

        View::assign([
            'pageTitle' => $pageTitle,
            'isAdmin' => $isAdmin,
            'success' => $success,
            'error' => $error,
            'userInitiatedTransfers' => $userInitiatedTransfers,
            'myTransfersCalc' => $myTransfersCalc,
            'pendingTransfers' => $pendingTransfers,
            'currentUser' => $currentUser,
            'csrf_token' => Session::get('csrf_token'),
            'pagination' => $pagination,
            'extraParams' => $extraParams,
            'investors' => $investorsData['investors'],
            'investorRecords' => $investorsData['investorRecords'],
            'latestShares' => $latestShares,
            'stats' => $stats,
            'pendingChangeRequests' => $pendingChangeRequests,
            'myDividends' => $myDividends,
            'userProducts' => $userProducts,
            // 筛选参数
            'filterDate' => $filterDate,
            'filterProduct' => $filterProduct,
            'filterInvestor' => $filterInvestor,
            'filterType' => $filterType,
            // 筛选选项
            'allProducts' => $allProducts,
            'allInvestors' => $allInvestors
        ]);

        return View::fetch('transfers/index');
    }

    /**
     * 获取投资人相关数据
     */
    private function getInvestorsData($userId)
    {
        // 我的投资人列表
        $investors = Db::table('profit_sharing')
            ->alias('ps')
            ->join('users u', 'ps.investor_id = u.id')
            ->where('ps.manager_id', $userId)
            ->field('ps.*, u.username, u.real_name, u.phone, u.email')
            ->order('ps.created_at', 'desc')
            ->select()
            ->toArray();

        foreach ($investors as &$investor) {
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
        }
        unset($investor);

        // 投资记录：按投资用户+产品名称分组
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
        $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;

        $investorRecords = [];
        foreach ($transfers as $transfer) {
            $investorId = $transfer['investor_id'];
            $productId = $transfer['product_id'];
            
            // 获取该投资人的profit_sharing关系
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
            // 从产品中获取分红/手续费比例
            $shareRatio = 0.5; // 默认50%
            if ($productId) {
                $productName = preg_replace('/^\d+/', '', $productId);
                $product = Db::table('products')->where('name', $productName)->find();
                if ($product && $product['product_type'] === 'A') {
                    $shareRatio = floatval($product['dividend_ratio']) / 100;
                }
            }
            
            // 计算该投资人该产品的统计数据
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
            
            // 从资产记录列表获取最新日期的数据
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

        // 排序：本账号在最前面，然后按投资用户ID，再按产品名称
        usort($investorRecords, function($a, $b) use ($userId) {
            // 1. 本账号排在最前面
            $aIsSelf = ($a['investor_id'] == $userId);
            $bIsSelf = ($b['investor_id'] == $userId);
            
            if ($aIsSelf && !$bIsSelf) {
                return -1;
            }
            if (!$aIsSelf && $bIsSelf) {
                return 1;
            }
            
            // 2. 按投资用户ID排序
            if ($a['investor_id'] != $b['investor_id']) {
                return $a['investor_id'] - $b['investor_id'];
            }
            
            // 3. 按产品名称排序
            return strcmp($a['product_id'], $b['product_id']);
        });

        return [
            'investors' => $investors,
            'investorRecords' => $investorRecords
        ];
    }

    /**
     * 获取"我的分红"数据
     * 总资产 = 净值记录中最新总资产 - 投资记录总资产总和
     * 盈亏 = 本条记录中的总资产
     */
    private function getMyDividends($userId)
    {
        // 获取净值记录中最新总资产
        $latestNetValue = Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'desc')
            ->find();
        $netValueTotalAsset = $latestNetValue ? floatval($latestNetValue['total_asset']) : 0;

        // 获取投资记录总资产总和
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
            $shareRatio = 0.5; // 默认50%，因为没有产品筛选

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

        // 计算我的分红总资产
        $myDividendTotalAsset = $netValueTotalAsset - $investorTotalAssetSum;

        return [
            'total_asset' => $myDividendTotalAsset,
            'profit' => $myDividendTotalAsset,
            'net_value_total' => $netValueTotalAsset,
            'investor_total' => $investorTotalAssetSum
        ];
    }

    private function ensureProductsTables()
    {
        try {
            Db::execute("CREATE TABLE IF NOT EXISTS `products` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `product_type` varchar(10) NOT NULL DEFAULT 'A',
                `name` varchar(50) NOT NULL,
                `dividend_method` varchar(20) NOT NULL DEFAULT '分摊盈亏',
                `dividend_ratio` decimal(5,2) DEFAULT 50.00,
                `status` tinyint(1) NOT NULL DEFAULT 1,
                `remark` varchar(255) DEFAULT '',
                `sort_order` int(11) NOT NULL DEFAULT 0,
                `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            Db::execute("CREATE TABLE IF NOT EXISTS `user_products` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `user_id` int(11) unsigned NOT NULL,
                `product_id` int(11) unsigned NOT NULL,
                `status` tinyint(1) NOT NULL DEFAULT 1,
                `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_user_product` (`user_id`, `product_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            
            // 确保transfers表有product_id和product_name字段
            try {
                $columns = Db::query("SHOW COLUMNS FROM `transfers` LIKE 'product_id'");
                if (empty($columns)) {
                    Db::execute("ALTER TABLE `transfers` ADD COLUMN `product_id` VARCHAR(100) DEFAULT '' AFTER `notes`");
                }
            } catch (\Exception $e) {
                // 忽略错误，字段可能已存在
            }
            
            try {
                $columns = Db::query("SHOW COLUMNS FROM `transfers` LIKE 'product_name'");
                if (empty($columns)) {
                    Db::execute("ALTER TABLE `transfers` ADD COLUMN `product_name` VARCHAR(100) DEFAULT '' AFTER `product_id`");
                }
            } catch (\Exception $e) {
                // 忽略错误，字段可能已存在
            }

            $count = Db::table('products')->count();
            if ($count == 0) {
                foreach (['AA','AB','AC','AD','AE'] as $p) {
                    Db::table('products')->insert([
                        'product_type' => 'A', 'name' => $p,
                        'dividend_method' => '分摊盈亏', 'dividend_ratio' => 50.00,
                        'status' => 1, 'remark' => '', 'sort_order' => 0
                    ]);
                }
                foreach (['BA','BB','BC','BD','BE'] as $p) {
                    Db::table('products')->insert([
                        'product_type' => 'B', 'name' => $p,
                        'dividend_method' => '手续费', 'dividend_ratio' => 1.00,
                        'status' => 1, 'remark' => '赎回时收取', 'sort_order' => 0
                    ]);
                }
            }
        } catch (\Exception $e) {
        }
    }

    private function getUserProducts($userId)
    {
        $allProducts = Db::table('products')
            ->order('product_type', 'asc')
            ->order('sort_order', 'asc')
            ->order('id', 'asc')
            ->select()
            ->toArray();

        $userProductStatus = Db::table('user_products')
            ->where('user_id', $userId)
            ->column('status', 'product_id');

        // 定义默认启用的产品（除这些外，其他默认禁用）
        $defaultEnabledProducts = ['AA', 'BB', 'A0']; // A0始终启用且不可禁用

        $result = [];
        foreach ($allProducts as $p) {
            $p['display_name'] = $userId . $p['name'];

            // 判断用户状态
            if (isset($userProductStatus[$p['id']])) {
                // 用户已设置过状态，使用用户设置的状态
                $p['user_status'] = $userProductStatus[$p['id']];
            } else {
                // 用户未设置过状态，使用默认状态
                if (in_array($p['name'], $defaultEnabledProducts)) {
                    $p['user_status'] = 1; // 默认启用
                } else {
                    $p['user_status'] = 0; // 默认禁用
                }
            }
            
            // 设置can_disable属性，A0产品不能禁用
            if ($p['name'] === 'A0') {
                $p['can_disable'] = 0;
            } else {
                $p['can_disable'] = 1;
            }

            $result[] = $p;
        }

        return $result;
    }

    /**
     * 处理修改投资人请求
     */
    private function handleEditInvestor($userId)
    {
        $investorRelId = intval($this->request->post('investor_rel_id', 0));
        $startDate = $this->request->post('start_date', '');
        $notes = $this->request->post('notes', '');
        $password = $this->request->post('password', '');

        if ($investorRelId <= 0) {
            return ['error' => '无效的投资人关系ID！'];
        }

        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user) {
            return ['error' => '用户不存在！'];
        }

        $verify = $this->verifyTradePassword($user, (string) $password);
        if (!$verify['ok']) {
            return ['error' => (string) $verify['message']];
        }

        $relation = Db::table('profit_sharing')
            ->where('id', $investorRelId)
            ->where('manager_id', $userId)
            ->find();

        if (!$relation) {
            return ['error' => '无权修改此投资人信息！'];
        }

        $existingRequest = Db::table('investor_change_requests')
            ->where('investor_rel_id', $investorRelId)
            ->where('status', 'pending')
            ->find();

        if ($existingRequest) {
            return ['error' => '该投资人已有待确认的修改请求！'];
        }

        Db::table('investor_change_requests')->insert([
            'investor_rel_id' => $investorRelId,
            'manager_id' => $userId,
            'investor_id' => $relation['investor_id'],
            'old_start_date' => $relation['start_date'],
            'new_start_date' => $startDate,
            'old_notes' => $relation['notes'],
            'new_notes' => $notes,
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s')
        ]);

        $changeContent = [];
        if ($relation['start_date'] != $startDate) {
            $changeContent[] = '开始日期 ' . $relation['start_date'] . ' → ' . $startDate;
        }

        $manager = Db::table('users')->where('id', $userId)->find();
        \app\service\NotificationService::notifyInvestorChangeRequest(
            $relation['investor_id'],
            $manager['real_name'] ?? $manager['username'],
            implode('；', $changeContent)
        );

        logOperation('request_edit_investor', 'transfers', "发起修改投资人请求 ID: {$investorRelId}");
        return ['success' => '修改请求已发送，等待投资人确认！'];
    }

    /**
     * 处理撤销修改请求
     */
    private function handleCancelEditRequest($userId)
    {
        $requestId = intval($this->request->post('request_id', 0));
        $password = $this->request->post('password', '');

        if ($requestId <= 0) {
            return ['error' => '无效的请求ID！'];
        }

        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user) {
            return ['error' => '用户不存在！'];
        }

        $verify = $this->verifyTradePassword($user, (string) $password);
        if (!$verify['ok']) {
            return ['error' => (string) $verify['message']];
        }

        $request = Db::table('investor_change_requests')
            ->where('id', $requestId)
            ->where('manager_id', $userId)
            ->where('status', 'pending')
            ->find();

        if (!$request) {
            return ['error' => '修改请求不存在或已处理！'];
        }

        Db::table('investor_change_requests')
            ->where('id', $requestId)
            ->update(['status' => 'cancelled', 'updated_at' => date('Y-m-d H:i:s')]);

        $manager = Db::table('users')->where('id', $userId)->find();
        \app\service\NotificationService::notifyInvestorChangeCancelled(
            $request['investor_id'],
            $manager['real_name'] ?? $manager['username']
        );

        logOperation('cancel_edit_request', 'transfers', "撤销修改投资人请求 ID: {$requestId}");
        return ['success' => '修改请求已撤销！'];
    }
    
    /**
     * 处理确认投资人修改请求（基金经理确认）
     */
    private function handleConfirmInvestorChange($userId)
    {
        $requestId = intval($this->request->post('request_id', 0));
        $password = $this->request->post('password', '');
        
        if ($requestId <= 0) {
            return ['error' => '无效的请求ID！'];
        }
        
        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user) {
            return ['error' => '用户不存在！'];
        }

        $verify = $this->verifyTradePassword($user, (string) $password);
        if (!$verify['ok']) {
            return ['error' => (string) $verify['message']];
        }
        
        $changeRequest = Db::table('investor_change_requests')
            ->where('id', $requestId)
            ->where('manager_id', $userId)
            ->where('status', 'pending')
            ->find();
        
        if (!$changeRequest) {
            return ['error' => '未找到待确认的修改请求！'];
        }
        
        Db::table('profit_sharing')
            ->where('id', $changeRequest['investor_rel_id'])
            ->update([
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
            $changeRequest['investor_id'],
            $user['real_name'] ?? $user['username']
        );
        
        logOperation('confirm_investor_change', 'transfers', "确认修改投资人请求 ID: {$requestId}");
        return ['success' => '修改请求已确认！'];
    }
    
    /**
     * 处理拒绝投资人修改请求（基金经理拒绝）
     */
    private function handleRejectInvestorChange($userId)
    {
        $requestId = intval($this->request->post('request_id', 0));
        $password = $this->request->post('password', '');
        
        if ($requestId <= 0) {
            return ['error' => '无效的请求ID！'];
        }
        
        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user) {
            return ['error' => '用户不存在！'];
        }

        $verify = $this->verifyTradePassword($user, (string) $password);
        if (!$verify['ok']) {
            return ['error' => (string) $verify['message']];
        }
        
        $changeRequest = Db::table('investor_change_requests')
            ->where('id', $requestId)
            ->where('manager_id', $userId)
            ->where('status', 'pending')
            ->find();
        
        if (!$changeRequest) {
            return ['error' => '未找到待确认的修改请求！'];
        }
        
        Db::table('investor_change_requests')
            ->where('id', $requestId)
            ->update([
                'status' => 'rejected',
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        
        \app\service\NotificationService::notifyInvestorChangeRejected(
            $changeRequest['investor_id'],
            $user['real_name'] ?? $user['username']
        );
        
        logOperation('reject_investor_change', 'transfers', "拒绝修改投资人请求 ID: {$requestId}");
        return ['success' => '修改请求已拒绝！'];
    }

    /**
     * 处理移除投资人
     */
    private function handleRemoveInvestor($userId)
    {
        $investorRelId = intval($this->request->post('investor_rel_id', 0));
        $password = $this->request->post('password', '');

        if ($investorRelId <= 0) {
            return ['error' => '无效的投资人关系ID！'];
        }

        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user) {
            return ['error' => '用户不存在！'];
        }

        $verify = $this->verifyTradePassword($user, (string) $password);
        if (!$verify['ok']) {
            return ['error' => (string) $verify['message']];
        }

        $relation = Db::table('profit_sharing')
            ->where('id', $investorRelId)
            ->where('manager_id', $userId)
            ->find();

        if (!$relation) {
            return ['error' => '无权移除此投资人！'];
        }

        $startDate = $relation['start_date'];
        $sharesIn = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $relation['investor_id'])
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('shares');

        $sharesOut = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $relation['investor_id'])
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->where('transfer_date', '>=', $startDate)
            ->sum('shares');

        $totalShares = $sharesIn - $sharesOut;

        if ($totalShares >= 0.001) {
            return ['error' => '份额必须低于0.001才能移除！当前份额：' . number_format($totalShares, 4)];
        }

        Db::table('profit_sharing')
            ->where('id', $investorRelId)
            ->update([
                'status' => 'inactive',
                'end_date' => date('Y-m-d'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);

        $manager = Db::table('users')->where('id', $userId)->find();
        \app\service\NotificationService::create(
            $relation['investor_id'],
            'investor_removed',
            '投资人关系已终止',
            '【' . ($manager['real_name'] ?? $manager['username']) . '】已终止与您的投资人关系',
            '/transfers'
        );

        logOperation('remove_investor', 'transfers', "移除投资人 ID: {$investorRelId}");
        return ['success' => '投资人已移除！'];
    }
    
    private function handleAddTransfer($userId)
    {
        $transferType = $this->request->post('transfer_type', 'in');
        $friendId = intval($this->request->post('friend_id', 0));
        $amount = floatval($this->request->post('amount', 0));
        $transferDate = $this->request->post('transfer_date', date('Y-m-d'));
        $notes = $this->request->post('notes', '');
        $secondPassword = $this->request->post('second_password', '');
        
        if ($friendId <= 0) {
            return ['error' => '请选择好友！'];
        }
        
        if ($amount <= 0) {
            return ['error' => '金额必须大于 0！'];
        }
        
        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user) {
            return ['error' => '用户不存在！'];
        }
        
        $verify = $this->verifyTradePassword($user, (string) $secondPassword);
        if (!$verify['ok']) {
            return ['error' => (string) $verify['message']];
        }
        
        $isSelf = ($friendId == $userId);
        
        if (!$isSelf) {
            $friendship = Db::table('user_friends')
                ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                    [$userId, $friendId, $friendId, $userId])
                ->find();
            
            if (!$friendship) {
                return ['error' => '该用户不是您的好友，无法进行资金划转！'];
            }
        }
        
        $netValueOnDate = Db::table('net_values')
            ->where('user_id', $userId)
            ->where('value_date', '<=', $transferDate)
            ->order('value_date', 'desc')
            ->find();
        
        $pricePerShare = ($netValueOnDate && floatval($netValueOnDate['net_value']) > 0) 
            ? floatval($netValueOnDate['net_value']) : 1;
        $shares = $amount / $pricePerShare;
        
        $prevShares = Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'desc')
            ->find();
        $remainingShares = ($prevShares ? floatval($prevShares['total_shares']) : 0) + 
            ($transferType === 'in' ? $shares : -$shares);
        
        $confirmed = $isSelf ? 1 : 0;
        $confirmedAt = $isSelf ? date('Y-m-d H:i:s') : null;
        
        $insertData = [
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
        ];
        
        Db::table('transfers')->insert($insertData);
        
        // 获取好友信息用于日志记录
        $friendUser = Db::table('users')->where('id', $friendId)->find();
        $friendName = $friendUser ? ($friendUser['real_name'] ?: $friendUser['username']) : "ID:{$friendId}";
        $transferTypeText = $transferType === 'in' ? '转入' : '转出';
        $direction = $isSelf ? '自己' : $friendName;
        
        if (!$isSelf) {
            $currentUser = Db::table('users')->where('id', $userId)->find();
            \app\service\NotificationService::notifyTransferPending(
                $friendId,
                $currentUser['real_name'] ?: $currentUser['username'],
                $amount
            );
        }
        
        logOperation('add_transfer', 'transfers', "{$transferTypeText}资金 ¥{$amount}，对方：{$direction}");
        
        if ($isSelf) {
            NetValueService::generateForUser($userId);
        }
        
        return [
            'success' => $isSelf 
                ? '资金记录添加成功！' 
                : '资金记录已提交，等待对方确认！'
        ];
    }
    
    private function handleConfirmTransfer($userId)
    {
        $transferId = intval($this->request->post('transfer_id', 0));
        $secondPassword = $this->request->post('second_password', '');
        
        if ($transferId <= 0) {
            return ['error' => '无效的转账记录！'];
        }
        
        $transfer = Db::table('transfers')->where('id', $transferId)->find();
        
        if (!$transfer) {
            return ['error' => '转账记录不存在！'];
        }
        
        if ($transfer['from_user_id'] != $userId) {  // from_user_id是基金经理
            return ['error' => '您没有权限确认此转账记录！'];
        }
        
        if ($transfer['confirmed'] == 1) {
            return ['error' => '该转账记录已确认！'];
        }
        
        $currentUser = Db::table('users')->where('id', $userId)->find();
        if (!$currentUser) {
            return ['error' => '用户不存在！'];
        }

        $verify = $this->verifyTradePassword($currentUser, (string) $secondPassword);
        if (!$verify['ok']) {
            return ['error' => (string) $verify['message']];
        }
        
        Db::table('transfers')
            ->where('id', $transferId)
            ->update(['confirmed' => 1, 'confirmed_at' => date('Y-m-d H:i:s')]);

        \app\service\NotificationService::notifyTransferConfirmed(
            $transfer['to_user_id'],  // 通知投资人（to_user_id）
            $currentUser['real_name'] ?: $currentUser['username'],
            $transfer['amount'],
            $transfer['product_id'] ?? ''
        );

        NetValueService::generateForUser($transfer['from_user_id']);  // 为基金经理（from_user_id）生成净值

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
                    'start_date' => $transfer['transfer_date'],
                    'status' => 'active',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
            }
        }
        
        // 获取转账详情用于日志
        $fromUser = Db::table('users')->where('id', $transfer['from_user_id'])->find();
        $toUser = Db::table('users')->where('id', $transfer['to_user_id'])->find();
        $fromName = $fromUser ? ($fromUser['real_name'] ?: $fromUser['username']) : "ID:{$transfer['from_user_id']}";
        $toName = $toUser ? ($toUser['real_name'] ?: $toUser['username']) : "ID:{$transfer['to_user_id']}";
        $typeText = $transfer['transfer_type'] === 'in' ? '转入' : '转出';
        
        logOperation('confirm_transfer', 'transfers', "确认转账：{$fromName} {$typeText} ¥{$transfer['amount']} 给 {$toName}");
        
        return ['success' => '已确认转账记录！'];
    }

    private function handleRejectTransfer($userId)
    {
        $transferId = intval($this->request->post('transfer_id', 0));
        $secondPassword = $this->request->post('second_password', '');

        if ($transferId <= 0) {
            return ['error' => '无效的转账记录！'];
        }

        $transfer = Db::table('transfers')->where('id', $transferId)->find();

        if (!$transfer) {
            return ['error' => '转账记录不存在！'];
        }

        if ($transfer['from_user_id'] != $userId) {  // from_user_id是基金经理
            return ['error' => '您没有权限拒绝此转账记录！'];
        }

        if ($transfer['confirmed'] == 1) {
            return ['error' => '该记录已确认，无法拒绝！'];
        }

        $currentUser = Db::table('users')->where('id', $userId)->find();
        if (!$currentUser) {
            return ['error' => '用户不存在！'];
        }

        $verify = $this->verifyTradePassword($currentUser, (string) $secondPassword);
        if (!$verify['ok']) {
            return ['error' => (string) $verify['message']];
        }

        Db::table('transfers')->where('id', $transferId)->delete();

        $fromUser = Db::table('users')->where('id', $transfer['from_user_id'])->find();
        $fromName = $fromUser ? ($fromUser['real_name'] ?: $fromUser['username']) : "ID:{$transfer['from_user_id']}";
        $typeText = $transfer['transfer_type'] === 'in' ? '买入' : '赎回';

        logOperation('reject_transfer', 'transfers', "拒绝{$typeText}申请：来自 {$fromName} ¥{$transfer['amount']}");

        return ['success' => '已拒绝该申请！'];
    }
    
    private function handleDeleteTransfer($userId)
    {
        $transferId = intval($this->request->post('transfer_id', 0));
        $secondPassword = $this->request->post('second_password', '');
        
        if ($transferId <= 0) {
            return ['error' => '无效的转账记录！'];
        }
        
        $transfer = Db::table('transfers')->where('id', $transferId)->find();
        
        if (!$transfer) {
            return ['error' => '转账记录不存在！'];
        }
        
        if ($transfer['confirmed'] != 1) {
            return ['error' => '只能删除已确认的转账记录！'];
        }
        
        if ($transfer['notes'] == '初始资金') {
            return ['error' => '初始资金记录不能删除！'];
        }
        
        if ($transfer['from_user_id'] != $userId && $transfer['to_user_id'] != $userId) {
            return ['error' => '您没有权限删除此转账记录！'];
        }
        
        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user) {
            return ['error' => '用户不存在！'];
        }
        
        $verify = $this->verifyTradePassword($user, (string) $secondPassword);
        if (!$verify['ok']) {
            return ['error' => (string) $verify['message']];
        }
        
        $isSelf = ($transfer['from_user_id'] == $userId && $transfer['to_user_id'] == $userId);
        
        // 获取转账详情用于日志
        $fromUser = Db::table('users')->where('id', $transfer['from_user_id'])->find();
        $toUser = Db::table('users')->where('id', $transfer['to_user_id'])->find();
        $fromName = $fromUser ? ($fromUser['real_name'] ?: $fromUser['username']) : "ID:{$transfer['from_user_id']}";
        $toName = $toUser ? ($toUser['real_name'] ?: $toUser['username']) : "ID:{$transfer['to_user_id']}";
        $typeText = $transfer['transfer_type'] === 'in' ? '转入' : '转出';
        
        if ($isSelf) {
            Db::table('transfers')->where('id', $transferId)->delete();
            NetValueService::generateForUser($userId);
            logOperation('delete_transfer', 'transfers', "删除转账：{$fromName} {$typeText} ¥{$transfer['amount']} 给 {$toName}");
            return ['success' => '已删除转账记录！'];
        }
        
        Db::table('transfers')
            ->where('id', $transferId)
            ->update([
                'delete_requested' => 1, 
                'delete_requested_at' => date('Y-m-d H:i:s'),
                'delete_requester_id' => $userId
            ]);
        
        $currentUser = Db::table('users')->where('id', $userId)->find();
        $notifyUserId = ($transfer['from_user_id'] == $userId) ? $transfer['to_user_id'] : $transfer['from_user_id'];
        $isInvestor = ($transfer['from_user_id'] == $userId);
        \app\service\NotificationService::notifyDeleteRequest(
            $notifyUserId,
            $currentUser['real_name'] ?: $currentUser['username'],
            $transfer['amount'],
            $isInvestor
        );
        
        logOperation('request_delete_transfer', 'transfers', "申请删除转账：{$fromName} {$typeText} ¥{$transfer['amount']} 给 {$toName}");
        
        return ['success' => '已提交删除申请，等待对方确认！'];
    }
    
    private function handleConfirmDeleteTransfer($userId)
    {
        $transferId = intval($this->request->post('transfer_id', 0));
        $secondPassword = $this->request->post('second_password', '');
        
        if ($transferId <= 0) {
            return ['error' => '无效的转账记录！'];
        }
        
        $transfer = Db::table('transfers')->where('id', $transferId)->find();
        
        if (!$transfer) {
            return ['error' => '转账记录不存在！'];
        }
        
        if ($transfer['from_user_id'] != $userId && $transfer['to_user_id'] != $userId) {
            return ['error' => '您没有权限确认此删除请求！'];
        }
        
        if ($transfer['notes'] == '初始资金') {
            return ['error' => '初始资金记录不能删除！'];
        }
        
        if ($transfer['delete_requested'] != 1) {
            return ['error' => '该记录没有删除请求！'];
        }
        
        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user) {
            return ['error' => '用户不存在！'];
        }
        
        $verify = $this->verifyTradePassword($user, (string) $secondPassword);
        if (!$verify['ok']) {
            return ['error' => (string) $verify['message']];
        }
        
        Db::table('transfers')->where('id', $transferId)->delete();
        
        NetValueService::generateForUser($transfer['from_user_id']);
        
        $currentUser = Db::table('users')->where('id', $userId)->find();
        $notifyUserId = ($transfer['from_user_id'] == $userId) ? $transfer['to_user_id'] : $transfer['from_user_id'];
        $isInvestor = ($transfer['from_user_id'] == $userId);
        \app\service\NotificationService::notifyDeleteConfirmed(
            $notifyUserId,
            $currentUser['real_name'] ?: $currentUser['username'],
            $transfer['amount'],
            $isInvestor
        );
        
        // 获取转账详情用于日志
        $fromUser = Db::table('users')->where('id', $transfer['from_user_id'])->find();
        $toUser = Db::table('users')->where('id', $transfer['to_user_id'])->find();
        $fromName = $fromUser ? ($fromUser['real_name'] ?: $fromUser['username']) : "ID:{$transfer['from_user_id']}";
        $toName = $toUser ? ($toUser['real_name'] ?: $toUser['username']) : "ID:{$transfer['to_user_id']}";
        $typeText = $transfer['transfer_type'] === 'in' ? '转入' : '转出';
        
        logOperation('confirm_delete_transfer', 'transfers', "确认删除转账：{$fromName} {$typeText} ¥{$transfer['amount']} 给 {$toName}");
        
        return ['success' => '已确认删除转账记录！'];
    }
    
    private function handleCancelTransfer($userId)
    {
        $transferId = intval($this->request->post('transfer_id', 0));
        $secondPassword = $this->request->post('second_password', '');
        
        if ($transferId <= 0) {
            return ['error' => '无效的转账记录！'];
        }
        
        $transfer = Db::table('transfers')->where('id', $transferId)->find();
        
        if (!$transfer) {
            return ['error' => '转账记录不存在！'];
        }
        
        if ($transfer['from_user_id'] != $userId) {
            return ['error' => '您没有权限撤销此记录！'];
        }
        
        if ($transfer['confirmed'] == 1) {
            return ['error' => '已确认的记录不能撤销！'];
        }
        
        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user) {
            return ['error' => '用户不存在！'];
        }
        
        $verify = $this->verifyTradePassword($user, (string) $secondPassword);
        if (!$verify['ok']) {
            return ['error' => (string) $verify['message']];
        }
        
        Db::table('transfers')->where('id', $transferId)->delete();
        
        $currentUser = Db::table('users')->where('id', $userId)->find();
        if ($transfer['to_user_id'] != $userId) {
            $toUser = Db::table('users')->where('id', $transfer['to_user_id'])->find();
            $toName = $toUser ? ($toUser['real_name'] ?: $toUser['username']) : "ID:{$transfer['to_user_id']}";
            \app\service\NotificationService::notifyTransferCancelled(
                $transfer['to_user_id'],
                $currentUser['real_name'] ?: $currentUser['username'],
                $transfer['amount']
            );
        } else {
            $toName = '自己';
        }
        
        $typeText = $transfer['transfer_type'] === 'in' ? '转入' : '转出';
        logOperation('cancel_transfer', 'transfers', "撤销转账：{$typeText} ¥{$transfer['amount']} 给 {$toName}");
        
        return ['success' => '已撤销投资记录！'];
    }
    
    private function handleCancelDeleteRequest($userId)
    {
        $transferId = intval($this->request->post('transfer_id', 0));
        $secondPassword = $this->request->post('second_password', '');
        
        if ($transferId <= 0) {
            return ['error' => '无效的转账记录！'];
        }
        
        $transfer = Db::table('transfers')->where('id', $transferId)->find();
        
        if (!$transfer) {
            return ['error' => '转账记录不存在！'];
        }
        
        if ($transfer['delete_requester_id'] != $userId) {
            return ['error' => '您没有权限撤销此删除申请！'];
        }
        
        if ($transfer['delete_requested'] != 1) {
            return ['error' => '该记录没有删除申请！'];
        }
        
        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user) {
            return ['error' => '用户不存在！'];
        }
        
        $verify = $this->verifyTradePassword($user, (string) $secondPassword);
        if (!$verify['ok']) {
            return ['error' => (string) $verify['message']];
        }
        
        Db::table('transfers')
            ->where('id', $transferId)
            ->update([
                'delete_requested' => 0, 
                'delete_requested_at' => null,
                'delete_requester_id' => null
            ]);
        
        $currentUser = Db::table('users')->where('id', $userId)->find();
        $notifyUserId = ($transfer['from_user_id'] == $userId) ? $transfer['to_user_id'] : $transfer['from_user_id'];
        \app\service\NotificationService::notifyDeleteRequestCancelled(
            $notifyUserId,
            $currentUser['real_name'] ?: $currentUser['username'],
            $transfer['amount']
        );
        
        // 获取转账详情用于日志
        $fromUser = Db::table('users')->where('id', $transfer['from_user_id'])->find();
        $toUser = Db::table('users')->where('id', $transfer['to_user_id'])->find();
        $fromName = $fromUser ? ($fromUser['real_name'] ?: $fromUser['username']) : "ID:{$transfer['from_user_id']}";
        $toName = $toUser ? ($toUser['real_name'] ?: $toUser['username']) : "ID:{$transfer['to_user_id']}";
        $typeText = $transfer['transfer_type'] === 'in' ? '转入' : '转出';
        
        logOperation('cancel_delete_request', 'transfers', "撤销删除申请：{$fromName} {$typeText} ¥{$transfer['amount']} 给 {$toName}");

        return ['success' => '已撤销删除申请！'];
    }

    /**
     * 投资人详情
     */
    public function detail()
    {
        $userId = Session::get('user_id');
        $investorId = intval($this->request->get('id', 0));
        $productId = $this->request->get('product_id', '');

        if ($investorId <= 0) {
            return redirect('/transfers');
        }

        $profitSharing = Db::table('profit_sharing')
            ->alias('ps')
            ->join('users u', 'ps.investor_id = u.id')
            ->where('ps.manager_id', $userId)
            ->where('ps.investor_id', $investorId)
            ->where('ps.status', 'active')
            ->field('ps.*, u.username, u.real_name, u.phone, u.email')
            ->find();

        if (!$profitSharing) {
            return redirect('/transfers');
        }

        // 从资金记录中获取最早的日期作为开始日期（查询条件与资金记录列表一致）
        $earliestTransferQuery = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1);
        
        // 如果有 product_id 参数，添加过滤条件
        if ($productId) {
            $earliestTransferQuery->where('product_id', $productId);
        }
        
        $earliestTransfer = $earliestTransferQuery
            ->order('transfer_date', 'asc')
            ->find();
        
        $startDate = $earliestTransfer ? $earliestTransfer['transfer_date'] : $profitSharing['start_date'];

        $latestNetValue = Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'desc')
            ->find();
        $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;

        $amountInQuery = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in');
        
        $amountOutQuery = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out');
        
        $sharesInQuery = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in');
        
        $sharesOutQuery = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out');
        
        // 如果有 product_id 参数，添加过滤条件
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

        // 分页参数
        $transferPage = max(1, intval($this->request->get('transfer_page', 1)));
        $assetPage = max(1, intval($this->request->get('asset_page', 1)));
        $pageSize = 20;

        // 资金记录分页
        $transferTotalCountQuery = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1);
        
        $transfersQuery = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1);
        
        // 如果有 product_id 参数，添加过滤条件
        if ($productId) {
            $transferTotalCountQuery->where('product_id', $productId);
            $transfersQuery->where('product_id', $productId);
        }
        
        $transferTotalCount = $transferTotalCountQuery->count();
        $transferTotalPages = ceil($transferTotalCount / $pageSize);
        $transferOffset = ($transferPage - 1) * $pageSize;

        $transfers = $transfersQuery
            ->order('transfer_date', 'desc')
            ->order('created_at', 'desc')
            ->limit($transferOffset, $pageSize)
            ->select()
            ->toArray();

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
        
        // 资产记录分页
        $assetRecordsAll = $this->getInvestorAssetRecords($userId, $investorId, $startDate, $totalShares, $shareRatio, $principal, $productId);
        $assetTotalCount = count($assetRecordsAll);
        $assetTotalPages = ceil($assetTotalCount / $pageSize);
        $assetOffset = ($assetPage - 1) * $pageSize;
        $assetRecords = array_slice($assetRecordsAll, $assetOffset, $pageSize);

        // 计算总资产和盈亏
        if (!empty($assetRecordsAll)) {
            $latestRecord = $assetRecordsAll[0];
            $investorTotalAsset = $latestRecord['total_asset'];
            $investorProfit = $investorTotalAsset - $principal;
        } else {
            // 如果没有资产记录，使用默认公式
            $fundTotalAsset = $totalShares * $currentNetValue;
            if ($productType === 'A') {
                $fundProfit = $fundTotalAsset - $principal;
                $investorProfit = $fundProfit * $shareRatio;
                $investorTotalAsset = $principal + $investorProfit;
            } else {
                $feeRatio = 0;
                if ($productId && $product) {
                    $feeRatio = floatval($product['dividend_ratio']) / 100;
                }
                $investorTotalAsset = $fundTotalAsset * (1 - $feeRatio);
                $investorProfit = $investorTotalAsset - $principal;
            }
        }
        
        // 计算日盈亏和日收益率
        $dailyProfit = null;
        $dailyRate = null;
        $latestShares = 0;
        $latestTotalAsset = 0;
        $latestPrincipal = 0;
        if (!empty($assetRecordsAll)) {
            $latestRecord = $assetRecordsAll[0];
            $latestShares = $latestRecord['shares'];
            $latestTotalAsset = $latestRecord['total_asset'];
            $latestPrincipal = $latestRecord['principal'];
            if (count($assetRecordsAll) > 1) {
                $previousRecord = $assetRecordsAll[1];
                $dailyProfit = $latestRecord['total_asset'] - $previousRecord['total_asset'];
                $dailyRate = $previousRecord['total_asset'] > 0
                    ? round(($latestRecord['total_asset'] - $previousRecord['total_asset']) / $previousRecord['total_asset'] * 100, 2)
                    : 0;
            }
        }

        // 构建分页数据
        $transferPagination = [
            'current_page' => $transferPage,
            'total_pages' => $transferTotalPages,
            'total' => $transferTotalCount,
            'has_prev' => $transferPage > 1,
            'has_next' => $transferPage < $transferTotalPages
        ];

        $assetPagination = [
            'current_page' => $assetPage,
            'total_pages' => $assetTotalPages,
            'total' => $assetTotalCount,
            'has_prev' => $assetPage > 1,
            'has_next' => $assetPage < $assetTotalPages
        ];

        $currentUser = Db::table('users')->where('id', $userId)->find();

        // 计算转账记录的份额
        $transferSharesCalc = $this->calculateTransferShares($userId, $investorId, $startDate, $shareRatio, $productId);

        // 获取产品列表：按产品名称分组
        $productTransfersQuery = Db::table('transfers')
            ->alias('t')
            ->where('t.from_user_id', $userId)
            ->where('t.to_user_id', $investorId)
            ->where('t.confirmed', 1)
            ->where('t.product_id', 'not null')
            ->where('t.product_id', '<>', '');
        
        // 如果有 product_id 参数，添加过滤条件，只显示该产品
        if ($productId) {
            $productTransfersQuery->where('t.product_id', $productId);
        }
        
        $productTransfers = $productTransfersQuery
            ->field('t.product_id')
            ->group('t.product_id')
            ->order('t.product_id', 'asc')
            ->select()
            ->toArray();

        $productList = [];
        foreach ($productTransfers as $pt) {
            $productId = $pt['product_id'];
            // 从product_id中提取产品名称（去掉基金经理ID）
            $productName = preg_replace('/^\d+/', '', $productId);
            $product = Db::table('products')->where('name', $productName)->find();
            
            if ($product) {
                $productList[] = [
                    'product_id' => $productId,
                    'name' => $product['name'],
                    'product_type' => $product['product_type'],
                    'dividend_method' => $product['dividend_method'],
                    'dividend_ratio' => $product['dividend_ratio'],
                    'remark' => $product['remark']
                ];
            }
        }

        View::assign([
            'pageTitle' => '投资人详情',
            'currentUser' => $currentUser,
            'investor' => $profitSharing,
            'principal' => $latestPrincipal,
            'shares' => $latestShares,
            'totalAsset' => $latestTotalAsset,
            'profit' => $latestTotalAsset - $latestPrincipal,
            'dailyProfit' => $dailyProfit,
            'dailyRate' => $dailyRate,
            'currentNetValue' => $currentNetValue,
            'transfers' => $transfers,
            'transferSharesCalc' => $transferSharesCalc,
            'assetRecords' => $assetRecords,
            'transferPagination' => $transferPagination,
            'assetPagination' => $assetPagination,
            'investorId' => $investorId,
            'productId' => $productId,
            'productList' => $productList,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token'),
            'startDate' => $startDate
        ]);

        return View::fetch('transfers/detail');
    }

    public function getNetValueChart()
    {
        $userId = Session::get('user_id');
        $investorId = intval($this->request->get('investor_id', 0));
        $period = $this->request->get('period', '6m');

        if ($investorId <= 0) {
            return json(['code' => 400, 'msg' => '参数错误']);
        }

        $profitSharing = Db::table('profit_sharing')
            ->where('manager_id', $userId)
            ->where('investor_id', $investorId)
            ->where('status', 'active')
            ->find();

        if (!$profitSharing) {
            return json(['code' => 404, 'msg' => '投资关系不存在']);
        }

        $startDate = $profitSharing['start_date'];
        $shareRatio = 0.5; // 默认50%

        $netValues = Db::table('net_values')
            ->where('user_id', $userId)
            ->where('value_date', '>=', $startDate)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();

        if (empty($netValues)) {
            return json(['code' => 0, 'data' => ['dates' => [], 'net_values' => [], 'returns' => []]]);
        }

        $transfers = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1)
            ->where('transfer_date', '>=', $startDate)
            ->order('transfer_date', 'asc')
            ->select()
            ->toArray();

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

        $assetRecords = [];
        $previousShares = 0;
        $previousTotalAsset = 0;
        $previousPrincipal = 0;
        $stoppedRecording = false;

        foreach ($netValues as $nv) {
            $currentDate = $nv['value_date'];
            $currentNetValue = floatval($nv['net_value']);

            $todayAmountIn = isset($amountInByDate[$currentDate]) ? $amountInByDate[$currentDate] : 0;
            $todayAmountOut = isset($amountOutByDate[$currentDate]) ? $amountOutByDate[$currentDate] : 0;
            $todaySharesIn = isset($sharesInByDate[$currentDate]) ? $sharesInByDate[$currentDate] : 0;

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

            $isZeroShares = round($currentShares, 2) <= 0;

            $assetRecords[] = [
                'date' => $currentDate,
                'net_value' => $currentNetValue,
                'shares' => round($currentShares, 2),
                'principal' => round($currentPrincipal, 2),
                'total_asset' => round($investorTotalAsset, 2),
                'is_zero' => $isZeroShares
            ];

            if ($isZeroShares) {
                $stoppedRecording = true;
            }

            $previousShares = $currentShares;
            $previousTotalAsset = $investorTotalAsset;
            $previousPrincipal = $currentPrincipal;
        }

        $assetRecords = array_reverse($assetRecords);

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
            foreach ($assetRecords as $record) {
                if ($record['date'] >= $filterDate) {
                    $filteredRecords[] = $record;
                }
            }
        } else {
            $filteredRecords = $assetRecords;
        }

        if (empty($filteredRecords)) {
            $filteredRecords = $assetRecords;
        }

        $filteredRecords = array_reverse($filteredRecords);

        $dates = [];
        $netValuesData = [];
        $returns = [];

        $baseNetValue = null;
        foreach ($filteredRecords as $record) {
            $dates[] = $record['date'];
            $netValuesData[] = $record['net_value'];

            if ($baseNetValue === null) {
                $baseNetValue = $record['net_value'];
                $returns[] = 0;
            } else {
                if ($baseNetValue > 0) {
                    $returnRate = round(($record['net_value'] - $baseNetValue) / $baseNetValue * 100, 2);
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

    /**
     * 获取投资人资产记录（考虑分成比例）
     * @param int $managerId 基金经理ID
     * @param int $investorId 投资人ID
     * @param string $startDate 开始日期
     * @param float $totalShares 总份额
     * @param float $shareRatio 分成比例（如0.6表示60%）
     * @param float $principal 本金
     * @return array
     */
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
        
        
        // 获取该投资人的所有资金记录（按日期升序）
        $transferQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)
            ->where('to_user_id', $investorId)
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
        
        // 如果没有任何转账记录，返回空
        if (empty($transfers)) {
            return [];
        }
        
        // 获取该基金经理的所有净值记录（从开始日期起）
        $netValues = Db::table('net_values')
            ->where('user_id', $managerId)
            ->where('value_date', '>=', $startDate)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();

        if (empty($netValues)) {
            // 如果没有净值记录，返回一条初始记录，基于当前的转账数据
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
            
            // 获取最新的转账日期作为记录日期
            $latestTransfer = end($transfers);
            $recordDate = $latestTransfer['transfer_date'];
            
            // 计算总本金和总份额
            $totalAmountIn = array_sum($amountInByDate);
            $totalAmountOut = array_sum($amountOutByDate);
            $totalSharesIn = array_sum($sharesInByDate);
            $currentPrincipal = $totalAmountIn - $totalAmountOut;
            
            // 返回一条初始记录，净值默认为1
            return [[
                'asset_date' => $recordDate,
                'shares' => $totalSharesIn,
                'principal' => $currentPrincipal,
                'total_asset' => $currentPrincipal, // 初始时总资产等于本金
                'net_value' => 1.0000,
                'profit' => 0
            ]];
        }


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

    private function calculateTransferShares($managerId, $investorId, $startDate, $shareRatio, $productId = '')
    {
        $transferQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1)
            ->where('transfer_date', '>=', $startDate);
        
        // 如果有 product_id 参数，添加过滤条件
        if ($productId) {
            $transferQuery->where('product_id', $productId);
        }
        
        $transfers = $transferQuery
            ->order('transfer_date', 'asc')
            ->order('created_at', 'asc')
            ->select()
            ->toArray();

        if (empty($transfers)) {
            return [];
        }

        // 获取净值记录
        $netValues = Db::table('net_values')
            ->where('user_id', $managerId)
            ->where('value_date', '>=', $startDate)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();

        if (empty($netValues)) {
            return [];
        }

        $netValueMap = [];
        foreach ($netValues as $nv) {
            $netValueMap[$nv['value_date']] = floatval($nv['net_value']);
        }

        // 获取转账记录按日期分组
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
                $principalByDate[$date] += floatval($t['amount']);
            } else {
                $amountOutByDate[$date] += floatval($t['amount']);
                $principalByDate[$date] -= floatval($t['amount']);
            }
        }

        // 先计算资产记录列表（每天的份额和总资产）
        $assetRecords = [];
        $previousShares = 0;
        $previousTotalAsset = 0;
        $previousPrincipal = 0;

        foreach ($netValues as $nv) {
            $currentDate = $nv['value_date'];
            $currentNetValue = floatval($nv['net_value']);
            
            $todayAmountIn = isset($amountInByDate[$currentDate]) ? $amountInByDate[$currentDate] : 0;
            $todayAmountOut = isset($amountOutByDate[$currentDate]) ? $amountOutByDate[$currentDate] : 0;
            $todayNetPrincipalIn = isset($principalByDate[$currentDate]) ? $principalByDate[$currentDate] : 0;
            
            $currentShares = $previousShares;
            $currentPrincipal = $previousPrincipal;
            
            if ($todayAmountIn > 0 || $todayAmountOut > 0) {
                $netAmount = $todayAmountIn - $todayAmountOut;
                
                if ($netAmount > 0) {
                    $currentShares = $previousShares + ($todayAmountIn / $currentNetValue);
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

        // 获取所有资产记录日期，用于查找前一日
        $assetDates = array_keys($assetRecords);
        
        // 计算每条转账记录的交易份额和剩余份额
        $transferShares = [];
        $runningRemainingShares = 0;
        $lastProcessedDate = null;
        
        foreach ($transfers as $t) {
            $transferDate = $t['transfer_date'];
            $amount = floatval($t['amount']);
            $transferType = $t['transfer_type'];
            
            if ($lastProcessedDate !== null && $transferDate === $lastProcessedDate) {
                $baseShares = $runningRemainingShares;
                $baseTotalAsset = $runningTotalAsset;
            } else {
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
                
                $runningRemainingShares = $baseShares;
                $runningTotalAsset = $baseTotalAsset;
                $lastProcessedDate = $transferDate;
            }
            
            $prevNetValue = 1;
            if (isset($assetRecords[$lastProcessedDate])) {
                $prevNetValue = $assetRecords[$lastProcessedDate]['net_value'];
            }
            
            $currentNetValue = isset($netValueMap[$transferDate]) ? $netValueMap[$transferDate] : 1;
            
            if ($transferType == 'in') {
                $pricePerShare = $currentNetValue;
                $shares = $amount / $currentNetValue;
                $remainingShares = $runningRemainingShares + $shares;
            } else {
                $pricePerShare = $prevNetValue;
                if ($runningTotalAsset > 0) {
                    $shares = $runningRemainingShares * ($amount / $runningTotalAsset);
                } else {
                    $shares = 0;
                }
                $remainingShares = $runningRemainingShares - $shares;
            }
            
            $fundTotalAssetAfter = $remainingShares * $currentNetValue;
            $fundProfitAfter = $fundTotalAssetAfter - 0;
            $investorProfitAfter = $fundProfitAfter * $shareRatio;
            $investorTotalAssetAfter = 0 + $investorProfitAfter;
            
            $runningRemainingShares = $remainingShares;
            $runningTotalAsset = max($investorTotalAssetAfter, $runningTotalAsset);
            
            $transferShares[$t['id']] = [
                'shares' => round($shares, 2),
                'remaining_shares' => round($remainingShares, 2),
                'net_value' => $pricePerShare,
                'previous_shares' => $baseShares,
                'previous_total_asset' => $baseTotalAsset,
                'previous_date' => $lastProcessedDate
            ];
        }

        return $transferShares;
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
            $transferType = $t['transfer_type'];
            $amount = floatval($t['amount']);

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
            $shareRatio = 0.5; // 默认50%

            if (!isset($investorCache[$investorId])) {
                $netValues = Db::table('net_values')
                    ->where('user_id', $managerId)
                    ->where('value_date', '>=', $startDate)
                    ->order('value_date', 'asc')
                    ->select()
                    ->toArray();

                if (empty($netValues)) {
                    $investorCache[$investorId] = ['empty' => true];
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

                $allTransfers = Db::table('transfers')
                    ->where('from_user_id', $investorId)
                    ->where('to_user_id', $managerId)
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

                $investorCache[$investorId] = [
                    'empty' => false,
                    'netValueMap' => $netValueMap,
                    'assetRecords' => $assetRecords,
                    'runningShares' => [],
                    'runningTotalAsset' => []
                ];
            }

            if ($investorCache[$investorId]['empty']) {
                $result[$t['id']] = [
                    'shares' => floatval($t['shares']),
                    'remaining_shares' => 0,
                    'net_value' => floatval($t['price_per_share'])
                ];
                continue;
            }

            $netValueMap = $investorCache[$investorId]['netValueMap'];
            $assetRecords = $investorCache[$investorId]['assetRecords'];

            if (isset($investorCache[$investorId]['runningShares'][$transferDate])) {
                $baseShares = $investorCache[$investorId]['runningShares'][$transferDate];
                $baseTotalAsset = $investorCache[$investorId]['runningTotalAsset'][$transferDate];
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
                
                $investorCache[$investorId]['runningShares'][$transferDate] = $baseShares;
                $investorCache[$investorId]['runningTotalAsset'][$transferDate] = $baseTotalAsset;
            }

            $runningShares = $investorCache[$investorId]['runningShares'][$transferDate];
            $runningTotalAsset = $investorCache[$investorId]['runningTotalAsset'][$transferDate];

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

            $investorCache[$investorId]['runningShares'][$transferDate] = $remainingShares;
            $investorCache[$investorId]['runningTotalAsset'][$transferDate] = max($investorTotalAssetAfter, $runningTotalAsset);

            $result[$t['id']] = [
                'shares' => round($shares, 2),
                'remaining_shares' => round($remainingShares, 2),
                'net_value' => $pricePerShare
            ];
        }

        $orderedResult = [];
        foreach ($originalOrder as $id) {
            if (isset($result[$id])) {
                $orderedResult[$id] = $result[$id];
            }
        }

        return $orderedResult;
    }
}
