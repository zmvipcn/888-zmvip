<?php
// 模拟调用Api.php的getMyInvestFunds方法

// 数据库连接
$host = '127.0.0.1';
$dbname = '888_zmvip_cn';
$username = '888_zmvip_cn';
$password = 'YOUR_DB_PASSWORD';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "=== 数据库连接成功 ===\n\n";
    
    // 测试1002账号
    echo "===== 测试 1002 账号 =====\n";
    testUser($pdo, 1002);
    echo "\n";
    
    // 测试1004账号
    echo "===== 测试 1004 账号 =====\n";
    testUser($pdo, 1004);
    echo "\n";
    
} catch (PDOException $e) {
    echo "数据库错误: " . $e->getMessage() . "\n";
}

function testUser($pdo, $userId) {
    echo "用户ID: $userId\n";
    
    // 获取managerIds
    $stmt = $pdo->prepare("SELECT DISTINCT from_user_id FROM transfers WHERE to_user_id = ? AND from_user_id <> ? AND confirmed = 1");
    $stmt->execute([$userId, $userId]);
    $managerIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "managerIds: " . implode(', ', $managerIds) . "\n";
    echo "managerIds数量: " . count($managerIds) . "\n";
    
    $investRecords = [];
    
    if (!empty($managerIds)) {
        foreach ($managerIds as $managerId) {
            echo "\n--- 处理经理ID: $managerId ---\n";
            
            // 获取经理信息
            $stmt = $pdo->prepare("SELECT id, username, real_name FROM users WHERE id = ?");
            $stmt->execute([$managerId]);
            $manager = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$manager) {
                echo "经理不存在，跳过\n";
                continue;
            }
            echo "经理: {$manager['real_name']} ({$manager['username']})\n";
            
            // 获取profit_sharing
            $stmt = $pdo->prepare("SELECT * FROM profit_sharing WHERE manager_id = ? AND investor_id = ? AND status = 'active'");
            $stmt->execute([$managerId, $userId]);
            $profitSharing = $stmt->fetch(PDO::FETCH_ASSOC);
            $shareRatio = $profitSharing ? floatval($profitSharing['share_ratio']) / 100 : 1;
            $startDate = $profitSharing ? $profitSharing['start_date'] : '1970-01-01';
            echo "profit_sharing: " . ($profitSharing ? "存在" : "不存在") . ", startDate: $startDate\n";
            
            // 计算amountIn, amountOut, sharesIn, sharesOut
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) as amount FROM transfers WHERE to_user_id = ? AND from_user_id = ? AND confirmed = 1 AND transfer_type = 'in' AND transfer_date >= ?");
            $stmt->execute([$userId, $managerId, $startDate]);
            $amountIn = floatval($stmt->fetchColumn());
            
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) as amount FROM transfers WHERE to_user_id = ? AND from_user_id = ? AND confirmed = 1 AND transfer_type = 'out' AND transfer_date >= ?");
            $stmt->execute([$userId, $managerId, $startDate]);
            $amountOut = floatval($stmt->fetchColumn());
            
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(shares), 0) as shares FROM transfers WHERE to_user_id = ? AND from_user_id = ? AND confirmed = 1 AND transfer_type = 'in' AND transfer_date >= ?");
            $stmt->execute([$userId, $managerId, $startDate]);
            $sharesIn = floatval($stmt->fetchColumn());
            
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(shares), 0) as shares FROM transfers WHERE to_user_id = ? AND from_user_id = ? AND confirmed = 1 AND transfer_type = 'out' AND transfer_date >= ?");
            $stmt->execute([$userId, $managerId, $startDate]);
            $sharesOut = floatval($stmt->fetchColumn());
            
            $principal = $amountIn - $amountOut;
            $shares = $sharesIn - $sharesOut;
            echo "amountIn: $amountIn, amountOut: $amountOut, sharesIn: $sharesIn, sharesOut: $sharesOut\n";
            echo "principal: $principal, shares: $shares\n";
            
            // 模拟getInvestorAssetRecords（简化版）
            $assetRecords = getInvestorAssetRecords($pdo, $managerId, $userId, $startDate, $shares, $shareRatio, $principal);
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
                // 获取最新净值
                $stmt = $pdo->prepare("SELECT * FROM net_values WHERE user_id = ? ORDER BY value_date DESC LIMIT 1");
                $stmt->execute([$managerId]);
                $latestNetValue = $stmt->fetch(PDO::FETCH_ASSOC);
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
        }
    }
    
    echo "\n最终 investRecords 数量: " . count($investRecords) . "\n";
    echo "investRecords 内容:\n";
    print_r($investRecords);
}

function getInvestorAssetRecords($pdo, $managerId, $investorId, $startDate, $totalShares, $shareRatio, $principal) {
    if ($startDate == '-') {
        return [];
    }

    // 获取净值记录
    $stmt = $pdo->prepare("SELECT * FROM net_values WHERE user_id = ? AND value_date >= ? ORDER BY value_date ASC");
    $stmt->execute([$managerId, $startDate]);
    $netValues = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($netValues)) {
        return [];
    }
    
    echo "netValues数量: " . count($netValues) . "\n";
    
    // 简化处理，直接返回第一条（如果有的话）
    $records = [];
    foreach ($netValues as $nv) {
        $currentNetValue = floatval($nv['net_value']);
        $currentShares = $totalShares;
        $currentPrincipal = $principal;
        $fundTotalAsset = $currentShares * $currentNetValue;
        $fundProfit = $fundTotalAsset - $currentPrincipal;
        $investorProfit = $fundProfit * $shareRatio;
        $investorTotalAsset = $currentPrincipal + $investorProfit;
        
        $records[] = [
            'date' => $nv['value_date'],
            'net_value' => $currentNetValue,
            'shares' => round($currentShares, 2),
            'principal' => round($currentPrincipal, 2),
            'total_asset' => $investorTotalAsset,
            'daily_profit' => 0,
            'daily_rate' => 0,
        ];
    }
    
    // 倒序排列
    rsort($records);
    return $records;
}
?>