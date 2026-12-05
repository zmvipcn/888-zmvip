<?php

namespace app\controller;

use app\BaseController;
use think\facade\Session;
use think\facade\Db;

class QrLogin extends BaseController
{
    protected $middleware = [];
    
    // 生成二维码会话
    public function generate()
    {
        try {
            $sessionId = bin2hex(random_bytes(32));
            
            Db::table('qr_login_sessions')->insert([
                'session_id' => $sessionId,
                'status' => 'pending',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
            
            return json([
                'code' => 200,
                'message' => '生成成功',
                'data' => [
                    'session_id' => $sessionId,
                    'qr_content' => 'qr-login:' . $sessionId
                ]
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 500,
                'message' => '生成失败: ' . $e->getMessage(),
                'data' => []
            ]);
        }
    }
    
    // 查询二维码状态
    public function status($sessionId)
    {
        try {
            $session = Db::table('qr_login_sessions')
                ->where('session_id', $sessionId)
                ->find();
            
            if (!$session) {
                return json([
                    'code' => 404,
                    'message' => '会话不存在',
                    'data' => []
                ]);
            }
            
            // 检查是否过期（5分钟）
            $createdTime = strtotime($session['created_at']);
            if (time() - $createdTime > 300) {
                Db::table('qr_login_sessions')
                    ->where('session_id', $sessionId)
                    ->update(['status' => 'expired', 'updated_at' => date('Y-m-d H:i:s')]);
                return json([
                    'code' => 200,
                    'message' => '二维码已过期',
                    'data' => ['status' => 'expired']
                ]);
            }
            
            $result = [
                'status' => $session['status']
            ];
            
            if ($session['status'] === 'confirmed' && $session['user_id']) {
                $user = Db::table('users')->where('id', $session['user_id'])->find();
                if ($user) {
                    $result['user'] = [
                        'id' => $user['id'],
                        'username' => $user['username'],
                        'real_name' => $user['real_name'],
                        'role' => $user['role']
                    ];
                }
            }
            
            return json([
                'code' => 200,
                'message' => '获取成功',
                'data' => $result
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 500,
                'message' => '查询失败: ' . $e->getMessage(),
                'data' => []
            ]);
        }
    }
    
    // APP扫码确认登录
    public function confirm()
    {
        try {
            if (!$this->request->isPost()) {
                return json([
                    'code' => 405,
                    'message' => '请求方法不允许',
                    'data' => []
                ]);
            }
            
            $sessionId = $this->request->post('session_id', '');
            $userId = intval($this->request->post('user_id', 0));
            
            if (empty($sessionId)) {
                return json([
                    'code' => 400,
                    'message' => '会话ID不能为空',
                    'data' => []
                ]);
            }
            
            if ($userId <= 0) {
                return json([
                    'code' => 400,
                    'message' => '用户ID无效',
                    'data' => []
                ]);
            }
            
            $user = Db::table('users')->where('id', $userId)->where('status', 1)->find();
            if (!$user) {
                return json([
                    'code' => 400,
                    'message' => '用户不存在或已禁用',
                    'data' => []
                ]);
            }
            
            $session = Db::table('qr_login_sessions')
                ->where('session_id', $sessionId)
                ->where('status', 'pending')
                ->find();
            
            if (!$session) {
                return json([
                    'code' => 400,
                    'message' => '会话不存在或已处理',
                    'data' => []
                ]);
            }
            
            // 检查是否过期（5分钟）
            $createdTime = strtotime($session['created_at']);
            if (time() - $createdTime > 300) {
                Db::table('qr_login_sessions')
                    ->where('session_id', $sessionId)
                    ->update(['status' => 'expired', 'updated_at' => date('Y-m-d H:i:s')]);
                return json([
                    'code' => 400,
                    'message' => '二维码已过期',
                    'data' => []
                ]);
            }
            
            Db::table('qr_login_sessions')
                ->where('session_id', $sessionId)
                ->update([
                    'user_id' => $userId,
                    'status' => 'confirmed',
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
            
            return json([
                'code' => 200,
                'message' => '确认成功',
                'data' => []
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 500,
                'message' => '确认失败: ' . $e->getMessage(),
                'data' => []
            ]);
        }
    }
    
    // 网站端执行登录
    public function doLogin($sessionId)
    {
        try {
            $session = Db::table('qr_login_sessions')
                ->where('session_id', $sessionId)
                ->where('status', 'confirmed')
                ->find();
            
            if (!$session || !$session['user_id']) {
                return json([
                    'code' => 400,
                    'message' => '登录未确认',
                    'data' => []
                ]);
            }
            
            $user = Db::table('users')->where('id', $session['user_id'])->where('status', 1)->find();
            if (!$user) {
                return json([
                    'code' => 400,
                    'message' => '用户不存在或已禁用',
                    'data' => []
                ]);
            }
            
            // 设置登录状态
            Session::set('user_id', $user['id']);
            Session::set('username', $user['username']);
            Session::set('role', $user['role']);
            Session::set('real_name', $user['real_name']);
            Session::set('login_time', time());
            
            // 清除管理后台验证状态
            Session::delete('admin_access_verified');
            Session::delete('admin_access_time');
            
            if (!Session::has('csrf_token')) {
                Session::set('csrf_token', bin2hex(random_bytes(32)));
            }
            
            // 将会话标记为已使用
            Db::table('qr_login_sessions')
                ->where('session_id', $sessionId)
                ->update(['updated_at' => date('Y-m-d H:i:s')]);
            
            return json([
                'code' => 200,
                'message' => '登录成功',
                'data' => [
                    'redirect' => '/index',
                    'user' => [
                        'id' => $user['id'],
                        'username' => $user['username'],
                        'role' => $user['role']
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 500,
                'message' => '登录失败: ' . $e->getMessage(),
                'data' => []
            ]);
        }
    }
}
