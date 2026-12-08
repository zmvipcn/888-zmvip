<?php

namespace app\controller;

use app\BaseController;
use app\middleware\Auth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;

class Feedback extends BaseController
{
    protected $middleware = [Auth::class];
    
    public function index()
    {
        $userId = Session::get('user_id');
        $currentUser = Db::table('users')->where('id', $userId)->find();
        $isAdmin = ($currentUser['role'] ?? '') === 'admin';
        
        if ($isAdmin) {
            $feedbackList = Db::table('feedback')
                ->alias('f')
                ->leftJoin('users u', 'f.user_id = u.id')
                ->field('f.*, u.username, u.real_name')
                ->order('f.created_at', 'desc')
                ->select()
                ->toArray();
        } else {
            $feedbackList = Db::table('feedback')
                ->alias('f')
                ->leftJoin('users u', 'f.user_id = u.id')
                ->field('f.*, u.username, u.real_name')
                ->where('f.user_id', $userId)
                ->order('f.created_at', 'desc')
                ->select()
                ->toArray();
        }
        
        if (!Session::has('csrf_token')) {
            Session::set('csrf_token', bin2hex(random_bytes(32)));
        }
        
        View::assign([
            'pageTitle' => '帮助与反馈',
            'currentUser' => $currentUser,
            'feedbackList' => $feedbackList,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token'),
            'isAdmin' => $isAdmin
        ]);
        
        return View::fetch('feedback/index');
    }
    
    public function submit()
    {
        if (!$this->request->isPost()) {
            return json(['code' => 400, 'msg' => '请求方式错误']);
        }
        
        $userId = Session::get('user_id');
        $title = trim($this->request->post('title', ''));
        $content = trim($this->request->post('content', ''));
        $type = $this->request->post('type', 'other');
        
        if (empty($title)) {
            return json(['code' => 400, 'msg' => '请填写反馈标题']);
        }
        
        if (empty($content)) {
            return json(['code' => 400, 'msg' => '请填写反馈内容']);
        }
        
        if (!in_array($type, ['bug', 'suggestion', 'question', 'other'])) {
            $type = 'other';
        }
        
        try {
            $feedbackId = Db::table('feedback')->insertGetId([
                'user_id' => $userId,
                'title' => $title,
                'content' => $content,
                'type' => $type,
                'status' => 'pending',
                'created_at' => date('Y-m-d H:i:s')
            ]);
            
            $user = Db::table('users')->where('id', $userId)->find();
            $typeName = $this->getTypeName($type);
            $userName = $user['real_name'] ?? $user['username'] ?? '用户';
            
            $admins = Db::table('users')->where('role', 'admin')->select()->toArray();
            foreach ($admins as $admin) {
                Db::table('notifications')->insert([
                    'user_id' => $admin['id'],
                    'title' => '新的用户反馈',
                    'content' => "用户 {$userName}（ID: {$userId}）提交了新的反馈：\n标题：{$title}\n类型：{$typeName}",
                    'type' => 'feedback',
                    'link' => '/feedback/detail?id=' . $feedbackId,
                    'is_read' => 0,
                    'created_at' => date('Y-m-d H:i:s')
                ]);
            }
            
            try {
                $contact = trim((string) ($user['phone'] ?? ''));
                if ($contact === '') {
                    $contact = trim((string) ($user['email'] ?? ''));
                }
                $mmType = match ($type) {
                    'bug' => 'bug',
                    'suggestion' => 'feature',
                    default => 'other',
                };
                (new \app\service\MmOpenApiService())->feedback(
                    '【' . $title . "】\n" . $content,
                    $contact,
                    $mmType
                );
            } catch (\Throwable $e) {
            }
            
            return json(['code' => 200, 'msg' => '反馈提交成功，我们会尽快处理']);
        } catch (\Exception $e) {
            return json(['code' => 500, 'msg' => '提交失败：' . $e->getMessage()]);
        }
    }
    
    public function detail()
    {
        $userId = Session::get('user_id');
        $id = intval($this->request->get('id', 0));
        
        if ($id <= 0) {
            return redirect('/feedback');
        }
        
        $currentUser = Db::table('users')->where('id', $userId)->find();
        $isAdmin = ($currentUser['role'] ?? '') === 'admin';
        
        $query = Db::table('feedback')
            ->alias('f')
            ->leftJoin('users u', 'f.user_id = u.id')
            ->field('f.*, u.username, u.real_name')
            ->where('f.id', $id);
        
        if (!$isAdmin) {
            $query->where('f.user_id', $userId);
        }
        
        $feedback = $query->find();
        
        if (!$feedback) {
            return redirect('/feedback');
        }
        
        View::assign([
            'pageTitle' => '反馈详情',
            'currentUser' => $currentUser,
            'feedback' => $feedback,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token'),
            'isAdmin' => $isAdmin
        ]);
        
        return View::fetch('feedback/detail');
    }
    
    public function close()
    {
        if (!$this->request->isPost()) {
            return json(['code' => 400, 'msg' => '请求方式错误']);
        }
        
        $userId = Session::get('user_id');
        $id = intval($this->request->post('id', 0));
        
        if ($id <= 0) {
            return json(['code' => 400, 'msg' => '参数错误']);
        }
        
        $currentUser = Db::table('users')->where('id', $userId)->find();
        $isAdmin = ($currentUser['role'] ?? '') === 'admin';
        
        $query = Db::table('feedback')->where('id', $id);
        if (!$isAdmin) {
            $query->where('user_id', $userId);
        }
        
        $feedback = $query->find();
        if (!$feedback) {
            return json(['code' => 404, 'msg' => '反馈不存在']);
        }
        
        try {
            Db::table('feedback')->where('id', $id)->update([
                'status' => 'closed',
                'updated_at' => date('Y-m-d H:i:s')
            ]);
            
            return json(['code' => 200, 'msg' => '反馈已关闭']);
        } catch (\Exception $e) {
            return json(['code' => 500, 'msg' => '操作失败：' . $e->getMessage()]);
        }
    }
    
    public function delete()
    {
        if (!$this->request->isPost()) {
            return json(['code' => 400, 'msg' => '请求方式错误']);
        }
        
        $userId = Session::get('user_id');
        $id = intval($this->request->post('id', 0));
        
        if ($id <= 0) {
            return json(['code' => 400, 'msg' => '参数错误']);
        }
        
        $currentUser = Db::table('users')->where('id', $userId)->find();
        $isAdmin = ($currentUser['role'] ?? '') === 'admin';
        
        $query = Db::table('feedback')->where('id', $id);
        if (!$isAdmin) {
            $query->where('user_id', $userId);
        }
        
        $feedback = $query->find();
        if (!$feedback) {
            return json(['code' => 404, 'msg' => '反馈不存在']);
        }
        
        try {
            Db::table('feedback')->where('id', $id)->delete();
            
            return json(['code' => 200, 'msg' => '反馈已删除']);
        } catch (\Exception $e) {
            return json(['code' => 500, 'msg' => '删除失败：' . $e->getMessage()]);
        }
    }
    
    public function reply()
    {
        if (!$this->request->isPost()) {
            return json(['code' => 400, 'msg' => '请求方式错误']);
        }
        
        $userId = Session::get('user_id');
        $currentUser = Db::table('users')->where('id', $userId)->find();
        $isAdmin = ($currentUser['role'] ?? '') === 'admin';
        
        if (!$isAdmin) {
            return json(['code' => 403, 'msg' => '无权限操作']);
        }
        
        $id = intval($this->request->post('id', 0));
        $reply = trim($this->request->post('reply', ''));
        $status = $this->request->post('status', 'resolved');
        
        if ($id <= 0) {
            return json(['code' => 400, 'msg' => '参数错误']);
        }
        
        if (empty($reply)) {
            return json(['code' => 400, 'msg' => '请填写回复内容']);
        }
        
        if (!in_array($status, ['pending', 'processing', 'resolved', 'closed'])) {
            $status = 'resolved';
        }
        
        $feedback = Db::table('feedback')->where('id', $id)->find();
        if (!$feedback) {
            return json(['code' => 404, 'msg' => '反馈不存在']);
        }
        
        try {
            Db::table('feedback')->where('id', $id)->update([
                'admin_reply' => $reply,
                'status' => $status,
                'replied_at' => date('Y-m-d H:i:s'),
                'replied_by' => $userId,
                'updated_at' => date('Y-m-d H:i:s')
            ]);
            
            $userName = $feedback['user_id'];
            $feedbackUser = Db::table('users')->where('id', $feedback['user_id'])->find();
            $feedbackUserName = $feedbackUser['real_name'] ?? $feedbackUser['username'] ?? '用户';
            
            Db::table('notifications')->insert([
                'user_id' => $feedback['user_id'],
                'title' => '您的反馈已回复',
                'content' => "您提交的反馈「{$feedback['title']}」已收到管理员回复，请查看详情。",
                'type' => 'feedback',
                'link' => '/feedback/detail?id=' . $id,
                'is_read' => 0,
                'created_at' => date('Y-m-d H:i:s')
            ]);
            
            return json(['code' => 200, 'msg' => '回复成功']);
        } catch (\Exception $e) {
            return json(['code' => 500, 'msg' => '回复失败：' . $e->getMessage()]);
        }
    }
    
    public function updateStatus()
    {
        if (!$this->request->isPost()) {
            return json(['code' => 400, 'msg' => '请求方式错误']);
        }
        
        $userId = Session::get('user_id');
        $currentUser = Db::table('users')->where('id', $userId)->find();
        $isAdmin = ($currentUser['role'] ?? '') === 'admin';
        
        if (!$isAdmin) {
            return json(['code' => 403, 'msg' => '无权限操作']);
        }
        
        $id = intval($this->request->post('id', 0));
        $status = $this->request->post('status', 'pending');
        
        if ($id <= 0) {
            return json(['code' => 400, 'msg' => '参数错误']);
        }
        
        if (!in_array($status, ['pending', 'processing', 'resolved', 'closed'])) {
            return json(['code' => 400, 'msg' => '状态参数错误']);
        }
        
        $feedback = Db::table('feedback')->where('id', $id)->find();
        if (!$feedback) {
            return json(['code' => 404, 'msg' => '反馈不存在']);
        }
        
        try {
            Db::table('feedback')->where('id', $id)->update([
                'status' => $status,
                'updated_at' => date('Y-m-d H:i:s')
            ]);
            
            $statusNames = [
                'pending' => '待处理',
                'processing' => '处理中',
                'resolved' => '已解决',
                'closed' => '已关闭'
            ];
            
            return json(['code' => 200, 'msg' => '状态已更新为：' . ($statusNames[$status] ?? $status)]);
        } catch (\Exception $e) {
            return json(['code' => 500, 'msg' => '更新失败：' . $e->getMessage()]);
        }
    }
    
    private function getTypeName($type)
    {
        $types = [
            'bug' => '问题反馈',
            'suggestion' => '功能建议',
            'question' => '使用咨询',
            'other' => '其他'
        ];
        return $types[$type] ?? '其他';
    }
    
    public function downloadApp()
    {
        $versionId = intval(request()->get('id', 0));
        if ($versionId > 0) {
            $latestApp = Db::table('app_versions')
                ->where('id', $versionId)
                ->where('status', 1)
                ->find();
        } else {
            $latestApp = Db::table('app_versions')
                ->where('status', 1)
                ->order('version_code', 'desc')
                ->order('id', 'desc')
                ->find();
        }
        
        if (!$latestApp) {
            echo '暂无可下载的APP版本';
            exit;
        }
        
        $fileName = 'app_v' . $latestApp['version'];
        if (stripos($latestApp['platform'], 'ios') !== false) {
            $fileName .= '.ipa';
        } else {
            $fileName .= '.apk';
        }
        
        $filePath = $latestApp['file_path'];
        
        if (str_starts_with($filePath, 'http')) {
            try {
                $ossPath = $filePath;
                if (strpos($ossPath, 'http://') === 0 || strpos($ossPath, 'https://') === 0) {
                    $urlParts = parse_url($ossPath);
                    $ossPath = ltrim($urlParts['path'], '/');
                }
                
                $tempDir = root_path('runtime') . 'temp/';
                if (!is_dir($tempDir)) {
                    mkdir($tempDir, 0755, true);
                }
                
                $tempFilePath = $tempDir . 'app_download_' . time() . '_' . rand(1000, 9999);
                
                $result = \app\service\OssService::downloadFromOss($ossPath, $tempFilePath, false);
                
                if ($result['success'] && file_exists($tempFilePath)) {
                    if (ob_get_level()) {
                        ob_end_clean();
                    }
                    
                    header('Content-Type: application/vnd.android.package-archive');
                    header('Content-Disposition: attachment; filename="' . $fileName . '"');
                    header('Content-Length: ' . filesize($tempFilePath));
                    header('Pragma: public');
                    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
                    header('Expires: 0');
                    
                    readfile($tempFilePath);
                    
                    @unlink($tempFilePath);
                    exit;
                } else {
                    @unlink($tempFilePath);
                    echo '文件下载失败：' . ($result['message'] ?? '未知错误');
                    exit;
                }
            } catch (\Exception $e) {
                echo '下载异常：' . $e->getMessage();
                exit;
            }
        }
        
        $localFilePath = root_path('public') . $latestApp['file_path'];
        if (!file_exists($localFilePath)) {
            echo 'APP文件不存在';
            exit;
        }
        
        if (ob_get_level()) {
            ob_end_clean();
        }
        
        header('Content-Type: application/vnd.android.package-archive');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Content-Length: ' . filesize($localFilePath));
        header('Pragma: public');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Expires: 0');
        
        readfile($localFilePath);
        exit;
    }
    
    public function getAppInfo()
    {
        $group = 'formal';
        $userId = Session::get('user_id', 0);
        if ($userId > 0) {
            $g = Db::name('users')->where('id', $userId)->value('push_group');
            if (in_array($g, ['test', 'early', 'formal'], true)) {
                $group = $g;
            }
        }

        $latestApp = Db::table('app_versions')
            ->where('status', 1)
            ->where('push_' . $group, 1)
            ->order('version_code', 'desc')
            ->order('id', 'desc')
            ->find();
        
        if (!$latestApp) {
            return jsonResponse(['app' => null], 200, '暂无APP版本');
        }
        
        $latestApp['download_url'] = '/help/downloadApp?id=' . $latestApp['id'];
        
        return jsonResponse(['app' => $latestApp], 200, '获取成功');
    }
}
