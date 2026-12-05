<?php
// 测试网站登录API
$baseUrl = 'https://888.zmvip.cn';
$apiUrl = $baseUrl . '/api/login';

// 测试数据
$username = '1001';
$password = 'YOUR_PASSWORD';
$secondPassword = 'YOUR_PASSWORD';

echo "=== 测试网站登录API ===\n";
echo "Base URL: $baseUrl\n";
echo "登录API: $apiUrl\n";
echo "测试账号: $username\n";
echo "密码长度: " . strlen($password) . "\n";
echo "二次密码: $secondPassword\n\n";

// 测试 1: 使用表单格式发送
echo "--- 测试 1: 表单格式发送 ---\n";
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $apiUrl);
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'username' => $username,
    'password' => $password . '|' . $secondPassword
]));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
curl_setopt($ch, CURLOPT_HEADER, true);
$response1 = curl_exec($ch);
$httpCode1 = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: $httpCode1\n";
echo "Response:\n$response1\n\n";

// 测试 2: 使用 raw input 发送
echo "--- 测试 2: Raw input 格式发送 ---\n";
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $apiUrl);
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, 'username=' . $username . '&password=' . $password . '|' . $secondPassword);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
curl_setopt($ch, CURLOPT_HEADER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/x-www-form-urlencoded'
]);
$response2 = curl_exec($ch);
$httpCode2 = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: $httpCode2\n";
echo "Response:\n$response2\n\n";
