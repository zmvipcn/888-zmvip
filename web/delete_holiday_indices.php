<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 删除休盘日股票指数数据 ===\n";
echo "查找三个指数涨跌幅都为0的记录并删除...\n";
echo "============================================\n";

// 首先找出要删除的记录
$toDelete = Db::table('stock_indices')
    ->where('shanghai_change', 0)
    ->where('shenzhen_change', 0)
    ->where('chinext_change', 0)
    ->order('index_date', 'desc')
    ->select()
    ->toArray();

if (count($toDelete) > 0) {
    echo "找到 " . count($toDelete) . " 条休盘日记录:\n";
    foreach ($toDelete as $index) {
        echo "  - " . $index['index_date'] . "\n";
    }
    
    // 执行删除
    $deletedCount = Db::table('stock_indices')
        ->where('shanghai_change', 0)
        ->where('shenzhen_change', 0)
        ->where('chinext_change', 0)
        ->delete();
    
    echo "\n已删除 " . $deletedCount . " 条休盘日记录！\n";
} else {
    echo "没有找到需要删除的休盘日记录。\n";
}

echo "\n=== 同时从shanghai_index表中删除休盘日数据 ===\n";
$toDeleteShanghai = Db::table('shanghai_index')
    ->where('daily_change_rate', 0)
    ->order('index_date', 'desc')
    ->select()
    ->toArray();

if (count($toDeleteShanghai) > 0) {
    echo "找到 " . count($toDeleteShanghai) . " 条休盘日记录在shanghai_index表中:\n";
    foreach ($toDeleteShanghai as $index) {
        echo "  - " . $index['index_date'] . "\n";
    }
    
    $deletedCountShanghai = Db::table('shanghai_index')
        ->where('daily_change_rate', 0)
        ->delete();
    
    echo "\n已从shanghai_index表删除 " . $deletedCountShanghai . " 条休盘日记录！\n";
} else {
    echo "shanghai_index表中没有找到需要删除的休盘日记录。\n";
}
