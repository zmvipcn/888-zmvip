-- ============================================================
-- 全面诊断SQL - 包含1002账号的分析
-- 在phpMyAdmin中执行
-- ============================================================

-- ====== 第1部分：1002相关的所有转账记录 ======
SELECT '=== 第1部分：1002账号的所有转账记录 ===' AS 部分;
SELECT 
    id,
    CASE 
        WHEN from_user_id = 1002 AND to_user_id != 1002 THEN '1002→别人(转出)'
        WHEN from_user_id != 1002 AND to_user_id = 1002 THEN '别人→1002(转入)'
        WHEN from_user_id = 1002 AND to_user_id = 1002 THEN '1002→自己'
        ELSE '其他'
    END AS 方向说明,
    from_user_id,
    to_user_id,
    transfer_type,
    amount,
    shares,
    confirmed,
    transfer_date
FROM transfers 
WHERE from_user_id = 1002 OR to_user_id = 1002
ORDER BY id DESC;

-- ====== 第2部分：1002作为投资者的记录（如果1002是某人的投资人）=====
SELECT '=== 第2部分：1002作为投资人的关系 ===' AS 部分;
SELECT * FROM profit_sharing WHERE investor_id = 1002;

-- ====== 第3部分：1002作为基金经理的记录 ======
SELECT '=== 第3部分：1002作为基金经理的关系 ===' AS 部分;
SELECT * FROM profit_sharing WHERE manager_id = 1002;

-- ====== 第4部分：对比1004和1002的数据存储方式 ======
SELECT '=== 第4部分：1004 vs 1002 数据对比 ===' AS 部分;
SELECT 
    '1004相关记录' AS 账号,
    COUNT(*) as 记录数,
    SUM(CASE WHEN from_user_id=1004 AND to_user_id!=1004 THEN 1 ELSE 0 END) as 转出数,
    SUM(CASE WHEN from_user_id!=1004 AND to_user_id=1004 THEN 1 ELSE 0 END) as 转入数
FROM transfers 
WHERE from_user_id=1004 OR to_user_id=1004

UNION ALL

SELECT 
    '1002相关记录',
    COUNT(*),
    SUM(CASE WHEN from_user_id=1002 AND to_user_id!=1002 THEN 1 ELSE 0 END),
    SUM(CASE WHEN from_user_id!=1002 AND to_user_id=1002 THEN 1 ELSE 0 END)
FROM transfers 
WHERE from_user_id=1002 OR to_user_id=1002;

-- ====== 第5部分：所有历史数据的统计模式 ======
SELECT '=== 第5部分：数据存储模式统计 ===' AS 部分;
SELECT 
    CASE 
        WHEN from_user_id < to_user_id THEN '小ID→大ID(可能是买入)'
        WHEN from_user_id > to_user_id THEN '大ID→小ID(可能是赎回)'
        WHEN from_user_id = to_user_id THEN '自己→自己'
    END AS 模式,
    COUNT(*) as 记录数,
    GROUP_CONCAT(DISTINCT transfer_type SEPARATOR ',') as 包含的类型
FROM transfers 
WHERE confirmed = 1
GROUP BY 
    CASE 
        WHEN from_user_id < to_user_id THEN '小ID→大ID'
        WHEN from_user_id > to_user_id THEN '大ID→小ID'
        ELSE '自己→自己'
    END
ORDER BY 记录数 DESC;
