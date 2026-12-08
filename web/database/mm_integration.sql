-- mm 用户中心集成：本地用户与 mm 用户按 UID 一一映射
ALTER TABLE `users`
    ADD COLUMN `mm_uid` int unsigned DEFAULT NULL COMMENT 'mm 用户中心 UID' AFTER `id`,
    ADD COLUMN `bio` varchar(500) DEFAULT '' COMMENT 'mm 个性签名' AFTER `signature`,
    ADD UNIQUE KEY `uk_mm_uid` (`mm_uid`);

-- 本地历史消息缓存 mm 消息 ID，用于去重
ALTER TABLE `chat_messages`
    ADD COLUMN `mm_message_id` bigint unsigned DEFAULT NULL COMMENT 'mm 消息ID' AFTER `id`,
    ADD KEY `idx_mm_message_id` (`mm_message_id`);

-- 现有 1000-1014 与 mm UID 完全对应
UPDATE `users` SET `mm_uid` = `id` WHERE `mm_uid` IS NULL AND `id` BETWEEN 1000 AND 1014;
-- 反馈迁移标记
ALTER TABLE `feedback`
    ADD COLUMN `mm_feedback_id` bigint unsigned DEFAULT NULL COMMENT 'mm 反馈ID' AFTER `id`,
    ADD KEY `idx_mm_feedback_id` (`mm_feedback_id`);
