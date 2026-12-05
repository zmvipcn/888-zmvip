<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: text/plain; charset=utf-8');

echo "=== PersonalInvest.php Status ===\n";
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
if (!file_exists($f)) { echo "FILE NOT FOUND!\n"; exit; }
$c = file_get_contents($f);
echo "Size: ".strlen($c)." bytes\n";
$o = substr_count($c,'{');
$cl = substr_count($c,'}');
echo "Braces: $o / $cl (diff: ".($o-$cl).")\n";

$lint = shell_exec("php -l '$f' 2>&1");
echo "PHP LINT: ".trim($lint)."\n\n";

if (strpos($lint,'No syntax errors') === false) {
    echo "!!! SYNTAX ERROR EXISTS !!!\n";
    exit;
}

echo "=== Testing Page Access ===\n";

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => 'https://888.zmvip.cn/api/login',
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => 'username=1001&password=YOUR_PASSWORD&second_password=YOUR_PASSWORD',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_COOKIEJAR => '/tmp/pi_test_ck.txt',
    CURLOPT_HTTPHEADER => ['X-Requested-With: XMLHttpRequest'],
    CURLOPT_TIMEOUT => 20,
]);
$lr = curl_exec($ch);
$hc = curl_getinfo($ch,CURLINFO_HTTP_CODE);
curl_close($ch);
echo "Login: HTTP $hc | ".substr($lr,0,200)."\n";

sleep(1);

$ch2 = curl_init();
curl_setopt_array($ch2, [
    CURLOPT_URL => 'https://888.zmvip.cn/personal-invest',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_COOKIEFILE => '/tmp/pi_test_ck.txt',
    CURLOPT_TIMEOUT => 20,
]);
$pr = curl_exec($ch2);
$ph = curl_getinfo($ch2,CURLINFO_HTTP_CODE);
curl_close($ch2);

echo "\nPage: HTTP $ph | Size: ".strlen($pr)."\n";

if (strpos($pr,'语法错误')!==false) {
    echo "\n!!! STILL BROKEN - SYNTAX ERROR !!!\n";
    $s = strpos($pr,'语法错误');
    echo substr($pr,max(0,$s-50),300)."\n";
} elseif (strpos($pr,'资产记录')!==false || strpos($pr,'申请添加记录')!==false) {
    echo "\n>>> PAGE OK <<<\n";
} elseif ($ph==500) {
    echo "\n!!! HTTP 500 !!!\n".substr($pr,0,400)."\n";
} else {
    echo "\nUnknown. Preview:\n".substr($pr,0,400)."\n";
}
