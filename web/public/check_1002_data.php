<?php
require __DIR__ . '/../vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 检查1002的对外投资数据 ===<br><br>";

$userId = 1002;

echo "<b>--- 1002发起的所有已确认的transfers记录 ---</b><br>";
$transfers = Db::table('transfers')
    ->where('from_user_id', 1002)
    ->where('confirmed', 1)
    ->order('id', 'desc')
    ->select()
    ->toArray();

if (empty($transfers)) {
    echo "空！没有找到任何记录！<br>";
} else {
    foreach ($transfers as $t) {
        echo "ID: {$t['id']}, to={$t['to_user_id']}, type={$t['transfer_type']}, amount={$t['amount']}<br>";
    }
}

echo "<br><b>--- 按 to_user_id 分组的结果 ---</b><br>";
$managerIds = Db::table('transfers')
    ->where('from_user_id', 1002)
    ->where('confirmed', 1)
    ->group('to_user_id')
    ->column('to_user_id');

print_r($managerIds);

echo "<br><b>--- profit_sharing表中关于1002的记录 ---</b><br>";
$ps = Db::table('profit_sharing')
    ->where('investor_id', 1002)
    ->whereOr('manager_id', 1002)
    ->select()
    ->toArray();
foreach ($ps as $p) {
    echo "ID: {$p['id']}, investor={$p['investor_id']}, manager={$p['manager_id']}, status={$p['status']}<br>";
}
?>
<a href="javascript:history.back()">返回</a>
