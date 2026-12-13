<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台合伙人管理（由旧站 PartnerAction 迁移）
 */
class Partner extends Base
{
    protected $listRows = 20;

    /* ========================= 合伙人等级 ========================= */

    public function index()
    {
        $list = Db::name('partner_level')->order('sort', 'asc')->order('id', 'asc')->select();

        return $this->fetch('partner/index', [
            'title' => '合伙人管理 / 合伙人等级',
            'list'  => $list,
        ]);
    }

    public function levelForm()
    {
        $id = input('get.id', 0, 'intval');
        $vo = [];
        if ($id) {
            $vo = Db::name('partner_level')->where('id', $id)->find();
            if (!$vo) {
                return $this->back('记录不存在');
            }
        }

        return $this->fetch('partner/level_form', [
            'title' => '合伙人管理 / ' . ($vo ? '编辑等级' : '新增等级'),
            'vo'    => $vo,
        ]);
    }

    public function saveLevel()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/partner/index');
        }
        $id   = (int) input('post.id', 0);
        $data = [
            'name'          => input('post.name', '', 'trim'),
            'min_direct'    => (int) input('post.min_direct', 0),
            'min_team'      => (int) input('post.min_team', 0),
            'min_team_perf' => (float) input('post.min_team_perf', 0),
            'min_self_perf' => (float) input('post.min_self_perf', 0),
            'self_rate'     => (float) input('post.self_rate', 0),
            'first_rate'    => (float) input('post.first_rate', 0),
            'second_rate'   => (float) input('post.second_rate', 0),
            'third_rate'    => (float) input('post.third_rate', 0),
            'team_rate'     => (float) input('post.team_rate', 0),
            'equal_rate'    => (float) input('post.equal_rate', 0),
            'dividend_rate' => (float) input('post.dividend_rate', 0),
            'upgrade_type'  => (int) input('post.upgrade_type', 0),
            'status'        => (int) input('post.status', 1),
            'sort'          => (int) input('post.sort', 0),
            'remark'        => input('post.remark', '', 'trim'),
        ];
        if ($data['name'] === '') {
            return $this->back('等级名称不能为空');
        }

        if ($id) {
            Db::name('partner_level')->where('id', $id)->update($data);
            return $this->ok('保存成功', '/index.php/admin/partner/index');
        }
        Db::name('partner_level')->insert($data);
        return $this->ok('添加成功', '/index.php/admin/partner/index');
    }

    public function delLevel()
    {
        $id = input('get.id', 0, 'intval');
        if (!$id || !Db::name('partner_level')->where('id', $id)->find()) {
            return $this->back('记录不存在');
        }
        if (Db::name('partner_user')->where('level_id', $id)->where('status', 1)->count() > 0) {
            return $this->back('该等级下还有合伙人，不能删除');
        }
        Db::name('partner_level')->where('id', $id)->delete();
        return $this->ok('删除成功', '/index.php/admin/partner/index');
    }

    /* ========================= 合伙人成员 ========================= */

    public function members()
    {
        $kw = input('get.kw', '', 'trim');
        $st = input('get.st', '-1', 'trim');

        $query = Db::name('partner_user');
        if ($kw !== '') {
            $query->whereLike('username', '%' . $kw . '%');
        }
        if ($st !== '-1' && $st !== '') {
            $query->where('status', (int) $st);
        }

        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => $this->listRows,
            'query'     => request()->get(),
        ]);

        $levels   = Db::name('partner_level')->order('sort', 'asc')->select();
        $levelMap = [];
        foreach ($levels as $v) {
            $levelMap[$v['id']] = $v['name'];
        }

        $rows = $list->items();
        foreach ($rows as &$v) {
            $v['level_name'] = $levelMap[$v['level_id']] ?? '未分配';
            $v['apply_date'] = $v['apply_time'] ? date('Y-m-d H:i', $v['apply_time']) : '-';
            $v['audit_date'] = $v['audit_time'] ? date('Y-m-d H:i', $v['audit_time']) : '-';
        }
        unset($v);

        return $this->fetch('partner/members', [
            'title'  => '合伙人管理 / 合伙人成员',
            'rows'   => $rows,
            'levels' => $levels,
            'page'   => $list->render(),
            'kw'     => $kw,
            'st'     => $st,
        ]);
    }

    // 审核：st=1 通过，st=2 拒绝
    public function audit()
    {
        $id = input('get.id', 0, 'intval');
        $st = (int) input('get.st', 0);
        if (!in_array($st, [1, 2], true)) {
            return $this->back('参数错误');
        }
        if (!Db::name('partner_user')->where('id', $id)->find()) {
            return $this->back('合伙人记录不存在');
        }
        Db::name('partner_user')->where('id', $id)->update([
            'status'     => $st,
            'audit_time' => time(),
            'auditor'    => $this->adminname,
        ]);
        return $this->ok($st === 1 ? '已通过审核' : '已拒绝', '/index.php/admin/partner/members');
    }

    // 调整等级（Ajax）
    public function setLevel()
    {
        if (!request()->isPost()) {
            return json(['status' => 0, 'info' => '请求方式错误']);
        }
        $id      = (int) input('post.id', 0);
        $levelId = (int) input('post.level_id', 0);
        if (!$id || !$levelId) {
            return json(['status' => 0, 'info' => '参数错误']);
        }
        if (!Db::name('partner_user')->where('id', $id)->find()) {
            return json(['status' => 0, 'info' => '合伙人记录不存在']);
        }
        if (!Db::name('partner_level')->where('id', $levelId)->find()) {
            return json(['status' => 0, 'info' => '合伙人等级不存在']);
        }
        Db::name('partner_user')->where('id', $id)->update(['level_id' => $levelId]);
        return json(['status' => 1, 'info' => '等级已调整']);
    }

    // 移除合伙人
    public function delMember()
    {
        $id = input('get.id', 0, 'intval');
        if (!$id || !Db::name('partner_user')->where('id', $id)->find()) {
            return $this->back('合伙人记录不存在');
        }
        Db::name('partner_user')->where('id', $id)->delete();
        return $this->ok('已移除', '/index.php/admin/partner/members');
    }

    // 手动添加合伙人
    public function addMember()
    {
        return $this->fetch('partner/add_member', [
            'title'  => '合伙人管理 / 手动添加合伙人',
            'levels' => Db::name('partner_level')->order('sort', 'asc')->select(),
        ]);
    }

    public function addMemberHandle()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/partner/members');
        }
        $username = input('post.username', '', 'trim');
        $levelId  = (int) input('post.level_id', 0);
        if ($username === '') {
            return $this->back('请填写会员账号');
        }
        if (!$levelId || !Db::name('partner_level')->where('id', $levelId)->find()) {
            return $this->back('请选择合伙人等级');
        }
        $member = Db::name('member')->where('username', $username)->find();
        if (!$member) {
            return $this->back('会员不存在：' . $username);
        }
        if (Db::name('partner_user')->where('uid', $member['id'])->find()) {
            return $this->back('该会员已是合伙人');
        }

        Db::name('partner_user')->insert([
            'uid'        => $member['id'],
            'username'   => $username,
            'level_id'   => $levelId,
            'status'     => 1,
            'apply_time' => time(),
            'audit_time' => time(),
            'auditor'    => $this->adminname,
        ]);
        return $this->ok('添加成功', '/index.php/admin/partner/members');
    }
}
