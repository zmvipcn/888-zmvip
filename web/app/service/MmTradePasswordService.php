<?php
declare(strict_types=1);

namespace app\service;

use think\facade\Session;
use Throwable;

class MmTradePasswordService
{
    private MmOpenApiService $api;

    public function __construct(?MmOpenApiService $api = null)
    {
        $this->api = $api ?? new MmOpenApiService();
    }

    public function status($user): array
    {
        $context = $this->context($user);
        if (isset($context['error'])) {
            return ['ok' => false, 'set' => false, 'message' => $context['error'], 'data' => null];
        }

        try {
            $result = $this->api->wallet($context['token']);
        } catch (Throwable $e) {
            return ['ok' => false, 'set' => false, 'message' => '读取交易密码状态失败，请稍后重试', 'data' => null];
        }

        if (($result['ok'] ?? false) !== true) {
            return [
                'ok'      => false,
                'set'     => false,
                'message' => $this->message($result, '读取交易密码状态失败'),
                'data'    => null,
            ];
        }

        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        return [
            'ok'      => true,
            'set'     => !empty($data['trade_password_set']),
            'message' => 'ok',
            'data'    => $data,
        ];
    }

    public function verify($user, string $password): array
    {
        if ($password === '') {
            return ['ok' => false, 'message' => '请输入交易密码'];
        }

        $context = $this->context($user);
        if (isset($context['error'])) {
            return ['ok' => false, 'message' => $context['error']];
        }

        try {
            $result = $this->api->verifyTradePassword($context['token'], $password);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '交易密码验证失败，请稍后重试'];
        }

        if (($result['ok'] ?? false) === true) {
            return ['ok' => true, 'message' => 'ok'];
        }

        return ['ok' => false, 'message' => $this->message($result, '交易密码错误')];
    }

    public function set($user, string $newPassword, string $oldPassword = ''): array
    {
        $context = $this->context($user);
        if (isset($context['error'])) {
            return ['ok' => false, 'message' => $context['error']];
        }

        try {
            $result = $this->api->setTradePassword($context['token'], $newPassword, $oldPassword);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '交易密码设置失败，请稍后重试'];
        }

        if (($result['ok'] ?? false) === true) {
            return ['ok' => true, 'message' => 'ok'];
        }

        return ['ok' => false, 'message' => $this->message($result, '交易密码设置失败')];
    }

    private function context($user): array
    {
        if ($this->mmUid($user) <= 0) {
            return ['error' => '本站账号未绑定用户中心，请重新登录'];
        }

        $token = trim((string) Session::get('mm_token', ''));
        if ($token === '') {
            return ['error' => '用户中心登录已失效，请重新登录'];
        }

        return ['token' => $token];
    }

    private function mmUid($user): int
    {
        if (is_array($user)) {
            return (int) ($user['mm_uid'] ?? 0);
        }
        if (is_object($user)) {
            return (int) ($user->mm_uid ?? 0);
        }
        return 0;
    }

    private function message(array $result, string $fallback): string
    {
        $message = trim((string) ($result['message'] ?? ''));
        return $message !== '' ? $message : $fallback;
    }
}