<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 合伙人中心（由旧站 Index:Partner 迁移）
 */
class Partner
{
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    public function index()
    {
        $uid    = (int) old_session('mid');
        $member = Db::name('member')->where('id', $uid)->find();
        $my     = Db::name('partner_user')->where('uid', $uid)->find();
        $myLevel = $my ? Db::name('partner_level')->where('id', $my['level_id'])->find() : null;

        $team = Db::name('member')
            ->whereRaw("parentpath like '{$uid}|%' or parentpath like '%|{$uid}|%'")
            ->count();

        return view('partner/index', [
            'member'  => $member,
            'my'      => $my,
            'myLevel' => $myLevel,
            'direct'  => Db::name('member')->where('parent_id', $uid)->count(),
            'team'    => $team,
            'levels'  => Db::name('partner_level')->where('status', 1)->order('sort asc, id asc')->select()->toArray(),
        ]);
    }

    public function apply()
    {
        if (!request()->isPost()) {
            return $this->out(2, '请求方式错误');
        }
        $uid = (int) old_session('mid');
        $my  = Db::name('partner_user')->where('uid', $uid)->find();
        if ($my && (int) $my['status'] !== 2) {
            return $this->out(2, (int) $my['status'] === 1 ? '您已经是合伙人' : '您已提交过合伙人申请');
        }
        $level = Db::name('partner_level')->where('status', 1)->order('sort asc, id asc')->find();
        if (!$level) {
            return $this->out(2, '暂未配置合伙人等级');
        }
        $data = [
            'uid'        => $uid,
            'username'   => (string) old_session('username'),
            'level_id'   => $level['id'],
            'status'     => 0,
            'apply_time' => time(),
            'audit_time' => 0,
            'auditor'    => '',
        ];
        if ($my) {
            Db::name('partner_user')->where('id', $my['id'])->update($data);
        } else {
            Db::name('partner_user')->insert($data);
        }

        return $this->out(1, '申请已提交，请等待管理员审核');
    }

    private function out($status, $msg)
    {
        if (request()->isAjax()) {
            return json(['status' => $status, 'msg' => $msg]);
        }
        $url  = '/index.php/index/partner/index';
        $info = addslashes((string) $msg);

        return '<meta charset="utf-8"><script>alert("' . $info . '");location.href="' . $url . '";</script>';
    }
}
