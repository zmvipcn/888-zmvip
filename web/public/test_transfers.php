<?php
// 简单的测试脚本 - 检查Transfers.php是否可以正常加载
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "=== 测试Transfers.php ===\n\n";

try {
    // 尝试包含Transfers.php文件
    $file = __DIR__ . '/app/controller/Transfers.php';
    
    if (!file_exists($file)) {
        die("文件不存在: $file\n");
    }
    
    echo "文件大小: " . filesize($file) . " bytes\n";
    echo "文件行数: " . count(file($file)) . "\n\n";
    
    // 检查语法
    $output = shell_exec("php -l \"$file\" 2>&1");
    echo "语法检查:\n$output\n";
    
    // 检查关键方法是否存在
    $content = file_get_contents($file);
    
    $methods = ['index', 'getUserProducts', 'handleConfirmTransfer'];
    foreach ($methods as $method) {
        if (strpos($content, "function $method") !== false) {
            echo "✓ 方法 $method() 存在\n";
        } else {
            echo "✗ 方法 $method() 不存在\n";
        }
    }
    
    // 检查关键代码片段
    $checks = [
        'can_disable' => 'can_disable字段检查',
        'defaultEnabledProducts' => '默认启用产品定义',
        'toggle_product_status' => '产品状态切换逻辑'
    ];
    
    echo "\n=== 关键功能检查 ===\n";
    foreach ($checks as $keyword => $desc) {
        if (strpos($content, $keyword) !== false) {
            echo "✓ $desc: 存在\n";
        } else {
            echo "✗ $desc: 不存在\n";
        }
    }
    
    echo "\n=== 完成 ===\n";
    
} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
?>
