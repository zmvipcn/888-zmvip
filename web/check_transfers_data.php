<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== transfers表数据检查 ===\n\n";

// 查看1001和1004的transfer记录
echo "--- 所有transfer记录 --- \n";
$transfers = Db::table('transfers')
    ->order('id', 'desc')
    ->limit(20)
    ->select()
    ->toArray();

foreach ($transfers as $t) {
    echo "ID: {$t['id']}\n";
    echo "  from_user_id: {$t['from_user_id']}\n";
    echo "  to_user_id: {$t['to_user_id']}\n";
    echo "  transfer_type: {$t['transfer_type']}\n";
    echo "  amount: {$t['amount']}\n";
    echo "  confirmed: {$t['confirmed']}\n";
    echo "---\n";
}

echo "\n--- profit_sharing表 --- \n";
$ps = Db::table('profit_sharing')
    ->select()
    ->toArray();
foreach ($ps as $p) {
    echo "ID: {$p['id']}\n";
    echo "  investor_id: {$p['investor_id']}\n";
    echo "  manager_id: {$p['manager_id']}\n";
    echo "  status: {$p['status']}\n";
    echo "---\n";
}
