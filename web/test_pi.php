<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: text/plain; charset=utf-8');

$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$c = file_get_contents($f);

echo "=== FILE STATUS ===\n";
echo "Size: " . strlen($c) . " bytes\n";
echo "Braces: " . substr_count($c, '{') . " / " . substr_count($c, '}') . "\n";
echo "Diff: " . (substr_count($c, '{') - substr_count($c, '}')) . "\n";

$lint = shell_exec("php -l '$f' 2>&1");
echo "PHP LINT: " . trim($lint) . "\n\n";

echo "=== CURL TEST ===\n";

// Step 1: Login
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => 'https://888.zmvip.cn/api/login',
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query([
        'username' => '1001',
        'password' => 'YOUR_PASSWORD',
        'second_password' => 'YOUR_PASSWORD'
    ]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_COOKIEJAR => '/tmp/test_cookies.txt',
    CURLOPT_HTTPHEADER => ['X-Requested-With: XMLHttpRequest'],
    CURLOPT_TIMEOUT => 15,
]);
$loginResp = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "Login HTTP Code: $httpCode\n";
echo "Login Response (first 300 chars): " . substr($loginResp, 0, 300) . "\n\n";

if ($httpCode !== 200) {
    echo "LOGIN FAILED! Cannot proceed.\n";
    exit;
}

// Check if login succeeded
$loginData = json_decode($loginResp, true);
if (!$loginData || $loginData['code'] !== 200) {
    echo "Login failed: " . ($loginData['message'] ?? 'unknown error') . "\n";
    exit;
}

echo "Login SUCCESS!\n\n";

// Step 2: Access personal-invest
sleep(1);
$ch2 = curl_init();
curl_setopt_array($ch2, [
    CURLOPT_URL => 'https://888.zmvip.cn/personal-invest',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_COOKIEFILE => '/tmp/test_cookies.txt',
    CURLOPT_TIMEOUT => 15,
]);
$pageResp = curl_exec($ch2);
$pageHttp = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
curl_close($ch2);

echo "Page HTTP Code: $pageHttp\n";
echo "Page Size: " . strlen($pageResp) . " bytes\n\n";

// Check for errors
if (strpos($pageResp, '语法错误') !== false) {
    echo "!!! RESULT: SYNTAX ERROR STILL EXISTS !!!\n";
    $start = strpos($pageResp, '语法错误');
    echo "Error context: " . substr($pageResp, $start - 20, 400) . "\n";
} elseif (strpos($pageResp, '资产记录') !== false || strpos($pageResp, '申请添加记录') !== false) {
    echo ">>> RESULT: PAGE LOADED OK <<<\n";
} elseif ($pageHttp == 500) {
    echo "!!! RESULT: HTTP 500 ERROR !!!\n";
    echo "Body preview: " . substr($pageResp, 0, 500) . "\n";
} else {
    echo "RESULT: UNKNOWN STATE\n";
    echo "Body preview (first 500 chars): \n" . substr($pageResp, 0, 500) . "\n";
}
