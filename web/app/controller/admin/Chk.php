<?php
header('Content-Type: text/plain; charset=utf-8');
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$c = file_get_contents($f);
echo "BRACES:{".substr_count($c,'{')."}:".substr_count($c,'}')."\n";
echo "SIZE:".strlen($c)."\n";
echo "LINT:".trim(shell_exec("php -l '$f' 2>&1"))."\n";
echo "HAS_PS:".(strpos($c,'profit_sharing')!==false?'Y':'N')."\n";
echo "HAS_ERR:".(strpos($c,'不存在活跃')!==false?'Y':'N')."\n";
