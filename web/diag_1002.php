<?php
$loginUrl = 'http://127.0.0.1/login';
$cookieFile = '/tmp/test_cookie.txt';

// 登录
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $loginUrl);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, 'username=1001&password=YOUR_PASSWORD');
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_exec($ch);
curl_close($ch);

// 访问对外投资页面（用1002账号的信息）
echo "=== 检查1002的transfers数据 ===\n\n";

require __DIR__ . '/../vendor/autoload.php';
$app = new think\App();
$app->initialize();
use think\facade\Db;

echo "1. 1002发起的所有已确认transfers记录：\n";
$transfers = Db::table('transfers')
    ->where('from_user_id', 1002)
    ->where('confirmed', 1)
    ->order('id', 'desc')
    ->limit(20)
    ->select()
    ->toArray();

if (empty($transfers)) {
    echo "   [空] 没有任何记录\n";
} else {
    foreach ($transfers as $t) {
        echo "   ID:{$t['id']} | to={$t['to_user_id']} | type={$t['type'] ?? $t['transfer_type']} | amount={$t['amount']} | date={$t['transfer_date']}\n";
    }
}

echo "\n2. 1002相关的所有profit_sharing记录：\n";
$ps = Db::table('profit_sharing')
    ->where('investor_id', 1002)
    ->whereOr('manager_id', 1002)
    ->select()
    ->toArray();

if (empty($ps)) {
    echo "   [空] 没有任何记录\n";
} else {
    foreach ($ps as $p) {
        echo "   ID:{$p['id']} | investor={$p['investor_id']} | manager={$p['manager_id']} | status={$p['status']}\n";
    }
}

echo "\n3. 1003向1002的transfers记录（反向）：\n";
$t3 = Db::table('transfers')
    ->where('from_user_id', 1003)
    ->where('to_user_id', 1002)
    ->where('confirmed', 1)
    ->limit(5)
    ->select()
    ->toArray();

if (empty($t3)) {
    echo "   [空] 没有1003->1002的记录\n";
} else {
    foreach ($t3 as $t) {
        echo "   ID:{$t['id']} | type={$t['transfer_type']} | amount={$t['amount']}\n";
    }
}

echo "\n4. 1005向1002的transfers记录（反向）：\n";
$t5 = Db::table('transfers')
    ->where('from_user_id', 1005)
    ->where('to_user_id', 1002)
    ->where('confirmed', 1)
    ->limit(5)
    ->select()
    ->toArray();

if (empty($t5)) {
    echo "   [空] 没有1005->1002的记录\n";
} else {
    foreach ($t5 as $t) {
        echo "   ID:{$t['id']} | type={$t['transfer_type']} | amount={$t['amount']}\n";
    }
}
?>
