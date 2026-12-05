<?php
/**
 * 纯SQL测试 - 验证正确的查询方向
 * 运行: php test_sql_direct.php
 */

$config = include __DIR__ . '/config/database.php';
$dsn = "mysql:host={$config['connections']['mysql']['hostname']};dbname={$config['connections']['mysql']['database']};charset=utf8mb4";
$pdo = new PDO($dsn, $config['connections']['mysql']['username'], $config['connections']['mysql']['password']);

echo "=== 测试：1004(基金经理) 查看 1001(投资者) 的数据 ===\n\n";

$userId = 1004;
$investorId = 1001;

// 1. 检查profit_sharing关系
echo "1. profit_sharing关系:\n";
$stmt = $pdo->query("SELECT * FROM profit_sharing WHERE manager_id=1004 AND investor_id=1001");
$rel = $stmt->fetch(PDO::FETCH_ASSOC);
if ($rel) {
    echo "   ✓ 找到关系: status={$rel['status']}, start_date={$rel['start_date']}, ratio={$rel['share_ratio']}\n";
    $startDate = $rel['start_date'];
} else {
    echo "   ❌ 没有关系！\n";
    exit;
}

// 2. 新查询方式 (from=investor, to=manager)
echo "\n2. 【新查询】from=$investorId, to=$userId:\n";
$stmt = $pdo->prepare("
    SELECT 
        SUM(CASE WHEN transfer_type='in' THEN amount ELSE 0 END) as amount_in,
        SUM(CASE WHEN transfer_type='in' THEN shares ELSE 0 END) as shares_in,
        SUM(CASE WHEN transfer_type='out' THEN amount ELSE 0 END) as amount_out,
        SUM(CASE WHEN transfer_type='out' THEN shares ELSE 0 END) as shares_out,
        COUNT(*) as total_records
    FROM transfers 
    WHERE from_user_id=? AND to_user_id=? AND confirmed=1 AND transfer_date>=?
");
$stmt->execute([$investorId, $userId, $startDate]);
$r = $stmt->fetch(PDO::FETCH_ASSOC);

echo "   amount_in: {$r['amount_in']}\n";
echo "   shares_in: {$r['shares_in']}\n";
echo "   amount_out: {$r['amount_out']}\n";
echo "   shares_out: {$r['shares_out']}\n";
echo "   总记录数: {$r['total_records']}\n";

if ($r['amount_in'] > 0 || $r['shares_in'] > 0) {
    echo "   ✅✅✅ 有数据！新查询是正确的！\n";
}

// 3. 旧查询方式 (from=manager, to=investor)
echo "\n3. 【旧查询】from=$userId, to=$investorId:\n";
$stmt = $pdo->prepare("
    SELECT 
        SUM(CASE WHEN transfer_type='in' THEN amount ELSE 0 END) as amount_in,
        SUM(CASE WHEN transfer_type='in' THEN shares ELSE 0 END) as shares_in,
        COUNT(*) as total_records
    FROM transfers 
    WHERE from_user_id=? AND to_user_id=? AND confirmed=1 AND transfer_date>=?
");
$stmt->execute([$userId, $investorId, $startDate]);
$r2 = $stmt->fetch(PDO::fetch_ASSOC);

echo "   amount_in: {$r2['amount_in']}\n";
echo "   shares_in: {$r2['shares_in']}\n";
echo "   总记录数: {$r2['total_records']}\n";

if ($r2['amount_in'] > 0) {
    echo "   ⚠️ 旧查询有数据 - 说明当前代码查错方向了！\n";
}

// 4. 显示实际记录
echo "\n4. 实际transfers记录(from=1001,to=1004):\n";
$stmt = $pdo->query("SELECT id, from_user_id, to_user_id, transfer_type, amount, shares, confirmed FROM transfers WHERE from_user_id=1001 AND to_user_id=1004 ORDER BY id DESC LIMIT 5");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "   ID{$row['id']}: from={$row['from_user_id']}→to={$row['to_user_id']} type={$row['transfer_type']} amount={$row['amount']} shares={$row['shares']} conf={$row['confirmed']}\n";
}

echo "\n=== 结论 ===\n";
if ($r['amount_in'] > 0 && $r2['amount_in'] == 0) {
    echo "✅ 必须使用【新查询】：from_user_id=investorId, to_user_id=userId\n";
    echo "这是导致数据显示为0的根本原因！\n";
} elseif ($r['amount_in'] == 0 && $r2['amount_in'] > 0) {
    echo "⚠️ 应该使用【旧查询】：from_user_id=userId, to_user_id=investorId\n";
} else {
    echo "? 两种查询都没有数据或都有数据，需要进一步分析\n";
}
