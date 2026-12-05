<?php
$file = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$lines = file($file);
$total = count($lines);
echo "Total lines: $total\n";

// Check braces balance
$depth = 0;
$inClass = false;
$inMethod = false;
$methodStart = 0;

for ($i = 0; $i < $total; $i++) {
    $line = $lines[$i];
    $lineNum = $i + 1;
    
    // Track class/method
    if (preg_match('/^\s*class\s+\w+/', $line)) {
        $inClass = true;
        echo "LINE $lineNum: CLASS START\n";
    }
    if (preg_match('/public function|private function|protected function/', $line)) {
        if (!$inMethod) {
            $inMethod = true;
            $methodStart = $lineNum;
            echo "LINE $lineNum: METHOD START\n";
        }
    }
    
    // Count braces (ignore strings/comments for simplicity)
    $opens = substr_count($line, '{');
    $closes = substr_count($line, '}');
    
    if ($opens || $closes) {
        $oldDepth = $depth;
        $depth += $opens - $closes;
        echo "LINE $lineNum: depth $oldDepth -> $depth ({+$opens}/-$closes): " . trim($line) . "\n";
        
        // If we just closed a method and next non-empty line is not a function, that's the problem
        if ($oldDepth > 0 && $depth <= 1 && $closes > 0 && $inMethod) {
            echo "  ^^ POSSIBLE METHOD END at line $lineNum\n";
            // Look ahead to see what comes next
            for ($j = $i + 1; $j < min($i + 5, $total); $j++) {
                $nextLine = trim($lines[$j]);
                if ($nextLine === '') continue;
                if (!preg_match('/function\s+\w+\s*\(/', $nextLine) && !preg_match('/^\s*\/\//', $nextLine) && !preg_match('/^\s*\*/', $nextLine)) {
                    echo "  ^^ NEXT CODE at line " . ($j + 1) . ": $nextLine\n";
                    break;
                }
            }
            $inMethod = false;
        }
    }
    
    // Show lines around 465-470
    if ($lineNum >= 455 && $lineNum <= 472) {
        echo ">>> LINE $lineNum: " . trim($line) . "\n";
    }
}

echo "\nFinal depth: $depth\n";
echo "In class: " . ($inClass ? 'yes' : 'no') . "\n";
echo "In method: " . ($inMethod ? 'yes' : 'no') . "\n";

// Also run php -l
echo "\n--- PHP LINT ---\n";
$output = shell_exec("php -l '$file' 2>&1");
echo $output;
