<?php
header('Content-Type: text/plain');
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$l = file($f);
echo "LINES:" . count($l) . "\n";
echo "BRACES:" . substr_count(implode('', $l), '{') . "/" . substr_count(implode('', $l), '}') . "\n";
echo "---L455-470---\n";
for ($i = 454; $i < 470; $i++) echo ($i+1) . ":" . $l[$i];
echo "---PHP-LINT---\n";
passthru("php -l '$f' 2>&1");
