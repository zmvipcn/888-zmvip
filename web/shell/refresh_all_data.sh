#!/bin/bash
#
# 全站数据刷新脚本
# 功能：重新计算所有用户的净值、份额、收益等所有统计数据
# 使用方法：./refresh_all_data.sh
#

cd /www/wwwroot/888.zmvip.cn

echo "========================================"
echo "全站数据重新计算脚本"
echo "执行时间: $(date '+%Y-%m-%d %H:%M:%S')"
echo "========================================"
echo ""

php -r '
require __DIR__ . "/vendor/autoload.php";
$app = new \think\App();
$app->initialize();
use think\facade\Db;

echo "【步骤1】清空净值表...\n";
Db::execute("TRUNCATE TABLE net_values");
echo "✓ 完成\n\n";

echo "【步骤2】获取所有有转账记录的用户...\n";
$users = Db::query("
    SELECT DISTINCT from_user_id as user_id 
    FROM transfers 
    WHERE confirmed = 1
");
echo "✓ 找到 " . count($users) . " 个有转账记录的用户\n\n";

echo "【步骤3】为每个用户生成净值数据...\n";
foreach ($users as $userRow) {
    $userId = $userRow["user_id"];
    
    $transferRecords = Db::table("transfers")
        ->where("from_user_id", $userId)
        ->where("confirmed", 1)
        ->field("transfer_date, 
            SUM(CASE WHEN transfer_type = \"in\" THEN amount ELSE 0 END) as total_in,
            SUM(CASE WHEN transfer_type = \"out\" THEN amount ELSE 0 END) as total_out,
            SUM(CASE WHEN transfer_type = \"in\" THEN amount ELSE -amount END) as net_amount")
        ->group("transfer_date")
        ->order("transfer_date", "asc")
        ->select()
        ->toArray();
    
    if (empty($transferRecords)) {
        echo "  用户 {$userId}: 无转账记录，跳过\n";
        continue;
    }
    
    $assetRecords = Db::table("daily_assets")
        ->where("user_id", $userId)
        ->order("asset_date", "asc")
        ->select()
        ->toArray();
    
    $assetMap = [];
    foreach ($assetRecords as $record) {
        $assetMap[$record["asset_date"]] = floatval($record["total_asset"]);
    }
    
    $transferMap = [];
    foreach ($transferRecords as $record) {
        $transferMap[$record["transfer_date"]] = floatval($record["net_amount"]);
    }
    
    $firstTransferDate = $transferRecords[0]["transfer_date"];
    $firstNetAmount = floatval($transferRecords[0]["net_amount"]);
    $firstAsset = isset($assetMap[$firstTransferDate]) ? $assetMap[$firstTransferDate] : $firstNetAmount;
    
    Db::execute("INSERT INTO net_values (user_id, value_date, net_value, total_shares, total_asset, created_at) VALUES (?, ?, 1.00000, ?, ?, NOW())", [$userId, $firstTransferDate, $firstNetAmount, $firstAsset]);
    
    $prevNetValue = 1.0;
    $prevShares = $firstNetAmount;
    $prevAsset = $firstAsset;
    
    $startDate = date("Y-m-d", strtotime($firstTransferDate . " +1 day"));
    $endDate = date("Y-m-d");
    
    $currentDate = $startDate;
    while ($currentDate <= $endDate) {
        $dayOfWeek = date("N", strtotime($currentDate));
        
        if ($dayOfWeek >= 6) {
            $currentDate = date("Y-m-d", strtotime($currentDate . " +1 day"));
            continue;
        }
        
        $currentAsset = isset($assetMap[$currentDate]) ? $assetMap[$currentDate] : $prevAsset;
        $currentNetAmount = isset($transferMap[$currentDate]) ? $transferMap[$currentDate] : 0;
        
        if ($prevShares > 0) {
            $newNetValue = ($currentAsset - $currentNetAmount) / $prevShares;
        } else {
            $newNetValue = $prevNetValue;
        }
        
        if ($newNetValue <= 0) {
            $newNetValue = $prevNetValue > 0 ? $prevNetValue : 1.0;
        }
        
        $newShares = $currentNetAmount / $newNetValue + $prevShares;
        
        Db::execute("INSERT IGNORE INTO net_values (user_id, value_date, net_value, total_shares, total_asset, created_at) VALUES (?, ?, ?, ?, ?, NOW())", [$userId, $currentDate, round($newNetValue, 5), round($newShares, 2), $currentAsset]);
        
        $prevNetValue = $newNetValue;
        $prevShares = $newShares;
        $prevAsset = $currentAsset;
        
        $currentDate = date("Y-m-d", strtotime($currentDate . " +1 day"));
    }
    
    echo "  用户 {$userId}: 净值生成完成\n";
}
echo "\n";

echo "【步骤4】重新计算转账记录的单价和份额...\n";
$transfers = Db::table("transfers")->order("id", "asc")->select()->toArray();
$updateCount = 0;

foreach ($transfers as $transfer) {
    $userId = $transfer["from_user_id"];
    $transferDate = $transfer["transfer_date"];
    $amount = floatval($transfer["amount"]);
    
    $netValue = Db::table("net_values")
        ->where("user_id", $userId)
        ->where("value_date", $transferDate)
        ->find();
    
    if (!$netValue) {
        $netValue = Db::table("net_values")
            ->where("user_id", $userId)
            ->where("value_date", "<", $transferDate)
            ->order("value_date", "desc")
            ->find();
    }
    
    if (!$netValue) {
        $pricePerShare = 1.0;
    } else {
        $pricePerShare = floatval($netValue["net_value"]);
        if ($pricePerShare <= 0) {
            $pricePerShare = 1.0;
        }
    }
    
    $shares = $amount / $pricePerShare;
    
    Db::table("transfers")
        ->where("id", $transfer["id"])
        ->update([
            "price_per_share" => round($pricePerShare, 5),
            "shares" => round($shares, 2)
        ]);
    
    $updateCount++;
}
echo "✓ 更新了 {$updateCount} 条转账记录\n\n";

echo "【步骤5】更新资产表中的净值和收益数据...\n";
$allAssets = Db::table("daily_assets")->order("asset_date", "asc")->select()->toArray();
$assetUpdateCount = 0;

foreach ($allAssets as $asset) {
    $userId = $asset["user_id"];
    $assetDate = $asset["asset_date"];
    $totalAsset = floatval($asset["total_asset"]);
    
    $netValue = Db::table("net_values")
        ->where("user_id", $userId)
        ->where("value_date", $assetDate)
        ->find();
    
    if ($netValue) {
        $nv = floatval($netValue["net_value"]);
        $shares = floatval($netValue["total_shares"]);
        
        $prevNetValue = Db::table("net_values")
            ->where("user_id", $userId)
            ->where("value_date", "<", $assetDate)
            ->order("value_date", "desc")
            ->find();
        
        $dailyChange = 0;
        if ($prevNetValue && floatval($prevNetValue["net_value"]) > 0) {
            $dailyChange = ($nv - floatval($prevNetValue["net_value"])) / floatval($prevNetValue["net_value"]) * 100;
        }
        
        Db::table("daily_assets")
            ->where("id", $asset["id"])
            ->update([
                "net_value" => round($nv, 6),
                "daily_rate" => round($dailyChange, 4)
            ]);
        
        $assetUpdateCount++;
    }
}
echo "✓ 更新了 {$assetUpdateCount} 条资产记录\n\n";

echo "【步骤6】更新投资人分成关系中的份额...\n";
$profitSharings = Db::table("profit_sharing")
    ->where("status", "active")
    ->select()
    ->toArray();

foreach ($profitSharings as $ps) {
    $managerId = $ps["manager_id"];
    $investorId = $ps["investor_id"];
    $startDate = $ps["start_date"];
    
    $sharesIn = Db::table("transfers")
        ->where("to_user_id", $investorId)
        ->where("from_user_id", $managerId)
        ->where("confirmed", 1)
        ->where("transfer_type", "in")
        ->where("transfer_date", ">=", $startDate)
        ->sum("shares");
    
    $sharesOut = Db::table("transfers")
        ->where("to_user_id", $investorId)
        ->where("from_user_id", $managerId)
        ->where("confirmed", 1)
        ->where("transfer_type", "out")
        ->where("transfer_date", ">=", $startDate)
        ->sum("shares");
    
    $totalShares = floatval($sharesIn) - floatval($sharesOut);
    
    Db::table("profit_sharing")
        ->where("id", $ps["id"])
        ->update([
            "total_shares" => round($totalShares, 2)
        ]);
}
echo "✓ 更新了 " . count($profitSharings) . " 条分成关系\n\n";

echo "【步骤7】验证数据...\n";
echo "\n--- 净值数据统计 ---\n";
$stats = Db::query("
    SELECT user_id, COUNT(*) as count, MIN(net_value) as min_net, MAX(net_value) as max_net 
    FROM net_values 
    GROUP BY user_id
");

echo "+---------+-------+----------+------------+\n";
echo "| user_id | count | min_net  | max_net    |\n";
echo "+---------+-------+----------+------------+\n";
foreach ($stats as $row) {
    printf("| %7d | %5d | %8.6f | %10.6f |\n", $row["user_id"], $row["count"], $row["min_net"], $row["max_net"]);
}
echo "+---------+-------+----------+------------+\n";

echo "\n--- 转账记录统计 ---\n";
$transferStats = Db::query("
    SELECT from_user_id, COUNT(*) as count, SUM(amount) as total_amount 
    FROM transfers 
    WHERE confirmed = 1
    GROUP BY from_user_id
");

echo "+--------------+-------+--------------+\n";
echo "| from_user_id | count | total_amount |\n";
echo "+--------------+-------+--------------+\n";
foreach ($transferStats as $row) {
    printf("| %12d | %5d | %12.2f |\n", $row["from_user_id"], $row["count"], $row["total_amount"]);
}
echo "+--------------+-------+--------------+\n";

echo "\n--- 资产记录统计 ---\n";
$assetStats = Db::query("
    SELECT user_id, COUNT(*) as count, SUM(total_asset) as total 
    FROM daily_assets 
    GROUP BY user_id
");

echo "+---------+-------+--------------+\n";
echo "| user_id | count | total_asset  |\n";
echo "+---------+-------+--------------+\n";
foreach ($assetStats as $row) {
    printf("| %7d | %5d | %12.2f |\n", $row["user_id"], $row["count"], $row["total"]);
}
echo "+---------+-------+--------------+\n";
echo "\n";
'

echo "========================================"
echo "全站数据重新计算完成！"
echo "完成时间: $(date '+%Y-%m-%d %H:%M:%S')"
echo "========================================"
