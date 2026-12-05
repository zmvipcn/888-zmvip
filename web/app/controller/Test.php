<?php

namespace app\controller;

use app\BaseController;

class Test extends BaseController
{
    protected $middleware = [];

    public function index()
    {
        return json(['message' => '测试页面']);
    }

    public function user()
    {
        $id = $this->request->param('id');
        return json(['message' => '用户详情页面', 'user_id' => $id]);
    }
}
