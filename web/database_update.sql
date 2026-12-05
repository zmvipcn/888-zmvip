-- 炒股记录管理系统 - 数据库更新脚本
-- 用于ThinkPHP 8.1.4框架

USE `888_zmvip_cn`;

-- 用户好友关系表
DROP TABLE IF EXISTS `user_friends`;
CREATE TABLE `user_friends` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `friend_id` INT NOT NULL,
  `status` ENUM('pending', 'accepted', 'rejected') DEFAULT 'pending',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_user_friend` (`user_id`, `friend_id`),
  INDEX `idx_user_id` (`user_id`),
  INDEX `idx_friend_id` (`friend_id`),
  INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 个人投资记录表
DROP TABLE IF EXISTS `personal_invest`;
CREATE TABLE `personal_invest` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `invest_date` DATE NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL,
  `invest_type` ENUM('deposit', 'withdraw') NOT NULL,
  `notes` VARCHAR(255) DEFAULT '',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_user_id` (`user_id`),
  INDEX `idx_invest_date` (`invest_date`),
  INDEX `idx_invest_type` (`invest_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 修改分红比例表
DROP TABLE IF EXISTS `profit_sharing`;
CREATE TABLE `profit_sharing` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `investor_id` INT NOT NULL,
  `manager_id` INT NOT NULL,
  `share_ratio` DECIMAL(5,2) NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE DEFAULT NULL,
  `status` ENUM('pending', 'active', 'inactive') DEFAULT 'active',
  `notes` VARCHAR(255) DEFAULT '',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_investor` (`investor_id`),
  INDEX `idx_manager` (`manager_id`),
  INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 创建用户持仓汇总视图
DROP VIEW IF EXISTS `v_user_stock_summary`;
CREATE VIEW `v_user_stock_summary` AS
SELECT 
    us.id,
    us.user_id,
    us.stock_code,
    us.stock_name,
    us.total_shares,
    us.avg_cost,
    us.total_cost,
    us.is_watchlist,
    COALESCE(s.current_price, 0) AS current_price,
    COALESCE(s.change_percent, 0) AS change_percent,
    COALESCE((s.current_price - us.avg_cost) * us.total_shares, 0) AS profit,
    COALESCE(((s.current_price - us.avg_cost) / IF(us.avg_cost > 0, us.avg_cost, 1) * 100), 0) AS profit_rate,
    COALESCE(s.current_price * us.total_shares, 0) AS market_value,
    us.updated_at
FROM user_stocks us
LEFT JOIN stocks s ON us.stock_code = s.stock_code;

-- 创建用户资产汇总视图
DROP VIEW IF EXISTS `v_user_asset_summary`;
CREATE VIEW `v_user_asset_summary` AS
SELECT 
    u.id AS user_id,
    u.username,
    u.real_name,
    COALESCE(da.total_asset, 0) AS total_asset,
    COALESCE(nv.net_value, 1) AS net_value,
    COALESCE(da.daily_profit, 0) AS daily_profit,
    COALESCE(da.daily_rate, 0) AS daily_rate,
    COALESCE(da.weekly_profit, 0) AS weekly_profit,
    COALESCE(da.monthly_profit, 0) AS monthly_profit,
    da.asset_date
FROM users u
LEFT JOIN daily_assets da ON u.id = da.user_id 
    AND da.asset_date = (SELECT MAX(asset_date) FROM daily_assets WHERE user_id = u.id)
LEFT JOIN net_values nv ON u.id = nv.user_id
    AND nv.value_date = (SELECT MAX(value_date) FROM net_values WHERE user_id = u.id)
WHERE u.status = 1;
