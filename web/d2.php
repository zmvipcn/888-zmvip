<?php
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$l = file($f);
echo count($l) . "\n";
for ($i = 454; $i < 475; $i++) echo ($i+1) . ": " . $l[$i];
echo "---\n";
echo shell_exec("php -l '$f' 2>&1");
