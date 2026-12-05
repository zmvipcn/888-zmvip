<?php

namespace app\controller\admin;

use app\BaseController;
use app\middleware\AdminAuth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;

class Products extends BaseController
{
    protected $middleware = [AdminAuth::class];

    private function ensureTables()
    {
        $errors = [];

        try {
            Db::execute("CREATE TABLE IF NOT EXISTS `products` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `product_type` varchar(10) NOT NULL DEFAULT 'A',
                `name` varchar(50) NOT NULL,
                `dividend_method` varchar(20) NOT NULL DEFAULT '分摊盈亏',
                `dividend_ratio` decimal(5,2) DEFAULT 50.00,
                `status` tinyint(1) NOT NULL DEFAULT 1,
                `remark` varchar(255) DEFAULT '',
                `sort_order` int(11) NOT NULL DEFAULT 0,
                `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (\Exception $e) {
            $errors[] = '创建 products 表失败: ' . $e->getMessage();
        }

        try {
            Db::execute("CREATE TABLE IF NOT EXISTS `user_products` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `user_id` int(11) unsigned NOT NULL,
                `product_id` int(11) unsigned NOT NULL,
                `status` tinyint(1) NOT NULL DEFAULT 1,
                `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_user_product` (`user_id`, `product_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (\Exception $e) {
            $errors[] = '创建 user_products 表失败: ' . $e->getMessage();
        }

        return $errors;
    }

    private function seedData()
    {
        try {
            $count = Db::table('products')->count();
            if ($count == 0) {
                // 添加A0产品
                Db::table('products')->insert([
                    'product_type' => 'A', 'name' => 'A0',
                    'dividend_method' => '分摊盈亏', 'dividend_ratio' => 50.00,
                    'status' => 1, 'remark' => '', 'sort_order' => -1
                ]);
                foreach (['AA','AB','AC','AD','AE'] as $p) {
                    Db::table('products')->insert([
                        'product_type' => 'A', 'name' => $p,
                        'dividend_method' => '分摊盈亏', 'dividend_ratio' => 50.00,
                        'status' => 1, 'remark' => '', 'sort_order' => 0
                    ]);
                }
                foreach (['BA','BB','BC','BD','BE'] as $p) {
                    Db::table('products')->insert([
                        'product_type' => 'B', 'name' => $p,
                        'dividend_method' => '手续费', 'dividend_ratio' => 1.00,
                        'status' => 1, 'remark' => '赎回时收取', 'sort_order' => 0
                    ]);
                }
            } else {
                // 如果已经有产品但没有A0，添加A0
                $a0Exists = Db::table('products')->where('name', 'A0')->count() > 0;
                if (!$a0Exists) {
                    Db::table('products')->insert([
                        'product_type' => 'A', 'name' => 'A0',
                        'dividend_method' => '分摊盈亏', 'dividend_ratio' => 50.00,
                        'status' => 1, 'remark' => '', 'sort_order' => -1
                    ]);
                }
            }
            return [];
        } catch (\Exception $e) {
            return ['初始化产品数据失败: ' . $e->getMessage()];
        }
    }

    public function index()
    {
        $pageTitle = '产品管理';
        $currentUser = getCurrentUser();
        $dbErrors = [];
        $action = $this->request->post('action');
        $success = Session::pull('success', '');
        $error = Session::pull('error', '');

        if ($this->request->post('init_db') === '1') {
            $dbErrors = array_merge($this->ensureTables(), $this->seedData());
            if (empty($dbErrors)) {
                $success = '数据库表初始化成功！';
                return redirect('/admin/products')->with(['success' => $success]);
            } else {
                $error = implode('<br>', $dbErrors);
            }
        }

        if ($this->request->isPost() && $action === 'update_product') {
            $id = intval($this->request->post('id', 0));
            $name = sanitizeInput($this->request->post('name', ''));
            $dividendMethod = sanitizeInput($this->request->post('dividend_method', ''));
            $dividendRatio = floatval($this->request->post('dividend_ratio', 50));
            $status = intval($this->request->post('status', 1));
            $remark = sanitizeInput($this->request->post('remark', ''));

            if ($id > 0 && !empty($name)) {
                Db::table('products')
                    ->where('id', $id)
                    ->update([
                        'name' => $name,
                        'dividend_method' => $dividendMethod,
                        'dividend_ratio' => $dividendRatio,
                        'status' => $status,
                        'remark' => $remark,
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                logOperation('admin_update_product', 'products', "修改产品 ID:{$id} 名称:{$name}");
                $success = '产品修改成功！';
                return redirect('/admin/products')->with(['success' => $success]);
            } else {
                $error = '参数错误！';
            }
        }

        // 确保A0产品存在
        try {
            $a0Exists = Db::table('products')->where('name', 'A0')->count() > 0;
            if (!$a0Exists) {
                Db::table('products')->insert([
                    'product_type' => 'A', 'name' => 'A0',
                    'dividend_method' => '分摊盈亏', 'dividend_ratio' => 50.00,
                    'status' => 1, 'remark' => '', 'sort_order' => -1
                ]);
            }
        } catch (\Exception $e) {
            // 忽略错误
        }

        $aProducts = [];
        $bProducts = [];

        try {
            $aProducts = Db::table('products')
                ->where('product_type', 'A')
                ->order('sort_order', 'asc')
                ->order('id', 'asc')
                ->select()
                ->toArray();

            $bProducts = Db::table('products')
                ->where('product_type', 'B')
                ->order('sort_order', 'asc')
                ->order('id', 'asc')
                ->select()
                ->toArray();
        } catch (\Exception $e) {
            if (empty($error)) {
                $error = '查询产品数据失败，请先初始化数据库表。错误信息: ' . $e->getMessage();
            }
        }

        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'aProducts' => $aProducts,
            'bProducts' => $bProducts,
            'success' => $success,
            'error' => $error
        ]);

        return View::fetch('products/index');
    }
}
