<?php
$targetFile = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
header('Content-Type: text/plain; charset=utf-8');
echo "=== File size: " . filesize($targetFile) . " bytes\n";
echo "=== PHP LINT: " . shell_exec("php -l $targetFile 2>&1") . "\n";
echo "=== Lines 1-10:\n";
$lines = file($targetFile);
for ($i = 0; $i < 10; $i++) {
    echo ($i+1) . ": " . (isset($lines[$i]) ? rtrim($lines[$i]) : '') . "\n";
}
echo "\n=== Lines 450-470:\n";
for ($i = 449; $i < 470 && $i < count($lines); $i++) {
    echo ($i+1) . ": " . rtrim($lines[$i]) . "\n";
}
echo "\n=== Lines 690-710:\n";
for ($i = 689; $i < 710 && $i < count($lines); $i++) {
    echo ($i+1) . ": " . rtrim($lines[$i]) . "\n";
}
