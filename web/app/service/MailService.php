<?php

namespace app\service;

use think\facade\Db;
use think\facade\Log;

class MailService
{
    private static $config = [
        'host' => 'smtp.qq.com',
        'port' => 465,
        'username' => '',
        'password' => '',
        'from_name' => '',
        'from_email' => '',
        'encryption' => 'ssl'
    ];
    
    public static function send($to, $subject, $body, $isHtml = true)
    {
        if (empty($to)) {
            Log::write('Mail Error: Empty recipient', 'error');
            return false;
        }
        
        $config = self::getConfig();
        if (empty($config['username']) || empty($config['password']) || empty($config['from_email'])) {
            Log::write('Mail Error: Missing SMTP config - username: ' . ($config['username'] ?: 'empty') . ', from_email: ' . ($config['from_email'] ?: 'empty'), 'error');
            return false;
        }
        
        $socket = self::connect($config);
        if (!$socket) {
            Log::write('Mail Error: Failed to connect to SMTP server', 'error');
            return false;
        }
        
        if (!self::authenticate($socket, $config)) {
            Log::write('Mail Error: SMTP authentication failed', 'error');
            fclose($socket);
            return false;
        }
        
        if (!self::sendData($socket, $config, $to, $subject, $body, $isHtml)) {
            Log::write('Mail Error: Failed to send email data', 'error');
            fclose($socket);
            return false;
        }
        
        fclose($socket);
        Log::write('Mail Success: Email sent to ' . $to, 'info');
        return true;
    }
    
    private static function getConfig()
    {
        $dbConfig = Db::table('system_config')
            ->whereIn('config_key', ['smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_from_name', 'smtp_from_email', 'smtp_encryption'])
            ->column('config_value', 'config_key');
        
        return [
            'host' => $dbConfig['smtp_host'] ?? self::$config['host'],
            'port' => intval($dbConfig['smtp_port'] ?? self::$config['port']),
            'username' => $dbConfig['smtp_username'] ?? '',
            'password' => $dbConfig['smtp_password'] ?? '',
            'from_name' => $dbConfig['smtp_from_name'] ?? SITE_NAME,
            'from_email' => $dbConfig['smtp_from_email'] ?? '',
            'encryption' => $dbConfig['smtp_encryption'] ?? self::$config['encryption']
        ];
    }
    
    private static function connect($config)
    {
        $protocol = $config['encryption'] === 'ssl' ? 'ssl://' : '';
        $socket = @fsockopen($protocol . $config['host'], $config['port'], $errno, $errstr, 30);
        
        if (!$socket) {
            Log::write("Mail Error: Socket connection failed - errno: $errno, errstr: $errstr", 'error');
            return false;
        }
        
        $response = fgets($socket);
        Log::write("Mail Debug: Connected - $response", 'info');
        
        return $socket;
    }
    
    private static function authenticate($socket, $config)
    {
        fwrite($socket, "EHLO " . $config['host'] . "\r\n");
        while ($line = fgets($socket)) {
            Log::write("Mail Debug: EHLO response - $line", 'info');
            if (substr($line, 3, 1) === ' ') break;
        }
        
        if ($config['encryption'] === 'tls') {
            fwrite($socket, "STARTTLS\r\n");
            $response = fgets($socket);
            Log::write("Mail Debug: STARTTLS response - $response", 'info');
            stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            fwrite($socket, "EHLO " . $config['host'] . "\r\n");
            while ($line = fgets($socket)) {
                Log::write("Mail Debug: EHLO after STARTTLS - $line", 'info');
                if (substr($line, 3, 1) === ' ') break;
            }
        }
        
        fwrite($socket, "AUTH LOGIN\r\n");
        $response = fgets($socket);
        Log::write("Mail Debug: AUTH LOGIN response - $response", 'info');
        
        fwrite($socket, base64_encode($config['username']) . "\r\n");
        $response = fgets($socket);
        Log::write("Mail Debug: Username response - $response", 'info');
        
        fwrite($socket, base64_encode($config['password']) . "\r\n");
        $response = fgets($socket);
        Log::write("Mail Debug: Password response - $response", 'info');
        
        return strpos($response, '235') !== false;
    }
    
    private static function sendData($socket, $config, $to, $subject, $body, $isHtml)
    {
        fwrite($socket, "MAIL FROM: <{$config['from_email']}>\r\n");
        $response = fgets($socket);
        Log::write("Mail Debug: MAIL FROM response - $response", 'info');
        
        fwrite($socket, "RCPT TO: <$to>\r\n");
        $response = fgets($socket);
        Log::write("Mail Debug: RCPT TO response - $response", 'info');
        
        fwrite($socket, "DATA\r\n");
        $response = fgets($socket);
        Log::write("Mail Debug: DATA response - $response", 'info');
        
        $boundary = md5(time());
        $headers = "From: =?UTF-8?B?" . base64_encode($config['from_name']) . "?= <{$config['from_email']}>\r\n";
        $headers .= "To: <$to>\r\n";
        $headers .= "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        
        if ($isHtml) {
            $headers .= "Content-Type: multipart/alternative; boundary=\"$boundary\"\r\n";
        } else {
            $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
        }
        
        fwrite($socket, $headers . "\r\n");
        
        if ($isHtml) {
            $textBody = strip_tags($body);
            fwrite($socket, "--$boundary\r\n");
            fwrite($socket, "Content-Type: text/plain; charset=UTF-8\r\n\r\n");
            fwrite($socket, $textBody . "\r\n");
            fwrite($socket, "--$boundary\r\n");
            fwrite($socket, "Content-Type: text/html; charset=UTF-8\r\n\r\n");
            fwrite($socket, $body . "\r\n");
            fwrite($socket, "--$boundary--\r\n");
        } else {
            fwrite($socket, $body . "\r\n");
        }
        
        fwrite($socket, "\r\n.\r\n");
        $response = fgets($socket);
        Log::write("Mail Debug: End of data response - $response", 'info');
        
        fwrite($socket, "QUIT\r\n");
        
        return strpos($response, '250') !== false;
    }
    
    public static function sendNotificationEmail($userEmail, $title, $content, $link = '')
    {
        $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '888.zmvip.cn';
        $siteUrl = 'https://' . $host;
        $fullLink = $link ? $siteUrl . $link : $siteUrl;
        
        $body = self::renderEmailTemplate($title, $content, $fullLink);
        
        return self::send($userEmail, $title, $body, true);
    }
    
    private static function renderEmailTemplate($title, $content, $link)
    {
        $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '888.zmvip.cn';
        $siteUrl = 'https://' . $host;
        $siteName = SITE_NAME;
        
        return <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{$title}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f4f4f4; font-family: Arial, sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 600px; margin: 20px auto; background-color: #ffffff; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
        <tr>
            <td style="padding: 30px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 8px 8px 0 0; text-align: center;">
                <h1 style="color: #ffffff; margin: 0; font-size: 24px;">{$siteName}</h1>
            </td>
        </tr>
        <tr>
            <td style="padding: 30px;">
                <h2 style="color: #333; margin: 0 0 20px; font-size: 20px;">{$title}</h2>
                <p style="color: #666; line-height: 1.6; margin: 0 0 20px;">{$content}</p>
                <a href="{$link}" style="display: inline-block; padding: 12px 30px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff; text-decoration: none; border-radius: 5px; font-weight: bold;">点击查看详情</a>
            </td>
        </tr>
        <tr>
            <td style="padding: 20px 30px; background-color: #f8f9fa; border-radius: 0 0 8px 8px; text-align: center;">
                <p style="color: #999; font-size: 12px; margin: 0;">此邮件由系统自动发送，请勿直接回复。</p>
                <p style="color: #999; font-size: 12px; margin: 10px 0 0;">
                    <a href="{$siteUrl}" style="color: #667eea; text-decoration: none;">访问 {$siteName}</a>
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
    }
}
