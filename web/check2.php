<?php
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$c = file_get_contents($f);
$result = [
    'size' => strlen($c),
    'braces_open' => substr_count($c, '{'),
    'braces_close' => substr_count($c, '}'),
    'diff' => substr_count($c, '{') - substr_count($c, '}'),
    'lint' => trim(shell_exec("php -l $f 2>&1")),
];
$lines = explode("\n", $c);
$result['total_lines'] = count($lines);
$result['lines_450_475'] = [];
for ($i = 449; $i < 475 && $i < count($lines); $i++) {
    $result['lines_450_475'][] = ($i+1) . ": " . $lines[$i];
}
file_put_contents('/www/wwwroot/888.zmvip.cn/public/status.json', json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
