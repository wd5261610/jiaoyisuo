<?php
/**
 * 前台平台回购
 */
class BuybackAction extends CommonAction {

    /** 回购页面 */
    public function index() {
        $cfg = M('buyback_config')->where(array('id' => 1))->find();
        if (!$cfg) {
            $cfg = array('status' => 0, 'price' => 0, 'min_num' => 0, 'daily_max' => 0, 'notice' => '');
        }
        $member = M('member')->where(array('id' => session('mid')))->find();
        $todayNum = M('buyback')->where(array(
            'uid'      => $member['id'],
            'addtime'  => array('between', array(strtotime('today'), time())),
        ))->sum('num');
        $todayNum = $todayNum ? $todayNum : 0;
        $left = -1;
        if ($cfg['daily_max'] > 0) {
            $left = $cfg['daily_max'] - $todayNum;
            if ($left < 0) {
                $left = 0;
            }
        }
        $records = M('buyback')->where(array('uid' => $member['id']))->order('id desc')->limit(20)->select();

        $this->assign('cfg', $cfg);
        $this->assign('member', $member);
        $this->assign('today_num', $todayNum);
        $this->assign('left', $left);
        $this->assign('records', $records);
        $this->display();
    }

    /** 提交回购 */
    public function submit() {
        if (!IS_POST) {
            $this->ajaxReturn(array('info' => '请求方式错误', 'status' => 0));
        }
        $cfg = M('buyback_config')->where(array('id' => 1))->find();
        if (!$cfg || $cfg['status'] != 1) {
            $this->ajaxReturn(array('info' => '平台回购暂未开放', 'status' => 0));
        }
        $member = M('member')->where(array('id' => session('mid')))->find();
        if (!$member) {
            $this->ajaxReturn(array('info' => '账号不存在', 'status' => 0));
        }
        $num = round(floatval($_POST['num']), 4);
        if ($num <= 0) {
            $this->ajaxReturn(array('info' => '请输入回购数量', 'status' => 0));
        }
        if ($cfg['min_num'] > 0 && $num < $cfg['min_num']) {
            $this->ajaxReturn(array('info' => '单笔最少回购 ' . $cfg['min_num'] . ' 枚', 'status' => 0));
        }
        if ($num > $member['jinbi']) {
            $this->ajaxReturn(array('info' => '可回购余额不足，当前可用 ' . $member['jinbi'] . ' PCO', 'status' => 0));
        }
        $todayNum = M('buyback')->where(array(
            'uid'     => $member['id'],
            'addtime' => array('between', array(strtotime('today'), time())),
        ))->sum('num');
        $todayNum = $todayNum ? $todayNum : 0;
        if ($cfg['daily_max'] > 0 && ($todayNum + $num) > $cfg['daily_max']) {
            $left = $cfg['daily_max'] - $todayNum;
            if ($left < 0) {
                $left = 0;
            }
            $this->ajaxReturn(array('info' => '超出每日回购上限，今日还可回购 ' . $left . ' 枚', 'status' => 0));
        }

        $amount = round($num * $cfg['price'], 4);
        if ($amount <= 0) {
            $this->ajaxReturn(array('info' => '回购金额异常', 'status' => 0));
        }

        // 扣币、加余额
        M('member')->where(array('id' => $member['id']))->setDec('jinbi', $num);
        M('member')->where(array('id' => $member['id']))->setInc('yj', $amount);
        $newJinbi = M('member')->where(array('id' => $member['id']))->getField('jinbi');
        $newYj = M('member')->where(array('id' => $member['id']))->getField('yj');

        M('buyback')->add(array(
            'uid'      => $member['id'],
            'username' => $member['username'],
            'num'      => $num,
            'price'    => $cfg['price'],
            'amount'   => $amount,
            'addtime'  => time(),
            'status'   => 1,
        ));

        // 币流水（account_log 内部写入 ds_jinbidetail）
        account_log($member['username'], $num, '平台回购 ' . $num . ' PCO，单价' . $cfg['price'] . '元，到账' . $amount . '元', 0, 10);

        // 余额流水
        M('emoneydetail')->add(array(
            'member'  => $member['username'],
            'mode'    => '平台回购',
            'type'    => 1,
            'amount'  => $amount,
            'balance' => $newYj,
            'remark'  => '回购PCO ' . $num . ' 枚，单价' . $cfg['price'] . '元',
            'addtime' => time(),
        ));

        $this->ajaxReturn(array('info' => '回购成功，' . $amount . ' 元已到账可提现余额', 'status' => 1));
    }
}
?>
