<?php
require __DIR__ . '/vendor/autoload.php';
$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 用户1001信息 ===\n";

$user = Db::table('users')->where('username', '1001')->find();
if ($user) {
    echo "ID: {$user['id']}\n";
    echo "用户名: {$user['username']}\n";
    echo "真实姓名: {$user['real_name']}\n";
    echo "密码哈希: {$user['password']}\n";
    echo "二次密码: " . (empty($user['second_password']) ? "未设置" : $user['second_password']) . "\n";
    echo "状态: {$user['status']}\n";
    echo "角色: {$user['role']}\n";
    
    // 测试密码验证
    $testPassword = 'YOUR_PASSWORD';
    $passwordCorrect = password_verify($testPassword, $user['password']);
    echo "\n密码验证('$testPassword'): " . ($passwordCorrect ? "成功" : "失败") . "\n";
} else {
    echo "用户1001不存在\n";
}
