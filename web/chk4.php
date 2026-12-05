<?php
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$c = file_get_contents($f);
$o = substr_count($c,'{');
$cl = substr_count($c,'}');
$lint = trim(shell_exec("php -l '$f' 2>&1"));
$r = "BRACES:$o/$cl DIFF:".($o-$cl)." LINT:$lint SIZE:".strlen($c);
$fp = fopen('/www/wwwroot/888.zmvip.cn/.htaccess_check','w');
fwrite($fp, $r);
fclose($fp);
echo $r;
