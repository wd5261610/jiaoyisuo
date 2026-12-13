<?php
/**
 * 合伙人管理
 * 等级配置：直推/团队/业绩门槛，自购与三级返佣，团队奖、平级奖、分红
 */
class PartnerAction extends CommonAction {

    /** 合伙人等级列表 */
    public function index() {
        $list = M('partner_level')->order('sort asc,id asc')->select();
        $this->assign('list', $list);
        $this->display();
    }

    /** 新增/编辑等级表单 */
    public function levelForm() {
        $id = intval($_GET['id']);
        if ($id) {
            $vo = M('partner_level')->where(array('id' => $id))->find();
            if (!$vo) {
                $this->error('记录不存在');
            }
            $this->assign('vo', $vo);
        }
        $this->display();
    }

    /** 保存等级（新增或更新） */
    public function saveLevel() {
        $id = intval($_POST['id']);
        $data = array(
            'name'           => trim($_POST['name']),
            'min_direct'     => intval($_POST['min_direct']),
            'min_team'       => intval($_POST['min_team']),
            'min_team_perf'  => floatval($_POST['min_team_perf']),
            'min_self_perf'  => floatval($_POST['min_self_perf']),
            'self_rate'      => floatval($_POST['self_rate']),
            'first_rate'     => floatval($_POST['first_rate']),
            'second_rate'    => floatval($_POST['second_rate']),
            'third_rate'     => floatval($_POST['third_rate']),
            'team_rate'      => floatval($_POST['team_rate']),
            'equal_rate'     => floatval($_POST['equal_rate']),
            'dividend_rate'  => floatval($_POST['dividend_rate']),
            'upgrade_type'   => intval($_POST['upgrade_type']),
            'status'         => intval($_POST['status']),
            'sort'           => intval($_POST['sort']),
            'remark'         => trim($_POST['remark']),
        );
        if ($data['name'] === '') {
            $this->error('等级名称不能为空');
        }
        $model = M('partner_level');
        if ($id) {
            $model->where(array('id' => $id))->save($data);
            write_log(session('adminusername'), 'admin', '编辑合伙人等级#' . $id);
            $this->success('保存成功', U(GROUP_NAME . '/Partner/index'));
        } else {
            $model->add($data);
            write_log(session('adminusername'), 'admin', '新增合伙人等级');
            $this->success('添加成功', U(GROUP_NAME . '/Partner/index'));
        }
    }

    /** 删除等级 */
    public function delLevel() {
        $id = intval($_GET['id']);
        if (M('partner_user')->where(array('level_id' => $id, 'status' => 1))->count() > 0) {
            $this->error('该等级下还有合伙人，不能删除');
        }
        M('partner_level')->where(array('id' => $id))->delete();
        write_log(session('adminusername'), 'admin', '删除合伙人等级#' . $id);
        $this->success('删除成功');
    }

    /** 合伙人成员列表 */
    public function members() {
        $kw = trim($_GET['kw']);
        $st = isset($_GET['st']) ? $_GET['st'] : '-1';
        $map = array();
        if ($kw !== '') {
            $map['username'] = array('like', '%' . $kw . '%');
        }
        if ($st !== '-1' && $st !== '') {
            $map['status'] = intval($st);
        }
        import('ORG.Util.Page');
        $count = M('partner_user')->where($map)->count();
        $p = new Page($count, 20);
        $list = M('partner_user')->where($map)->order('id desc')
            ->limit($p->firstRow . ',' . $p->listRows)->select();

        $levelMap = array();
        foreach (M('partner_level')->order('sort asc')->select() as $v) {
            $levelMap[$v['id']] = $v['name'];
        }
        foreach ($list as $k => $v) {
            $list[$k]['level_name']  = isset($levelMap[$v['level_id']]) ? $levelMap[$v['level_id']] : '未分配';
            $list[$k]['apply_date']  = $v['apply_time'] ? date('Y-m-d H:i', $v['apply_time']) : '-';
            $list[$k]['audit_date']  = $v['audit_time'] ? date('Y-m-d H:i', $v['audit_time']) : '-';
        }
        $this->assign('list', $list);
        $this->assign('levels', M('partner_level')->order('sort asc')->select());
        $this->assign('page', $p->show());
        $this->assign('kw', $kw);
        $this->assign('st', $st);
        $this->display();
    }

    /** 审核：st=1 通过，st=2 拒绝 */
    public function audit() {
        $id = intval($_GET['id']);
        $st = intval($_GET['st']);
        if (!in_array($st, array(1, 2))) {
            $this->error('参数错误');
        }
        M('partner_user')->where(array('id' => $id))->save(array(
            'status'     => $st,
            'audit_time' => time(),
            'auditor'    => session('adminusername'),
        ));
        write_log(session('adminusername'), 'admin', '合伙人审核#' . $id . ' => ' . ($st == 1 ? '通过' : '拒绝'));
        $this->success($st == 1 ? '已通过审核' : '已拒绝');
    }

    /** 调整等级 */
    public function setLevel() {
        $id = intval($_POST['id']);
        $level_id = intval($_POST['level_id']);
        if (!$id || !$level_id) {
            $this->error('参数错误');
        }
        M('partner_user')->where(array('id' => $id))->save(array('level_id' => $level_id));
        write_log(session('adminusername'), 'admin', '调整合伙人#' . $id . ' 等级为' . $level_id);
        $this->success('等级已调整');
    }

    /** 移除合伙人 */
    public function delMember() {
        $id = intval($_GET['id']);
        M('partner_user')->where(array('id' => $id))->delete();
        write_log(session('adminusername'), 'admin', '移除合伙人#' . $id);
        $this->success('已移除');
    }

    /** 手动添加合伙人 */
    public function addMember() {
        $this->assign('levels', M('partner_level')->order('sort asc')->select());
        $this->display();
    }

    public function addMemberHandle() {
        $username = trim($_POST['username']);
        $level_id = intval($_POST['level_id']);
        if ($username === '') {
            $this->error('请填写会员账号');
        }
        $m = M('member')->where(array('username' => $username))->find();
        if (!$m) {
            $this->error('会员不存在：' . $username);
        }
        if (M('partner_user')->where(array('uid' => $m['id']))->find()) {
            $this->error('该会员已是合伙人');
        }
        M('partner_user')->add(array(
            'uid'        => $m['id'],
            'username'   => $username,
            'level_id'   => $level_id,
            'status'     => 1,
            'apply_time' => time(),
            'audit_time' => time(),
            'auditor'    => session('adminusername'),
        ));
        write_log(session('adminusername'), 'admin', '新增合伙人' . $username);
        $this->success('添加成功', U(GROUP_NAME . '/Partner/members'));
    }
}
?>
