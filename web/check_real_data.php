<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 检查数据库中的真实数据 ===\n\n";

// 查看1001和1004之间的所有transfers记录
echo "--- 1001和1004之间的所有transfers记录 ---\n";
$transfers = Db::table('transfers')
    ->where(function($query) {
        $query->where('from_user_id', 1001)->where('to_user_id', 1004);
    })
    ->whereOr(function($query) {
        $query->where('from_user_id', 1004)->where('to_user_id', 1001);
    })
    ->order('id', 'desc')
    ->limit(20)
    ->select()
    ->toArray();

foreach ($transfers as $t) {
    echo "ID: {$t['id']}, from={$t['from_user_id']}, to={$t['to_user_id']}, ";
    echo "type={$t['transfer_type']}, confirmed={$t['confirmed']}, amount={$t['amount']}\n";
}

// 检查profit_sharing表
echo "\n--- profit_sharing表 ---\n";
$ps = Db::table('profit_sharing')->select()->toArray();
foreach ($ps as $p) {
    echo "ID: {$p['id']}, investor={$p['investor_id']}, manager={$p['manager_id']}, status={$p['status']}\n";
}

// 测试：1004登录时，getInvestorsData应该返回什么？
echo "\n=== 测试1004登录时的getInvestorsData ===\n";
$userId = 1004;

$investors = Db::table('profit_sharing')
    ->alias('ps')
    ->join('users u', 'ps.investor_id = u.id')
    ->where('ps.manager_id', $userId)
    ->field('ps.*, u.username, u.real_name')
    ->select()
    ->toArray();

echo "1004的投资人列表（从profit_sharing表）：\n";
if (empty($investors)) {
    echo "  空！没有找到任何投资人！\n";
} else {
    foreach ($investors as $i) {
        echo "  investor_id={$i['investor_id']}, name={$i['real_name']}, status={$i['status']}\n";
        
        // 查找该投资人的transfers记录
        $t = Db::table('transfers')
            ->where('from_user_id', $i['investor_id'])
            ->where('to_user_id', $userId)
            ->where('confirmed', 1)
            ->find();
        echo "    找到transfers记录: " . ($t ? "YES (ID={$t['id']})" : "NO") . "\n";
    }
}

// 测试：1001登录时，index方法会查什么？
echo "\n=== 测试1001登录时的index方法 ===\n";
$userId = 1001;

echo "1001的资金管理页面会显示的记录（from_user_id=1001）：\n";
$t1001 = Db::table('transfers')
    ->where('from_user_id', 1001)
    ->where('confirmed', 1)
    ->order('id', 'desc')
    ->limit(10)
    ->select()
    ->toArray();

if (empty($t1001)) {
    echo "  空！\n";
} else {
    foreach ($t1001 as $t) {
        echo "  ID: {$t['id']}, to={$t['to_user_id']}, type={$t['transfer_type']}, amount={$t['amount']}\n";
    }
}
