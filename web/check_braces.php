<?php
$file = 'z:\www\wwwroot\888.zmvip.cn\app\controller\PersonalInvest.php';
$lines = file($file);
$total = count($lines);
echo "Total lines: $total\n\n";

$depth = 0;
$depths = [];

for ($i = 0; $i < $total; $i++) {
    $lineNum = $i + 1;
    $line = $lines[$i];
    
    // Skip comments and strings for brace counting (simple approach)
    $trimmed = trim($line);
    
    // Count braces
    $opens = substr_count($line, '{');
    $closes = substr_count($line, '}');
    
    if ($opens > 0 || $closes > 0) {
        $oldDepth = $depth;
        $depth += $opens - $closes;
        $depths[$lineNum] = $depth;
        
        // Show all brace changes
        echo sprintf("L%04d: depth %d -> %d (%+d) | %s", 
            $lineNum, $oldDepth, $depth, $opens - $closes, 
            rtrim($line));
        
        // Highlight suspicious depth changes
        if ($depth <= 1 && $oldDepth > 1 && $closes > 0) {
            echo "  <=== METHOD/CLASS END?";
        }
        echo "\n";
    }
}

echo "\n=== Final depth: $depth ===\n";
echo "Depth should be 0 (class closed)\n";

// Show lines around 468
echo "\n=== Lines 455-475 ===\n";
for ($i = 454; $i < min(475, $total); $i++) {
    echo sprintf("L%04d: %s", $i+1, $lines[$i]);
}
