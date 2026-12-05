<?php
header('Content-Type: text/plain; charset=utf-8');

echo "=== OpCache 清除工具 ===\n\n";

// 1. 检查OpCache状态
if (function_exists('opcache_get_status')) {
    $status = opcache_get_status();
    echo "OpCache 状态: " . ($status ? "启用" : "禁用") . "\n";
    if ($status) {
        echo "已缓存脚本数: " . ($status['scripts'] ?? 0) . "\n";
        echo "内存使用: " . round(($status['memory_usage']['used'] ?? 0) / 1024 / 1024, 2) . "MB / " . round(($status['memory_usage']['free'] ?? 0) / 1024 / 1024, 2) . "MB\n";
    }
} else {
    echo "OpCache 未安装或不可用\n";
}

echo "\n--- 尝试清除 OpCache ---\n";

if (function_exists('opcache_reset')) {
    $result = opcache_reset();
    echo "opcache_reset() 结果: " . ($result ? "成功" : "失败") . "\n";
} else {
    echo "opcache_reset() 不可用\n";
}

// 2. 也尝试清除文件状态缓存
clearstatcache();
echo "clearstatcache(): 已执行\n";

// 3. 验证Api.php文件时间戳和大小
$apiFile = __DIR__ . '/app/controller/Api.php';
if (file_exists($apiFile)) {
    $mtime = filemtime($apiFile);
    $size = filesize($apiFile);
    $lines = count(file($apiFile));
    echo "\n=== Api.php 文件信息 ===\n";
    echo "文件路径: {$apiFile}\n";
    echo "最后修改: " . date('Y-m-d H:i:s', $mtime) . "\n";
    echo "文件大小: " . round($size / 1024, 2) . "KB ({$size} bytes)\n";
    echo "总行数: {$lines}\n";

    // 显示前10行确认内容
    echo "\n=== 文件头部(前10行) ===\n";
    $fp = fopen($apiFile, 'r');
    $i = 0;
    while (($line = fgets($fp)) !== false && $i < 10) {
        echo sprintf("%4d: %s", $i + 1, $line);
        $i++;
    }
    fclose($fp);

    // 检查getMyFundRecords方法
    echo "\n=== getMyFundRecords 方法定位 ===\n";
    $content = file_get_contents($apiFile);
    if (strpos($content, '从transfers表获取所有我作为发起方') !== false) {
        echo "✅ getMyFundRecords 已更新为 transfers+from_user_id 方式\n";
    } elseif (strpos($content, 'profit_sharing') !== false && strpos($content, 'getMyFundRecords') !== false) {
        $pos = strpos($content, 'function getMyFundRecords');
        $snippet = substr($content, $pos, 200);
        echo "⚠️ getMyFundRecords 当前内容:\n{$snippet}\n";
    }

    if (strpos($content, 'hasRelationAsManager') !== false) {
        echo "✅ getInvestorDetail 已更新为双向检测\n";
    }

    if (strpos($content, '无分页限制') !== false || (strpos($content, 'function getTransfers') !== false && strpos($content, '->limit(') === false)) {
        echo "✅ getTransfers 无分页限制\n";
    }
}

echo "\n=== 完成 ===\n";
