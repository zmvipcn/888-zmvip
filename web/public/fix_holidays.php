<?php
// 可以通过浏览器访问的休盘日数据修复页面
$host = 'localhost';
$dbname = '888_zmvip_cn';
$username = '888_zmvip_cn';
$password = 'YOUR_DB_PASSWORD';

echo "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <title>修复休盘日数据</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; padding: 20px; }
        .container { max-width: 800px; margin: 0 auto; }
        h1 { color: #333; }
        .success { color: green; padding: 10px; background: #d4edda; border-radius: 5px; }
        .error { color: red; padding: 10px; background: #f8d7da; border-radius: 5px; }
        .info { color: #0066cc; padding: 10px; background: #d1ecf1; border-radius: 5px; }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        .holiday { background-color: #fff3cd; }
        button { padding: 10px 20px; font-size: 16px; cursor: pointer; }
        .btn-danger { background-color: #dc3545; color: white; border: none; border-radius: 5px; }
        .btn-danger:hover { background-color: #c82333; }
    </style>
</head>
<body>
    <div class='container'>
        <h1>休盘日数据修复工具</h1>";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 处理删除请求
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_holidays') {
        echo "<div class='info'>正在删除休盘日数据...</div>";

        // 删除stock_indices表中的休盘日记录
        $deleteCount = $pdo->exec("DELETE FROM stock_indices WHERE ABS(shanghai_change) <= 0.0001 AND ABS(shenzhen_change) <= 0.0001 AND ABS(chinext_change) <= 0.0001");

        // 删除shanghai_index表中的休盘日记录
        $deleteShanghaiCount = $pdo->exec("DELETE FROM shanghai_index WHERE ABS(daily_change_rate) <= 0.0001");

        echo "<div class='success'>删除完成！</div>";
        echo "<p>已从 stock_indices 表删除: " . $deleteCount . " 条记录</p>";
        echo "<p>已从 shanghai_index 表删除: " . $deleteShanghaiCount . " 条记录</p>";
        echo "<p><a href='fix_holidays.php'>点击刷新查看最新数据</a></p>";
    } else {
        // 显示数据
        echo "<h2>最近30条股票指数记录</h2>";

        $stmt = $pdo->query("SELECT * FROM stock_indices ORDER BY index_date DESC LIMIT 30");
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (count($results) > 0) {
            echo "<table>";
            echo "<tr><th>日期</th><th>上证指数</th><th>上证涨跌幅</th><th>深证成指</th><th>深证涨跌幅</th><th>创业板指</th><th>创业板涨跌幅</th><th>状态</th></tr>";

            $holidayCount = 0;
            foreach ($results as $row) {
                $isHoliday = (abs($row['shanghai_change']) <= 0.0001 && abs($row['shenzhen_change']) <= 0.0001 && abs($row['chinext_change']) <= 0.0001);
                if ($isHoliday) $holidayCount++;

                echo "<tr" . ($isHoliday ? " class='holiday'" : "") . ">";
                echo "<td>" . htmlspecialchars($row['index_date']) . "</td>";
                echo "<td>" . htmlspecialchars($row['shanghai_index']) . "</td>";
                echo "<td>" . htmlspecialchars($row['shanghai_change']) . "%</td>";
                echo "<td>" . htmlspecialchars($row['shenzhen_index']) . "</td>";
                echo "<td>" . htmlspecialchars($row['shenzhen_change']) . "%</td>";
                echo "<td>" . htmlspecialchars($row['chinext_index']) . "</td>";
                echo "<td>" . htmlspecialchars($row['chinext_change']) . "%</td>";
                echo "<td>" . ($isHoliday ? "<strong>休盘日</strong>" : "正常") . "</td>";
                echo "</tr>";
            }
            echo "</table>";

            echo "<p>找到 " . $holidayCount . " 条休盘日记录（黄色高亮显示）</p>";

            if ($holidayCount > 0) {
                echo "<form method='POST' onsubmit='return confirm(\"确定要删除所有休盘日数据吗？\");'>";
                echo "<input type='hidden' name='action' value='delete_holidays'>";
                echo "<button type='submit' class='btn-danger'>删除所有休盘日数据</button>";
                echo "</form>";
            } else {
                echo "<div class='success'>没有找到休盘日数据！</div>";
            }
        } else {
            echo "<div class='info'>没有找到任何指数记录</div>";
        }
    }

} catch (PDOException $e) {
    echo "<div class='error'>数据库错误: " . htmlspecialchars($e->getMessage()) . "</div>";
}

echo "    </div>
</body>
</html>";
