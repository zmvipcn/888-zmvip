<?php

namespace app\controller;

use app\BaseController;
use app\middleware\Auth;
use app\service\NotificationService;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;

class Friends extends BaseController
{
    protected $middleware = [Auth::class];
    
    public function index()
    {
        $userId = Session::get('user_id');
        $pageTitle = '好友管理';
        
        $action = $this->request->post('action');
        $success = Session::pull('success', '');
        $error = Session::pull('error', '');
        
        if ($this->request->isPost() && $action) {
            if ($action === 'add_friend') {
                $friendId = intval($this->request->post('friend_id', 0));
                
                if ($friendId > 0 && $friendId != $userId) {
                    $existingFriend = Db::table('user_friends')
                        ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                            [$userId, $friendId, $friendId, $userId])
                        ->where('status', 'accepted')
                        ->find();
                    
                    if (!$existingFriend) {
                        $existingRequest = Db::table('user_friends')
                            ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                                [$userId, $friendId, $friendId, $userId])
                            ->find();
                        
                        if ($existingRequest) {
                            if ($existingRequest['user_id'] == $friendId && $existingRequest['friend_id'] == $userId) {
                                Db::table('user_friends')
                                    ->where('id', $existingRequest['id'])
                                    ->update(['status' => 'accepted', 'updated_at' => date('Y-m-d H:i:s')]);
                                
                                Db::table('user_friends')
                                    ->insert([
                                        'user_id' => $userId,
                                        'friend_id' => $friendId,
                                        'status' => 'accepted',
                                        'created_at' => date('Y-m-d H:i:s'),
                                        'updated_at' => date('Y-m-d H:i:s')
                                    ]);
                                
                                logOperation('accept_friend', 'friends', "确认好友 ID: {$friendId}");
                                $success = '好友添加成功！';
                            } else {
                                $error = '好友申请已发送，等待对方确认！';
                            }
                        } else {
                            Db::table('user_friends')->insert([
                                'user_id' => $userId,
                                'friend_id' => $friendId,
                                'status' => 'pending',
                                'created_at' => date('Y-m-d H:i:s'),
                                'updated_at' => date('Y-m-d H:i:s')
                            ]);
                            
                            $currentUser = Db::table('users')->where('id', $userId)->find();
                            NotificationService::notifyFriendRequest(
                                $friendId, 
                                $userId, 
                                $currentUser['real_name'] ?: $currentUser['username']
                            );
                            
                            logOperation('send_friend_request', 'friends', "发送好友申请 ID: {$friendId}");
                            $success = '好友申请已发送，等待对方确认！';
                        }
                    } else {
                        $error = '已经是好友了！';
                    }
                } else {
                    $error = '无效的用户 ID！';
                }
            } elseif ($action === 'remove_friend') {
                $friendId = intval($this->request->post('friend_id', 0));

                if ($friendId > 0) {
                    $hasInvestRelation = Db::table('profit_sharing')
                        ->whereRaw('(manager_id = ? AND investor_id = ?) OR (manager_id = ? AND investor_id = ?)', 
                            [$userId, $friendId, $friendId, $userId])
                        ->where('status', 'active')
                        ->find();

                    if ($hasInvestRelation) {
                        $error = '该好友与您存在投资关系（投资人/基金经理），请先解除投资关系后再删除好友！';
                    } else {
                        Db::table('user_friends')
                            ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                                [$userId, $friendId, $friendId, $userId])
                            ->delete();

                        logOperation('remove_friend', 'friends', "删除好友 ID: {$friendId}");
                        $success = '好友删除成功！';
                        return redirect('/friends')->with(['success' => $success]);
                    }
                }
            } elseif ($action === 'accept_friend_request') {
                $requestId = intval($this->request->post('request_id', 0));
                
                if ($requestId > 0) {
                    $request = Db::table('user_friends')
                        ->where('id', $requestId)
                        ->where('friend_id', $userId)
                        ->where('status', 'pending')
                        ->find();
                    
                    if ($request) {
                        Db::table('user_friends')
                            ->where('id', $requestId)
                            ->update(['status' => 'accepted', 'updated_at' => date('Y-m-d H:i:s')]);
                        
                        Db::table('user_friends')
                            ->insert([
                                'user_id' => $userId,
                                'friend_id' => $request['user_id'],
                                'status' => 'accepted',
                                'created_at' => date('Y-m-d H:i:s'),
                                'updated_at' => date('Y-m-d H:i:s')
                            ]);
                        
                        $currentUser = Db::table('users')->where('id', $userId)->find();
                        NotificationService::notifyFriendAccepted(
                            $request['user_id'], 
                            $currentUser['real_name'] ?: $currentUser['username']
                        );
                        
                        logOperation('accept_friend_request', 'friends', "同意好友申请 ID: {$request['user_id']}");
                        $success = '已同意好友申请！';
                    } else {
                        $error = '无效的好友申请！';
                    }
                }
            } elseif ($action === 'reject_friend_request') {
                $requestId = intval($this->request->post('request_id', 0));
                
                if ($requestId > 0) {
                    Db::table('user_friends')
                        ->where('id', $requestId)
                        ->where('friend_id', $userId)
                        ->delete();
                    logOperation('reject_friend_request', 'friends', "拒绝好友申请 ID: {$requestId}");
                    $success = '已拒绝好友申请！';
                }
            }
        }
        
        $searchTerm = $this->request->get('search', '');
        $users = [];
        if (!empty($searchTerm)) {
            $users = Db::table('users')
                ->whereRaw('(id = ? OR username LIKE ? OR real_name LIKE ? OR phone LIKE ? OR email LIKE ?)', 
                    [intval($searchTerm), "%{$searchTerm}%", "%{$searchTerm}%", "%{$searchTerm}%", "%{$searchTerm}%"])
                ->where('id', '<>', $userId)
                ->field('id, username, real_name, avatar, phone, email')
                ->limit(20)
                ->select()
                ->toArray();
        }
        
        $currentUser = Db::table('users')->where('id', $userId)->find();
        
        $page = max(1, intval($this->request->get('page', 1)));
        $pageSize = 20;
        $totalCount = Db::table('user_friends')
            ->alias('uf')
            ->whereRaw('(uf.user_id = ? OR uf.friend_id = ?)', [$userId, $userId])
            ->where('uf.status', 'accepted')
            ->group('CASE WHEN uf.user_id = ' . $userId . ' THEN uf.friend_id ELSE uf.user_id END')
            ->count();
        $totalPages = ceil($totalCount / $pageSize);
        $offset = ($page - 1) * $pageSize;
        
        $friends = Db::table('user_friends')
            ->alias('uf')
            ->join('users u', '(uf.friend_id = u.id AND uf.user_id = ' . $userId . ') OR (uf.user_id = u.id AND uf.friend_id = ' . $userId . ')')
            ->whereRaw('(uf.user_id = ? OR uf.friend_id = ?)', [$userId, $userId])
            ->where('uf.status', 'accepted')
            ->group('u.id')
            ->field('u.id, u.username, u.real_name, u.avatar, u.phone, u.email, uf.status, uf.created_at')
            ->order('uf.created_at', 'desc')
            ->limit($offset, $pageSize)
            ->select()
            ->toArray();
        
        $mmUnread = [];
        try {
            foreach ((new \app\service\MmChatService())->friendList($userId) as $mmFriend) {
                if (!empty($mmFriend['id'])) {
                    $mmUnread[(int) $mmFriend['id']] = (int) ($mmFriend['unreadCount'] ?? 0);
                }
            }
        } catch (\Throwable $e) {
        }
        
        // 获取每个好友的未读消息数量
        foreach ($friends as &$friend) {
            if (empty($friend['is_self'])) {
                if (array_key_exists((int) $friend['id'], $mmUnread)) {
                    $friend['unread_count'] = $mmUnread[(int) $friend['id']];
                } else {
                    $friend['unread_count'] = Db::table('chat_messages')
                        ->where('from_user_id', $friend['id'])
                        ->where('to_user_id', $userId)
                        ->where('is_read', 0)
                        ->count();
                }
            } else {
                $friend['unread_count'] = 0;
            }
        }
        unset($friend);
        
        $currentUserInList = Db::table('users')
            ->where('id', $userId)
            ->field('id, username, real_name, avatar, phone, email, created_at')
            ->find();
        
        if ($currentUserInList && $page == 1) {
            $currentUserInList['is_self'] = true;
            $currentUserInList['unread_count'] = 0;
            array_unshift($friends, $currentUserInList);
        }
        
        $friendRequests = Db::table('user_friends')
            ->alias('uf')
            ->join('users u', 'uf.user_id = u.id')
            ->where('uf.friend_id', $userId)
            ->where('uf.status', 'pending')
            ->field('u.id, u.username, u.real_name, u.avatar, u.phone, u.email, uf.id as request_id, uf.created_at')
            ->order('uf.created_at', 'desc')
            ->select()
            ->toArray();
        
        $pagination = [
            'total' => $totalCount,
            'page_size' => $pageSize,
            'current_page' => $page,
            'total_pages' => $totalPages,
            'has_prev' => $page > 1,
            'has_next' => $page < $totalPages
        ];
        
        // 获取当前用户的所有未读好友消息总数
        try {
            $totalUnreadCount = (new \app\service\MmChatService())->unread($userId);
        } catch (\Throwable $e) {
            $totalUnreadCount = Db::table('chat_messages')
                ->where('to_user_id', $userId)
                ->where('is_read', 0)
                ->count();
        }
        
        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'searchTerm' => $searchTerm,
            'users' => $users,
            'friends' => $friends,
            'friendRequests' => $friendRequests,
            'totalUnreadCount' => $totalUnreadCount,
            'success' => $success,
            'error' => $error,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token'),
            'pagination' => $pagination
        ]);
        
        return View::fetch('friends/index');
    }
    
    public function getFriendList()
    {
        $userId = Session::get('user_id');
        
        try {
            $friends = (new \app\service\MmChatService())->friendList($userId);
        } catch (\Throwable $e) {
            $friends = [];
        }
        
        return jsonResponse([
            'friends' => $friends
        ], 200, '获取成功');
    }
    
    public function getUnreadCount()
    {
        $userId = Session::get('user_id');
        
        if (!$userId) {
            return jsonResponse(['count' => 0], 200, '获取成功');
        }
        
        try {
            $count = (new \app\service\MmChatService())->unread($userId);
        } catch (\Throwable $e) {
            $count = 0;
        }
        
        return jsonResponse(['count' => $count], 200, '获取成功');
    }
    
    public function view($id = 0)
    {
        $userId = Session::get('user_id');
        $friendId = intval($id);
        
        if ($friendId <= 0) {
            return '无效的好友ID';
        }
        
        $friend = Db::table('users')
            ->where('id', $friendId)
            ->field('id, username, real_name, avatar, phone, email, signature, created_at')
            ->find();
        
        if (!$friend) {
            return '用户不存在';
        }
        
        $isFriend = Db::table('user_friends')
            ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                [$userId, $friendId, $friendId, $userId])
            ->where('status', 'accepted')
            ->find();
        
        $friend['is_friend'] = !empty($isFriend);
        
        $pageTitle = '好友详情';
        $currentUser = getCurrentUser();
        
        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'friend' => $friend,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token')
        ]);
        
        return View::fetch('friends/view');
    }
    
    public function getMessages()
    {
        $userId = Session::get('user_id');
        $friendId = intval($this->request->get('friend_id', 0));
        $lastId = intval($this->request->get('last_id', 0));
        
        if ($friendId <= 0) {
            return jsonResponse([], 400, '无效的好友ID');
        }
        
        try {
            $messages = (new \app\service\MmChatService())->getMessages($userId, $friendId, $lastId);
        } catch (\Throwable $e) {
            $messages = [];
        }
        
        return jsonResponse(['messages' => $messages], 200, '获取成功');
    }
    
    public function sendMessage()
    {
        $userId = Session::get('user_id');
        $friendId = intval($this->request->post('friend_id', 0));
        $content = trim($this->request->post('content', ''));
        $messageType = $this->request->post('message_type', 'text');
        
        if ($friendId <= 0) {
            return jsonResponse([], 400, '无效的好友ID');
        }
        
        if (empty($content)) {
            return jsonResponse([], 400, '消息内容不能为空');
        }
        
        $isFriend = Db::table('user_friends')
            ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                [$userId, $friendId, $friendId, $userId])
            ->where('status', 'accepted')
            ->find();
        
        if (!$isFriend) {
            return jsonResponse([], 400, '对方不是您的好友');
        }
        
        try {
            $result = (new \app\service\MmChatService())->send($userId, $friendId, $messageType, $content);
        } catch (\Throwable $e) {
            $result = ['ok' => false, 'message' => '发送失败，请稍后重试', 'message_row' => null];
        }
        
        if (($result['ok'] ?? false) !== true || !is_array($result['message_row'] ?? null)) {
            return jsonResponse([], 400, (string) ($result['message'] ?? '发送失败'));
        }
        
        $message = $result['message_row'];
        $fromUser = Db::table('users')->where('id', $userId)->find();
        
        // 使用WebSocket推送消息
        if (class_exists('\\app\\WebSocketHelper')) {
            \app\WebSocketHelper::pushNewMessage($friendId, [
                'friend_id' => $userId,
                'message' => [
                    'id' => $message['id'],
                    'fromUserId' => $message['from_user_id'],
                    'toUserId' => $message['to_user_id'],
                    'messageType' => $message['message_type'],
                    'content' => $message['content'],
                    'fileId' => $message['file_id'] ?? 0,
                    'isRead' => $message['is_read'] ?? 0,
                    'createdAt' => $message['created_at'],
                    'fromUser' => $fromUser ? [
                        'id' => $fromUser['id'],
                        'username' => $fromUser['username'],
                        'realName' => $fromUser['real_name'],
                        'avatar' => $fromUser['avatar']
                    ] : null
                ]
            ]);
        }
        
        return jsonResponse(['message' => $message], 200, '发送成功');
    }
    
    public function uploadImage()
    {
        $userId = Session::get('user_id');
        $friendId = intval($this->request->post('friend_id', 0));
        
        if ($friendId <= 0) {
            return jsonResponse([], 400, '无效的好友ID');
        }
        
        $files = $this->request->file('images');
        if (!$files) {
            $file = $this->request->file('image');
            if ($file) {
                $files = [$file];
            }
        }
        
        if (empty($files)) {
            return jsonResponse([], 400, '请选择图片');
        }
        
        $uploadDir = root_path('public') . 'uploads/chat/' . date('Ymd') . '/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $messages = [];
        $count = 0;
        $maxImages = 9;
        
        $ossService = new \app\service\OssService();
        $ossEnabled = $ossService->isEnabled();
        $mmChat = new \app\service\MmChatService();
        
        foreach ($files as $file) {
            if ($count >= $maxImages) break;
            
            try {
                $ext = strtolower($file->getOriginalExtension());
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                    continue;
                }
                
                $filename = md5(uniqid(mt_rand(), true)) . '.' . $ext;
                $filepath = $uploadDir . $filename;
                $originalName = $file->getOriginalName();
                $fileSize = $file->getSize();
                $mimeType = $file->getMime();
                
                $file->move($uploadDir, $filename);
                
                if (file_exists($filepath)) {
                    $mmResult = $mmChat->uploadImage($userId, $friendId, $filepath, $originalName);
                    if (($mmResult['ok'] ?? false) === true && is_array($mmResult['message_row'] ?? null)) {
                        @unlink($filepath);
                        $mmMessage = $mmResult['message_row'];
                        if (class_exists('\\app\\WebSocketHelper')) {
                            \app\WebSocketHelper::pushNewMessage($friendId, [
                                'friend_id' => $userId,
                                'message' => [
                                    'id' => $mmMessage['id'],
                                    'fromUserId' => $mmMessage['from_user_id'],
                                    'toUserId' => $mmMessage['to_user_id'],
                                    'messageType' => $mmMessage['message_type'],
                                    'content' => $mmMessage['content'],
                                    'fileId' => $mmMessage['file_id'] ?? 0,
                                    'isRead' => $mmMessage['is_read'] ?? 0,
                                    'createdAt' => $mmMessage['created_at'],
                                ]
                            ]);
                        }
                        $messages[] = $mmMessage;
                        $count++;
                        continue;
                    }
                    
                    $localUrl = '/uploads/chat/' . date('Ymd') . '/' . $filename;
                    $ossUrl = '';
                    
                    if ($ossEnabled) {
                        $ossPath = 'chat/' . date('Ymd') . '/' . $filename;
                        $ossResult = $ossService->uploadFile($filepath, $ossPath);
                        if ($ossResult['success']) {
                            $ossUrl = $ossResult['url'];
                            // OSS上传成功，删除本地文件
                            @unlink($filepath);
                            $localUrl = $ossUrl;
                        }
                    }
                    
                    $fileId = Db::table('file_management')->insertGetId([
                        'filename' => $filename,
                        'original_name' => $originalName,
                        'file_path' => $localUrl,
                        'oss_path' => $ossUrl ?: null,
                        'file_size' => $fileSize,
                        'file_type' => 'image',
                        'mime_type' => $mimeType,
                        'module' => 'chat',
                        'user_id' => $userId,
                        'is_encrypted' => $ossEnabled ? 1 : 0,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                    
                    $messageId = Db::table('chat_messages')->insertGetId([
                        'from_user_id' => $userId,
                        'to_user_id' => $friendId,
                        'message_type' => 'image',
                        'content' => $localUrl,
                        'file_id' => $fileId,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                    
                    $message = Db::table('chat_messages')->where('id', $messageId)->find();
                    $fromUser = Db::table('users')->where('id', $userId)->find();
                    
                    // 处理图片消息的content格式
                    $messageContent = '/file/show/' . $message['file_id'];
                    $message['content'] = $messageContent;
                    
                    // 构建消息数据用于WebSocket推送
                    $messageData = [
                        'friend_id' => $userId,
                        'message' => [
                            'id' => $message['id'],
                            'fromUserId' => $message['from_user_id'],
                            'toUserId' => $message['to_user_id'],
                            'messageType' => $message['message_type'],
                            'content' => $messageContent,
                            'fileId' => $message['file_id'],
                            'isRead' => $message['is_read'] ?? 0,
                            'createdAt' => $message['created_at'],
                            'fromUser' => [
                                'id' => $fromUser['id'],
                                'username' => $fromUser['username'],
                                'realName' => $fromUser['real_name'],
                                'avatar' => $fromUser['avatar']
                            ]
                        ]
                    ];
                    
                    // 使用WebSocket推送消息
                    if (class_exists('\\app\\WebSocketHelper')) {
                        \app\WebSocketHelper::pushNewMessage($friendId, $messageData);
                    }
                    
                    $messages[] = $message;
                    $count++;
                }
            } catch (\Exception $e) {
                continue;
            }
        }
        
        if (empty($messages)) {
            return jsonResponse([], 400, '图片上传失败');
        }
        
        return jsonResponse(['messages' => $messages], 200, '上传成功');
    }
}
