<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 个人设置（由旧站 Index:PersonalSet 迁移）
 */
class PersonalSet
{
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    /**
     * 实名认证
     */
    public function myInfo()
    {
        $member   = current_member();
        $editable = in_array((int) $member['checkstatus'], [0, 2], true);

        if (request()->isPost()) {
            if (!$editable) {
                return $this->alert('不可更改!', '/index.php/index/personal_set/myinfo');
            }
            $data = [
                'truename' => trim((string) input('post.truename', '')),
                'shenfen'  => trim((string) input('post.shenfen', '')),
                'idcard'   => trim((string) input('post.idcard', '')),
            ];
            if ($data['truename'] === '') {
                return $this->alert('请填写真实姓名', '/index.php/index/personal_set/myinfo');
            }
            if ($data['shenfen'] === '') {
                return $this->alert('请填写身份证号', '/index.php/index/personal_set/myinfo');
            }
            if ($data['idcard'] === '') {
                return $this->alert('请填写银行卡号', '/index.php/index/personal_set/myinfo');
            }
            if (input('post.alipay_voucher') !== null) {
                $voucher = trim((string) input('post.alipay_voucher', ''));
                if ($voucher === '') {
                    return $this->alert('请上传转账凭证', '/index.php/index/personal_set/myinfo');
                }
                $data['alipay_voucher'] = $voucher;
            }
            $data['level']       = 0;
            $data['checkstatus'] = 0;
            $data['bzjstatus']   = 0;
            Db::name('member')->where('id', $member['id'])->update($data);

            return $this->alert('资料提交成功,请尽快支付！', '/index.php/index/personal_set/myinfo');
        }

        return view('personal_set/myinfo', [
            'memmber'     => $member,
            'checkstatus' => !$editable,
            'country'     => Db::name('country')->order('id desc')->select()->toArray(),
        ]);
    }

    /**
     * 修改登录密码 / 安全码
     */
    public function updatePass()
    {
        if (!request()->isPost()) {
            return view('personal_set/updatepass');
        }
        $member = current_member();
        $oldPassword = (string) input('post.old_password', '');
        if ($oldPassword === '') {
            return json(['result' => 0, 'info' => '原密码不能为空!']);
        }
        $typeid = (int) input('post.typeid', 0);
        if (!in_array($typeid, [1, 2], true)) {
            return json(['result' => 0, 'info' => '参数错误!']);
        }

        if ($typeid === 1) {
            $newpwd  = (string) input('post.newpwd', '');
            $newpwd1 = (string) input('post.newpwd1', '');
            if ($newpwd === '' || $newpwd1 === '') {
                return json(['result' => 0, 'info' => '新登陆密码或确认密码不能为空']);
            }
            if (!preg_match('/^[a-zA-Z\d_]{6,}$/', $newpwd)) {
                return json(['result' => 0, 'info' => '新密码长度不能小于6位!']);
            }
            if ($newpwd !== $newpwd1) {
                return json(['result' => 0, 'info' => '两次密码输入不一样!']);
            }
            if ($member['password'] !== md5($oldPassword)) {
                return json(['result' => 0, 'info' => '原登陆密码错误']);
            }
            Db::name('member')->where('id', $member['id'])->update(['password' => md5($newpwd)]);

            return json(['result' => 1, 'info' => '登陆密码修改成功', 'url' => '/index.php/index/personal_set/updatePass']);
        }

        $oldpwd2 = (string) input('post.oldpwd2', '');
        $newpwd2 = (string) input('post.newpwd2', '');
        if ($oldpwd2 === '' || $newpwd2 === '') {
            return json(['result' => 0, 'info' => '新安全码或确认密码不能为空']);
        }
        if (!preg_match('/^[a-zA-Z\d_]{6,}$/', $oldpwd2)) {
            return json(['result' => 0, 'info' => '新安全码长度不能小于6位!']);
        }
        if ($oldpwd2 !== $newpwd2) {
            return json(['result' => 0, 'info' => '两次输入的安全码不一样!']);
        }
        if ($member['password2'] !== md5($oldPassword)) {
            return json(['result' => 0, 'info' => '原安全码错误']);
        }
        Db::name('member')->where('id', $member['id'])->update(['password2' => md5($oldpwd2)]);

        return json(['result' => 1, 'info' => '安全码修改成功', 'url' => '/index.php/index/personal_set/updatePass']);
    }

    /**
     * 收款码上传（实名认证页）
     */
    public function uploads()
    {
        $file = request()->file('photoimg');
        if (!$file) {
            return json(['result' => 0, 'msg' => '请选择要上传的图片']);
        }
        $ext = strtolower($file->extension());
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
            return json(['result' => 0, 'msg' => '图片格式错误']);
        }
        if ($file->getSize() > 3 * 1024 * 1024) {
            return json(['result' => 0, 'msg' => '图片大小不能超过3M']);
        }
        $dir = app()->getRootPath() . 'public/Public/Uploads/voucher';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $name = time() . rand(100, 999) . '.' . $ext;
        $file->move($dir, $name);

        return json(['result' => 1, 'url' => 'Uploads/voucher/' . $name]);
    }

    /**
     * 个人资料设置页
     */
    public function profile()
    {
        return view('personal_set/profile', ['member' => current_member()]);
    }

    /**
     * 保存昵称 / 手机号 / 头像
     */
    public function saveProfile()
    {
        if (!request()->isPost()) {
            return $this->alert('请求方式错误', '/index.php/index/personal_set/profile');
        }
        $member = current_member();
        $name   = trim((string) input('post.name', ''));
        if ($name === '') {
            return $this->alert('昵称不能为空', '/index.php/index/personal_set/profile');
        }
        if (mb_strlen($name, 'utf-8') > 20) {
            return $this->alert('昵称不能超过20个字', '/index.php/index/personal_set/profile');
        }
        $data = ['uname' => $name];

        $mobile = trim((string) input('post.mobile', ''));
        if (!preg_match('/^1[3-9]\d{9}$/', $mobile)) {
            return $this->alert('请输入正确的手机号', '/index.php/index/personal_set/profile');
        }
        if (Db::name('member')->where('username', $mobile)->where('id', '<>', $member['id'])->find()) {
            return $this->alert('该手机号已被其他账号使用', '/index.php/index/personal_set/profile');
        }
        if ($mobile !== $member['username']) {
            $data['username'] = $mobile;
            $data['mobile']   = $mobile;
        }

        $file = request()->file('avatar');
        if ($file) {
            $ext = strtolower($file->extension());
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
                return $this->alert('头像格式仅支持 jpg/png/gif', '/index.php/index/personal_set/profile');
            }
            if ($file->getSize() > 2 * 1024 * 1024) {
                return $this->alert('头像不能超过 2MB', '/index.php/index/personal_set/profile');
            }
            $dir = app()->getRootPath() . 'public/Public/Avataruploads';
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $avatarName = time() . rand(100, 999) . '.' . $ext;
            $file->move($dir, $avatarName);
            $data['avatar'] = $avatarName;
        }

        Db::name('member')->where('id', $member['id'])->update($data);
        if (isset($data['username'])) {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                session_start();
            }
            $_SESSION['username'] = $data['username'];
            session_write_close();
        }

        return $this->alert('保存成功', '/index.php/index/personal_set/profile');
    }

    /**
     * 保证金支付页
     */
    public function pay()
    {
        return view('personal_set/pay', ['member' => current_member()]);
    }

    private function alert($info, $url)
    {
        $info = addslashes((string) $info);
        $url  = addslashes((string) $url);

        return '<meta charset="utf-8"><script>alert("' . $info . '");location.href="' . $url . '";</script>';
    }
}
