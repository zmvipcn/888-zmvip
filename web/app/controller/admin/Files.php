<?php
namespace app\controller\admin;

use app\BaseController;
use app\middleware\AdminAuth;
use think\facade\Db;
use think\facade\View;
use think\facade\Session;
use think\facade\Request;
use app\service\OssService;
use app\service\AppPushService;

class Files extends BaseController
{
    protected $middleware = [AdminAuth::class];

    public function index()
    {
        $currentUser = getCurrentUser();
        if (!$currentUser || $currentUser['role'] !== 'admin') {
            return redirect('/login');
        }

        $fileType = $this->request->get('type', '');
        $module = $this->request->get('module', '');
        $keyword = $this->request->get('keyword', '');
        $page = $this->request->get('page', 1);

        $query = Db::table('file_management')
            ->alias('f')
            ->leftJoin('users u', 'f.user_id = u.id')
            ->field('f.*, u.username, u.real_name')
            // APP文件仅在下方“APP版本管理”列表中展示，不在普通文件列表显示
            ->whereRaw("(f.file_type IS NULL OR f.file_type <> 'app')")
            ->whereRaw("(f.module IS NULL OR f.module <> 'app')");

        if ($fileType) {
            $query->where('f.file_type', $fileType);
        }
        if ($module) {
            $query->where('f.module', $module);
        }
        if ($keyword) {
            $query->where('f.original_name', 'like', "%{$keyword}%");
        }

        $files = $query->order('f.created_at', 'desc')
            ->paginate(20, false, ['page' => $page]);

        $appVersions = Db::table('app_versions')
            ->order('created_at', 'desc')
            ->select()
            ->toArray();

        View::assign([
            'pageTitle' => '文件管理',
            'currentUser' => $currentUser,
            'files' => $files,
            'appVersions' => $appVersions,
            'appVersionsJson' => json_encode($appVersions),
            'fileType' => $fileType,
            'module' => $module,
            'keyword' => $keyword
        ]);

        return View::fetch('files/index');
    }

    public function upload()
    {
        $currentUser = getCurrentUser();
        if (!$currentUser || $currentUser['role'] !== 'admin') {
            return jsonResponse([], 401, '无权限');
        }

        $file = $this->request->file('file');
        if (!$file) {
            return jsonResponse([], 400, '请选择文件');
        }

        $module = $this->request->post('module', 'other');
        $fileType = $this->request->post('file_type', 'other');

        $uploadDir = root_path('public') . 'uploads/files/' . date('Ymd') . '/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $ext = strtolower($file->getOriginalExtension());
        $filename = md5(uniqid(mt_rand(), true)) . '.' . $ext;
        $filepath = $uploadDir . $filename;

        $file->move($uploadDir, $filename);

        if (!file_exists($filepath)) {
            return jsonResponse([], 500, '文件上传失败');
        }

        $fileSize = filesize($filepath);
        $mimeType = mime_content_type($filepath);
        $originalName = $file->getOriginalName();

        $ossPath = '';
        $ossUrl = '';
        $localFilePath = '/uploads/files/' . date('Ymd') . '/' . $filename;
        $ossConfig = Db::table('oss_config')->where('status', 1)->where('is_default', 1)->find();
        if ($ossConfig) {
            $ossPath = 'files/' . date('Ymd') . '/' . $filename;
            try {
                $result = OssService::uploadFile($filepath, $ossPath, true);
                if ($result && $result['success']) {
                    $ossUrl = $result['url'];
                    // OSS上传成功，删除本地文件
                    @unlink($filepath);
                    $localFilePath = $ossUrl;
                }
            } catch (\Exception $e) {
                // OSS上传失败，继续保存本地文件
            }
        }

        $fileId = Db::table('file_management')->insertGetId([
            'filename' => $filename,
            'user_id' => $currentUser['id'],
            'file_type' => $fileType,
            'original_name' => $originalName,
            'file_path' => $localFilePath,
            'oss_path' => $ossUrl ?: null,
            'file_size' => $fileSize,
            'mime_type' => $mimeType,
            'is_encrypted' => $ossUrl ? 1 : 0,
            'module' => $module,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ]);

        return jsonResponse(['id' => $fileId, 'path' => $localFilePath], 200, '上传成功');
    }

    public function uploadApp()
    {
        $currentUser = getCurrentUser();
        if (!$currentUser || $currentUser['role'] !== 'admin') {
            return jsonResponse([], 401, '无权限');
        }

        $file = $this->request->file('app_file');
        if (!$file) {
            return jsonResponse([], 400, '请选择APP文件');
        }

        $version = $this->request->post('version', '');
        $versionCode = intval($this->request->post('version_code', 0));
        $platform = $this->request->post('platform', 'both');
        $updateLog = $this->request->post('update_log', '');
        $isForce = intval($this->request->post('is_force', 0));

        if (empty($version)) {
            return jsonResponse([], 400, '请填写版本号');
        }

        if ($versionCode <= 0) {
            $versionParts = explode('.', $version);
            $versionCode = 0;
            foreach ($versionParts as $i => $part) {
                $versionCode = $versionCode * 1000 + intval($part);
            }
            if ($versionCode <= 0) {
                $versionCode = time();
            }
        }

        $uploadDir = root_path('public') . 'uploads/app/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $ext = strtolower($file->getOriginalExtension());
        $filename = 'app_v' . $version . '_' . time() . '.' . $ext;
        $filepath = $uploadDir . $filename;
        $originalName = $file->getOriginalName();

        $file->move($uploadDir, $filename);

        if (!file_exists($filepath)) {
            return jsonResponse([], 500, '文件上传失败');
        }

        $fileSize = filesize($filepath);
        $mimeType = mime_content_type($filepath);

        $ossUrl = '';
        $localFilePath = '/uploads/app/' . $filename;
        $ossConfig = Db::table('oss_config')->where('status', 1)->where('is_default', 1)->find();
        if ($ossConfig) {
            $ossPath = 'app/' . $filename;
            try {
                $result = OssService::uploadFile($filepath, $ossPath, false);
                if ($result && $result['success']) {
                    $ossUrl = $result['url'];
                    @unlink($filepath);
                    $localFilePath = $ossUrl;
                }
            } catch (\Exception $e) {
            }
        }

        $versionId = Db::table('app_versions')->insertGetId([
            'version' => $version,
            'version_code' => $versionCode,
            'platform' => $platform,
            'file_path' => $localFilePath,
            'file_size' => $fileSize,
            'oss_path' => $ossUrl ?: null,
            'update_log' => $updateLog,
            'is_force' => $isForce,
            'status' => 1,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ]);

        Db::table('file_management')->insert([
            'user_id' => $currentUser['id'],
            'file_type' => 'app',
            'filename' => $filename,
            'original_name' => $originalName,
            'file_path' => $localFilePath,
            'oss_path' => $ossUrl ?: null,
            'file_size' => $fileSize,
            'mime_type' => $mimeType,
            'is_encrypted' => $ossUrl ? 1 : 0,
            'module' => 'app',
            'app_version' => $version,
            'app_platform' => $platform,
            'app_update_log' => $updateLog,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ]);

        // 自动发布的APP自动推送给“测试用户”
        try {
            AppPushService::pushVersion($versionId, ['test']);
        } catch (\Throwable $e) {
        }

        return jsonResponse(['id' => $versionId], 200, 'APP上传成功');
    }

    public function pushApp()
    {
        $currentUser = getCurrentUser();
        if (!$currentUser || $currentUser['role'] !== 'admin') {
            return jsonResponse([], 401, '无权限');
        }

        $id = intval($this->request->post('id', 0));
        if ($id <= 0) {
            return jsonResponse([], 400, '无效的ID');
        }

        $groups = $this->request->post('groups', []);
        if (is_string($groups)) {
            $groups = array_filter(explode(',', $groups));
        }
        if (!is_array($groups)) {
            $groups = [];
        }

        $result = AppPushService::pushVersion($id, $groups);
        if (empty($result['success'])) {
            return jsonResponse($result, 400, $result['message'] ?? '推送失败');
        }

        logOperation('admin_push_app', 'admin', "推送APP版本 ID: {$id}，分组: " . implode(',', array_keys($result['groups'])));

        return jsonResponse($result, 200, '推送完成');
    }

    public function deleteApp()
    {
        $currentUser = getCurrentUser();
        if (!$currentUser || $currentUser['role'] !== 'admin') {
            return jsonResponse([], 401, '无权限');
        }

        $id = intval($this->request->post('id', 0));
        if ($id <= 0) {
            return jsonResponse([], 400, '无效的ID');
        }

        $app = Db::table('app_versions')->where('id', $id)->find();
        if (!$app) {
            return jsonResponse([], 400, 'APP版本不存在');
        }

        if ($app['file_path'] && !str_starts_with($app['file_path'], 'http') && file_exists(root_path('public') . $app['file_path'])) {
            @unlink(root_path('public') . $app['file_path']);
        }

        Db::table('app_versions')->where('id', $id)->delete();

        return jsonResponse([], 200, '删除成功');
    }

    public function delete()
    {
        $currentUser = getCurrentUser();
        if (!$currentUser || $currentUser['role'] !== 'admin') {
            return jsonResponse([], 401, '无权限');
        }

        $id = intval($this->request->post('id', 0));
        if ($id <= 0) {
            return jsonResponse([], 400, '无效的ID');
        }

        $file = Db::table('file_management')->where('id', $id)->find();
        if (!$file) {
            return jsonResponse([], 400, '文件不存在');
        }

        if ($file['file_path'] && file_exists(root_path('public') . $file['file_path'])) {
            unlink(root_path('public') . $file['file_path']);
        }

        if ($file['oss_path']) {
            OssService::deleteFromOss($file['oss_path']);
        }

        Db::table('file_management')->where('id', $id)->delete();

        return jsonResponse([], 200, '删除成功');
    }

    public function view()
    {
        $currentUser = getCurrentUser();
        if (!$currentUser || $currentUser['role'] !== 'admin') {
            return redirect('/login');
        }

        $id = intval($this->request->param('id', 0));
        if ($id <= 0) {
            return '无效的文件ID';
        }

        $file = Db::table('file_management')
            ->alias('f')
            ->leftJoin('users u', 'f.user_id = u.id')
            ->field('f.*, u.username, u.real_name')
            ->where('f.id', $id)
            ->find();

        if (!$file) {
            return '文件不存在';
        }

        View::assign([
            'pageTitle' => '文件详情',
            'currentUser' => $currentUser,
            'file' => $file
        ]);

        return View::fetch('files/view');
    }

    public function getFileContent()
    {
        $currentUser = getCurrentUser();
        if (!$currentUser || $currentUser['role'] !== 'admin') {
            return jsonResponse([], 401, '无权限');
        }

        $id = intval($this->request->get('id', 0));
        if ($id <= 0) {
            return jsonResponse([], 400, '无效的文件ID');
        }

        $file = Db::table('file_management')->where('id', $id)->find();
        if (!$file) {
            return jsonResponse([], 400, '文件不存在');
        }

        // 优先从OSS获取文件
        if ($file['oss_path']) {
            $tempPath = sys_get_temp_dir() . '/file_' . $id . '_' . basename($file['file_path']);
            $result = OssService::downloadFromOss($file['oss_path'], $tempPath, $file['is_encrypted'] ?? false);
            if ($result['success']) {
                $content = file_get_contents($tempPath);
                $base64 = base64_encode($content);
                if (file_exists($tempPath)) {
                    unlink($tempPath);
                }
                return jsonResponse(['content' => $base64, 'mime_type' => $file['mime_type']], 200, '获取成功');
            }
        }
        
        // OSS获取失败或没有OSS路径，从本地获取
        $filepath = root_path('public') . $file['file_path'];
        if (file_exists($filepath)) {
            $content = file_get_contents($filepath);
            $base64 = base64_encode($content);
            return jsonResponse(['content' => $base64, 'mime_type' => $file['mime_type']], 200, '获取成功');
        }
        
        return jsonResponse([], 404, '文件不存在');
    }

    public function downloadApp()
    {
        if (!isLoggedIn()) {
            echo '未登录';
            exit;
        }

        $id = intval($this->request->get('id', 0));
        if ($id <= 0) {
            echo '无效的ID';
            exit;
        }

        $app = Db::table('app_versions')->where('id', $id)->find();
        if (!$app) {
            echo 'APP版本不存在';
            exit;
        }

        $fileName = 'app_v' . $app['version'];
        if (stripos($app['platform'], 'ios') !== false) {
            $fileName .= '.ipa';
        } else {
            $fileName .= '.apk';
        }

        $filePath = $app['file_path'];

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

        $localFilePath = root_path('public') . $app['file_path'];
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

    public function uploadDonateImage()
    {
        $currentUser = getCurrentUser();
        if (!$currentUser || $currentUser['role'] !== 'admin') {
            return jsonResponse([], 401, '无权限');
        }

        $file = $this->request->file('file');
        if (!$file) {
            return jsonResponse([], 400, '请选择图片');
        }

        $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $ext = strtolower($file->getOriginalExtension());
        if (!in_array($ext, $allowedExts)) {
            return jsonResponse([], 400, '仅支持JPG/PNG/GIF/WEBP格式图片');
        }

        if ($file->getSize() > 5 * 1024 * 1024) {
            return jsonResponse([], 400, '图片大小不能超过5MB');
        }

        $uploadDir = root_path('public') . 'uploads/donate/';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }
        @chmod($uploadDir, 0755);

        $filename = 'qr_' . date('YmdHis') . '_' . uniqid() . '.' . $ext;
        $filepath = $uploadDir . $filename;

        try {
            $file->move($uploadDir, $filename);
        } catch (\Exception $e) {
            return jsonResponse([], 500, '文件移动失败: ' . $e->getMessage());
        }

        if (!file_exists($filepath)) {
            return jsonResponse([], 500, '图片上传后文件不存在');
        }

        @chmod($filepath, 0644);

        $localUrl = '/uploads/donate/' . $filename;

        logOperation('admin_upload_donate_image', 'admin', '上传打赏收款码图片');

        return jsonResponse(['url' => $localUrl], 200, '上传成功');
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
