<?php
require __DIR__ . '/vendor/autoload.php';
$app = new think\App();
$app->initialize();

use think\facade\Db;

$userId = 1001;

echo "=== 查看 profit_sharing 表数据 ===\n";
$ps = Db::table('profit_sharing')->select()->toArray();
echo "profit_sharing 记录数: " . count($ps) . "\n";
foreach ($ps as $p) {
    echo "ID {$p['id']}: manager={$p['manager_id']}, investor={$p['investor_id']}, start_date={$p['start_date']}, status={$p['status']}\n";
}

echo "\n=== 查找未确认的转账记录 ===\n";
$pendingTransfers = Db::table('transfers')
    ->where('confirmed', 0)
    ->select()
    ->toArray();
echo "未确认转账记录数: " . count($pendingTransfers) . "\n";
foreach ($pendingTransfers as $t) {
    echo "ID {$t['id']}: from={$t['from_user_id']}, to={$t['to_user_id']}, type={$t['transfer_type']}, amount={$t['amount']}, product={$t['product_id']}\n";
}
