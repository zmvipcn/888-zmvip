<?php
// 临时诊断脚本 - 查看transfers表实际数据
header('Content-Type: text/html; charset=utf-8');

$config = include __DIR__ . '/config/database.php';
$dsn = "mysql:host={$config['connections']['mysql']['hostname']};dbname={$config['connections']['mysql']['database']};charset=utf8mb4";
$pdo = new PDO($dsn, $config['connections']['mysql']['username'], $config['connections']['mysql']['password']);

echo "<h2>transfers表最近20条记录</h2>";
echo "<table border='1' cellpadding='5' style='border-collapse:collapse'>";
echo "<tr><th>ID</th><th>from_user_id(发起方)</th><th>to_user_id(接收方)</th><th>类型</th><th>金额</th><th>份额</th><th>日期</th><th>确认</th></tr>";

$stmt = $pdo->query("SELECT id, from_user_id, to_user_id, transfer_type, amount, shares, transfer_date, confirmed FROM transfers ORDER BY id DESC LIMIT 20");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "<tr>";
    echo "<td>{$row['id']}</td>";
    echo "<td>{$row['from_user_id']}</td>";
    echo "<td>{$row['to_user_id']}</td>";
    echo "<td>{$row['transfer_type']}</td>";
    echo "<td>{$row['amount']}</td>";
    echo "<td>{$row['shares']}</td>";
    echo "<td>{$row['transfer_date']}</td>";
    echo "<td>{$row['confirmed']}</td>";
    echo "</tr>";
}
echo "</table>";

echo "<h2>profit_sharing表所有活跃关系</h2>";
echo "<table border='1' cellpadding='5' style='border-collapse:collapse'>";
echo "<tr><th>ID</th><th>manager_id(基金经理)</th><th>investor_id(投资人)</th><th>状态</th><th>开始日期</th></tr>";

$stmt = $pdo->query("SELECT id, manager_id, investor_id, status, start_date FROM profit_sharing ORDER BY id DESC");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "<tr>";
    echo "<td>{$row['id']}</td>";
    echo "<td>{$row['manager_id']}</td>";
    echo "<td>{$row['investor_id']}</td>";
    echo "<td>{$row['status']}</td>";
    echo "<td>{$row['start_date']}</td>";
    echo "</tr>";
}
echo "</table>";

echo "<h2>关键分析：如果1004是基金经理，1001是投资者</h2>";
echo "<p>场景：1001买入1004的基金</p>";
echo "<ul>";
echo "<li>应该存储为：from_user_id=1001(投资者发起), to_user_id=1004(基金经理接收)</li>";
echo "<li>1004的资金管理页面应查：to_user_id=1004（找所有向1001投资的）</li>";
echo "<li>或者应该查：from_user_id=1004（找1004作为发起方的）？</li>";
echo "</ul>";

$stmt = $pdo->query("SELECT COUNT(*) as cnt FROM transfers WHERE from_user_id=1001 AND to_user_id=1004");
$row = $stmt->fetch(PDO::FETCH_ASSOC);
echo "<p><strong>from_user_id=1001, to_user_id=1004 的记录数：</strong>{$row['cnt']}</p>";

$stmt = $pdo->query("SELECT COUNT(*) as cnt FROM transfers WHERE from_user_id=1004 AND to_user_id=1001");
$row = $stmt->fetch(PDO::FETCH_ASSOC);
echo "<p><strong>from_user_id=1004, to_user_id=1001 的记录数：</strong>{$row['cnt']}</p>";

echo "<hr>";
echo "<p>请将此结果截图给我看，我来判断正确的查询方向！</p>";
