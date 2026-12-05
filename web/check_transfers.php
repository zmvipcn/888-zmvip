<?php
// 直接查询数据库，检查1004和1002账号的transfers表
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 检查 1004 和 1002 账号的 transfers 表 ===\n\n";

// 测试两个用户
$testUsers = [1004, 1002];

foreach ($testUsers as $userId) {
    echo str_repeat("=", 80) . "\n";
    echo "=== 用户ID: $userId ===\n";
    echo str_repeat("=", 80) . "\n\n";
    
    // 查询 transfers 表的原始数据
    $transfers = Db::table('transfers')
        ->where('to_user_id', $userId)
        ->where('from_user_id', '<>', $userId)
        ->where('confirmed', 1)
        ->select()
        ->toArray();
    
    echo "transfers 原始数据数量: " . count($transfers) . "\n";
    echo "transfers 原始数据:\n";
    foreach ($transfers as $t) {
        echo "  ID: {$t['id']}, from: {$t['from_user_id']}, to: {$t['to_user_id']}, type: {$t['transfer_type']}, amount: {$t['amount']}, date: {$t['transfer_date']}\n";
    }
    echo "\n";
    
    // 获取 managerIds（按 from_user_id 分组）
    $managerIds = Db::table('transfers')
        ->where('to_user_id', $userId)
        ->where('from_user_id', '<>', $userId)
        ->where('confirmed', 1)
        ->group('from_user_id')
        ->column('from_user_id');
    
    echo "managerIds: " . implode(', ', $managerIds) . "\n";
    echo "managerIds 数量: " . count($managerIds) . "\n\n";
    
    // 模拟网站的循环
    $investRecords = [];
    if (!empty($managerIds)) {
        foreach ($managerIds as $managerId) {
            echo "--- 处理经理ID: $managerId ---\n";
            
            $manager = Db::table('users')->where('id', $managerId)->field('id, username, real_name')->find();
            if (!$manager) {
                echo "经理不存在，跳过\n";
                continue;
            }
            echo "经理: {$manager['real_name']} ({$manager['username']})\n";
            
            // 不管有没有assetRecords，都会添加记录
            $investRecords[] = [
                'manager_id' => $managerId,
                'real_name' => $manager['real_name'],
                'username' => $manager['username'],
                'principal' => 0,
                'shares' => 0,
                'total_asset' => 0,
                'profit' => 0
            ];
            echo "添加记录到investRecords\n";
        }
    }
    
    echo "\n=== 最终 investRecords 数量: " . count($investRecords) . " ===\n";
    echo "investRecords 内容:\n";
    print_r($investRecords);
    echo "\n\n";
}
?>