<?php
// 数据库迁移脚本 - 添加mute字段
header('Content-Type: text/html; charset=utf-8');

$db_host = 'localhost';
$db_name = '888_zmvip_cn';
$db_user = '888_zmvip_cn';
$db_pass = 'YOUR_DB_PASSWORD';

try {
    $pdo = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // 检查字段是否已存在
    $checkSql = "SHOW COLUMNS FROM user_friends LIKE 'mute'";
    $stmt = $pdo->query($checkSql);
    $exists = $stmt->rowCount() > 0;
    
    if ($exists) {
        echo "字段 'mute' 已存在，无需添加。";
    } else {
        // 添加mute字段
        $sql = "ALTER TABLE user_friends ADD COLUMN mute TINYINT(1) DEFAULT 0 COMMENT '是否免打扰：0-否，1-是' AFTER status";
        $pdo->exec($sql);
        echo "成功添加 'mute' 字段到 user_friends 表。";
    }
} catch (PDOException $e) {
    echo "数据库操作失败: " . $e->getMessage();
}
