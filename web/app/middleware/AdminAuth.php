<?php

namespace app\middleware;

use think\facade\Session;
use think\facade\View;
use think\facade\Db;

class AdminAuth
{
    public function handle($request, \Closure $next)
    {
        if (!Session::has('user_id') || empty(Session::get('user_id'))) {
            if ($request->isAjax()) {
                return jsonResponse([
                    'code' => 401,
                    'message' => '请先登录',
                    'data' => ['redirect' => '/login']
                ]);
            }
            return redirect('/login');
        }
        
        if (Session::get('role') !== 'admin') {
            if ($request->isAjax()) {
                return jsonResponse([
                    'code' => 403,
                    'message' => '无权访问',
                    'data' => []
                ]);
            }
            return redirect(url('index/index'));
        }
        
        // 检查管理后台密码验证
        $adminPassword = Db::table('system_config')
            ->where('config_key', 'admin_access_password')
            ->value('config_value');
        
        // 如果设置了管理后台密码，检查是否已验证
        if (!empty($adminPassword)) {
            $currentPath = $request->pathinfo();
            
            // 排除验证页面本身
            if (strpos($currentPath, 'admin-access') === false) {
                $verified = Session::get('admin_access_verified');
                $verifyTime = Session::get('admin_access_time');
                
                // 检查是否已验证且未超过6小时
                $needVerify = false;
                if (!$verified) {
                    $needVerify = true;
                } elseif ($verifyTime && (time() - $verifyTime > 6 * 3600)) {
                    // 超过6小时，需要重新验证
                    $needVerify = true;
                    // 清除过期的验证状态
                    Session::delete('admin_access_verified');
                    Session::delete('admin_access_time');
                }
                
                if ($needVerify) {
                    if ($request->isAjax()) {
                        return jsonResponse([
                            'code' => 403,
                            'message' => '需要验证管理后台密码',
                            'data' => ['redirect' => '/admin-access']
                        ]);
                    }
                    return redirect('/admin-access');
                }
                
                // 更新最后活动时间（每次请求都更新，保持6小时内有活动不退出）
                Session::set('admin_access_time', time());
            }
        }
        
        // 设置admin模块的视图路径
        View::engine()->config([
            'view_path' => app()->getRootPath() . 'app/view/admin/',
        ]);
        
        return $next($request);
    }
}
