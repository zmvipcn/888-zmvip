<?php
// 检查Transfers.php语法错误
$file = __DIR__ . '/app/controller/Transfers.php';
$output = shell_exec("php -l $file 2>&1");
echo "=== PHP语法检查 ===\n";
echo $output . "\n";

// 检查文件大小
echo "文件大小: " . filesize($file) . " bytes\n";
echo "文件行数: " . count(file($file)) . "\n";
?>
