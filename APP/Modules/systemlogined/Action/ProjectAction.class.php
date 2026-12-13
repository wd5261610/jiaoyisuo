<?php
/**
 * 项目帮扶管理
 */
class ProjectAction extends CommonAction {

    /** 项目列表 */
    public function index() {
        $kw = trim($_GET['kw']);
        $st = isset($_GET['st']) ? $_GET['st'] : '-1';
        $map = array();
        if ($kw !== '') {
            $map['title'] = array('like', '%' . $kw . '%');
        }
        if ($st !== '-1' && $st !== '') {
            $map['status'] = intval($st);
        }
        import('ORG.Util.Page');
        $count = M('project')->where($map)->count();
        $p = new Page($count, 15);
        $list = M('project')->where($map)->order('sort asc,id desc')
            ->limit($p->firstRow . ',' . $p->listRows)->select();
        foreach ($list as $k => $v) {
            $list[$k]['percent'] = $v['target_amount'] > 0
                ? min(100, round($v['raised_amount'] / $v['target_amount'] * 100, 1)) : 0;
            $list[$k]['support_count'] = M('project_support')->where(array('project_id' => $v['id']))->count();
            $list[$k]['time_text'] = ($v['start_time'] ? date('Y-m-d', $v['start_time']) : '不限')
                . ' ~ ' . ($v['end_time'] ? date('Y-m-d', $v['end_time']) : '不限');
        }
        $this->assign('list', $list);
        $this->assign('page', $p->show());
        $this->assign('kw', $kw);
        $this->assign('st', $st);
        $this->display();
    }

    /** 新增/编辑表单 */
    public function form() {
        $id = intval($_GET['id']);
        if ($id) {
            $vo = M('project')->where(array('id' => $id))->find();
            if (!$vo) {
                $this->error('项目不存在');
            }
            $this->assign('vo', $vo);
        }
        $this->display();
    }

    /** 保存项目 */
    public function save() {
        $id = intval($_POST['id']);
        $data = array(
            'title'         => trim($_POST['title']),
            'cate'          => trim($_POST['cate']),
            'intro'         => trim($_POST['intro']),
            'content'       => trim($_POST['content']),
            'target_amount' => floatval($_POST['target_amount']),
            'unit_amount'   => floatval($_POST['unit_amount']),
            'return_rate'   => floatval($_POST['return_rate']),
            'period_days'   => intval($_POST['period_days']),
            'settle_type'   => intval($_POST['settle_type']),
            'start_time'    => $_POST['start_time'] ? strtotime($_POST['start_time']) : 0,
            'end_time'      => $_POST['end_time'] ? strtotime($_POST['end_time']) : 0,
            'status'        => intval($_POST['status']),
            'sort'          => intval($_POST['sort']),
        );
        if ($data['title'] === '') {
            $this->error('项目名称不能为空');
        }
        if ($data['unit_amount'] <= 0) {
            $this->error('每份金额必须大于0');
        }
        if ($data['settle_type'] == 1 && $data['period_days'] <= 0) {
            $this->error('按日收益模式必须填写项目周期（天）');
        }
        if ($data['target_amount'] < 0 || $data['return_rate'] < 0) {
            $this->error('目标金额和收益率不能为负数');
        }
        if ($_FILES['cover']['name']) {
            $data['cover'] = $this->_upload();
        }
        $model = M('project');
        if ($id) {
            $model->where(array('id' => $id))->save($data);
            write_log(session('adminusername'), 'admin', '编辑帮扶项目#' . $id . ' ' . $data['title']);
            $this->success('保存成功', U(GROUP_NAME . '/Project/index'));
        } else {
            $data['addtime'] = time();
            $data['raised_amount'] = 0;
            $model->add($data);
            write_log(session('adminusername'), 'admin', '新增帮扶项目 ' . $data['title']);
            $this->success('添加成功', U(GROUP_NAME . '/Project/index'));
        }
    }

    /** 上架/下架 */
    public function toggle() {
        $id = intval($_GET['id']);
        $vo = M('project')->where(array('id' => $id))->find();
        if (!$vo) {
            $this->error('项目不存在');
        }
        $st = intval($vo['status']) == 1 ? 0 : 1;
        M('project')->where(array('id' => $id))->save(array('status' => $st));
        write_log(session('adminusername'), 'admin', ($st ? '上架' : '下架') . '帮扶项目#' . $id);
        $this->success($st ? '已上架' : '已下架');
    }

    /** 删除项目 */
    public function del() {
        $id = intval($_GET['id']);
        if (M('project_support')->where(array('project_id' => $id))->count() > 0) {
            $this->error('该项目已有帮扶记录，不能删除，请改为下架');
        }
        M('project')->where(array('id' => $id))->delete();
        write_log(session('adminusername'), 'admin', '删除帮扶项目#' . $id);
        $this->success('删除成功');
    }

    /** 帮扶记录 */
    public function supports() {
        $pid = intval($_GET['pid']);
        $kw = trim($_GET['kw']);
        $map = array();
        if ($pid) {
            $map['project_id'] = $pid;
        }
        if ($kw !== '') {
            $map['username'] = array('like', '%' . $kw . '%');
        }
        import('ORG.Util.Page');
        $count = M('project_support')->where($map)->count();
        $p = new Page($count, 20);
        $list = M('project_support')->where($map)->order('id desc')
            ->limit($p->firstRow . ',' . $p->listRows)->select();

        $projects = array();
        foreach (M('project')->order('id desc')->select() as $v) {
            $projects[$v['id']] = $v['title'];
        }
        foreach ($list as $k => $v) {
            $list[$k]['project_title'] = isset($projects[$v['project_id']]) ? $projects[$v['project_id']] : '-';
            $list[$k]['total_return'] = $v['amount'] + $v['expect_return'];
        }
        $this->assign('list', $list);
        $this->assign('projects', M('project')->order('id desc')->select());
        $this->assign('page', $p->show());
        $this->assign('pid', $pid);
        $this->assign('kw', $kw);
        $this->display();
    }

    /** 结算：一次性模式发放本金+收益；按日模式发放本金+剩余收益 */
    public function settle() {
        $id = intval($_GET['id']);
        $project = M('project')->where(array('id' => $id))->find();
        if (!$project) {
            $this->error('项目不存在');
        }
        if ($project['status'] == 3) {
            $this->error('该项目已结算');
        }
        $list = M('project_support')->where(array('project_id' => $id, 'status' => 0))->select();
        if (!$list) {
            $this->error('没有待结算的帮扶记录');
        }
        $total = 0;
        foreach ($list as $v) {
            if ($project['settle_type'] == 1) {
                $unpaidDays = max(0, intval($project['period_days']) - intval($v['paid_days']));
                $pending = round(floatval($v['daily_amount']) * $unpaidDays, 2);
                $money = $v['amount'] + $pending;
                $desc = '项目帮扶到期结算（本金+剩余收益）：' . $project['title'];
            } else {
                $money = $v['amount'] + $v['expect_return'];
                $desc = '项目帮扶结算（本金+收益）：' . $project['title'];
            }
            M('member')->where(array('id' => $v['uid']))->setInc('jinbi', $money);
            account_log($v['username'], $money, $desc, 1, 0, 1);
            M('project_support')->where(array('id' => $v['id']))->save(array(
                'status' => 1,
                'settle_time' => time(),
                'paid_return' => floatval($v['paid_return']) + ($money - $v['amount']),
            ));
            $total += $money;
        }
        M('project')->where(array('id' => $id))->save(array('status' => 3));
        write_log(session('adminusername'), 'admin', '结算帮扶项目#' . $id . '，发放金额' . $total);
        $this->success('结算完成，共发放 ' . $total . '，涉及 ' . count($list) . ' 笔记录');
    }

    /** 按日收益发放：发放截至今日的每日收益 */
    public function payDaily() {
        $id = intval($_GET['id']);
        $project = M('project')->where(array('id' => $id))->find();
        if (!$project) {
            $this->error('项目不存在');
        }
        if ($project['settle_type'] != 1) {
            $this->error('该项目不是按日收益模式');
        }
        if ($project['status'] == 3) {
            $this->error('该项目已结算');
        }
        $list = M('project_support')->where(array('project_id' => $id, 'status' => 0))->select();
        if (!$list) {
            $this->error('没有可发放收益的记录');
        }
        $now = time();
        $total = 0;
        $cnt = 0;
        foreach ($list as $v) {
            $last = $v['last_pay_date'] ? $v['last_pay_date'] : $v['addtime'];
            $dueDays = floor(($now - $last) / 86400);
            $remainDays = max(0, intval($project['period_days']) - intval($v['paid_days']));
            $days = min($dueDays, $remainDays);
            if ($days <= 0) {
                continue;
            }
            $money = round(floatval($v['daily_amount']) * $days, 2);
            if ($money <= 0) {
                continue;
            }
            M('member')->where(array('id' => $v['uid']))->setInc('jinbi', $money);
            account_log($v['username'], $money, '项目帮扶每日收益：' . $project['title'], 1, 0, 1);
            M('project_support')->where(array('id' => $v['id']))->save(array(
                'paid_days' => intval($v['paid_days']) + $days,
                'paid_return' => floatval($v['paid_return']) + $money,
                'last_pay_date' => $last + $days * 86400,
            ));
            $total += $money;
            $cnt++;
        }
        if (!$cnt) {
            $this->error('暂无可发放收益（未满1天或已发放完周期）');
        }
        write_log(session('adminusername'), 'admin', '发放帮扶项目#' . $id . '每日收益' . $total);
        $this->success('收益发放完成，共 ' . $total . ' 元，涉及 ' . $cnt . ' 笔');
    }

    /** 项目申请列表 */
    public function applies() {
        $st = isset($_GET['st']) ? $_GET['st'] : '-1';
        $map = array();
        if ($st !== '-1' && $st !== '') {
            $map['status'] = intval($st);
        }
        import('ORG.Util.Page');
        $count = M('project_apply')->where($map)->count();
        $p = new Page($count, 20);
        $list = M('project_apply')->where($map)->order('id desc')
            ->limit($p->firstRow . ',' . $p->listRows)->select();
        $this->assign('list', $list);
        $this->assign('page', $p->show());
        $this->assign('st', $st);
        $this->display();
    }

    /** 申请审核：st=1 通过并生成项目，st=2 拒绝 */
    public function auditApply() {
        $id = intval($_GET['id']);
        $st = intval($_GET['st']);
        if (!in_array($st, array(1, 2))) {
            $this->error('参数错误');
        }
        $vo = M('project_apply')->where(array('id' => $id))->find();
        if (!$vo) {
            $this->error('申请不存在');
        }
        if ($vo['status'] != 0) {
            $this->error('该申请已处理');
        }
        if ($st == 1) {
            $pid = M('project')->add(array(
                'title'         => $vo['title'],
                'cover'         => '',
                'cate'          => $vo['cate'],
                'intro'         => $vo['intro'],
                'content'       => $vo['content'],
                'target_amount' => $vo['target_amount'],
                'unit_amount'   => $vo['unit_amount'],
                'return_rate'   => $vo['return_rate'],
                'period_days'   => $vo['period_days'],
                'settle_type'   => 0,
                'start_time'    => 0,
                'end_time'      => 0,
                'raised_amount' => 0,
                'status'        => 1,
                'apply_id'      => $id,
                'sort'          => 0,
                'addtime'       => time(),
            ));
            M('project_apply')->where(array('id' => $id))->save(array(
                'status' => 1, 'project_id' => $pid,
                'audit_time' => time(), 'auditor' => session('adminusername'),
            ));
            write_log(session('adminusername'), 'admin', '通过项目申请#' . $id . '，生成项目#' . $pid);
            $this->success('已通过，并生成帮扶项目', U(GROUP_NAME . '/Project/index'));
            return;
        }
        M('project_apply')->where(array('id' => $id))->save(array(
            'status' => 2, 'audit_time' => time(), 'auditor' => session('adminusername'),
        ));
        write_log(session('adminusername'), 'admin', '拒绝项目申请#' . $id);
        $this->success('已拒绝该申请');
    }

    /** 统计报表 */
    public function stats() {
        $projectCount = M('project')->count();
        $raised = floatval(M('project')->sum('raised_amount'));
        $supportCount = M('project_support')->count();
        $pendingPrincipal = floatval(M('project_support')->where(array('status' => 0))->sum('amount'));
        $paidReturn = floatval(M('project_support')->sum('paid_return'));

        $projects = M('project')->order('id desc')->select();
        foreach ($projects as $k => $v) {
            $projects[$k]['support_count'] = M('project_support')->where(array('project_id' => $v['id']))->count();
            $projects[$k]['pending_amount'] = floatval(M('project_support')->where(array('project_id' => $v['id'], 'status' => 0))->sum('amount'));
            $projects[$k]['paid_total'] = floatval(M('project_support')->where(array('project_id' => $v['id']))->sum('paid_return'));
        }
        $top = M('project_support')->field('username,SUM(amount) AS total,COUNT(*) AS cnt')
            ->group('username')->order('total desc')->limit(10)->select();

        $this->assign('projectCount', $projectCount);
        $this->assign('raised', $raised);
        $this->assign('supportCount', $supportCount);
        $this->assign('pendingPrincipal', $pendingPrincipal);
        $this->assign('paidReturn', $paidReturn);
        $this->assign('projects', $projects);
        $this->assign('top', $top);
        $this->display();
    }

    /** 导出帮扶明细 CSV */
    public function export() {
        $list = M('project_support')->order('id desc')->select();
        $titles = array();
        foreach (M('project')->select() as $v) {
            $titles[$v['id']] = $v['title'];
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="bangfu_' . date('YmdHis') . '.csv"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        fputcsv($out, array('ID', '项目', '会员', '份数', '出资金额', '收益率(%)', '预期收益', '每日收益', '已发放天数', '已发放收益', '状态', '参与时间', '结算时间'));
        foreach ($list as $v) {
            fputcsv($out, array(
                $v['id'],
                isset($titles[$v['project_id']]) ? $titles[$v['project_id']] : '-',
                $v['username'],
                $v['shares'],
                $v['amount'],
                $v['return_rate'],
                $v['expect_return'],
                $v['daily_amount'],
                $v['paid_days'],
                $v['paid_return'],
                $v['status'] == 1 ? '已结算' : '进行中',
                $v['addtime'] ? date('Y-m-d H:i', $v['addtime']) : '',
                $v['settle_time'] ? date('Y-m-d H:i', $v['settle_time']) : '',
            ));
        }
        fclose($out);
        exit;
    }

    /** 封面上传 */
    private function _upload() {
        import('ORG.Net.UploadFile');
        $upload = new UploadFile();
        $upload->maxSize = 2000000;
        $upload->allowExts = array('jpg', 'gif', 'png', 'jpeg');
        $upload->savePath = './Public/Projectuploads/';
        if (!$upload->upload()) {
            $this->error('图片上传失败：' . $upload->getErrorMsg());
        }
        $info = $upload->getUploadFileInfo();
        return $info[0]['savename'];
    }
}
?>
