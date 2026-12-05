<?php
// 深度调试投资记录问题
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 深度调试投资记录 ===\n\n";

// 测试两个用户
$testUsers = [1002, 1004];

foreach ($testUsers as $userId) {
    echo str_repeat("=", 80) . "\n";
    echo "=== 用户ID: $userId ===\n";
    echo str_repeat("=", 80) . "\n\n";
    
    // 1. 查询所有符合条件的transfers记录（不分组）
    echo "1. 查询所有符合条件的 transfers 记录（不分组）:\n";
    $allTransfers = Db::table('transfers')
        ->where('to_user_id', $userId)
        ->where('from_user_id', '<>', $userId)
        ->where('confirmed', 1)
        ->order('transfer_date', 'desc')
        ->select()
        ->toArray();
    echo "数量: " . count($allTransfers) . "\n";
    foreach ($allTransfers as $t) {
        echo "  ID: {$t['id']}, from: {$t['from_user_id']}, to: {$t['to_user_id']}, type: {$t['transfer_type']}, amount: {$t['amount']}, confirmed: {$t['confirmed']}, date: {$t['transfer_date']}\n";
    }
    echo "\n";
    
    // 2. 查询分组后的managerIds
    echo "2. 查询分组后的 managerIds:\n";
    $managerIds = Db::table('transfers')
        ->where('to_user_id', $userId)
        ->where('from_user_id', '<>', $userId)
        ->where('confirmed', 1)
        ->group('from_user_id')
        ->column('from_user_id');
    echo "managerIds: " . implode(', ', $managerIds) . "\n";
    echo "数量: " . count($managerIds) . "\n\n";
    
    // 3. 对每个managerId进行详细分析
    echo "3. 对每个 managerId 进行详细分析:\n";
    foreach ($managerIds as $managerId) {
        echo "\n--- Manager ID: $managerId ---\n";
        
        // 查询manager信息
        $manager = Db::table('users')->where('id', $managerId)->field('id, username, real_name')->find();
        echo "  经理: " . ($manager ? "{$manager['real_name']} ({$manager['username']})" : "不存在") . "\n";
        
        // 查询profit_sharing
        $profitSharing = Db::table('profit_sharing')
            ->where('manager_id', $managerId)
            ->where('investor_id', $userId)
            ->where('status', 'active')
            ->find();
        echo "  profit_sharing: " . ($profitSharing ? "存在" : "不存在") . "\n";
        if ($profitSharing) {
            echo "    start_date: {$profitSharing['start_date']}, share_ratio: {$profitSharing['share_ratio']}%\n";
        }
        
        $startDate = $profitSharing ? $profitSharing['start_date'] : '1970-01-01';
        $shareRatio = $profitSharing ? floatval($profitSharing['share_ratio']) / 100 : 1;
        
        // 查询该manager的transfers记录
        $transfersForManager = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('from_user_id', $managerId)
            ->where('confirmed', 1)
            ->order('transfer_date', 'asc')
            ->select()
            ->toArray();
        echo "  该经理的 transfers 记录数量: " . count($transfersForManager) . "\n";
        
        // 计算amountIn, amountOut, sharesIn, sharesOut（不限制startDate）
        echo "  === 不限制 startDate 的情况 ===\n";
        $amountInTotal = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('from_user_id', $managerId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->sum('amount');
        
        $amountOutTotal = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('from_user_id', $managerId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->sum('amount');
        
        $sharesInTotal = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('from_user_id', $managerId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->sum('shares');
        
        $sharesOutTotal = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('from_user_id', $managerId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->sum('shares');
        
        $principalTotal = floatval($amountInTotal) - floatval($amountOutTotal);
        $sharesTotal = floatval($sharesInTotal) - floatval($sharesOutTotal);
        echo "    不限制 startDate - principal: $principalTotal, shares: $sharesTotal\n";
        
        // 计算amountIn, amountOut, sharesIn, sharesOut（限制startDate）
        echo "  === 限制 startDate >= '$startDate' 的情况 ===\n";
        $amountIn = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('from_user_id', $managerId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('amount');
        
        $amountOut = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('from_user_id', $managerId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->where('transfer_date', '>=', $startDate)
            ->sum('amount');
        
        $sharesIn = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('from_user_id', $managerId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('shares');
        
        $sharesOut = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('from_user_id', $managerId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->where('transfer_date', '>=', $startDate)
            ->sum('shares');
        
        $principal = floatval($amountIn) - floatval($amountOut);
        $shares = floatval($sharesIn) - floatval($sharesOut);
        echo "    限制 startDate - principal: $principal, shares: $shares\n";
        
        // 查询net_values
        $netValues = Db::table('net_values')
            ->where('user_id', $managerId)
            ->where('value_date', '>=', $startDate)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();
        echo "  netValues 数量（>= $startDate）: " . count($netValues) . "\n";
        
        if (empty($netValues)) {
            echo "  ⚠️ 没有找到 >= $startDate 的 netValues！\n";
            // 查询所有netValues（不限制日期）
            $allNetValues = Db::table('net_values')
                ->where('user_id', $managerId)
                ->order('value_date', 'desc')
                ->limit(5)
                ->select()
                ->toArray();
            echo "  最近5条 netValues（所有日期）:\n";
            foreach ($allNetValues as $nv) {
                echo "    date: {$nv['value_date']}, value: {$nv['net_value']}\n";
            }
        }
    }
    echo "\n\n";
}
?>