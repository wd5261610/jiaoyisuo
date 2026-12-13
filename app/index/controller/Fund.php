<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 众权基金（由旧站 Index:Fund 迁移）
 */
class Fund
{
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    public function index()
    {
        $uid   = (int) old_session('mid');
        $list  = Db::name('fund')->where('status', 1)->order('sort asc, id desc')->select()->toArray();
        $holds = $this->holdMap(Db::name('fund_order')->where('uid', $uid)->select()->toArray());

        $fundMap = [];
        foreach ($list as $v) {
            $fundMap[$v['id']] = $v;
        }
        $myValue = 0;
        $myCost  = 0;
        foreach ($holds as $fid => $h) {
            $shares = $h['buy_shares'] - $h['sell_shares'];
            if ($shares <= 0 || !isset($fundMap[$fid])) {
                continue;
            }
            $avg     = $h['buy_shares'] > 0 ? $h['buy_amount'] / $h['buy_shares'] : 0;
            $myValue += $shares * (float) $fundMap[$fid]['net_value'];
            $myCost  += $shares * $avg;
        }
        foreach ($list as $k => $v) {
            $list[$k]['hold_shares'] = isset($holds[$v['id']]) ? $holds[$v['id']]['buy_shares'] - $holds[$v['id']]['sell_shares'] : 0;
        }

        return view('fund/index', [
            'list'     => $list,
            'myValue'  => round($myValue, 2),
            'myProfit' => round($myValue - $myCost, 2),
        ]);
    }

    public function detail()
    {
        $id   = (int) input('get.id', 0);
        $fund = Db::name('fund')->where('id', $id)->find();
        if (!$fund) {
            return $this->alert('基金不存在', '/index.php/index/fund/index');
        }

        $navs = Db::name('fund_nav')->where('fund_id', $id)->order('nav_date desc, id desc')->limit(10)->select()->toArray();
        foreach ($navs as $k => $v) {
            if (isset($navs[$k + 1]) && (float) $navs[$k + 1]['net_value'] > 0) {
                $prev = (float) $navs[$k + 1]['net_value'];
                $navs[$k]['change'] = round(((float) $v['net_value'] - $prev) / $prev * 100, 2);
            } else {
                $navs[$k]['change'] = 0;
            }
            $navs[$k]['nav_date_text'] = $v['nav_date'] ? date('Y-m-d', (int) $v['nav_date']) : '';
        }

        $fund['content_html'] = nl2br((string) $fund['content']);

        $my = $this->holding((int) old_session('mid'), $id, $fund['net_value'], $fund['hold_days']);

        return view('fund/detail', [
            'fund' => $fund,
            'navs' => $navs,
            'my'   => $my,
        ]);
    }

    public function buy()
    {
        if (!request()->isPost()) {
            return $this->alert('请求方式错误', '/index.php/index/fund/index');
        }
        $id     = (int) input('post.fund_id', 0);
        $amount = round((float) input('post.amount', 0), 2);
        $fund   = Db::name('fund')->where('id', $id)->find();
        if (!$fund) {
            return $this->alert('基金不存在', '/index.php/index/fund/index');
        }
        if ((int) $fund['status'] !== 1) {
            return $this->alert('该基金当前暂停申购', '/index.php/index/fund/detail?id=' . $id);
        }
        if ($amount <= 0) {
            return $this->alert('请输入申购金额', '/index.php/index/fund/detail?id=' . $id);
        }
        if ((float) $fund['min_amount'] > 0 && $amount < (float) $fund['min_amount']) {
            return $this->alert('申购金额不能低于 ' . $fund['min_amount'] . ' 元', '/index.php/index/fund/detail?id=' . $id);
        }
        $member = current_member();
        if ((float) $member['jinbi'] < $amount) {
            return $this->alert('余额不足，请先充值', '/index.php/index/fund/detail?id=' . $id);
        }
        $nv = (float) $fund['net_value'];
        if ($nv <= 0) {
            return $this->alert('基金净值异常', '/index.php/index/fund/detail?id=' . $id);
        }
        $shares = round($amount / $nv, 4);
        if ($shares <= 0) {
            return $this->alert('申购份额异常', '/index.php/index/fund/detail?id=' . $id);
        }

        Db::startTrans();
        try {
            Db::name('member')->where('id', $member['id'])->dec('jinbi', $amount)->update();
            add_jinbi_log($member['username'], $amount, '申购众权基金：' . $fund['name'], 0);
            Db::name('fund_order')->insert([
                'fund_id'   => $id,
                'uid'       => $member['id'],
                'username'  => $member['username'],
                'type'      => 1,
                'shares'    => $shares,
                'net_value' => $nv,
                'amount'    => $amount,
                'addtime'   => time(),
            ]);
            Db::name('fund')->where('id', $id)->inc('total_shares', $shares)->inc('total_amount', $amount)->update();
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->alert('申购失败，请重试', '/index.php/index/fund/detail?id=' . $id);
        }

        return $this->alert('申购成功，份额 ' . $shares, '/index.php/index/fund/my');
    }

    public function sell()
    {
        if (!request()->isPost()) {
            return $this->alert('请求方式错误', '/index.php/index/fund/index');
        }
        $id     = (int) input('post.fund_id', 0);
        $shares = round((float) input('post.shares', 0), 4);
        $fund   = Db::name('fund')->where('id', $id)->find();
        if (!$fund) {
            return $this->alert('基金不存在', '/index.php/index/fund/index');
        }
        if ($shares <= 0) {
            return $this->alert('请输入赎回份额', '/index.php/index/fund/detail?id=' . $id);
        }
        $uid      = (int) old_session('mid');
        $holdDays = (int) $fund['hold_days'];
        $my       = $this->holding($uid, $id, $fund['net_value'], $holdDays);
        if ($my['shares'] <= 0) {
            return $this->alert('您未持有该基金', '/index.php/index/fund/detail?id=' . $id);
        }
        if ($shares > $my['shares'] + 0.0001) {
            return $this->alert('赎回份额不能超过持有份额 ' . $my['shares'], '/index.php/index/fund/detail?id=' . $id);
        }
        if ($shares > $my['eligible'] + 0.0001) {
            if ($my['eligible'] <= 0) {
                return $this->alert('尚未满足持有期，需持有满 ' . $holdDays . ' 天才能赎回', '/index.php/index/fund/detail?id=' . $id);
            }
            return $this->alert('当前可赎回份额为 ' . $my['eligible'] . '（持有满 ' . $holdDays . ' 天可赎回）', '/index.php/index/fund/detail?id=' . $id);
        }

        $nv     = (float) $fund['net_value'];
        $amount = round($shares * $nv, 2);
        $fee    = round($amount * (float) $fund['redeem_fee_rate'] / 100, 2);
        $net    = round($amount - $fee, 2);
        if ($net <= 0) {
            return $this->alert('扣除手续费后到账金额异常', '/index.php/index/fund/detail?id=' . $id);
        }

        $member = current_member();
        Db::startTrans();
        try {
            Db::name('member')->where('id', $uid)->inc('jinbi', $net)->update();
            $desc = '赎回众权基金：' . $fund['name'];
            if ($fee > 0) {
                $desc .= '（手续费 ' . $fee . ' 元）';
            }
            add_jinbi_log($member['username'], $net, $desc, 1);
            Db::name('fund_order')->insert([
                'fund_id'   => $id,
                'uid'       => $uid,
                'username'  => $member['username'],
                'type'      => 2,
                'shares'    => $shares,
                'net_value' => $nv,
                'amount'    => $amount,
                'fee'       => $fee,
                'addtime'   => time(),
            ]);
            Db::name('fund')->where('id', $id)->dec('total_shares', $shares)->update();
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->alert('赎回失败，请重试', '/index.php/index/fund/detail?id=' . $id);
        }

        $msg = '赎回成功，到账 ' . $net . ' 元';
        if ($fee > 0) {
            $msg .= '（手续费 ' . $fee . ' 元）';
        }

        return $this->alert($msg, '/index.php/index/fund/my');
    }

    public function my()
    {
        $uid    = (int) old_session('mid');
        $orders = Db::name('fund_order')->where('uid', $uid)->order('id desc')->select()->toArray();
        foreach ($orders as &$o) {
            $o['addtime_text'] = date('Y-m-d H:i', (int) $o['addtime']);
        }
        unset($o);

        $funds = [];
        foreach (Db::name('fund')->select()->toArray() as $v) {
            $funds[$v['id']] = $v;
        }
        $holds = $this->holdMap($orders);
        $list = [];
        $totalMv = 0;
        $totalCost = 0;
        foreach ($holds as $fid => $h) {
            $shares = $h['buy_shares'] - $h['sell_shares'];
            if ($shares <= 0.00001 || !isset($funds[$fid])) {
                continue;
            }
            $avg  = $h['buy_shares'] > 0 ? $h['buy_amount'] / $h['buy_shares'] : 0;
            $cost = $shares * $avg;
            $mv   = $shares * (float) $funds[$fid]['net_value'];
            $totalMv   += $mv;
            $totalCost += $cost;
            $list[] = [
                'fund_id'   => $fid,
                'name'      => $funds[$fid]['name'],
                'net_value' => $funds[$fid]['net_value'],
                'shares'    => round($shares, 4),
                'avg_cost'  => round($avg, 4),
                'cost'      => round($cost, 2),
                'value'     => round($mv, 2),
                'profit'    => round($mv - $cost, 2),
            ];
        }

        return view('fund/my', [
            'list'        => $list,
            'orders'      => $orders,
            'totalValue'  => round($totalMv, 2),
            'totalProfit' => round($totalMv - $totalCost, 2),
        ]);
    }

    private function holdMap($orders)
    {
        $map = [];
        foreach ($orders as $o) {
            $fid = $o['fund_id'];
            if (!isset($map[$fid])) {
                $map[$fid] = ['buy_shares' => 0, 'buy_amount' => 0, 'sell_shares' => 0, 'sell_amount' => 0];
            }
            if ((int) $o['type'] === 1) {
                $map[$fid]['buy_shares'] += (float) $o['shares'];
                $map[$fid]['buy_amount'] += (float) $o['amount'];
            } else {
                $map[$fid]['sell_shares'] += (float) $o['shares'];
                $map[$fid]['sell_amount'] += (float) $o['amount'];
            }
        }

        return $map;
    }

    private function holding($uid, $fid, $netValue, $holdDays = 0)
    {
        $orders = Db::name('fund_order')->where('uid', $uid)->where('fund_id', $fid)->select()->toArray();
        $h      = $this->holdMap($orders);
        $shares = 0;
        $cost   = 0;
        if (isset($h[$fid])) {
            $shares = $h[$fid]['buy_shares'] - $h[$fid]['sell_shares'];
            $avg    = $h[$fid]['buy_shares'] > 0 ? $h[$fid]['buy_amount'] / $h[$fid]['buy_shares'] : 0;
            $cost   = $shares * $avg;
        }

        $eligible = $shares;
        if ($holdDays > 0) {
            $cutoff      = time() - (int) $holdDays * 86400;
            $buyEligible = 0;
            $sold        = 0;
            foreach ($orders as $o) {
                if ((int) $o['type'] === 1 && (int) $o['addtime'] <= $cutoff) {
                    $buyEligible += (float) $o['shares'];
                } elseif ((int) $o['type'] === 2) {
                    $sold += (float) $o['shares'];
                }
            }
            $eligible = max(0, min($shares, $buyEligible - $sold));
        }

        $mv = $shares * (float) $netValue;

        return [
            'shares'   => round($shares, 4),
            'eligible' => round($eligible, 4),
            'cost'     => round($cost, 2),
            'value'    => round($mv, 2),
            'profit'   => round($mv - $cost, 2),
        ];
    }

    private function alert($info, $url)
    {
        $info = addslashes((string) $info);
        $url  = addslashes((string) $url);

        return '<meta charset="utf-8"><script>alert("' . $info . '");location.href="' . $url . '";</script>';
    }
}
