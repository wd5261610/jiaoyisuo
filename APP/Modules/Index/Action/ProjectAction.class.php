<?php
/**
 * 前台项目帮扶
 */
class ProjectAction extends CommonAction {

    /** 项目列表 */
    public function index() {
        $cate = trim($_GET['cate']);
        $map = array('status' => array('in', '1,2'));
        if ($cate !== '') {
            $map['cate'] = $cate;
        }
        $list = M('project')->where($map)->order('sort asc,id desc')->select();
        foreach ($list as $k => $v) {
            $list[$k]['percent'] = $v['target_amount'] > 0
                ? min(100, round($v['raised_amount'] / $v['target_amount'] * 100, 1)) : 0;
            $list[$k]['remain'] = $v['target_amount'] > 0
                ? max(0, $v['target_amount'] - $v['raised_amount']) : 0;
            $list[$k]['status_text'] = $v['status'] == 1 ? '进行中' : '已结束';
        }
        $cates = array();
        foreach (M('project')->where(array('status' => array('in', '1,2')))->select() as $v) {
            if ($v['cate'] !== '' && !in_array($v['cate'], $cates)) {
                $cates[] = $v['cate'];
            }
        }

        $uid = intval($_SESSION['mid']);
        $myAmount = M('project_support')->where(array('uid' => $uid))->sum('amount');
        $myCount  = M('project_support')->where(array('uid' => $uid))->count();

        $this->assign('list', $list);
        $this->assign('cates', $cates);
        $this->assign('cate', $cate);
        $this->assign('myAmount', $myAmount ? $myAmount : 0);
        $this->assign('myCount', $myCount);
        $this->display();
    }

    /** 项目详情 */
    public function detail() {
        $id = intval($_GET['id']);
        $project = M('project')->where(array('id' => $id))->find();
        if (!$project) {
            $this->error('项目不存在');
        }
        $project['percent'] = $project['target_amount'] > 0
            ? min(100, round($project['raised_amount'] / $project['target_amount'] * 100, 1)) : 0;
        $project['remain'] = $project['target_amount'] > 0
            ? max(0, $project['target_amount'] - $project['raised_amount']) : 0;
        $now = time();
        $project['can_join'] = ($project['status'] == 1)
            && ($project['start_time'] == 0 || $now >= $project['start_time'])
            && ($project['end_time'] == 0 || $now <= $project['end_time'])
            && ($project['target_amount'] <= 0 || $project['raised_amount'] < $project['target_amount']);
        $project['days_left'] = $project['end_time'] > 0
            ? max(0, ceil(($project['end_time'] - $now) / 86400)) : 0;
        //每份每日收益
        $project['unit_daily'] = ($project['settle_type'] == 1 && $project['period_days'] > 0)
            ? round($project['unit_amount'] * $project['return_rate'] / 100 / $project['period_days'], 4) : 0;

        $uid = intval($_SESSION['mid']);
        $myList = M('project_support')->where(array('project_id' => $id, 'uid' => $uid))
            ->order('id desc')->select();

        $this->assign('project', $project);
        $this->assign('myList', $myList);
        $this->display();
    }

    /** 参与帮扶 */
    public function support() {
        if (!IS_POST) {
            $this->error('请求方式错误');
        }
        $id = intval($_POST['id']);
        $shares = intval($_POST['shares']);
        $project = M('project')->where(array('id' => $id))->find();
        if (!$project) {
            $this->error('项目不存在');
        }
        if ($project['status'] != 1) {
            $this->error('该项目当前不可参与');
        }
        if ($project['start_time'] > 0 && time() < $project['start_time']) {
            $this->error('项目尚未开始');
        }
        if ($project['end_time'] > 0 && time() > $project['end_time']) {
            $this->error('项目已结束');
        }
        if ($shares < 1) {
            $this->error('请填写参与份数');
        }
        $unit = floatval($project['unit_amount']);
        if ($unit <= 0) {
            $this->error('项目未设置每份金额');
        }
        $amount = round($unit * $shares, 2);
        if ($project['target_amount'] > 0 && $project['raised_amount'] + $amount > $project['target_amount'] + 0.001) {
            $this->error('超出项目剩余帮扶额度');
        }
        $m = M('member')->where(array('id' => $_SESSION['mid']))->find();
        if (!$m) {
            $this->error('会员不存在');
        }
        if (floatval($m['jinbi']) < $amount) {
            $this->error('余额不足，请先充值');
        }
        $expect = round($amount * floatval($project['return_rate']) / 100, 2);
        $daily = ($project['settle_type'] == 1 && $project['period_days'] > 0)
            ? round($expect / $project['period_days'], 2) : 0;

        M('member')->where(array('id' => $m['id']))->setDec('jinbi', $amount);
        account_log($m['username'], $amount, '参与项目帮扶：' . $project['title'], 0, 0, 1);
        M('project_support')->add(array(
            'project_id'    => $id,
            'uid'           => $m['id'],
            'username'      => $m['username'],
            'shares'        => $shares,
            'amount'        => $amount,
            'expect_return' => $expect,
            'return_rate'   => $project['return_rate'],
            'daily_amount'  => $daily,
            'paid_days'     => 0,
            'paid_return'   => 0,
            'last_pay_date' => time(),
            'status'        => 0,
            'addtime'       => time(),
            'settle_time'   => 0,
        ));
        M('project')->where(array('id' => $id))->setInc('raised_amount', $amount);

        $this->success('帮扶成功，可在「我的帮扶」查看', U('Index/Project/my'));
    }

    /** 我的帮扶 */
    public function my() {
        $uid = intval($_SESSION['mid']);
        $list = M('project_support')->where(array('uid' => $uid))->order('id desc')->select();
        $titles = array();
        foreach (M('project')->select() as $v) {
            $titles[$v['id']] = $v['title'];
        }
        $totalAmount = 0;
        $totalReturn = 0;
        $paidReturn = 0;
        foreach ($list as $k => $v) {
            $list[$k]['project_title'] = isset($titles[$v['project_id']]) ? $titles[$v['project_id']] : '项目已删除';
            $list[$k]['total_return'] = $v['amount'] + $v['expect_return'];
            $totalAmount += $v['amount'];
            $totalReturn += $v['expect_return'];
            $paidReturn += $v['paid_return'];
        }
        $this->assign('list', $list);
        $this->assign('totalAmount', $totalAmount);
        $this->assign('totalReturn', $totalReturn);
        $this->assign('paidReturn', $paidReturn);
        $this->display();
    }

    /** 项目申请页 */
    public function apply() {
        $uid = intval($_SESSION['mid']);
        $partner = M('partner_user')->where(array('uid' => $uid))->find();
        $canApply = $partner && intval($partner['status']) == 1;
        $myList = M('project_apply')->where(array('uid' => $uid))->order('id desc')->select();
        foreach ($myList as $k => $v) {
            $myList[$k]['time_text'] = $v['addtime'] ? date('Y-m-d H:i', $v['addtime']) : '-';
        }
        $this->assign('canApply', $canApply);
        $this->assign('myList', $myList);
        $this->display();
    }

    /** 提交项目申请 */
    public function applyHandle() {
        if (!IS_POST) {
            $this->error('请求方式错误');
        }
        $uid = intval($_SESSION['mid']);
        $partner = M('partner_user')->where(array('uid' => $uid))->find();
        if (!$partner || intval($partner['status']) != 1) {
            $this->error('需先开通合伙人后才能提交项目申请');
        }
        if (M('project_apply')->where(array('uid' => $uid, 'status' => 0))->find()) {
            $this->error('您有正在审核中的申请，请等待处理');
        }
        $data = array(
            'uid'           => $uid,
            'username'      => $_SESSION['username'],
            'title'         => trim($_POST['title']),
            'cate'          => trim($_POST['cate']),
            'intro'         => trim($_POST['intro']),
            'content'       => trim($_POST['content']),
            'target_amount' => floatval($_POST['target_amount']),
            'unit_amount'   => floatval($_POST['unit_amount']),
            'return_rate'   => floatval($_POST['return_rate']),
            'period_days'   => intval($_POST['period_days']),
            'contact'       => trim($_POST['contact']),
            'status'        => 0,
            'addtime'       => time(),
        );
        if ($data['title'] === '') {
            $this->error('请填写项目名称');
        }
        if ($data['unit_amount'] <= 0) {
            $this->error('每份金额必须大于0');
        }
        M('project_apply')->add($data);
        $this->success('申请已提交，请等待管理员审核', U('Index/Project/apply'));
    }
}
?>
