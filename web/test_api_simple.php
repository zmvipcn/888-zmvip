<?php
// 简单的API测试
require __DIR__ . '/vendor/autoload.php';

// 模拟ThinkPHP环境
$app = new think\App();
$app->initialize();

// 直接测试Api控制器
use app\controller\Api;

echo "=== 测试API控制器 ===\n";

// 测试1: 检查Api类是否存在
if (class_exists('app\controller\Api')) {
    echo "✓ Api类存在\n";
} else {
    echo "✗ Api类不存在\n";
    exit(1);
}

// 测试2: 检查login方法
$api = new Api($app);
if (method_exists($api, 'login')) {
    echo "✓ login方法存在\n";
} else {
    echo "✗ login方法不存在\n";
    exit(1);
}

echo "\n=== 测试完成 ===\n";
