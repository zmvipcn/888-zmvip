<?php
// 直接测试API的getMyInvestFunds方法逻辑
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 直接测试 getMyInvestFunds 逻辑 ===\n\n";

// 测试两个用户
$testUsers = [1002, 1004];

foreach ($testUsers as $userId) {
    echo str_repeat("=", 80) . "\n";
    echo "=== 用户ID: $userId ===\n";
    echo str_repeat("=", 80) . "\n\n";
    
    // 完全复制Api::getMyInvestFunds()的逻辑
    $managerIds = Db::table('transfers')
        ->where('to_user_id', $userId)
        ->where('from_user_id', '<>', $userId)
        ->where('confirmed', 1)
        ->group('from_user_id')
        ->column('from_user_id');
    
    echo "managerIds: " . implode(', ', $managerIds) . "\n";
    echo "managerIds数量: " . count($managerIds) . "\n\n";

    $investRecords = [];
    
    if (!empty($managerIds)) {
        foreach ($managerIds as $managerId) {
            echo "--- 处理经理ID: $managerId ---\n";
            
            $manager = Db::table('users')->where('id', $managerId)->field('id, username, real_name')->find();
            if (!$manager) {
                echo "经理不存在，跳过\n";
                continue;
            }
            echo "经理: {$manager['real_name']} ({$manager['username']})\n";
            
            // 获取该基金经理的最新净值
            $latestNetValue = Db::table('net_values')
                ->where('user_id', $managerId)
                ->order('value_date', 'desc')
                ->find();
            $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;
            echo "最新净值: $currentNetValue\n";
            
            // 获取分成比例和开始日期
            $profitSharing = Db::table('profit_sharing')
                ->where('manager_id', $managerId)
                ->where('investor_id', $userId)
                ->where('status', 'active')
                ->find();
            $shareRatio = $profitSharing ? floatval($profitSharing['share_ratio']) / 100 : 1;
            $startDate = $profitSharing ? $profitSharing['start_date'] : '1970-01-01';
            echo "profit_sharing: " . ($profitSharing ? "存在" : "不存在") . ", startDate: $startDate\n";
            
            // 计算本金（转入金额 - 转出金额）- 从开始日期起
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

            // 计算份额 - 从开始日期起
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
            echo "principal: $principal, shares: $shares\n";
            
            // 模拟getInvestorAssetRecords（简化版，直接返回空）
            $assetRecords = [];
            echo "assetRecords数量: " . count($assetRecords) . "\n";
            
            $dailyProfit = 0;
            
            if (!empty($assetRecords)) {
                echo "走 assetRecords 分支\n";
                $latestAsset = $assetRecords[0];
                $dailyProfit = $latestAsset['daily_profit'] ?? 0;
                $investRecords[] = [
                    'manager_id' => $managerId,
                    'real_name' => $manager['real_name'],
                    'username' => $manager['username'],
                    'principal' => $latestAsset['principal'],
                    'shares' => $latestAsset['shares'],
                    'total_asset' => $latestAsset['total_asset'],
                    'profit' => $latestAsset['total_asset'] - $latestAsset['principal']
                ];
            } else {
                echo "走 else 分支，添加空记录\n";
                $investRecords[] = [
                    'manager_id' => $managerId,
                    'real_name' => $manager['real_name'],
                    'username' => $manager['username'],
                    'principal' => 0,
                    'shares' => 0,
                    'total_asset' => 0,
                    'profit' => 0
                ];
            }
            echo "\n";
        }
    }
    
    echo "=== 最终 investRecords 数量: " . count($investRecords) . " ===\n";
    echo "investRecords 内容:\n";
    print_r($investRecords);
    echo "\n\n";
}
?>