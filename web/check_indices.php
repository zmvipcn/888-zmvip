<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 股票指数数据检查 ===\n";
echo "从 stock_indices 表中查询最近20条数据:\n";
echo "============================================\n";

$indices = Db::table('stock_indices')
    ->order('index_date', 'desc')
    ->limit(20)
    ->select()
    ->toArray();

foreach ($indices as $index) {
    echo "日期: " . $index['index_date'] . "\n";
    echo "  上证指数: " . $index['shanghai_index'] . ", 涨跌幅: " . $index['shanghai_change'] . "%\n";
    echo "  深证成指: " . $index['shenzhen_index'] . ", 涨跌幅: " . $index['shenzhen_change'] . "%\n";
    echo "  创业板指: " . $index['chinext_index'] . ", 涨跌幅: " . $index['chinext_change'] . "%\n";
    echo "--------------------------------------------\n";
}

echo "\n=== 检查休盘日的情况 ===\n";
echo "检查涨跌幅均为0的记录:\n";
echo "============================================\n";

$zeroChangeIndices = Db::table('stock_indices')
    ->where('shanghai_change', 0)
    ->where('shenzhen_change', 0)
    ->where('chinext_change', 0)
    ->order('index_date', 'desc')
    ->limit(10)
    ->select()
    ->toArray();

if (count($zeroChangeIndices) > 0) {
    foreach ($zeroChangeIndices as $index) {
        echo "日期: " . $index['index_date'] . " (涨跌幅均为0 - 可能是休盘日)\n";
    }
} else {
    echo "没有找到涨跌幅均为0的记录\n";
}
