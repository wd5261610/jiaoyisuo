<?php
/**
 * 平台回购管理
 */
class BuybackAction extends CommonAction {

    /** 回购记录 */
    public function index() {
        $map = array();
        if ($_REQUEST['username']) {
            $map['username'] = array('like', '%' . trim($_REQUEST['username']) . '%');
        }
        $be = $_REQUEST['be_addtime'];
        $en = $_REQUEST['en_addtime'];
        if ($be && $en) {
            $map['addtime'] = array('between', array(strtotime($be . ' 00:00:00'), strtotime($en . ' 23:59:59')));
        } elseif ($be) {
            $map['addtime'] = array('egt', strtotime($be . ' 00:00:00'));
        } elseif ($en) {
            $map['addtime'] = array('elt', strtotime($en . ' 23:59:59'));
        }

        $model = M('buyback');
        $count = $model->where($map)->count();
        import('ORG.Util.Page');
        $p = new Page($count, 20);
        $list = $model->where($map)->order('id desc')->limit($p->firstRow . ',' . $p->listRows)->select();

        $totalNum = $model->where($map)->sum('num');
        $totalAmount = $model->where($map)->sum('amount');
        $todayNum = $model->where(array('addtime' => array('between', array(strtotime('today'), time()))))->sum('num');
        $todayAmount = $model->where(array('addtime' => array('between', array(strtotime('today'), time()))))->sum('amount');

        $this->assign('list', $list);
        $this->assign('page', $p->show());
        $this->assign('count', $count);
        $this->assign('totalNum', $totalNum ? $totalNum : 0);
        $this->assign('totalAmount', $totalAmount ? $totalAmount : 0);
        $this->assign('todayNum', $todayNum ? $todayNum : 0);
        $this->assign('todayAmount', $todayAmount ? $todayAmount : 0);
        $this->assign('cfg', M('buyback_config')->where(array('id' => 1))->find());
        $this->display();
    }

    /** 回购设置 */
    public function setting() {
        $cfg = M('buyback_config')->where(array('id' => 1))->find();
        $this->assign('cfg', $cfg);
        $this->display();
    }

    /** 保存设置 */
    public function saveSetting() {
        if (!IS_POST) {
            $this->error('请求方式错误');
        }
        $price = floatval($_POST['price']);
        if ($price <= 0) {
            $this->error('回购单价必须大于0');
        }
        $data = array(
            'status'    => intval($_POST['status']),
            'price'     => $price,
            'min_num'   => max(0, floatval($_POST['min_num'])),
            'daily_max' => max(0, floatval($_POST['daily_max'])),
            'notice'    => trim($_POST['notice']),
        );
        if (M('buyback_config')->where(array('id' => 1))->find()) {
            M('buyback_config')->where(array('id' => 1))->save($data);
        } else {
            $data['id'] = 1;
            M('buyback_config')->add($data);
        }
        write_log(session('adminusername'), 'admin', '修改平台回购设置，单价' . $price . '元/枚');
        $this->success('保存成功', U(GROUP_NAME . '/Buyback/setting'));
    }
}
?>
