<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

try {
    echo "开始测试...\n";
    
    // 测试1: 数据库连接
    echo "1. 测试数据库连接...\n";
    Db::query('SELECT 1');
    echo "   ✓ 数据库连接成功\n";
    
    // 测试2: qr_login_sessions表
    echo "2. 测试qr_login_sessions表...\n";
    $count = Db::table('qr_login_sessions')->count();
    echo "   ✓ 表存在，当前记录数: {$count}\n";
    
    // 测试3: 生成session_id
    echo "3. 测试生成session_id...\n";
    $sessionId = bin2hex(random_bytes(32));
    echo "   ✓ 生成session_id: {$sessionId}\n";
    
    // 测试4: 插入数据库
    echo "4. 测试插入数据库...\n";
    Db::table('qr_login_sessions')->insert([
        'session_id' => $sessionId,
        'status' => 'pending',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s')
    ]);
    echo "   ✓ 插入成功\n";
    
    // 测试5: jsonResponse函数
    echo "5. 测试jsonResponse函数...\n";
    if (function_exists('jsonResponse')) {
        echo "   ✓ jsonResponse函数存在\n";
    } else {
        echo "   ✗ jsonResponse函数不存在\n";
    }
    
    // 测试6: logOperation函数
    echo "6. 测试logOperation函数...\n";
    if (function_exists('logOperation')) {
        echo "   ✓ logOperation函数存在\n";
    } else {
        echo "   ✗ logOperation函数不存在\n";
    }
    
    echo "\n所有测试完成！\n";
    
} catch (\Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
    echo "文件: " . $e->getFile() . ":" . $e->getLine() . "\n";
    echo "堆栈跟踪:\n" . $e->getTraceAsString() . "\n";
}
