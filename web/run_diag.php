<?php
$loginUrl = 'http://127.0.0.1/login';
$targetUrl = 'http://127.0.0.1/diag_1002_full.php';
$cookieFile = '/tmp/test_cookie.txt';

// 登录
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $loginUrl);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, 'username=1001&password=YOUR_PASSWORD');
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
$result = curl_exec($ch);
curl_close($ch);

// 运行诊断
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $targetUrl);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
$output = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: $httpCode\n\n";
echo "=== 1002对外投资数据诊断结果 ===\n\n";

// 将HTML转换为纯文本
$output = strip_tags($output);
$output = str_replace('&nbsp;', ' ', $output);
$output = preg_replace('/\s+/', ' ', $output);

echo $output;
echo "\n\n=== 诊断完成 ===\n";
?>
