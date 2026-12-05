<?php
/**
 * 测试控制器：用于验证正确的查询逻辑
 * 访问: /test_investor_data (需要在路由中配置)
 * 
 * 或者：复制这个方法的逻辑到Transfers.php中进行对比
 */

namespace app\controller;

use think\facade\Db;

class TestInvestorData extends \think\Controller
{
    public function index()
    {
        $userId = 1004; // 基金经理1004
        $investorId = 1001; // 投资者1001
        
        echo "<h2>测试：1004查看1001的投资数据</h2>";
        echo "<style>body{padding:20px;font-family:Arial;}table{border-collapse:collapse;margin:10px 0;}td,th{border:1px solid #ddd;padding:8px;}.ok{color:green;}.err{color:red;}</style>";
        
        // 1. 获取关系
        echo "<h3>步骤1: 获取profit_sharing关系</h3>";
        $relation = Db::table('profit_sharing')
            ->where('manager_id', $userId)
            ->where('investor_id', $investorId)
            ->find();
        
        if (!$relation) {
            echo "<p class='err'>❌ 未找到关系！</p>";
            return;
        }
        
        echo "<p class='ok'>✓ 找到关系</p>";
        echo "<table><tr><th>字段</th><th>值</th></tr>";
        foreach ($relation as $k => $v) {
            echo "<tr><td>$k</td><td>$v</td></tr>";
        }
        echo "</table>";
        
        $startDate = $relation['start_date'];
        
        // 2. 使用【原始】查询方式
        echo "<h3>步骤2: 原始查询方式 (from=\$userId, to=\$investorId)</h3>";
        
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
            
        echo "<table><tr><th>指标</th><th>结果</th></tr>";
        echo "<tr><td>金额转入(amountIn)</td><td>{$amountIn_old}</td></tr>";
        echo "<tr><td>份额转入(sharesIn)</td><td>{$sharesIn_old}</td></tr>";
        echo "</table>";
        
        if ($amountIn_old > 0 || $sharesIn_old > 0) {
            echo "<p class='ok'>✅ 原始查询有数据！说明当前代码应该能显示...</p>";
        } else {
            echo "<p class='err'>❌ 原始查询无数据！这就是为什么显示0的原因！</p>";
        }
        
        // 3. 使用【修正后】查询方式
        echo "<h3>步骤3: 修正后查询方式 (from=\$investorId, to=\$userId)</h3>";
        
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
            
        echo "<table><tr><th>指标</th><th>结果</th></tr>";
        echo "<tr><td>金额转入(amountIn)</td><td style='font-weight:bold;color:blue'>{$amountIn_new}</td></tr>";
        echo "<tr><td>份额转入(sharesIn)</td><td style='font-weight:bold;color:blue'>{$sharesIn_new}</td></tr>";
        echo "</table>";
        
        if ($amountIn_new > 0 || $sharesIn_new > 0) {
            echo "<p style='font-size:18px;color:green'>✅✅✅ 修正后有数据！这就是正确答案！</p>";
        } else {
            echo "<p class='err'>❌ 修正后也无数据...</p>";
        }
        
        // 4. 显示实际的transfers记录
        echo "<h3>步骤4: 实际的transfers记录</h3>";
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
            echo "<table><tr><th>ID</th><th>from</th><th>to</th><th>类型</th><th>金额</th><th>日期</th></tr>";
            foreach ($records as $r) {
                $color = $r['from_user_id'] == $investorId ? 'green' : 'gray';
                echo "<tr style='color:$color'><td>{$r['id']}</td><td>{$r['from_user_id']}</td><td>{$r['to_user_id']}</td><td>{$r['transfer_type']}</td><td>{$r['amount']}</td><td>{$r['transfer_date']}</td></tr>";
            }
            echo "</table>";
            echo "<p style='color:green'>绿色=投资者发起(应该是这种)</p>";
        }
        
        echo "<hr>";
        echo "<h3>结论</h3>";
        if ($amountIn_new > 0 && $amountIn_old == 0) {
            echo "<p style='font-size:20px;color:green'>必须使用【修正后的查询】：from=投资者, to=基金经理</p>";
            echo "<p>这就是导致数据显示为0的根本原因，也是需要修复的地方。</p>";
        }
    }
}
