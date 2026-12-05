<?php

namespace app\controller\admin;

use app\BaseController;
use app\middleware\AdminAuth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;

class Index extends BaseController
{
    protected $middleware = [AdminAuth::class];
    
    public function index()
    {
        $pageTitle = '管理后台';
        $success = '';
        $error = '';
        
        $action = $this->request->post('action');
        if ($this->request->isPost() && $action === 'clear_cache') {
            $cacheDir = root_path() . 'runtime/cache';
            $tempDir = root_path() . 'runtime/temp';
            
            if (is_dir($cacheDir)) {
                $this->deleteDirectory($cacheDir);
                mkdir($cacheDir, 0755, true);
            }
            if (is_dir($tempDir)) {
                $this->deleteDirectory($tempDir);
                mkdir($tempDir, 0755, true);
            }
            
            logOperation('admin_clear_cache', 'admin', '清除系统缓存');
            $success = '缓存清除成功！';
        }
        
        $totalUsers = Db::table('users')->count();
        $activeUsers = Db::table('users')->where('status', 1)->count();
        $totalStocks = Db::table('stocks')->count();
        $totalTransactions = Db::table('transactions')->count();
        
        $recentUsers = Db::table('users')
            ->order('created_at', 'desc')
            ->limit(10)
            ->select()
            ->toArray();
        
        $recentLogs = Db::table('operation_logs')
            ->alias('ol')
            ->leftJoin('users u', 'ol.user_id = u.id')
            ->field('ol.*, u.username, u.real_name')
            ->order('ol.created_at', 'desc')
            ->limit(20)
            ->select()
            ->toArray();
        
        $currentUser = getCurrentUser();
        
        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'totalUsers' => $totalUsers,
            'activeUsers' => $activeUsers,
            'totalStocks' => $totalStocks,
            'totalTransactions' => $totalTransactions,
            'recentUsers' => $recentUsers,
            'recentLogs' => $recentLogs,
            'success' => $success,
            'error' => $error,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token')
        ]);
        
        return View::fetch('index/index');
    }
    
    private function deleteDirectory($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        
        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item == '.' || $item == '..') {
                continue;
            }
            
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                unlink($path);
            }
        }
        
        rmdir($dir);
    }
}
