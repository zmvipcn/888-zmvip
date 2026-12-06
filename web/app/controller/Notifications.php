<?php

namespace app\controller;

use app\BaseController;
use app\middleware\Auth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;
use app\service\NotificationService;

class Notifications extends BaseController
{
    protected $middleware = [Auth::class];
    
    public function index()
    {
        $userId = Session::get('user_id');
        $pageTitle = '通知中心';
        
        $page = max(1, intval($this->request->get('page', 1)));
        $pageSize = 20;
        $totalCount = Db::table('notifications')->where('user_id', $userId)->count();
        $totalPages = ceil($totalCount / $pageSize);
        $offset = ($page - 1) * $pageSize;
        
        $notifications = Db::table('notifications')
            ->where('user_id', $userId)
            ->order('created_at', 'desc')
            ->limit($offset, $pageSize)
            ->select()
            ->toArray();
        
        $iconMap = [
            'friend_request' => 'bi-person-plus',
            'friend_accepted' => 'bi-person-check',
            'transfer_pending' => 'bi-clock',
            'transfer_confirmed' => 'bi-check-circle',
            'delete_request' => 'bi-trash',
            'delete_confirmed' => 'bi-trash',
            'transfer_cancelled' => 'bi-x-circle',
            'delete_cancelled' => 'bi-arrow-counterclockwise',
            'app_update' => 'bi-cloud-arrow-down'
        ];
        
        foreach ($notifications as &$n) {
            $n['icon'] = $iconMap[$n['type']] ?? 'bi-bell';
        }
        unset($n);
        
        $unreadCount = NotificationService::getUnreadCount($userId);
        
        $currentUser = getCurrentUser();
        
        $hasEmail = !empty($currentUser['email']);
        
        $pagination = [
            'total_count' => $totalCount,
            'total' => $totalCount,
            'page_size' => $pageSize,
            'current_page' => $page,
            'total_pages' => $totalPages,
            'has_prev' => $page > 1,
            'has_next' => $page < $totalPages
        ];
        
        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
            'hasEmail' => $hasEmail,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token'),
            'pagination' => $pagination
        ]);
        
        return View::fetch('notifications/index');
    }
    
    public function list()
    {
        $userId = Session::get('user_id');
        $notifications = NotificationService::getList($userId, 20);
        
        return jsonResponse([
            'notifications' => $notifications,
            'unread_count' => NotificationService::getUnreadCount($userId)
        ], 200, '获取成功');
    }
    
    public function unreadCount()
    {
        $userId = Session::get('user_id');
        $count = NotificationService::getUnreadCount($userId);
        
        return jsonResponse([
            'count' => $count
        ], 200, '获取成功');
    }
    
    public function markRead()
    {
        $userId = Session::get('user_id');
        $notificationId = intval($this->request->post('id', 0));
        $redirect = $this->request->post('redirect', '');
        
        if ($notificationId > 0) {
            $notification = Db::table('notifications')
                ->where('id', $notificationId)
                ->where('user_id', $userId)
                ->find();
            
            if ($notification) {
                Db::table('notifications')
                    ->where('id', $notificationId)
                    ->update(['is_read' => 1]);
                
                if ($this->request->isAjax()) {
                    return jsonResponse([], 200, '操作成功');
                }
                
                if (!empty($notification['link'])) {
                    return redirect($notification['link']);
                }
            }
        } else {
            NotificationService::markAllAsRead($userId);
        }
        
        if ($this->request->isAjax()) {
            return jsonResponse([], 200, '操作成功');
        }
        
        return redirect('/notifications');
    }
}
