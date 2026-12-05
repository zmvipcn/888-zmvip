-- 指数管理表
CREATE TABLE IF NOT EXISTS `stock_indices` (
    `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    `index_date` DATE NOT NULL COMMENT '日期',
    `shanghai_index` DECIMAL(10,2) DEFAULT NULL COMMENT '上证指数',
    `shanghai_change` DECIMAL(6,2) DEFAULT NULL COMMENT '上证涨跌幅(%)',
    `shenzhen_index` DECIMAL(10,2) DEFAULT NULL COMMENT '深证指数',
    `shenzhen_change` DECIMAL(6,2) DEFAULT NULL COMMENT '深证涨跌幅(%)',
    `chinext_index` DECIMAL(10,2) DEFAULT NULL COMMENT '创业板指数',
    `chinext_change` DECIMAL(6,2) DEFAULT NULL COMMENT '创业板涨跌幅(%)',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
    PRIMARY KEY (`id`),
    UNIQUE KEY `idx_date` (`index_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='股票指数表';
