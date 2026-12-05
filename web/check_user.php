<?php
require __DIR__ . '/vendor/autoload.php';
$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 查询1003账号信息 ===\n";
$user = Db::table('users')->where('id', 1003)->find();
if ($user) {
    echo "ID: " . $user['id'] . "\n";
    echo "用户名: " . $user['username'] . "\n";
    echo "真实姓名: " . $user['real_name'] . "\n";
    echo "二次密码(哈希值): " . $user['second_password'] . "\n";
} else {
    echo "未找到1003账号\n";
}
