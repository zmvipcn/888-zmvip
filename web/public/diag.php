<?php
header('Content-Type: text/plain; charset=utf-8');
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$c = file_get_contents($f);
echo "FILE: $f\n";
echo "SIZE: " . strlen($c) . " bytes\n";
echo "LINES: " . substr_count($c, "\n") . "\n";
echo "BRACES: " . substr_count($c, '{') . " open, " . substr_count($c, '}') . " close\n";
echo "DIFF: " . (substr_count($c, '{') - substr_count($c, '}')) . "\n";
echo "PHP-LINT: " . trim(shell_exec("php -l '$f' 2>&1")) . "\n";
echo "\n=== Lines 450-470 ===\n";
$lines = explode("\n", $c);
for ($i = 449; $i < 470 && $i < count($lines); $i++) {
    echo ($i+1) . ": " . $lines[$i] . "\n";
}
