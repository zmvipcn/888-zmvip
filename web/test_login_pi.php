<?php
$loginUrl = 'http://127.0.0.1/login';
$targetUrl = 'http://127.0.0.1/personal-invest';
$cookieFile = '/tmp/test_cookie.txt';

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $loginUrl);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, 'username=1001&password=YOUR_PASSWORD');
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
$loginResult = curl_exec($ch);
curl_close($ch);

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $targetUrl);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
$pageResult = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: $httpCode\n\n";

if (strpos($pageResult, '语法错误') !== false) {
    echo "!!! SYNTAX ERROR FOUND !!!\n";
    $pos = strpos($pageResult, '语法错误');
    echo substr($pageResult, max(0, $pos - 100), 500) . "\n";
} elseif (strpos($pageResult, '对外投资') !== false || strpos($pageResult, '资产记录') !== false) {
    echo ">>> PAGE LOADED SUCCESSFULLY <<<\n";
    echo "Found: 对外投资 or 资产记录\n";
} elseif (strpos($pageResult, '登录') !== false && strpos($pageResult, '密码') !== false) {
    echo "!!! REDIRECTED TO LOGIN PAGE !!!\n";
} else {
    echo "UNKNOWN STATE\n";
    echo substr($pageResult, 0, 1000) . "\n";
}
