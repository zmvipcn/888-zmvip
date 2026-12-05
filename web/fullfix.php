<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$log = "/tmp/pi_fix.log";

function wlog($msg) {
    global $log;
    file_put_contents($log, $msg . "\n", FILE_APPEND);
    echo $msg . "\n";
}

file_put_contents($log, "=== FIX START " . date('Y-m-d H:i:s') . " ===\n");

// Step 1: Restore from backup
$backupDir = '/www/backup/path/888.zmvip.cn';
$tars = glob($backupDir . '/*.tar.gz');
usort($tars, function($a,$b){ return filemtime($b) - filemtime($a); });
if (empty($tars)) { wlog("ERROR: no backup found"); exit(1); }
$tar = $tars[0];
wlog("Using backup: " . basename($tar));
$p = new PharData($tar);
$hasFile = false;
foreach ($p as $entry) {
    if (strpos($entry->getPathname(), 'PersonalInvest.php') !== false) {
        $entry->extractTo('/tmp', strstr($entry->getPathname(), 'app/'), true);
        $hasFile = true;
        break;
    }
}
if (!$hasFile) { wlog("ERROR: PersonalInvest.php not found in backup"); exit(1); }

// Copy restored file
$c = file_get_contents('/tmp/app/controller/PersonalInvest.php');
if (!$c) { wlog("ERROR: cannot read restored file"); exit(1); }
wlog("Restored file size: " . strlen($c) . " bytes");

// Step 2: Check if profit_sharing check exists and remove it
if (strpos($c, 'profit_sharing') !== false && strpos($c, '不存在活跃的投资关系') !== false) {
    wlog("Found profit_sharing check, removing...");
    // Remove the entire if block for profit_sharing
    $pattern = '/\s*\$profitSharing\s*=\s*Db::table\(\'profit_sharing\'\)[^;]*;[\s\S]*?if\s*\(\s*!\s*\$profitSharing\s*\)[\s\S]*?\{[^}]*\}[\s\S]*?\}/';
    // Simpler approach: remove lines between markers
    $lines = explode("\n", $c);
    $newLines = [];
    $skipMode = false;
    $skipDepth = 0;
    foreach ($lines as $i => $line) {
        $ln = $i + 1;
        if (strpos($line, '$profitSharing') !== false && strpos($line, 'Db::table') !== false) {
            wlog("SKIP start at L$ln: " . trim($line));
            $skipMode = true;
            continue;
        }
        if ($skipMode) {
            if (strpos($line, '}') !== false && strpos($line, 'else') === false) {
                $skipDepth++;
                if ($skipDepth >= 3 || (trim($line) === '}' && $skipDepth >= 1)) {
                    wlog("SKIP end at L$ln");
                    $skipMode = false;
                    $skipDepth = 0;
                    continue;
                }
            }
            continue;
        }
        $newLines[] = $line;
    }
    $c = implode("\n", $newLines);
    wlog("After removal size: " . strlen($c) . " bytes");
}

// Step 3: Write and verify
file_put_contents($f, $c);
$lint = shell_exec("php -l '$f' 2>&1");
wlog("PHP LINT: " . trim($lint));

if (strpos($lint, 'No syntax errors') !== false) {
    wlog("SYNTAX OK!");
} else {
    wlog("SYNTAX ERROR! Restoring original backup without changes.");
    copy('/tmp/app/controller/PersonalInvest.php', $f);
    shell_exec("php -l '$f' 2>&1");
    wlog("Restored original. PHP LINT: " . trim(shell_exec("php -l '$f' 2>&1")));
}

// Step 4: Clear cache
shell_exec("rm -rf /www/wwwroot/888.zmvip.cn/runtime/temp/* /www/wwwroot/888.zmvip.cn/runtime/cache/*");
shell_exec("php -r 'if(function_exists(opcache_reset)) opcache_reset();'");
wlog("Cache cleared.");

// Step 5: Test with curl login + access
wlog("\n=== CURL TEST ===");

// Login first
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, 'https://888.zmvip.cn/api/login');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'username' => '1001',
    'password' => 'YOUR_PASSWORD',
    'second_password' => 'YOUR_PASSWORD'
]));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_COOKIEJAR, '/tmp/pi_cookies.txt');
curl_setopt($ch, CURLOPT_HTTPHEADER, ['X-Requested-With: XMLHttpRequest']);
$loginResp = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
wlog("Login HTTP: $httpCode");
wlog("Login body: " . substr($loginResp, 0, 200));

// Access personal-invest
sleep(1);
$ch2 = curl_init();
curl_setopt($ch2, CURLOPT_URL, 'https://888.zmvip.cn/personal-invest');
curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch2, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch2, CURLOPT_COOKIEFILE, '/tmp/pi_cookies.txt');
$pageResp = curl_exec($ch2);
$httpCode2 = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
curl_close($ch2);
wlog("Page HTTP: $httpCode2");

if (strpos($pageResp, '语法错误') !== false) {
    wlog("RESULT: STILL HAS SYNTAX ERROR!");
    wlog("Error snippet: " . substr($pageResp, strpos($pageResp, '语法错误'), 200));
} elseif (strpos($pageResp, '资产记录') !== false || strpos($pageResp, 'personal_invest') !== false) {
    wlog("RESULT: PAGE LOADED OK!");
} elseif ($httpCode2 == 500) {
    wlog("RESULT: HTTP 500 - server error");
    wlog("Body: " . substr($pageResp, 0, 500));
} else {
    wlog("RESULT: Unknown state. Body preview: " . substr($pageResp, 0, 300));
}

wlog("\n=== DONE ===");
