<?php
/**
 * 前台众权基金
 */
class FundAction extends CommonAction {

    /** 基金列表 */
    public function index() {
        $list = M('fund')->where(array('status' => 1))->order('sort asc,id desc')->select();
        $uid = intval($_SESSION['mid']);
        $orders = M('fund_order')->where(array('uid' => $uid))->select();
        $holdMap = $this->_holdMap($orders);

        $myValue = 0;
        $myCost = 0;
        $fundMap = array();
        foreach ($list as $v) {
            $fundMap[$v['id']] = $v;
        }
        foreach ($holdMap as $fid => $h) {
            $shares = $h['buy_shares'] - $h['sell_shares'];
            if ($shares <= 0 || !isset($fundMap[$fid])) {
                continue;
            }
            $avg = $h['buy_shares'] > 0 ? $h['buy_amount'] / $h['buy_shares'] : 0;
            $myValue += $shares * floatval($fundMap[$fid]['net_value']);
            $myCost += $shares * $avg;
        }
        foreach ($list as $k => $v) {
            $list[$k]['hold_shares'] = 0;
            if (isset($holdMap[$v['id']])) {
                $list[$k]['hold_shares'] = $holdMap[$v['id']]['buy_shares'] - $holdMap[$v['id']]['sell_shares'];
            }
        }
        $this->assign('list', $list);
        $this->assign('myValue', round($myValue, 2));
        $this->assign('myProfit', round($myValue - $myCost, 2));
        $this->display();
    }

    /** 基金详情 */
    public function detail() {
        $id = intval($_GET['id']);
        $fund = M('fund')->where(array('id' => $id))->find();
        if (!$fund) {
            $this->error('基金不存在');
        }
        $navs = M('fund_nav')->where(array('fund_id' => $id))->order('nav_date desc,id desc')->limit(10)->select();
        foreach ($navs as $k => $v) {
            if (isset($navs[$k + 1]) && floatval($navs[$k + 1]['net_value']) > 0) {
                $prev = floatval($navs[$k + 1]['net_value']);
                $navs[$k]['change'] = round((floatval($v['net_value']) - $prev) / $prev * 100, 2);
            } else {
                $navs[$k]['change'] = 0;
            }
        }
        $uid = intval($_SESSION['mid']);
        $my = $this->_holding($uid, $id, $fund['net_value'], $fund['hold_days']);

        $this->assign('fund', $fund);
        $this->assign('navs', $navs);
        $this->assign('my', $my);
        $this->display();
    }

    /** 申购 */
    public function buy() {
        if (!IS_POST) {
            $this->error('请求方式错误');
        }
        $id = intval($_POST['fund_id']);
        $amount = round(floatval($_POST['amount']), 2);
        $fund = M('fund')->where(array('id' => $id))->find();
        if (!$fund) {
            $this->error('基金不存在');
        }
        if ($fund['status'] != 1) {
            $this->error('该基金当前暂停申购');
        }
        if ($amount <= 0) {
            $this->error('请输入申购金额');
        }
        if ($fund['min_amount'] > 0 && $amount < $fund['min_amount']) {
            $this->error('申购金额不能低于 ' . $fund['min_amount'] . ' 元');
        }
        $m = M('member')->where(array('id' => $_SESSION['mid']))->find();
        if (!$m) {
            $this->error('会员不存在');
        }
        if (floatval($m['jinbi']) < $amount) {
            $this->error('余额不足，请先充值');
        }
        $nv = floatval($fund['net_value']);
        if ($nv <= 0) {
            $this->error('基金净值异常');
        }
        $shares = round($amount / $nv, 4);
        if ($shares <= 0) {
            $this->error('申购份额异常');
        }
        M('member')->where(array('id' => $m['id']))->setDec('jinbi', $amount);
        account_log($m['username'], $amount, '申购众权基金：' . $fund['name'], 0, 0, 1);
        M('fund_order')->add(array(
            'fund_id' => $id, 'uid' => $m['id'], 'username' => $m['username'],
            'type' => 1, 'shares' => $shares, 'net_value' => $nv,
            'amount' => $amount, 'addtime' => time(),
        ));
        M('fund')->where(array('id' => $id))->setInc('total_shares', $shares);
        M('fund')->where(array('id' => $id))->setInc('total_amount', $amount);
        $this->success('申购成功，份额 ' . $shares, U('Index/Fund/my'));
    }

    /** 赎回 */
    public function sell() {
        if (!IS_POST) {
            $this->error('请求方式错误');
        }
        $id = intval($_POST['fund_id']);
        $shares = round(floatval($_POST['shares']), 4);
        $fund = M('fund')->where(array('id' => $id))->find();
        if (!$fund) {
            $this->error('基金不存在');
        }
        if ($shares <= 0) {
            $this->error('请输入赎回份额');
        }
        $uid = intval($_SESSION['mid']);
        $holdDays = intval($fund['hold_days']);
        $my = $this->_holding($uid, $id, $fund['net_value'], $holdDays);
        if ($my['shares'] <= 0) {
            $this->error('您未持有该基金');
        }
        if ($shares > $my['shares'] + 0.0001) {
            $this->error('赎回份额不能超过持有份额 ' . $my['shares']);
        }
        if ($shares > $my['eligible'] + 0.0001) {
            if ($my['eligible'] <= 0) {
                $this->error('尚未满足持有期，需持有满 ' . $holdDays . ' 天才能赎回');
            }
            $this->error('当前可赎回份额为 ' . $my['eligible'] . '（持有满 ' . $holdDays . ' 天可赎回）');
        }
        $nv = floatval($fund['net_value']);
        $amount = round($shares * $nv, 2);
        $feeRate = floatval($fund['redeem_fee_rate']);
        $fee = round($amount * $feeRate / 100, 2);
        $net = round($amount - $fee, 2);
        if ($net <= 0) {
            $this->error('扣除手续费后到账金额异常');
        }
        $m = M('member')->where(array('id' => $uid))->find();
        M('member')->where(array('id' => $uid))->setInc('jinbi', $net);
        $desc = '赎回众权基金：' . $fund['name'];
        if ($fee > 0) {
            $desc .= '（手续费 ' . $fee . ' 元）';
        }
        account_log($m['username'], $net, $desc, 1, 0, 1);
        M('fund_order')->add(array(
            'fund_id' => $id, 'uid' => $uid, 'username' => $m['username'],
            'type' => 2, 'shares' => $shares, 'net_value' => $nv,
            'amount' => $amount, 'fee' => $fee, 'addtime' => time(),
        ));
        M('fund')->where(array('id' => $id))->setDec('total_shares', $shares);
        $msg = '赎回成功，到账 ' . $net . ' 元';
        if ($fee > 0) {
            $msg .= '（手续费 ' . $fee . ' 元）';
        }
        $this->success($msg, U('Index/Fund/my'));
    }

    /** 我的持仓 */
    public function my() {
        $uid = intval($_SESSION['mid']);
        $orders = M('fund_order')->where(array('uid' => $uid))->order('id desc')->select();
        $holdMap = $this->_holdMap($orders);
        $funds = array();
        foreach (M('fund')->select() as $v) {
            $funds[$v['id']] = $v;
        }
        $list = array();
        $totalMv = 0;
        $totalCost = 0;
        foreach ($holdMap as $fid => $h) {
            $shares = $h['buy_shares'] - $h['sell_shares'];
            if ($shares <= 0.00001 || !isset($funds[$fid])) {
                continue;
            }
            $avg = $h['buy_shares'] > 0 ? $h['buy_amount'] / $h['buy_shares'] : 0;
            $cost = $shares * $avg;
            $mv = $shares * floatval($funds[$fid]['net_value']);
            $totalMv += $mv;
            $totalCost += $cost;
            $list[] = array(
                'fund_id' => $fid,
                'name'    => $funds[$fid]['name'],
                'net_value' => $funds[$fid]['net_value'],
                'shares'  => round($shares, 4),
                'avg_cost'=> round($avg, 4),
                'cost'    => round($cost, 2),
                'value'   => round($mv, 2),
                'profit'  => round($mv - $cost, 2),
            );
        }
        $this->assign('list', $list);
        $this->assign('orders', $orders);
        $this->assign('totalValue', round($totalMv, 2));
        $this->assign('totalProfit', round($totalMv - $totalCost, 2));
        $this->display();
    }

    /** 汇总申赎订单为持仓数据 */
    private function _holdMap($orders) {
        $map = array();
        foreach ($orders as $o) {
            $fid = $o['fund_id'];
            if (!isset($map[$fid])) {
                $map[$fid] = array('buy_shares' => 0, 'buy_amount' => 0, 'sell_shares' => 0, 'sell_amount' => 0);
            }
            if ($o['type'] == 1) {
                $map[$fid]['buy_shares'] += floatval($o['shares']);
                $map[$fid]['buy_amount'] += floatval($o['amount']);
            } else {
                $map[$fid]['sell_shares'] += floatval($o['shares']);
                $map[$fid]['sell_amount'] += floatval($o['amount']);
            }
        }
        return $map;
    }

    /** 单只基金的持仓 */
    private function _holding($uid, $fid, $netValue, $holdDays = 0) {
        $orders = M('fund_order')->where(array('uid' => $uid, 'fund_id' => $fid))->select();
        $h = $this->_holdMap($orders);
        $shares = 0;
        $cost = 0;
        if (isset($h[$fid])) {
            $shares = $h[$fid]['buy_shares'] - $h[$fid]['sell_shares'];
            $avg = $h[$fid]['buy_shares'] > 0 ? $h[$fid]['buy_amount'] / $h[$fid]['buy_shares'] : 0;
            $cost = $shares * $avg;
        }
        // 按先进先出计算已满足持有期的可赎回份额
        $eligible = $shares;
        if ($holdDays > 0) {
            $cutoff = time() - intval($holdDays) * 86400;
            $buyEligible = 0;
            $sold = 0;
            foreach ($orders as $o) {
                if ($o['type'] == 1 && intval($o['addtime']) <= $cutoff) {
                    $buyEligible += floatval($o['shares']);
                } elseif ($o['type'] == 2) {
                    $sold += floatval($o['shares']);
                }
            }
            $eligible = max(0, min($shares, $buyEligible - $sold));
        }
        $mv = $shares * floatval($netValue);
        return array(
            'shares'   => round($shares, 4),
            'eligible' => round($eligible, 4),
            'cost'     => round($cost, 2),
            'value'    => round($mv, 2),
            'profit'   => round($mv - $cost, 2),
        );
    }
}
?>
