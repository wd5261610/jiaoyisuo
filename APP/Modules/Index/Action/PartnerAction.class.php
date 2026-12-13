<?php
/**
 * 前台合伙人中心
 */
class PartnerAction extends CommonAction {

    /** 合伙人中心首页 */
    public function index() {
        $uid = intval($_SESSION['mid']);
        $m = M('member')->where(array('id' => $uid))->find();

        $my = M('partner_user')->where(array('uid' => $uid))->find();
        $myLevel = null;
        if ($my) {
            $myLevel = M('partner_level')->where(array('id' => $my['level_id']))->find();
        }

        //直推人数
        $direct = M('member')->where(array('parent_id' => $uid))->count();
        //团队人数（按层级路径统计）
        $team = M('member')->where(array('_string' => "parentpath like '{$uid}|%' or parentpath like '%|{$uid}|%'"))->count();

        $levels = M('partner_level')->where(array('status' => 1))->order('sort asc,id asc')->select();

        $this->assign('member', $m);
        $this->assign('my', $my);
        $this->assign('myLevel', $myLevel);
        $this->assign('direct', $direct);
        $this->assign('team', $team);
        $this->assign('levels', $levels);
        $this->display();
    }

    /** 提交合伙人申请 */
    public function apply() {
        if (!IS_POST) {
            $this->_out(2, '请求方式错误');
        }
        $uid = intval($_SESSION['mid']);
        $my = M('partner_user')->where(array('uid' => $uid))->find();
        if ($my && intval($my['status']) != 2) {
            $this->_out(2, intval($my['status']) == 1 ? '您已经是合伙人' : '您已提交过合伙人申请');
        }
        $level = M('partner_level')->where(array('status' => 1))->order('sort asc,id asc')->find();
        if (!$level) {
            $this->_out(2, '暂未配置合伙人等级');
        }
        $data = array(
            'uid'        => $uid,
            'username'   => $_SESSION['username'],
            'level_id'   => $level['id'],
            'status'     => 0,
            'apply_time' => time(),
            'audit_time' => 0,
            'auditor'    => '',
        );
        if ($my) {
            M('partner_user')->where(array('id' => $my['id']))->save($data);
        } else {
            M('partner_user')->add($data);
        }
        $this->_out(1, '申请已提交，请等待管理员审核');
    }

    /** Ajax 返回 JSON，普通表单提交返回提示页 */
    private function _out($status, $msg) {
        if (IS_AJAX) {
            $this->ajaxReturn(array('status' => $status, 'msg' => $msg));
        }
        if ($status == 1) {
            $this->success($msg, U('Index/Partner/index'));
        }
        $this->error($msg, U('Index/Partner/index'));
    }
}
?>
