<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 创建测试用户 ===\n\n";

$username = '1001';
$password = 'YOUR_PASSWORD';
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

echo "检查用户是否已存在...\n";
$existingUser = Db::name('users')->where('username', $username)->find();

if ($existingUser) {
    echo "用户已存在，更新密码...\n";
    Db::name('users')->where('id', $existingUser['id'])->update([
        'password' => $hashedPassword,
        'updated_at' => date('Y-m-d H:i:s')
    ]);
    echo "密码已更新为: {$password}\n";
} else {
    echo "创建新用户...\n";
    $userId = Db::name('users')->insertGetId([
        'username' => $username,
        'password' => $hashedPassword,
        'second_password' => '',
        'real_name' => '测试用户',
        'phone' => '13800138000',
        'email' => 'test@example.com',
        'role' => 'user',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s')
    ]);
    echo "用户创建成功，ID: {$userId}\n";
    echo "账号: {$username}\n";
    echo "密码: {$password}\n";
}

echo "\n=== 完成 ===\n";
