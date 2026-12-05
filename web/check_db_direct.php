<?php
// 直接连接数据库查看数据
$host = 'localhost';
$dbname = '888_zmvip_cn';
$username = '888_zmvip_cn';
$password = 'YOUR_DB_PASSWORD';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "=== 数据库连接成功 ===\n\n";

    // 查看最近20条记录
    echo "=== 最近20条股票指数记录 ===\n";
    $stmt = $pdo->query("SELECT * FROM stock_indices ORDER BY index_date DESC LIMIT 20");
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($results as $row) {
        echo "日期: " . $row['index_date'] . "\n";
        echo "  上证指数: " . $row['shanghai_index'] . ", 涨跌幅: " . $row['shanghai_change'] . "%\n";
        echo "  深证成指: " . $row['shenzhen_index'] . ", 涨跌幅: " . $row['shenzhen_change'] . "%\n";
        echo "  创业板指: " . $row['chinext_index'] . ", 涨跌幅: " . $row['chinext_change'] . "%\n";

        $isHoliday = ($row['shanghai_change'] == 0 && $row['shenzhen_change'] == 0 && $row['chinext_change'] == 0);
        if ($isHoliday) {
            echo "  [休盘日]\n";
        }
        echo "--------------------------------------------\n";
    }

    echo "\n=== 查找休盘日记录 ===\n";
    $stmtHoliday = $pdo->query("SELECT * FROM stock_indices WHERE shanghai_change = 0 AND shenzhen_change = 0 AND chinext_change = 0 ORDER BY index_date DESC");
    $holidayResults = $stmtHoliday->fetchAll(PDO::FETCH_ASSOC);

    if (count($holidayResults) > 0) {
        echo "找到 " . count($holidayResults) . " 条休盘日记录:\n";
        foreach ($holidayResults as $row) {
            echo "  - " . $row['index_date'] . "\n";
        }

        // 询问是否删除
        echo "\n是否删除这些休盘日记录？(yes/no): ";
        $input = trim(fgets(STDIN));
        if (strtolower($input) === 'yes') {
            $deleteCount = $pdo->exec("DELETE FROM stock_indices WHERE shanghai_change = 0 AND shenzhen_change = 0 AND chinext_change = 0");
            echo "已删除 " . $deleteCount . " 条休盘日记录！\n";

            // 同时删除shanghai_index表中的休盘日记录
            $deleteShanghaiCount = $pdo->exec("DELETE FROM shanghai_index WHERE daily_change_rate = 0");
            echo "已从shanghai_index表删除 " . $deleteShanghaiCount . " 条休盘日记录！\n";
        }
    } else {
        echo "没有找到休盘日记录！\n";
    }

} catch (PDOException $e) {
    echo "数据库错误: " . $e->getMessage() . "\n";
}
