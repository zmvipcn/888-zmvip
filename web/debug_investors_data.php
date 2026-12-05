<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 调试 getInvestorsData(1004) ===\n\n";

$userId = 1004;

// 我的投资人列表
$investors = Db::table('profit_sharing')
    ->alias('ps')
    ->join('users u', 'ps.investor_id = u.id')
    ->where('ps.manager_id', $userId)
    ->field('ps.*, u.username, u.real_name, u.phone, u.email')
    ->order('ps.created_at', 'desc')
    ->select()
    ->toArray();

echo "--- Profit sharing 表中1004的投资人列表：---\n";
foreach ($investors as $i) {
    echo "  investor_id={$i['investor_id']}, status={$i['status']}, start_date={$i['start_date']}\n";
    
    $startDate = $i['start_date'];
    $investorId = $i['investor_id'];
    
    // 先看一下原来的查询会找到什么
    $oldTransfer = Db::table('transfers')
        ->where('from_user_id', $userId)
        ->where('to_user_id', $investorId)
        ->where('confirmed', 1)
        ->find();
    echo "    OLD查询(from=1004, to={$investorId}): " . ($oldTransfer ? "找到记录！" : "没找到！") . "\n";
    
    // 现在的查询会找到什么
    $newTransfer = Db::table('transfers')
        ->where('from_user_id', $investorId)
        ->where('to_user_id', $userId)
        ->where('confirmed', 1)
        ->find();
    echo "    NEW查询(from={$investorId}, to=1004): " . ($newTransfer ? "找到记录！" : "没找到！") . "\n";
    
    if ($newTransfer) {
        echo "      记录ID: {$newTransfer['id']}, type={$newTransfer['transfer_type']}\n";
    }
}

echo "\n--- 查看实际的transfers记录：---\n";
$allTransfers = Db::table('transfers')
    ->where('from_user_id', 1001)
    ->whereOr('to_user_id', 1001)
    ->order('id', 'desc')
    ->limit(10)
    ->select()
    ->toArray();
foreach ($allTransfers as $t) {
    echo "ID: {$t['id']}, from={$t['from_user_id']}, to={$t['to_user_id']}, ";
    echo "type={$t['transfer_type']}, confirmed={$t['confirmed']}\n";
}
