<?php
$backupFile = 'z:/www/backup/path/888.zmvip.cn/888.zmvip.cn/app/controller/PersonalInvest.php';
$targetFile = 'z:/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';

if (file_exists($backupFile)) {
    if (copy($backupFile, $targetFile)) {
        echo "文件复制成功！\n";
        echo "备份文件大小: " . filesize($backupFile) . " 字节\n";
        echo "目标文件大小: " . filesize($targetFile) . " 字节\n";
    } else {
        echo "文件复制失败！\n";
    }
} else {
    echo "备份文件不存在！\n";
}
?>