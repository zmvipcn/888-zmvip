<?php
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$c = file_get_contents($f);
$out = "FILE: $f\n";
$out .= "SIZE: " . strlen($c) . " bytes\n";
$out .= "BRACES: " . substr_count($c, '{') . " / " . substr_count($c, '}') . "\n";
$out .= "DIFF: " . (substr_count($c, '{') - substr_count($c, '}')) . "\n";
$out .= "LINT: " . trim(shell_exec("php -l $f 2>&1")) . "\n";
$lines = explode("\n", $c);
$out .= "\n=== Lines 450-475 ===\n";
for ($i = 449; $i < 475 && $i < count($lines); $i++) {
    $out .= ($i+1) . ": " . $lines[$i] . "\n";
}
file_put_contents("/www/wwwroot/888.zmvip.cn/public/pi_status.txt", $out);
echo "DONE\n";
