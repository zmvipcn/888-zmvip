<?php
/**
 * WebSocket服务器
 * 使用方法: 
 *   调试模式: php ws_server.php start
 *   守护进程: php ws_server.php start -d
 *   停止: php ws_server.php stop
 *   状态: php ws_server.php status
 */

// 定义应用目录
define('APP_PATH', __DIR__ . '/../app/');
define('ROOT_PATH', __DIR__ . '/../');

// 加载Composer自动加载
require __DIR__ . '/../vendor/autoload.php';

// 加载ThinkPHP框架基础
require __DIR__ . '/../vendor/topthink/framework/src/helper.php';

use Workerman\Worker;
use Workerman\Connection\TcpConnection;
use Workerman\Lib\Timer;
use think\facade\Db;
use think\facade\Cache;

// 创建WebSocket Worker，监听8282端口
$worker = new Worker('websocket://0.0.0.0:8282');
$worker->count = 1;
$worker->name = '888WebSocketServer';

// 加载WebSocketHelper
require __DIR__ . '/../app/WebSocketHelper.php';

// 设置进程标题（仅Linux支持）
if (extension_loaded('posix')) {
    $worker->onWorkerStart = function() use (&$userConnections) {
        cli_set_process_title('888_websocket_server');
        
        echo "==========================================\n";
        echo "  888 WebSocket服务器启动成功\n";
        echo "  监听端口: 8282\n";
        echo "  启动时间: " . date('Y-m-d H:i:s') . "\n";
        echo "==========================================\n";
        
        // 初始化日志目录
        $logDir = __DIR__ . '/../runtime/';
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }
        
        // 启动队列检查定时器（每100ms检查一次）
        Timer::add(0.1, function() use (&$userConnections) {
            processQueue($userConnections);
        });
        
        logMessage("WebSocket服务器启动");
    };
}

// 存储用户ID和连接的映射
$userConnections = [];
// 存储连接ID和用户ID的映射
$connectionUsers = [];

// 只在posix扩展不存在时设置workerStart
if (!extension_loaded('posix')) {
    $worker->onWorkerStart = function() use (&$userConnections) {
        echo "==========================================\n";
        echo "  888 WebSocket服务器启动成功\n";
        echo "  监听端口: 8282\n";
        echo "  启动时间: " . date('Y-m-d H:i:s') . "\n";
        echo "==========================================\n";
        
        // 初始化日志目录
        $logDir = __DIR__ . '/../runtime/';
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }
        
        // 启动队列检查定时器（每100ms检查一次）
        Timer::add(0.1, function() use (&$userConnections) {
            processQueue($userConnections);
        });
        
        logMessage("WebSocket服务器启动");
    };
}

/**
 * 处理消息队列
 */
function processQueue(&$userConnections) {
    try {
        $messages = \app\WebSocketHelper::getQueuedMessages(50);
        
        foreach ($messages as $msgData) {
            $userId = $msgData['user_id'] ?? 0;
            $message = $msgData['message'] ?? null;
            
            if ($userId && $message && isset($userConnections[$userId])) {
                $connection = $userConnections[$userId];
                sendMessage($connection, $message);
                logMessage("队列消息已推送: 用户 {$userId}");
            }
        }
    } catch (\Exception $e) {
        logMessage("队列处理异常: " . $e->getMessage());
    }
}

$worker->onConnect = function(TcpConnection $connection) {
    logMessage("新连接建立: {$connection->id}");
    $connection->onWebSocketConnect = function(TcpConnection $connection, $http_header) {
        logMessage("WebSocket握手成功: {$connection->id}");
    };
};

$worker->onMessage = function(TcpConnection $connection, $data) use (&$userConnections, &$connectionUsers) {
    logMessage("收到消息 [{$connection->id}]: {$data}");
    
    // 解析消息
    $message = json_decode($data, true);
    
    if (!$message || !isset($message['type'])) {
        sendError($connection, '无效的消息格式');
        return;
    }
    
    switch ($message['type']) {
        case 'auth':
            handleAuth($connection, $message, $userConnections, $connectionUsers);
            break;
            
        case 'ping':
            handlePing($connection);
            break;
            
        case 'send_message':
            handleSendMessage($connection, $message, $userConnections);
            break;
            
        default:
            sendError($connection, '未知的消息类型');
    }
};

$worker->onClose = function(TcpConnection $connection) use (&$userConnections, &$connectionUsers) {
    if (isset($connectionUsers[$connection->id])) {
        $userId = $connectionUsers[$connection->id];
        unset($userConnections[$userId]);
        unset($connectionUsers[$connection->id]);
        logMessage("用户 {$userId} 断开连接");
    } else {
        logMessage("连接 {$connection->id} 关闭");
    }
};

$worker->onError = function(TcpConnection $connection, $code, $msg) {
    logMessage("连接错误 [{$connection->id}]: code={$code}, msg={$msg}");
};

/**
 * 处理认证
 */
function handleAuth(TcpConnection $connection, $message, &$userConnections, &$connectionUsers) {
    $token = $message['token'] ?? '';
    
    if (empty($token)) {
        sendError($connection, 'Token不能为空');
        return;
    }
    
    $userId = verifyToken($token);
    
    if ($userId) {
        // 检查是否已有连接，有则断开旧连接
        if (isset($userConnections[$userId])) {
            $oldConnection = $userConnections[$userId];
            if ($oldConnection->id !== $connection->id) {
                $oldConnection->close();
                logMessage("用户 {$userId} 旧连接已断开");
            }
        }
        
        $userConnections[$userId] = $connection;
        $connectionUsers[$connection->id] = $userId;
        $connection->userId = $userId;
        
        logMessage("用户 {$userId} 认证成功");
        
        // 发送认证成功消息
        sendMessage($connection, [
            'type' => 'auth_success',
            'data' => [
                'user_id' => $userId,
                'timestamp' => time()
            ]
        ]);
    } else {
        logMessage("用户认证失败: token={$token}");
        sendError($connection, '认证失败');
        $connection->close();
    }
}

/**
 * 处理心跳
 */
function handlePing(TcpConnection $connection) {
    sendMessage($connection, [
        'type' => 'pong',
        'timestamp' => time()
    ]);
}

/**
 * 处理发送消息（用于测试，实际通过API发送）
 */
function handleSendMessage(TcpConnection $connection, $message, $userConnections) {
    if (!isset($connection->userId)) {
        sendError($connection, '请先认证');
        return;
    }
    
    $toUserId = $message['to_user_id'] ?? 0;
    $content = $message['content'] ?? '';
    
    if ($toUserId <= 0 || empty($content)) {
        sendError($connection, '参数错误');
        return;
    }
    
    // 推送消息给目标用户
    if (isset($userConnections[$toUserId])) {
        sendMessage($userConnections[$toUserId], [
            'type' => 'new_message',
            'data' => [
                'friend_id' => $connection->userId,
                'message' => [
                    'from_user_id' => $connection->userId,
                    'to_user_id' => $toUserId,
                    'content' => $content,
                    'created_at' => date('Y-m-d H:i:s')
                ]
            ]
        ]);
        logMessage("消息已推送: {$connection->userId} -> {$toUserId}");
    }
    
    // 发送确认
    sendMessage($connection, [
        'type' => 'message_sent',
        'timestamp' => time()
    ]);
}

/**
 * 验证Token
 */
function verifyToken($token) {
    try {
        // 这里实现你的token验证逻辑
        // 方式1: 从数据库查询
        // $user = Db::table('users')->where('token', $token)->find();
        // if ($user) return $user['id'];
        
        // 方式2: 从缓存查询
        // $userId = Cache::get('token_' . $token);
        // if ($userId) return $userId;
        
        // 方式3: 使用ThinkPHP的Session或Auth
        // 需要根据你的实际认证方式实现
        
        // 临时测试：返回固定的用户ID（生产环境请删除）
        if ($token) {
            return 1;
        }
        
        return null;
    } catch (\Exception $e) {
        logMessage("Token验证异常: " . $e->getMessage());
        return null;
    }
}

/**
 * 发送消息
 */
function sendMessage(TcpConnection $connection, $data) {
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    $connection->send($json);
    logMessage("发送消息 [{$connection->id}]: {$json}");
}

/**
 * 发送错误
 */
function sendError(TcpConnection $connection, $message) {
    sendMessage($connection, [
        'type' => 'error',
        'message' => $message,
        'timestamp' => time()
    ]);
}

/**
 * 记录日志
 */
function logMessage($message) {
    $logFile = __DIR__ . '/../runtime/websocket.log';
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[{$timestamp}] {$message}\n";
    file_put_contents($logFile, $logMessage, FILE_APPEND);
    echo $logMessage;
}

/**
 * 向指定用户推送消息（供外部调用）
 */
function pushToUser($userId, $message) {
    global $userConnections;
    
    if (isset($userConnections[$userId])) {
        $connection = $userConnections[$userId];
        sendMessage($connection, $message);
        logMessage("推送消息给用户 {$userId}");
        return true;
    }
    
    logMessage("用户 {$userId} 不在线，消息未推送");
    return false;
}

/**
 * 向所有用户推送消息
 */
function pushToAll($message) {
    global $userConnections;
    
    foreach ($userConnections as $connection) {
        sendMessage($connection, $message);
    }
    
    logMessage("推送消息给所有在线用户");
}

// 启动Worker
Worker::runAll();
