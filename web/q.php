<?php
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$c = file_get_contents($f);
echo substr_count($c,'{').'/'.substr_count($c,'}').'='.substr_count($c,'{')-substr_count($c,'}');
echo '|'.strlen($c);
echo '|'.trim(shell_exec("php -l '$f' 2>&1"));
echo '|'.(strpos($c,'profit_sharing')!==false?'Y':'N');
