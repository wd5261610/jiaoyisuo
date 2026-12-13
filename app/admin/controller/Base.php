<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台基础控制器：登录校验 + 菜单与公共变量
 */
class Base
{
    // 登录校验
    protected $middleware = [
        \app\admin\middleware\Auth::class,
    ];

    // 管理员账号
    protected $adminname = '';

    public function __construct()
    {
        $this->adminname = (string) old_session('adminusername', 'admin');
    }

    /**
     * 渲染后台页面（统一注入菜单与登录信息）
     */
    protected function fetch($template, array $vars = [])
    {
        $vars['menu']      = require app()->getAppPath() . 'menu.php';
        $vars['adminname'] = $this->adminname;
        $vars['current']   = '/' . strtolower(request()->controller()) . '/' . strtolower(request()->action());
        return view($template, $vars);
    }

    /**
     * 弹窗提示并返回上一页
     */
    protected function back($msg)
    {
        return $this->jsAlert($msg, 'history.go(-1);');
    }

    /**
     * 弹窗提示并跳转
     */
    protected function ok($msg, $url)
    {
        return $this->jsAlert($msg, 'location.href=' . json_encode($url, JSON_UNESCAPED_UNICODE) . ';');
    }

    protected function jsAlert($msg, $after)
    {
        $msg = json_encode((string) $msg, JSON_UNESCAPED_UNICODE);
        return response('<meta charset="utf-8"><script>alert(' . $msg . ');' . $after . '</script>');
    }
}
