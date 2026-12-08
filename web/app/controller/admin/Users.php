<?php

namespace app\controller\admin;

use app\BaseController;
use app\middleware\AdminAuth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;
use app\model\Users as UserModel;
use app\service\UserIdService;
use app\service\VerificationCodeService;
use app\service\MmOpenApiService;

class Users extends BaseController
{
    // protected $middleware = [AdminAuth::class];
    
    public function index()
    {
        $pageTitle = '用户管理';
        
        $action = $this->request->post('action');
        $success = '';
        $error = '';
        
        if ($this->request->isPost() && $action) {
            if ($action === 'save_mm_config') {
                $mmUrl = trim((string) $this->request->post('mm_api_url', ''));
                $mmKey = trim((string) $this->request->post('mm_api_key', ''));
                $mmOrigin = trim((string) $this->request->post('mm_api_origin', ''));
                if ($mmUrl === '' || $mmKey === '') {
                    $error = '请填写 mm 用户中心接口地址和 API 密钥！';
                } else {
                    MmOpenApiService::saveConfig($mmUrl, $mmKey, $mmOrigin);
                    logOperation('save_mm_config', 'admin', '保存 mm 用户中心接口配置');
                    $success = 'mm 用户中心接口配置已保存！';
                }
            } elseif ($action === 'test_mm_config') {
                $mmUrl = trim((string) $this->request->post('mm_api_url', ''));
                $mmKey = trim((string) $this->request->post('mm_api_key', ''));
                $mmOrigin = trim((string) $this->request->post('mm_api_origin', ''));
                $api = new MmOpenApiService(
                    $mmUrl !== '' ? $mmUrl : null,
                    $mmKey !== '' ? $mmKey : null,
                    $mmOrigin !== '' ? $mmOrigin : null
                );
                $result = $api->test();
                if (($result['ok'] ?? false) === true) {
                    $success = (string) ($result['message'] ?? '连接成功');
                } else {
                    $error = (string) ($result['message'] ?? '连接失败');
                }
            } elseif ($action === 'add_user') {
                $realName = sanitizeInput($this->request->post('real_name', ''));
                $phone = sanitizeInput($this->request->post('phone', ''));
                $email = sanitizeInput($this->request->post('email', ''));
                $role = $this->request->post('role', 'user');
                $pushGroup = $this->request->post('push_group', 'formal');
                if (!in_array($pushGroup, ['test', 'early', 'formal'], true)) {
                    $pushGroup = 'formal';
                }
                $secondPassword = $this->request->post('second_password', '');
                
                $adminUser = Db::table('users')->where('id', Session::get('user_id'))->find();
                
                if (empty($adminUser['second_password'])) {
                    $error = '请先设置您的二级密码！';
                } elseif (!password_verify($secondPassword, $adminUser['second_password'])) {
                    $error = '二级密码错误！';
                } else {
                    $userIdService = new UserIdService();
                    $newUserId = $userIdService->getNextAvailableId();
                    
                    $username = 'm' . $newUserId;
                    $password = 'zmvip' . $newUserId;
                    
                    $existing = Db::table('users')->where('username', $username)->find();
                    if ($existing) {
                        $error = '用户名已存在！';
                    } else {
                        Db::table('users')->insert([
                            'id' => $newUserId,
                            'username' => $username,
                            'password' => hashPassword($password),
                            'second_password' => '',
                            'real_name' => $realName,
                            'phone' => $phone,
                            'email' => $email,
                            'role' => $role,
                            'push_group' => $pushGroup,
                            'status' => 1,
                            'created_at' => date('Y-m-d H:i:s'),
                            'updated_at' => date('Y-m-d H:i:s')
                        ]);
                        
                        logOperation('admin_add_user', 'admin', "添加用户：{$username}，ID: {$newUserId}");
                        $success = "用户添加成功！ID: {$newUserId}，用户名: {$username}，密码: {$password}";
                    }
                }
            } elseif ($action === 'edit_user') {
                $userId = intval($this->request->post('user_id', 0));
                $username = sanitizeInput($this->request->post('username', ''));
                $realName = sanitizeInput($this->request->post('real_name', ''));
                $phone = sanitizeInput($this->request->post('phone', ''));
                $email = sanitizeInput($this->request->post('email', ''));
                $signature = sanitizeInput($this->request->post('signature', ''));
                $role = $this->request->post('role', 'user');
                $status = intval($this->request->post('status', 1));
                $pushGroup = $this->request->post('push_group', 'formal');
                if (!in_array($pushGroup, ['test', 'early', 'formal'], true)) {
                    $pushGroup = 'formal';
                }
                
                if ($userId > 0) {
                    if ($userId == 1000) {
                        $role = 'admin';
                        $status = 1;
                    }
                    
                    if (mb_strlen($signature, 'UTF-8') > 100) {
                        $error = '个性签名不能超过100个字！';
                    } else {
                        Db::table('users')
                            ->where('id', $userId)
                            ->update([
                                'username' => $username,
                                'real_name' => $realName,
                                'phone' => $phone,
                                'email' => $email,
                                'signature' => $signature,
                                'role' => $role,
                                'push_group' => $pushGroup,
                                'status' => $status,
                                'updated_at' => date('Y-m-d H:i:s')
                            ]);
                        
                        logOperation('admin_edit_user', 'admin', "编辑用户 ID: {$userId}");
                        $success = '用户信息更新成功！';
                    }
                }
            } elseif ($action === 'reset_password') {
                $userId = intval($this->request->post('user_id', 0));
                $newPassword = $this->request->post('new_password', '');
                
                if ($userId > 0) {
                    if (!validatePassword($newPassword)) {
                        $error = '密码必须是 8-16 位字母和数字的组合！';
                    } else {
                        Db::table('users')
                            ->where('id', $userId)
                            ->update([
                                'password' => hashPassword($newPassword),
                                'updated_at' => date('Y-m-d H:i:s')
                            ]);
                        
                        logOperation('admin_reset_password', 'admin', "重置用户密码 ID: {$userId}");
                        $success = '密码重置成功！';
                    }
                }
            } elseif ($action === 'toggle_status') {
                $userId = intval($this->request->post('user_id', 0));
                
                if ($userId == 1000) {
                    $error = '超级管理员状态不可更改！';
                } elseif ($userId > 0) {
                    $user = Db::table('users')->where('id', $userId)->find();
                    if ($user) {
                        $newStatus = $user['status'] ? 0 : 1;
                        Db::table('users')
                            ->where('id', $userId)
                            ->update(['status' => $newStatus, 'updated_at' => date('Y-m-d H:i:s')]);
                        
                        logOperation('admin_toggle_user_status', 'admin', "切换用户状态 ID: {$userId}");
                        $success = '用户状态已更新！';
                    }
                }
            } elseif ($action === 'delete_user') {
                $userId = intval($this->request->post('user_id', 0));
                $secondPassword = $this->request->post('second_password', '');
                $verifyCode = $this->request->post('verify_code', '');
                $verifyType = $this->request->post('verify_type', 'phone');
                
                if ($userId == 1000) {
                    $error = '超级管理员不可删除！';
                } elseif ($userId > 0 && $userId != Session::get('user_id')) {
                    $adminUser = Db::table('users')->where('id', Session::get('user_id'))->find();
                    
                    if (empty($adminUser['second_password'])) {
                        $error = '请先设置您的二级密码！';
                    } elseif (!password_verify($secondPassword, $adminUser['second_password'])) {
                        $error = '二级密码错误！';
                    } elseif (empty($verifyCode)) {
                        $error = '请输入验证码！';
                    } else {
                        $codeService = new VerificationCodeService();
                        $verifyTarget = '';
                        
                        if ($verifyType === 'phone') {
                            if (empty($adminUser['phone'])) {
                                $error = '您的账号未绑定手机号！';
                            } else {
                                $verifyTarget = $adminUser['phone'];
                            }
                        } else {
                            if (empty($adminUser['email'])) {
                                $error = '您的账号未绑定邮箱！';
                            } else {
                                $verifyTarget = $adminUser['email'];
                            }
                        }
                        
                        if (empty($error)) {
                            if (empty($verifyTarget)) {
                                $error = '您的账号未绑定手机号或邮箱，无法验证！';
                            } elseif (!$codeService->verifyCode($verifyType, $verifyTarget, $verifyCode)) {
                                $error = '验证码错误或已过期！';
                            } else {
                                $userToDelete = Db::table('users')->where('id', $userId)->find();
                                
                                if ($userToDelete) {
                                    Db::table('deleted_users')->insert([
                                        'original_id' => $userId,
                                        'username' => $userToDelete['username'],
                                        'real_name' => $userToDelete['real_name'],
                                        'phone' => $userToDelete['phone'],
                                        'email' => $userToDelete['email'],
                                        'deleted_at' => date('Y-m-d H:i:s'),
                                        'deleted_by' => Session::get('user_id')
                                    ]);
                                    
                                    Db::table('user_stocks')->where('user_id', $userId)->delete();
                                    Db::table('transactions')->where('user_id', $userId)->delete();
                                    Db::table('daily_assets')->where('user_id', $userId)->delete();
                                    Db::table('net_values')->where('user_id', $userId)->delete();
                                    Db::table('transfers')->where('from_user_id', $userId)->whereOr('to_user_id', $userId)->delete();
                                    Db::table('user_friends')->where('user_id', $userId)->whereOr('friend_id', $userId)->delete();
                                    Db::table('profit_sharing')->where('investor_id', $userId)->whereOr('manager_id', $userId)->delete();
                                    Db::table('personal_invest')->where('user_id', $userId)->delete();
                                    Db::table('operation_logs')->where('user_id', $userId)->delete();
                                    Db::table('notifications')->where('user_id', $userId)->delete();
                                    Db::table('users')->where('id', $userId)->delete();
                                    
                                    logOperation('admin_delete_user', 'admin', "删除用户 ID: {$userId}，用户名: {$userToDelete['username']}");
                                    $success = '用户已删除，ID可复用！';
                                }
                            }
                        }
                    }
                } else {
                    $error = '不能删除自己！';
                }
            } elseif ($action === 'send_delete_verify_code') {
                $verifyType = $this->request->post('verify_type', 'phone');
                $adminUser = Db::table('users')->where('id', Session::get('user_id'))->find();
                
                $codeService = new VerificationCodeService();
                
                if ($verifyType === 'phone') {
                    if (empty($adminUser['phone'])) {
                        return json(['error' => '您的账号未绑定手机号']);
                    }
                    $result = $codeService->sendCode('phone', $adminUser['phone'], 'delete_user');
                    $target = substr($adminUser['phone'], 0, 3) . '****' . substr($adminUser['phone'], -4);
                } else {
                    if (empty($adminUser['email'])) {
                        return json(['error' => '您的账号未绑定邮箱']);
                    }
                    $result = $codeService->sendCode('email', $adminUser['email'], 'delete_user');
                    $emailParts = explode('@', $adminUser['email']);
                    $target = substr($emailParts[0], 0, 2) . '***@' . $emailParts[1];
                }
                
                if ($result) {
                    return json(['success' => true, 'message' => "验证码已发送至 {$target}"]);
                } else {
                    return json(['error' => '验证码发送失败，请稍后重试']);
                }
            }
        }
        
        $page = max(1, intval($this->request->get('page', 1)));
        $pageSize = 20;
        $searchTerm = $this->request->get('search', '');
        $pushGroupFilter = $this->request->get('push_group', '');
        if (!in_array($pushGroupFilter, ['test', 'early', 'formal'], true)) {
            $pushGroupFilter = '';
        }
        
        $query = Db::table('users');
        if (!empty($searchTerm)) {
            $query->whereRaw('id = ? OR username LIKE ? OR real_name LIKE ? OR phone LIKE ? OR email LIKE ?', 
                [intval($searchTerm), "%{$searchTerm}%", "%{$searchTerm}%", "%{$searchTerm}%", "%{$searchTerm}%"]);
        }
        if ($pushGroupFilter !== '') {
            $query->where('push_group', $pushGroupFilter);
        }
        
        $totalCount = $query->count();
        $totalPages = ceil($totalCount / $pageSize);
        $offset = ($page - 1) * $pageSize;
        
        $query = Db::table('users');
        if (!empty($searchTerm)) {
            $query->whereRaw('id = ? OR username LIKE ? OR real_name LIKE ? OR phone LIKE ? OR email LIKE ?', 
                [intval($searchTerm), "%{$searchTerm}%", "%{$searchTerm}%", "%{$searchTerm}%", "%{$searchTerm}%"]);
        }
        if ($pushGroupFilter !== '') {
            $query->where('push_group', $pushGroupFilter);
        }
        
        $users = $query->order('id', 'asc')
            ->limit($offset, $pageSize)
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
        
        $extraParams = '&search=' . urlencode($searchTerm);
        if ($pushGroupFilter !== '') {
            $extraParams .= '&push_group=' . urlencode($pushGroupFilter);
        }
        
        $currentUser = getCurrentUser();
        
        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'users' => $users,
            'pagination' => $pagination,
            'searchTerm' => $searchTerm,
            'pushGroup' => $pushGroupFilter,
            'extraParams' => $extraParams,
            'success' => $success,
            'error' => $error,
            'mm_config' => MmOpenApiService::config(),
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token')
        ]);
        
        return View::fetch('users/index');
    }
    
    public function view($id = 0)
    {
        $userId = intval($id);
        
        if ($userId <= 0) {
            return '无效的用户ID';
        }
        
        $user = Db::table('users')->where('id', $userId)->find();
        
        if (!$user) {
            return '用户不存在';
        }
        
        $pageTitle = '用户详情';
        $currentUser = getCurrentUser();
        
        // 计算用户统计信息
        $assetCount = Db::table('daily_assets')->where('user_id', $userId)->count();
        $transferCount = Db::table('transfers')
            ->whereRaw('(from_user_id = ? OR to_user_id = ?)', [$userId, $userId])
            ->count();
        $stockCount = Db::table('user_stocks')->where('user_id', $userId)->count();
        $friendCount = Db::table('user_friends')->where('user_id', $userId)->count();
        
        // 操作记录数量
        $operationCount = Db::table('operation_logs')->where('user_id', $userId)->count();
        
        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'user' => $user,
            'assetCount' => $assetCount,
            'transferCount' => $transferCount,
            'stockCount' => $stockCount,
            'friendCount' => $friendCount,
            'operationCount' => $operationCount,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token')
        ]);
        
        return View::fetch('users/view');
    }
    
    public function getChatRecords()
    {
        $userId = intval($this->request->get('id', 0));
        $chatWithUserId = intval($this->request->get('chat_with', 0));
        
        if ($userId <= 0) {
            return jsonResponse([], 400, '无效的用户ID');
        }
        
        // 获取该用户聊过天的用户列表
        $chatUsers = Db::query("
            SELECT 
                CASE 
                    WHEN cm.from_user_id = ? THEN cm.to_user_id 
                    ELSE cm.from_user_id 
                END as chat_user_id,
                CASE 
                    WHEN cm.from_user_id = ? THEN u2.real_name 
                    ELSE u1.real_name 
                END as chat_user_name,
                CASE 
                    WHEN cm.from_user_id = ? THEN u2.username 
                    ELSE u1.username 
                END as chat_username
            FROM chat_messages cm
            LEFT JOIN users u1 ON cm.from_user_id = u1.id
            LEFT JOIN users u2 ON cm.to_user_id = u2.id
            WHERE cm.from_user_id = ? OR cm.to_user_id = ?
            GROUP BY chat_user_id
        ", [$userId, $userId, $userId, $userId, $userId]);
        
        // 如果指定了聊天对象，只获取和该用户的聊天记录
        if ($chatWithUserId > 0) {
            $messages = Db::table('chat_messages')
                ->whereRaw('((from_user_id = ? AND to_user_id = ?) OR (from_user_id = ? AND to_user_id = ?))', 
                    [$userId, $chatWithUserId, $chatWithUserId, $userId])
                ->order('created_at', 'desc')
                ->limit(200)
                ->select()
                ->toArray();
        } else {
            // 如果没有指定聊天对象，获取所有聊天记录
            $messages = Db::table('chat_messages')
                ->whereRaw('(from_user_id = ? OR to_user_id = ?)', [$userId, $userId])
                ->order('created_at', 'desc')
                ->limit(200)
                ->select()
                ->toArray();
        }
        
        // 处理图片、视频等文件的URL
        foreach ($messages as &$message) {
            if ($message['message_type'] === 'image' && $message['file_id']) {
                $message['content'] = '/file/show/' . $message['file_id'];
            }
        }
        unset($message);
        
        $messages = array_reverse($messages);
        
        return jsonResponse([
            'messages' => $messages,
            'chat_users' => $chatUsers,
            'current_user_id' => $userId,
            'chat_with' => $chatWithUserId
        ], 200, '获取成功');
    }
    
    public function getAssets()
    {
        $userId = intval($this->request->get('id', 0));
        
        if ($userId <= 0) {
            return jsonResponse([], 400, '无效的用户ID');
        }
        
        $page = intval($this->request->get('page', 1));
        $pageSize = intval($this->request->get('page_size', 20));
        $search = trim($this->request->get('search', ''));
        $dateFrom = trim($this->request->get('date_from', ''));
        $dateTo = trim($this->request->get('date_to', ''));
        $sortBy = $this->request->get('sort_by', 'asset_date');
        $sortOrder = $this->request->get('sort_order', 'desc');
        
        $query = Db::table('daily_assets')
            ->alias('da')
            ->where('da.user_id', $userId);
        
        if ($dateFrom) {
            $query = $query->where('da.asset_date', '>=', $dateFrom);
        }
        if ($dateTo) {
            $query = $query->where('da.asset_date', '<=', $dateTo);
        }
        
        $totalCount = $query->count();
        $totalPages = ceil($totalCount / $pageSize);
        $offset = ($page - 1) * $pageSize;
        
        $allowedSortFields = ['asset_date', 'total_asset', 'cash', 'stock_value', 'daily_profit', 'daily_rate'];
        if (!in_array($sortBy, $allowedSortFields)) {
            $sortBy = 'asset_date';
        }
        $sortOrder = in_array($sortOrder, ['asc', 'desc']) ? $sortOrder : 'desc';
        
        $assets = $query->order($sortBy, $sortOrder)
            ->limit($offset, $pageSize)
            ->select()
            ->toArray();
        
        return jsonResponse([
            'assets' => $assets,
            'pagination' => [
                'total' => $totalCount,
                'page_size' => $pageSize,
                'current_page' => $page,
                'total_pages' => $totalPages,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages
            ]
        ], 200, '获取成功');
    }
    
    public function getTransfers()
    {
        $userId = intval($this->request->get('id', 0));
        
        if ($userId <= 0) {
            return jsonResponse([], 400, '无效的用户ID');
        }
        
        $page = intval($this->request->get('page', 1));
        $pageSize = intval($this->request->get('page_size', 20));
        $search = trim($this->request->get('search', ''));
        $dateFrom = trim($this->request->get('date_from', ''));
        $dateTo = trim($this->request->get('date_to', ''));
        $transferType = $this->request->get('transfer_type', '');
        $confirmed = $this->request->get('confirmed', '');
        $sortBy = $this->request->get('sort_by', 'transfer_date');
        $sortOrder = $this->request->get('sort_order', 'desc');
        
        $query = Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u1', 't.from_user_id = u1.id')
            ->leftJoin('users u2', 't.to_user_id = u2.id')
            ->whereRaw('(t.from_user_id = ? OR t.to_user_id = ?)', [$userId, $userId]);
        
        if ($dateFrom) {
            $query = $query->where('t.transfer_date', '>=', $dateFrom);
        }
        if ($dateTo) {
            $query = $query->where('t.transfer_date', '<=', $dateTo);
        }
        if ($transferType !== '') {
            $query = $query->where('t.transfer_type', $transferType);
        }
        if ($confirmed !== '') {
            $query = $query->where('t.confirmed', intval($confirmed));
        }
        if ($search) {
            $query = $query->where(function($q) use ($search) {
                $q->whereLike('u1.real_name', "%{$search}%")
                  ->whereOrLike('u2.real_name', "%{$search}%")
                  ->whereOrLike('u1.username', "%{$search}%")
                  ->whereOrLike('u2.username', "%{$search}%");
            });
        }
        
        $totalCount = $query->count();
        $totalPages = ceil($totalCount / $pageSize);
        $offset = ($page - 1) * $pageSize;
        
        $allowedSortFields = ['transfer_date', 'amount', 'shares'];
        if (!in_array($sortBy, $allowedSortFields)) {
            $sortBy = 'transfer_date';
        }
        $sortOrder = in_array($sortOrder, ['asc', 'desc']) ? $sortOrder : 'desc';
        
        $transfers = $query->field('t.*, u1.real_name as from_name, u2.real_name as to_name')
            ->order('t.' . $sortBy, $sortOrder)
            ->limit($offset, $pageSize)
            ->select()
            ->toArray();
        
        return jsonResponse([
            'transfers' => $transfers,
            'pagination' => [
                'total' => $totalCount,
                'page_size' => $pageSize,
                'current_page' => $page,
                'total_pages' => $totalPages,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages
            ]
        ], 200, '获取成功');
    }
    
    public function getStocks()
    {
        $userId = intval($this->request->get('id', 0));
        
        if ($userId <= 0) {
            return jsonResponse([], 400, '无效的用户ID');
        }
        
        $page = intval($this->request->get('page', 1));
        $pageSize = intval($this->request->get('page_size', 20));
        $search = trim($this->request->get('search', ''));
        $sortBy = $this->request->get('sort_by', 'created_at');
        $sortOrder = $this->request->get('sort_order', 'desc');
        
        $query = Db::table('user_stocks')
            ->where('user_id', $userId);
        
        if ($search) {
            $query = $query->where(function($q) use ($search) {
                $q->whereLike('stock_code', "%{$search}%")
                  ->whereOrLike('stock_name', "%{$search}%");
            });
        }
        
        $totalCount = $query->count();
        $totalPages = ceil($totalCount / $pageSize);
        $offset = ($page - 1) * $pageSize;
        
        $allowedSortFields = ['stock_code', 'stock_name', 'total_shares', 'avg_cost', 'total_cost', 'created_at'];
        if (!in_array($sortBy, $allowedSortFields)) {
            $sortBy = 'created_at';
        }
        $sortOrder = in_array($sortOrder, ['asc', 'desc']) ? $sortOrder : 'desc';
        
        $stocks = $query->order($sortBy, $sortOrder)
            ->limit($offset, $pageSize)
            ->select()
            ->toArray();
        
        return jsonResponse([
            'stocks' => $stocks,
            'pagination' => [
                'total' => $totalCount,
                'page_size' => $pageSize,
                'current_page' => $page,
                'total_pages' => $totalPages,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages
            ]
        ], 200, '获取成功');
    }
    
    public function getFriends()
    {
        $userId = intval($this->request->get('id', 0));
        
        if ($userId <= 0) {
            return jsonResponse([], 400, '无效的用户ID');
        }
        
        $page = intval($this->request->get('page', 1));
        $pageSize = intval($this->request->get('page_size', 20));
        $search = trim($this->request->get('search', ''));
        $status = $this->request->get('status', '');
        $sortBy = $this->request->get('sort_by', 'created_at');
        $sortOrder = $this->request->get('sort_order', 'desc');
        
        $query = Db::table('user_friends')
            ->alias('uf')
            ->leftJoin('users u', 'uf.friend_id = u.id')
            ->where('uf.user_id', $userId);
        
        if ($search) {
            $query = $query->where(function($q) use ($search) {
                $q->whereLike('u.username', "%{$search}%")
                  ->whereOrLike('u.real_name', "%{$search}%")
                  ->whereOrLike('u.phone', "%{$search}%")
                  ->whereOrLike('u.email', "%{$search}%");
            });
        }
        
        if ($status !== '') {
            $query = $query->where('uf.status', $status);
        }
        
        $totalCount = $query->count();
        $totalPages = ceil($totalCount / $pageSize);
        $offset = ($page - 1) * $pageSize;
        
        $allowedSortFields = ['created_at', 'status'];
        if (!in_array($sortBy, $allowedSortFields)) {
            $sortBy = 'created_at';
        }
        $sortOrder = in_array($sortOrder, ['asc', 'desc']) ? $sortOrder : 'desc';
        
        $friends = $query->field('uf.*, u.username as friend_username, u.real_name as friend_real_name, u.avatar as friend_avatar, u.phone as friend_phone, u.email as friend_email')
            ->order('uf.' . $sortBy, $sortOrder)
            ->limit($offset, $pageSize)
            ->select()
            ->toArray();
        
        return jsonResponse([
            'friends' => $friends,
            'pagination' => [
                'total' => $totalCount,
                'page_size' => $pageSize,
                'current_page' => $page,
                'total_pages' => $totalPages,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages
            ]
        ], 200, '获取成功');
    }
    
    public function getOperations()
    {
        $userId = intval($this->request->get('id', 0));
        
        if ($userId <= 0) {
            return jsonResponse([], 400, '无效的用户ID');
        }
        
        $page = intval($this->request->get('page', 1));
        $pageSize = intval($this->request->get('page_size', 20));
        $search = trim($this->request->get('search', ''));
        $operationType = $this->request->get('operation_type', '');
        $dateFrom = trim($this->request->get('date_from', ''));
        $dateTo = trim($this->request->get('date_to', ''));
        $sortBy = $this->request->get('sort_by', 'created_at');
        $sortOrder = $this->request->get('sort_order', 'desc');
        
        $query = Db::table('operation_logs')
            ->where('user_id', $userId);
        
        if ($dateFrom) {
            $query = $query->where('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $query = $query->where('created_at', '<=', $dateTo . ' 23:59:59');
        }
        if ($search) {
            $query = $query->where(function($q) use ($search) {
                $q->whereLike('action', "%{$search}%")
                  ->whereOrLike('details', "%{$search}%");
            });
        }
        if ($operationType !== '') {
            $query = $query->where('action', $operationType);
        }
        
        $totalCount = $query->count();
        $totalPages = ceil($totalCount / $pageSize);
        $offset = ($page - 1) * $pageSize;
        
        $allowedSortFields = ['created_at', 'action'];
        if (!in_array($sortBy, $allowedSortFields)) {
            $sortBy = 'created_at';
        }
        $sortOrder = in_array($sortOrder, ['asc', 'desc']) ? $sortOrder : 'desc';
        
        $logs = $query->order($sortBy, $sortOrder)
            ->limit($offset, $pageSize)
            ->select()
            ->toArray();
        
        $operations = [];
        foreach ($logs as $log) {
            $operation = $this->formatOperationLog($log);
            if ($operation) {
                $operations[] = $operation;
            }
        }
        
        return jsonResponse([
            'operations' => $operations,
            'pagination' => [
                'total' => $totalCount,
                'page_size' => $pageSize,
                'current_page' => $page,
                'total_pages' => $totalPages,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages
            ]
        ], 200, '获取成功');
    }
    
    private function formatOperationLog($log)
    {
        $action = $log['action'];
        $details = $log['details'] ?? '';
        
        // 模块名称映射
        $moduleMap = [
            'auth' => '认证',
            'user' => '用户',
            'settings' => '设置',
            'transfer' => '转账',
            'transfers' => '转账',
            'asset' => '资产',
            'assets' => '资产',
            'friend' => '好友',
            'friends' => '好友',
            'investment' => '投资',
            'investors' => '投资人',
            'personal_invest' => '个人投资',
            'watchlist' => '自选股',
            'stocks' => '股票',
            'net_value' => '净值',
            'admin' => '管理',
            'feedback' => '反馈',
            'file' => '文件',
            'notification' => '通知',
            'chat' => '聊天',
            '' => ''
        ];
        
        $typeMap = [
            // 登录相关
            'login_success' => ['type' => 'login', 'title' => '登录成功', 'icon' => 'bi-box-arrow-in-right', 'color' => 'success'],
            'login_failed' => ['type' => 'login_failed', 'title' => '登录失败', 'icon' => 'bi-exclamation-triangle', 'color' => 'danger'],
            'logout' => ['type' => 'logout', 'title' => '退出登录', 'icon' => 'bi-box-arrow-right', 'color' => 'secondary'],
            'api_login' => ['type' => 'login', 'title' => 'API登录', 'icon' => 'bi-box-arrow-in-right', 'color' => 'success'],
            'send_verify_code' => ['type' => 'verify_code', 'title' => '发送验证码', 'icon' => 'bi-envelope', 'color' => 'info'],
            'verify_code_success' => ['type' => 'verify_code', 'title' => '验证码验证成功', 'icon' => 'bi-check-circle', 'color' => 'success'],
            'reset_password' => ['type' => 'password', 'title' => '重置密码', 'icon' => 'bi-key', 'color' => 'warning'],
            
            // 注册相关
            'register' => ['type' => 'register', 'title' => '注册成功', 'icon' => 'bi-person-plus', 'color' => 'success'],
            
            // 资料相关
            'update_profile' => ['type' => 'update', 'title' => '更新资料', 'icon' => 'bi-pencil', 'color' => 'primary'],
            'change_password' => ['type' => 'password', 'title' => '修改密码', 'icon' => 'bi-key', 'color' => 'warning'],
            'upload_avatar' => ['type' => 'avatar', 'title' => '上传头像', 'icon' => 'bi-person-circle', 'color' => 'info'],
            'bind_phone' => ['type' => 'bind', 'title' => '绑定手机', 'icon' => 'bi-phone', 'color' => 'info'],
            'bind_email' => ['type' => 'bind', 'title' => '绑定邮箱', 'icon' => 'bi-envelope', 'color' => 'info'],
            'set_second_password' => ['type' => 'security', 'title' => '设置二级密码', 'icon' => 'bi-shield-lock', 'color' => 'warning'],
            'change_second_password' => ['type' => 'security', 'title' => '修改二级密码', 'icon' => 'bi-shield-lock', 'color' => 'warning'],
            'send_bind_code' => ['type' => 'verify_code', 'title' => '发送绑定验证码', 'icon' => 'bi-envelope', 'color' => 'info'],
            
            // 资金相关
            'add_transfer' => ['type' => 'transfer', 'title' => '添加转账', 'icon' => 'bi-plus-circle', 'color' => 'success'],
            'delete_transfer' => ['type' => 'delete_transfer', 'title' => '删除转账', 'icon' => 'bi-trash', 'color' => 'danger'],
            'cancel_transfer' => ['type' => 'cancel_transfer', 'title' => '取消转账', 'icon' => 'bi-x-circle', 'color' => 'warning'],
            'confirm_transfer' => ['type' => 'confirm_transfer', 'title' => '确认转账', 'icon' => 'bi-check-circle', 'color' => 'success'],
            'request_delete_transfer' => ['type' => 'request_delete', 'title' => '请求删除转账', 'icon' => 'bi-exclamation-circle', 'color' => 'warning'],
            'confirm_delete_transfer' => ['type' => 'delete_transfer', 'title' => '确认删除转账', 'icon' => 'bi-trash', 'color' => 'danger'],
            'cancel_delete_request' => ['type' => 'cancel', 'title' => '取消删除请求', 'icon' => 'bi-x-circle', 'color' => 'secondary'],
            
            // 资产相关
            'add_asset' => ['type' => 'asset', 'title' => '添加资产', 'icon' => 'bi-plus-circle', 'color' => 'success'],
            'delete_asset' => ['type' => 'delete_asset', 'title' => '删除资产', 'icon' => 'bi-trash', 'color' => 'danger'],
            'merge_asset' => ['type' => 'asset', 'title' => '合并资产', 'icon' => 'bi-layer-forward', 'color' => 'info'],
            
            // 好友相关
            'send_friend_request' => ['type' => 'friend', 'title' => '发送好友请求', 'icon' => 'bi-person-plus', 'color' => 'info'],
            'accept_friend_request' => ['type' => 'friend', 'title' => '接受好友请求', 'icon' => 'bi-person-check', 'color' => 'success'],
            'accept_friend' => ['type' => 'friend', 'title' => '接受好友', 'icon' => 'bi-person-check', 'color' => 'success'],
            'reject_friend_request' => ['type' => 'friend', 'title' => '拒绝好友请求', 'icon' => 'bi-person-x', 'color' => 'danger'],
            'remove_friend' => ['type' => 'delete_friend', 'title' => '删除好友', 'icon' => 'bi-person-dash', 'color' => 'danger'],
            
            // 投资相关
            'edit_investor' => ['type' => 'investment', 'title' => '编辑投资人', 'icon' => 'bi-pencil', 'color' => 'primary'],
            'remove_investor' => ['type' => 'delete_investment', 'title' => '移除投资人', 'icon' => 'bi-trash', 'color' => 'danger'],
            'request_edit_investor' => ['type' => 'investment', 'title' => '请求编辑投资人', 'icon' => 'bi-pencil-square', 'color' => 'info'],
            'confirm_investor_change' => ['type' => 'investment', 'title' => '确认投资人变更', 'icon' => 'bi-check-circle', 'color' => 'success'],
            'reject_change_request' => ['type' => 'investment', 'title' => '拒绝变更请求', 'icon' => 'bi-x-circle', 'color' => 'danger'],
            'cancel_edit_request' => ['type' => 'cancel', 'title' => '取消编辑请求', 'icon' => 'bi-x-circle', 'color' => 'secondary'],
            'confirm_change_request' => ['type' => 'investment', 'title' => '确认变更请求', 'icon' => 'bi-check-circle', 'color' => 'success'],
            
            // 自选股相关
            'add_watchlist' => ['type' => 'watchlist', 'title' => '添加自选股', 'icon' => 'bi-star', 'color' => 'warning'],
            
            // 净值相关
            'auto_generate_net_value' => ['type' => 'net_value', 'title' => '自动生成净值', 'icon' => 'bi-graph-up', 'color' => 'info'],
            
            // 管理员操作
            'admin_add_user' => ['type' => 'admin', 'title' => '添加用户', 'icon' => 'bi-person-plus', 'color' => 'success'],
            'admin_edit_user' => ['type' => 'admin', 'title' => '编辑用户', 'icon' => 'bi-pencil', 'color' => 'primary'],
            'admin_delete_user' => ['type' => 'admin', 'title' => '删除用户', 'icon' => 'bi-trash', 'color' => 'danger'],
            'admin_toggle_user_status' => ['type' => 'admin', 'title' => '切换用户状态', 'icon' => 'bi-toggle-on', 'color' => 'warning'],
            'admin_clear_cache' => ['type' => 'admin', 'title' => '清除缓存', 'icon' => 'bi-trash', 'color' => 'info'],
            'admin_update_settings' => ['type' => 'admin', 'title' => '更新系统设置', 'icon' => 'bi-gear', 'color' => 'primary'],
            'admin_save_oss_config' => ['type' => 'admin', 'title' => '保存OSS配置', 'icon' => 'bi-cloud-upload', 'color' => 'info'],
            'admin_test_oss' => ['type' => 'admin', 'title' => '测试OSS', 'icon' => 'bi-cloud', 'color' => 'info'],
            'admin_test_sms' => ['type' => 'admin', 'title' => '测试短信', 'icon' => 'bi-chat-dots', 'color' => 'info'],
            'admin_test_email' => ['type' => 'admin', 'title' => '测试邮件', 'icon' => 'bi-envelope', 'color' => 'info'],
            
            // 反馈
            'feedback' => ['type' => 'feedback', 'title' => '用户反馈', 'icon' => 'bi-chat-square-text', 'color' => 'secondary'],
        ];
        
        // 获取模块中文名
        $moduleCn = $moduleMap[$log['module'] ?? ''] ?? ($log['module'] ?? '');
        
        if (isset($typeMap[$action])) {
            $info = $typeMap[$action];
            return [
                'type' => $info['type'],
                'title' => $info['title'],
                'description' => $details,
                'time' => $log['created_at'],
                'icon' => $info['icon'],
                'color' => $info['color'],
                'ip' => $log['ip_address'] ?? '',
                'module' => $moduleCn
            ];
        }
        
        // 未知操作类型 - 尝试从action生成标题
        $title = str_replace('_', ' ', $action);
        $title = ucwords($title);
        
        return [
            'type' => 'other',
            'title' => $title,
            'description' => $details,
            'time' => $log['created_at'],
            'icon' => 'bi-circle',
            'color' => 'secondary',
            'ip' => $log['ip_address'] ?? '',
            'module' => $moduleCn
        ];
    }
}
