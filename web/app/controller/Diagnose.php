<?php
namespace app\controller;

use think\facade\Db;

class Diagnose extends \app\BaseController
{
    protected $middleware = [];

    public function index()
    {
        try {
            // 简单的数据库测试
            $count = Db::table('products')->count();
            
            return json([
                'code' => 0,
                'msg' => '数据库连接正常',
                'data' => [
                    'products_count' => $count,
                    'time' => date('Y-m-d H:i:s')
                ]
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 1,
                'error' => $e->getMessage()
            ]);
        }
    }
}
