<?php
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$c = file_get_contents($f);
$o = substr_count($c, '{');
$cl = substr_count($c, '}');
$r = "BRACES:$o/$cl DIFF:".($o-$cl)."\n";
$r .= "SIZE:".strlen($c)."\n";
$r .= "HAS_PROFIT_SHARING:".(strpos($c,'profit_sharing')!==false?'Y':'N')."\n";
$r .= "HAS_INVEST_RELATION:".(strpos($c,'不存在活跃的投资关系')!==false?'Y':'N')."\n";
$r .= shell_exec("php -l '$f' 2>&1");
file_put_contents('/www/wwwroot/888.zmvip.cn/public/status.txt', $r);
echo $r;
