<?php

namespace app\controller\admin;

use app\BaseController;
use app\middleware\AdminAuth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;

class Help extends BaseController
{
    protected $middleware = [AdminAuth::class];

    private function ensureTables()
    {
        try {
            Db::execute("CREATE TABLE IF NOT EXISTS `help_categories` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `name` varchar(50) NOT NULL DEFAULT '',
                `sort_order` int(11) NOT NULL DEFAULT 0,
                `status` tinyint(1) NOT NULL DEFAULT 1,
                `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (\Exception $e) {}

        try {
            Db::execute("CREATE TABLE IF NOT EXISTS `help_docs` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `category_id` int(11) unsigned NOT NULL DEFAULT 0,
                `title` varchar(200) NOT NULL DEFAULT '',
                `content` text,
                `sort_order` int(11) NOT NULL DEFAULT 0,
                `status` tinyint(1) NOT NULL DEFAULT 1,
                `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_category_id` (`category_id`),
                KEY `idx_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (\Exception $e) {}
    }

    public function index()
    {
        $this->ensureTables();
        $currentUser = getCurrentUser();
        $pageTitle = '用户帮助';
        $action = $this->request->post('action');
        $success = Session::pull('success', '');
        $error = Session::pull('error', '');

        if ($this->request->isPost()) {
            if ($action === 'add_category') {
                $name = sanitizeInput($this->request->post('name', ''));
                if (!empty($name)) {
                    Db::table('help_categories')->insert([
                        'name' => $name, 'sort_order' => 0, 'status' => 1, 'created_at' => date('Y-m-d H:i:s')
                    ]);
                    logOperation('admin_add_help_category', 'help_categories', "添加帮助分类: {$name}");
                    $success = '分类添加成功！';
                } else { $error = '分类名称不能为空'; }
            } elseif ($action === 'delete_category') {
                $id = intval($this->request->post('id', 0));
                if ($id > 0) {
                    Db::table('help_categories')->where('id', $id)->delete();
                    Db::table('help_docs')->where('category_id', $id)->delete();
                    logOperation('admin_delete_help_category', 'help_categories', "删除分类 ID:{$id}");
                    $success = '分类删除成功！';
                }
            } elseif ($action === 'edit_category') {
                $id = intval($this->request->post('id', 0));
                $name = sanitizeInput($this->request->post('name', ''));
                if ($id > 0 && !empty($name)) {
                    Db::table('help_categories')->where('id', $id)->update(['name' => $name]);
                    logOperation('admin_edit_help_category', 'help_categories', "编辑帮助分类 ID:{$id} => {$name}");
                    $success = '分类修改成功！';
                } else { $error = '分类名称不能为空'; }
            } elseif ($action === 'add_doc') {
                $categoryId = intval($this->request->post('category_id', 0));
                $title = sanitizeInput($this->request->post('title', ''));
                $content = sanitizeInput($this->request->post('content', ''));
                if (!empty($title)) {
                    Db::table('help_docs')->insert([
                        'category_id' => $categoryId, 'title' => $title, 'content' => $content,
                        'sort_order' => 0, 'status' => 1, 'created_at' => date('Y-m-d H:i:s')
                    ]);
                    logOperation('admin_add_help_doc', 'help_docs', "添加帮助文档: {$title}");
                    $success = '帮助文档添加成功！';
                } else { $error = '标题不能为空'; }
            } elseif ($action === 'delete_doc') {
                $id = intval($this->request->post('id', 0));
                if ($id > 0) {
                    Db::table('help_docs')->where('id', $id)->delete();
                    logOperation('admin_delete_help_doc', 'help_docs', "删除帮助文档 ID:{$id}");
                    $success = '帮助文档删除成功！';
                }
            } elseif ($action === 'edit_doc') {
                $id = intval($this->request->post('id', 0));
                $categoryId = intval($this->request->post('category_id', 0));
                $title = sanitizeInput($this->request->post('title', ''));
                $content = sanitizeInput($this->request->post('content', ''));
                if ($id > 0 && !empty($title)) {
                    Db::table('help_docs')->where('id', $id)->update([
                        'category_id' => $categoryId, 'title' => $title, 'content' => $content
                    ]);
                    logOperation('admin_edit_help_doc', 'help_docs', "编辑帮助文档 ID:{$id} => {$title}");
                    $success = '文档修改成功！';
                } else { $error = '标题不能为空'; }
            } elseif ($action === 'move_doc') {
                $id = intval($this->request->post('id', 0));
                $direction = $this->request->post('direction', '');
                if ($id > 0 && in_array($direction, ['up', 'down'])) {
                    $doc = Db::table('help_docs')->where('id', $id)->find();
                    if ($doc) {
                        $currentSort = intval($doc['sort_order']);
                        $categoryId = intval($doc['category_id']);
                        if ($direction === 'up') {
                            $target = Db::table('help_docs')
                                ->where('category_id', $categoryId)
                                ->where('sort_order', '<', $currentSort)
                                ->order('sort_order', 'desc')
                                ->find();
                            if ($target) {
                                Db::table('help_docs')->where('id', $doc['id'])->update(['sort_order' => $target['sort_order']]);
                                Db::table('help_docs')->where('id', $target['id'])->update(['sort_order' => $currentSort]);
                            }
                        } else {
                            $target = Db::table('help_docs')
                                ->where('category_id', $categoryId)
                                ->where('sort_order', '>', $currentSort)
                                ->order('sort_order', 'asc')
                                ->find();
                            if ($target) {
                                Db::table('help_docs')->where('id', $doc['id'])->update(['sort_order' => $target['sort_order']]);
                                Db::table('help_docs')->where('id', $target['id'])->update(['sort_order' => $currentSort]);
                            }
                        }
                        logOperation('admin_move_help_doc', 'help_docs', "移动帮助文档 ID:{$id} 方向:{$direction}");
                        $success = '排序调整成功！';
                    }
                }
            }
            if (!empty($success)) return redirect('/admin/help')->with(['success' => $success]);
        }

        $editTarget = $this->request->get('edit_target', '');
        $editId = intval($this->request->get('edit_id', 0));
        $editData = null;
        if (!empty($editTarget) && $editId > 0) {
            if ($editTarget === 'category') {
                $editData = Db::table('help_categories')->where('id', $editId)->find();
            } elseif ($editTarget === 'doc') {
                $editData = Db::table('help_docs')->where('id', $editId)->find();
            }
        }

        $categories = Db::table('help_categories')->order('sort_order', 'asc')->order('id', 'asc')->select()->toArray();
        $docs = Db::table('help_docs')
            ->alias('d')
            ->leftJoin('help_categories c', 'd.category_id = c.id')
            ->field('d.*, c.name as category_name')
            ->order('d.sort_order', 'asc')
            ->order('d.id', 'desc')
            ->select()
            ->toArray();

        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'editTarget' => $editTarget,
            'editId' => $editId,
            'editData' => $editData,
            'categories' => $categories,
            'docs' => $docs,
            'success' => $success,
            'error' => $error
        ]);

        return View::fetch('help/index');
    }
}
