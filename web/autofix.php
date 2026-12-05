<?php
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$backup = $f . '.bak.' . time();
copy($f, $backup);
$c = file_get_contents($f);

// Count total braces
$open = substr_count($c, '{');
$close = substr_count($c, '}');
$result = "OPEN=$open CLOSE=$close DIFF=" . ($open - $close) . "\n";

// If there's an extra }, find where depth goes negative
if ($close > $open) {
    // Find first place where depth becomes negative (relative to class body)
    $lines = explode("\n", $c);
    $depth = 0; // 0 = class body level (inside class { but outside any method)
    $classFound = false;
    $problemLine = -1;
    
    foreach ($lines as $i => $line) {
        $ln = $i + 1;
        if (preg_match('/^class\s+/', trim($line))) {
            $classFound = true;
        }
        if (!$classFound) continue;
        
        $o = substr_count($line, '{');
        $cl = substr_count($line, '}');
        
        // Track depth: we start at 1 after class {
        // Inside methods: depth >= 2
        // At class body: depth == 1
        
        // Simple approach: just track raw depth from start of class
        $oldDepth = $depth;
        $depth += ($o - $cl);
        
        if ($depth < 1 && $oldDepth >= 1 && $cl > 0) {
            $result .= "PROBLEM: depth went below 1 at line $ln\n";
            $result .= "LINE: " . trim($line) . "\n";
            $problemLine = $ln;
            break;
        }
    }
    
    // If we found the problem, remove one } from that line
    if ($problemLine > 0) {
        $lines[$problemLine - 1] = str_replace('}', '', $lines[$problemLine - 1], 1);
        $fixed = implode("\n", $lines);
        file_put_contents($f, $fixed);
        $result .= "FIXED: removed } from line $problemLine\n";
        $result .= shell_exec("php -l '$f' 2>&1");
    }
} elseif ($open > $close) {
    $result .= "ERROR: too many {\n";
} else {
    $result .= "Braces balanced!\n";
}

file_put_contents('/tmp/fix_result.txt', $result);
echo $result;
