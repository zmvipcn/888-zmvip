<?php

namespace app\middleware;

use think\facade\Session;

class Auth
{
    public function handle($request, \Closure $next)
    {
        if (!Session::has('user_id') || empty(Session::get('user_id'))) {
            if ($request->isAjax()) {
                return json([
                    'code' => 401,
                    'message' => '请先登录',
                    'data' => ['redirect' => url('login/index')->build()]
                ]);
            }
            return redirect(url('login/index'));
        }
        
        return $next($request);
    }
}
