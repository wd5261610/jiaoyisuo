<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 社区/账号（由旧站 Index:Account 迁移）
 */
class Account
{
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    public function myAccount()
    {
        $uid     = (int) old_session('mid');
        $keyword = trim((string) input('username', ''));
        $query   = Db::name('member')->where('parent_id', $uid);
        if ($keyword !== '') {
            $query->where('username', $keyword);
        }
        $pager = $query->order('id desc')->paginate(['list_rows' => 25, 'query' => request()->get()]);
        $list  = $pager->items();
        foreach ($list as &$v) {
            $v['date_text'] = $this->friendDate((int) $v['logintime']);
        }
        unset($v);

        return view('account/myaccount', [
            'list'     => $list,
            'page'     => $pager->render(),
            'userinfo' => Db::name('member')->where('id', $uid)->find(),
        ]);
    }

    public function memberAccount()
    {
        $uid      = (int) old_session('mid');
        $userinfo = Db::name('member')->where('id', $uid)->find();
        $isEdit = (int) $userinfo['level'] >= 2;
        $pUser  = [];
        if (!$isEdit) {
            $pUser = Db::name('member')->where('id', $userinfo['parent_id'])->find() ?: [];
            $pUser = array_merge([
                'president_qq'    => '',
                'president_qqs'   => '',
                'president_wxewm' => '',
                'president_desc'  => '',
            ], $pUser);
        }

        return view('account/memberaccount', [
            'userinfo'  => $userinfo,
            'p_userinfo' => $pUser,
            'is_edit'   => $isEdit ? 1 : 0,
        ]);
    }

    public function post_memberAccount()
    {
        if (!request()->isPost()) {
            return json(['result' => 0, 'msg' => '请求方式错误']);
        }
        $data = [
            'president_qq'   => trim((string) input('post.president_qq', '')),
            'president_qqs'  => trim((string) input('post.president_qqs', '')),
            'president_wxewm' => (string) input('post.president_wxewm', ''),
            'president_desc' => (string) input('post.president_desc', ''),
        ];
        if ($data['president_qq'] === '' || $data['president_qqs'] === ''
            || $data['president_wxewm'] === '' || $data['president_desc'] === '') {
            return json(['result' => 0, 'msg' => '请完善信息后提交']);
        }
        Db::name('member')->where('id', (int) old_session('mid'))->update($data);

        return json(['result' => 1, 'msg' => '工会信息更新成功！']);
    }

    public function tuiguangma()
    {
        $member = current_member();
        if (!$member) {
            return $this->alert('会员不存在', '/index.php/index/index/index');
        }
        $code = (string) $member['share_code'];
        if ($code === '') {
            $code = $this->makeShareCode($member['id']);
        }
        $host     = 'http://' . request()->host();
        $shareUrl = $host . '/index.php/index/sem/regSem?u=' . $code;

        $relative = 'Public/erwei/' . $member['username'] . '_' . $code . '.png';
        $absolute = app()->getRootPath() . 'public/' . $relative;
        if (!is_file($absolute)) {
            $dir = dirname($absolute);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            require_once app()->getRootPath() . 'extend/phpqrcode/phpqrcode.php';
            $qrcode = new \QRcode();
            @$qrcode->png($shareUrl, $absolute, 3, 8, 2);
        }
        $erwei = '';
        if (is_file($absolute)) {
            $erwei = '/' . $relative;
        }

        return view('account/tuiguangma', [
            'share_code' => $code,
            'share_url'  => $shareUrl,
            'erwei'      => $erwei,
            'reg_count'  => Db::name('member')->where('parent_id', $member['id'])->count(),
        ]);
    }

    private function makeShareCode($uid)
    {
        $chars = 'abcdefghijkmnpqrstuvwxyz23456789';
        for ($i = 0; $i < 20; $i++) {
            $code = '';
            $seed = md5($uid . microtime(true) . mt_rand(1000, 9999));
            for ($j = 0; $j < 8; $j++) {
                $code .= $chars[hexdec($seed[$j]) % strlen($chars)];
            }
            if (!Db::name('member')->where('share_code', $code)->value('id')) {
                Db::name('member')->where('id', $uid)->update(['share_code' => $code]);

                return $code;
            }
        }

        return '';
    }

    private function friendDate($time)
    {
        if (!$time) {
            return '未登录';
        }
        $diff = time() - $time;
        if ($diff < 60) {
            return '刚刚';
        }
        if ($diff < 3600) {
            return floor($diff / 60) . '分钟前';
        }
        if ($diff < 86400) {
            return floor($diff / 3600) . '小时前';
        }
        if ($diff < 2592000) {
            return floor($diff / 86400) . '天前';
        }

        return date('Y-m-d', $time);
    }

    private function alert($info, $url)
    {
        $info = addslashes((string) $info);
        $url  = addslashes((string) $url);

        return '<meta charset="utf-8"><script>alert("' . $info . '");location.href="' . $url . '";</script>';
    }
}
