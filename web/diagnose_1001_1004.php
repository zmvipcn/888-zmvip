<?php
header('Content-Type: text/html; charset=utf-8');
echo "<h2>诊断：1004作为基金经理，1001作为投资者</h2>";

$config = include __DIR__ . '/config/database.php';
$dsn = "mysql:host={$config['connections']['mysql']['hostname']};dbname={$config['connections']['mysql']['database']};charset=utf8mb4";
$pdo = new PDO($dsn, $config['connections']['mysql']['username'], $config['connections']['mysql']['password']);

echo "<h3>1. profit_sharing表中1004作为基金经理的关系</h3>";
$stmt = $pdo->query("SELECT * FROM profit_sharing WHERE manager_id=1004");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (empty($rows)) {
    echo "<p style='color:red'>❌ 没有找到1004作为基金经理的关系！</p>";
} else {
    echo "<table border='1'><tr><th>ID</th><th>manager_id</th><th>investor_id</th><th>status</th><th>start_date</th></tr>";
    foreach ($rows as $r) {
        echo "<tr><td>{$r['id']}</td><td>{$r['manager_id']}</td><td>{$r['investor_id']}</td><td>{$r['status']}</td><td>{$r['start_date']}</td></tr>";
    }
    echo "</table>";
}

echo "<h3>2. transfers表中涉及1001和1004的记录</h3>";
$stmt = $pdo->query("SELECT id, from_user_id, to_user_id, transfer_type, amount, shares, confirmed FROM transfers WHERE (from_user_id=1001 AND to_user_id=1004) OR (from_user_id=1004 AND to_user_id=1001) ORDER BY id DESC LIMIT 20");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (empty($rows)) {
    echo "<p style='color:red'>❌ 没有找到1001和1004之间的转账记录！</p>";
} else {
    echo "<table border='1'><tr><th>ID</th><th>from(发起)</th><th>to(接收)</th><th>类型</th><th>金额</th><th>份额</th><th>确认</th></tr>";
    foreach ($rows as $r) {
        $color = $r['from_user_id']==1001 ? 'green' : 'blue';
        echo "<tr style='color:$color'><td>{$r['id']}</td><td>{$r['from_user_id']}</td><td>{$r['to_user_id']}</td><td>{$r['transfer_type']}</td><td>{$r['amount']}</td><td>{$r['shares']}</td><td>{$r['confirmed']}</td></tr>";
    }
    echo "</table>";
    echo "<p style='color:green'>绿色=1001发起（投资者买入）</p>";
    echo "<p style='color:blue'>蓝色=1004发起（基金经理操作）</p>";
}

echo "<h3>3. 关键测试：如果查询 from=1001, to=1004 会返回多少条？</h3>";
$stmt = $pdo->query("SELECT COUNT(*) as cnt FROM transfers WHERE from_user_id=1001 AND to_user_id=1004 AND confirmed=1");
$r = $stmt->fetch(PDO::FETCH_ASSOC);
echo "<p>from_user_id=1001, to_user_id=1004, confirmed=1 → <strong>{$r['cnt']} 条</strong></p>";

$stmt = $pdo->query("SELECT COUNT(*) as cnt FROM transfers WHERE from_user_id=1004 AND to_user_id=1001 AND confirmed=1");
$r = $stmt->fetch(PDO::FETCH_ASSOC);
echo "<p>from_user_id=1004, to_user_id=1001, confirmed=1 → <strong>{$r['cnt']} 条</strong></p>";

echo "<hr>";
echo "<p><strong>结论：</strong></p>";
echo "<ul>";
echo "<li>如果绿色记录数 > 0，说明数据是 from=投资者, to=基金经理</li>";
echo "<li>代码应该查：from_user_id=investorId, to_user_id=userId(基金经理)</li>";
echo "</ul>";
