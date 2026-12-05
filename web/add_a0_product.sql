-- 添加A0产品并设置不可禁用

-- 第1步：检查并添加 can_disable 字段
-- ALTER TABLE products ADD COLUMN `can_disable` tinyint(1) NOT NULL DEFAULT 1 COMMENT '是否允许用户禁用:1-允许,0-不允许' AFTER `status`;

-- 第2步：插入或更新A0产品
INSERT INTO products (product_type, name, dividend_method, dividend_ratio, fee_rate, status, can_disable, remark, sort_order, created_at, updated_at) 
SELECT 'A', 'A0', '共享盈亏', 50.00, 0.00, 1, 0, '', 
       (SELECT COALESCE(MAX(sort_order), -1) + 1 FROM products WHERE product_type = 'A'),
       NOW(), NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'A0' AND product_type = 'A');

-- 如果已存在则更新can_disable字段
UPDATE products SET can_disable = 0, updated_at = NOW() WHERE name = 'A0' AND product_type = 'A';

-- 第3步：验证结果
SELECT id, name, product_type, status, can_disable, sort_order 
FROM products 
WHERE name = 'A0' OR (product_type = 'A' ORDER BY sort_order ASC, id ASC);
