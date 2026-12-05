<?php
// 添加A0产品并设置不可禁用

$db_config = [
    'host' => 'localhost',
    'dbname' => '888_zmvip_cn',
    'username' => '888_zmvip_cn',
    'password' => 'YOUR_DB_PASSWORD',
    'charset' => 'utf8mb4'
];

try {
    $dsn = "mysql:host={$db_config['host']};dbname={$db_config['dbname']};charset={$db_config['charset']}";
    $pdo = new PDO($dsn, $db_config['username'], $db_config['password']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "=== 添加A0产品脚本 ===\n\n";

    // 第1步：检查并添加 can_disable 字段
    echo "【第1步】检查/添加 can_disable 字段...\n";
    
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM products LIKE 'can_disable'");
        if ($stmt->rowCount() == 0) {
            $pdo->exec("ALTER TABLE products ADD COLUMN `can_disable` tinyint(1) NOT NULL DEFAULT 1 COMMENT '是否允许用户禁用:1-允许,0-不允许' AFTER `status`");
            echo "✓ 已添加 can_disable 字段\n";
        } else {
            echo "- can_disable 字段已存在\n";
        }
    } catch (Exception $e) {
        echo "⚠ 检查/添加字段时出错: " . $e->getMessage() . "\n";
    }

    // 第2步：检查是否已存在A0产品
    echo "\n【第2步】检查A0产品是否存在...\n";
    
    $stmt = $pdo->query("SELECT id, name, product_type, status, can_disable FROM products WHERE name = 'A0' AND product_type = 'A'");
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($existing) {
        echo "A0产品已存在:\n";
        echo "  ID: {$existing['id']}\n";
        echo "  名称: {$existing['name']}\n";
        echo "  类型: {$existing['product_type']}\n";
        echo "  状态: {$existing['status']}\n";
        echo "  可禁用: {$existing['can_disable']}\n";
        
        // 更新can_disable为0（不可禁用）
        if ($existing['can_disable'] != 0) {
            $pdo->exec("UPDATE products SET can_disable = 0 WHERE id = {$existing['id']}");
            echo "\n✓ 已更新A0产品的 can_disable 为 0（不可禁用）\n";
        } else {
            echo "\n- A0产品已设置为不可禁用\n";
        }
    } else {
        // 插入新的A0产品
        echo "A0产品不存在，正在插入...\n";
        
        // 获取当前最大的sort_order
        $stmt = $pdo->query("SELECT MAX(sort_order) as max_sort FROM products WHERE product_type = 'A'");
        $maxSort = $stmt->fetchColumn();
        $newSort = intval($maxSort) + 1;
        
        $pdo->exec("INSERT INTO products (product_type, name, dividend_method, dividend_ratio, fee_rate, status, can_disable, remark, sort_order, created_at, updated_at) 
                    VALUES ('A', 'A0', '共享盈亏', 50.00, 0.00, 1, 0, '', {$newSort}, NOW(), NOW())");
        
        $newId = $pdo->lastInsertId();
        echo "✓ 已成功插入A0产品\n";
        echo "  新产品ID: {$newId}\n";
        echo "  排序: {$newSort}\n";
        echo "  可禁用: 0 (不可禁用)\n";
    }

    // 第3步：验证结果
    echo "\n【第3步】验证结果\n\n";
    
    echo "--- 所有A类产品 ---\n";
    $stmt = $pdo->query("SELECT id, name, status, can_disable, sort_order FROM products WHERE product_type = 'A' ORDER BY sort_order ASC, id ASC");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $disableStatus = $row['can_disable'] == 0 ? '不可禁用' : '可禁用';
        echo "ID:{$row['id']} 名称:{$row['name']} 状态:{$row['status']} {$disableStatus} 排序:{$row['sort_order']}\n";
    }

    echo "\n=== 完成 ===\n";
    echo "时间: " . date('Y-m-d H:i:s') . "\n";

} catch (PDOException $e) {
    echo "数据库错误: " . $e->getMessage() . "\n";
} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
?>
