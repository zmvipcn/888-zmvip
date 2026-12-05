<?php
// 自动删除休盘日数据的页面
require __DIR__ . '/../vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <title>自动删除休盘日数据</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; padding: 20px; line-height: 1.6; }
        .container { max-width: 900px; margin: 0 auto; }
        h1 { color: #333; }
        .success { color: green; padding: 10px; background: #d4edda; border-radius: 5px; margin: 10px 0; }
        .error { color: red; padding: 10px; background: #f8d7da; border-radius: 5px; margin: 10px 0; }
        .info { color: #0066cc; padding: 10px; background: #d1ecf1; border-radius: 5px; margin: 10px 0; }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; font-size: 14px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        .holiday { background-color: #fff3cd; }
        pre { background: #f5f5f5; padding: 15px; border-radius: 5px; overflow-x: auto; }
    </style>
</head>
<body>
    <div class='container'>
        <h1>自动删除休盘日数据</h1>";

echo "<div class='info'>正在执行删除操作，请稍候...</div>";
echo "<pre>";

try {
    // 1. 查看并删除 stock_indices 表中的休盘日数据
    echo "=== 1. 检查 stock_indices 表 ===\n";
    $allIndices = Db::table('stock_indices')
        ->order('index_date', 'asc')
        ->select()
        ->toArray();

    echo "共 " . count($allIndices) . " 条记录\n";
    echo "最近50条记录（按日期逆序）:\n";
    
    // 识别休盘日
    $holidayDates = [];
    $prevData = null;
    $displayCount = 0;
    
    // 先逆序显示
    $displayIndices = array_reverse($allIndices);
    
    foreach ($displayIndices as $idx) {
        if ($displayCount >= 50) break;
        
        // 重新识别休盘日（用于显示）
        $isHoliday = false;
        $allChangesNearZero = (
            abs($idx['shanghai_change']) <= 0.0001 &&
            abs($idx['shenzhen_change']) <= 0.0001 &&
            abs($idx['chinext_change']) <= 0.0001
        );
        
        $isHoliday = $allChangesNearZero;
        
        echo $idx['index_date'] . " - ";
        echo "上证: " . $idx['shanghai_index'] . " (" . $idx['shanghai_change'] . "%), ";
        echo "深证: " . $idx['shenzhen_index'] . " (" . $idx['shenzhen_change'] . "%), ";
        echo "创业板: " . $idx['chinext_index'] . " (" . $idx['chinext_change'] . "%)";
        
        if ($isHoliday) {
            echo " [休盘日-涨跌幅为0]";
        }
        echo "\n";
        $displayCount++;
    }
    
    // 正式识别休盘日（用于删除）
    $holidayDates = [];
    $prevData = null;
    
    foreach ($allIndices as $idx) {
        $isHoliday = false;
        
        // 条件1：三个指数涨跌幅都接近0
        $allChangesNearZero = (
            abs($idx['shanghai_change']) <= 0.0001 &&
            abs($idx['shenzhen_change']) <= 0.0001 &&
            abs($idx['chinext_change']) <= 0.0001
        );
        
        // 条件2：和前一个记录的指数数值都一样
        $sameAsPrev = false;
        if ($prevData !== null) {
            $shanghaiSame = ($idx['shanghai_index'] == $prevData['shanghai_index']);
            $shenzhenSame = ($idx['shenzhen_index'] == $prevData['shenzhen_index']);
            $chinextSame = ($idx['chinext_index'] == $prevData['chinext_index']);
            $sameAsPrev = ($shanghaiSame && $shenzhenSame && $chinextSame);
        }
        
        $isHoliday = $allChangesNearZero || $sameAsPrev;
        
        if ($isHoliday) {
            $holidayDates[] = $idx['index_date'];
            if ($sameAsPrev) {
                echo "识别到休盘日: " . $idx['index_date'] . " (与前一交易日数值相同)\n";
            } else {
                echo "识别到休盘日: " . $idx['index_date'] . " (涨跌幅均为0)\n";
            }
        } else {
            $prevData = $idx;
        }
    }

    echo "\n共找到 " . count($holidayDates) . " 条休盘日记录\n";
    if (count($holidayDates) > 0) {
        echo "休盘日日期: " . implode(', ', $holidayDates) . "\n";
        
        // 执行删除
        echo "\n=== 正在删除休盘日数据 ===\n";
        $deleted = Db::table('stock_indices')
            ->whereIn('index_date', $holidayDates)
            ->delete();
        
        echo "已从 stock_indices 表删除 " . $deleted . " 条记录\n";
        
        // 同时删除shanghai_index表中的休盘日记录
        echo "\n=== 正在删除 shanghai_index 表中的休盘日数据 ===\n";
        $deletedShanghai = Db::table('shanghai_index')
            ->whereIn('index_date', $holidayDates)
            ->delete();
        
        echo "已从 shanghai_index 表删除 " . $deletedShanghai . " 条记录\n";
    }

    echo "\n=== 完成！===\n";
    echo "</pre>";
    echo "<div class='success'>休盘日数据删除完成！</div>";
    echo "<p><a href='auto_delete_holidays.php'>点击刷新再次检查</a> | <a href='/admin/indices'>返回指数管理</a></p>";

} catch (Exception $e) {
    echo "</pre>";
    echo "<div class='error'>错误: " . htmlspecialchars($e->getMessage()) . "</div>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}

echo "    </div>
</body>
</html>";
