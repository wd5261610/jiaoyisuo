<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 前台财务中心（由旧站 Index:Financial 迁移）
 */
class Financial
{
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    /* ========================= 金币转账 ========================= */

    public function kChange()
    {
        $member = current_member();

        if (request()->isPost()) {
            return $this->doTransfer($member);
        }

        $feilv = (float) config('pco.TRANSFER_TAX');

        return view('financial/kchange', [
            'jinbi' => (float) $member['jinbi'],
            'feil'  => $feilv / 100,
            'feilv' => $feilv,
        ]);
    }

    private function doTransfer($member)
    {
        $inusername  = trim((string) input('post.inusername', ''));
        $outmoney    = (int) input('post.outmoney', 0);
        $desc        = trim((string) input('post.desc', ''));
        $password2   = md5((string) input('post.safe', ''));
        // 转出方始终取当前登录账号，避免表单伪造转出账号
        $outusername = (string) $member['username'];

        if ($outmoney === 0) {
            return json(['status' => 0, 'info' => '请填写转账金额!']);
        }
        if ($password2 !== (string) $member['password2']) {
            return json(['status' => 0, 'info' => '对不起!二级密码错误!']);
        }
        $in = Db::name('member')->where('username', $inusername)->where('status', 1)->find();
        if (!$in) {
            return json(['status' => 0, 'info' => '对不起，转入会员不存在或未审核']);
        }
        if ((string) config('pco.TRANSFER_STATUS') === 'off') {
            return json(['status' => 0, 'info' => '对不起!转账功能暂未开放!']);
        }

        $tax       = $outmoney * (float) config('pco.TRANSFER_TAX') / 100;
        $total     = $outmoney + $tax;
        $min       = (float) config('pco.TRANSFER_MIN');
        $max       = (float) config('pco.TRANSFER_MAX');

        if ((float) $member['jinbi'] < $total) {
            return json(['status' => 0, 'info' => '可用金币余额不足!']);
        }
        if ($inusername === $outusername) {
            return json(['status' => 0, 'info' => '对不起.您不能转账给自己!']);
        }
        if ($outmoney < $min || $outmoney > $max) {
            return json(['status' => 0, 'info' => '最小转出数量为' . $min . '至' . $max . '!']);
        }

        Db::startTrans();
        try {
            $res1 = Db::name('member')->where('username', $outusername)->dec('jinbi', $total)->update();
            $res2 = Db::name('member')->where('username', $inusername)->inc('jinbi', $outmoney)->update();
            if (!$res1 || !$res2) {
                throw new \RuntimeException('transfer failed');
            }
            Db::name('transfer')->insert([
                'outer'   => $outusername,
                'iner'    => $inusername,
                'qty'     => $outmoney,
                'sxf'     => $tax,
                'addtime' => time(),
                'desc'    => $desc,
            ]);
            $this->pointLog($outusername, $outmoney, '转出金币到账号' . $inusername, 0);
            $this->pointLog($outusername, $tax, '转出金币到账号手续费' . $inusername, 0);
            $this->pointLog($inusername, $outmoney, '收到账号为' . $outusername . '的金币', 1);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return json(['status' => 0, 'info' => '转账失败，请重试']);
        }

        return json(['status' => 1, 'info' => '转账成功！', 'url' => '/index.php/index/financial/kChangeList']);
    }

    /**
     * 对应旧站 account_log3（写 pointdetail）
     */
    private function pointLog($memberName, $money, $desc, $isAdd)
    {
        $point = (float) Db::name('member')->where('username', $memberName)->value('point');
        Db::name('pointdetail')->insert([
            'member'  => $memberName,
            'type'    => 0,
            'adds'    => $isAdd ? $money : 0,
            'reduce'  => $isAdd ? 0 : $money,
            'balance' => $isAdd ? $point + $money : $point,
            'addtime' => time(),
            'desc'    => $desc,
        ]);
    }

    /* ========================= 转账记录 ========================= */

    public function kChangeList()
    {
        [$start, $end] = $this->monthRange();
        $name = (string) current_member()['username'];

        $pager = Db::name('transfer')
            ->where(function ($q) use ($name) {
                $q->where('outer', $name)->whereOr('iner', $name);
            })
            ->where('addtime', '>', $start)
            ->where('addtime', '<', $end)
            ->order('id', 'desc')
            ->paginate(['list_rows' => 20, 'query' => request()->get()]);

        $rows = $pager->items();
        foreach ($rows as &$vo) {
            $vo['date_text'] = date('Y-m-d H:i:s', (int) $vo['addtime']);
        }
        unset($vo);

        return view('financial/kchangelist', [
            'rows' => $rows,
            'page' => $pager->render(),
        ]);
    }

    public function kChangeInList()
    {
        [$start, $end] = $this->monthRange();
        $name = (string) current_member()['username'];

        $pager = Db::name('transfer')
            ->where('iner', $name)
            ->where('addtime', '>', $start)
            ->where('addtime', '<', $end)
            ->order('id', 'desc')
            ->paginate(['list_rows' => 20, 'query' => request()->get()]);

        $rows = $pager->items();
        foreach ($rows as &$vo) {
            $vo['date_text'] = date('Y-m-d H:i:s', (int) $vo['addtime']);
        }
        unset($vo);

        return view('financial/kchangeinlist', [
            'rows' => $rows,
            'page' => $pager->render(),
        ]);
    }

    public function kChangeOutList()
    {
        [$start, $end] = $this->monthRange();
        $name = (string) current_member()['username'];

        $pager = Db::name('transfer')
            ->where('outer', $name)
            ->where('addtime', '>', $start)
            ->where('addtime', '<', $end)
            ->order('id', 'desc')
            ->paginate(['list_rows' => 20, 'query' => request()->get()]);

        $rows = $pager->items();
        foreach ($rows as &$vo) {
            $vo['date_text'] = date('Y-m-d H:i:s', (int) $vo['addtime']);
        }
        unset($vo);

        return view('financial/kchangeoutlist', [
            'rows' => $rows,
            'page' => $pager->render(),
        ]);
    }

    /* ========================= 明细 ========================= */

    public function kList()
    {
        [$start, $end] = $this->monthRange();
        $name = (string) current_member()['username'];

        $query = Db::name('jinbidetail')->where('member', $name)
            ->where('addtime', '>', $start)->where('addtime', '<', $end);
        $type = input('post.type', '');
        if ($type !== '' && $type !== null) {
            $query->where('type', (int) $type);
        }

        $pager = $query->order('id', 'desc')->paginate(['list_rows' => 15, 'query' => request()->get()]);
        $rows  = $pager->items();
        foreach ($rows as &$vo) {
            $vo['date_text']   = date('Y-m-d', (int) $vo['addtime']);
            $vo['amount_text'] = ((float) $vo['adds'] == 0 ? '-' : '+') . number_format((float) ($vo['adds'] == 0 ? $vo['reduce'] : $vo['adds']), 4);
            $vo['balance_text'] = number_format((float) $vo['balance'], 4);
        }
        unset($vo);

        return view('financial/kglist', [
            'rows' => $rows,
            'page' => $pager->render(),
        ]);
    }

    public function kzList()
    {
        $name = (string) current_member()['username'];

        $pager = Db::name('jinbidetail')->where('member', $name)->where('type', 2)
            ->order('id', 'desc')->paginate(['list_rows' => 30, 'query' => request()->get()]);

        $rows = $pager->items();
        foreach ($rows as &$vo) {
            $vo['date_text']   = date('Y-m-d', (int) $vo['addtime']);
            $vo['amount_text'] = ((float) $vo['adds'] == 0 ? '-' : '+') . number_format((float) ($vo['adds'] == 0 ? $vo['reduce'] : $vo['adds']), 4);
            $vo['balance_text'] = number_format((float) $vo['balance'], 4);
        }
        unset($vo);

        return view('financial/kzlist', [
            'rows' => $rows,
            'page' => $pager->render(),
        ]);
    }

    public function kgList()
    {
        $name = (string) current_member()['username'];

        $pager = Db::name('jinbidetail')->where('member', $name)
            ->order('id', 'desc')->paginate(['list_rows' => 30, 'query' => request()->get()]);

        $rows = $pager->items();
        foreach ($rows as &$vo) {
            $vo['date_text']   = date('Y-m-d', (int) $vo['addtime']);
            $vo['amount_text'] = ((float) $vo['adds'] == 0 ? '-' : '+') . number_format((float) ($vo['adds'] == 0 ? $vo['reduce'] : $vo['adds']), 4);
            $vo['balance_text'] = number_format((float) $vo['balance'], 4);
        }
        unset($vo);

        return view('financial/kglist', [
            'rows' => $rows,
            'page' => $pager->render(),
        ]);
    }

    public function kgxList()
    {
        $mid = (int) old_session('mid');

        $pager = Db::name('member_award_log')->where('user_id', $mid)
            ->order('id', 'desc')->paginate(['list_rows' => 30, 'query' => request()->get()]);

        $rows = $pager->items();
        foreach ($rows as &$vo) {
            $vo['date_text'] = date('Y-m-d', (int) $vo['add_time']);
            if ((int) $vo['send_style'] === 1) {
                $vo['as_name'] = (string) Db::name('product')->where('id', (int) $vo['num'])->value('title');
            } else {
                $vo['as_name'] = (string) $vo['num'];
            }
        }
        unset($vo);

        return view('financial/kgxlist', [
            'rows' => $rows,
            'page' => $pager->render(),
        ]);
    }

    /* ========================= 矿机收益 ========================= */

    public function ksList()
    {
        $member = current_member();
        $zt     = (int) input('get.zt', 1);

        $pager = Db::name('order')->where('user_id', $member['id'])->where('zt', $zt)
            ->order('id', 'desc')->paginate(['list_rows' => 15, 'query' => request()->get()]);

        $rows = $pager->items();
        foreach ($rows as &$vo) {
            $vo['a_time_text'] = $vo['addtime'] ? number_format((time() - strtotime($vo['addtime'])) / 3600, 2) : '0.00';
            $vo['is_jiesuan']  = (time() - (int) $vo['UG_getTime']) < 86400 ? 0 : 1;
            $vo['profit_text'] = number_format((float) $vo['already_profit'], 4);
            $vo['kjbh']        = isset($vo['kjbh']) ? $vo['kjbh'] : '';
        }
        unset($vo);

        return view('financial/kslist', [
            'rows' => $rows,
            'page' => $pager->render(),
            'zt'   => $zt,
        ]);
    }

    /* ========================= AJAX 校验 ========================= */

    public function checkUsername()
    {
        $nickname = Db::name('member')->where('username', (string) input('post.UserName', ''))->where('status', 1)->value('nickname');

        return json(['result' => $nickname ?: 'nouser']);
    }

    public function checkPass()
    {
        $ok = Db::name('member')->where('username', (string) old_session('username'))
            ->where('password2', md5((string) input('post.UserPass2', '')))->value('id');

        return json(['result' => $ok ? 'success' : 'error']);
    }

    /**
     * 月份区间：默认本月，month 传上月时查上月
     */
    private function monthRange()
    {
        $current = date('Y-m');
        $prev    = date('Y-m', strtotime(date('Y-m-01') . ' -1 month'));
        $month   = (string) input('get.month', '');
        if ($month === $prev) {
            return [strtotime($prev . '-01'), strtotime($current . '-01')];
        }

        return [strtotime($current . '-01'), time() + 86400];
    }
}
