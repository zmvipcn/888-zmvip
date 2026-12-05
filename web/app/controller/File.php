<?php

namespace app\controller;

use app\BaseController;
use think\facade\Session;
use think\facade\Db;
use app\service\OssService;

class File extends BaseController
{
    public function show()
    {
        $id = intval($this->request->param('id', 0));
        if ($id <= 0) {
            return $this->errorResponse('无效的文件ID');
        }

        $file = Db::table('file_management')->where('id', $id)->find();
        if (!$file) {
            return $this->errorResponse('文件不存在');
        }

        // 检查用户权限（需要登录）
        $userId = Session::get('user_id');
        if (!$userId) {
            return $this->errorResponse('请先登录');
        }

        // 获取文件名
        $originalName = $file['original_name'] ?? 'file_' . $id;

        // 优先从OSS获取文件
        if ($file['oss_path']) {
            $tempPath = sys_get_temp_dir() . '/file_' . $id . '_' . basename($file['file_path']);
            $result = OssService::downloadFromOss($file['oss_path'], $tempPath, $file['is_encrypted'] ?? false);
            if ($result['success'] && file_exists($tempPath)) {
                $this->outputFile($tempPath, $file['mime_type'], $originalName);
                unlink($tempPath);
                return;
            }
        }
        
        // OSS获取失败或没有OSS路径，从本地获取
        $filepath = root_path('public') . $file['file_path'];
        if (file_exists($filepath)) {
            $this->outputFile($filepath, $file['mime_type'], $originalName);
            return;
        }
        
        return $this->errorResponse('文件不存在');
    }

    public function avatar()
    {
        $id = intval($this->request->param('id', 0));
        if ($id <= 0) {
            return $this->errorResponse('无效的用户ID');
        }

        $user = Db::table('users')->where('id', $id)->find();
        if (!$user || !$user['avatar']) {
            // 返回默认头像
            $defaultAvatar = root_path('public') . '/assets/images/default-avatar.png';
            if (file_exists($defaultAvatar)) {
                $this->outputFile($defaultAvatar, 'image/png', 'default-avatar.png');
            } else {
                return $this->errorResponse('头像不存在');
            }
            return;
        }

        // 查找头像文件记录
        $file = Db::table('file_management')
            ->where('file_path', $user['avatar'])
            ->where('module', 'avatar')
            ->find();

        if ($file && $file['oss_path']) {
            $tempPath = sys_get_temp_dir() . '/avatar_' . $id . '_' . basename($file['file_path']);
            $result = OssService::downloadFromOss($file['oss_path'], $tempPath, $file['is_encrypted'] ?? false);
            if ($result['success'] && file_exists($tempPath)) {
                $this->outputFile($tempPath, $file['mime_type'], $file['original_name'] ?? 'avatar');
                unlink($tempPath);
                return;
            }
        }

        // 从本地获取
        $filepath = root_path('public') . $user['avatar'];
        if (file_exists($filepath)) {
            $mimeType = mime_content_type($filepath);
            $this->outputFile($filepath, $mimeType, basename($filepath));
            return;
        }

        return $this->errorResponse('头像不存在');
    }

    private function outputFile($filepath, $mimeType, $filename)
    {
        // 设置缓存头
        header('Cache-Control: public, max-age=86400');
        header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 86400) . ' GMT');
        header('Content-Type: ' . $mimeType);
        header('Content-Length: ' . filesize($filepath));
        
        // 图片和视频直接显示，其他文件下载
        if (strpos($mimeType, 'image/') === 0 || strpos($mimeType, 'video/') === 0) {
            readfile($filepath);
        } else {
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            readfile($filepath);
        }
        exit;
    }

    private function errorResponse($message)
    {
        header('HTTP/1.1 404 Not Found');
        header('Content-Type: text/plain');
        echo $message;
        exit;
    }
}
