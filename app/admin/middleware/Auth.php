<?php
namespace app\admin\middleware;

use think\facade\Session;

/**
 * 后台登录校验：与旧站共用 session（adminusername / superadmin）
 */
class Auth
{
    public function handle($request, \Closure $next)
    {
        // 登录相关页面不校验
        if (stripos($request->pathinfo(), 'login') === 0) {
            return $next($request);
        }
        $isAdmin = old_session('adminusername') || old_session('superadmin');
        if (!$isAdmin) {
            return redirect('/index.php/admin/login/index');
        }
        return $next($request);
    }
}
