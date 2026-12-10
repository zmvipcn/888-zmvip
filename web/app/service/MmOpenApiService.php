<?php
declare(strict_types=1);

namespace app\service;

use think\facade\Db;

class MmOpenApiService
{
    public const DEFAULT_BASE_URL = 'https://mm.zmvip.cn/api/open';
    public const DEFAULT_ORIGIN = 'https://888.zmvip.cn';
    public const DEFAULT_TEST_UID = 1001;
    public const DEFAULT_API_KEY = 'mm_5d65e15e6c39bd8135b8b5ec83d7a8be0511d52879dc2c32086e04f89315ed4b';

    private string $baseUrl;
    private string $apiKey;
    private string $origin;
    private string $assetBase;

    public function __construct(?string $baseUrl = null, ?string $apiKey = null, ?string $origin = null)
    {
        $config = self::config();
        $this->baseUrl = rtrim(trim($baseUrl ?? (string) ($config['mm_api_url'] ?? self::DEFAULT_BASE_URL)), '/');
        $this->apiKey = trim($apiKey ?? (string) ($config['mm_api_key'] ?? self::DEFAULT_API_KEY));
        $origin = rtrim(trim($origin ?? (string) ($config['mm_api_origin'] ?? self::DEFAULT_ORIGIN)), '/');
        $this->origin = preg_match('#^https?://#i', $origin) === 1 ? $origin : self::DEFAULT_ORIGIN;
        $this->assetBase = $this->originFromBase();
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    public function origin(): string
    {
        return $this->origin;
    }

    public function assetBase(): string
    {
        return $this->assetBase;
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '' && $this->apiKey !== '';
    }

    public function user(int $uid): ?array
    {
        $result = $this->request('GET', '/users/' . $uid);
        if (!$result['ok'] || !is_array($result['data'])) {
            return null;
        }
        return $this->normalizeUser($result['data'], $uid);
    }

    public function me(string $token): ?array
    {
        if ($token === '') {
            return null;
        }
        $result = $this->request('GET', '/me', null, $token);
        if (!$result['ok'] || !is_array($result['data'])) {
            return null;
        }
        $uid = (int) ($result['data']['uid'] ?? 0);
        return $this->normalizeUser($result['data'], $uid);
    }

    public function contacts(string $token): array
    {
        if ($token === '') {
            return ['ok' => false, 'http_code' => 0, 'message' => '缺少用户中心登录令牌，请重新登录', 'data' => null];
        }
        $result = $this->request('GET', '/me/contacts', null, $token);
        if ($result['ok'] && is_array($result['data'])) {
            $result['data'] = [
                'phone' => trim((string) ($result['data']['phone'] ?? '')),
                'email' => trim((string) ($result['data']['email'] ?? '')),
            ];
        }
        return $result;
    }

    public function updateContacts(string $token, string $phone, string $email): array
    {
        if ($token === '') {
            return ['ok' => false, 'http_code' => 0, 'message' => '缺少用户中心登录令牌，请重新登录', 'data' => null];
        }
        $result = $this->request('PUT', '/me/contacts', [
            'phone' => $phone,
            'email' => $email,
        ], $token);
        if ($result['ok'] && is_array($result['data'])) {
            $result['data'] = [
                'phone' => trim((string) ($result['data']['phone'] ?? $phone)),
                'email' => trim((string) ($result['data']['email'] ?? $email)),
            ];
        }
        return $result;
    }

    public function feedback(string $content, string $contact = '', string $type = 'other', string $sourceName = '888.zmvip.cn'): array
    {
        $type = in_array($type, ['bug', 'feature', 'other'], true) ? $type : 'other';
        return $this->request('POST', '/feedback', [
            'type'        => $type,
            'content'     => $content,
            'contact'     => $contact,
            'source_name' => $sourceName,
            'source_type' => 'web',
        ]);
    }

    public function notices(int $sinceId = 0, int $limit = 50): array
    {
        $sinceId = max(0, $sinceId);
        $limit = max(1, min(100, $limit));
        return $this->request('GET', '/notices?since_id=' . $sinceId . '&limit=' . $limit);
    }

    public function appLatest(string $platform = 'android'): array
    {
        $platforms = ['android', 'android-admin', 'harmony', 'harmony-admin', 'ios'];
        $platform = in_array($platform, $platforms, true) ? $platform : 'android';
        return $this->request('GET', '/app/latest?platform=' . $platform);
    }

    public function wallet(string $token): array
    {
        if ($token === '') {
            return ['ok' => false, 'http_code' => 0, 'message' => '缺少用户中心登录令牌，请重新登录', 'data' => null];
        }
        return $this->internal('GET', '/wallet', null, $token);
    }

    public function verifyTradePassword(string $token, string $password): array
    {
        if ($token === '') {
            return ['ok' => false, 'http_code' => 0, 'message' => '缺少用户中心登录令牌，请重新登录', 'data' => null];
        }
        return $this->internal('POST', '/wallet/trade-password/verify', [
            'password' => $password,
        ], $token);
    }

    public function setTradePassword(string $token, string $newPassword, string $oldPassword = ''): array
    {
        if ($token === '') {
            return ['ok' => false, 'http_code' => 0, 'message' => '缺少用户中心登录令牌，请重新登录', 'data' => null];
        }
        $body = ['new_password' => $newPassword];
        if ($oldPassword !== '') {
            $body['old_password'] = $oldPassword;
        }
        return $this->internal('PUT', '/wallet/trade-password', $body, $token);
    }

    public function logout(string $token): array
    {
        if ($token === '') {
            return ['ok' => false, 'http_code' => 0, 'message' => '缺少用户中心登录令牌', 'data' => null];
        }
        return $this->internal('POST', '/auth/logout', null, $token);
    }

    public function login(string $account, string $password): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'http_code' => 0, 'message' => '用户中心接口未配置', 'data' => null];
        }

        $result = $this->request('POST', '/login', [
            'account'  => $account,
            'password' => $password,
        ]);
        if (!$result['ok']) {
            return $result;
        }

        $data = is_array($result['data']) ? $result['data'] : [];
        $user = is_array($data['user'] ?? null) ? $data['user'] : null;
        $uid = (int) ($user['uid'] ?? 0);
        if ($user === null || $uid <= 0) {
            return ['ok' => false, 'http_code' => $result['http_code'], 'message' => '用户中心登录返回数据不完整', 'data' => null];
        }

        $data['user'] = $this->normalizeUser($user, $uid);
        $result['data'] = $data;
        return $result;
    }

    public function friends(string $token): array
    {
        $result = $this->request('GET', '/friends', null, $token);
        if ($result['ok'] && is_array($result['data'])) {
            $result['data'] = array_map(function ($item) {
                return is_array($item) ? $this->normalizeUser($item, (int) ($item['uid'] ?? 0)) : $item;
            }, $result['data']);
        }
        return $result;
    }

    public function conversations(string $token): array
    {
        $result = $this->request('GET', '/conversations', null, $token);
        if ($result['ok'] && is_array($result['data'])) {
            foreach ($result['data'] as &$conv) {
                if (!is_array($conv)) {
                    continue;
                }
                if (!empty($conv['avatar']) && str_starts_with((string) $conv['avatar'], '/')) {
                    $conv['avatar'] = $this->assetBase . $conv['avatar'];
                }
                if (is_array($conv['peer'] ?? null)) {
                    $conv['peer'] = $this->normalizeUser($conv['peer'], (int) ($conv['peer']['uid'] ?? 0));
                }
                if (is_array($conv['last_message'] ?? null)) {
                    $conv['last_message'] = $this->normalizeMessage($conv['last_message']);
                }
            }
            unset($conv);
        }
        return $result;
    }

    public function direct(string $token, int $peerUid): array
    {
        return $this->request('POST', '/conversations/direct', ['peer_uid' => $peerUid], $token);
    }

    public function messages(string $token, int $convId, int $beforeId = 0, int $limit = 100): array
    {
        $query = '?limit=' . max(1, min(100, $limit));
        if ($beforeId > 0) {
            $query .= '&before_id=' . $beforeId;
        }
        $result = $this->request('GET', '/conversations/' . $convId . '/messages' . $query, null, $token);
        if ($result['ok'] && is_array($result['data'])) {
            $result['data'] = array_map(function ($item) {
                return is_array($item) ? $this->normalizeMessage($item) : $item;
            }, $result['data']);
        }
        return $result;
    }

    public function sendMessage(string $token, int $convId, string $type, string $content, $extra = null): array
    {
        $body = [
            'type'    => $type,
            'content' => $content,
        ];
        if ($extra !== null && $extra !== '') {
            $body['extra'] = $extra;
        }
        $result = $this->request('POST', '/conversations/' . $convId . '/messages', $body, $token);
        if ($result['ok'] && is_array($result['data'])) {
            $result['data'] = $this->normalizeMessage($result['data']);
        }
        return $result;
    }

    public function markRead(string $token, int $convId, int $messageId): array
    {
        return $this->request('POST', '/conversations/' . $convId . '/read', ['message_id' => $messageId], $token);
    }

    public function test(int $uid = self::DEFAULT_TEST_UID): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'message' => '请先填写接口地址和 API 密钥'];
        }

        $result = $this->request('GET', '/users/' . $uid);
        if ($result['ok']) {
            $data = is_array($result['data']) ? $result['data'] : [];
            $name = trim((string) ($data['nickname'] ?? $data['username'] ?? ''));
            $suffix = $name !== '' ? '，返回用户：' . $name : '';
            return ['ok' => true, 'message' => '连接成功' . $suffix];
        }

        if ($result['http_code'] === 404) {
            return ['ok' => true, 'message' => '连接成功（接口可达，UID ' . $uid . ' 暂无资料）'];
        }

        return ['ok' => false, 'message' => '连接失败：' . $result['message']];
    }

    public function searchUsers(string $token, string $keyword): array
    {
        $result = $this->internal('GET', '/users/search?q=' . rawurlencode($keyword), null, $token);
        if ($result['ok'] && is_array($result['data'])) {
            $result['data'] = array_map(function ($item) {
                return is_array($item) ? $this->normalizeUser($item, (int) ($item['uid'] ?? 0)) : $item;
            }, $result['data']);
        }
        return $result;
    }

    public function friendRequests(string $token): array
    {
        return $this->internal('GET', '/friends/requests', null, $token);
    }

    public function sendFriendRequest(string $token, int $toUid, string $message = ''): array
    {
        return $this->internal('POST', '/friends/requests', [
            'to_uid'  => $toUid,
            'message' => $message,
        ], $token);
    }

    public function acceptFriendRequest(string $token, int $requestId): array
    {
        return $this->internal('POST', '/friends/requests/' . $requestId . '/accept', null, $token);
    }

    public function removeFriend(string $token, int $uid): array
    {
        return $this->internal('DELETE', '/friends/' . $uid, null, $token);
    }

    public function updateProfile(string $token, string $nickname, string $avatar, string $bio): array
    {
        $result = $this->internal('PUT', '/users/me', [
            'nickname' => $nickname,
            'avatar'   => $avatar,
            'bio'      => $bio,
        ], $token);
        if ($result['ok'] && is_array($result['data']['user'] ?? null)) {
            $result['data']['user'] = $this->normalizeUser($result['data']['user'], (int) ($result['data']['user']['uid'] ?? 0));
        }
        return $result;
    }

    public function changePassword(string $token, string $oldPassword, string $newPassword): array
    {
        return $this->internal('PUT', '/auth/password', [
            'old_password' => $oldPassword,
            'new_password' => $newPassword,
        ], $token);
    }

    public function uploadFile(string $token, string $localPath, string $originalName): array
    {
        if (!is_file($localPath)) {
            return ['ok' => false, 'http_code' => 0, 'message' => '本地文件不存在', 'data' => null];
        }
        $result = $this->internalRequest('POST', '/upload', null, $token, [
            'file' => new \CURLFile($localPath, mime_content_type($localPath) ?: 'application/octet-stream', $originalName),
        ]);
        if ($result['ok'] && is_array($result['data'])) {
            $url = trim((string) ($result['data']['url'] ?? ''));
            if ($url !== '' && str_starts_with($url, '/')) {
                $result['data']['url'] = $url;
                $result['data']['full_url'] = $this->assetBase . $url;
            }
        }
        return $result;
    }

    private function normalizeUser(array $data, int $uid): array
    {
        $data += [
            'uid'        => $uid,
            'nickname'   => '',
            'username'   => '',
            'real_name'  => '',
            'avatar'     => '',
            'bio'        => '',
            'phone'      => '',
            'email'      => '',
            'signature'  => '',
            'online'     => false,
            'role'       => '',
            'user_group' => '',
            'status'     => 1,
        ];
        $data['uid'] = (int) ($data['uid'] ?? $uid);
        $data['online'] = (bool) ($data['online'] ?? false);
        if (trim((string) $data['nickname']) === '') {
            $data['nickname'] = (string) ($data['real_name'] ?? '');
        }
        if (trim((string) $data['nickname']) === '') {
            $data['nickname'] = (string) $data['username'];
        }
        if (trim((string) $data['real_name']) === '') {
            $data['real_name'] = (string) $data['nickname'];
        }
        if (trim((string) $data['signature']) === '' && trim((string) $data['bio']) !== '') {
            $data['signature'] = mb_substr((string) $data['bio'], 0, 100);
        }

        $avatar = trim((string) ($data['avatar'] ?? ''));
        if ($avatar !== '' && str_starts_with($avatar, '/')) {
            $avatar = $this->assetBase . $avatar;
        }
        $data['avatar'] = $avatar;

        return $data;
    }

    private function normalizeMessage(array $message): array
    {
        $content = trim((string) ($message['content'] ?? ''));
        $type = (string) ($message['type'] ?? 'text');
        if (in_array($type, ['image', 'file'], true) && $content !== '' && str_starts_with($content, '/')) {
            $message['content'] = $this->assetBase . $content;
        }
        if (!empty($message['sender_avatar']) && str_starts_with((string) $message['sender_avatar'], '/')) {
            $message['sender_avatar'] = $this->assetBase . $message['sender_avatar'];
        }
        return $message;
    }

    private function originFromBase(): string
    {
        $parts = parse_url($this->baseUrl);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return self::DEFAULT_ORIGIN;
        }
        $origin = $parts['scheme'] . '://' . $parts['host'];
        if (!empty($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }
        return $origin;
    }

    private function request(string $method, string $path, ?array $body = null, ?string $token = null): array
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        $headers = [
            'X-Api-Key: ' . $this->apiKey,
            'Accept: application/json',
            'Origin: ' . $this->origin,
            'Referer: ' . $this->origin . '/',
        ];
        return $this->curl($method, $url, $headers, $body, $token);
    }

    private function internal(string $method, string $path, ?array $body = null, ?string $token = null): array
    {
        return $this->internalRequest($method, $path, $body, $token, null);
    }

    private function internalRequest(string $method, string $path, ?array $body = null, ?string $token = null, ?array $multipart = null): array
    {
        $base = $this->assetBase . '/api';
        $url = $base . '/' . ltrim($path, '/');
        $headers = [
            'X-Api-Key: ' . $this->apiKey,
            'Accept: application/json',
            'Origin: ' . $this->assetBase,
            'Referer: ' . $this->assetBase . '/',
        ];
        return $this->curl($method, $url, $headers, $multipart ?? $body, $token, $multipart !== null);
    }

    private function curl(string $method, string $url, array $headers, ?array $body, ?string $token, bool $multipart = false): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'http_code' => 0, 'message' => '服务器未启用 curl 扩展', 'data' => null];
        }
        if (!$this->isConfigured()) {
            return ['ok' => false, 'http_code' => 0, 'message' => '用户中心接口未配置', 'data' => null];
        }

        if ($token !== null && $token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'http_code' => 0, 'message' => '无法初始化 HTTP 请求', 'data' => null];
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        if ($body !== null) {
            if ($multipart) {
                $options[CURLOPT_POSTFIELDS] = $body;
            } else {
                $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE);
                $headers[] = 'Content-Type: application/json';
                $options[CURLOPT_HTTPHEADER] = $headers;
            }
        }

        curl_setopt_array($ch, $options);
        $raw = curl_exec($ch);
        $error = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        if ($raw === false) {
            return ['ok' => false, 'http_code' => $httpCode, 'message' => $error !== '' ? $error : '请求失败', 'data' => null];
        }

        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            return ['ok' => false, 'http_code' => $httpCode, 'message' => '接口返回格式不正确（HTTP ' . $httpCode . '）', 'data' => null];
        }

        $code = (int) ($json['code'] ?? -1);
        $ok = $httpCode >= 200 && $httpCode < 300 && $code === 0;
        $message = trim((string) ($json['message'] ?? ''));
        if ($message === '') {
            $message = $ok ? 'ok' : 'HTTP ' . $httpCode;
        }

        return [
            'ok'        => $ok,
            'http_code' => $httpCode,
            'message'   => $message,
            'data'      => $json['data'] ?? null,
        ];
    }

    public static function config(): array
    {
        $config = [
            'mm_api_url'    => self::DEFAULT_BASE_URL,
            'mm_api_key'    => self::DEFAULT_API_KEY,
            'mm_api_origin' => self::DEFAULT_ORIGIN,
        ];
        try {
            $rows = Db::table('system_config')
                ->whereIn('config_key', array_keys($config))
                ->select()
                ->toArray();
            foreach ($rows as $row) {
                $key = (string) ($row['config_key'] ?? '');
                if (isset($config[$key]) && trim((string) ($row['config_value'] ?? '')) !== '') {
                    $config[$key] = trim((string) $row['config_value']);
                }
            }
        } catch (\Throwable $e) {
        }
        return $config;
    }

    public static function saveConfig(string $url, string $key, string $origin): void
    {
        $values = [
            'mm_api_url'    => ['value' => rtrim(trim($url), '/'), 'desc' => 'mm 用户中心接口地址'],
            'mm_api_key'    => ['value' => trim($key), 'desc' => 'mm 用户中心 API 密钥'],
            'mm_api_origin' => ['value' => rtrim(trim($origin), '/'), 'desc' => 'mm 用户中心安全域名 Origin'],
        ];
        $now = date('Y-m-d H:i:s');
        foreach ($values as $configKey => $item) {
            if ($item['value'] === '') {
                continue;
            }
            $existing = Db::table('system_config')->where('config_key', $configKey)->find();
            if ($existing) {
                Db::table('system_config')->where('config_key', $configKey)->update([
                    'config_value' => $item['value'],
                    'config_desc'  => $existing['config_desc'] ?: $item['desc'],
                    'updated_at'   => $now,
                ]);
            } else {
                Db::table('system_config')->insert([
                    'config_key'   => $configKey,
                    'config_value' => $item['value'],
                    'config_desc'  => $item['desc'],
                    'updated_at'   => $now,
                ]);
            }
        }
    }
}