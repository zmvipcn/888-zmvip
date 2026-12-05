<?php
require __DIR__ . '/thinkphp/base.php';

echo "=== 检查 products 表数据 ===\n";
$products = \think\facade\Db::table('products')->select();
echo "产品总数: " . count($products) . "\n";
foreach ($products as $p) {
    echo "ID: {$p['id']}, 名称: {$p['name']}, 类型: {$p['product_type']}, 状态: {$p['status']}, 比例: {$p['dividend_ratio']}\n";
}

echo "\n=== 检查 profit_sharing 表数据 ===\n";
$profitSharing = \think\facade\Db::table('profit_sharing')->select();
echo "关系总数: " . count($profitSharing) . "\n";
foreach ($profitSharing as $ps) {
    echo "ID: {$ps['id']}, 经理ID: {$ps['manager_id']}, 投资人ID: {$ps['investor_id']}, 状态: {$ps['status']}\n";
}

echo "\n=== 检查 net_values 表数据 ===\n";
$netValues = \think\facade\Db::table('net_values')->order('value_date', 'desc')->limit(5)->select();
echo "最近5条净值记录:\n";
foreach ($netValues as $nv) {
    echo "日期: {$nv['value_date']}, 用户ID: {$nv['user_id']}, 总资产: {$nv['total_asset']}, 净值: {$nv['net_value']}\n";
}
?>