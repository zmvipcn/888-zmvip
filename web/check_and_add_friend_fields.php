<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "检查 user_friends 表结构...\n";

// 检查表是否存在
$tableExists = Db::query("SHOW TABLES LIKE 'user_friends'");
if (empty($tableExists)) {
    echo "表 user_friends 不存在！\n";
    exit(1);
}

echo "表 user_friends 存在\n";

// 获取表结构
$columns = Db::query("SHOW COLUMNS FROM user_friends");
echo "\n表结构：\n";
foreach ($columns as $col) {
    echo $col['Field'] . " - " . $col['Type'] . " - " . ($col['Null'] === 'YES' ? 'NULL' : 'NOT NULL') . " - " . ($col['Key'] ?? '') . "\n";
}

// 检查是否有 remark 字段
$hasRemark = false;
$hasMute = false;
foreach ($columns as $col) {
    if ($col['Field'] === 'remark') {
        $hasRemark = true;
    }
    if ($col['Field'] === 'mute') {
        $hasMute = true;
    }
}

echo "\n检查字段：\n";
echo "remark 字段: " . ($hasRemark ? '存在' : '不存在') . "\n";
echo "mute 字段: " . ($hasMute ? '存在' : '不存在') . "\n";

// 如果缺少字段，添加它们
if (!$hasRemark) {
    echo "\n添加 remark 字段...\n";
    try {
        Db::execute("ALTER TABLE user_friends ADD COLUMN remark VARCHAR(255) DEFAULT NULL COMMENT '备注' AFTER status");
        echo "remark 字段添加成功！\n";
    } catch (Exception $e) {
        echo "添加 remark 字段失败: " . $e->getMessage() . "\n";
    }
}

if (!$hasMute) {
    echo "\n添加 mute 字段...\n";
    try {
        Db::execute("ALTER TABLE user_friends ADD COLUMN mute TINYINT(1) DEFAULT 0 COMMENT '是否免打扰: 0=否, 1=是' AFTER remark");
        echo "mute 字段添加成功！\n";
    } catch (Exception $e) {
        echo "添加 mute 字段失败: " . $e->getMessage() . "\n";
    }
}

echo "\n完成！\n";
