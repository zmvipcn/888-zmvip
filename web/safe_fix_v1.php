<?php
/**
 * 安全修复脚本 - 修正Transfers.php中的查询方向
 * 基于实际数据库数据：from_user_id=投资者, to_user_id=基金经理
 */

$filePath = __DIR__ . '/app/controller/Transfers.php';

echo "=== 开始安全修复 ===\n\n";

// 1. 读取文件
$content = file_get_contents($filePath);
$originalLength = strlen($content);
echo "1. 原始文件大小: {$originalLength} bytes\n";

// 2. 定义所有需要替换的模式（按优先级排序）
$replacements = [
    
    // ====== 修复1: getInvestorsData() 第1个循环 - 我的投资人列表份额 ======
    [
        'name' => 'getInvestorsData Loop1 - earliestTransfer',
        'search' => "            \$earliestTransfer = Db::table('transfers')
                ->where('from_user_id', \$userId)
                ->where('to_user_id', \$investor['investor_id'])",
        'replace' => "            \$earliestTransfer = Db::table('transfers')
                ->where('from_user_id', \$investor['investor_id'])
                ->where('to_user_id', \$userId)"
    ],
    [
        'name' => 'getInvestorsData Loop1 - sharesIn',
        'search' => "            \$sharesIn = Db::table('transfers')
                ->where('from_user_id', \$userId)
                ->where('to_user_id', \$investor['investor_id'])
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')",
        'replace' => "            \$sharesIn = Db::table('transfers')
                ->where('from_user_id', \$investor['investor_id'])
                ->where('to_user_id', \$userId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')"
    ],
    [
        'name' => 'getInvestorsData Loop1 - sharesOut',
        'search' => "            \$sharesOut = Db::table('transfers')
                ->where('from_user_id', \$userId)
                ->where('to_user_id', \$investor['investor_id'])
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')",
        'replace' => "            \$sharesOut = Db::table('transfers')
                ->where('from_user_id', \$investor['investor_id'])
                ->where('to_user_id', \$userId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')"
    ],
];

// 3. 执行替换
$appliedCount = 0;
foreach ($replacements as $i => $rep) {
    $newContent = str_replace($rep['search'], $rep['replace'], $content);
    if ($newContent !== $content) {
        $content = $newContent;
        $appliedCount++;
        echo "✓ 修复 #" . ($i+1) . ": {$rep['name']}\n";
    } else {
        echo "⚠ 跳过 #" . ($i+1) . ": {$rep['name']} (未找到或已修复)\n";
    }
}

// 4. 验证文件完整性
$newLength = strlen($content);
$lastChars = substr($content, -50);

echo "\n=== 验证结果 ===\n";
echo "新文件大小: {$newLength} bytes\n";
echo "大小变化: " . ($newLength - $originalLength) . " bytes\n";

// 检查是否以正确的结尾结束
if (strpos($lastChars, '}') !== false && strpos($lastChars, 'return') !== false) {
    echo "✓ 文件结尾正常\n";
} else {
    die("❌ 错误：文件可能被截断！取消保存。\n");
}

// 检查括号平衡
$openBraces = substr_count($content, '{');
$closeBraces = substr_count($content, '}');
if ($openBraces === $closeBraces) {
    echo "✓ 括号平衡 ({$openBraces} 对)\n";
} else {
    die("❌ 错误：括号不平衡！开:{$openBraces}, 闭:{$closeBraces}\n");
}

// 5. 保存文件
file_put_contents($filePath, $content);
echo "\n✅ 修复完成！共应用 {$appliedCount} 处修改\n";
echo "文件已保存到: {$filePath}\n";
