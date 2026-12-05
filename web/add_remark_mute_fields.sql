-- 添加 remark 和 mute 字段到 user_friends 表
-- 如果字段已存在，会跳过

ALTER TABLE user_friends 
ADD COLUMN IF NOT EXISTS remark VARCHAR(255) DEFAULT NULL COMMENT '备注' AFTER status;

ALTER TABLE user_friends 
ADD COLUMN IF NOT EXISTS mute TINYINT(1) DEFAULT 0 COMMENT '是否免打扰: 0=否, 1=是' AFTER remark;
