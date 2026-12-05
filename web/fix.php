<?php
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$c = file_get_contents($f);

// Find index() method start and end by analyzing braces
$lines = explode("\n", $c);
$inIndex = false;
$indexStart = 0;
$braceDepth = 0;
$classDepth = 0;
$methodDepth = 0;

foreach ($lines as $i => $line) {
    $ln = $i + 1;
    if (preg_match('/public function index\s*\(/', $line)) {
        $inIndex = true;
        $indexStart = $ln;
        echo "index() starts at line $indexStart\n";
    }
    if ($inIndex && $ln >= $indexStart) {
        $o = substr_count($line, '{');
        $cl = substr_count($line, '}');
        if ($o || $cl) {
            $methodDepth += $o - $cl;
            echo "L$ln: depth=$methodDepth ({$o}open/{$cl}close) " . trim(substr($line, 0, 60)) . "\n";
        }
        // If depth returns to 0 (relative to method start), method ended
        if ($inIndex && $methodDepth < 0) {
            echo "!!! index() ENDED at line $ln (depth went negative)\n";
            $inIndex = false;
            break;
        }
        // Check if we hit another method definition while still in index
        if ($inIndex && preg_match('/(public|private|protected)\s+function\s+\w+\s*\(/', $line) && $ln > $indexStart + 1) {
            echo "!!! NEW METHOD found at line $ln while still in index! index likely ended prematurely.\n";
            break;
        }
    }
}

echo "\n--- Lines 453-470 ---\n";
for ($i = 452; $i < 470; $i++) {
    if (isset($lines[$i])) echo ($i+1) . ": " . $lines[$i] . "\n";
}
