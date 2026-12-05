<?php
require __DIR__ . '/vendor/autoload.php';

$app = new think\App();
$app->initialize();

use think\facade\Db;

echo "创建qr_login_sessions表...\n";

try {
    Db::execute("
        CREATE TABLE IF NOT EXISTS qr_login_sessions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            session_id VARCHAR(64) NOT NULL UNIQUE COMMENT '会话ID',
            user_id INT UNSIGNED NULL COMMENT '用户ID',
            status ENUM('pending', 'confirmed', 'expired') DEFAULT 'pending' COMMENT '状态',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_session_id (session_id),
            INDEX idx_user_id (user_id),
            INDEX idx_status (status),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='二维码登录会话表'
    ");
    echo "qr_login_sessions表创建成功！\n";
} catch (\Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
