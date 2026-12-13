<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 推广注册 / 短信验证码（由旧站 Index:Sem 迁移）
 */
class Sem
{
    public function regSem()
    {
        $key    = trim((string) input('get.u', ''));
        $member = null;
        if ($key !== '') {
            if (preg_match('/^[a-z0-9]{6,12}$/i', $key)) {
                $member = Db::name('member')->where('share_code', $key)->find();
            }
            if (!$member) {
                $member = Db::name('member')->where('username', $key)->find();
            }
        }
        if (!$member) {
            return '<meta charset="utf-8"><script>alert("错误的访问请求!");location.href="/index.php/index/auth/register";</script>';
        }

        return redirect('/index.php/index/auth/register?u=' . urlencode($member['username']));
    }

    public function send_sms_reg_code()
    {
        $mobile = trim((string) input('post.mobile', input('get.mobile', '')));
        if (!preg_match('/^1[3-9]\d{9}$/', $mobile)) {
            return json(['status' => -1, 'info' => '手机号码格式有误!']);
        }
        $verify = trim((string) input('post.verify', input('get.verify', '')));
        if ($verify === '') {
            return json(['status' => -1, 'info' => '请输入图形验证码!']);
        }
        if (old_session('verify') !== md5($verify)) {
            return json(['status' => -1, 'info' => '图形验证码错误!']);
        }
        if (Db::name('member')->where('mobile', $mobile)->value('id')) {
            return json(['status' => -1, 'info' => '手机号码已存在!']);
        }

        $send = sms_log($mobile, rand(1000, 9999), $this->sessionId());
        if ((int) $send['status'] !== 1) {
            return json(['status' => -1, 'info' => $send['msg']]);
        }
        $_SESSION['verify'] = null;

        return json(['status' => 1, 'info' => '验证码已发送，请注意查收']);
    }

    public function send_edit_code()
    {
        $mobile = trim((string) input('post.mobile', input('get.mobile', '')));
        if (!preg_match('/^1[3-9]\d{9}$/', $mobile)) {
            return json(['status' => -1, 'info' => '手机号码格式有误!']);
        }
        $send = sms_log($mobile, rand(1000, 9999), $this->sessionId());
        if ((int) $send['status'] !== 1) {
            return json(['status' => -1, 'info' => $send['msg']]);
        }

        return json(['status' => 1, 'info' => '验证码已发送，请注意查收']);
    }

    private function sessionId()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        return session_id();
    }
}
