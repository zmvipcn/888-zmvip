<?php
// 简单的数据库测试脚本
$host = 'localhost';
$dbname = '888_zmvip_cn';
$username = '888_zmvip_cn';
$password = 'YOUR_DB_PASSWORD';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "数据库连接成功！\n\n";
    
    // 查询用户1001
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute(['1001']);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        echo "=== 用户1001信息 ===\n";
        echo "ID: {$user['id']}\n";
        echo "用户名: {$user['username']}\n";
        echo "真实姓名: {$user['real_name']}\n";
        echo "状态: {$user['status']}\n";
        echo "角色: {$user['role']}\n";
        echo "密码哈希长度: " . strlen($user['password']) . "\n";
        echo "二次密码: " . (empty($user['second_password']) ? "未设置" : "已设置") . "\n";
        if (!empty($user['second_password'])) {
            echo "二次密码值: {$user['second_password']}\n";
        }
        
        // 测试密码
        $testPassword = 'YOUR_PASSWORD';
        $passwordCorrect = password_verify($testPassword, $user['password']);
        echo "\n密码 '{$testPassword}' 验证结果: " . ($passwordCorrect ? "正确" : "错误") . "\n";
    } else {
        echo "用户1001不存在！\n";
    }
    
    // 查询所有用户
    echo "\n=== 所有用户列表 ===\n";
    $stmt = $pdo->query("SELECT id, username, real_name, status, role FROM users");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "ID: {$row['id']}, 用户名: {$row['username']}, 姓名: {$row['real_name']}, 状态: {$row['status']}, 角色: {$row['role']}\n";
    }
    
} catch (PDOException $e) {
    echo "数据库错误: " . $e->getMessage() . "\n";
}
