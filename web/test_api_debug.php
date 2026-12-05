<?php
// 测试脚本：验证所有API返回的数据
require __DIR__ . '/../vendor/autoload.php';

$dbConfig = include __DIR__ . '/../config/database.php';

$dsn = "mysql:host={$dbConfig['connections']['mysql']['hostname']};dbname={$dbConfig['connections']['mysql']['database']};charset=utf8mb4";
$pdo = new PDO($dsn, $dbConfig['connections']['mysql']['username'], $dbConfig['connections']['mysql']['password']);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// 测试用户1001（管理员）
$userId = 1001;

echo "=== 测试用户 ID: {$userId} ===\n\n";

// 1. 测试"投资记录"数据源 (profit_sharing)
echo "--- 1. 投资记录 (profit_sharing表, manager_id={$userId}, status='active') ---\n";
$stmt = $pdo->query("SELECT ps.id, ps.investor_id, u.username, u.real_name, ps.status, ps.start_date, ps.share_ratio FROM profit_sharing ps LEFT JOIN users u ON ps.investor_id = u.id WHERE ps.manager_id = {$userId} AND ps.status = 'active' ORDER BY ps.created_at DESC");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "记录数: " . count($rows) . "\n";
foreach ($rows as $r) {
    echo "  投资人ID={$r['investor_id']} 姓名={$r['real_name']}({$r['username']}) status={$r['status']} 开始日期={$r['start_date']} 分成比例={$r['share_ratio']}%\n";
}

echo "\n--- 2. 我发起的资金记录 (transfers表, from_user_id={$userId}, confirmed=1) ---\n";
$stmt = $pdo->query("SELECT t.id, t.to_user_id, u.real_name as to_name, t.transfer_type, t.amount, t.transfer_date, t.confirmed FROM transfers t LEFT JOIN users u ON t.to_user_id = u.id WHERE t.from_user_id = {$userId} AND t.confirmed = 1 ORDER BY t.transfer_date DESC, t.id DESC LIMIT 20");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "总记录数: ";
$countStmt = $pdo->query("SELECT COUNT(*) as cnt FROM transfers WHERE from_user_id = {$userId} AND confirmed = 1");
echo $countStmt->fetch(PDO::FETCH_ASSOC)['cnt'] . "\n";
echo "前20条:\n";
foreach ($rows as $r) {
    echo "  ID={$r['id']} 接收人={$r['to_name']}({$r['to_user_id']}) 类型={$r['transfer_type']} 金额={$r['amount']} 日期={$r['transfer_date']}\n";
}

echo "\n--- 3. 首页-基金对外投资 (transfers表, to_user_id={$userId}, from_user_id<>{$userId}) ---\n";
$stmt = $pdo->query("SELECT DISTINCT t.from_user_id as manager_id, u.username, u.real_name FROM transfers t LEFT JOIN users u ON t.from_user_id = u.id WHERE t.to_user_id = {$userId} AND t.from_user_id <> {$userId} AND t.confirmed = 1 GROUP BY t.from_user_id");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "基金经理数量: " . count($rows) . "\n";
foreach ($rows as $r) {
    echo "  经理ID={$r['manager_id']} 姓名={$r['real_name']}({$r['username']})\n";

    // 检查该经理的profit_sharing关系
    $ps = $pdo->query("SELECT * FROM profit_sharing WHERE manager_id = {$r['manager_id']} AND investor_id = {$userId}")->fetch(PDO::FETCH_ASSOC);
    if ($ps) {
        echo "    → profit_sharing: status={$ps['status']}, start_date={$ps['start_date']}, share_ratio={$ps['share_ratio']}%\n";
    } else {
        echo "    → 无profit_sharing记录!\n";
    }
}

echo "\n--- 4. 我的投资人 (profit_sharing表, manager_id={$userId}, 全部status) ---\n";
$stmt = $pdo->query("SELECT ps.id, ps.investor_id, u.username, u.real_name, ps.status FROM profit_sharing ps LEFT JOIN users u ON ps.investor_id = u.id WHERE ps.manager_id = {$userId} ORDER BY ps.created_at DESC");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "全部记录数: " . count($rows) . "\n";
foreach ($rows as $r) {
    $mark = ($r['status'] === 'active') ? '✓' : '✗';
    echo "  [{$mark}] 投资人ID={$r['investor_id']} 姓名={$r['real_name']} status={$r['status']}\n";
}
$activeOnly = array_filter($rows, fn($r) => $r['status'] === 'active');
echo "其中 active 状态: " . count($activeOnly) . "\n";

echo "\n=== 完成 ===\n";
