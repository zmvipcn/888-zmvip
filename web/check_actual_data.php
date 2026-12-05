<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 检查实际数据 ===\n\n";

echo "--- 查看1001和1004的transfer记录（最新20条）--- \n";
$transfers = Db::table('transfers')
    ->where('from_user_id', 'in', [1001, 1004])
    ->whereOr('to_user_id', 'in', [1001, 1004])
    ->order('id', 'desc')
    ->limit(20)
    ->select()
    ->toArray();

foreach ($transfers as $t) {
    echo "ID: {$t['id']}, from={$t['from_user_id']}, to={$t['to_user_id']}, ";
    echo "type={$t['transfer_type']}, confirmed={$t['confirmed']}, ";
    echo "amount={$t['amount']}\n";
}

echo "\n--- 查看1001看到的自己的记录（from_user_id = 1001）--- \n";
$t1001 = Db::table('transfers')
    ->where('from_user_id', 1001)
    ->where('confirmed', 1)
    ->order('id', 'desc')
    ->limit(10)
    ->select()
    ->toArray();

foreach ($t1001 as $t) {
    echo "  ID: {$t['id']}, to_user_id={$t['to_user_id']}, type={$t['transfer_type']}\n";
}

echo "\n--- 查看1004作为基金经理应该看到的记录（from_user_id = 投资人, to_user_id = 1004）--- \n";
$t1004 = Db::table('transfers')
    ->where('to_user_id', 1004)
    ->where('confirmed', 1)
    ->order('id', 'desc')
    ->limit(10)
    ->select()
    ->toArray();

foreach ($t1004 as $t) {
    echo "  ID: {$t['id']}, from_user_id={$t['from_user_id']}, type={$t['transfer_type']}\n";
}

echo "\n--- Profit sharing 表 --- \n";
$ps = Db::table('profit_sharing')->select()->toArray();
foreach ($ps as $p) {
    echo "ID: {$p['id']}, investor={$p['investor_id']}, manager={$p['manager_id']}, status={$p['status']}\n";
}
