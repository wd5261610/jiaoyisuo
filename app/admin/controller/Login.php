<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台登录
 */
class Login
{
    /**
     * 登录页
     */
    public function index()
    {
        if (old_session('id')) {
            return redirect('/index.php/admin/index/index');
        }
        return view('login/index');
    }

    /**
     * 登录处理
     */
    public function check()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/login/index');
        }
        $username = input('post.username', '', 'trim');
        $password = input('post.password', '', 'trim');
        if ($username === '' || $password === '') {
            return $this->fail('请输入账号和密码');
        }

        $user = Db::name('user')->where('username', $username)->find();
        if (!$user || $user['password'] !== md5($password)) {
            return $this->fail('用户名或密码错误');
        }
        if (!empty($user['lock'])) {
            return $this->fail('该账号已被锁定');
        }

        if (PHP_SESSION_ACTIVE !== session_status()) {
            session_start();
        }
        $_SESSION['id']            = $user['id'];
        $_SESSION['adminusername'] = $user['username'];
        $_SESSION['logtime']       = date('Y-m-d H:i:s');
        $_SESSION['loginip']       = request()->ip();
        if ($user['username'] === 'admin') {
            $_SESSION['superadmin'] = true;
        }

        Db::name('user')->where('id', $user['id'])->update([
            'logtime' => time(),
            'loginip' => request()->ip(),
        ]);

        return redirect('/index.php/admin/index/index');
    }

    /**
     * 退出登录
     */
    public function logout()
    {
        if (PHP_SESSION_ACTIVE !== session_status()) {
            session_start();
        }
        $_SESSION = [];
        session_destroy();
        return redirect('/index.php/admin/login/index');
    }

    /**
     * 登录失败提示
     */
    private function fail($msg)
    {
        return view('login/index', ['error' => $msg, 'username' => input('post.username', '', 'trim')]);
    }
}
