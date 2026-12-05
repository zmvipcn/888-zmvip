<?php
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$c = file_get_contents($f);
$o = substr_count($c, '{');
$cl = substr_count($c, '}');
$r = "BRACES:$o/$cl DIFF:".($o-$cl)." SIZE:".strlen($c)."\n";
$r .= trim(shell_exec("php -l '$f' 2>&1"))."\n";
$r .= "PS:".(strpos($c,'profit_sharing')!==false?'Y':'N')." ERR:".(strpos($c,'不存在活跃')!==false?'Y':'N')."\n";
file_put_contents('/www/wwwroot/888.zmvip.cn/runtime/pi_status.txt', $r);
echo $r;
