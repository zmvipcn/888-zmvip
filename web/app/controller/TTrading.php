<?php

namespace app\controller;

use app\BaseController;
use think\facade\Db;
use think\facade\Session;
use think\facade\View;

class TTrading extends BaseController
{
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
        $userId = $this->getCurrentUserId();
        if (empty($userId)) {
            return redirect('/login')->with('error', '请先登录');
        }

        $currentUser = Db::table('users')->where('id', $userId)->find();

        View::assign([
            'pageTitle' => '做T记录',
            'currentUser' => $currentUser,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token')
        ]);

        return View::fetch('t_trading/index');
    }
}
