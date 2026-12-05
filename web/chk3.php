<?php
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$c = file_get_contents($f);
$o = substr_count($c,'{');
$cl = substr_count($c,'}');
$lint = trim(shell_exec("php -l '$f' 2>&1"));
$html = "<html><body><pre>";
$html .= "BRACES: $o / $cl (diff: " . ($o-$cl) . ")\n";
$html .= "SIZE: " . strlen($c) . " bytes\n";
$html .= "LINT: $lint\n";
$html .= "</pre></body></html>";
file_put_contents('/www/wwwroot/888.zmvip.cn/public/pi_result.html', $html);
echo $html;
