-- ============================================================
-- 诊断脚本：查看1001和1004之间的实际数据
-- 请在phpMyAdmin中执行这些SQL语句
-- ============================================================

-- 1. 查看1004作为基金经理的所有投资关系
SELECT '=== profit_sharing: 1004作为基金经理 ===' AS info;
SELECT id, manager_id, investor_id, status, start_date 
FROM profit_sharing 
WHERE manager_id = 1004;

-- 2. 查看transfers表中1001和1004之间的所有记录
SELECT '=== transfers: 1001和1004之间 ===' AS info;
SELECT id, from_user_id, to_user_id, transfer_type, amount, shares, confirmed, transfer_date
FROM transfers 
WHERE (from_user_id = 1001 AND to_user_id = 1004)
   OR (from_user_id = 1004 AND to_user_id = 1001)
ORDER BY id DESC
LIMIT 20;

-- 3. 统计：两种查询方向各有多少条记录
SELECT '=== 统计对比 ===' AS info;
SELECT 
    'from=1001, to=1004, confirmed=1' AS query_direction,
    COUNT(*) as record_count
FROM transfers 
WHERE from_user_id = 1001 
  AND to_user_id = 1004 
  AND confirmed = 1

UNION ALL

SELECT 
    'from=1004, to=1001, confirmed=1' AS query_direction,
    COUNT(*) as record_count
FROM transfers 
WHERE from_user_id = 1004 
  AND to_user_id = 1001 
  AND confirmed = 1;

-- 4. 如果有记录，显示详细信息
SELECT '=== 如果from=1001,to=1004有记录，显示详情 ===' AS info;
SELECT id, from_user_id, to_user_id, transfer_type, amount, shares, transfer_date
FROM transfers 
WHERE from_user_id = 1001 
  AND to_user_id = 1004 
  AND confirmed = 1
ORDER BY transfer_date ASC;
