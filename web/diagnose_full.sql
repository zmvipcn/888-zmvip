-- ============================================================
-- 全面诊断：分析历史数据的存储逻辑
-- 在phpMyAdmin中逐步执行这些SQL
-- ============================================================

-- ====== 第1步：查看所有活跃的投资关系 ======
SELECT '=== 第1步：profit_sharing表 - 所有活跃关系 ===' AS step;
SELECT 
    ps.id,
    ps.manager_id AS 基金经理,
    ps.investor_id AS 投资人,
    ps.status AS 状态,
    ps.start_date AS 开始日期,
    ps.share_ratio AS 分成比例,
    u1.real_name AS 基金经理姓名,
    u2.real_name AS 投资人姓名
FROM profit_sharing ps
LEFT JOIN users u1 ON ps.manager_id = u1.id
LEFT JOIN users u2 ON ps.investor_id = u2.id
WHERE ps.status = 'active'
ORDER BY ps.id DESC
LIMIT 20;

-- ====== 第2步：查看transfers表的样本数据（最近50条）=====
SELECT '=== 第2步：transfers表 - 最近50条记录（看实际存储方式）===' AS step;
SELECT 
    t.id,
    t.from_user_id AS 发起方ID,
    t.to_user_id AS 接收方ID,
    u_from.real_name AS 发起方姓名,
    u_to.real_name AS 接收方姓名,
    t.transfer_type AS 类型,
    t.amount AS 金额,
    t.shares AS 份额,
    t.confirmed AS 确认状态,
    t.transfer_date AS 日期
FROM transfers t
LEFT JOIN users u_from ON t.from_user_id = u_from.id
LEFT JOIN users u_to ON t.to_user_id = u_to.id
ORDER BY t.id DESC
LIMIT 50;

-- ====== 第3步：重点分析1004作为基金经理的情况 ======
SELECT '=== 第3步：1004相关的所有转账记录 ===' AS step;
SELECT 
    t.id,
    CASE 
        WHEN t.from_user_id = 1004 AND t.to_user_id != 1004 THEN '1004→别人(转出)'
        WHEN t.from_user_id != 1004 AND t.to_user_id = 1004 THEN '别人→1004(转入)'
        WHEN t.from_user_id = 1004 AND t.to_user_id = 1004 THEN '1004→自己'
        ELSE '其他'
    END AS 方向说明,
    t.from_user_id,
    t.to_user_id,
    t.transfer_type,
    t.amount,
    t.shares,
    t.confirmed,
    t.transfer_date
FROM transfers t
WHERE t.from_user_id = 1004 OR t.to_user_id = 1004
ORDER BY t.id DESC
LIMIT 30;

-- ====== 第4步：对比分析 - 能正常显示数据的投资人(如1000) ======
SELECT '=== 第4步：1000投资人的数据（如果存在）===' AS step;
SELECT * FROM profit_sharing WHERE (manager_id=1004 AND investor_id=1000) OR (manager_id=1000 AND investor_id=1004);

SELECT '=== 1000和1004之间的转账记录 ===' AS step;
SELECT id, from_user_id, to_user_id, transfer_type, amount, shares, confirmed, transfer_date
FROM transfers 
WHERE (from_user_id=1000 AND to_user_id=1004) OR (from_user_id=1004 AND to_user_id=1000)
ORDER BY id DESC
LIMIT 10;

-- ====== 第5步：统计每种方向的记录数 ======
SELECT '=== 第5步：统计对比 ===' AS step;
SELECT 
    'from=投资者,to=基金经理' AS 查询方向,
    COUNT(*) AS 记录数
FROM transfers 
WHERE confirmed = 1
AND ((from_user_id IN (SELECT investor_id FROM profit_sharing WHERE manager_id=1004) AND to_user_id=1004)
   OR (from_user_id IN (SELECT investor_id FROM profit_sharing WHERE manager_id IN (SELECT manager_id FROM profit_sharing WHERE investor_id=1004)) AND to_user_id IN (SELECT manager_id FROM profit_sharing WHERE investor_id=1004)))

UNION ALL

SELECT 
    'from=基金经理,to=投资者' AS 查询方向,
    COUNT(*) AS 记录数
FROM transfers 
WHERE confirmed = 1
AND ((from_user_id=1004 AND to_user_id IN (SELECT investor_id FROM profit_sharing WHERE manager_id=1004))
   OR (from_user_id IN (SELECT manager_id FROM profit_sharing WHERE investor_id=1004) AND to_user_id IN (SELECT investor_id FROM profit_sharing WHERE manager_id IN (SELECT manager_id FROM profit_sharing WHERE investor_id=1004))));
