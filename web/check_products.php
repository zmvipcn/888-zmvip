<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=888_zmvip_cn;charset=utf8mb4', '888_zmvip_cn', 'YOUR_DB_PASSWORD');

echo "=== 检查产品表数据 ===" . PHP_EOL;
$stmt = $pdo->query("SELECT * FROM products ORDER BY id");
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "总产品数: " . count($products) . PHP_EOL;
foreach ($products as $p) {
    echo "ID: {$p['id']}, 类型: {$p['product_type']}, 名称: {$p['name']}, 状态: {$p['status']}, 比例: {$p['dividend_ratio']}" . PHP_EOL;
}

echo PHP_EOL . "=== 检查用户产品表 ===" . PHP_EOL;
$stmt2 = $pdo->query("SELECT * FROM user_products");
$userProducts = $stmt2->fetchAll(PDO::FETCH_ASSOC);
foreach ($userProducts as $up) {
    echo "ID: {$up['id']}, 用户ID: {$up['user_id']}, 产品ID: {$up['product_id']}, 状态: {$up['status']}" . PHP_EOL;
}
?>