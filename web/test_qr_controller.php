<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "测试QrLogin控制器...\n";

// 模拟调用generate方法
try {
    // 直接测试generate逻辑
    $sessionId = bin2hex(random_bytes(32));
    echo "生成的session_id: " . $sessionId . "\n";
    
    $result = Db::table('qr_login_sessions')->insert([
        'session_id' => $sessionId,
        'status' => 'pending',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s')
    ]);
    
    echo "数据库插入成功！\n";
    
    // 构建响应
    $response = [
        'code' => 200,
        'message' => '生成成功',
        'data' => [
            'session_id' => $sessionId,
            'qr_content' => 'qr-login:' . $sessionId
        ]
    ];
    
    echo "响应数据:\n";
    echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    
} catch (\Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
    echo "堆栈跟踪:\n" . $e->getTraceAsString() . "\n";
}
