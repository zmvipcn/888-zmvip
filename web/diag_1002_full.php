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
$result = curl_exec($ch);
curl_close($ch);

// 直接查询数据库
require __DIR__ . '/../vendor/autoload.php';
$app = new think\App();
$app->initialize();
use think\facade\Db;

echo "=== 诊断：1002的对外投资数据 ===\n\n";

echo "【问题】1002的对外投资页面显示了1003和1005的数据\n\n";

echo "1️⃣ 查询：1002发起的所有已确认transfers记录（from_user_id=1002）\n";
echo "   这决定了'我的基金经理'和'我的对外投资基金'列表\n";
echo "   ------------------------------------------------\n";
$transfersFrom1002 = Db::table('transfers')
    ->where('from_user_id', 1002)
    ->where('confirmed', 1)
    ->order('id', 'desc')
    ->limit(30)
    ->select()
    ->toArray();

if (empty($transfersFrom1002)) {
    echo "   ✅ 结果：【空】没有任何记录！\n";
} else {
    echo "   ⚠️  结果：找到 " . count($transfersFrom1002) . " 条记录：\n";
    foreach ($transfersFrom1002 as $t) {
        $toUser = Db::table('users')->where('id', $t['to_user_id'])->find();
        $toName = $toUser ? ($toUser['real_name'] ?: $toUser['username']) : "ID:{$t['to_user_id']}";
        echo "      ID:{$t['id']} | → {$toName}(ID:{$t['to_user_id']}) | 类型:{$t['transfer_type']} | 金额:¥{$t['amount']} | 日期:{$t['transfer_date']} | 状态:confirmed={$t['confirmed']}\n";
    }
}

echo "\n2️⃣ 查询：是否有1003或1005向1002转账的记录（反向）\n";
echo "   如果有，可能是代码逻辑搞反了\n";
echo "   ------------------------------------------------\n";
$reverseTransfers = Db::table('transfers')
    ->where('to_user_id', 1002)
    ->whereIn('from_user_id', [1003, 1005])
    ->where('confirmed', 1)
    ->limit(10)
    ->select()
    ->toArray();

if (empty($reverseTransfers)) {
    echo "   ✅ 结果：【空】没有1003/1005向1002转账的记录\n";
} else {
    echo "   ⚠️  结果：找到 " . count($reverseTransfers) . " 条记录（这可能导致数据显示错误）：\n";
    foreach ($reverseTransfers as $t) {
        echo "      ID:{$t['id']} | from={$t['from_user_id']} → to=1002 | 类型:{$t['transfer_type']} | 金额:¥{$t['amount']}\n";
    }
}

echo "\n3️⃣ 查询：profit_sharing表中关于1002、1003、1005的关系\n";
echo "   ------------------------------------------------\n";
$ps = Db::table('profit_sharing')
    ->where(function($q) {
        $q->where('investor_id', 1002)
          ->whereOr('manager_id', 1002)
          ->whereOr('investor_id', 1003)
          ->whereOr('manager_id', 1003)
          ->whereOr('investor_id', 1005)
          ->whereOr('manager_id', 1005);
    })
    ->limit(20)
    ->select()
    ->toArray();

if (empty($ps)) {
    echo "   ✅ 结果：【空】没有任何关系记录\n";
} else {
    echo "   结果：找到 " . count($ps) . " 条关系记录：\n";
    foreach ($ps as $p) {
        echo "      ID:{$p['id']} | investor={$p['investor_id']} → manager={$p['manager_id']} | status={$p['status']}\n";
    }
}

echo "\n4️⃣ 查询：PersonalInvest.php第545-549行实际执行的SQL\n";
echo "   ------------------------------------------------\n";
$managerIds = Db::table('transfers')
    ->where('from_user_id', 1002)
    ->where('confirmed', 1)
    ->group('to_user_id')
    ->column('to_user_id');

echo "   SQL执行结果（managerIds数组）：\n";
print_r($managerIds);

echo "\n\n=== 诊断结论 ===\n";
if (in_array(1003, $managerIds) || in_array(1005, $managerIds)) {
    echo "❌ 问题确认：数据库中确实存在 from_user_id=1002 且 to_user_id=1003/1005 的记录！\n";
    echo "   这说明是【数据问题】，不是代码逻辑问题！\n";
    echo "   需要清理这些错误数据！\n";
} elseif (!empty($reverseTransfers)) {
    echo "❌ 问题确认：存在 1003/1005 向 1002 转账的记录！\n";
    echo "   可能是代码在某处把方向搞反了！\n";
} else {
    echo "✅ 数据库中没有发现明显的错误数据\n";
    echo "   需要进一步检查代码逻辑...\n";
}
?>
