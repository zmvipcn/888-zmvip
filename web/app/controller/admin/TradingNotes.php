<?php

namespace app\controller\admin;

use app\BaseController;
use app\middleware\AdminAuth;
use think\facade\Db;
use think\facade\Session;
use think\facade\View;

class TradingNotes extends BaseController
{
    protected $middleware = [AdminAuth::class];

    private function ensureTables()
    {
        Db::execute("CREATE TABLE IF NOT EXISTS `trading_notes` (
            `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `user_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
            `stock_code` varchar(20) DEFAULT '' COMMENT '股票代码',
            `stock_name` varchar(50) DEFAULT '' COMMENT '股票名称',
            `title` varchar(200) NOT NULL DEFAULT '' COMMENT '笔记标题',
            `content` text COMMENT '笔记内容',
            `tags` varchar(500) DEFAULT '' COMMENT '标签，逗号分隔',
            `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=发布 0=草稿',
            `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
            `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_user_id` (`user_id`),
            KEY `idx_status` (`status`),
            KEY `idx_stock_code` (`stock_code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='炒股笔记表'");

        Db::execute("CREATE TABLE IF NOT EXISTS `user_tags` (
            `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `user_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
            `name` varchar(30) NOT NULL DEFAULT '' COMMENT '标签名称',
            `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_user_tag` (`user_id`,`name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户个人标签表'");
    }

    public function index()
    {
        $this->ensureTables();

        $keyword = $this->request->get('keyword', '');
        $filterStatus = $this->request->get('status', '');
        $filterUser = $this->request->get('user_id', '');

        $query = Db::table('trading_notes');

        if (!empty($keyword)) {
            $query->where(function($q) use ($keyword) {
                $q->whereLike('title', "%{$keyword}%")
                  ->whereOr()->whereLike('content', "%{$keyword}%")
                  ->whereOr()->whereLike('stock_code', "%{$keyword}%")
                  ->whereOr()->whereLike('stock_name', "%{$keyword}%");
            });
        }
        if ($filterStatus !== '') {
            $query->where('status', intval($filterStatus));
        }
        if (!empty($filterUser)) {
            $query->where('user_id', intval($filterUser));
        }

        $total = $query->count();
        $list = $query->order('id', 'desc')
            ->paginate([
                'list_rows' => 20,
                'page' => $this->request->get('page', 1),
            ]);

        $users = Db::table('trading_notes')->group('user_id')->column('user_id');
        $userInfo = [];
        foreach ($users as $uid) {
            $u = Db::table('users')->where('id', $uid)->find();
            if ($u) {
                $userInfo[$uid] = $u['nickname'] ?? $u['username'] ?? "用户{$uid}";
            }
        }

        $currentUser = getCurrentUser();
        View::assign([
            'pageTitle' => '炒股笔记管理',
            'currentUser' => $currentUser,
            'list' => $list,
            'total' => $total,
            'keyword' => $keyword,
            'filterStatus' => $filterStatus,
            'filterUser' => $filterUser,
            'users' => $users,
            'userInfo' => $userInfo,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token')
        ]);

        return View::fetch('trading_notes/index');
    }
}
