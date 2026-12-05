<?php

namespace app\controller\admin;

use app\BaseController;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;

class AdminAccess extends BaseController
{
    protected $middleware = [];
    
    public function index()
    {
        $pageTitle = '管理后台验证';
        
        // 检查用户是否已登录
        $userId = Session::get('user_id');
        if (!$userId) {
            return redirect('/login');
        }
        
        // 检查用户是否是管理员
        $user = Db::table('users')->where('id', $userId)->find();
        if (!$user || $user['role'] !== 'admin') {
            return redirect('/');
        }
        
        // 检查是否已经验证过
        if (Session::get('admin_access_verified')) {
            return redirect('/admin');
        }
        
        // 检查是否设置了管理后台密码
        $adminPassword = Db::table('system_config')
            ->where('config_key', 'admin_access_password')
            ->value('config_value');
        
        // 如果没有设置密码，直接进入
        if (empty($adminPassword)) {
            Session::set('admin_access_verified', true);
            return redirect('/admin');
        }
        
        $error = '';
        
        if ($this->request->isPost()) {
            $password = $this->request->post('admin_password', '');
            
            if (empty($password)) {
                $error = '请输入管理后台密码';
            } elseif (!password_verify($password, $adminPassword)) {
                $error = '管理后台密码错误';
            } else {
                Session::set('admin_access_verified', true);
                Session::set('admin_access_time', time()); // 记录验证时间
                return redirect('/admin');
            }
        }
        
        // 设置视图路径
        View::engine()->config([
            'view_path' => app()->getRootPath() . 'app/view/admin/',
        ]);
        
        View::assign([
            'pageTitle' => $pageTitle,
            'error' => $error,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token')
        ]);
        
        return View::fetch('access/index');
    }
}
