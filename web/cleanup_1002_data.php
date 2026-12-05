<?php
define('ROOT_PATH', __DIR__ . '/../');
require ROOT_PATH . 'vendor/autoload.php';

$app = new think\App(ROOT_PATH);
$app->initialize();
use think\facade\Db;

echo "=== 清理1002的异常对外投资数据 ===\n\n";

// 1. 找出所有导致1002显示1003和1005的transfers记录
echo "【步骤1】查找异常的transfers记录...\n";

$abnormalTransfers = Db::table('transfers')
    ->where('from_user_id', 1002)
    ->whereIn('to_user_id', [1003, 1005])
    ->select()
    ->toArray();

if (empty($abnormalTransfers)) {
    echo "✅ 没有发现 from_user_id=1002 且 to_user_id ∈ {1003, 1005} 的记录\n";
    echo "   那问题可能在其他地方...\n";
    
    // 检查是否有反向记录
    $reverse = Db::table('transfers')
        ->whereIn('from_user_id', [1003, 1005])
        ->where('to_user_id', 1002)
        ->select()
        ->toArray();
    
    if (!empty($reverse)) {
        echo "\n⚠️ 但是发现有反向记录（1003/1005 → 1002）：\n";
        foreach ($reverse as $r) {
            echo "   ID:{$r['id']} | from={$r['from_user_id']} → to={$r['to_user_id']} | type={$r['transfer_type']} | amount={$r['amount']}\n";
        }
    }
} else {
    echo "⚠️ 发现 " . count($abnormalTransfers) . " 条异常记录：\n";
    foreach ($abnormalTransfers as $t) {
        echo "   ID:{$t['id']} | to={$t['to_user_id']} | type={$t['transfer_type']} | amount={$t['amount']} | date={$t['transfer_date']}\n";
    }
    
    echo "\n【步骤2】删除这些异常记录...\n";
    
    $deleted = Db::table('transfers')
        ->where('from_user_id', 1002)
        ->whereIn('to_user_id', [1003, 1005])
        ->delete();
    
    echo "✅ 已删除 {$deleted} 条异常记录！\n";
}

echo "\n=== 清理完成 ===\n";
?>
