<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;
use think\facade\Session;

// 临时登录（使用测试用户）
Session::set('user_id', 1001); // 管理员ID

$userId = 1001;
$today = date('Y-m-d');

echo "<h2>调试数据 - 用户ID: $userId</h2>";

echo "<h3>1. 今日资产记录</h3>";
$todayAsset = Db::table('daily_assets')
    ->where('user_id', $userId)
    ->where('asset_date', $today)
    ->find();
if ($todayAsset) {
    echo "找到今日资产记录: <pre>";
    print_r($todayAsset);
    echo "</pre>";
} else {
    echo "没有找到今日资产记录！<br>";
    
    echo "<br>最近5条资产记录: <br>";
    $recentAssets = Db::table('daily_assets')
        ->where('user_id', $userId)
        ->order('asset_date', 'desc')
        ->limit(5)
        ->select();
    foreach ($recentAssets as $ra) {
        echo "{$ra['asset_date']}: ¥{$ra['total_asset']}<br>";
    }
}

echo "<h3>2. 今日净值记录</h3>";
$todayNetValue = Db::table('net_values')
    ->where('user_id', $userId)
    ->where('value_date', $today)
    ->find();
if ($todayNetValue) {
    echo "找到今日净值记录: <pre>";
    print_r($todayNetValue);
    echo "</pre>";
} else {
    echo "没有找到今日净值记录！<br>";
    
    echo "<br>最近5条净值记录: <br>";
    $recentNetValues = Db::table('net_values')
        ->where('user_id', $userId)
        ->order('value_date', 'desc')
        ->limit(5)
        ->select();
    foreach ($recentNetValues as $rnv) {
        echo "{$rnv['value_date']}: {$rnv['net_value']}<br>";
    }
}

echo "<h3>3. 今日上证指数记录</h3>";
$todayShanghai = Db::table('shanghai_index')
    ->where('index_date', $today)
    ->find();
if ($todayShanghai) {
    echo "找到今日上证指数记录: <pre>";
    print_r($todayShanghai);
    echo "</pre>";
} else {
    echo "没有找到今日上证指数记录！<br>";
}

echo "<h3>4. 最近5条上证指数记录</h3>";
$recentShanghai = Db::table('shanghai_index')
    ->order('index_date', 'desc')
    ->limit(5)
    ->select();
foreach ($recentShanghai as $rs) {
    echo "{$rs['index_date']}: {$rs['daily_change_rate']}%<br>";
}
?>