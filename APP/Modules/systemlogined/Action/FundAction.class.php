<?php
/**
 * 众权基金管理
 */
class FundAction extends CommonAction {

    /** 基金列表 */
    public function index() {
        import('ORG.Util.Page');
        $count = M('fund')->count();
        $p = new Page($count, 15);
        $list = M('fund')->order('sort asc,id desc')->limit($p->firstRow . ',' . $p->listRows)->select();
        foreach ($list as $k => $v) {
            $list[$k]['holder_count'] = M('fund_order')->where(array('fund_id' => $v['id']))->group('uid')->count();
            $list[$k]['order_count'] = M('fund_order')->where(array('fund_id' => $v['id']))->count();
        }
        $this->assign('list', $list);
        $this->assign('page', $p->show());
        $this->display();
    }

    /** 新增/编辑基金 */
    public function form() {
        $id = intval($_GET['id']);
        if ($id) {
            $vo = M('fund')->where(array('id' => $id))->find();
            if (!$vo) {
                $this->error('基金不存在');
            }
            $this->assign('vo', $vo);
        }
        $this->display();
    }

    /** 保存基金 */
    public function save() {
        $id = intval($_POST['id']);
        $data = array(
            'name'       => trim($_POST['name']),
            'code'       => trim($_POST['code']),
            'intro'      => trim($_POST['intro']),
            'content'    => trim($_POST['content']),
            'min_amount' => floatval($_POST['min_amount']),
            'redeem_fee_rate' => floatval($_POST['redeem_fee_rate']),
            'hold_days'  => intval($_POST['hold_days']),
            'net_value'  => round(floatval($_POST['net_value']), 4),
            'status'     => intval($_POST['status']),
            'sort'       => intval($_POST['sort']),
        );
        if ($data['name'] === '') {
            $this->error('基金名称不能为空');
        }
        if ($data['net_value'] <= 0) {
            $this->error('基金净值必须大于0');
        }
        if ($data['redeem_fee_rate'] < 0 || $data['redeem_fee_rate'] >= 100) {
            $this->error('赎回费率需在 0 ~ 100 之间');
        }
        if ($data['hold_days'] < 0) {
            $this->error('持有期不能为负数');
        }
        if ($_FILES['cover']['name']) {
            $data['cover'] = $this->_upload();
        }
        $model = M('fund');
        if ($id) {
            $model->where(array('id' => $id))->save($data);
            write_log(session('adminusername'), 'admin', '编辑基金#' . $id . ' ' . $data['name']);
            $this->success('保存成功', U(GROUP_NAME . '/Fund/index'));
        } else {
            $data['addtime'] = time();
            $data['total_shares'] = 0;
            $data['total_amount'] = 0;
            $fid = $model->add($data);
            M('fund_nav')->add(array(
                'fund_id' => $fid, 'net_value' => $data['net_value'],
                'nav_date' => strtotime(date('Y-m-d')), 'addtime' => time(),
            ));
            write_log(session('adminusername'), 'admin', '新增基金 ' . $data['name']);
            $this->success('添加成功', U(GROUP_NAME . '/Fund/index'));
        }
    }

    /** 上架/下架 */
    public function toggle() {
        $id = intval($_GET['id']);
        $vo = M('fund')->where(array('id' => $id))->find();
        if (!$vo) {
            $this->error('基金不存在');
        }
        $st = intval($vo['status']) == 1 ? 0 : 1;
        M('fund')->where(array('id' => $id))->save(array('status' => $st));
        write_log(session('adminusername'), 'admin', ($st ? '上架' : '下架') . '基金#' . $id);
        $this->success($st ? '已上架' : '已下架');
    }

    /** 删除基金 */
    public function del() {
        $id = intval($_GET['id']);
        if (M('fund_order')->where(array('fund_id' => $id))->count() > 0) {
            $this->error('该基金已有申赎记录，不能删除，请改为下架');
        }
        M('fund')->where(array('id' => $id))->delete();
        M('fund_nav')->where(array('fund_id' => $id))->delete();
        write_log(session('adminusername'), 'admin', '删除基金#' . $id);
        $this->success('删除成功');
    }

    /** 净值发布 */
    public function nav() {
        $funds = M('fund')->order('sort asc,id desc')->select();
        $fid = intval($_GET['fid']);
        $map = array();
        if ($fid) {
            $map['fund_id'] = $fid;
        }
        import('ORG.Util.Page');
        $count = M('fund_nav')->where($map)->count();
        $p = new Page($count, 20);
        $list = M('fund_nav')->where($map)->order('id desc')->limit($p->firstRow . ',' . $p->listRows)->select();
        $names = array();
        foreach ($funds as $v) {
            $names[$v['id']] = $v['name'];
        }
        foreach ($list as $k => $v) {
            $list[$k]['fund_name'] = isset($names[$v['fund_id']]) ? $names[$v['fund_id']] : '-';
        }
        $this->assign('funds', $funds);
        $this->assign('list', $list);
        $this->assign('fid', $fid);
        $this->assign('navToday', date('Y-m-d'));
        $this->assign('page', $p->show());
        $this->display();
    }

    /** 发布净值 */
    public function publishNav() {
        $fid = intval($_POST['fund_id']);
        $nv = round(floatval($_POST['net_value']), 4);
        $date = $_POST['nav_date'] ? strtotime($_POST['nav_date']) : strtotime(date('Y-m-d'));
        $fund = M('fund')->where(array('id' => $fid))->find();
        if (!$fund) {
            $this->error('基金不存在');
        }
        if ($nv <= 0) {
            $this->error('净值必须大于0');
        }
        $exists = M('fund_nav')->where(array('fund_id' => $fid, 'nav_date' => $date))->find();
        if ($exists) {
            M('fund_nav')->where(array('id' => $exists['id']))->save(array('net_value' => $nv, 'addtime' => time()));
        } else {
            M('fund_nav')->add(array('fund_id' => $fid, 'net_value' => $nv, 'nav_date' => $date, 'addtime' => time()));
        }
        $latest = M('fund_nav')->where(array('fund_id' => $fid))->order('nav_date desc,id desc')->find();
        M('fund')->where(array('id' => $fid))->save(array('net_value' => $latest['net_value']));
        write_log(session('adminusername'), 'admin', '发布基金#' . $fid . '净值' . $nv);
        $this->success('净值发布成功', U(GROUP_NAME . '/Fund/nav'));
    }

    /** 申购赎回记录 */
    public function orders() {
        $fid = intval($_GET['fid']);
        $type = isset($_GET['type']) ? $_GET['type'] : '-1';
        $kw = trim($_GET['kw']);
        $map = array();
        if ($fid) {
            $map['fund_id'] = $fid;
        }
        if ($type !== '-1' && $type !== '') {
            $map['type'] = intval($type);
        }
        if ($kw !== '') {
            $map['username'] = array('like', '%' . $kw . '%');
        }
        import('ORG.Util.Page');
        $count = M('fund_order')->where($map)->count();
        $p = new Page($count, 20);
        $list = M('fund_order')->where($map)->order('id desc')->limit($p->firstRow . ',' . $p->listRows)->select();
        $funds = M('fund')->order('sort asc,id desc')->select();
        $names = array();
        foreach ($funds as $v) {
            $names[$v['id']] = $v['name'];
        }
        foreach ($list as $k => $v) {
            $list[$k]['fund_name'] = isset($names[$v['fund_id']]) ? $names[$v['fund_id']] : '-';
        }
        $this->assign('list', $list);
        $this->assign('funds', $funds);
        $this->assign('fid', $fid);
        $this->assign('type', $type);
        $this->assign('kw', $kw);
        $this->assign('page', $p->show());
        $this->display();
    }

    /** 封面上传 */
    private function _upload() {
        import('ORG.Net.UploadFile');
        $upload = new UploadFile();
        $upload->maxSize = 2000000;
        $upload->allowExts = array('jpg', 'gif', 'png', 'jpeg');
        $upload->savePath = './Public/Funduploads/';
        if (!$upload->upload()) {
            $this->error('图片上传失败：' . $upload->getErrorMsg());
        }
        $info = $upload->getUploadFileInfo();
        return $info[0]['savename'];
    }
}
?>
