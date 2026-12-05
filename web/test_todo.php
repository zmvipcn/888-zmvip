<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 测试待办事项查询 ===\n\n";

// 用1001账号测试
$userId = 1001;
echo "当前用户ID: $userId\n\n";

// 查询待确认变更请求
echo "=== 待确认变更请求 ===\n";
$pendingChangeRequests = Db::table('investor_change_requests')
    ->alias('r')
    ->leftJoin('users u1', 'r.manager_id = u1.id')
    ->leftJoin('users u2', 'r.investor_id = u2.id')
    ->where(function($query) use ($userId) {
        // 我是投资人（接收方）
        $query->where('r.investor_id', $userId);
    })
    ->whereOr(function($query) use ($userId) {
        // 我是经理（发起人）
        $query->where('r.manager_id', $userId);
    })
    ->where('r.status', 'pending')
    ->field('r.*, u1.real_name as manager_name, u1.username as manager_username, u2.real_name as investor_name, u2.username as investor_username')
    ->order('r.created_at', 'desc')
    ->select()
    ->toArray();

echo "找到 " . count($pendingChangeRequests) . " 条记录:\n";
foreach ($pendingChangeRequests as $req) {
    echo "ID: {$req['id']}, 经理ID: {$req['manager_id']}, 投资人ID: {$req['investor_id']}, 状态: {$req['status']}\n";
    echo "  经理: {$req['manager_name']} ({$req['manager_username']})\n";
    echo "  投资人: {$req['investor_name']} ({$req['investor_username']})\n";
    echo "  分成: {$req['old_share_ratio']}% → {$req['new_share_ratio']}%\n";
    echo "\n";
}

echo "\n=== 资金待处理记录 ===\n";
$pendingTransfers = Db::table('transfers')
    ->alias('t')
    ->leftJoin('users u1', 't.to_user_id = u1.id')
    ->leftJoin('users u2', 't.from_user_id = u2.id')
    ->where(function($query) use ($userId) {
        // 我发起的待确认转账
        $query->where('t.from_user_id', $userId)
              ->where('t.confirmed', 0);
    })
    ->whereOr(function($query) use ($userId) {
        // 我作为接收方的待确认转账
        $query->where('t.to_user_id', $userId)
              ->where('t.confirmed', 0);
    })
    ->whereOr(function($query) use ($userId) {
        // 我发起的删除请求
        $query->where('t.from_user_id', $userId)
              ->where('t.delete_requested', 1)
              ->where('t.confirmed', 1);
    })
    ->whereOr(function($query) use ($userId) {
        // 我作为接收方的删除请求
        $query->where('t.to_user_id', $userId)
              ->where('t.delete_requested', 1)
              ->where('t.confirmed', 1);
    })
    ->field('t.*, u1.real_name as to_name, u2.real_name as from_name')
    ->order('t.transfer_date', 'desc')
    ->order('t.id', 'desc')
    ->select()
    ->toArray();

echo "找到 " . count($pendingTransfers) . " 条资金待处理记录:\n";
foreach ($pendingTransfers as $t) {
    echo "ID: {$t['id']}, 确认状态: {$t['confirmed']}, 删除请求: {$t['delete_requested']}\n";
    echo "  发起人: {$t['from_user_id']} ({$t['from_name']})\n";
    echo "  接收人: {$t['to_user_id']} ({$t['to_name']})\n";
    echo "  金额: {$t['amount']}\n";
    echo "\n";
}
