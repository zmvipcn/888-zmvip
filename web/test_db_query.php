<?php
require 'vendor/autoload.php';

use think\facade\Db;
use think\facade\View;

// 测试数据库查询
$userId = 1000;
$user = Db::table('users')->where('id', $userId)->find();

if (!$user) {
    echo "用户不存在！\n";
    exit;
}

// 测试统计信息查询
try {
    $assetCount = Db::table('daily_assets')->where('user_id', $userId)->count();
    $transferCount = Db::table('transfers')->where('from_user_id', $userId)->orWhere('to_user_id', $userId)->count();
    $stockCount = Db::table('user_stocks')->where('user_id', $userId)->count();
    $friendCount = Db::table('user_friends')->where('user_id', $userId)->where('status', 'accepted')->count();
    
    echo "用户ID: {$user['id']}\n";
    echo "用户名: {$user['username']}\n";
    echo "真实姓名: {$user['real_name']}\n";
    echo "资产记录数: {$assetCount}\n";
    echo "资金划转数: {$transferCount}\n";
    echo "股票持仓数: {$stockCount}\n";
    echo "好友数量: {$friendCount}\n";
    echo "测试成功！\n";
} catch (Exception $e) {
    echo "错误: {$e->getMessage()}\n";
}
