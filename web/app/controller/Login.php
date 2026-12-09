<?php

namespace app\controller;

use app\BaseController;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;
use think\facade\Cookie;
use app\model\Users;
use app\service\MmAuthService;
use app\service\VerificationCodeService;

class Login extends BaseController
{
    protected $middleware = [];
    
    public function index()
    {
        if (Session::has('user_id') && !empty(Session::get('user_id'))) {
            return redirect(url('index/index'));
        }
        
        $logout = $this->request->get('logout');
        $error = $this->request->get('error');
        
        if (!Session::has('csrf_token')) {
            Session::set('csrf_token', bin2hex(random_bytes(32)));
        }
        
        $rememberedUsername = '';
        $rememberedPassword = '';
        $rememberChecked = false;
        
        $rememberPreference = Cookie::get('remember_preference');
        
        if ($rememberPreference === '1') {
            $rememberChecked = true;
        }
        
        if (Cookie::has('remember_username')) {
            $rememberedUsername = Cookie::get('remember_username');
            $rememberedPassword = Cookie::get('remember_password') ? base64_decode(Cookie::get('remember_password')) : '';
        }
        
        View::assign([
            'logout' => $logout,
            'error' => $error,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token'),
            'remembered_username' => $rememberedUsername,
            'remembered_password' => $rememberedPassword,
            'remember_checked' => $rememberChecked
        ]);
        
        // 获取系统配置
        $configs = Db::table('system_config')->select()->toArray();
        $settings = [];
        foreach ($configs as $config) {
            $settings[$config['config_key']] = $config['config_value'];
        }
        
        // 获取当前年份
        $currentYear = date('Y');
        $icpStartYear = $settings['icp_start_year'] ?? $currentYear;
        $yearRange = $icpStartYear == $currentYear ? $currentYear : $icpStartYear . '-' . $currentYear;
        
        // 解析登录页特性列表
        $loginFeatures = [];
        if (!empty($settings['login_page_features'])) {
            $lines = explode("\n", $settings['login_page_features']);
            foreach ($lines as $line) {
                $line = trim($line);
                if (!empty($line)) {
                    $parts = explode('|', $line, 2);
                    if (count($parts) == 2) {
                        $loginFeatures[] = [
                            'icon' => trim($parts[0]),
                            'text' => trim($parts[1])
                        ];
                    }
                }
            }
        }
        
        // 默认特性列表
        if (empty($loginFeatures)) {
            $loginFeatures = [
                ['icon' => 'bi-graph-up', 'text' => '实时股票行情追踪'],
                ['icon' => 'bi-calculator', 'text' => '投资收益分析'],
                ['icon' => 'bi-wallet2', 'text' => '资金流水管理'],
                ['icon' => 'bi-people', 'text' => '多用户协作功能']
            ];
        }
        
        View::assign([
            'settings' => $settings,
            'year_range' => $yearRange,
            'login_features' => $loginFeatures
        ]);
        
        return View::fetch('login/index');
    }
    
    public function doLogin()
    {
        if (!$this->request->isPost()) {
            return jsonResponse([], 405, '请求方法不允许');
        }
        
        $account = sanitizeInput($this->request->post('username', ''));
        $password = $this->request->post('password', '');
        
        if (empty($account)) {
            return jsonResponse([], 400, '请输入账号');
        }
        
        if (empty($password)) {
            return jsonResponse([], 400, '请输入密码');
        }
        
        $authService = new MmAuthService();
        $result = $authService->login($account, $password);
        if (($result['ok'] ?? false) !== true) {
            logOperation('login_failed', 'auth', "用户中心登录失败：{$account}");
            return jsonResponse([], 400, (string) ($result['message'] ?? '账号或密码错误'));
        }
        $user = $result['user'];
        
        Session::regenerate();
        Session::set('user_id', $user->id);
        Session::set('username', $user->username);
        Session::set('role', $user->role);
        Session::set('real_name', $user->real_name);
        Session::set('login_time', time());
        Session::set('mm_uid', (int) $user->mm_uid);
        Session::set('mm_token', $result['token']);
        Session::set('mm_expires_at', $result['expires_at']);
        
        // 清除管理后台验证状态
        Session::delete('admin_access_verified');
        Session::delete('admin_access_time');
        
        $remember = $this->request->post('remember', '');
        if ($remember) {
            Cookie::set('remember_username', $account, 86400 * 30);
            Cookie::set('remember_password', base64_encode($password), 86400 * 30);
            Cookie::set('remember_preference', '1', 86400 * 365);
        } else {
            Cookie::delete('remember_username');
            Cookie::delete('remember_password');
            Cookie::set('remember_preference', '0', 86400 * 365);
        }
        
        if (!Session::has('csrf_token')) {
            Session::set('csrf_token', bin2hex(random_bytes(32)));
        }
        
        logOperation('login_success', 'auth', "用户登录：{$user->username}");
        
        return jsonResponse([
            'redirect' => '/index',
            'user' => [
                'id' => $user->id,
                'username' => $user->username,
                'role' => $user->role
            ]
        ], 200, '登录成功');
    }
    
    public function logout()
    {
        logOperation('logout', 'auth', '用户退出');
        $token = (string) Session::get('mm_token', '');
        if ($token !== '') {
            try {
                (new \app\service\MmOpenApiService())->logout($token);
            } catch (\Exception $e) {
            }
        }
        Session::delete('user_id');
        Session::delete('username');
        Session::delete('role');
        Session::delete('real_name');
        Session::delete('login_time');
        Session::delete('csrf_token');
        Session::delete('mm_uid');
        Session::delete('mm_token');
        Session::delete('mm_expires_at');
        return redirect(url('login') . '?logout=1');
    }
    
    public function forgotPassword()
    {
        if (!Session::has('csrf_token')) {
            Session::set('csrf_token', bin2hex(random_bytes(32)));
        }
        
        $step = $this->request->get('step', 1);
        $error = '';
        $success = '';
        $userData = Session::get('reset_user_data', []);
        
        View::assign([
            'step' => $step,
            'error' => $error,
            'success' => $success,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token'),
            'userData' => $userData
        ]);
        
        return View::fetch('login/forgot_password');
    }
    
    public function sendVerifyCode()
    {
        if (!$this->request->isPost()) {
            return jsonResponse([], 405, '请求方法不允许');
        }
        
        $account = sanitizeInput($this->request->post('account', ''));
        $type = $this->request->post('type', 'phone');
        
        if (empty($account)) {
            return jsonResponse([], 400, '请输入账号');
        }
        
        $user = null;
        $target = null;
        
        if ($type === 'phone') {
            $user = Db::table('users')
                ->where('phone', $account)
                ->where('status', 1)
                ->find();
            $target = $account;
        } else {
            $user = Db::table('users')
                ->where('email', $account)
                ->where('status', 1)
                ->find();
            $target = $account;
        }
        
        if (!$user) {
            return jsonResponse([], 400, '该账号未注册或已被禁用');
        }
        
        $codeService = new VerificationCodeService();
        
        if (!$codeService->canResend($type, $target)) {
            $waitTime = $codeService->getResendWaitTime($type, $target);
            return jsonResponse([], 400, "请等待 {$waitTime} 秒后再发送");
        }
        
        $code = $codeService->generateCode($type, $target, $user['id']);
        
        $result = null;
        if ($type === 'phone') {
            $result = $codeService->sendSmsCode($target, $code);
        } else {
            $result = $codeService->sendEmailCode($target, $code);
        }
        
        if (!$result || !$result['success']) {
            return jsonResponse([], 500, $result['message'] ?? '验证码发送失败，请稍后重试');
        }
        
        Session::set('reset_user_data', [
            'user_id' => $user['id'],
            'username' => $user['username'],
            'type' => $type,
            'target' => $target,
            'masked_target' => $type === 'phone' 
                ? substr($target, 0, 3) . '****' . substr($target, -4)
                : substr($target, 0, 3) . '***@' . explode('@', $target)[1] ?? ''
        ]);
        
        logOperation('send_verify_code', 'auth', "发送验证码到 {$type}: {$target}");
        
        return jsonResponse([
            'message' => '验证码已发送',
            'masked_target' => $type === 'phone' 
                ? substr($target, 0, 3) . '****' . substr($target, -4)
                : substr($target, 0, 3) . '***@' . explode('@', $target)[1] ?? ''
        ], 200, '发送成功');
    }
    
    public function verifyCode()
    {
        if (!$this->request->isPost()) {
            return jsonResponse([], 405, '请求方法不允许');
        }
        
        $code = $this->request->post('code', '');
        
        $userData = Session::get('reset_user_data');
        
        if (!$userData) {
            return jsonResponse([], 400, '会话已过期，请重新开始');
        }
        
        if (empty($code) || strlen($code) !== 6) {
            return jsonResponse([], 400, '请输入6位验证码');
        }
        
        $codeService = new VerificationCodeService();
        
        if (!$codeService->verifyCode($userData['type'], $userData['target'], $code)) {
            return jsonResponse([], 400, '验证码错误或已过期');
        }
        
        Session::set('reset_verified', true);
        
        logOperation('verify_code_success', 'auth', "验证码验证成功，用户ID: {$userData['user_id']}");
        
        return jsonResponse(['message' => '验证成功'], 200, '验证成功');
    }
    
    public function resetPassword()
    {
        if (!$this->request->isPost()) {
            return jsonResponse([], 405, '请求方法不允许');
        }
        
        $newPassword = $this->request->post('new_password', '');
        $confirmPassword = $this->request->post('confirm_password', '');
        
        $userData = Session::get('reset_user_data');
        $verified = Session::get('reset_verified');
        
        if (!$userData || !$verified) {
            return jsonResponse([], 400, '会话已过期，请重新开始');
        }
        
        if (!validatePassword($newPassword)) {
            return jsonResponse([], 400, '密码必须是 8-16 位字母和数字的组合');
        }
        
        if ($newPassword !== $confirmPassword) {
            return jsonResponse([], 400, '两次输入的密码不一致');
        }
        
        Db::table('users')
            ->where('id', $userData['user_id'])
            ->update([
                'password' => hashPassword($newPassword),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        
        logOperation('reset_password', 'auth', "密码重置成功，用户ID: {$userData['user_id']}");
        
        Session::delete('reset_user_data');
        Session::delete('reset_verified');
        
        return jsonResponse(['redirect' => url('login/index')->build()], 200, '密码重置成功，请使用新密码登录');
    }
}
