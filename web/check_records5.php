<?php
require __DIR__ . "/vendor/autoload.php";
$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "=== 待确认的转账记录 ===\n";
$records = Db::table("transfers")->where("confirmed", 0)->select()->toArray();
foreach ($records as $r) {
    echo "ID: {$r["id"]}, from_user_id: {$r["from_user_id"]}, to_user_id: {$r["to_user_id"]}, amount: {$r["amount"]}, transfer_type: {$r["transfer_type"]}, product_id: " . ($r["product_id"] ?? "null") . ", product_name: " . ($r["product_name"] ?? "null") . "\n";
}

