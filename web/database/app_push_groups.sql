-- APP 推送分组功能
-- users.push_group: 推送分组（test=测试用户, early=尝鲜用户, formal=正式用户），新用户默认正式用户
-- app_versions.push_*: 各分组是否已推送、推送时间

ALTER TABLE `users`
    ADD COLUMN `push_group` ENUM('test','early','formal') NOT NULL DEFAULT 'formal' COMMENT '推送分组' AFTER `role`,
    ADD INDEX `idx_push_group` (`push_group`);

ALTER TABLE `app_versions`
    ADD COLUMN `push_test` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '已推送测试用户' AFTER `status`,
    ADD COLUMN `push_early` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '已推送尝鲜用户' AFTER `push_test`,
    ADD COLUMN `push_formal` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '已推送正式用户' AFTER `push_early`,
    ADD COLUMN `push_test_at` DATETIME NULL COMMENT '推送测试用户时间' AFTER `push_formal`,
    ADD COLUMN `push_early_at` DATETIME NULL COMMENT '推送尝鲜用户时间' AFTER `push_test_at`,
    ADD COLUMN `push_formal_at` DATETIME NULL COMMENT '推送正式用户时间' AFTER `push_early_at`;

-- 历史版本视为已向所有分组推送
UPDATE `app_versions`
SET `push_test` = 1, `push_early` = 1, `push_formal` = 1,
    `push_test_at` = `created_at`, `push_early_at` = `created_at`, `push_formal_at` = `created_at`
WHERE `status` = 1;

-- 当前最新发布版本（2.0.0，id=52）仅自动推送测试用户，尝鲜/正式分组待后台勾选推送
UPDATE `app_versions`
SET `push_early` = 0, `push_formal` = 0,
    `push_early_at` = NULL, `push_formal_at` = NULL
WHERE `id` = 52;