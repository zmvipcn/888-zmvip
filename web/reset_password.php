<?php
require __DIR__ . '/vendor/autoload.php';
$app = new think\App();
$app->initialize();

use think\facade\Db;

$userId = 1003;
$newPassword = 'YOUR_PASSWORD';
$hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

echo "=== 重置1003账号二次密码 ===\n";
echo "新密码: $newPassword\n";
echo "哈希值: $hashedPassword\n";

$affected = Db::table('users')
    ->where('id', $userId)
    ->update(['second_password' => $hashedPassword]);

echo "更新记录数: $affected\n";

$user = Db::table('users')->where('id', $userId)->find();
echo "\n=== 验证密码 ===\n";
$verify = password_verify($newPassword, $user['second_password']);
echo "验证结果: " . ($verify ? "成功" : "失败") . "\n";
