<?php
declare(strict_types=1);

namespace app\service;

use app\model\Users as UserModel;
use think\facade\Db;
use Throwable;

class MmAuthService
{
    private MmOpenApiService $api;

    public function __construct(?MmOpenApiService $api = null)
    {
        $this->api = $api ?? new MmOpenApiService();
    }

    public function api(): MmOpenApiService
    {
        return $this->api;
    }

    public function login(string $account, string $password): array
    {
        $account = trim($account);
        if ($account === '' || $password === '') {
            return ['ok' => false, 'message' => '请输入用户中心账号和密码'];
        }
        if (!$this->api->isConfigured()) {
            return ['ok' => false, 'message' => '用户中心接口未配置，请联系管理员'];
        }

        try {
            $result = $this->api->login($account, $password);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '用户中心接口异常，请稍后重试'];
        }

        if (($result['ok'] ?? false) !== true) {
            // 兼容：允许使用本站用户名登录，按本地映射的 UID 重试
            $local = UserModel::where('username', $account)
                ->whereOr('phone', $account)
                ->whereOr('email', $account)
                ->find();
            $uid = $local ? (int) ($local->mm_uid ?: $local->id) : 0;
            if ($uid > 0 && (string) $uid !== $account) {
                try {
                    $result = $this->api->login((string) $uid, $password);
                } catch (Throwable $e) {
                    $result = ['ok' => false, 'message' => '用户中心接口异常，请稍后重试'];
                }
            }
        }

        if (($result['ok'] ?? false) !== true) {
            $message = trim((string) ($result['message'] ?? ''));
            return ['ok' => false, 'message' => $message !== '' ? $message : '账号或密码错误'];
        }

        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $token = trim((string) ($data['token'] ?? ''));
        $mmUser = is_array($data['user'] ?? null) ? $data['user'] : [];
        $uid = (int) ($mmUser['uid'] ?? 0);
        if ($token === '' || $uid <= 0) {
            return ['ok' => false, 'message' => '用户中心登录返回数据不完整'];
        }

        try {
            $full = $this->api->me($token);
            if (is_array($full) && (int) ($full['uid'] ?? 0) === $uid) {
                $mmUser = $full;
            }
        } catch (Throwable $e) {
        }
        if (array_key_exists('status', $mmUser) && (int) $mmUser['status'] !== 1) {
            return ['ok' => false, 'message' => '用户中心账号已被停用'];
        }

        $user = $this->ensureUserByMm($mmUser);
        if (!$user) {
            return ['ok' => false, 'message' => '同步本站用户失败，请稍后重试'];
        }
        if ((int) $user->status !== 1) {
            return ['ok' => false, 'message' => '本站账号已被停用，请联系管理员'];
        }

        try {
            $this->syncUser($user, $mmUser);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '保存登录信息失败，请稍后重试'];
        }

        return [
            'ok'         => true,
            'message'    => 'ok',
            'user'       => $user,
            'token'      => $token,
            'expires_at' => (string) ($data['expires_at'] ?? ''),
        ];
    }

    public function ensureUserByMm(array $mmUser): ?UserModel
    {
        $uid = (int) ($mmUser['uid'] ?? 0);
        if ($uid <= 0) {
            return null;
        }

        $user = UserModel::where('mm_uid', $uid)->find();
        if ($user) {
            return $user;
        }

        $sameId = UserModel::find($uid);
        if ($sameId) {
            Db::table('users')->where('id', (int) $sameId->id)->update(['mm_uid' => $uid]);
            $sameId->mm_uid = $uid;
            return $sameId;
        }

        return $this->createUser($uid, $mmUser);
    }

    public function refreshProfile(UserModel $user, string $token): array
    {
        if ((int) ($user->mm_uid ?? 0) <= 0) {
            return ['ok' => false, 'message' => '本站账号未绑定用户中心'];
        }
        if ($token === '') {
            return ['ok' => false, 'message' => '用户中心登录已失效，请重新登录'];
        }
        try {
            $mmUser = $this->api->me($token);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '读取用户中心资料失败'];
        }
        if (!is_array($mmUser) || (int) ($mmUser['uid'] ?? 0) !== (int) $user->mm_uid) {
            return ['ok' => false, 'message' => '用户中心登录已失效，请重新登录'];
        }
        $this->syncUser($user, $mmUser);
        return ['ok' => true, 'message' => 'ok', 'user' => $mmUser];
    }

    public function refreshContacts(UserModel $user, string $token, bool $force = false): array
    {
        if ((int) ($user->mm_uid ?? 0) <= 0) {
            return ['ok' => false, 'message' => '本站账号未绑定用户中心', 'phone' => (string) $user->phone, 'email' => (string) $user->email];
        }
        if ($token === '') {
            return ['ok' => false, 'message' => '用户中心登录已失效，请重新登录', 'phone' => (string) $user->phone, 'email' => (string) $user->email];
        }

        try {
            $result = $this->api->contacts($token);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '读取用户中心联系方式失败', 'phone' => (string) $user->phone, 'email' => (string) $user->email];
        }
        if (($result['ok'] ?? false) !== true) {
            return ['ok' => false, 'message' => $this->contactErrorMessage($result), 'phone' => (string) $user->phone, 'email' => (string) $user->email];
        }

        $phone = mb_substr(trim((string) ($result['data']['phone'] ?? '')), 0, 20);
        $email = mb_substr(trim((string) ($result['data']['email'] ?? '')), 0, 100);
        if ((string) $user->phone !== $phone || (string) $user->email !== $email) {
            Db::table('users')->where('id', (int) $user->id)->update([
                'phone'      => $phone,
                'email'      => $email,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }

        return ['ok' => true, 'message' => 'ok', 'phone' => $phone, 'email' => $email];
    }

    public function updateContacts(UserModel $user, string $token, string $phone, string $email): array
    {
        if ((int) ($user->mm_uid ?? 0) <= 0) {
            return ['ok' => false, 'message' => '本站账号未绑定用户中心'];
        }
        if ($token === '') {
            return ['ok' => false, 'message' => '用户中心登录已失效，请重新登录后再保存'];
        }

        try {
            $result = $this->api->updateContacts($token, $phone, $email);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '用户中心接口异常，请稍后重试'];
        }
        if (($result['ok'] ?? false) !== true) {
            return ['ok' => false, 'message' => $this->contactErrorMessage($result)];
        }

        $phone = mb_substr(trim((string) ($result['data']['phone'] ?? $phone)), 0, 20);
        $email = mb_substr(trim((string) ($result['data']['email'] ?? $email)), 0, 100);
        Db::table('users')->where('id', (int) $user->id)->update([
            'phone'      => $phone,
            'email'      => $email,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return ['ok' => true, 'message' => 'ok', 'phone' => $phone, 'email' => $email];
    }

    public function updateProfile(UserModel $user, string $token, string $realName, string $signature, string $avatar = ''): array
    {
        if ($token === '') {
            return ['ok' => false, 'message' => '用户中心登录已失效，请重新登录后再保存'];
        }
        $realName = mb_substr(trim($realName), 0, 32);
        if ($realName === '') {
            $realName = (string) ($user->real_name ?: $user->username);
        }
        $bio = mb_substr(trim($signature), 0, 120);
        $avatarPath = $this->toMmPath($avatar !== '' ? $avatar : (string) $user->avatar);

        try {
            $result = $this->api->updateProfile($token, $realName, $avatarPath, $bio);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '用户中心接口异常，请稍后重试'];
        }
        if (($result['ok'] ?? false) !== true) {
            $message = trim((string) ($result['message'] ?? ''));
            return ['ok' => false, 'message' => $message !== '' ? $message : '用户中心资料保存失败'];
        }

        $mmUser = $result['data']['user'] ?? null;
        if (is_array($mmUser)) {
            $this->syncUser($user, $mmUser);
        }
        return ['ok' => true, 'message' => 'ok', 'user' => $mmUser];
    }

    public function changePassword(UserModel $user, string $token, string $oldPassword, string $newPassword): array
    {
        if ($token === '') {
            return ['ok' => false, 'message' => '用户中心登录已失效，请重新登录后再修改'];
        }
        try {
            $result = $this->api->changePassword($token, $oldPassword, $newPassword);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '用户中心接口异常，请稍后重试'];
        }
        if (($result['ok'] ?? false) !== true) {
            $message = trim((string) ($result['message'] ?? ''));
            return ['ok' => false, 'message' => $message !== '' ? $message : '密码修改失败'];
        }
        return ['ok' => true, 'message' => 'ok'];
    }

    public function verifyPassword(string $account, string $password, int $expectedUid = 0): bool
    {
        if (trim($account) === '' || $password === '') {
            return false;
        }
        try {
            $result = $this->api->login(trim($account), $password);
        } catch (Throwable $e) {
            return false;
        }
        if (($result['ok'] ?? false) !== true) {
            return false;
        }

        $mmUser = is_array($result['data']['user'] ?? null) ? $result['data']['user'] : [];
        $uid = (int) ($mmUser['uid'] ?? 0);
        if ($uid <= 0) {
            return false;
        }
        return $expectedUid <= 0 || $uid === $expectedUid;
    }

    public function syncUser(UserModel $user, array $mmUser): void
    {
        $data = [
            'real_name'  => $this->displayName($mmUser),
            'role'       => $this->mapRole($mmUser, (string) $user->role),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        $avatar = trim((string) ($mmUser['avatar'] ?? ''));
        if ($avatar !== '') {
            $data['avatar'] = $avatar;
        }

        foreach (['phone' => 20, 'email' => 100] as $field => $maxLength) {
            $value = mb_substr(trim((string) ($mmUser[$field] ?? '')), 0, $maxLength);
            $data[$field] = $value;
        }

        $signature = mb_substr(trim((string) ($mmUser['signature'] ?? '')), 0, 100);
        if ($signature === '') {
            $signature = mb_substr(trim((string) ($mmUser['bio'] ?? '')), 0, 100);
        }
        $data['signature'] = $signature;
        $data['bio'] = mb_substr(trim((string) ($mmUser['bio'] ?? '')), 0, 500);

        $changed = (string) ($user->role ?? '') !== (string) $data['role'];
        foreach ($data as $key => $value) {
            if ($key === 'role' || $key === 'updated_at') {
                continue;
            }
            if ((string) ($user->{$key} ?? '') === (string) $value) {
                unset($data[$key]);
            } else {
                $changed = true;
            }
        }
        if (!$changed) {
            return;
        }

        Db::table('users')->where('id', (int) $user->id)->update($data);
        foreach ($data as $key => $value) {
            $user->{$key} = $value;
        }
    }

    public function toMmPath(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        $origin = rtrim($this->api->assetBase(), '/');
        if ($origin !== '' && str_starts_with($url, $origin)) {
            return substr($url, strlen($origin));
        }
        if (preg_match('#^https?://[^/]+(/.*)$#i', $url, $m)) {
            return $m[1];
        }
        return $url;
    }

    private function createUser(int $uid, array $mmUser): ?UserModel
    {
        $idService = new UserIdService();
        $id = $idService->getNextAvailableId();

        $username = trim((string) ($mmUser['username'] ?? ''));
        if ($username === '' || Db::table('users')->where('username', $username)->find()) {
            $username = 'mm' . $uid;
        }
        $baseUsername = $username;
        $suffix = 1;
        while (Db::table('users')->where('username', $username)->find()) {
            $username = $baseUsername . '_' . $suffix;
            $suffix++;
            if ($suffix > 20) {
                $username = 'mm' . $uid . '_' . $id;
                break;
            }
        }

        try {
            Db::table('users')->insert([
                'id'             => $id,
                'mm_uid'         => $uid,
                'username'       => $username,
                'password'       => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                'second_password' => '',
                'real_name'      => $this->displayName($mmUser),
                'avatar'         => trim((string) ($mmUser['avatar'] ?? '')),
                'phone'          => mb_substr(trim((string) ($mmUser['phone'] ?? '')), 0, 20),
                'email'          => mb_substr(trim((string) ($mmUser['email'] ?? '')), 0, 100),
                'signature'      => mb_substr(trim((string) ($mmUser['signature'] ?? '')), 0, 100),
                'bio'            => mb_substr(trim((string) ($mmUser['bio'] ?? '')), 0, 500),
                'role'           => $this->mapRole($mmUser),
                'push_group'     => 'formal',
                'status'         => 1,
                'created_at'     => date('Y-m-d H:i:s'),
                'updated_at'     => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            return UserModel::where('mm_uid', $uid)->find();
        }

        return UserModel::where('mm_uid', $uid)->find();
    }

    private function contactErrorMessage(array $result): string
    {
        if ((int) ($result['http_code'] ?? 0) === 401) {
            return '用户中心登录已失效，请重新登录后再保存';
        }
        $message = trim((string) ($result['message'] ?? ''));
        return $message !== '' ? $message : '用户中心同步失败，请稍后重试';
    }

    private function displayName(array $mmUser): string
    {
        $name = trim((string) ($mmUser['nickname'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($mmUser['real_name'] ?? ''));
        }
        if ($name === '') {
            $name = trim((string) ($mmUser['username'] ?? ''));
        }
        if ($name === '') {
            $name = '用户 ' . (int) ($mmUser['uid'] ?? 0);
        }
        return mb_substr($name, 0, 50);
    }

    private function mapRole(array $mmUser, string $fallback = 'user'): string
    {
        return match ((string) ($mmUser['role'] ?? '')) {
            'super_admin', 'admin' => 'admin',
            'user'                 => 'user',
            default                => $fallback === 'admin' ? 'admin' : 'user',
        };
    }
}