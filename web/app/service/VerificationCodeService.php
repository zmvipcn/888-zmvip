<?php

namespace app\service;

use think\facade\Db;

class VerificationCodeService
{
    const CODE_LENGTH = 6;
    const RESEND_INTERVAL_SECONDS = 60;
    
    private function getConfig($key, $default = '')
    {
        $config = Db::table('system_config')->where('config_key', $key)->find();
        return $config ? $config['config_value'] : $default;
    }
    
    private function getCodeExpireMinutes($type)
    {
        if ($type === 'phone') {
            return intval($this->getConfig('sms_code_expire', 5));
        }
        return intval($this->getConfig('email_code_expire', 10));
    }
    
    public function generateCode($type, $target, $userId = null)
    {
        $code = str_pad(mt_rand(0, 999999), self::CODE_LENGTH, '0', STR_PAD_LEFT);
        
        $expireMinutes = $this->getCodeExpireMinutes($type);
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . $expireMinutes . ' minutes'));
        
        Db::table('verification_codes')->insert([
            'type' => $type,
            'target' => $target,
            'code' => $code,
            'user_id' => $userId,
            'expires_at' => $expiresAt,
            'created_at' => date('Y-m-d H:i:s')
        ]);
        
        return $code;
    }
    
    public function verifyCode($type, $target, $code)
    {
        $record = Db::table('verification_codes')
            ->where('type', $type)
            ->where('target', $target)
            ->where('code', $code)
            ->where('used', 0)
            ->where('expires_at', '>', date('Y-m-d H:i:s'))
            ->order('created_at', 'desc')
            ->find();
        
        if (!$record) {
            return false;
        }
        
        Db::table('verification_codes')
            ->where('id', $record['id'])
            ->update(['used' => 1]);
        
        return true;
    }
    
    public function canResend($type, $target)
    {
        $lastCode = Db::table('verification_codes')
            ->where('type', $type)
            ->where('target', $target)
            ->order('created_at', 'desc')
            ->find();
        
        if (!$lastCode) {
            return true;
        }
        
        $lastTime = strtotime($lastCode['created_at']);
        $now = time();
        
        return ($now - $lastTime) >= self::RESEND_INTERVAL_SECONDS;
    }
    
    public function getResendWaitTime($type, $target)
    {
        $lastCode = Db::table('verification_codes')
            ->where('type', $type)
            ->where('target', $target)
            ->order('created_at', 'desc')
            ->find();
        
        if (!$lastCode) {
            return 0;
        }
        
        $lastTime = strtotime($lastCode['created_at']);
        $now = time();
        $waitTime = self::RESEND_INTERVAL_SECONDS - ($now - $lastTime);
        
        return max(0, $waitTime);
    }
    
    public function sendSmsCode($phone, $code)
    {
        $provider = $this->getConfig('sms_provider', '');
        
        if (empty($provider)) {
            return ['success' => false, 'message' => '短信服务未配置'];
        }
        
        if ($provider === 'aliyun') {
            return $this->sendAliyunSms($phone, $code);
        } elseif ($provider === 'tencent') {
            return $this->sendTencentSms($phone, $code);
        }
        
        return ['success' => false, 'message' => '未知的短信服务商'];
    }
    
    private function sendAliyunSms($phone, $code)
    {
        $accessKeyId = $this->getConfig('aliyun_access_key_id');
        $accessKeySecret = $this->getConfig('aliyun_access_key_secret');
        $signName = $this->getConfig('sms_sign_name');
        $templateCode = $this->getConfig('sms_template_code');
        $region = $this->getConfig('aliyun_sms_region', 'cn-hangzhou');
        
        if (empty($accessKeyId) || empty($accessKeySecret) || empty($signName) || empty($templateCode)) {
            return ['success' => false, 'message' => '阿里云短信配置不完整'];
        }
        
        $params = [
            'PhoneNumbers' => $phone,
            'SignName' => $signName,
            'TemplateCode' => $templateCode,
            'TemplateParam' => json_encode(['code' => $code])
        ];
        
        $apiUrl = 'https://dysmsapi.aliyuncs.com/';
        $params['Action'] = 'SendSms';
        $params['Version'] = '2017-05-25';
        $params['Format'] = 'JSON';
        $params['AccessKeyId'] = $accessKeyId;
        $params['SignatureMethod'] = 'HMAC-SHA1';
        $params['Timestamp'] = gmdate('Y-m-d\TH:i:s\Z');
        $params['SignatureVersion'] = '1.0';
        $params['SignatureNonce'] = uniqid();
        $params['RegionId'] = $region;
        
        ksort($params);
        
        $queryString = '';
        foreach ($params as $key => $value) {
            $queryString .= '&' . $this->percentEncode($key) . '=' . $this->percentEncode($value);
        }
        $queryString = substr($queryString, 1);
        
        $stringToSign = 'GET&%2F&' . $this->percentEncode($queryString);
        $signature = base64_encode(hash_hmac('sha1', $stringToSign, $accessKeySecret . '&', true));
        
        $url = $apiUrl . '?Signature=' . $this->percentEncode($signature) . '&' . $queryString;
        
        try {
            $response = file_get_contents($url);
            $result = json_decode($response, true);
            
            if (isset($result['Code']) && $result['Code'] === 'OK') {
                return ['success' => true, 'message' => '短信发送成功'];
            }
            
            return ['success' => false, 'message' => $result['Message'] ?? '短信发送失败'];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => '短信发送异常：' . $e->getMessage()];
        }
    }
    
    private function sendTencentSms($phone, $code)
    {
        $secretId = $this->getConfig('tencent_secret_id');
        $secretKey = $this->getConfig('tencent_secret_key');
        $appId = $this->getConfig('tencent_sms_app_id');
        $signName = $this->getConfig('sms_sign_name');
        $templateId = $this->getConfig('sms_template_code');
        $region = $this->getConfig('tencent_sms_region', 'ap-guangzhou');
        
        if (empty($secretId) || empty($secretKey) || empty($appId) || empty($signName) || empty($templateId)) {
            return ['success' => false, 'message' => '腾讯云短信配置不完整'];
        }
        
        $host = 'sms.tencentcloudapi.com';
        $action = 'SendSms';
        $version = '2021-01-11';
        $timestamp = time();
        $date = gmdate('Y-m-d', $timestamp);
        
        $payload = json_encode([
            'PhoneNumberSet' => ['+86' . $phone],
            'SmsSdkAppId' => $appId,
            'SignName' => $signName,
            'TemplateId' => $templateId,
            'TemplateParamSet' => [$code]
        ]);
        
        $httpRequestMethod = 'POST';
        $canonicalUri = '/';
        $canonicalQueryString = '';
        $canonicalHeaders = "content-type:application/json\nhost:{$host}\n";
        $signedHeaders = 'content-type;host';
        $hashedRequestPayload = hash('sha256', $payload);
        $canonicalRequest = $httpRequestMethod . "\n" . $canonicalUri . "\n" . $canonicalQueryString . "\n" . $canonicalHeaders . "\n" . $signedHeaders . "\n" . $hashedRequestPayload;
        
        $algorithm = 'TC3-HMAC-SHA256';
        $hashedCanonicalRequest = hash('sha256', $canonicalRequest);
        $stringToSign = $algorithm . "\n" . $timestamp . "\n" . $date . "/sms/tc3_request\n" . $hashedCanonicalRequest;
        
        $secretDate = hash_hmac('sha256', $date, 'TC3' . $secretKey, true);
        $secretService = hash_hmac('sha256', 'sms', $secretDate, true);
        $secretSigning = hash_hmac('sha256', 'tc3_request', $secretService, true);
        $signature = hash_hmac('sha256', $stringToSign, $secretSigning);
        
        $authorization = $algorithm . ' Credential=' . $secretId . '/' . $date . '/sms/tc3_request, SignedHeaders=' . $signedHeaders . ', Signature=' . $signature;
        
        $headers = [
            'Content-Type: application/json',
            'Host: ' . $host,
            'X-TC-Action: ' . $action,
            'X-TC-Version: ' . $version,
            'X-TC-Region: ' . $region,
            'X-TC-Timestamp: ' . $timestamp,
            'Authorization: ' . $authorization
        ];
        
        try {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, 'https://' . $host);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            
            $response = curl_exec($ch);
            curl_close($ch);
            
            $result = json_decode($response, true);
            
            if (isset($result['Response']['SendStatusSet'][0]['Code']) && $result['Response']['SendStatusSet'][0]['Code'] === 'Ok') {
                return ['success' => true, 'message' => '短信发送成功'];
            }
            
            $errorMsg = $result['Response']['Error']['Message'] ?? $result['Response']['SendStatusSet'][0]['Message'] ?? '短信发送失败';
            return ['success' => false, 'message' => $errorMsg];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => '短信发送异常：' . $e->getMessage()];
        }
    }
    
    private function percentEncode($str)
    {
        $res = urlencode($str);
        $res = str_replace('+', '%20', $res);
        $res = str_replace('*', '%2A', $res);
        $res = str_replace('%7E', '~', $res);
        return $res;
    }
    
    public function sendEmailCode($email, $code)
    {
        $emailEnabled = $this->getConfig('email_enabled', '0');
        
        if ($emailEnabled !== '1') {
            return ['success' => false, 'message' => '邮箱服务未启用'];
        }
        
        $smtpHost = $this->getConfig('smtp_host');
        $smtpPort = intval($this->getConfig('smtp_port', 465));
        $smtpUsername = $this->getConfig('smtp_username');
        $smtpPassword = $this->getConfig('smtp_password');
        $smtpFromName = $this->getConfig('smtp_from_name', '炒股记录系统');
        $smtpEncryption = $this->getConfig('smtp_encryption', 'ssl');
        
        if (empty($smtpHost) || empty($smtpUsername) || empty($smtpPassword)) {
            return ['success' => false, 'message' => '邮箱配置不完整'];
        }
        
        $expireMinutes = $this->getCodeExpireMinutes('email');
        $siteName = $this->getConfig('site_name', '炒股记录系统');
        
        $subject = '【' . $siteName . '】验证码';
        $body = "您正在进行验证操作，验证码为：{$code}\n\n";
        $body .= "验证码有效期为{$expireMinutes}分钟，请尽快使用。\n\n";
        $body .= "如非本人操作，请忽略此邮件。\n\n";
        $body .= "-- {$siteName}";
        
        try {
            $socketPrefix = ($smtpEncryption === 'ssl') ? 'ssl://' : (($smtpEncryption === 'tls') ? 'tls://' : '');
            $socketHost = $socketPrefix . $smtpHost;
            
            $socket = fsockopen($socketHost, $smtpPort, $errno, $errstr, 30);
            
            if (!$socket) {
                return ['success' => false, 'message' => '无法连接邮件服务器：' . $errstr];
            }
            
            $this->smtpRead($socket);
            
            $this->smtpSend($socket, 'EHLO ' . $smtpHost);
            $this->smtpRead($socket);
            
            if ($smtpEncryption === 'tls') {
                $this->smtpSend($socket, 'STARTTLS');
                $this->smtpRead($socket);
                $this->smtpSend($socket, 'EHLO ' . $smtpHost);
                $this->smtpRead($socket);
            }
            
            $this->smtpSend($socket, 'AUTH LOGIN');
            $this->smtpRead($socket);
            $this->smtpSend($socket, base64_encode($smtpUsername));
            $this->smtpRead($socket);
            $this->smtpSend($socket, base64_encode($smtpPassword));
            $this->smtpRead($socket);
            
            $this->smtpSend($socket, 'MAIL FROM: <' . $smtpUsername . '>');
            $this->smtpRead($socket);
            
            $this->smtpSend($socket, 'RCPT TO: <' . $email . '>');
            $this->smtpRead($socket);
            
            $this->smtpSend($socket, 'DATA');
            $this->smtpRead($socket);
            
            $headers = [
                'From: ' . $smtpFromName . ' <' . $smtpUsername . '>',
                'To: ' . $email,
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
                ''
            ];
            
            $this->smtpSend($socket, implode("\r\n", $headers) . "\r\n" . $body . "\r\n.");
            $this->smtpRead($socket);
            
            $this->smtpSend($socket, 'QUIT');
            fclose($socket);
            
            return ['success' => true, 'message' => '邮件发送成功'];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => '邮件发送异常：' . $e->getMessage()];
        }
    }
    
    private function smtpSend($socket, $data)
    {
        fwrite($socket, $data . "\r\n");
    }
    
    private function smtpRead($socket)
    {
        $response = '';
        while ($line = fgets($socket, 515)) {
            $response .= $line;
            if (substr($line, 3, 1) === ' ') {
                break;
            }
        }
        return $response;
    }
    
    public function cleanExpiredCodes()
    {
        Db::table('verification_codes')
            ->where('expires_at', '<', date('Y-m-d H:i:s'))
            ->delete();
    }
    
    public function sendCode($type, $target, $purpose = '')
    {
        $code = $this->generateCode($type, $target);
        
        if ($type === 'phone') {
            $result = $this->sendSmsCode($target, $code);
        } else {
            $result = $this->sendEmailCode($target, $code);
        }
        
        if ($result['success']) {
            return true;
        }
        
        return false;
    }
}
