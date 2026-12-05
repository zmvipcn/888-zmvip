<?php
// 测试网站的投资记录查询逻辑
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

// 模拟session
$userId = 1004;

echo "=== 测试用户ID: $userId\n\n";

// 查询managerIds
echo "=== 查询 managerIds:\n";
$managerIds = Db::table('transfers')
    ->where('to_user_id', $userId)
    ->where('from_user_id', '<>', $userId)
    ->where('confirmed', 1)
    ->group('from_user_id')
    ->column('from_user_id');
echo "managerIds: " . implode(', ', $managerIds) . "\n";
echo "数量: " . count($managerIds) . "\n\n";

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
        
        // 获取profit_sharing
        $profitSharing = Db::table('profit_sharing')
            ->where('manager_id', $managerId)
            ->where('investor_id', $userId)
            ->where('status', 'active')
            ->find();
        $shareRatio = $profitSharing ? floatval($profitSharing['share_ratio']) / 100 : 1;
        $startDate = $profitSharing ? $profitSharing['start_date'] : '1970-01-01';
        echo "profit_sharing: " . ($profitSharing ? "存在" : "不存在") . ", startDate: $startDate\n";
        
        // 计算amountIn, amountOut, sharesIn, sharesOut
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
        echo "amountIn: $amountIn, amountOut: $amountOut, sharesIn: $sharesIn, sharesOut: $sharesOut\n";
        echo "principal: $principal, shares: $shares\n";
        
        // 模拟getInvestorAssetRecords（简化版）
        $assetRecords = [];
        if ($startDate != '-') {
            $netValues = Db::table('net_values')
                ->where('user_id', $managerId)
                ->where('value_date', '>=', $startDate)
                ->order('value_date', 'asc')
                ->select()
                ->toArray();
            echo "netValues数量: " . count($netValues) . "\n";
            
            if (!empty($netValues)) {
                foreach ($netValues as $nv) {
                    $currentNetValue = floatval($nv['net_value']);
                    $currentShares = $shares;
                    $currentPrincipal = $principal;
                    $fundTotalAsset = $currentShares * $currentNetValue;
                    $fundProfit = $fundTotalAsset - $currentPrincipal;
                    $investorProfit = $fundProfit * $shareRatio;
                    $investorTotalAsset = $currentPrincipal + $investorProfit;
                    
                    $assetRecords[] = [
                        'date' => $nv['value_date'],
                        'net_value' => $currentNetValue,
                        'shares' => round($currentShares, 2),
                        'principal' => round($currentPrincipal, 2),
                        'total_asset' => $investorTotalAsset,
                        'daily_profit' => 0,
                        'daily_rate' => 0,
                    ];
                }
                rsort($assetRecords);
            }
        }
        echo "assetRecords数量: " . count($assetRecords) . "\n";
        
        if (!empty($assetRecords)) {
            $latestAsset = $assetRecords[0];
            $investRecords[] = [
                'manager_id' => $managerId,
                'real_name' => $manager['real_name'],
                'username' => $manager['username'],
                'principal' => $latestAsset['principal'],
                'shares' => $latestAsset['shares'],
                'total_asset' => $latestAsset['total_asset'],
                'profit' => $latestAsset['total_asset'] - $latestAsset['principal']
            ];
            echo "添加记录（来自assetRecords）\n";
        } else {
            $latestNetValue = Db::table('net_values')
                ->where('user_id', $managerId)
                ->order('value_date', 'desc')
                ->find();
            $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;
            
            $totalAsset = $shares * $currentNetValue;
            $fundProfit = $totalAsset - $principal;
            $investorProfit = $fundProfit * $shareRatio;
            $investorTotalAsset = $principal + $investorProfit;
            
            $investRecords[] = [
                'manager_id' => $managerId,
                'real_name' => $manager['real_name'],
                'username' => $manager['username'],
                'principal' => $principal,
                'shares' => $shares,
                'total_asset' => $investorTotalAsset,
                'profit' => $investorProfit
            ];
            echo "添加记录（来自else分支）\n";
        }
        echo "\n";
    }
}

echo "=== 最终 investRecords 数量: " . count($investRecords) . " ===\n";
echo "investRecords 内容:\n";
print_r($investRecords);
?>