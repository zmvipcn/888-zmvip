<?php
/**
 * 最小化测试：只改1个地方看是否会导致错误
 * 
 * 这个脚本会：
 * 1. 备份原文件
 * 2. 只修改getInvestorsData第1循环的第1个查询
 * 3. 验证文件完整性
 * 4. 输出修改前后的对比
 */

$filePath = __DIR__ . '/app/controller/Transfers.php';
$backupPath = __DIR__ . '/app/controller/Transfers.php.backup_minimal';

echo "=== 最小化测试修复 ===\n\n";

// 1. 备份
if (!file_exists($backupPath)) {
    copy($filePath, $backupPath);
    echo "✓ 已备份到: {$backupPath}\n";
}

// 2. 读取原文件
$content = file_get_contents($filePath);
$originalLength = strlen($content);
echo "原文件大小: {$originalLength} bytes\n";

// 3. 只修改第1个查询（earliestTransfer）
$search = "            \$earliestTransfer = Db::table('transfers')
                ->where('from_user_id', \$userId)
                ->where('to_user_id', \$investor['investor_id'])";
                
$replace = "            \$earliestTransfer = Db::table('transfers')
                ->where('from_user_id', \$investor['investor_id'])
                ->where('to_user_id', \$userId)";

if (strpos($content, $search) !== false) {
    $newContent = str_replace($search, $replace, $content);
    
    echo "\n--- 修改对比 ---\n";
    echo "【修改前】:\n{$search}\n\n";
    echo "【修改后】:\n{$replace}\n\n";
    
    // 验证新内容
    $newLength = strlen($newContent);
    echo "新文件大小: {$newLength} bytes\n";
    
    // 检查括号平衡
    $openBraces = substr_count($newContent, '{');
    $closeBraces = substr_count($newContent, '}');
    echo "括号检查: 开={$openBraces}, 闭={$closeBraces}";
    if ($openBraces === $closeBraces) {
        echo " ✓\n";
    } else {
        die(" ✗ 不平衡！\n");
    }
    
    // 检查结尾
    if (substr(trim($newContent), -1) === '}') {
        echo "文件结尾: 正确 ✓\n";
    } else {
        die("文件结尾异常！\n");
    }
    
    // 询问是否保存
    echo "\n准备保存修改...\n";
    file_put_contents($filePath, $newContent);
    echo "✅ 已保存！（只修改了1处）\n";
    echo "\n请刷新页面测试是否正常！\n";
    if (file_exists($backupPath)) {
        echo "如果有问题，可运行: php restore_minimal.php 恢复\n";
    }
} else {
    echo "❌ 未找到目标字符串！可能已经修改过。\n";
}
