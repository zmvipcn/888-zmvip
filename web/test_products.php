<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 检查 products 表 ===\n";
$products = Db::table('products')->select()->toArray();
echo "总产品数: " . count($products) . "\n";
foreach ($products as $p) {
    echo "ID: {$p['id']}, 类型: {$p['product_type']}, 名称: {$p['name']}, 分红比例: {$p['dividend_ratio']}, 状态: {$p['status']}\n";
    var_dump($p);
}

echo "\n=== 检查 user_products 表 ===\n";
$userProducts = Db::table('user_products')->select()->toArray();
echo "用户产品关联数: " . count($userProducts) . "\n";
foreach ($userProducts as $up) {
    echo "ID: {$up['id']}, 用户ID: {$up['user_id']}, 产品ID: {$up['product_id']}, 状态: {$up['status']}\n";
}
