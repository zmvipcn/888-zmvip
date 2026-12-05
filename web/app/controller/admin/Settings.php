<?php

namespace app\controller\admin;

use app\BaseController;
use app\middleware\AdminAuth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;
use app\model\SystemConfig;
use app\service\VerificationCodeService;

class Settings extends BaseController
{
    protected $middleware = [AdminAuth::class];
    
    public function index()
    {
        $pageTitle = '系统设置';
        
        $action = $this->request->post('action');
        $success = '';
        $error = '';
        
        if ($this->request->isPost() && $action) {
            if ($action === 'update_settings') {
                $settings = $this->request->post('settings', []);
                
                if (empty($error)) {
                    foreach ($settings as $key => $value) {
                        $existing = Db::table('system_config')->where('config_key', $key)->find();
                        
                        if ($existing) {
                            Db::table('system_config')
                                ->where('id', $existing['id'])
                                ->update([
                                    'config_value' => $value,
                                    'updated_at' => date('Y-m-d H:i:s')
                                ]);
                        } else {
                            Db::table('system_config')->insert([
                                'config_key' => $key,
                                'config_value' => $value,
                                'updated_at' => date('Y-m-d H:i:s')
                            ]);
                        }
                    }
                    
                    logOperation('admin_update_settings', 'admin', '更新系统设置');
                    $success = '系统设置更新成功！';
                }
            } elseif ($action === 'update_admin_password') {
                // 处理管理后台密码（仅超级管理员）
                $currentUser = getCurrentUser();
                if ($currentUser['id'] != 1000) {
                    $error = '无权限操作！';
                } else {
                    $clearPassword = $this->request->post('clear_password', '');
                    $adminPassword = trim($this->request->post('admin_access_password', ''));
                    $adminPasswordConfirm = trim($this->request->post('admin_access_password_confirm', ''));
                    
                    if ($clearPassword) {
                        // 清除密码
                        Db::table('system_config')
                            ->where('config_key', 'admin_access_password')
                            ->update(['config_value' => '', 'updated_at' => date('Y-m-d H:i:s')]);
                        logOperation('admin_update_settings', 'admin', '清除管理后台进入密码');
                        $success = '管理后台密码已清除！';
                    } elseif (!empty($adminPassword)) {
                        if ($adminPassword !== $adminPasswordConfirm) {
                            $error = '两次输入的管理后台密码不一致！';
                        } else {
                            $hashedPassword = hashPassword($adminPassword);
                            $existing = Db::table('system_config')->where('config_key', 'admin_access_password')->find();
                            
                            if ($existing) {
                                Db::table('system_config')
                                    ->where('config_key', 'admin_access_password')
                                    ->update(['config_value' => $hashedPassword, 'updated_at' => date('Y-m-d H:i:s')]);
                            } else {
                                Db::table('system_config')->insert([
                                    'config_key' => 'admin_access_password',
                                    'config_value' => $hashedPassword,
                                    'updated_at' => date('Y-m-d H:i:s')
                                ]);
                            }
                            
                            logOperation('admin_update_settings', 'admin', '设置管理后台进入密码');
                            $success = '管理后台密码设置成功！';
                        }
                    } else {
                        $error = '请输入管理后台密码！';
                    }
                }
            } elseif ($action === 'clear_cache') {
                $cacheDir = root_path() . 'runtime/cache';
                if (is_dir($cacheDir)) {
                    $this->deleteDirectory($cacheDir);
                    mkdir($cacheDir, 0755, true);
                }
                logOperation('admin_clear_cache', 'admin', '清除系统缓存');
                $success = '缓存清除成功！';
            }
        }
        
        $configs = Db::table('system_config')->select()->toArray();
        $settings = [];
        foreach ($configs as $config) {
            $settings[$config['config_key']] = $config['config_value'];
        }

        if (!empty($settings['donate_wechat_qr'])) {
            $url = $settings['donate_wechat_qr'];
            if (strpos($url, 'http') !== 0 && strpos($url, '//') !== 0) {
                $url = $this->request->domain() . '/' . ltrim($url, '/');
            }
            $settings['donate_wechat_qr'] = $url;
        }
        if (!empty($settings['donate_alipay_qr'])) {
            $url = $settings['donate_alipay_qr'];
            if (strpos($url, 'http') !== 0 && strpos($url, '//') !== 0) {
                $url = $this->request->domain() . '/' . ltrim($url, '/');
            }
            $settings['donate_alipay_qr'] = $url;
        }
        
        $currentUser = getCurrentUser();
        
        // 从 Session 获取提示信息
        if (Session::has('success')) {
            $success = Session::pull('success');
        }
        if (Session::has('error')) {
            $error = Session::pull('error');
        }
        
        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'settings' => $settings,
            'success' => $success,
            'error' => $error,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token')
        ]);
        
        return View::fetch('settings/index');
    }
    
    public function updateAdminPassword()
    {
        if (!$this->request->isPost()) {
            return redirect('/admin/settings');
        }
        
        $error = '';
        $success = '';
        
        // 处理管理后台密码（仅超级管理员）
        $currentUser = getCurrentUser();
        if ($currentUser['id'] != 1000) {
            Session::set('error', '无权限操作！');
            return redirect('/admin/settings');
        }
        
        $clearPassword = $this->request->post('clear_password', '');
        $adminPassword = trim($this->request->post('admin_access_password', ''));
        $adminPasswordConfirm = trim($this->request->post('admin_access_password_confirm', ''));
        
        if ($clearPassword) {
            // 清除密码
            Db::table('system_config')
                ->where('config_key', 'admin_access_password')
                ->update(['config_value' => '', 'updated_at' => date('Y-m-d H:i:s')]);
            logOperation('admin_update_settings', 'admin', '清除管理后台进入密码');
            Session::set('success', '管理后台密码已清除！');
        } elseif (!empty($adminPassword)) {
            if ($adminPassword !== $adminPasswordConfirm) {
                Session::set('error', '两次输入的管理后台密码不一致！');
            } else {
                $hashedPassword = hashPassword($adminPassword);
                $existing = Db::table('system_config')->where('config_key', 'admin_access_password')->find();
                
                if ($existing) {
                    Db::table('system_config')
                        ->where('config_key', 'admin_access_password')
                        ->update(['config_value' => $hashedPassword, 'updated_at' => date('Y-m-d H:i:s')]);
                } else {
                    Db::table('system_config')->insert([
                        'config_key' => 'admin_access_password',
                        'config_value' => $hashedPassword,
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                }
                
                logOperation('admin_update_settings', 'admin', '设置管理后台进入密码');
                Session::set('success', '管理后台密码设置成功！');
            }
        } else {
            Session::set('error', '请输入管理后台密码！');
        }
        
        return redirect('/admin/settings');
    }
    
    public function testSms()
    {
        if (!$this->request->isPost()) {
            return jsonResponse([], 405, '请求方法不允许');
        }
        
        $phone = $this->request->post('phone', '');
        
        if (empty($phone)) {
            return jsonResponse([], 400, '请输入测试手机号');
        }
        
        if (!preg_match('/^1[3-9]\d{9}$/', $phone)) {
            return jsonResponse([], 400, '手机号格式不正确');
        }
        
        $codeService = new VerificationCodeService();
        $testCode = '123456';
        
        $result = $codeService->sendSmsCode($phone, $testCode);
        
        if ($result['success']) {
            logOperation('admin_test_sms', 'admin', '测试短信发送到：' . substr($phone, 0, 3) . '****' . substr($phone, -4));
            return jsonResponse([], 200, '短信发送成功，请查收');
        } else {
            return jsonResponse([], 500, $result['message']);
        }
    }
    
    public function testEmail()
    {
        if (!$this->request->isPost()) {
            return jsonResponse([], 405, '请求方法不允许');
        }
        
        $email = $this->request->post('email', '');
        
        if (empty($email)) {
            return jsonResponse([], 400, '请输入测试邮箱');
        }
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return jsonResponse([], 400, '邮箱格式不正确');
        }
        
        $codeService = new VerificationCodeService();
        $testCode = '123456';
        
        $result = $codeService->sendEmailCode($email, $testCode);
        
        if ($result['success']) {
            logOperation('admin_test_email', 'admin', '测试邮件发送到：' . $email);
            return jsonResponse([], 200, '邮件发送成功，请查收');
        } else {
            return jsonResponse([], 500, $result['message']);
        }
    }
    
    public function saveOssConfig()
    {
        if (!$this->request->isPost()) {
            return jsonResponse([], 405, '请求方法不允许');
        }
        
        $provider = $this->request->post('provider', 'aliyun');
        $accessKey = $this->request->post('access_key', '');
        $secretKey = $this->request->post('secret_key', '');
        $bucket = $this->request->post('bucket', '');
        $endpoint = $this->request->post('endpoint', '');
        $region = $this->request->post('region', '');
        $isDefault = intval($this->request->post('is_default', 0));
        $status = intval($this->request->post('status', 1));
        
        if (empty($accessKey) || empty($secretKey) || empty($bucket) || empty($endpoint)) {
            return jsonResponse([], 400, '请填写完整的OSS配置信息');
        }
        
        $existing = Db::table('oss_config')->where('provider', $provider)->find();
        
        if ($isDefault) {
            Db::table('oss_config')->where('is_default', 1)->update(['is_default' => 0]);
        }
        
        $encryptedSecretKey = \app\service\OssService::encrypt($secretKey);
        
        if ($existing) {
            Db::table('oss_config')->where('id', $existing['id'])->update([
                'access_key' => $accessKey,
                'secret_key' => $encryptedSecretKey,
                'bucket' => $bucket,
                'endpoint' => $endpoint,
                'region' => $region,
                'is_default' => $isDefault,
                'status' => $status,
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        } else {
            Db::table('oss_config')->insert([
                'provider' => $provider,
                'access_key' => $accessKey,
                'secret_key' => $encryptedSecretKey,
                'bucket' => $bucket,
                'endpoint' => $endpoint,
                'region' => $region,
                'is_default' => $isDefault,
                'status' => $status,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        }
        
        logOperation('admin_save_oss_config', 'admin', '保存OSS配置：' . $provider);
        return jsonResponse([], 200, 'OSS配置保存成功');
    }
    
    public function getOssConfig()
    {
        $provider = $this->request->get('provider', 'aliyun');
        
        $config = Db::table('oss_config')->where('provider', $provider)->find();
        
        if ($config) {
            $config['secret_key'] = \app\service\OssService::decrypt($config['secret_key']);
            return jsonResponse(['config' => $config], 200, '获取成功');
        }
        
        return jsonResponse(['config' => null], 200, '未配置');
    }
    
    public function testOss()
    {
        if (!$this->request->isPost()) {
            return jsonResponse([], 405, '请求方法不允许');
        }
        
        $provider = $this->request->post('provider', 'aliyun');
        
        $config = Db::table('oss_config')->where('provider', $provider)->where('status', 1)->find();
        
        if (!$config) {
            return jsonResponse([], 400, 'OSS未配置');
        }
        
        $config['secret_key'] = \app\service\OssService::decrypt($config['secret_key']);
        
        try {
            if ($provider === 'aliyun') {
                $result = $this->testAliyunOss($config);
                if ($result['success']) {
                    logOperation('admin_test_oss', 'admin', '测试OSS连接：' . $provider);
                    return jsonResponse([], 200, 'OSS连接测试成功');
                } else {
                    return jsonResponse([], 500, '连接失败：' . $result['message']);
                }
            } else {
                return jsonResponse([], 200, '配置已保存，腾讯云COS暂不支持在线测试');
            }
        } catch (\Exception $e) {
            return jsonResponse([], 500, '连接失败：' . $e->getMessage());
        }
    }
    
    private function testAliyunOss($config)
    {
        $accessKeyId = $config['access_key'];
        $accessKeySecret = $config['secret_key'];
        $bucket = $config['bucket'];
        $endpoint = $config['endpoint'];
        
        $date = gmdate('D, d M Y H:i:s \\G\\M\\T');
        $resource = '/' . $bucket . '/';
        
        $signatureString = "GET\n\n\n" . $date . "\n" . $resource;
        $signature = base64_encode(hash_hmac('sha1', $signatureString, $accessKeySecret, true));
        $authorization = 'OSS ' . $accessKeyId . ':' . $signature;
        
        $url = 'https://' . $bucket . '.' . $endpoint . '/';
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Date: ' . $date,
            'Authorization: ' . $authorization
        ]);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        
        if ($error) {
            return ['success' => false, 'message' => $error];
        }
        
        if ($httpCode >= 200 && $httpCode < 300) {
            return ['success' => true];
        }
        
        if ($httpCode == 403) {
            return ['success' => false, 'message' => '认证失败，请检查AccessKey'];
        }
        
        if ($httpCode == 404) {
            return ['success' => false, 'message' => 'Bucket不存在'];
        }
        
        return ['success' => false, 'message' => 'HTTP错误码：' . $httpCode];
    }
    
    public function getSystemInfo()
    {
        try {
            $info = [];
            
            $info['site_url'] = $this->request->domain();
            $info['site_name'] = defined('SITE_NAME') ? SITE_NAME : '炒股记录管理系统';
            $info['php_version'] = PHP_VERSION;
            $info['thinkphp_version'] = \think\facade\App::version();
            $info['server_software'] = $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown';
            $info['mysql_version'] = Db::query('SELECT VERSION() as version')[0]['version'] ?? 'Unknown';
            $info['upload_max_filesize'] = ini_get('upload_max_filesize');
            $info['post_max_size'] = ini_get('post_max_size');
            $info['memory_limit'] = ini_get('memory_limit');
            $info['max_execution_time'] = ini_get('max_execution_time');
            $info['server_time'] = date('Y-m-d H:i:s');
            $info['server_os'] = PHP_OS;
            $info['server_ip'] = $_SERVER['SERVER_ADDR'] ?? gethostbyname(gethostname());
            
            try {
                $keyRecord = Db::table('system_keys')->where('key_name', 'file_encryption_key')->find();
                if ($keyRecord) {
                    $info['encryption_key_created'] = $keyRecord['created_at'];
                    $info['encryption_key_type'] = $keyRecord['key_type'];
                }
            } catch (\Exception $e) {
                $info['encryption_key_created'] = '-';
                $info['encryption_key_type'] = 'AES-256-CBC';
            }
            
            try {
                $ossConfig = Db::table('oss_config')->where('status', 1)->select()->toArray();
                $info['oss_configs'] = [];
                foreach ($ossConfig as $oss) {
                    $info['oss_configs'][] = [
                        'provider' => $oss['provider'],
                        'bucket' => $oss['bucket'],
                        'endpoint' => $oss['endpoint'] ?? '',
                        'is_default' => $oss['is_default'],
                        'status' => $oss['status']
                    ];
                }
            } catch (\Exception $e) {
                $info['oss_configs'] = [];
            }
            
            $info['api_endpoints'] = [
                '用户登录' => '/api/login',
                '用户注销' => '/api/logout',
                '检查登录' => '/api/checkLogin',
                '获取用户信息' => '/api/user-info',
                '资产列表' => '/api/assets',
                '添加资产' => '/api/assets (POST)',
                '收益率图表' => '/api/assets/getReturnChart',
                '净值图表' => '/api/index/getNetValueChart',
                '划转记录' => '/api/transfers',
                '好友列表' => '/api/friends/getFriendList',
                '聊天消息' => '/api/friends/getMessages',
                '发送消息' => '/api/friends/sendMessage',
                '未读消息数' => '/api/friends/getUnreadCount',
                '通知列表' => '/api/notifications',
                'APP信息' => '/api/help/getAppInfo'
            ];
            
            try {
                $info['database_tables'] = [];
                $tables = Db::query('SHOW TABLES');
                $tableName = 'Tables_in_' . config('database.connections.mysql.database');
                foreach ($tables as $table) {
                    $info['database_tables'][] = $table[$tableName];
                }
            } catch (\Exception $e) {
                $info['database_tables'] = [];
            }
            
            $info['directories'] = [
                '上传目录' => root_path('public') . 'uploads',
                '缓存目录' => root_path() . 'runtime/cache',
                '日志目录' => root_path() . 'runtime/log',
                '配置目录' => root_path() . 'config'
            ];
            
            try {
                $info['statistics'] = [
                    'users' => Db::table('users')->count(),
                    'admins' => Db::table('users')->where('role', 'admin')->count(),
                    'friends' => Db::table('user_friends')->where('status', 'accepted')->count(),
                    'messages' => Db::table('chat_messages')->count(),
                    'unread_messages' => Db::table('chat_messages')->where('is_read', 0)->count(),
                    'assets' => Db::table('daily_assets')->count(),
                    'transfers' => Db::table('transfers')->count(),
                    'files' => Db::table('file_management')->count(),
                    'feedback' => Db::table('feedback')->count(),
                    'login_logs' => Db::table('login_logs')->count(),
                ];
            } catch (\Exception $e) {
                $info['statistics'] = [
                    'users' => 0,
                    'admins' => 0,
                    'friends' => 0,
                    'messages' => 0,
                    'unread_messages' => 0,
                    'assets' => 0,
                    'transfers' => 0,
                    'files' => 0,
                    'feedback' => 0,
                    'login_logs' => 0,
                ];
            }
            
            try {
                $info['database_size'] = $this->getDatabaseSize();
            } catch (\Exception $e) {
                $info['database_size'] = '-';
            }
            
            try {
                $info['app_versions'] = Db::table('app_versions')
                    ->order('created_at', 'desc')
                    ->select()
                    ->toArray();
                
                $info['app_latest'] = Db::table('app_versions')
                    ->where('status', 1)
                    ->order('created_at', 'desc')
                    ->find();
            } catch (\Exception $e) {
                $info['app_versions'] = [];
                $info['app_latest'] = null;
            }
            
            $info['js_api_info'] = [
                'APP下载' => '/help/getAppInfo',
                'APP下载文件' => '/help/downloadApp',
                '检查更新' => '/api/help/getAppInfo',
                '下载最新版' => '/api/help/downloadApp'
            ];
            
            try {
                $uploadDir = root_path('public') . 'uploads';
                $info['upload_dir_size'] = $this->getDirSize($uploadDir);
            } catch (\Exception $e) {
                $info['upload_dir_size'] = '-';
            }
            
            return jsonResponse($info, 200, '获取成功');
        } catch (\Exception $e) {
            return jsonResponse([], 500, '获取失败: ' . $e->getMessage() . ' (Line: ' . $e->getLine() . ')');
        }
    }
    
    private function getDatabaseSize()
    {
        $database = config('database.connections.mysql.database');
        $result = Db::query("SELECT SUM(data_length + index_length) as size FROM information_schema.tables WHERE table_schema = ?", [$database]);
        $size = $result[0]['size'] ?? 0;
        return $this->formatSize($size);
    }
    
    private function getDirSize($dir)
    {
        if (!is_dir($dir)) {
            return '0 B';
        }
        
        $size = $this->calculateDirSize($dir);
        return $this->formatSize($size);
    }
    
    private function calculateDirSize($dir)
    {
        if (!is_dir($dir)) {
            return 0;
        }
        
        $size = 0;
        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item == '.' || $item == '..') {
                continue;
            }
            
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $size += $this->calculateDirSize($path);
            } else {
                $size += filesize($path);
            }
        }
        
        return $size;
    }
    
    private function formatSize($bytes)
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }
        return round($bytes, 2) . ' ' . $units[$i];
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

    private static function convertInternalToPublicUrl($url)
    {
        if (empty($url) || strpos($url, 'http') !== 0) {
            return $url;
        }
        if (strpos($url, '-internal.aliyuncs.com') !== false || strpos($url, '-internal.oss-cn-') !== false) {
            $url = str_replace('-internal.aliyuncs.com', '.aliyuncs.com', $url);
            $url = str_replace('-internal.oss-cn-', '.oss-cn-', $url);
        }
        return $url;
    }
}
