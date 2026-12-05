<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

// 测试数据库连接
try {
    $test = Db::query('SELECT 1');
    echo "数据库连接成功\n";
} catch (\Exception $e) {
    echo "数据库连接失败: " . $e->getMessage() . "\n";
    exit(1);
}

// 测试qr_login_sessions表
try {
    $count = Db::table('qr_login_sessions')->count();
    echo "qr_login_sessions表存在，当前记录数: {$count}\n";
} catch (\Exception $e) {
    echo "qr_login_sessions表不存在: " . $e->getMessage() . "\n";
    exit(1);
}

// 测试生成会话
try {
    $sessionId = bin2hex(random_bytes(32));
    
    Db::table('qr_login_sessions')->insert([
        'session_id' => $sessionId,
        'status' => 'pending',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s')
    ]);
    
    echo "成功生成会话: {$sessionId}\n";
    
    // 测试查询
    $session = Db::table('qr_login_sessions')
        ->where('session_id', $sessionId)
        ->find();
    
    if ($session) {
        echo "成功查询会话，状态: {$session['status']}\n";
    }
    
} catch (\Exception $e) {
    echo "生成会话失败: " . $e->getMessage() . "\n";
    echo "堆栈跟踪:\n" . $e->getTraceAsString() . "\n";
}
