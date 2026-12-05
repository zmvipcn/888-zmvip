<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "测试qr_login_sessions表...\n";

try {
    // 检查表是否存在
    $tables = Db::query("SHOW TABLES LIKE 'qr_login_sessions'");
    if (empty($tables)) {
        echo "表不存在！\n";
    } else {
        echo "表存在！\n";
        
        // 测试插入数据
        $sessionId = bin2hex(random_bytes(32));
        echo "生成的session_id: " . $sessionId . "\n";
        
        $result = Db::table('qr_login_sessions')->insert([
            'session_id' => $sessionId,
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ]);
        
        echo "插入结果: " . var_export($result, true) . "\n";
        
        // 测试查询
        $record = Db::table('qr_login_sessions')->where('session_id', $sessionId)->find();
        echo "查询结果: " . var_export($record, true) . "\n";
    }
} catch (\Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
    echo "堆栈跟踪:\n" . $e->getTraceAsString() . "\n";
}
