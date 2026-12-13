<?php
namespace app\index\middleware;

/**
 * 前台登录校验：与旧站共用 session（mid / username）
 */
class Auth
{
    public function handle($request, \Closure $next)
    {
        if (!old_session('mid')) {
            return redirect('/index.php/index/auth/index');
        }
        return $next($request);
    }
}
