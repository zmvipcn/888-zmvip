<?php

namespace app;

use think\facade\Db;
use think\facade\Cache;

/**
 * WebSocket推送工具类
 * 使用文件队列方式与WebSocket服务器通信
 */
class WebSocketHelper
{
    /**
     * 消息队列目录
     */
    private static function getQueueDir()
    {
        $dir = runtime_path() . 'websocket_queue/';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }
    
    /**
     * 推送消息到用户
     */
    public static function pushToUser($userId, $message)
    {
        try {
            $queueDir = self::getQueueDir();
            $messageData = [
                'user_id' => $userId,
                'message' => $message,
                'timestamp' => time()
            ];
            
            $fileName = $queueDir . 'msg_' . time() . '_' . mt_rand(1000, 9999) . '.json';
            file_put_contents($fileName, json_encode($messageData, JSON_UNESCAPED_UNICODE));
            
            self::log("消息已加入队列: 用户 {$userId}");
            return true;
        } catch (\Exception $e) {
            self::log("推送消息失败: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 推送新聊天消息
     */
    public static function pushNewMessage($friendId, $messageData)
    {
        return self::pushToUser($friendId, [
            'type' => 'new_message',
            'data' => $messageData,
            'timestamp' => time()
        ]);
    }
    
    /**
     * 推送好友请求
     */
    public static function pushFriendRequest($toUserId, $requestData)
    {
        return self::pushToUser($toUserId, [
            'type' => 'friend_request',
            'data' => $requestData,
            'timestamp' => time()
        ]);
    }
    
    /**
     * 推送通知
     */
    public static function pushNotification($toUserId, $notificationData)
    {
        return self::pushToUser($toUserId, [
            'type' => 'notification',
            'data' => $notificationData,
            'timestamp' => time()
        ]);
    }
    
    /**
     * 从队列获取待发送消息
     * WebSocket服务器调用此方法
     */
    public static function getQueuedMessages($limit = 100)
    {
        $queueDir = self::getQueueDir();
        $files = glob($queueDir . 'msg_*.json');
        
        if (empty($files)) {
            return [];
        }
        
        // 按时间排序，取最早的
        usort($files, function($a, $b) {
            return filemtime($a) - filemtime($b);
        });
        
        $files = array_slice($files, 0, $limit);
        $messages = [];
        
        foreach ($files as $file) {
            $content = file_get_contents($file);
            $data = json_decode($content, true);
            if ($data) {
                $messages[] = $data;
                unlink($file); // 读取后删除
            }
        }
        
        return $messages;
    }
    
    /**
     * 记录日志
     */
    private static function log($message)
    {
        $logFile = runtime_path() . 'websocket_helper.log';
        $timestamp = date('Y-m-d H:i:s');
        file_put_contents($logFile, "[{$timestamp}] {$message}\n", FILE_APPEND);
    }
}
