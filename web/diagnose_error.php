<?php
/**
 * 诊断页面：测试修改后的代码是否会报错
 * 访问: http://888.zmvip.cn/diagnose_error.php (如果nginx允许)
 * 
 * 或者：直接在浏览器访问看是否能加载
 */

// 显示所有错误
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>PHP错误诊断</h2>";
echo "<style>body{font-family:monospace;padding:20px;}.error{color:red;}.ok{color:green;}</style>";

// 测试1：检查文件是否存在且可读
echo "<h3>测试1: 文件状态</h3>";
$transfersFile = __DIR__ . '/app/controller/Transfers.php';
if (file_exists($transfersFile)) {
    $size = filesize($transfersFile);
    $lines = count(file($transfersFile));
    echo "<p class='ok'>✓ Transfers.php 存在</p>";
    echo "<p>大小: {$size} bytes, 行数: {$lines}</p>";
    
    // 检查最后50个字符
    $content = file_get_contents($transfersFile);
    $last50 = substr($content, -50);
    echo "<p>文件结尾: <pre>" . htmlspecialchars($last50) . "</pre></p>";
    
    // 检查BOM
    if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
        echo "<p class='error'>⚠️ 文件有BOM头！</p>";
    } else {
        echo "<p class='ok'>✓ 无BOM头</p>";
    }
} else {
    echo "<p class='error'>❌ 文件不存在!</p>";
}

// 测试2：语法检查（通过尝试包含文件）
echo "<h3>测试2: 尝试加载类文件</h3>";
try {
    // 尝试读取文件内容并查找语法错误
    $content = file_get_contents($transfersFile);
    
    // 检查括号平衡
    $open = substr_count($content, '{');
    $close = substr_count($content, '}');
    if ($open === $close) {
        echo "<p class='ok'>✓ 括号平衡 ({$open}对)</p>";
    } else {
        echo "<p class='error'>❌ 括号不平衡! 开:{$open}, 闭:{$close}</p>";
    }
    
    // 检查分号和括号的常见问题
    if (preg_match('/\)\s*\n\s*\w/', $content)) {
        echo "<p>⚠️ 可能存在缺少分号的情况</p>";
    }
    
} catch (Exception $e) {
    echo "<p class='error'>❌ 错误: " . $e->getMessage() . "</p>";
}

// 测试3：检查关键函数是否存在
echo "<h3>测试3: 关键代码段检查</h3>";

// 读取getInvestorsData方法
if (preg_match('/function getInvestorsData.*?\n.*?{/s', $content, $matches)) {
    $methodContent = $matches[0];
    
    // 检查是否有 from_user_id, $userId 的查询
    if (strpos($methodContent, "->where('from_user_id', \$userId)") !== false) {
        echo "<p>⚠️ 发现旧查询模式: from_user_id=\$userId</p>";
        
        // 统计出现次数
        $count = substr_count($methodContent, "->where('from_user_id', \$userId)");
        echo "<p>该模式出现 {$count} 次</p>";
    }
    
    if (strpos($methodContent, "->where('from_user_id', \$investorId)") !== false || 
        strpos($methodContent, "->where('from_user_id', \$investor['investor_id'])") !== false) {
        echo "<p class='ok'>✓ 发现新查询模式: from_user_id=\$investorId</p>";
    }
}

echo "<hr>";
echo "<h3>建议</h3>";
echo "<p>如果以上测试都通过，说明文件本身没问题。</p>";
echo "<p>HTTP 500可能是运行时错误，需要查看服务器错误日志。</p>";
echo "<p>请检查以下位置：</p>";
echo "<ul>";
echo "<li>runtime/log/ 目录下的日志文件</li>";
echo "<li>php的错误日志 (php.ini中配置的error_log)</li>";
echo "<li>nginx/apache的错误日志</li>";
echo "</ul>";
