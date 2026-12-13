<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台资金管理（由旧站 JinbidetailAction 迁移）
 */
class Finance extends Base
{
    /* ========================= 交易订单（ppdd） ========================= */

    // 出售订单（待成交）
    public function csdd()
    {
        return $this->ppddList('cslkb', 0, 'finance/csdd', '资金管理 / 出售订单', 12, 'p_user');
    }

    // 求购订单（待成交）
    public function qiugou()
    {
        return $this->ppddList('qglkb', 0, 'finance/qiugou', '资金管理 / 求购订单', 12, 'p_user');
    }

    // 交易中的订单
    public function jiaoyi()
    {
        $kw   = input('get.kw', '', 'trim');
        $query = Db::name('ppdd')->where('zt', 1);
        if ($kw !== '') {
            $query->where(function ($q) use ($kw) {
                $q->whereLike('p_user', '%' . $kw . '%')->whereOr('g_user', 'like', '%' . $kw . '%');
            });
        }
        $list = $query->order('jydate', 'desc')->paginate([
            'list_rows' => 50,
            'query'     => request()->get(),
        ]);

        return $this->fetch('finance/jiaoyi', [
            'title' => '资金管理 / 交易中的订单',
            'rows'  => $list->items(),
            'page'  => $list->render(),
            'kw'    => $kw,
        ]);
    }

    // 求购完成订单
    public function jywc()
    {
        return $this->ppddList('qglkb', 2, 'finance/jywc', '资金管理 / 求购完成订单', 50, 'p_user');
    }

    // 出售完成订单
    public function cswc()
    {
        return $this->ppddList('cslkb', 2, 'finance/cswc', '资金管理 / 出售完成订单', 12, 'p_user');
    }

    protected function ppddList($datatype, $zt, $view, $title, $rowsPerPage, $searchField)
    {
        $kw    = input('get.kw', '', 'trim');
        $query = Db::name('ppdd')->where('datatype', $datatype)->where('zt', $zt);
        if ($kw !== '') {
            $query->whereLike($searchField, '%' . $kw . '%');
        }
        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => $rowsPerPage,
            'query'     => request()->get(),
        ]);

        return $this->fetch($view, [
            'title' => $title,
            'rows'  => $list->items(),
            'page'  => $list->render(),
            'kw'    => $kw,
        ]);
    }

    // 撤销出售订单并退回冻结金币
    public function csddDel()
    {
        $id = input('get.id', 0, 'intval');
        $vo = Db::name('ppdd')->where('id', $id)->find();
        if (!$vo) {
            return $this->back('订单不存在');
        }
        $user = $vo['p_user'];
        $member = Db::name('member')->where('username', $user)->find();
        if (!$member) {
            return $this->back('会员不存在：' . $user);
        }
        $frozen = (float) $member['qjinbi'];

        Db::transaction(function () use ($id, $user, $frozen) {
            Db::name('member')->where('username', $user)->inc('jinbi', $frozen)->dec('qjinbi', $frozen)->update();
            Db::name('ppdd')->where('id', $id)->delete();
        });

        return $this->ok('删除成功，已退回冻结金币 ' . $frozen, '/index.php/admin/finance/csdd');
    }

    // 删除求购订单
    public function qiugouDel()
    {
        $id = input('get.id', 0, 'intval');
        if (!$id || !Db::name('ppdd')->where('id', $id)->find()) {
            return $this->back('订单不存在');
        }
        Db::name('ppdd')->where('id', $id)->delete();
        return $this->ok('删除成功', '/index.php/admin/finance/qiugou');
    }

    // 删除已完成订单
    public function jywcDel()
    {
        $id = input('get.id', 0, 'intval');
        if (!$id || !Db::name('ppdd')->where('id', $id)->find()) {
            return $this->back('订单不存在');
        }
        Db::name('ppdd')->where('id', $id)->delete();
        return $this->ok('删除成功', '/index.php/admin/finance/jywc');
    }

    /* ========================= 投诉订单 ========================= */

    public function report_order()
    {
        $pid   = input('get.pid', 0, 'intval');
        $query = Db::name('tousu')->alias('a')
            ->leftJoin('member b', 'a.user = b.username')
            ->leftJoin('member c', 'a.buser = c.username')
            ->field('a.*,b.id as user_id,c.id as buser_id');
        if ($pid) {
            $query->where('a.pid', $pid);
        }
        $list = $query->order('a.id', 'desc')->paginate([
            'list_rows' => 30,
            'query'     => request()->get(),
        ]);

        return $this->fetch('finance/report_order', [
            'title' => '资金管理 / 投诉中的订单',
            'rows'  => $list->items(),
            'page'  => $list->render(),
            'pid'   => $pid,
        ]);
    }

    /* ========================= 金币明细 ========================= */

    // SUBY 明细
    public function jinbi()
    {
        $kw   = input('get.kw', '', 'trim');
        $type = input('get.type', '-1', 'trim');

        $query = Db::name('jinbidetail');
        if ($kw !== '') {
            $query->whereLike('member', '%' . $kw . '%');
        }
        if ($type !== '-1' && $type !== '') {
            $query->where('type', (int) $type);
        }
        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => 20,
            'query'     => request()->get(),
        ]);

        return $this->fetch('finance/jinbi', [
            'title' => '资金管理 / SUBY 明细',
            'rows'  => $list->items(),
            'page'  => $list->render(),
            'kw'    => $kw,
            'type'  => $type,
        ]);
    }

    // 冻结钱包明细
    public function qjinbi()
    {
        return $this->simpleDetail('qjinbidetail', 'finance/qjinbi', '资金管理 / 冻结钱包明细');
    }

    // 转账管理
    public function point()
    {
        return $this->simpleDetail('pointdetail', 'finance/point', '资金管理 / 转账管理');
    }

    protected function simpleDetail($table, $view, $title)
    {
        $kw    = input('get.kw', '', 'trim');
        $query = Db::name($table);
        if ($kw !== '') {
            $query->whereLike('member', '%' . $kw . '%');
        }
        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => 15,
            'query'     => request()->get(),
        ]);

        return $this->fetch($view, [
            'title' => $title,
            'rows'  => $list->items(),
            'page'  => $list->render(),
            'kw'    => $kw,
        ]);
    }

    /* ========================= 充值管理 ========================= */

    public function paylist()
    {
        $kw    = input('get.kw', '', 'trim');
        $start = input('get.start_time', '', 'trim');
        $end   = input('get.end_time', '', 'trim');

        $query = Db::name('member_recharge');
        if ($kw !== '') {
            $uid = Db::name('member')->where('username', $kw)->value('id');
            $query->where('user_id', $uid ?: 0);
        }
        if ($start !== '') {
            $query->where('add_time', '>=', strtotime($start));
        }
        if ($end !== '') {
            $query->where('add_time', '<=', strtotime($end . ' 23:59:59'));
        }
        $list = $query->order('add_time', 'desc')->paginate([
            'list_rows' => 50,
            'query'     => request()->get(),
        ]);

        $rows = $list->items();
        if ($rows) {
            $names = Db::name('member')->whereIn('id', array_column($rows, 'user_id'))->column('username', 'id');
            foreach ($rows as &$v) {
                $v['username'] = $names[$v['user_id']] ?? '';
            }
            unset($v);
        }

        return $this->fetch('finance/paylist', [
            'title' => '资金管理 / 充值管理',
            'rows'  => $rows,
            'page'  => $list->render(),
            'kw'    => $kw,
            'start' => $start,
            'end'   => $end,
        ]);
    }

    // 充值审核：status=1 通过入账，2 拒绝
    public function payAudit()
    {
        $rid    = input('get.r_id', 0, 'intval');
        $status = (int) input('get.status', 0);
        if (!in_array($status, [1, 2], true)) {
            return $this->back('参数错误');
        }
        $info = Db::name('member_recharge')->where('r_id', $rid)->find();
        if (!$info) {
            return $this->back('充值记录不存在');
        }
        if ((int) $info['status'] !== 0) {
            return $this->back('该充值已处理');
        }
        if ($status === 2) {
            Db::name('member_recharge')->where('r_id', $rid)->update(['status' => 2]);
            return $this->ok('已拒绝该充值', '/index.php/admin/finance/paylist');
        }

        $member = Db::name('member')->where('id', $info['user_id'])->find();
        if (!$member) {
            return $this->back('会员不存在');
        }

        Db::transaction(function () use ($member, $info, $rid) {
            Db::name('member')->where('id', $member['id'])->inc('jinbi', $info['gbc'])->update();
            add_jinbi_log($member['username'], (float) $info['gbc'], '充值', 1, 5);
            Db::name('member_recharge')->where('r_id', $rid)->update(['status' => 1]);
        });

        return $this->ok('审核通过，已为 ' . $member['username'] . ' 入账 ' . $info['gbc'], '/index.php/admin/finance/paylist');
    }

    /* ========================= 零售申请（paydetail） ========================= */

    public function retailList()
    {
        $kw     = input('get.kw', '', 'trim');
        $status = input('get.status', '', 'trim');
        $start  = input('get.start_time', '', 'trim');
        $end    = input('get.end_time', '', 'trim');

        $query = Db::name('paydetail');
        if ($kw !== '') {
            $query->where('member', $kw);
        }
        if ($status !== '') {
            $query->where('status', (int) $status);
        }
        if ($start !== '') {
            $query->where('addtime', '>=', strtotime($start));
        }
        if ($end !== '') {
            $query->where('addtime', '<=', strtotime($end . ' 23:59:59'));
        }
        $list = $query->order('id desc')->paginate([
            'list_rows' => 50,
            'query'     => request()->get(),
        ]);
        $rows = $list->items();
        foreach ($rows as &$v) {
            $v['addtime_text'] = $v['addtime'] ? date('Y-m-d H:i:s', (int) $v['addtime']) : '';
        }
        unset($v);

        return $this->fetch('finance/retaillist', [
            'title'  => '资金管理 / 零售申请',
            'rows'   => $rows,
            'page'   => $list->render(),
            'kw'     => $kw,
            'status' => $status,
            'start'  => $start,
            'end'    => $end,
        ]);
    }

    // 零售审核：status=2 通过（按 LINGSHOU 比例发零售奖），1 拒绝
    public function retailAudit()
    {
        if (!request()->isPost()) {
            return $this->back('请求方式错误');
        }
        $id     = (int) input('post.id', 0);
        $status = (int) input('post.status', 0);
        $remark = trim((string) input('post.remark', ''));
        if (!in_array($status, [1, 2], true)) {
            return $this->back('参数错误');
        }
        $info = Db::name('paydetail')->where('id', $id)->find();
        if (!$info) {
            return $this->back('零售申请不存在');
        }
        if ((int) $info['status'] !== 0) {
            return $this->back('该申请已处理');
        }
        if ($remark === '') {
            $remark = $status === 2 ? '审核通过' : '审核拒绝';
        }

        Db::transaction(function () use ($info, $id, $status, $remark) {
            Db::name('paydetail')->where('id', $id)->update(['status' => $status, 'remark' => $remark]);
            if ($status === 2) {
                $rate = (float) config('pco.LINGSHOU');
                if ($rate > 0) {
                    $reward = round((float) $info['amount'] * 0.01 * $rate, 2);
                    if ($reward > 0) {
                        Db::name('member')->where('username', $info['member'])->inc('jinbi', $reward)->update();
                        add_jinbi_log($info['member'], $reward, '零售奖', 1, 5);
                    }
                }
                // 保证金金额（默认 18 元）审核通过后自动标记为已缴纳
                if (round((float) $info['amount'], 2) === 18.00) {
                    Db::name('member')->where('username', $info['member'])->where('bzjstatus', 0)->update(['bzjstatus' => 1]);
                }
            }
        });

        return $this->ok('处理完成', '/index.php/admin/finance/retailList');
    }

    /* ========================= 提现管理 ========================= */

    public function emoneyWithdraw()
    {
        $account = input('get.account', '', 'trim');
        $start   = input('get.start_time', '', 'trim');
        $end     = input('get.end_time', '', 'trim');

        $query = Db::name('emoneydetail');
        if ($account !== '') {
            $query->where('member', $account);
        }
        if ($start !== '') {
            $query->where('addtime', '>=', strtotime($start));
        }
        if ($end !== '') {
            $query->where('addtime', '<=', strtotime($end . ' 23:59:59'));
        }
        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => 10,
            'query'     => request()->get(),
        ]);

        return $this->fetch('finance/emoney', [
            'title'   => '资金管理 / 提现管理',
            'rows'    => $list->items(),
            'page'    => $list->render(),
            'account' => $account,
            'start'   => $start,
            'end'     => $end,
        ]);
    }

    public function emoneyForm()
    {
        $id = input('get.id', 0, 'intval');
        $vo = Db::name('emoneydetail')->where('id', $id)->find();
        if (!$vo) {
            return $this->back('提现记录不存在');
        }

        return $this->fetch('finance/emoney_form', [
            'title' => '资金管理 / 提现审核',
            'vo'    => $vo,
        ]);
    }

    // 提现审核：status=2 通过打款，3 拒绝并退回冻结佣金
    public function emoneyHandle()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/finance/emoneyWithdraw');
        }
        $id     = (int) input('post.id', 0);
        $status = (int) input('post.status', 0);
        if (!in_array($status, [2, 3], true)) {
            return $this->back('请选择处理结果');
        }
        $vo = Db::name('emoneydetail')->where('id', $id)->find();
        if (!$vo) {
            return $this->back('提现记录不存在');
        }
        if ((string) $vo['type'] !== '0') {
            return $this->back('该提现已处理');
        }

        Db::transaction(function () use ($vo, $status, $id) {
            // 拒绝时退回已冻结的佣金（通过则已实际打款，不再退回）
            if ($status === 3) {
                Db::name('member')->where('username', $vo['member'])->inc('yj', $vo['koujinbi'])->update();
            }
            Db::name('emoneydetail')->where('id', $id)->update(['type' => (string) $status]);
        });

        return $this->ok($status === 2 ? '提现已通过' : '提现已拒绝', '/index.php/admin/finance/emoneyWithdraw');
    }
}
