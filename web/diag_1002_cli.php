<?php
// 直接通过ThinkPHP框架查询数据库并输出到文件
define('ROOT_PATH', __DIR__ . '/../');
require ROOT_PATH . 'vendor/autoload.php';

$app = new think\App(ROOT_PATH);
$app->initialize();

use think\facade\Db;

$output = "=== 1002对外投资数据诊断 ===\n\n";
$output .= date('Y-m-d H:i:s') . "\n\n";

// 1. 查询1002发起的所有已确认transfers记录
$output .= "【1】1002发起的所有已确认transfers记录 (from_user_id=1002)\n";
$output .= str_repeat('-', 60) . "\n";
$transfers = Db::table('transfers')
    ->where('from_user_id', 1002)
    ->where('confirmed', 1)
    ->order('id', 'desc')
    ->limit(30)
    ->select()
    ->toArray();

if (empty($transfers)) {
    $output .= "结果：【空】没有任何记录！\n";
} else {
    $output .= "找到 " . count($transfers) . " 条记录：\n";
    foreach ($transfers as $t) {
        $toUser = Db::table('users')->where('id', $t['to_user_id'])->find();
        $toName = $toUser ? ($toUser['real_name'] ?: $toUser['username']) : "ID:{$t['to_user_id']}";
        $output .= "ID:{$t['id']} | → {$toName}(ID:{$t['to_user_id']}) | 类型:{$t['transfer_type']} | 金额:¥{$t['amount']} | 日期:{$t['transfer_date']}\n";
    }
}

$output .= "\n";

// 2. 检查是否有1003/1005相关的记录
$output .= "【2】检查是否有1003或1005相关的异常记录\n";
$output .= str_repeat('-', 60) . "\n";

$abnormal = Db::table('transfers')
    ->where(function($q) {
        $q->where('from_user_id', 1002)->whereIn('to_user_id', [1003, 1005]);
    })
    ->whereOr(function($q) {
        $q->whereIn('from_user_id', [1003, 1005])->where('to_user_id', 1002);
    })
    ->limit(20)
    ->select()
    ->toArray();

if (empty($abnormal)) {
    $output .= "✅ 结果：【空】没有发现1002与1003/1005之间的任何transfers记录\n";
} else {
    $output .= "⚠️ 发现 " . count($abnormal) . " 条异常记录：\n";
    foreach ($abnormal as $a) {
        $output .= "ID:{$a['id']}: from={$a['from_user_id']} → to={$a['to_user_id']} | type={$a['transfer_type']} | amount={$a['amount']}\n";
    }
}

$output .= "\n";

// 3. 检查profit_sharing表
$output .= "【3】profit_sharing表中关于1002、1003、1005的关系\n";
$output .= str_repeat('-', 60) . "\n";
$ps = Db::table('profit_sharing')
    ->where('investor_id', 'in', [1002, 1003, 1005])
    ->whereOr('manager_id', 'in', [1002, 1003, 1005])
    ->limit(30)
    ->select()
    ->toArray();

if (empty($ps)) {
    $output .= "结果：【空】没有任何关系记录\n";
} else {
    $output .= "找到 " . count($ps) . " 条关系记录：\n";
    foreach ($ps as $p) {
        $output .= "ID:{$p['id']} | investor={$p['investor_id']} → manager={$p['manager_id']} | status={$p['status']} | start_date={$p['start_date']}\n";
    }
}

$output .= "\n";

// 4. 最终结论
$output .= "=== 诊断结论 ===\n";
$managerIds = Db::table('transfers')
    ->where('from_user_id', 1002)
    ->where('confirmed', 1)
    ->group('to_user_id')
    ->column('to_user_id');

if (in_array(1003, $managerIds) || in_array(1005, $managerIds)) {
    $output .= "❌ 确认问题：数据库中存在 from_user_id=1002 且 to_user_id ∈ {1003, 1005} 的transfers记录！\n";
    $output .= "   这是【数据问题】，需要清理错误数据！\n";
} else {
    $output .= "❓ 数据库中没有明显的错误数据，需要进一步检查代码逻辑...\n";
}

// 输出到文件
file_put_contents(__DIR__ . '/diag_1002_result.txt', $output);

echo $output;
echo "\n\n结果已保存到: diag_1002_result.txt\n";
?>
