<?php
// 直接清理并输出详细日志到文件
define('ROOT_PATH', __DIR__ . '/../');
require ROOT_PATH . 'vendor/autoload.php';

$app = new think\App(ROOT_PATH);
$app->initialize();
use think\facade\Db;

$log = "=== 清理1002异常数据 - " . date('Y-m-d H:i:s') . " ===\n\n";

// 1. 查找所有相关记录
$log .= "【1】查找 from_user_id=1002 的所有已确认transfers记录\n";
$allFrom1002 = Db::table('transfers')
    ->where('from_user_id', 1002)
    ->where('confirmed', 1)
    ->order('id', 'desc')
    ->select()
    ->toArray();

$log .= "共找到 " . count($allFrom1002) . " 条记录：\n";
foreach ($allFrom1002 as $t) {
    $toUser = Db::table('users')->where('id', $t['to_user_id'])->find();
    $toName = $toUser ? ($toUser['real_name'] ?: $toUser['username']) : "ID:{$t['to_user_id']}";
    $log .= "  ID:{$t['id']} | → {$toName}(ID:{$t['to_user_id']}) | type={$t['transfer_type']} | amount={$t['amount']} | date={$t['transfer_date']}\n";
}

$log .= "\n【2】查找 to_user_id=1002 的所有已确认transfers记录（反向）\n";
$allTo1002 = Db::table('transfers')
    ->where('to_user_id', 1002)
    ->where('confirmed', 1)
    ->order('id', 'desc')
    ->select()
    ->toArray();

$log .= "共找到 " . count($allTo1002) . " 条记录：\n";
foreach ($allTo1002 as $t) {
    $fromUser = Db::table('users')->where('id', $t['from_user_id'])->find();
    $fromName = $fromUser ? ($fromUser['real_name'] ?: $fromUser['username']) : "ID:{$t['from_user_id']}";
    $log .= "  ID:{$t['id']} | {$fromName}(ID:{$t['from_user_id']}) → | type={$t['transfer_type']} | amount={$t['amount']} | date={$t['transfer_date']}\n";
}

$log .= "\n【3】查找profit_sharing表中关于1002的所有关系\n";
$ps1002 = Db::table('profit_sharing')
    ->where('investor_id', 1002)
    ->whereOr('manager_id', 1002)
    ->select()
    ->toArray();

$log .= "共找到 " . count($ps1002) . " 条关系：\n";
foreach ($ps1002 as $p) {
    $log .= "  ID:{$p['id']} | investor={$p['investor_id']} → manager={$p['manager_id']} | status={$p['status']}\n";
}

// 4. 删除异常记录（from_user_id=1002 且 to_user_id 为 1003 或 1005）
$log .= "\n【4】删除异常记录 (from=1002, to∈{1003,1005})...\n";

$toDelete = Db::table('transfers')
    ->where('from_user_id', 1002)
    ->whereIn('to_user_id', [1003, 1005])
    ->select()
    ->toArray();

if (!empty($toDelete)) {
    $log .= "找到 " . count($toDelete) . " 条待删除记录：\n";
    foreach ($toDelete as $d) {
        $log .= "  将删除 ID:{$d['id']} | to={$d['to_user_id']} | type={$d['transfer_type']} | amount={$d['amount']}\n";
    }
    
    $deleted = Db::table('transfers')
        ->where('from_user_id', 1002)
        ->whereIn('to_user_id', [1003, 1005])
        ->delete();
    
    $log .= "\n✅ 成功删除 {$deleted} 条记录！\n";
} else {
    $log .= "没有找到需要删除的记录\n";
}

$log .= "\n=== 清理完成 ===\n\n";

file_put_contents(__DIR__ . '/cleanup_1002_log.txt', $log);
echo $log;
echo "日志已保存到: cleanup_1002_log.txt\n";
?>
