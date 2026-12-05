<?php

namespace app\service;

use think\facade\Db;
use think\facade\Session;

class NotificationService
{
    public static function create($userId, $type, $title, $content = '', $link = '', $productName = '')
    {
        $id = Db::table('notifications')->insertGetId([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'content' => $content,
            'link' => $link,
            'product_name' => $productName,
            'created_at' => date('Y-m-d H:i:s')
        ]);

        try {
            self::sendEmailNotification($userId, $title, $content, $link);
        } catch (\Exception $e) {}

        return $id;
    }
    
    private static function sendEmailNotification($userId, $title, $content, $link)
    {
        $user = Db::table('users')->where('id', $userId)->find();
        
        if (empty($user['email'])) {
            return false;
        }
        
        return MailService::sendNotificationEmail($user['email'], $title, $content, $link);
    }
    
    public static function getUnreadCount($userId)
    {
        return Db::table('notifications')
            ->where('user_id', $userId)
            ->where('is_read', 0)
            ->count();
    }
    
    public static function getList($userId, $limit = 20)
    {
        return Db::table('notifications')
            ->where('user_id', $userId)
            ->order('created_at', 'desc')
            ->limit($limit)
            ->select()
            ->toArray();
    }
    
    public static function markAsRead($notificationId, $userId)
    {
        return Db::table('notifications')
            ->where('id', $notificationId)
            ->where('user_id', $userId)
            ->update(['is_read' => 1]);
    }
    
    public static function markAllAsRead($userId)
    {
        return Db::table('notifications')
            ->where('user_id', $userId)
            ->where('is_read', 0)
            ->update(['is_read' => 1]);
    }
    
    public static function notifyFriendRequest($toUserId, $fromUserId, $fromName)
    {
        self::create(
            $toUserId,
            'friend_request',
            '好友申请',
            $fromName . ' 请求添加您为好友',
            '/friends'
        );
    }
    
    public static function notifyFriendAccepted($toUserId, $fromName)
    {
        self::create(
            $toUserId,
            'friend_accepted',
            '好友已添加',
            $fromName . ' 已同意您的好友申请',
            '/friends'
        );
    }
    
    public static function notifyTransferPending($toUserId, $fromName, $amount, $transferType = 'in', $productName = '')
    {
        $typeText = $transferType === 'in' ? '买入' : '赎回';
        $productInfo = $productName ? '（产品：' . $productName . '）' : '';
        self::create(
            $toUserId,
            'transfer_pending',
            '待确认' . $typeText . '申请',
            '用户【' . $fromName . '】向你申请' . $typeText . '资金【¥' . number_format($amount, 2) . '】' . $productInfo,
            '/personal_invest',
            $productName
        );
    }
    
    public static function notifyTransferConfirmed($toUserId, $toName, $amount, $productName = '')
    {
        $productInfo = $productName ? '（产品：' . $productName . '）' : '';
        self::create(
            $toUserId,
            'transfer_confirmed',
            '已确认投资',
            '【' . $toName . '】已确认投资【¥' . number_format($amount, 2) . '】' . $productInfo,
            '/transfers',
            $productName
        );
    }
    
    public static function notifyDeleteRequest($toUserId, $fromName, $amount, $isInvestor = false)
    {
        $link = $isInvestor ? '/personal_invest' : '/transfers';
        self::create(
            $toUserId,
            'delete_request',
            '删除请求',
            $fromName . ' 申请删除转账记录 ¥' . number_format($amount, 2) . '，请确认',
            $link
        );
    }
    
    public static function notifyDeleteConfirmed($toUserId, $toName, $amount, $isInvestor = false)
    {
        $link = $isInvestor ? '/personal_invest' : '/transfers';
        self::create(
            $toUserId,
            'delete_confirmed',
            '删除已确认',
            $toName . ' 已确认删除转账记录 ¥' . number_format($amount, 2),
            $link
        );
    }
    
    public static function notifyTransferCancelled($toUserId, $fromName, $amount)
    {
        self::create(
            $toUserId,
            'transfer_cancelled',
            '投资已撤销',
            '【' . $fromName . '】已撤销投资【¥' . number_format($amount, 2) . '】',
            '/personal_invest'
        );
    }
    
    public static function notifyDeleteRequestCancelled($toUserId, $fromName, $amount)
    {
        self::create(
            $toUserId,
            'delete_cancelled',
            '删除申请已撤销',
            '【' . $fromName . '】已撤销删除申请【¥' . number_format($amount, 2) . '】',
            '/transfers'
        );
    }
    
    public static function notifyInvestorChangeRequest($toUserId, $fromName, $content)
    {
        self::create(
            $toUserId,
            'investor_change_request',
            '投资人信息修改请求',
            '【' . $fromName . '】请求修改您的投资人信息：' . $content,
            '/personal_invest'
        );
    }
    
    public static function notifyInvestorChangeConfirmed($toUserId, $investorName)
    {
        self::create(
            $toUserId,
            'investor_change_confirmed',
            '修改请求已确认',
            '【' . $investorName . '】已确认您的修改请求',
            '/transfers'
        );
    }
    
    public static function notifyInvestorChangeRejected($toUserId, $investorName)
    {
        self::create(
            $toUserId,
            'investor_change_rejected',
            '修改请求已拒绝',
            '【' . $investorName . '】已拒绝您的修改请求',
            '/transfers'
        );
    }
    
    public static function notifyInvestorChangeCancelled($toUserId, $managerName)
    {
        self::create(
            $toUserId,
            'investor_change_cancelled',
            '修改请求已撤销',
            '【' . $managerName . '】已撤销修改请求',
            '/personal_invest'
        );
    }
}
