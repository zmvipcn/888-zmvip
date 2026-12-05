<?php
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$c = file_get_contents($f);
$lines = explode("\n", $c);
$result = [
    'size' => strlen($c),
    'lines' => count($lines),
    'braces_open' => substr_count($c, '{'),
    'braces_close' => substr_count($c, '}'),
    'diff' => substr_count($c, '{') - substr_count($c, '}'),
    'lint' => trim(shell_exec("php -l $f 2>&1")),
    'line_458' => isset($lines[457]) ? $lines[457] : 'N/A',
    'line_468' => isset($lines[467]) ? $lines[467] : 'N/A',
    'line_696' => isset($lines[695]) ? $lines[695] : 'N/A',
    'line_697' => isset($lines[696]) ? $lines[696] : 'N/A',
];
header('Content-Type: application/json');
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
