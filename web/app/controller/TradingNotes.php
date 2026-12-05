<?php

namespace app\controller;

use app\BaseController;
use think\facade\Db;
use think\facade\Session;
use think\facade\View;

class TradingNotes extends BaseController
{
    private function ensureTables()
    {
        Db::execute("CREATE TABLE IF NOT EXISTS `trading_notes` (
            `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `user_id` int(11) unsigned NOT NULL DEFAULT 0,
            `stock_code` varchar(20) DEFAULT '',
            `stock_name` varchar(50) DEFAULT '',
            `title` varchar(200) NOT NULL DEFAULT '',
            `content` text,
            `tags` varchar(500) DEFAULT '',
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
            `user_id` int(11) unsigned NOT NULL DEFAULT 0,
            `name` varchar(30) NOT NULL DEFAULT '',
            `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_user_tag` (`user_id`,`name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户个人标签表'");
    }

    private function getCurrentUserId()
    {
        $userId = Session::get('user_id');
        if (!$userId && Session::get('admin_id')) {
            $userId = Session::get('admin_id');
        }
        return intval($userId);
    }

    public function index()
    {
        $this->ensureTables();
        $userId = $this->getCurrentUserId();

        if (empty($userId)) {
            return redirect('/login')->with('error', '请先登录');
        }

        $currentUser = Db::table('users')->where('id', $userId)->find();

        $action = $this->request->param('action', '');
        if (!empty($action)) {
            switch ($action) {
                case 'getDraftList': return $this->getDraftList();
                case 'deleteNote': return $this->deleteNote();
                case 'addTag': return $this->addTag();
                case 'deleteTag': return $this->deleteTag();
                case 'getMyTags': return $this->getMyTags();
                case 'searchStock': return $this->searchStock();
                case 'add': return $this->add();
                case 'save': return $this->save();
            }
        }

        $keyword = $this->request->get('keyword', '');
        $filterTag = $this->request->get('tag', '');
        $filterStockCode = $this->request->get('stock_code', '');
        $showDrafts = $this->request->get('drafts', 0);

        $query = Db::table('trading_notes')->where('user_id', $userId);

        if ($showDrafts == 1) {
            $query->where('status', 0);
        } else {
            $query->where('status', 1);
        }

        if (!empty($keyword)) {
            $query->where(function($q) use ($keyword) {
                $q->whereLike('title', "%{$keyword}%")
                  ->whereOr()->whereLike('content', "%{$keyword}%")
                  ->whereOr()->whereLike('stock_code', "%{$keyword}%");
            });
        }
        if (!empty($filterTag)) {
            $query->whereLike('tags', "%{$filterTag}%");
        }
        if (!empty($filterStockCode)) {
            $query->where('stock_code', 'like', "%{$filterStockCode}%");
        }

        $total = $query->count();
        $list = $query->order('id', 'desc')
            ->paginate([
                'list_rows' => 15,
                'page' => $this->request->get('page', 1),
            ]);

        $listArray = $list->items();
        foreach ($listArray as &$item) {
            $item['tags_array'] = [];
            $item['tags_html'] = '';
            if (!empty($item['tags'])) {
                $item['tags_array'] = array_filter(explode(',', $item['tags']), function($t) { return trim($t) !== ''; });
                $tagSpans = [];
                foreach ($item['tags_array'] as $tg) {
                    $tagSpans[] = '<span class="badge bg-light text-dark me-1" style="font-size:11px;">' . htmlspecialchars(trim($tg)) . '</span>';
                }
                $item['tags_html'] = implode('', $tagSpans);
            }
            $item['content_preview'] = mb_substr(strip_tags($item['content'] ?? ''), 0, 120);
            $createdAt = $item['created_at'] ?? '';
            $item['created_at_short'] = '';
            if (!empty($createdAt)) {
                $time = strtotime($createdAt);
                if ($time > 0) {
                    $item['created_at_short'] = date('m-d H:i', $time);
                } else {
                    $item['created_at_short'] = substr($createdAt, 5, 11);
                }
            }
        }
        unset($item);

        $isEmpty = $list->isEmpty();
        $pageRender = $list->render();

        $myTags = Db::table('user_tags')
            ->where('user_id', $userId)
            ->order('id', 'asc')
            ->column('name');

        $draftCount = Db::table('trading_notes')
            ->where('user_id', $userId)
            ->where('status', 0)
            ->count();

        View::assign([
            'pageTitle' => '炒股笔记',
            'list' => $list,
            'notes' => $listArray,
            'total' => $total,
            'keyword' => $keyword,
            'filterTag' => $filterTag,
            'filterStockCode' => $filterStockCode,
            'showDrafts' => $showDrafts,
            'myTags' => $myTags,
            'draftCount' => $draftCount,
            'isEmpty' => $isEmpty,
            'pageRender' => $pageRender,
            'currentUser' => $currentUser,
            'csrf_token' => Session::get('csrf_token'),
            'site_name' => SITE_NAME
        ]);

        return View::fetch('trading_notes/index');
    }

    public function add()
    {
        $this->ensureTables();
        $userId = $this->getCurrentUserId();

        if (empty($userId)) {
            return redirect('/login')->with('error', '请先登录');
        }

        $currentUser = Db::table('users')->where('id', $userId)->find();

        $editId = intval($this->request->get('edit_id', 0));
        $isDraftEdit = intval($this->request->get('draft_edit', 0));

        $note = null;
        if ($editId > 0) {
            $note = Db::table('trading_notes')
                ->where('id', $editId)
                ->where('user_id', $userId)
                ->find();
        } elseif ($isDraftEdit > 0) {
            $note = Db::table('trading_notes')
                ->where('id', $isDraftEdit)
                ->where('user_id', $userId)
                ->find();
        }

        $myTags = Db::table('user_tags')
            ->where('user_id', $userId)
            ->order('id', 'asc')
            ->column('name');

        $noteTagsArray = [];
        $noteTagsJson = '[]';
        if ($note && !empty($note['tags'])) {
            $noteTagsArray = array_filter(explode(',', $note['tags']), function($t) { return trim($t) !== ''; });
            $noteTagsJson = json_encode(array_values($noteTagsArray));
        }

        View::assign([
            'pageTitle' => empty($note) ? '添加笔记' : '编辑笔记',
            'note' => $note,
            'myTags' => $myTags,
            'editId' => $editId,
            'isDraftEdit' => $isDraftEdit,
            'noteTagsArray' => $noteTagsArray,
            'noteTagsJson' => $noteTagsJson,
            'currentUser' => $currentUser,
            'csrf_token' => Session::get('csrf_token'),
            'site_name' => SITE_NAME
        ]);

        return View::fetch('trading_notes/add');
    }

    public function save()
    {
        $this->ensureTables();
        $userId = $this->getCurrentUserId();

        if (empty($userId)) {
            return json(['code' => 401, 'message' => '请先登录']);
        }

        $title = trim($this->request->post('title', ''));
        $content = trim($this->request->post('content', ''));
        $stockCode = trim($this->request->post('stock_code', ''));
        $stockName = trim($this->request->post('stock_name', ''));
        $tagsStr = trim($this->request->post('tags', ''));
        $actionType = $this->request->post('action_type', 'publish');
        $editId = intval($this->request->post('edit_id', 0));
        $draftEditId = intval($this->request->post('draft_edit_id', 0));

        if (empty($title)) {
            return json(['code' => 400, 'message' => '请输入标题']);
        }

        if (empty($content)) {
            return json(['code' => 400, 'message' => '请输入笔记内容']);
        }

        $status = ($actionType === 'draft') ? 0 : 1;

        $data = [
            'user_id' => $userId,
            'stock_code' => $stockCode,
            'stock_name' => $stockName,
            'title' => $title,
            'content' => $content,
            'tags' => $tagsStr,
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        $targetId = $editId > 0 ? $editId : ($draftEditId > 0 ? $draftEditId : 0);

        if ($targetId > 0) {
            $exists = Db::table('trading_notes')
                ->where('id', $targetId)
                ->where('user_id', $userId)
                ->find();
            if ($exists) {
                Db::table('trading_notes')->where('id', $targetId)->update($data);
            } else {
                $data['created_at'] = date('Y-m-d H:i:s');
                $targetId = Db::table('trading_notes')->insertGetId($data);
            }
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $targetId = Db::table('trading_notes')->insertGetId($data);
        }

        if (!empty($tagsStr)) {
            $tagArray = array_filter(explode(',', $tagsStr), function($t) { return !empty(trim($t)); });
            foreach ($tagArray as $tag) {
                $tag = trim($tag);
                $exists = Db::table('user_tags')
                    ->where('user_id', $userId)
                    ->where('name', $tag)
                    ->find();
                if (!$exists) {
                    $count = Db::table('user_tags')->where('user_id', $userId)->count();
                    if ($count < 10) {
                        Db::table('user_tags')->insert([
                            'user_id' => $userId,
                            'name' => $tag,
                            'created_at' => date('Y-m-d H:i:s')
                        ]);
                    }
                }
            }
        }

        $msg = $status === 0 ? '已保存到草稿箱' : '笔记发布成功';
        return json(['code' => 200, 'message' => $msg, 'id' => $targetId]);
    }

    public function deleteNote()
    {
        $userId = $this->getCurrentUserId();
        $id = intval($this->request->post('id', 0));

        if (empty($userId)) {
            return json(['code' => 401, 'message' => '请先登录']);
        }
        if ($id <= 0) {
            return json(['code' => 400, 'message' => '无效ID']);
        }

        $note = Db::table('trading_notes')
            ->where('id', $id)
            ->where('user_id', $userId)
            ->find();

        if (!$note) {
            return json(['code' => 404, 'message' => '笔记不存在']);
        }

        Db::table('trading_notes')->delete($id);

        return json(['code' => 200, 'message' => '删除成功']);
    }

    public function getDraftList()
    {
        $userId = $this->getCurrentUserId();

        if (empty($userId)) {
            return json(['code' => 401, 'message' => '请先登录', 'data' => []]);
        }

        $drafts = Db::table('trading_notes')
            ->where('user_id', $userId)
            ->where('status', 0)
            ->order('id', 'desc')
            ->limit(20)
            ->select()
            ->toArray();

        foreach ($drafts as &$d) {
            $d['content_preview'] = mb_substr(strip_tags($d['content']), 0, 80);
            $d['title_display'] = empty($d['title']) ? '(无标题)' : $d['title'];
        }
        unset($d);

        return json(['code' => 200, 'message' => 'ok', 'data' => $drafts]);
    }

    public function searchStock()
    {
        $keyword = trim($this->request->get('keyword', ''));

        if (strlen($keyword) < 2) {
            return json(['code' => 200, 'message' => 'ok', 'data' => []]);
        }

        $results = Db::table('stock_data')
            ->where(function($q) use ($keyword) {
                $q->whereLike('stock_code', "{$keyword}%")
                  ->whereOr()->whereLike('stock_name', "%{$keyword}%");
            })
            ->limit(10)
            ->field('stock_code, stock_name, close_price, change_percent, market')
            ->select()
            ->toArray();

        return json(['code' => 200, 'message' => 'ok', 'data' => $results]);
    }

    public function addTag()
    {
        $userId = $this->getCurrentUserId();
        $tagName = trim($this->request->post('tag_name', ''));

        if (empty($userId)) {
            return json(['code' => 401, 'message' => '请先登录']);
        }
        if (empty($tagName)) {
            return json(['code' => 400, 'message' => '标签名称不能为空']);
        }
        if (mb_strlen($tagName) > 15) {
            return json(['code' => 400, 'message' => '标签名称不能超过15个字符']);
        }

        $count = Db::table('user_tags')->where('user_id', $userId)->count();
        if ($count >= 10) {
            return json(['code' => 400, 'message' => '最多只能创建10个标签']);
        }

        $exists = Db::table('user_tags')
            ->where('user_id', $userId)
            ->where('name', $tagName)
            ->find();

        if ($exists) {
            return json(['code' => 400, 'message' => '该标签已存在']);
        }

        Db::table('user_tags')->insert([
            'user_id' => $userId,
            'name' => $tagName,
            'created_at' => date('Y-m-d H:i:s')
        ]);

        return json(['code' => 200, 'message' => '标签添加成功']);
    }

    public function deleteTag()
    {
        $userId = $this->getCurrentUserId();
        $tagId = intval($this->request->post('tag_id', 0));

        if (empty($userId)) {
            return json(['code' => 401, 'message' => '请先登录']);
        }
        if ($tagId <= 0) {
            return json(['code' => 400, 'message' => '无效ID']);
        }

        Db::table('user_tags')
            ->where('id', $tagId)
            ->where('user_id', $userId)
            ->delete();

        return json(['code' => 200, 'message' => '删除成功']);
    }

    public function getMyTags()
    {
        $userId = $this->getCurrentUserId();

        if (empty($userId)) {
            return json(['code' => 401, 'message' => '请先登录', 'data' => []]);
        }

        $tags = Db::table('user_tags')
            ->where('user_id', $userId)
            ->order('id', 'asc')
            ->field('id, name, created_at')
            ->select()
            ->toArray();

        return json(['code' => 200, 'message' => 'ok', 'data' => $tags, 'total' => count($tags)]);
    }
}
