<?php
require __DIR__ . '/../vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;
use think\facade\Session;

// 登录用户
Session::set('user_id', 1001);
Session::set('username', '1001');

echo "<h1>数据检查 - 用户ID: 1001</h1>";

// 1. 查看 daily_assets 数据
echo "<h2>1. Daily Assets (最新10条)</h2>";
$assets = Db::table('daily_assets')
    ->where('user_id', 1001)
    ->order('asset_date', 'desc')
    ->limit(10)
    ->select()
    ->toArray();
echo "<table border='1' style='border-collapse: collapse;'>";
echo "<tr><th>日期</th><th>总资产</th><th>日收益</th><th>日收益率</th></tr>";
foreach ($assets as $a) {
    echo "<tr>";
    echo "<td>{$a['asset_date']}</td>";
    echo "<td>" . number_format($a['total_asset'], 2) . "</td>";
    echo "<td>" . number_format($a['daily_profit'], 2) . "</td>";
    echo "<td>" . number_format($a['daily_rate'], 2) . "%</td>";
    echo "</tr>";
}
echo "</table>";

// 2. 查看 net_values 数据
echo "<h2>2. Net Values (最新10条)</h2>";
$netValues = Db::table('net_values')
    ->where('user_id', 1001)
    ->order('value_date', 'desc')
    ->limit(10)
    ->select()
    ->toArray();
echo "<table border='1' style='border-collapse: collapse;'>";
echo "<tr><th>日期</th><th>净值</th></tr>";
foreach ($netValues as $nv) {
    echo "<tr>";
    echo "<td>{$nv['value_date']}</td>";
    echo "<td>" . number_format($nv['net_value'], 5) . "</td>";
    echo "</tr>";
}
echo "</table>";

// 3. 调用 getReturnChart 接口
echo "<h2>3. getReturnChart 接口返回</h2>";
$controller = new \app\controller\Assets();
$request = \think\facade\Request::instance();
$request->withGet(['period' => 'this_month']);
$result = $controller->getReturnChart();
echo "<pre>";
print_r(json_decode($result->getContent(), true));
echo "</pre>";

echo "<h2>4. 调用 Api.php 的 getReturnChart</h2>";
$apiController = new \app\controller\Api();
$apiRequest = \think\facade\Request::instance();
$apiRequest->withGet(['period' => 'this_month']);
Session::set('user_id', 1001);
$apiResult = $apiController->getReturnChart($apiRequest);
echo "<pre>";
print_r(json_decode($apiResult->getContent(), true));
echo "</pre>";
