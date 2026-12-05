<?php
// 直接连接数据库删除休盘日数据
$host = 'localhost';
$dbname = '888_zmvip_cn';
$username = '888_zmvip_cn';
$password = 'YOUR_DB_PASSWORD';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "=== 开始删除休盘日数据 ===\n\n";

    // 先查找休盘日记录
    echo "=== 查找休盘日记录 ===\n";
    $stmtHoliday = $pdo->query("SELECT * FROM stock_indices WHERE ABS(shanghai_change) <= 0.0001 AND ABS(shenzhen_change) <= 0.0001 AND ABS(chinext_change) <= 0.0001 ORDER BY index_date DESC");
    $holidayResults = $stmtHoliday->fetchAll(PDO::FETCH_ASSOC);

    if (count($holidayResults) > 0) {
        echo "找到 " . count($holidayResults) . " 条休盘日记录:\n";
        foreach ($holidayResults as $row) {
            echo "  - " . $row['index_date'] . "\n";
        }

        // 删除stock_indices表中的休盘日记录
        echo "\n正在删除 stock_indices 表中的休盘日记录...\n";
        $deleteCount = $pdo->exec("DELETE FROM stock_indices WHERE ABS(shanghai_change) <= 0.0001 AND ABS(shenzhen_change) <= 0.0001 AND ABS(chinext_change) <= 0.0001");
        echo "已删除 " . $deleteCount . " 条休盘日记录！\n";

        // 同时删除shanghai_index表中的休盘日记录
        echo "\n正在删除 shanghai_index 表中的休盘日记录...\n";
        $deleteShanghaiCount = $pdo->exec("DELETE FROM shanghai_index WHERE ABS(daily_change_rate) <= 0.0001");
        echo "已从shanghai_index表删除 " . $deleteShanghaiCount . " 条休盘日记录！\n";

        echo "\n=== 休盘日数据删除完成！===\n";
    } else {
        echo "没有找到休盘日记录！\n";
    }

} catch (PDOException $e) {
    echo "数据库错误: " . $e->getMessage() . "\n";
}
