<?php
require __DIR__ . '/thinkphp/base.php';

use think\facade\Db;

echo "=== 测试 getMyInvestors API 逻辑 ===\n";

// 获取一个测试用户ID，假设是1
$userId = 1;

echo "用户ID: $userId\n";

// 获取投资人数据
$investors = Db::table('profit_sharing')
    ->alias('ps')
    ->join('users u', 'ps.investor_id = u.id')
    ->where('ps.manager_id', $userId)
    ->where('ps.status', 'active')
    ->field('ps.*, u.username, u.real_name, u.phone, u.email')
    ->order('ps.created_at', 'desc')
    ->select()
    ->toArray();

echo "找到 " . count($investors) . " 个投资人关系\n";

foreach ($investors as $inv) {
    echo "  ID: {$inv['id']}, 投资人: {$inv['investor_id']}, 用户名: {$inv['username']}, 状态: {$inv['status']}\n";
}

echo "\n=== 测试 getProducts API 逻辑 ===\n";
$allProducts = Db::table('products')
    ->order('product_type', 'asc')
    ->order('sort_order', 'asc')
    ->order('id', 'asc')
    ->select()
    ->toArray();

echo "找到 " . count($allProducts) . " 个产品\n";
foreach ($allProducts as $p) {
    echo "  ID: {$p['id']}, 名称: {$p['name']}, 类型: {$p['product_type']}, 比例: {$p['dividend_ratio']}\n";
}
?>