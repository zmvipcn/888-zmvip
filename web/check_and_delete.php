<?php
// 直接查看和删除休盘日数据
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 开始检查并删除休盘日数据 ===\n\n";

// 1. 查看 stock_indices 表中的休盘日数据
echo "=== 1. 检查 stock_indices 表 ===\n";
$stockIndices = Db::table('stock_indices')
    ->order('index_date', 'desc')
    ->limit(50)
    ->select()
    ->toArray();

echo "最近50条记录:\n";
$holidayCount = 0;
$holidayDates = [];

foreach ($stockIndices as $idx) {
    $isHoliday = (
        abs($idx['shanghai_change']) <= 0.0001 &&
        abs($idx['shenzhen_change']) <= 0.0001 &&
        abs($idx['chinext_change']) <= 0.0001
    );
    
    echo $idx['index_date'] . " - ";
    echo "上证: " . $idx['shanghai_change'] . "%, ";
    echo "深证: " . $idx['shenzhen_change'] . "%, ";
    echo "创业板: " . $idx['chinext_change'] . "%";
    
    if ($isHoliday) {
        echo " [休盘日]";
        $holidayCount++;
        $holidayDates[] = $idx['index_date'];
    }
    echo "\n";
}

echo "\n找到 " . $holidayCount . " 条休盘日记录\n";
if ($holidayCount > 0) {
    echo "休盘日日期: " . implode(', ', $holidayDates) . "\n";
    
    // 执行删除
    echo "\n=== 正在删除休盘日数据 ===\n";
    $deleted = Db::table('stock_indices')
        ->where('shanghai_change', '>=', -0.0001)
        ->where('shanghai_change', '<=', 0.0001)
        ->where('shenzhen_change', '>=', -0.0001)
        ->where('shenzhen_change', '<=', 0.0001)
        ->where('chinext_change', '>=', -0.0001)
        ->where('chinext_change', '<=', 0.0001)
        ->delete();
    
    echo "已从 stock_indices 表删除 " . $deleted . " 条记录\n";
}

// 2. 检查 shanghai_index 表
echo "\n=== 2. 检查 shanghai_index 表 ===\n";
$shanghaiIndices = Db::table('shanghai_index')
    ->order('index_date', 'desc')
    ->limit(50)
    ->select()
    ->toArray();

echo "最近50条记录:\n";
$shanghaiHolidayCount = 0;
$shanghaiHolidayDates = [];

foreach ($shanghaiIndices as $idx) {
    $isHoliday = abs($idx['daily_change_rate']) <= 0.0001;
    
    echo $idx['index_date'] . " - 涨跌幅: " . $idx['daily_change_rate'] . "%";
    
    if ($isHoliday) {
        echo " [休盘日]";
        $shanghaiHolidayCount++;
        $shanghaiHolidayDates[] = $idx['index_date'];
    }
    echo "\n";
}

echo "\n找到 " . $shanghaiHolidayCount . " 条休盘日记录\n";
if ($shanghaiHolidayCount > 0) {
    echo "休盘日日期: " . implode(', ', $shanghaiHolidayDates) . "\n";
    
    // 执行删除
    echo "\n=== 正在删除休盘日数据 ===\n";
    $deletedShanghai = Db::table('shanghai_index')
        ->where('daily_change_rate', '>=', -0.0001)
        ->where('daily_change_rate', '<=', 0.0001)
        ->delete();
    
    echo "已从 shanghai_index 表删除 " . $deletedShanghai . " 条记录\n";
}

echo "\n=== 完成！===\n";
