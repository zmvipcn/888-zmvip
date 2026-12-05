<?php
// 数据库连接
$host = '127.0.0.1';
$dbname = '888_zmvip_cn';
$username = '888_zmvip_cn';
$password = 'YOUR_DB_PASSWORD';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "=== 数据库连接成功 ===\n\n";
    
    // 查询1002账号的投资记录
    echo "=== 1002 账号的投资记录（作为投资人） ===\n";
    $stmt = $pdo->prepare("SELECT * FROM transfers WHERE to_user_id = 1002 AND from_user_id <> 1002 AND confirmed = 1 ORDER BY transfer_date DESC");
    $stmt->execute();
    $results1002 = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "数量: " . count($results1002) . "\n";
    foreach ($results1002 as $row) {
        echo "ID: {$row['id']}, from_user_id: {$row['from_user_id']}, to_user_id: {$row['to_user_id']}, transfer_type: {$row['transfer_type']}, amount: {$row['amount']}, confirmed: {$row['confirmed']}\n";
    }
    echo "\n";
    
    // 查询1004账号的投资记录
    echo "=== 1004 账号的投资记录（作为投资人） ===\n";
    $stmt = $pdo->prepare("SELECT * FROM transfers WHERE to_user_id = 1004 AND from_user_id <> 1004 AND confirmed = 1 ORDER BY transfer_date DESC");
    $stmt->execute();
    $results1004 = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "数量: " . count($results1004) . "\n";
    foreach ($results1004 as $row) {
        echo "ID: {$row['id']}, from_user_id: {$row['from_user_id']}, to_user_id: {$row['to_user_id']}, transfer_type: {$row['transfer_type']}, amount: {$row['amount']}, confirmed: {$row['confirmed']}\n";
    }
    echo "\n";
    
    // 查询1002账号作为基金经理的记录
    echo "=== 1002 账号的投资人记录（作为基金经理） ===\n";
    $stmt = $pdo->prepare("SELECT * FROM transfers WHERE from_user_id = 1002 AND to_user_id <> 1002 AND confirmed = 1 ORDER BY transfer_date DESC");
    $stmt->execute();
    $results1002_manager = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "数量: " . count($results1002_manager) . "\n";
    foreach ($results1002_manager as $row) {
        echo "ID: {$row['id']}, from_user_id: {$row['from_user_id']}, to_user_id: {$row['to_user_id']}, transfer_type: {$row['transfer_type']}, amount: {$row['amount']}, confirmed: {$row['confirmed']}\n";
    }
    echo "\n";
    
    // 查询1002账号的managerIds
    echo "=== 1002 账号的基金经理列表（按from_user_id分组） ===\n";
    $stmt = $pdo->prepare("SELECT DISTINCT from_user_id FROM transfers WHERE to_user_id = 1002 AND from_user_id <> 1002 AND confirmed = 1");
    $stmt->execute();
    $managerIds1002 = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "managerIds: " . implode(', ', $managerIds1002) . "\n";
    echo "数量: " . count($managerIds1002) . "\n";
    echo "\n";
    
    // 查询1004账号的managerIds
    echo "=== 1004 账号的基金经理列表（按from_user_id分组） ===\n";
    $stmt = $pdo->prepare("SELECT DISTINCT from_user_id FROM transfers WHERE to_user_id = 1004 AND from_user_id <> 1004 AND confirmed = 1");
    $stmt->execute();
    $managerIds1004 = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "managerIds: " . implode(', ', $managerIds1004) . "\n";
    echo "数量: " . count($managerIds1004) . "\n";
    echo "\n";
    
} catch (PDOException $e) {
    echo "数据库错误: " . $e->getMessage() . "\n";
}
?>