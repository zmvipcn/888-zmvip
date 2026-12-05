<?php
namespace app\service;

use think\facade\Db;
use think\facade\Log;

class OssService
{
    private static $encryptionKey = null;
    
    public static function getEncryptionKey()
    {
        if (self::$encryptionKey !== null) {
            return self::$encryptionKey;
        }
        
        $keyRecord = Db::table('system_keys')->where('key_name', 'file_encryption_key')->find();
        
        if (!$keyRecord) {
            $key = bin2hex(random_bytes(32));
            Db::table('system_keys')->insert([
                'key_name' => 'file_encryption_key',
                'key_value' => base64_encode($key),
                'key_type' => 'aes-256-cbc',
                'description' => '文件加密主密钥',
                'created_at' => date('Y-m-d H:i:s')
            ]);
            self::$encryptionKey = $key;
        } else {
            self::$encryptionKey = base64_decode($keyRecord['key_value']);
        }
        
        return self::$encryptionKey;
    }
    
    public static function encrypt($data)
    {
        $key = self::getEncryptionKey();
        $iv = random_bytes(16);
        $encrypted = openssl_encrypt($data, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        return base64_encode($iv . $encrypted);
    }
    
    public static function decrypt($data)
    {
        $key = self::getEncryptionKey();
        $data = base64_decode($data);
        $iv = substr($data, 0, 16);
        $encrypted = substr($data, 16);
        return openssl_decrypt($encrypted, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    }
    
    public static function encryptFile($sourcePath, $destPath)
    {
        $key = self::getEncryptionKey();
        $iv = random_bytes(16);
        
        $content = file_get_contents($sourcePath);
        $encrypted = openssl_encrypt($content, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        
        $header = pack('N', strlen($iv)) . $iv;
        file_put_contents($destPath, $header . $encrypted);
        
        return true;
    }
    
    public static function decryptFile($sourcePath, $destPath)
    {
        $key = self::getEncryptionKey();
        
        $fp = fopen($sourcePath, 'rb');
        $ivLen = unpack('N', fread($fp, 4))[1];
        $iv = fread($fp, $ivLen);
        $encrypted = stream_get_contents($fp);
        fclose($fp);
        
        $decrypted = openssl_decrypt($encrypted, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        file_put_contents($destPath, $decrypted);
        
        return true;
    }
    
    public static function encryptVideoSegmented($sourcePath, $destPath, $segmentSize = 1048576)
    {
        $key = self::getEncryptionKey();
        $iv = random_bytes(16);
        
        $sourceFp = fopen($sourcePath, 'rb');
        $destFp = fopen($destPath, 'wb');
        
        fwrite($destFp, pack('N', strlen($iv)) . $iv);
        fwrite($destFp, pack('N', $segmentSize));
        
        while (!feof($sourceFp)) {
            $chunk = fread($sourceFp, $segmentSize);
            if (strlen($chunk) > 0) {
                $segmentIv = random_bytes(16);
                $encrypted = openssl_encrypt($chunk, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $segmentIv);
                fwrite($destFp, pack('N', strlen($segmentIv)) . $segmentIv);
                fwrite($destFp, pack('N', strlen($encrypted)) . $encrypted);
            }
        }
        
        fclose($sourceFp);
        fclose($destFp);
        
        return true;
    }
    
    public static function decryptVideoSegmented($sourcePath, $destPath)
    {
        $key = self::getEncryptionKey();
        
        $sourceFp = fopen($sourcePath, 'rb');
        $destFp = fopen($destPath, 'wb');
        
        $mainIvLen = unpack('N', fread($sourceFp, 4))[1];
        fread($sourceFp, $mainIvLen);
        
        $segmentSize = unpack('N', fread($sourceFp, 4))[1];
        
        while (!feof($sourceFp)) {
            $segmentIvLenData = fread($sourceFp, 4);
            if (strlen($segmentIvLenData) < 4) break;
            
            $segmentIvLen = unpack('N', $segmentIvLenData)[1];
            $segmentIv = fread($sourceFp, $segmentIvLen);
            
            $encryptedLenData = fread($sourceFp, 4);
            if (strlen($encryptedLenData) < 4) break;
            
            $encryptedLen = unpack('N', $encryptedLenData)[1];
            $encrypted = fread($sourceFp, $encryptedLen);
            
            $decrypted = openssl_decrypt($encrypted, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $segmentIv);
            fwrite($destFp, $decrypted);
        }
        
        fclose($sourceFp);
        fclose($destFp);
        
        return true;
    }
    
    public static function getOssConfig($provider = null)
    {
        $query = Db::table('oss_config')->where('status', 1);
        
        if ($provider) {
            $query->where('provider', $provider);
        } else {
            $query->where('is_default', 1);
        }
        
        $config = $query->find();
        
        if (!$config) {
            return null;
        }
        
        $config['secret_key'] = self::decrypt($config['secret_key']);
        
        return $config;
    }
    
    public static function saveOssConfig($data)
    {
        if (isset($data['secret_key'])) {
            $data['secret_key'] = self::encrypt($data['secret_key']);
        }
        
        $data['updated_at'] = date('Y-m-d H:i:s');
        
        if (isset($data['id']) && $data['id'] > 0) {
            Db::table('oss_config')->where('id', $data['id'])->update($data);
            return $data['id'];
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            return Db::table('oss_config')->insertGetId($data);
        }
    }
    
    public static function isEnabled()
    {
        $config = self::getOssConfig();
        return $config !== null;
    }
    
    public static function uploadFile($localPath, $ossPath, $encrypt = true)
    {
        return self::uploadToOss($localPath, $ossPath, $encrypt);
    }
    
    public static function uploadToOss($localPath, $ossPath, $encrypt = true)
    {
        $config = self::getOssConfig();
        
        if (!$config) {
            return ['success' => false, 'message' => 'OSS未配置'];
        }
        
        $tempPath = $localPath;
        $needCleanup = false;
        
        if ($encrypt) {
            $tempPath = sys_get_temp_dir() . '/encrypted_' . basename($localPath);
            $mimeType = mime_content_type($localPath);
            
            if (strpos($mimeType, 'video/') === 0) {
                self::encryptVideoSegmented($localPath, $tempPath);
            } else {
                self::encryptFile($localPath, $tempPath);
            }
            $needCleanup = true;
        }
        
        try {
            if ($config['provider'] === 'aliyun') {
                $result = self::uploadToAliyun($config, $tempPath, $ossPath);
            } else if ($config['provider'] === 'tencent') {
                $result = self::uploadToTencent($config, $tempPath, $ossPath);
            } else {
                return ['success' => false, 'message' => '不支持的云服务商'];
            }
            
            if ($needCleanup && file_exists($tempPath)) {
                unlink($tempPath);
            }
            
            return $result;
        } catch (\Exception $e) {
            if ($needCleanup && file_exists($tempPath)) {
                unlink($tempPath);
            }
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    private static function uploadToAliyun($config, $localPath, $ossPath)
    {
        $accessKeyId = $config['access_key'];
        $accessKeySecret = $config['secret_key'];
        $endpoint = $config['endpoint'];
        $bucket = $config['bucket'];
        
        $endpoint = str_replace(['http://', 'https://'], '', $endpoint);
        
        $content = file_get_contents($localPath);
        $contentMd5 = base64_encode(md5($content, true));
        $contentType = mime_content_type($localPath) ?: 'application/octet-stream';
        $date = gmdate('D, d M Y H:i:s \G\M\T');
        $contentLength = strlen($content);
        
        $resource = "/{$bucket}/{$ossPath}";
        $stringToSign = "PUT\n{$contentMd5}\n{$contentType}\n{$date}\n{$resource}";
        $signature = base64_encode(hash_hmac('sha1', $stringToSign, $accessKeySecret, true));
        $authorization = "OSS {$accessKeyId}:{$signature}";
        
        $url = "https://{$bucket}.{$endpoint}/{$ossPath}";
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_PUT, true);
        curl_setopt($ch, CURLOPT_INFILE, fopen($localPath, 'rb'));
        curl_setopt($ch, CURLOPT_INFILESIZE, $contentLength);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Date: ' . $date,
            'Content-Type: ' . $contentType,
            'Content-MD5: ' . $contentMd5,
            'Authorization: ' . $authorization
        ]);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        
        
        if ($error) {
            return ['success' => false, 'message' => 'CURL错误: ' . $error];
        }
        
        if ($httpCode >= 200 && $httpCode < 300) {
            $url = "https://{$bucket}.{$endpoint}/{$ossPath}";
            return ['success' => true, 'url' => $url, 'path' => $ossPath];
        }
        
        return ['success' => false, 'message' => "HTTP错误: {$httpCode}, 响应: {$response}"];
    }
    
    private static function uploadToTencent($config, $localPath, $ossPath)
    {
        $secretId = $config['access_key'];
        $secretKey = $config['secret_key'];
        $region = $config['region'];
        $bucket = $config['bucket'];
        
        $content = file_get_contents($localPath);
        $contentMd5 = base64_encode(md5($content, true));
        $contentType = mime_content_type($localPath) ?: 'application/octet-stream';
        $contentLength = strlen($content);
        
        $host = "{$bucket}.cos.{$region}.myqcloud.com";
        $url = "https://{$host}/{$ossPath}";
        
        $timestamp = time();
        $keyTime = "{$timestamp};{$timestamp}";
        $signKey = hash_hmac('sha1', $keyTime, $secretKey);
        
        $httpString = "put\n/{$ossPath}\n\nhost={$host}";
        $stringToSign = "sha1\n{$keyTime}\n" . sha1($httpString);
        $signature = hash_hmac('sha1', $stringToSign, $signKey);
        
        $authorization = "q-sign-algorithm=sha1&q-ak={$secretId}&q-sign-time={$keyTime}&q-key-time={$keyTime}&q-header-list=host&q-url-param-list=&q-signature={$signature}";
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_PUT, true);
        curl_setopt($ch, CURLOPT_INFILE, fopen($localPath, 'rb'));
        curl_setopt($ch, CURLOPT_INFILESIZE, $contentLength);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Host: ' . $host,
            'Content-Type: ' . $contentType,
            'Content-MD5: ' . $contentMd5,
            'Authorization: ' . $authorization
        ]);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        
        
        if ($error) {
            return ['success' => false, 'message' => 'CURL错误: ' . $error];
        }
        
        if ($httpCode >= 200 && $httpCode < 300) {
            return ['success' => true, 'url' => $url, 'path' => $ossPath];
        }
        
        return ['success' => false, 'message' => "HTTP错误: {$httpCode}, 响应: {$response}"];
    }
    
    public static function downloadFromOss($ossPath, $localPath, $decrypt = true)
    {
        $config = self::getOssConfig();
        
        if (!$config) {
            return ['success' => false, 'message' => 'OSS未配置'];
        }
        
        // 从完整URL中提取相对路径
        if (strpos($ossPath, 'http://') === 0 || strpos($ossPath, 'https://') === 0) {
            $urlParts = parse_url($ossPath);
            $ossPath = ltrim($urlParts['path'], '/');
        }
        
        $tempPath = $localPath . '.encrypted';
        
        try {
            if ($config['provider'] === 'aliyun') {
                $result = self::downloadFromAliyun($config, $ossPath, $tempPath);
            } else if ($config['provider'] === 'tencent') {
                $result = self::downloadFromTencent($config, $ossPath, $tempPath);
            } else {
                return ['success' => false, 'message' => '不支持的云服务商'];
            }
            
            if (!$result['success']) {
                return $result;
            }
            
            if ($decrypt && file_exists($tempPath)) {
                $mimeType = mime_content_type($tempPath);
                if (strpos($mimeType, 'video/') === 0) {
                    self::decryptVideoSegmented($tempPath, $localPath);
                } else {
                    self::decryptFile($tempPath, $localPath);
                }
                unlink($tempPath);
            } else if (file_exists($tempPath)) {
                rename($tempPath, $localPath);
            }
            
            return ['success' => true, 'path' => $localPath];
        } catch (\Exception $e) {
            if (file_exists($tempPath)) {
                unlink($tempPath);
            }
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    private static function downloadFromAliyun($config, $ossPath, $localPath)
    {
        $accessKeyId = $config['access_key'];
        $accessKeySecret = $config['secret_key'];
        $endpoint = str_replace(['http://', 'https://'], '', $config['endpoint']);
        $bucket = $config['bucket'];
        
        $date = gmdate('D, d M Y H:i:s \G\M\T');
        $resource = "/{$bucket}/{$ossPath}";
        $stringToSign = "GET\n\n\n{$date}\n{$resource}";
        $signature = base64_encode(hash_hmac('sha1', $stringToSign, $accessKeySecret, true));
        $authorization = "OSS {$accessKeyId}:{$signature}";
        
        $url = "https://{$bucket}.{$endpoint}/{$ossPath}";
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Date: ' . $date,
            'Authorization: ' . $authorization
        ]);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        
        
        if ($error) {
            return ['success' => false, 'message' => 'CURL错误: ' . $error];
        }
        
        if ($httpCode >= 200 && $httpCode < 300) {
            file_put_contents($localPath, $response);
            return ['success' => true];
        }
        
        return ['success' => false, 'message' => "HTTP错误: {$httpCode}"];
    }
    
    private static function downloadFromTencent($config, $ossPath, $localPath)
    {
        $secretId = $config['access_key'];
        $secretKey = $config['secret_key'];
        $region = $config['region'];
        $bucket = $config['bucket'];
        
        $host = "{$bucket}.cos.{$region}.myqcloud.com";
        $url = "https://{$host}/{$ossPath}";
        
        $timestamp = time();
        $keyTime = "{$timestamp};{$timestamp}";
        $signKey = hash_hmac('sha1', $keyTime, $secretKey);
        
        $httpString = "get\n/{$ossPath}\n\nhost={$host}";
        $stringToSign = "sha1\n{$keyTime}\n" . sha1($httpString);
        $signature = hash_hmac('sha1', $stringToSign, $signKey);
        
        $authorization = "q-sign-algorithm=sha1&q-ak={$secretId}&q-sign-time={$keyTime}&q-key-time={$keyTime}&q-header-list=host&q-url-param-list=&q-signature={$signature}";
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Host: ' . $host,
            'Authorization: ' . $authorization
        ]);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        
        
        if ($error) {
            return ['success' => false, 'message' => 'CURL错误: ' . $error];
        }
        
        if ($httpCode >= 200 && $httpCode < 300) {
            file_put_contents($localPath, $response);
            return ['success' => true];
        }
        
        return ['success' => false, 'message' => "HTTP错误: {$httpCode}"];
    }
    
    public static function getOssUrl($ossPath)
    {
        $config = self::getOssConfig();
        
        if (!$config) {
            return null;
        }
        
        if ($config['provider'] === 'aliyun') {
            $endpoint = str_replace(['http://', 'https://'], '', $config['endpoint']);
            return "https://{$config['bucket']}.{$endpoint}/{$ossPath}";
        } else if ($config['provider'] === 'tencent') {
            return "https://{$config['bucket']}.cos.{$config['region']}.myqcloud.com/{$ossPath}";
        }
        
        return null;
    }
    
    public static function deleteFromOss($ossPath)
    {
        $config = self::getOssConfig();
        
        if (!$config) {
            return ['success' => false, 'message' => 'OSS未配置'];
        }
        
        try {
            if ($config['provider'] === 'aliyun') {
                $ossClient = new \OSS\OssClient($config['access_key'], $config['secret_key'], $config['endpoint']);
                $ossClient->deleteObject($config['bucket'], $ossPath);
            } else if ($config['provider'] === 'tencent') {
                $cosClient = new \Qcloud\Cos\Client([
                    'region' => $config['region'],
                    'schema' => 'https',
                    'credentials' => [
                        'secretId' => $config['access_key'],
                        'secretKey' => $config['secret_key']
                    ]
                ]);
                $cosClient->deleteObject([
                    'Bucket' => $config['bucket'],
                    'Key' => $ossPath
                ]);
            }
            
            return ['success' => true];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
