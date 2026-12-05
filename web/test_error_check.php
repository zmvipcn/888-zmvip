<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

error_reporting(E_ALL);
ini_set('display_errors', 1);

use think\facade\Db;

echo "=== 检查文件完整性 ===\n";

$filesToCheck = [
    'app/controller/Transfers.php',
    'app/controller/Api.php',
    'app/controller/PersonalInvest.php',
    'app/common.php'
];

foreach ($filesToCheck as $file) {
    if (file_exists($file)) {
        echo "✓ $file 存在\n";
    } else {
        echo "✗ $file 不存在\n";
    }
}

echo "\n=== 检查数据库连接 ===\n";
try {
    $user = Db::table('users')->where('id', 1001)->find();
    echo "✓ 数据库连接正常，用户1001找到\n";
} catch (\Exception $e) {
    echo "✗ 数据库错误: " . $e->getMessage() . "\n";
}

echo "\n=== 检查Transfers表数据 ===\n";
try {
    $transfers = Db::table('transfers')->limit(5)->select()->toArray();
    echo "✓ 找到 " . count($transfers) . " 条transfer记录\n";
    foreach ($transfers as $t) {
        echo "  - ID {$t['id']}: from={$t['from_user_id']}, to={$t['to_user_id']}, type={$t['transfer_type']}, confirmed={$t['confirmed']}\n";
    }
} catch (\Exception $e) {
    echo "✗ 查询错误: " . $e->getMessage() . "\n";
}

echo "\n=== 完成 ===\n";
