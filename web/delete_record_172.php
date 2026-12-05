<?php
require __DIR__ . "/vendor/autoload.php";
$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "删除记录 ID: 172...\n";
Db::table("transfers")->where("id", 172)->delete();
echo "删除成功！\n";

