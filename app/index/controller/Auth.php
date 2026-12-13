<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 前台认证：登录、注册、找回密码（由旧站 Index:Login 迁移）
 * 说明：登录态写入原生 $_SESSION（mid/username/member），与旧站前台共享
 */
class Auth
{
    /* ========================= 登录 ========================= */

    public function index()
    {
        if (request()->isPost()) {
            return $this->doLogin();
        }
        if ((int) old_session('mid') > 0) {
            return redirect('/index.php/index/emoney/shouye');
        }

        return view('auth/index', [
            'rememberusername' => (string) cookie('rememberusername'),
            'rememberpassword' => (string) cookie('rememberpassword'),
        ]);
    }

    public function login()
    {
        return $this->doLogin();
    }

    protected function doLogin()
    {
        if (!request()->isAjax() && !request()->isPost()) {
            return json(['result' => 0, 'info' => '请求方式错误']);
        }
        if ((string) config('pco.MEMBER_LOGIN') === 'off') {
            return json(['result' => 0, 'info' => '系统暂未开放！']);
        }

        $username = trim((string) input('post.username', ''));
        $password = (string) input('post.password', '');
        $verify   = trim((string) input('post.verify', ''));
        if ($username === '' || $password === '') {
            return json(['result' => 0, 'info' => '用户名和密码不能为空！']);
        }
        if ($verify === '') {
            return json(['result' => -1, 'info' => '请输入图形验证码！']);
        }
        if (old_session('verify') !== md5($verify)) {
            return json(['result' => -1, 'info' => '图形验证码错误！']);
        }
        $member = Db::name('member')->where('username', $username)->where('password', md5($password))->find();
        if (!$member) {
            return json(['result' => 0, 'info' => '用户名或密码错误!']);
        }
        if (!$member['status']) {
            return json(['result' => 0, 'info' => '抱歉！您的账户还未激活，请联系推荐人激活!']);
        }
        if ($member['lock']) {
            return json(['result' => 0, 'info' => '您的账号已经被锁定!联系客服']);
        }

        Db::name('member')->where('id', $member['id'])->update([
            'preloginip'      => $member['loginip'],
            'preloginaddress' => '',
            'prelogintime'    => $member['logintime'],
            'logintime'       => time(),
            'loginip'         => request()->ip(),
            'loginaddress'    => '',
        ]);
        Db::name('member')->where('id', $member['id'])->inc('logincount', 1)->update();

        if (PHP_SESSION_ACTIVE !== session_status()) {
            session_start();
        }
        $_SESSION['mid']      = $member['id'];
        $_SESSION['username'] = $member['username'];
        $_SESSION['member']   = 'memberlogin';

        if ((int) input('post.remember', 0) === 1) {
            cookie('rememberusername', $member['username'], ['expire' => 86400 * 30]);
            cookie('rememberpassword', $password, ['expire' => 86400 * 30]);
        } else {
            cookie('rememberusername', null, ['expire' => -86400]);
            cookie('rememberpassword', null, ['expire' => -86400]);
        }

        if ((int) $member['level'] === 0) {
            return json(['result' => 1, 'info' => '登陆成功,完善资料认证通过即送矿机！', 'url' => '/index.php/index/personalset/myinfo']);
        }

        return json(['result' => 1, 'info' => '登陆成功！', 'url' => '/index.php/index/emoney/shouye']);
    }

    public function logout()
    {
        if (PHP_SESSION_ACTIVE !== session_status()) {
            session_start();
        }
        unset($_SESSION['mid'], $_SESSION['username'], $_SESSION['member']);

        return redirect('/index.php/index/auth/index');
    }

    /* ========================= 图形验证码 ========================= */

    public function verify()
    {
        $code = '';
        $pool = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        for ($i = 0; $i < 4; $i++) {
            $code .= $pool[random_int(0, strlen($pool) - 1)];
        }
        if (PHP_SESSION_ACTIVE !== session_status()) {
            session_start();
        }
        $_SESSION['verify'] = md5($code);

        $w = 110;
        $h = 40;
        $img = imagecreatetruecolor($w, $h);
        $bg  = imagecolorallocate($img, 245, 247, 250);
        imagefilledrectangle($img, 0, 0, $w, $h, $bg);

        for ($i = 0; $i < 6; $i++) {
            $c = imagecolorallocate($img, random_int(180, 225), random_int(180, 225), random_int(180, 225));
            imageline($img, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), $c);
        }
        for ($i = 0; $i < 60; $i++) {
            $c = imagecolorallocate($img, random_int(170, 220), random_int(170, 220), random_int(170, 220));
            imagesetpixel($img, random_int(0, $w), random_int(0, $h), $c);
        }
        for ($i = 0; $i < 4; $i++) {
            $c = imagecolorallocate($img, random_int(20, 90), random_int(20, 90), random_int(20, 90));
            imagestring($img, 5, 12 + $i * 24, random_int(8, 16), $code[$i], $c);
        }
        ob_clean();
        header('Content-Type: image/png');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        imagepng($img);
        imagedestroy($img);
        exit;
    }

    /* ========================= 注册 ========================= */

    public function register()
    {
        $u = trim((string) input('get.u', ''));
        if ($u !== '') {
            $member = Db::name('member')->where('share_code', $u)->find();
            if (!$member) {
                $member = Db::name('member')->where('username', $u)->find();
            }
            $u = $member ? $member['username'] : '';
        }

        return view('auth/register', [
            'uid' => $u,
        ]);
    }

    public function registerPost()
    {
        $parentUsername = trim((string) input('post.username', ''));
        if ($parentUsername === '') {
            return json(['result' => 0, 'info' => '推荐人不能为空!']);
        }
        $parentInfo = Db::name('member')->where('username', $parentUsername)->find();
        if (!$parentInfo || (int) $parentInfo['level'] !== 1) {
            return json(['result' => 0, 'info' => '推荐人不存在或未审核!']);
        }

        $mobile = trim((string) input('post.mobile', ''));
        if ($mobile === '') {
            return json(['result' => 0, 'info' => '请填写手机号码!']);
        }
        if (!preg_match('/^1[34578]\d{9}$/', $mobile)) {
            return json(['result' => 0, 'info' => '手机号码格式不正确!']);
        }
        if (Db::name('member')->where('mobile', $mobile)->value('id')) {
            return json(['result' => 0, 'info' => '手机号已存在，请更换！']);
        }

        $zhifubao = trim((string) input('post.zhifubao', ''));
        if ($zhifubao === '') {
            return json(['result' => 0, 'info' => '请填写支付宝账号!']);
        }
        if ($zhifubao !== $mobile) {
            return json(['result' => 0, 'info' => '支付宝账号必须与手机号一致!']);
        }
        $weixin = trim((string) input('post.weixin', ''));
        if ($weixin === '') {
            return json(['result' => 0, 'info' => '请填写微信号!']);
        }

        $code = trim((string) input('post.code', ''));
        if ($code === '') {
            return json(['result' => 0, 'info' => '请输入短信验证码!']);
        }
        if (PHP_SESSION_ACTIVE !== session_status()) {
            session_start();
        }
        $check = sms_code_verify($mobile, $code, session_id());
        if ($check['status'] !== 1) {
            return json(['result' => 0, 'info' => $check['msg']]);
        }

        $password  = (string) input('post.password', '');
        $password1 = (string) input('post.password1', '');
        $password2 = (string) input('post.password2', '');
        $password21 = (string) input('post.password21', '');

        if ($password === '' || $password1 === '') {
            return json(['result' => 0, 'info' => '登陆密码不能为空']);
        }
        if (!preg_match('/^[a-zA-Z\d_]{6,}$/', $password)) {
            return json(['result' => 0, 'info' => '登陆密码不能小于6位!']);
        }
        if ($password !== $password1) {
            return json(['result' => 0, 'info' => '两次输入的登陆密码不相同!']);
        }
        if ($password2 === '' || $password21 === '') {
            return json(['result' => 0, 'info' => '交易密码不能为空']);
        }
        if (!preg_match('/^[a-zA-Z\d_]{6,}$/', $password2)) {
            return json(['result' => 0, 'info' => '交易密码不能小于6位!']);
        }
        if ($password2 !== $password21) {
            return json(['result' => 0, 'info' => '两次输入的交易密码不相同!']);
        }

        $data = [
            'uid'         => 0,
            'parent'      => $parentUsername,
            'parent_id'   => $parentInfo['id'],
            'username'    => $mobile,
            'mobile'      => $mobile,
            'uname'       => $mobile,
            'weixin'      => $weixin,
            'zhifubao'    => $zhifubao,
            'acc_type'    => '主账号',
            'password'    => md5($password),
            'password2'   => md5($password2),
            'parentpath'  => trim($parentInfo['parentpath'] . $parentInfo['id'] . '|'),
            'parentlayer' => (int) $parentInfo['parentlayer'] + 1,
            'regdate'     => time(),
            'status'      => 1,
            'shopstatus'  => 0,
            'online_time' => 0,
            'checkstatus' => 0,
            'level'       => 0,
            'checkdate'   => time(),
            'cardpic'     => '',
            'cardpic1'    => '',
            'guoji'       => '',
            'btcaddress'  => '',
            'post'        => '',
            'address'     => '',
            'idcard'      => '',
            'sktype'      => '',
            'sknumber'    => '',
        ];

        Db::transaction(function () use ($data, $parentInfo) {
            Db::name('member')->insert($data);
            member_place($data['username'], $data['parent']);
            Db::name('member')->where('username', $data['parent'])->inc('parentcount', 1)->update();
            mmtjrennumadd((int) $parentInfo['id']);
        });

        return json(['result' => 1, 'info' => '注册成功！请登录后完善个人资料!']);
    }

    /* ========================= 找回密码 ========================= */

    public function forgot()
    {
        return view('auth/forgot', ['type' => 'login']);
    }

    public function forgotTrade()
    {
        return view('auth/forgot', ['type' => 'trade']);
    }

    public function forgotPost()
    {
        $mobile = trim((string) input('post.mobile', ''));
        if (!preg_match('/^(1)[0-9]{10}$/', $mobile)) {
            return json(['result' => 0, 'info' => '手机号码格式不正确!']);
        }
        $member = Db::name('member')->where('mobile', $mobile)->find();
        if (!$member) {
            return json(['result' => 0, 'info' => '手机号不存在，请确认！']);
        }

        $code = trim((string) input('post.code', ''));
        if ($code === '') {
            return json(['result' => 0, 'info' => '请输入短信验证码!']);
        }
        if (PHP_SESSION_ACTIVE !== session_status()) {
            session_start();
        }
        $check = sms_code_verify($mobile, $code, session_id());
        if ($check['status'] !== 1) {
            return json(['result' => 0, 'info' => $check['msg']]);
        }

        $password  = (string) input('post.password', '');
        $password1 = (string) input('post.password1', '');
        if ($password !== $password1) {
            return json(['result' => 0, 'info' => '密码和确认密码不一致！']);
        }
        if (!preg_match('/^[a-zA-Z\d_]{6,}$/', $password)) {
            return json(['result' => 0, 'info' => '密码不能小于6位!']);
        }

        $field = input('post.type', 'login') === 'trade' ? 'password2' : 'password';
        Db::name('member')->where('id', $member['id'])->update([$field => md5($password)]);

        return json([
            'result' => 1,
            'info'   => $field === 'password2' ? '交易密码重置成功！' : '密码重置成功！',
            'url'    => '/index.php/index/auth/index',
        ]);
    }
}
