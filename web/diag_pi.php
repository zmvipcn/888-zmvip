<?php
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$c = file_get_contents($f);
$lines = explode("\n", $c);
$open = substr_count($c, '{');
$close = substr_count($c, '}');
$lint = trim(shell_exec("php -l $f 2>&1"));
echo "SIZE: " . strlen($c) . "\n";
echo "LINES: " . count($lines) . "\n";
echo "BRACES: $open / $close (diff: " . ($open - $close) . ")\n";
echo "LINT: $lint\n";
echo "\n=== Lines 450-475 ===\n";
for ($i = 449; $i < 475 && $i < count($lines); $i++) {
    echo ($i+1) . ": " . $lines[$i] . "\n";
}
echo "\n=== Lines 690-700 ===\n";
for ($i = 689; $i < 700 && $i < count($lines); $i++) {
    echo ($i+1) . ": " . $lines[$i] . "\n";
}
