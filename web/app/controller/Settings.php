<?php

namespace app\controller;

use app\BaseController;
use app\middleware\Auth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;
use app\model\Users;
use app\service\VerificationCodeService;
use app\service\MmAuthService;
use app\service\MmOpenApiService;
use app\service\MmTradePasswordService;

class Settings extends BaseController
{
    protected $middleware = [Auth::class];
    
    public function index()
    {
        $userId = Session::get('user_id');
        $pageTitle = '个人设置';
        
        $action = $this->request->post('action');
        $success = '';
        $error = '';
        
        $user = Users::find($userId);
        
        if ($this->request->isPost() && $action) {
            if ($action === 'update_profile') {
                $realName = sanitizeInput($this->request->post('real_name', ''));
                $signature = sanitizeInput($this->request->post('signature', ''));
                
                if (mb_strlen($signature, 'UTF-8') > 100) {
                    $error = '个性签名不能超过100个字！';
                } else {
                    $authService = new MmAuthService();
                    $result = $authService->updateProfile($user, (string) Session::get('mm_token', ''), $realName, $signature);
                    if (($result['ok'] ?? false) !== true) {
                        $error = (string) ($result['message'] ?? '个人信息更新失败');
                    } else {
                        Session::set('real_name', (string) $user->real_name);
                        
                        logOperation('update_profile', 'settings', '更新个人信息');
                        $success = '个人信息更新成功！';
                        $user = Users::find($userId);
                    }
                }
                
            } elseif ($action === 'update_username') {
                $username = sanitizeInput($this->request->post('username', ''));
                
                if (empty($username)) {
                    $error = '用户名不能为空！';
                } elseif (strlen($username) < 3 || strlen($username) > 20) {
                    $error = '用户名长度必须在3-20个字符之间！';
                } else {
                    $existing = Db::table('users')->where('username', $username)->where('id', '<>', $userId)->find();
                    if ($existing) {
                        $error = '用户名已被使用！';
                    } else {
                        $user->username = $username;
                        $user->updated_at = date('Y-m-d H:i:s');
                        $user->save();
                        
                        logOperation('update_username', 'settings', '修改用户名为：' . $username);
                        $success = '用户名修改成功！';
                        $user = Users::find($userId);
                    }
                }
                
            } elseif ($action === 'bind_phone') {
                $phone = sanitizeInput($this->request->post('phone', ''));
                $verifyCode = $this->request->post('verify_code', '');
                
                if (empty($phone)) {
                    $error = '请输入手机号！';
                } elseif (!preg_match('/^1[3-9]\d{9}$/', $phone)) {
                    $error = '手机号格式不正确！';
                } elseif (empty($verifyCode)) {
                    $error = '请输入验证码！';
                } else {
                    $codeService = new VerificationCodeService();
                    if (!$codeService->verifyCode('phone', $phone, $verifyCode)) {
                        $error = '验证码错误或已过期！';
                    } else {
                        $existing = Db::table('users')->where('phone', $phone)->where('id', '<>', $userId)->find();
                        if ($existing) {
                            $error = '该手机号已被其他用户绑定！';
                        } else {
                            $authService = new MmAuthService();
                            $result = $authService->updateContacts($user, (string) Session::get('mm_token', ''), $phone, (string) $user->email);
                            if (($result['ok'] ?? false) !== true) {
                                $error = (string) ($result['message'] ?? '手机号同步失败');
                            } else {
                                logOperation('bind_phone', 'settings', '绑定手机号：' . substr($phone, 0, 3) . '****' . substr($phone, -4));
                                $success = '手机号绑定成功！';
                                $user = Users::find($userId);
                            }
                        }
                    }
                }
                
            } elseif ($action === 'bind_email') {
                $email = sanitizeInput($this->request->post('email', ''));
                $verifyCode = $this->request->post('verify_code', '');
                
                if (empty($email)) {
                    $error = '请输入邮箱！';
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $error = '邮箱格式不正确！';
                } elseif (empty($verifyCode)) {
                    $error = '请输入验证码！';
                } else {
                    $codeService = new VerificationCodeService();
                    if (!$codeService->verifyCode('email', $email, $verifyCode)) {
                        $error = '验证码错误或已过期！';
                    } else {
                        $existing = Db::table('users')->where('email', $email)->where('id', '<>', $userId)->find();
                        if ($existing) {
                            $error = '该邮箱已被其他用户绑定！';
                        } else {
                            $authService = new MmAuthService();
                            $result = $authService->updateContacts($user, (string) Session::get('mm_token', ''), (string) $user->phone, $email);
                            if (($result['ok'] ?? false) !== true) {
                                $error = (string) ($result['message'] ?? '邮箱同步失败');
                            } else {
                                logOperation('bind_email', 'settings', '绑定邮箱：' . substr($email, 0, 3) . '***@' . explode('@', $email)[1]);
                                $success = '邮箱绑定成功！';
                                $user = Users::find($userId);
                            }
                        }
                    }
                }
                
            } elseif ($action === 'upload_avatar') {
                $avatarData = $this->request->post('avatar_data', '');
                
                if (empty($avatarData)) {
                    $error = '请选择头像图片！';
                } else {
                    if (strpos($avatarData, 'data:image/') === 0) {
                        $uploadDir = public_path() . 'uploads/avatars/';
                        if (!is_dir($uploadDir)) {
                            mkdir($uploadDir, 0755, true);
                        }
                        
                        $avatarData = str_replace(' ', '+', $avatarData);
                        $avatarData = substr($avatarData, strpos($avatarData, ',') + 1);
                        $imageData = base64_decode($avatarData);
                        
                        $filename = 'avatar_' . $userId . '_' . time() . '.png';
                        $filepath = $uploadDir . $filename;
                        
                        if (file_put_contents($filepath, $imageData)) {
                            $avatarUrl = '/uploads/avatars/' . $filename;
                            $token = (string) Session::get('mm_token', '');
                            $synced = false;
                            
                            $mmUpload = (new MmOpenApiService())->uploadFile($token, $filepath, $filename);
                            if (($mmUpload['ok'] ?? false) === true) {
                                $mmAvatar = (string) ($mmUpload['data']['url'] ?? '');
                                if ($mmAvatar !== '') {
                                    $authService = new MmAuthService();
                                    $result = $authService->updateProfile(
                                        $user,
                                        $token,
                                        (string) $user->real_name,
                                        (string) $user->signature,
                                        $mmAvatar
                                    );
                                    if (($result['ok'] ?? false) === true) {
                                        $synced = true;
                                    } else {
                                        $error = (string) ($result['message'] ?? '头像同步失败');
                                    }
                                }
                            }
                            
                            if (!$synced) {
                                if (!empty($user->avatar) && str_starts_with((string) $user->avatar, '/')) {
                                    $oldFile = public_path() . ltrim((string) $user->avatar, '/');
                                    if (file_exists($oldFile)) {
                                        unlink($oldFile);
                                    }
                                }
                                Db::table('users')->where('id', $userId)->update([
                                    'avatar' => $avatarUrl,
                                    'updated_at' => date('Y-m-d H:i:s')
                                ]);
                                if ($error === '') {
                                    $error = '头像已保存，但用户中心同步失败，请重新登录后再试';
                                }
                            } else {
                                $success = '头像更新成功！';
                            }
                            
                            logOperation('upload_avatar', 'settings', '上传头像');
                            $user = Users::find($userId);
                        } else {
                            $error = '头像保存失败！';
                        }
                    } else {
                        $error = '图片格式不正确！';
                    }
                }
                
            } elseif ($action === 'change_password') {
                $currentPassword = $this->request->post('current_password', '');
                $newPassword = $this->request->post('new_password', '');
                $confirmPassword = $this->request->post('confirm_password', '');
                
                if (strlen($newPassword) < 6 || strlen($newPassword) > 64) {
                    $error = '新密码长度需为 6-64 位！';
                } elseif ($newPassword !== $confirmPassword) {
                    $error = '两次输入的新密码不一致！';
                } else {
                    $authService = new MmAuthService();
                    $result = $authService->changePassword(
                        $user,
                        (string) Session::get('mm_token', ''),
                        (string) $currentPassword,
                        (string) $newPassword
                    );
                    if (($result['ok'] ?? false) !== true) {
                        $error = (string) ($result['message'] ?? '密码修改失败');
                    } else {
                        logOperation('change_password', 'settings', '修改密码');
                        $success = '密码修改成功！';
                    }
                }
                
            } elseif ($action === 'set_second_password') {
                $secondPassword = $this->request->post('second_password', '');
                $confirmSecondPassword = $this->request->post('confirm_second_password', '');
                
                if (!validateSecondPassword($secondPassword)) {
                    $error = '交易密码必须是 6 位纯数字！';
                } elseif ($secondPassword !== $confirmSecondPassword) {
                    $error = '两次输入的交易密码不一致！';
                } else {
                    $result = (new MmTradePasswordService())->set($user, $secondPassword);
                    if (($result['ok'] ?? false) !== true) {
                        $error = (string) ($result['message'] ?? '交易密码设置失败');
                    } else {
                        logOperation('set_second_password', 'settings', '设置交易密码');
                        $success = '交易密码设置成功！';
                    }
                }
                
            } elseif ($action === 'change_second_password') {
                $currentSecondPassword = $this->request->post('current_second_password', '');
                $newSecondPassword = $this->request->post('new_second_password', '');
                $confirmSecondPassword = $this->request->post('confirm_second_password', '');
                
                if (!validateSecondPassword($newSecondPassword)) {
                    $error = '新交易密码必须是 6 位纯数字！';
                } elseif ($newSecondPassword !== $confirmSecondPassword) {
                    $error = '两次输入的新交易密码不一致！';
                } else {
                    $result = (new MmTradePasswordService())->set($user, $newSecondPassword, (string) $currentSecondPassword);
                    if (($result['ok'] ?? false) !== true) {
                        $error = (string) ($result['message'] ?? '交易密码修改失败');
                    } else {
                        logOperation('change_second_password', 'settings', '修改交易密码');
                        $success = '交易密码修改成功！';
                    }
                }
            }
        }
        
        $currentUser = getCurrentUser();
        $tradeStatus = (new MmTradePasswordService())->status($user);
        $tradePasswordSet = ($tradeStatus['ok'] ?? false) === true && !empty($tradeStatus['set']);
        
        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'user' => $user,
            'tradePasswordSet' => $tradePasswordSet,
            'success' => $success,
            'error' => $error,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token')
        ]);
        
        return View::fetch('settings/index');
    }
    
    public function updateTradeSettings()
    {
        if (!$this->request->isPost()) {
            return redirect('/stocks');
        }
        
        $userId = Session::get('user_id');
        
        // 获取表单数据并转换
        $commissionRate = floatval($this->request->post('commission_rate', 2.5)) / 10000; // 万分之转换为小数
        $minCommission = floatval($this->request->post('min_commission', 5));
        $stampDutyRate = floatval($this->request->post('stamp_duty_rate', 1)) / 1000; // 千分之转换为小数
        $shTransferFeeRate = floatval($this->request->post('sh_transfer_fee_rate', 0.1)) / 10000; // 万分之转换为小数
        $szTransferFeeRate = floatval($this->request->post('sz_transfer_fee_rate', 0)) / 10000; // 万分之转换为小数
        
        // 检查是否已有设置记录
        $existing = Db::table('user_settings')->where('user_id', $userId)->find();
        
        $data = [
            'commission_rate' => $commissionRate,
            'min_commission' => $minCommission,
            'stamp_duty_rate' => $stampDutyRate,
            'sh_transfer_fee_rate' => $shTransferFeeRate,
            'sz_transfer_fee_rate' => $szTransferFeeRate,
            'updated_at' => date('Y-m-d H:i:s')
        ];
        
        if ($existing) {
            Db::table('user_settings')
                ->where('user_id', $userId)
                ->update($data);
        } else {
            $data['user_id'] = $userId;
            $data['created_at'] = date('Y-m-d H:i:s');
            Db::table('user_settings')->insert($data);
        }
        
        logOperation('update_trade_settings', 'settings', "更新交易设置：佣金比例{$commissionRate}，最低佣金{$minCommission}元，印花税率{$stampDutyRate}，沪市过户费率{$shTransferFeeRate}，深市过户费率{$szTransferFeeRate}");
        
        Session::set('success', '交易设置保存成功！');
        return redirect('/stocks');
    }
    
    public function sendBindCode()
    {
        if (!$this->request->isPost()) {
            return jsonResponse([], 405, '请求方法不允许');
        }
        
        $type = $this->request->post('type', 'phone');
        $target = sanitizeInput($this->request->post('target', ''));
        
        if (empty($target)) {
            return jsonResponse([], 400, '请输入' . ($type === 'phone' ? '手机号' : '邮箱'));
        }
        
        if ($type === 'phone' && !preg_match('/^1[3-9]\d{9}$/', $target)) {
            return jsonResponse([], 400, '手机号格式不正确');
        }
        
        if ($type === 'email' && !filter_var($target, FILTER_VALIDATE_EMAIL)) {
            return jsonResponse([], 400, '邮箱格式不正确');
        }
        
        $userId = Session::get('user_id');
        $existing = Db::table('users')->where($type, $target)->where('id', '<>', $userId)->find();
        if ($existing) {
            return jsonResponse([], 400, '该' . ($type === 'phone' ? '手机号' : '邮箱') . '已被其他用户绑定');
        }
        
        $codeService = new VerificationCodeService();
        
        if (!$codeService->canResend($type, $target)) {
            $waitTime = $codeService->getResendWaitTime($type, $target);
            return jsonResponse([], 400, "请等待 {$waitTime} 秒后再发送");
        }
        
        $code = $codeService->generateCode($type, $target, $userId);
        
        $result = null;
        if ($type === 'phone') {
            $result = $codeService->sendSmsCode($target, $code);
        } else {
            $result = $codeService->sendEmailCode($target, $code);
        }
        
        if (!$result || !$result['success']) {
            return jsonResponse([], 500, $result['message'] ?? '验证码发送失败，请稍后重试');
        }
        
        logOperation('send_bind_code', 'settings', "发送绑定验证码到 {$type}: {$target}");
        
        return jsonResponse([
            'message' => '验证码已发送',
            'masked_target' => $type === 'phone' 
                ? substr($target, 0, 3) . '****' . substr($target, -4)
                : substr($target, 0, 3) . '***@' . explode('@', $target)[1]
        ], 200, '发送成功');
    }
}
