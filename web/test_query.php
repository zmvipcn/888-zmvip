<?php
/**
 * 测试页面：验证正确的查询方式
 * 访问: http://888.zmvip.cn/test_query.php (如果nginx允许)
 * 或者在命令行运行: php test_query.php
 */

// 加载ThinkPHP
require __DIR__ . '/vendor/autoload.php';

// 初始化应用
$app = new \think\App();
$app->initialize();

echo "<h2>测试：1004作为基金经理查看1001的投资数据</h2>";
echo "<style>body{font-family:Arial;padding:20px;} table{border-collapse:collapse;margin:10px 0;} td,th{border:1px solid #ddd;padding:8px;}</style>";

$userId = 1004; // 基金经理
$investorId = 1001; // 投资者

try {
    $db = \think\facade\Db::class;
    
    echo "<h3>1. profit_sharing表中1004→1001的关系</h3>";
    $relation = Db::table('profit_sharing')
        ->where('manager_id', $userId)
        ->where('investor_id', $investorId)
        ->find();
    
    if ($relation) {
        echo "<p style='color:green'>✓ 找到关系：</p>";
        echo "<table><tr><th>字段</th><th>值</th></tr>";
        foreach ($relation as $k => $v) {
            echo "<tr><td>$k</td><td>$v</td></tr>";
        }
        echo "</table>";
        
        $startDate = $relation['start_date'];
        $shareRatio = floatval($relation['share_ratio']) / 100;
        
        echo "<h3>2. 使用【修改后】的查询方式 (from=investorId, to=userId)</h3>";
        
        $amountIn_new = Db::table('transfers')
            ->where('from_user_id', $investorId)
            ->where('to_user_id', $userId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('amount');
            
        $sharesIn_new = Db::table('transfers')
            ->where('from_user_id', $investorId)
            ->where('to_user_id', $userId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('shares');
            
        echo "<table><tr><th>指标</th><th>新查询结果</th></tr>";
        echo "<tr><td>金额转入 (amountIn)</td><td style='color:blue;font-weight:bold'>{$amountIn_new}</td></tr>";
        echo "<tr><td>份额转入 (sharesIn)</td><td style='color:blue;font-weight:bold'>{$sharesIn_new}</td></tr>";
        echo "</table>";
        
        if ($amountIn_new > 0 || $sharesIn_new > 0) {
            echo "<p style='color:green;font-size:18px'>✅✅✅ 新查询方式有数据！这就是正确的修复方案！</p>";
        } else {
            echo "<p style='color:red'>❌ 新查询也没有数据...</p>";
        }
        
        echo "<h3>3. 使用【原始】的查询方式 (from=userId, to=investorId)</h3>";
        
        $amountIn_old = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('amount');
            
        $sharesIn_old = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $investorId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('shares');
            
        echo "<table><tr><th>指标</th><th>旧查询结果</th></tr>";
        echo "<tr><td>金额转入 (amountIn)</td><td>{$amountIn_old}</td></tr>";
        echo "<tr><td>份额转入 (sharesIn)</td><td>{$sharesIn_old}</td></tr>";
        echo "</table>";
        
        if ($amountIn_old > 0 || $sharesIn_old > 0) {
            echo "<p style='color:orange'>⚠️ 旧查询有数据 - 这就是为什么显示0的原因！查询方向反了！</p>";
        } else {
            echo "<p style='color:gray'>旧查询也没有数据</p>";
        }
        
    } else {
        echo "<p style='color:red'>❌ 没有找到1004→1001的关系记录！</p>";
        echo "<p>这可能意味着自动创建关系的逻辑没有执行成功。</p>";
    }
    
    echo "<h3>4. 直接查看transfers表中的实际记录</h3>";
    $records = Db::table('transfers')
        ->where(function($query) use ($userId, $investorId) {
            $query->where(function($q) use ($userId, $investorId) {
                $q->where('from_user_id', $investorId)->where('to_user_id', $userId);
            })->whereOr(function($q) use ($userId, $investorId) {
                $q->where('from_user_id', $userId)->where('to_user_id', $investorId);
            });
        })
        ->where('confirmed', 1)
        ->field('id, from_user_id, to_user_id, transfer_type, amount, shares, transfer_date')
        ->order('id', 'desc')
        ->limit(10)
        ->select()
        ->toArray();
    
    if (!empty($records)) {
        echo "<table><tr><th>ID</th><th>from</th><th>to</th><th>类型</th><th>金额</th><th>份额</th><th>日期</th></tr>";
        foreach ($records as $r) {
            $color = $r['from_user_id'] == $investorId ? 'green' : 'blue';
            echo "<tr style='color:$color'><td>{$r['id']}</td><td>{$r['from_user_id']}</td><td>{$r['to_user_id']}</td><td>{$r['transfer_type']}</td><td>{$r['amount']}</td><td>{$r['shares']}</td><td>{$r['transfer_date']}</td></tr>";
        }
        echo "</table>";
        echo "<p style='color:green'>绿色=投资者发起(1001→1004)</p>";
        echo "<p style='color:blue'>蓝色=基金经理发起(1004→1001)</p>";
    } else {
        echo "<p>没有找到任何记录</p>";
    }
    
} catch (\Exception $e) {
    echo "<p style='color:red'>错误: " . $e->getMessage() . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}
