<?php

namespace app\controller;

use app\BaseController;
use app\middleware\Auth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;
use app\service\StockService;
use app\model\UserStocks;
use app\model\Transactions;
use app\model\Stocks;

class StocksController extends BaseController
{
    protected $middleware = [Auth::class];
    
    public function index()
    {
        $userId = Session::get('user_id');
        $pageTitle = '交易持仓';
        $stockService = StockService::getInstance();
        
        $indices = [];
        $indexCodes = ['sh000001', 'sz399001', 'sz399006'];
        foreach ($indexCodes as $code) {
            $indexData = $stockService->getStockData($code);
            if ($indexData) {
                $indices[$code] = $indexData;
            }
        }
        
        $action = $this->request->post('action');
        $success = '';
        $error = '';
        
        // 从 Session 获取提示信息
        if (Session::has('success')) {
            $success = Session::pull('success');
        }
        if (Session::has('error')) {
            $error = Session::pull('error');
        }
        
        if ($this->request->isPost() && $action) {
            if ($action === 'add_stock') {
                $stockCode = strtoupper(trim($this->request->post('stock_code', '')));
                
                if (!empty($stockCode)) {
                    $stockData = $stockService->getStockData($stockCode);
                    
                    if ($stockData) {
                        $existing = Db::table('user_stocks')
                            ->where('user_id', $userId)
                            ->where('stock_code', $stockData['stock_code'])
                            ->find();
                        
                        if ($existing) {
                            Db::table('user_stocks')
                                ->where('id', $existing['id'])
                                ->update(['is_watchlist' => 1]);
                        } else {
                            Db::table('user_stocks')->insert([
                                'user_id' => $userId,
                                'stock_code' => $stockData['stock_code'],
                                'stock_name' => $stockData['stock_name'],
                                'total_shares' => 0,
                                'avg_cost' => 0,
                                'total_cost' => 0,
                                'is_watchlist' => 1,
                                'created_at' => date('Y-m-d H:i:s'),
                                'updated_at' => date('Y-m-d H:i:s')
                            ]);
                        }
                        
                        logOperation('add_watchlist', 'stocks', "添加自选股：{$stockData['stock_code']}");
                        $success = '添加自选股成功！';
                    } else {
                        $error = '获取股票数据失败，请检查股票代码是否正确！';
                    }
                }
            } elseif ($action === 'remove_stock') {
                $stockId = intval($this->request->post('stock_id', 0));
                if ($stockId > 0) {
                    $stock = Db::table('user_stocks')
                        ->where('id', $stockId)
                        ->where('user_id', $userId)
                        ->find();
                    
                    if ($stock && $stock['total_shares'] > 0) {
                        Db::table('user_stocks')
                            ->where('id', $stockId)
                            ->update(['is_watchlist' => 0]);
                        logOperation('remove_watchlist', 'stocks', "移除自选股 ID: {$stockId}（保留持仓）");
                        $success = '已移出自选，该股票仍在持仓中！';
                    } else {
                        Db::table('user_stocks')
                            ->where('id', $stockId)
                            ->where('user_id', $userId)
                            ->delete();
                        logOperation('remove_stock', 'stocks', "删除股票 ID: {$stockId}");
                        $success = '删除成功！';
                    }
                }
            } elseif ($action === 'add_transaction') {
                $tradeType = $this->request->post('trade_type', 'buy');
                $stockCode = strtoupper(trim($this->request->post('stock_code', '')));
                $tradeDate = $this->request->post('trade_date', date('Y-m-d'));
                $tradePrice = floatval($this->request->post('trade_price', 0));
                $shares = floatval($this->request->post('shares', 0));
                $notes = $this->request->post('notes', '');
                
                if ($shares <= 0 || $tradePrice <= 0) {
                    $error = '请输入有效的价格和数量！';
                } else {
                    $stock = Stocks::where('stock_code', $stockCode)->find();
                    $stockName = $stock ? $stock->stock_name : '';
                    
                    $commission = max(5.0, $tradePrice * $shares * 0.0003);
                    
                    $amount = $tradePrice * $shares;
                    if ($tradeType === 'buy') {
                        $stampDuty = 0;
                        $transferFee = $amount * TRANSFER_FEE_RATE;
                        $totalAmount = $amount + $commission + $transferFee;
                    } else {
                        $stampDuty = $amount * STAMP_DUTY_RATE;
                        $transferFee = $amount * TRANSFER_FEE_RATE;
                        $totalAmount = $amount - $commission - $stampDuty - $transferFee;
                    }
                    
                    Db::table('transactions')->insert([
                        'user_id' => $userId,
                        'stock_code' => $stockCode,
                        'stock_name' => $stockName,
                        'trade_type' => $tradeType,
                        'trade_date' => $tradeDate,
                        'trade_price' => $tradePrice,
                        'shares' => $shares,
                        'commission' => $commission,
                        'stamp_duty' => $stampDuty,
                        'transfer_fee' => $transferFee,
                        'total_amount' => $totalAmount,
                        'notes' => $notes,
                        'created_at' => date('Y-m-d H:i:s')
                    ]);
                    
                    $this->updateHolding($userId, $stockCode, $stockName, $tradeType, $shares, $tradePrice);
                    
                    logOperation('add_transaction', 'stocks', "添加交易记录：{$tradeType} {$stockCode}");
                    $success = '交易记录保存成功！';
                }
            } elseif ($action === 'update_commission') {
                $verifiedToken = $this->request->post('verified_token', '');
                $transactionId = intval($this->request->post('transaction_id', 0));
                $newCommission = floatval($this->request->post('new_commission', 0));
                
                $isValidToken = false;
                $tokens = Session::get('second_password_tokens', []);
                $currentUserId = Session::get('user_id');
                
                if (!empty($verifiedToken) && isset($tokens[$currentUserId])) {
                    $tokenData = $tokens[$currentUserId];
                    if (hash_equals($tokenData['token'], $verifiedToken) && 
                        (time() - $tokenData['time']) < 300) {
                        $isValidToken = true;
                    }
                }
                
                if (!$isValidToken) {
                    $error = '安全验证已过期，请重新验证！';
                } else {
                    Db::table('transactions')
                        ->where('id', $transactionId)
                        ->where('user_id', $userId)
                        ->update(['commission' => $newCommission]);
                    logOperation('update_commission', 'stocks', "修改手续费，交易 ID: {$transactionId}");
                    $success = '手续费修改成功！';
                    
                    unset($tokens[$currentUserId]);
                    Session::set('second_password_tokens', $tokens);
                }
            }
        }
        
        $page = max(1, intval($this->request->get('page', 1)));
        $pageSize = 20;
        
        $watchlistCount = Db::table('user_stocks')
            ->where('user_id', $userId)
            ->where('is_watchlist', 1)
            ->count();
        $watchlistTotalPages = ceil($watchlistCount / $pageSize);
        $watchlistOffset = ($page - 1) * $pageSize;
        
        $watchlist = Db::table('user_stocks')
            ->alias('us')
            ->leftJoin('stocks s', 'us.stock_code = s.stock_code')
            ->where('us.user_id', $userId)
            ->where('us.is_watchlist', 1)
            ->field('us.*, s.current_price, s.prev_close, s.open_price, s.high_price, s.low_price, 
                     s.change_percent, s.change_amount, s.volume, s.amount, s.last_update')
            ->order('us.created_at', 'desc')
            ->limit($watchlistOffset, $pageSize)
            ->select()
            ->toArray();
        
        $holdingsCount = Db::table('v_user_stock_summary')
            ->where('user_id', $userId)
            ->where('total_shares', '>', 0)
            ->count();
        $holdingsTotalPages = ceil($holdingsCount / $pageSize);
        $holdingsOffset = ($page - 1) * $pageSize;
        
        $holdings = Db::table('v_user_stock_summary')
            ->where('user_id', $userId)
            ->where('total_shares', '>', 0)
            ->order('market_value', 'desc')
            ->limit($holdingsOffset, $pageSize)
            ->select()
            ->toArray();
        
        $transactionsCount = Db::table('transactions')
            ->where('user_id', $userId)
            ->count();
        $transactionsTotalPages = ceil($transactionsCount / $pageSize);
        $transactionsOffset = ($page - 1) * $pageSize;
        
        $transactions = Db::table('transactions')
            ->where('user_id', $userId)
            ->order('trade_date', 'desc')
            ->order('id', 'desc')
            ->limit($transactionsOffset, $pageSize)
            ->select()
            ->toArray();
        
        $currentUser = getCurrentUser();
        
        $pagination = [
            'total' => max($watchlistCount, $holdingsCount, $transactionsCount),
            'page_size' => $pageSize,
            'current_page' => $page,
            'total_pages' => max($watchlistTotalPages, $holdingsTotalPages, $transactionsTotalPages),
            'has_prev' => $page > 1,
            'has_next' => $page < max($watchlistTotalPages, $holdingsTotalPages, $transactionsTotalPages)
        ];
        
        // 获取用户交易设置
        $userSettings = Db::table('user_settings')
            ->where('user_id', $userId)
            ->find();
        
        $userSettingsData = [
            'commission_rate' => ($userSettings['commission_rate'] ?? 0.00025) * 10000,
            'min_commission' => $userSettings['min_commission'] ?? 5,
            'stamp_duty_rate' => ($userSettings['stamp_duty_rate'] ?? 0.001) * 1000,
            'sh_transfer_fee_rate' => ($userSettings['sh_transfer_fee_rate'] ?? 0.00001) * 10000,
            'sz_transfer_fee_rate' => ($userSettings['sz_transfer_fee_rate'] ?? 0) * 10000
        ];
        
        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'indices' => $indices,
            'watchlist' => $watchlist,
            'holdings' => $holdings,
            'transactions' => $transactions,
            'success' => $success,
            'error' => $error,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token'),
            'pagination' => $pagination,
            'user_settings' => $userSettingsData
        ]);
        
        return View::fetch('stocks/index');
    }
    
    private function updateHolding($userId, $stockCode, $stockName, $tradeType, $shares, $price)
    {
        $holding = Db::table('user_stocks')
            ->where('user_id', $userId)
            ->where('stock_code', $stockCode)
            ->find();
        
        if ($tradeType === 'buy') {
            if ($holding) {
                $totalShares = $holding['total_shares'] + $shares;
                $totalCost = $holding['total_cost'] + ($shares * $price);
                $avgCost = $totalShares > 0 ? ($totalCost / $totalShares) : 0;
                
                Db::table('user_stocks')
                    ->where('id', $holding['id'])
                    ->update([
                        'total_shares' => $totalShares,
                        'avg_cost' => $avgCost,
                        'total_cost' => $totalCost,
                        'stock_name' => $stockName,
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
            } else {
                Db::table('user_stocks')->insert([
                    'user_id' => $userId,
                    'stock_code' => $stockCode,
                    'stock_name' => $stockName,
                    'total_shares' => $shares,
                    'avg_cost' => $price,
                    'total_cost' => $shares * $price,
                    'is_watchlist' => 0,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
            }
        } else {
            if ($holding) {
                $totalShares = $holding['total_shares'] - $shares;
                
                if ($totalShares <= 0) {
                    Db::table('user_stocks')
                        ->where('id', $holding['id'])
                        ->update([
                            'total_shares' => 0,
                            'avg_cost' => 0,
                            'total_cost' => 0,
                            'updated_at' => date('Y-m-d H:i:s')
                        ]);
                } else {
                    Db::table('user_stocks')
                        ->where('id', $holding['id'])
                        ->update([
                            'total_shares' => $totalShares,
                            'updated_at' => date('Y-m-d H:i:s')
                        ]);
                }
            }
        }
    }
}
