<?php
require __DIR__ . '/vendor/autoload.php';
$app = new think\App();
$app->initialize();

use think\facade\Db;

$userId = 1001;

echo "=== 调试 getInvestorsData 函数 ===\n";
echo "=== 基金经理ID: $userId ===\n\n";

// 1. 查询已确认的转账记录（按用户和产品分组）
echo "=== 步骤1: 查询已确认的转账（按用户和产品分组） ===\n";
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

echo "找到的投资记录数: " . count($transfers) . "\n";
foreach ($transfers as $t) {
    echo "- 投资人ID: {$t['investor_id']}, 产品: {$t['product_id']}, 用户名: {$t['username']}, 真实姓名: {$t['real_name']}\n";
}

echo "\n=== 步骤2: 逐个处理投资记录 ===\n";
$investorRecords = [];
foreach ($transfers as $transfer) {
    $investorId = $transfer['investor_id'];
    $productId = $transfer['product_id'];
    echo "\n--- 处理: 投资人 $investorId, 产品 $productId ---\n";
    
    // 查询 profit_sharing
    $profitSharing = Db::table('profit_sharing')
        ->where('manager_id', $userId)
        ->where('investor_id', $investorId)
        ->where('status', 'active')
        ->order('start_date', 'desc')
        ->find();
    echo "profit_sharing: " . ($profitSharing ? "找到" : "未找到") . "\n";
    if ($profitSharing) {
        echo "  start_date: {$profitSharing['start_date']}\n";
    }
    
    if (!$profitSharing) {
        echo "  跳过，无profit_sharing\n";
        continue;
    }
    
    $startDate = $profitSharing['start_date'];
    
    // 查询该投资人该产品的转账
    $amountIn = Db::table('transfers')
        ->where('from_user_id', $userId)
        ->where('to_user_id', $investorId)
        ->where('product_id', $productId)
        ->where('confirmed', 1)
        ->where('transfer_type', 'in')
        ->where('transfer_date', '>=', $startDate)
        ->sum('amount');
    echo "amountIn: $amountIn\n";
    
    $amountOut = Db::table('transfers')
        ->where('from_user_id', $userId)
        ->where('to_user_id', $investorId)
        ->where('product_id', $productId)
        ->where('confirmed', 1)
        ->where('transfer_type', 'out')
        ->where('transfer_date', '>=', $startDate)
        ->sum('amount');
    echo "amountOut: $amountOut\n";
    
    $sharesIn = Db::table('transfers')
        ->where('from_user_id', $userId)
        ->where('to_user_id', $investorId)
        ->where('product_id', $productId)
        ->where('confirmed', 1)
        ->where('transfer_type', 'in')
        ->where('transfer_date', '>=', $startDate)
        ->sum('shares');
    echo "sharesIn: $sharesIn\n";
    
    $sharesOut = Db::table('transfers')
        ->where('from_user_id', $userId)
        ->where('to_user_id', $investorId)
        ->where('product_id', $productId)
        ->where('confirmed', 1)
        ->where('transfer_type', 'out')
        ->where('transfer_date', '>=', $startDate)
        ->sum('shares');
    echo "sharesOut: $sharesOut\n";
    
    $principal = floatval($amountIn) - floatval($amountOut);
    $totalShares = floatval($sharesIn) - floatval($sharesOut);
    echo "principal: $principal, totalShares: $totalShares\n";
    
    // 调用 getInvestorAssetRecords（简化版）
    echo "--- 调用 getInvestorAssetRecords ---\n";
    
    // 获取该投资人的所有资金记录
    $transferQuery = Db::table('transfers')
        ->where('from_user_id', $userId)
        ->where('to_user_id', $investorId)
        ->where('confirmed', 1)
        ->where('transfer_date', '>=', $startDate);
    if ($productId) {
        $transferQuery->where('product_id', $productId);
    }
    $testTransfers = $transferQuery
        ->order('transfer_date', 'asc')
        ->field('transfer_date, transfer_type, shares, amount')
        ->select()
        ->toArray();
    echo "testTransfers数量: " . count($testTransfers) . "\n";
    
    // 查询净值
    $netValues = Db::table('net_values')
        ->where('user_id', $userId)
        ->where('value_date', '>=', $startDate)
        ->order('value_date', 'asc')
        ->select()
        ->toArray();
    echo "netValues数量: " . count($netValues) . "\n";
    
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
    
    // 调用真实的函数
    require_once __DIR__ . '/app/controller/Transfers.php';
    $transfersController = new app\controller\Transfers();
    
    // 使用 ReflectionClass 来调用私有方法
    $reflection = new ReflectionClass($transfersController);
    $method = $reflection->getMethod('getInvestorAssetRecords');
    $method->setAccessible(true);
    
    $assetRecords = $method->invokeArgs($transfersController, [$userId, $investorId, $startDate, $totalShares, 0.5, $principal, $productId]);
    echo "getInvestorAssetRecords 返回记录数: " . count($assetRecords) . "\n";
    
    if (!empty($assetRecords)) {
        $latestAsset = $assetRecords[0];
        $record['shares'] = $latestAsset['shares'];
        $record['principal'] = $latestAsset['principal'];
        $record['total_asset'] = $latestAsset['total_asset'];
        $record['profit'] = $latestAsset['total_asset'] - $latestAsset['principal'];
        echo "  最新记录: shares={$record['shares']}, principal={$record['principal']}, total_asset={$record['total_asset']}, profit={$record['profit']}\n";
    } else {
        echo "  无assetRecords，使用默认值\n";
    }
    
    $investorRecords[] = $record;
    echo "  已添加到investorRecords\n";
}

echo "\n=== 最终investorRecords ===\n";
echo "总记录数: " . count($investorRecords) . "\n";
foreach ($investorRecords as $r) {
    echo "- 投资人 {$r['investor_id']}, 产品 {$r['product_id']}, 份额 {$r['shares']}, 本金 {$r['principal']}, 总资产 {$r['total_asset']}, 盈亏 {$r['profit']}\n";
}
