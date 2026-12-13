<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 前台钱包/资产：首页、佣金提现、提现记录、佣金明细（由旧站 Index:Emoney 迁移）
 */
class Emoney
{
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    /* ========================= 首页 ========================= */

    public function shouye()
    {
        $list = Db::name('announce')->where('tid', 3)->order('id', 'desc')->select()->toArray();
        foreach ($list as &$vo) {
            $vo['date_text'] = date('Y-m-d', (int) $vo['addtime']);
        }
        unset($vo);

        $banners = Db::name('banner')->order('sort', 'desc')->select()->toArray();

        return view('emoney/shouye', [
            'list'        => $list,
            'banner_list' => $banners,
        ]);
    }

    /* ========================= 交易中心 ========================= */

    public function index()
    {
        if (!config('pco.jy_open')) {
            return $this->alert('交易中心未开放！', '/index.php/index/index/index');
        }
        $jyTime = (string) config('pco.jy_time');
        if ($jyTime !== '') {
            $arr   = explode('-', $jyTime);
            $start = strtotime(date('Y-m-d ' . $arr[0]));
            $end   = strtotime(date('Y-m-d ' . $arr[1]));
            if (time() < $start || time() > $end) {
                return $this->alert('交易中心开放时间为' . $jyTime, '/index.php/index/index/index');
            }
        }

        $member = current_member();
        if ((int) $member['level'] === 0) {
            return $this->alert('请先完善个人资料提交系统审核！', '/index.php/index/personal_set/myInfo');
        }
        if ((int) $member['checkstatus'] === 2) {
            return $this->alert('账户信息审核失败，请先完善个人资料提交系统审核！', '/index.php/index/personal_set/myInfo');
        }

        $pMobile = trim((string) input('get.p_id', ''));
        $pId     = $pMobile === '' ? 0 : (int) Db::name('member')->where('mobile', $pMobile)->value('id');

        $buyQuery = Db::name('ppdd')->where('datatype', 'qglkb')->whereIn('zt', [0, 1]);
        $sellQuery = Db::name('ppdd')->where('datatype', 'cslkb')->whereIn('zt', [0, 1]);
        if ($pId) {
            $buyQuery->where('p_id', $pId);
            $sellQuery->where('p_id', $pId);
        }
        $buyList  = $buyQuery->order('zt asc, danjia desc')->select()->toArray();
        $sellList = $sellQuery->order('zt asc, danjia desc')->select()->toArray();
        foreach ($buyList as &$vo) {
            $vo['p_user_text'] = $this->maskPhone($vo['p_user']);
            $vo['group_text']  = $this->groupName($vo['p_level']);
        }
        unset($vo);
        foreach ($sellList as &$vo) {
            $vo['p_user_text'] = $this->maskPhone($vo['p_user']);
            $vo['group_text']  = $this->groupName($vo['p_level']);
        }
        unset($vo);

        $gao = (float) config('pco.max_danjia');
        $di  = (float) config('pco.min_danjia');
        $lastPrice = Db::name('date')->order('id desc')->value('price');
        $fu = $di > 0 ? number_format(($gao / $di - 1) * 100, 2, '.', '') : '0.00';

        $dayStart = date('Y-m-d 00:00:00');
        $dayEnd   = date('Y-m-d 23:59:59');
        $liang = (float) Db::name('ppdd')->where('jydate', '>', $dayStart)->where('jydate', '<', $dayEnd)->sum('lkb');
        $liang += (float) Db::name('jyl')->order('id desc')->value('num');

        // 昨收
        $yTs      = strtotime('-1 days');
        $zuoshou  = Db::name('date')->where('date', '>', (string) strtotime(date('Y-m-d 00:00:00', $yTs)))
            ->where('date', '<', (string) strtotime(date('Y-m-d 23:59:59', $yTs)))
            ->order('id desc')->value('price');
        // 今开 / 今日最高最低
        $todayTs = strtotime(date('Y-m-d'));
        $jinkai  = Db::name('date')->where('date', '>=', (string) $todayTs)->where('date', '<', (string) strtotime($dayEnd))
            ->order('id asc')->value('price');
        $jrzg = Db::name('date')->where('date', '>=', (string) $todayTs)->where('date', '<', (string) strtotime($dayEnd))->max('price');
        $jrzd = Db::name('date')->where('date', '>=', (string) $todayTs)->where('date', '<', (string) strtotime($dayEnd))->min('price');

        // 当日行情快照
        $rxpan = Db::name('ridate')->where('date', (string) $todayTs)->find();
        if (!$rxpan) {
            Db::name('ridate')->insert([
                'jinkai'  => (string) $jinkai,
                'zuoshou' => (string) $zuoshou,
                'jrzg'    => (string) $jrzg,
                'jrzd'    => (string) $jrzd,
                'date'    => (string) $todayTs,
            ]);
        } else {
            if ((float) $rxpan['jrzg'] < (float) $jrzg) {
                Db::name('ridate')->where('date', (string) $todayTs)->update(['jrzg' => (string) $jrzg]);
            }
            if ((float) $rxpan['jrzd'] > (float) $jrzd) {
                Db::name('ridate')->where('date', (string) $todayTs)->update(['jrzd' => (string) $jrzd]);
            }
        }

        return view('emoney/index', [
            'level'   => (int) $member['level'],
            'gao'     => $gao,
            'di'      => $di,
            'zuihou'  => $lastPrice,
            'liang'   => $liang,
            'fu'      => $fu,
            'list'    => $buyList,
            'lists'   => $sellList,
            'zuoshou' => $zuoshou,
            'jinkai'  => $jinkai,
            'jrzg'    => $jrzg,
            'jrzd'    => $jrzd,
            'mymobile' => (string) $member['mobile'],
        ]);
    }

    public function getgp()
    {
        $start = strtotime(date('Y-m-d 00:00:00'));
        $end   = strtotime(date('Y-m-d 23:59:59'));
        $rows  = Db::name('date')->where('date', '>', (string) $start)->where('date', '<', (string) $end)
            ->field('date,price')->select()->toArray();

        return json($rows);
    }

    public function getgps()
    {
        return json(Db::name('ridate')->order('id asc')->select()->toArray());
    }

    public function huilv()
    {
        $val = (float) input('get.huilv', 0);

        return json([
            'rmb' => $val * (float) config('pco.rmb_hl'),
            'btc' => $val * (float) config('pco.btc_hl'),
        ]);
    }

    /* ========================= 挂单 ========================= */

    public function myjiaoyis()
    {
        $price = (float) input('post.price', 0);
        $lkb   = (float) input('post.lkb', 0);
        $zdjy  = trim((string) input('post.zdjy', ''));
        $bei   = (float) config('pco.bsbei');

        if ($bei > 0 && ($lkb < $bei || fmod($lkb, $bei) != 0)) {
            return json(['status' => 2, 'info' => '交易数量必须为' . config('pco.bsbei') . '的倍数']);
        }
        if ($lkb > (float) config('pco.max_qglkb')) {
            return json(['status' => 2, 'info' => '最大交易数量为' . config('pco.max_qglkb')]);
        }
        if ($price < (float) config('pco.min_danjia') || $price > (float) config('pco.max_danjia')) {
            return json(['status' => 2, 'info' => '交易单价最低：' . config('pco.min_danjia') . '美元，最高：' . config('pco.max_danjia') . '美元']);
        }

        $member = current_member();
        if ((int) $member['level'] === 0) {
            return json(['status' => 2, 'info' => '交易前请先到个人资料完善个人信息']);
        }

        Db::name('ppdd')->insert([
            'p_id'     => $member['id'],
            'p_user'   => $member['username'],
            'jb'       => $price * $lkb,
            'lkb'      => $lkb,
            'date'     => date('Y-m-d H:i:s'),
            'p_name'   => $member['nickname'],
            'p_level'  => $member['level'],
            'danjia'   => $price,
            'datatype' => 'qglkb',
            'zdjyr'    => $zdjy,
            'zt'       => 0,
            'ts_zt'    => 0,
        ]);

        return json(['status' => 1, 'info' => '订单已成功发送至交易大厅。']);
    }

    public function cslkb()
    {
        $price = (float) input('post.price', 0);
        $lkb   = (float) input('post.lkb', 0);
        $zdjy  = trim((string) input('post.zdjy', ''));

        $member = current_member();
        $zd     = null;
        if ($zdjy !== '') {
            $zd = Db::name('member')->where('username', $zdjy)->whereOr('id', $zdjy)->find();
        }
        if ((int) $member['level'] > 0 && $zdjy !== '') {
            if (!$zd) {
                return json(['status' => 2, 'info' => '指定交易人不存在']);
            }
            $zdzt = Db::name('ppdd')->whereIn('zt', [0, 1])
                ->where(function ($q) use ($zdjy) {
                    $q->where('p_user', $zdjy)->whereOr('g_user', $zdjy)->whereOr('p_id', $zdjy)->whereOr('g_id', $zdjy);
                })->find();
            if ($zdzt) {
                return json(['status' => 2, 'info' => '指定交易人有尚未完成的订单']);
            }
        }

        if ($zdjy === '') {
            $bei = (float) config('pco.bsbei');
            if ($bei > 0 && ($lkb < $bei || fmod($lkb, $bei) != 0)) {
                return json(['status' => 2, 'info' => '交易数量必须为' . config('pco.bsbei') . '的倍数']);
            }
            if ($lkb > (float) config('pco.max_cslkb')) {
                return json(['status' => 2, 'info' => '最大交易数量为' . config('pco.max_cslkb')]);
            }
            if ($lkb < (float) config('pco.min_cslkb')) {
                return json(['status' => 2, 'info' => '最小交易数量为' . config('pco.min_cslkb')]);
            }
        }

        // 可卖总量：矿机限售 × 持有数量 × 等级比例
        $xs = Db::name('product')->whereIn('id', [1, 2, 4, 5, 6, 9])->column('xianshou', 'id');
        $ko = Db::name('order')->where('user', $member['username'])->where('zt', 1)
            ->field('sid, count(*) as num')->group('sid')->select()->toArray();
        $numBySid = [];
        foreach ($ko as $row) {
            $numBySid[(int) $row['sid']] = (int) $row['num'];
        }
        $csbl = (float) Db::name('member_group')->where('level', $member['level'])->value('csbl');
        $kmze = 0;
        foreach ([1, 2, 4, 5, 6, 9] as $sid) {
            $kmze += (isset($numBySid[$sid]) ? $numBySid[$sid] : 0) * (float) (isset($xs[$sid]) ? $xs[$sid] : 0);
        }
        $kmze *= $csbl;

        $dayStart = date('Y-m-d 00:00:00');
        $dayEnd   = date('Y-m-d 23:59:59');
        $cslkbsl = (float) Db::name('ppdd')->where('p_user', $member['username'])->where('datatype', 'cslkb')
            ->where('date', '>', $dayStart)->where('date', '<', $dayEnd)->sum('lkb');
        $qglkbsl = (float) Db::name('ppdd')->where('g_user', $member['username'])->where('datatype', 'qglkb')
            ->where('date', '>', $dayStart)->where('date', '<', $dayEnd)->sum('lkb');
        $ymkbsl = $cslkbsl + $qglkbsl;
        $kmkbsl = $kmze - $ymkbsl;

        $shouxu = (float) Db::name('member_group')->where('level', $member['level'])->value('shouxu');
        $totalprice = $lkb + $lkb * $shouxu;

        if ($totalprice > $kmkbsl) {
            return json(['status' => 2, 'info' => '您当前所持有的矿机每天最多可出售' . $kmze . '个币,今天已经出售' . $ymkbsl . '个币!']);
        }
        if ($totalprice > (float) $member['jinbi']) {
            return json(['status' => 2, 'info' => '您的余额不足']);
        }
        if ($zdjy === '' && ($price < (float) config('pco.min_danjia') || $price > (float) config('pco.max_danjia'))) {
            return json(['status' => 2, 'info' => '交易单价最低：' . config('pco.min_danjia') . '美元，最高：' . config('pco.max_danjia') . '美元']);
        }
        if ((int) $member['level'] === 0) {
            return json(['status' => 2, 'info' => '未审核会员不能操作！']);
        }

        // 直推人数 / 购买单数限制
        $ztrs = Db::name('member')->where('parent', $member['username'])->where('checkstatus', 3)->count();
        if ($ztrs < (int) config('pco.min_zhitui')) {
            return json(['status' => 2, 'info' => '直推15人或15人以上才可以出售!']);
        }
        $yqddje = (float) config('pco.min_buyje');
        $dds1 = Db::name('ppdd')->where('p_user', $member['username'])->where('datatype', 'qglkb')->where('zt', 2)->where('lkb', '>', $yqddje)->count();
        $dds2 = Db::name('ppdd')->where('g_user', $member['username'])->where('datatype', 'cslkb')->where('zt', 2)->where('lkb', '>', $yqddje)->count();
        if (($dds1 + $dds2) < (int) config('pco.min_buy')) {
            return json(['status' => 2, 'info' => '必须在交易大厅购买' . config('pco.min_buy') . '单并且数量大于' . config('pco.min_buyje') . '才可以出售!']);
        }

        $maxSell = (int) config('pco.max_sell');
        if ($maxSell > 0) {
            $sellCnt = Db::name('ppdd')->where('p_user', $member['username'])->where('datatype', 'cslkb')
                ->where('date', '>', $dayStart)->where('date', '<', $dayEnd)->count();
            $buyCnt = Db::name('ppdd')->where('g_user', $member['username'])->where('datatype', 'qglkb')
                ->where('date', '>', $dayStart)->where('date', '<', $dayEnd)->count();
            if (($sellCnt + $buyCnt) >= $maxSell) {
                return json(['status' => 2, 'info' => '每天只允许卖出' . $maxSell . '笔']);
            }
        }

        Db::startTrans();
        try {
            Db::name('member')->where('id', $member['id'])->dec('jinbi', $totalprice)->update();
            add_jinbi_log($member['username'], $totalprice, ' 卖出挂单', 0);
            Db::name('member')->where('id', $member['id'])->inc('qjinbi', $totalprice)->update();
            add_qjinbi_log($member['username'], $totalprice, ' 卖出挂单', 1);

            $orderId = Db::name('ppdd')->insertGetId([
                'p_id'     => $member['id'],
                'p_user'   => $member['username'],
                'jb'       => $price * $lkb,
                'lkb'      => $lkb,
                'date'     => date('Y-m-d H:i:s'),
                'p_name'   => $member['nickname'],
                'p_level'  => $member['level'],
                'danjia'   => $price,
                'datatype' => 'cslkb',
                'zdjyr'    => $zdjy,
                'zt'       => 0,
                'ts_zt'    => 0,
            ]);

            if ($zdjy !== '' && $zd) {
                Db::name('ppdd')->where('id', $orderId)->update([
                    'zt'      => 1,
                    'jydate'  => date('Y-m-d H:i:s'),
                    'g_name'  => $zd['nickname'],
                    'g_user'  => $zd['username'],
                    'g_level' => $zd['level'],
                    'g_id'    => $zd['id'],
                ]);
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return json(['status' => 2, 'info' => '挂单失败，请重试']);
        }

        return json(['status' => 1, 'info' => '订单已成功发送至交易大厅。']);
    }

    /**
     * 立即买入（匹配卖单）
     */
    public function lksc()
    {
        $id     = (int) input('get.id', 0);
        $member = current_member();
        $order  = Db::name('ppdd')->where('id', $id)->find();
        if (!$order) {
            return json(['status' => 2, 'msg' => '订单不存在']);
        }
        if ((int) $member['level'] === 0) {
            return json(['status' => 2, 'msg' => '交易前请先到个人资料完善个人信息']);
        }
        if ((string) $order['zdjyr'] !== '' && $order['zdjyr'] !== $member['username']) {
            return json(['status' => 2, 'msg' => '该订单已有指定交易人']);
        }
        $mine = Db::name('ppdd')->whereIn('zt', [0, 1])
            ->where(function ($q) use ($member) {
                $q->where('p_user', $member['username'])->whereOr('g_user', $member['username']);
            })->find();
        if ($mine) {
            return json(['status' => 2, 'msg' => '你还有未完成交易的订单。']);
        }
        if ($order['p_user'] === $member['username']) {
            return json(['status' => 2, 'msg' => '您不能购买自己出售的 。']);
        }
        if ((int) $order['zt'] === 1) {
            return json(['status' => 2, 'msg' => '对方正在交易中。']);
        }
        if ((int) $order['zt'] === 2) {
            return json(['status' => 2, 'msg' => '对方交易已完成。']);
        }

        Db::name('ppdd')->where('id', $id)->update([
            'zt'      => 1,
            'jydate'  => date('Y-m-d H:i:s'),
            'g_name'  => $member['nickname'],
            'g_user'  => $member['username'],
            'g_level' => $member['level'],
            'g_id'    => $member['id'],
        ]);

        return json(['status' => 1, 'msg' => '匹配成功，请到我的交易中查看详情']);
    }

    /**
     * 卖出到买家的求购单
     */
    public function chushou()
    {
        $id     = (int) input('get.id', 0);
        $member = current_member();
        $order  = Db::name('ppdd')->where('id', $id)->find();
        if (!$member || !$order) {
            return json(['status' => 2, 'msg' => '订单不存在']);
        }
        if ((int) $member['level'] === 0) {
            return json(['status' => 2, 'msg' => '交易前请先到个人资料完善个人信息']);
        }

        $ztrs = Db::name('member')->where('parent', $member['username'])->where('checkstatus', 3)->count();
        if ($ztrs < (int) config('pco.min_zhitui')) {
            return json(['status' => 2, 'msg' => '直推15人或15人以上才可以出售!']);
        }
        $yqddje = (float) config('pco.min_buyje');
        $dds1 = Db::name('ppdd')->where('p_user', $member['username'])->where('datatype', 'qglkb')->where('zt', 2)->where('lkb', '>', $yqddje)->count();
        $dds2 = Db::name('ppdd')->where('g_user', $member['username'])->where('datatype', 'cslkb')->where('zt', 2)->where('lkb', '>', $yqddje)->count();
        if (($dds1 + $dds2) < (int) config('pco.min_buy')) {
            return json(['status' => 2, 'msg' => '必须在交易大厅购买' . config('pco.min_buy') . '单并且数量大于' . config('pco.min_buyje') . '才可以出售!']);
        }
        $maxSell = (int) config('pco.max_sell');
        if ($maxSell > 0) {
            $dayStart = date('Y-m-d 00:00:00');
            $dayEnd   = date('Y-m-d 23:59:59');
            $cnt = Db::name('ppdd')->where('p_user', $member['username'])->where('datatype', 'cslkb')
                ->where('date', '>', $dayStart)->where('date', '<', $dayEnd)->count()
                + Db::name('ppdd')->where('g_user', $member['username'])->where('datatype', 'qglkb')
                ->where('date', '>', $dayStart)->where('date', '<', $dayEnd)->count();
            if ($cnt >= $maxSell) {
                return json(['status' => 2, 'msg' => '每天只允许卖出' . $maxSell . '笔']);
            }
        }

        // 可卖额度
        $xs = Db::name('product')->whereIn('id', [1, 2, 3, 4, 5, 6])->column('xianshou', 'id');
        $ko = Db::name('order')->where('user', $member['username'])->where('zt', 1)
            ->field('sid, count(*) as num')->group('sid')->select()->toArray();
        $numBySid = [];
        foreach ($ko as $row) {
            $numBySid[(int) $row['sid']] = (int) $row['num'];
        }
        $csbl = (float) Db::name('member_group')->where('level', $member['level'])->value('csbl');
        $kmze = 0;
        foreach ([1, 2, 3, 4, 5, 6] as $sid) {
            $kmze += (isset($numBySid[$sid]) ? $numBySid[$sid] : 0) * (float) (isset($xs[$sid]) ? $xs[$sid] : 0);
        }
        $kmze *= $csbl;

        $dayStart = date('Y-m-d 00:00:00');
        $dayEnd   = date('Y-m-d 23:59:59');
        $ymkbsl = (float) Db::name('ppdd')->where('p_user', $member['username'])->where('datatype', 'cslkb')
            ->where('date', '>', $dayStart)->where('date', '<', $dayEnd)->sum('lkb')
            + (float) Db::name('ppdd')->where('g_user', $member['username'])->where('datatype', 'qglkb')
            ->where('date', '>', $dayStart)->where('date', '<', $dayEnd)->sum('lkb');
        $kmkbsl = $kmze - $ymkbsl;

        $shouxu = (float) Db::name('member_group')->where('level', $member['level'])->value('shouxu');
        $totalprice = (float) $order['lkb'] + (float) $order['lkb'] * $shouxu;

        if ($totalprice > $kmkbsl) {
            return json(['status' => 2, 'msg' => '您当前所持有的矿机每天最多可出售' . $kmze . '个币,今天已经出售' . $ymkbsl . '个币!']);
        }
        if ((float) $member['jinbi'] < $totalprice) {
            return json(['status' => 2, 'msg' => '你的账户余额不足']);
        }
        if ($order['p_user'] === $member['username']) {
            return json(['status' => 2, 'msg' => '您不能出售币到自己的账户']);
        }
        if ((int) $order['zt'] === 1) {
            return json(['status' => 2, 'msg' => '对方正在交易中。']);
        }
        if ((int) $order['zt'] === 2) {
            return json(['status' => 2, 'msg' => '对方交易已完成。']);
        }

        Db::startTrans();
        try {
            Db::name('ppdd')->where('id', $id)->update([
                'zt'      => 1,
                'jydate'  => date('Y-m-d H:i:s'),
                'g_name'  => $member['nickname'],
                'g_user'  => $member['username'],
                'g_level' => $member['level'],
                'g_id'    => $member['id'],
            ]);
            Db::name('member')->where('id', $member['id'])->dec('jinbi', $totalprice)->update();
            add_jinbi_log($member['username'], $totalprice, '交易市场下单扣除', 0);
            Db::name('member')->where('id', $member['id'])->inc('qjinbi', $totalprice)->update();
            add_qjinbi_log($member['username'], $totalprice, '交易市场下单', 1);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return json(['status' => 2, 'msg' => '匹配失败，请重试']);
        }

        return json(['status' => 1, 'msg' => '匹配成功，请到我的交易中查看详情']);
    }

    /* ========================= 我的交易 ========================= */

    public function myjiaoyi()
    {
        $member  = current_member();
        $name    = $member['username'];

        $buyList  = Db::name('ppdd')->where('p_user', $name)->where('zt', 0)->where('datatype', 'qglkb')->select()->toArray();
        $sellList = Db::name('ppdd')->where('p_user', $name)->where('zt', 0)->where('datatype', 'cslkb')->select()->toArray();

        $active = Db::name('ppdd')->where('zt', 1)->where(function ($q) use ($name) {
            $q->where('p_user', $name)->whereOr('g_user', $name);
        })->select()->toArray();

        $tp = 2;
        foreach ($active as $row) {
            if (!empty($row['imagepath'])) {
                $tp = 1;
                break;
            }
        }

        $pager = Db::name('ppdd')->where('zt', 2)->where(function ($q) use ($name) {
            $q->where('p_user', $name)->whereOr('g_user', $name);
        })->order('jydate desc')->paginate(['list_rows' => 30, 'query' => request()->get()]);

        $history = $pager->items();
        foreach ($history as &$vo) {
            $vo['date_text'] = $vo['jydate'] ? date('Y-m-d', strtotime($vo['jydate'])) : '';
        }
        unset($vo);

        return view('emoney/myjiaoyi', [
            'list'     => $buyList,
            'cslkb'    => $sellList,
            'lists'    => $active,
            'tp'       => $tp,
            'ts'       => empty($active) ? 1 : 0,
            'oob'      => $history,
            'page'     => $pager->render(),
            'username' => $name,
            'p'        => (string) input('get.p', ''),
        ]);
    }

    public function gettime()
    {
        $member = current_member();
        $order  = Db::name('ppdd')->where('zt', 1)->where(function ($q) use ($member) {
            $q->where('p_user', $member['username'])->whereOr('g_user', $member['username']);
        })->find();

        $time = $order ? strtotime($order['jydate']) : 0;

        return json($time + (int) config('pco.tousu_time') * 3600);
    }

    public function tousu()
    {
        $id   = (int) input('get.id', 0);
        $text = trim((string) input('get.txt', ''));
        $member = current_member();
        $order  = Db::name('ppdd')->where('id', $id)->find();
        if (!$order) {
            return json('订单不存在');
        }
        $exists = Db::name('tousu')->where('pid', $id)->find();
        if ($exists && $exists['user'] === $member['username']) {
            return json('请勿重复投诉');
        }
        if ($text === '') {
            return json('投诉内容不能为空');
        }
        if ($order['p_user'] === $member['username']) {
            $buser = $order['g_user'];
        } elseif ($order['g_user'] === $member['username']) {
            $buser = $order['p_user'];
        } else {
            return json('非法操作');
        }
        Db::name('tousu')->insert([
            'text'   => $text,
            'user'   => $member['username'],
            'buser'  => $buser,
            'date'   => date('Y-m-d H:i:s'),
            'pid'    => $id,
            'zt'     => 0,
        ]);

        return json('投诉成功，等待管理员处理。。。');
    }

    public function mjxx()
    {
        return $this->tradeContact('g_user');
    }

    public function maijia()
    {
        return $this->tradeContact('p_user');
    }

    private function tradeContact($field)
    {
        $id     = (int) input('get.id', 0);
        $member = current_member();
        $order  = Db::name('ppdd')->where('id', $id)->where('zt', 1)->where(function ($q) use ($member) {
            $q->where('p_user', $member['username'])->whereOr('g_user', $member['username']);
        })->find();
        if (!$order) {
            return json('非法操作');
        }
        $user = Db::name('member')->where('username', $order[$field])->field('username,truename,alipay_voucher')->find();
        if (!$user) {
            $user = ['username' => '', 'truename' => '', 'alipay_voucher' => ''];
        }
        $user['rmb']    = (float) $order['jb'] * (float) config('pco.rmb_hl');
        $user['btc']    = (float) $order['jb'] * (float) config('pco.btc_hl');
        $user['meiyuan'] = $order['jb'];

        return json($user);
    }

    public function cktp()
    {
        $id = (int) input('get.id', 0);

        return json((string) Db::name('ppdd')->where('id', $id)->value('imagepath'));
    }

    /**
     * 上传付款凭证
     */
    public function uploadsmax()
    {
        $id     = (int) input('get.id', 0);
        $jtype  = (string) input('get.jtype', '');
        $member = current_member();
        if ($id <= 0) {
            return json(['result' => 0, 'msg' => '参数丢失']);
        }
        if ($jtype === 'qglkb') {
            $order = Db::name('ppdd')->where('id', $id)->where('p_user', $member['username'])
                ->where('zt', 1)->where('datatype', 'qglkb')->find();
        } else {
            $order = Db::name('ppdd')->where('id', $id)->where('g_user', $member['username'])
                ->where('zt', 1)->where('datatype', 'cslkb')->find();
        }
        if (!$order) {
            return json(['result' => 0, 'msg' => '订单不存在']);
        }

        $file = request()->file('photoimg');
        if (!$file) {
            return json(['result' => 0, 'msg' => '请选择要上传的图片']);
        }
        $ext = strtolower($file->getOriginalExtension());
        if (!in_array($ext, ['jpg', 'gif', 'png', 'jpeg'], true)) {
            return json(['result' => 0, 'msg' => '只能上传 jpg/gif/png 图片']);
        }
        if ($file->getSize() > 3145728) {
            return json(['result' => 0, 'msg' => '图片不能超过 3M']);
        }
        $dir = '/www/wwwroot/pco_tp8/public/Public/Uploads/pingzheng';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $saveName = date('YmdHis') . random_int(1000, 9999) . '.' . $ext;
        $file->move($dir, $saveName);
        $path = '/Public/Uploads/pingzheng/' . $saveName;

        if ($jtype === 'qglkb') {
            Db::name('ppdd')->where('id', $id)->where('p_user', $member['username'])->where('zt', 1)->update(['imagepath' => $path]);
        } else {
            Db::name('ppdd')->where('id', $id)->where('g_user', $member['username'])->where('zt', 1)->update(['imagepath' => $path]);
        }

        return json(['result' => 1, 'msg' => '上传成功']);
    }

    /* ========================= 订单操作 ========================= */

    public function qxdd()
    {
        $id     = (int) input('post.id', 0);
        $member = current_member();
        $order  = Db::name('ppdd')->where('id', $id)->where('zt', 1)->where('p_user', $member['username'])->find();
        if (!$order) {
            return json(['result' => 0, 'msg' => '订单不存在']);
        }
        $gInfo = Db::name('member')->where('id', $order['g_id'])->find();
        $sxf   = Db::name('member_group')->where('level', $gInfo ? $gInfo['level'] : 0)->value('shouxu');
        $back  = (float) $order['lkb'] + (float) $sxf * (float) $order['lkb'];

        Db::startTrans();
        try {
            Db::name('member')->where('id', $order['g_id'])->inc('jinbi', $back)->update();
            add_jinbi_log($order['g_user'], $back, '买家取消订单返回', 1);
            Db::name('member')->where('id', $order['g_id'])->dec('qjinbi', $back)->update();
            add_qjinbi_log($order['g_user'], $back, '买家取消订单扣除', 0);
            Db::name('ppdd')->where('id', $id)->delete();
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return json(['result' => 0, 'msg' => '取消失败']);
        }

        return json(['result' => 1, 'msg' => '取消成功']);
    }

    public function csqx()
    {
        $id     = (int) input('post.id', 0);
        $member = current_member();
        $order  = Db::name('ppdd')->where('id', $id)->where('zt', 1)->where('g_user', $member['username'])->find();
        if (!$order) {
            return json(['result' => 0, 'msg' => '订单不存在']);
        }
        $pInfo = Db::name('member')->where('id', $order['p_id'])->find();
        $sxf   = Db::name('member_group')->where('level', $pInfo ? $pInfo['level'] : 0)->value('shouxu');
        $back  = (float) $order['lkb'] + (float) $sxf * (float) $order['lkb'];

        Db::startTrans();
        try {
            Db::name('member')->where('id', $order['p_id'])->inc('jinbi', $back)->update();
            add_jinbi_log($order['p_user'], $back, '买家取消订单返回', 1);
            Db::name('member')->where('id', $order['p_id'])->dec('qjinbi', $back)->update();
            add_qjinbi_log($order['p_user'], $back, '买家取消订单扣除', 0);
            Db::name('ppdd')->where('id', $id)->delete();
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return json(['result' => 0, 'msg' => '取消失败']);
        }

        return json(['result' => 1, 'msg' => '取消成功']);
    }

    /**
     * 撤销卖单
     */
    public function del()
    {
        $id     = (int) input('get.id', 0);
        $member = current_member();
        $order  = Db::name('ppdd')->where('id', $id)->find();
        if (!$order || $order['p_user'] !== $member['username']) {
            return $this->alert('操作失败！', '/index.php/index/emoney/myjiaoyi');
        }
        $me = Db::name('member')->where('id', $member['id'])->find();
        $q  = (float) $me['qjinbi'];

        Db::startTrans();
        try {
            Db::name('member')->where('id', $member['id'])->inc('jinbi', $q)->update();
            add_jinbi_log($member['username'], $q, '订单撤销返还', 1);
            Db::name('member')->where('id', $member['id'])->dec('qjinbi', $q)->update();
            add_qjinbi_log($member['username'], $q, '订单撤销扣除', 0);
            Db::name('ppdd')->where('id', $id)->delete();
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->alert('取消失败！', '/index.php/index/emoney/myjiaoyi');
        }

        return $this->alert('取消成功！', '/index.php/index/emoney/myjiaoyi');
    }

    public function delqiugou()
    {
        $id     = (int) input('get.id', 0);
        $member = current_member();
        $ok = Db::name('ppdd')->where('id', $id)->where('p_user', $member['username'])->delete();

        return $this->alert($ok ? '取消成功！' : '取消失败！', '/index.php/index/emoney/myjiaoyi');
    }

    public function wancheng()
    {
        return $this->finishOrder('g_user');
    }

    public function cswancheng()
    {
        return $this->finishOrder('p_user');
    }

    private function finishOrder($role)
    {
        $id     = (int) input('get.id', 0);
        $member = current_member();
        $order  = Db::name('ppdd')->where('id', $id)->find();
        if (!$order) {
            return json(['status' => 2, 'msg' => '订单不存在']);
        }
        if ($role === 'g_user' && $order['p_user'] === $member['username']) {
            return json(['status' => 2, 'msg' => '请等待卖家确定交易。']);
        }
        if ($order[$role] !== $member['username']) {
            return json(['status' => 2, 'msg' => '无权操作该订单']);
        }

        $payer = $role === 'g_user' ? $order['g_user'] : $order['p_user'];
        $geter = $role === 'g_user' ? $order['p_user'] : $order['g_user'];
        $payMember = Db::name('member')->where('username', $payer)->find();
        $shouxu = (float) Db::name('member_group')->where('level', $payMember ? $payMember['level'] : 0)->value('shouxu');
        $payTotal = (float) $order['lkb'] + (float) $order['lkb'] * $shouxu;
        // 机器人挂单的对手方在会员表中不存在，结算时跳过该侧
        $getMember = Db::name('member')->where('username', $geter)->find();

        Db::startTrans();
        try {
            $obs = true;
            if ($payMember) {
                $obs = Db::name('member')->where('username', $payer)->dec('qjinbi', $payTotal)->update();
                add_qjinbi_log($payer, $payTotal, '交易订单完成扣除', 0);
            }
            $oob = true;
            if ($getMember) {
                $oob = Db::name('member')->where('username', $geter)->inc('jinbi', (float) $order['lkb'])->update();
                add_jinbi_log($geter, (float) $order['lkb'], '交易订单完成获得', 1);
            }
            $re = Db::name('ppdd')->where('id', $id)->update(['zt' => 2]);
            if (!$obs || !$oob || !$re) {
                throw new \RuntimeException('状态异常');
            }
            $last = Db::name('ppdd')->order('jydate desc')->find();
            Db::name('date')->insert(['date' => (string) time(), 'price' => (string) ($last ? $last['danjia'] : '')]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return json(['status' => 2, 'msg' => '订单状态异常，无法完成']);
        }

        return json(['status' => 1, 'msg' => '订单已完成。']);
    }

    /* ========================= 佣金提现 ========================= */


    public function tixian()
    {
        $member = current_member();
        $tax    = (float) config('pco.WITHDRAW_TAX');

        return view('emoney/tixian', [
            'member'   => $member,
            'yj_fmt'   => number_format((float) $member['yj'], 4, '.', ''),
            'sxf'      => $tax / 100,
            'sxfl'     => $tax,
            'tax_in'   => (int) config('pco.WITHDRAW_TAX_IN'),
            'min'      => (float) config('pco.WITHDRAW_MIN'),
            'multiple' => (float) config('pco.WITHDRAW_INT'),
            'has_pay'  => trim((string) $member['truename']) !== '' && trim((string) $member['alipay_voucher']) !== '',
        ]);
    }

    public function tixianshenqing()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/index/emoney/tixian');
        }

        $member = current_member();
        if (!$member) {
            return json(['status' => 0, 'info' => '登录已失效，请重新登录']);
        }

        $money = (int) input('post.money', 0);
        if ($money <= 0) {
            return json(['status' => 0, 'info' => '提现金额不能为0！']);
        }

        $password2 = md5((string) input('post.safe', ''));
        if ($password2 !== (string) $member['password2']) {
            return json(['status' => 0, 'info' => '对不起!二级密码不正确!']);
        }

        if (trim((string) $member['truename']) === '' || trim((string) $member['alipay_voucher']) === '') {
            return json(['status' => 0, 'info' => '请先添加收款信息!', 'url' => '/index.php/index/personal_set/myInfo']);
        }

        if ((string) config('pco.WITHDRAW_STATUS') === 'off') {
            return json(['status' => 0, 'info' => '对不起!现金提现功能暂未开放!']);
        }

        $min = (float) config('pco.WITHDRAW_MIN');
        if ($min > 0 && $money < $min) {
            return json(['status' => 0, 'info' => '您输入的提现金额小于最少提现金额，请输入至少' . $min]);
        }
        $multiple = (float) config('pco.WITHDRAW_INT');
        if ($multiple > 0 && fmod($money, $multiple) != 0) {
            return json(['status' => 0, 'info' => '您输入的提现金额必须为' . $multiple . '的整数倍']);
        }

        // 手续费
        $taxRate = (float) config('pco.WITHDRAW_TAX');
        $tax     = $taxRate > 0 ? (int) ($money * $taxRate / 100) : 0;
        $taxMin  = (float) config('pco.WITHDRAW_TAX_MIN');
        if ($tax < $taxMin) {
            $tax = (int) $taxMin;
        }
        $taxMax = (float) config('pco.WITHDRAW_TAX_MAX');
        if ($taxMax != 0 && $tax > $taxMax) {
            $tax = (int) $taxMax;
        }

        $taxIn = (int) config('pco.WITHDRAW_TAX_IN');
        $yj    = (float) $member['yj'];
        $total = $taxIn === 1 ? ($money + $tax) : $money;
        if ($total > $yj) {
            return json(['status' => 0, 'info' => '已超过您的当前额度']);
        }
        $balance = $yj - $total;

        Db::startTrans();
        try {
            Db::name('emoneydetail')->insert([
                'member'    => $member['username'],
                'mode'      => '电子币提现',
                'amount'    => -$total,
                'shouxufei' => $tax,
                'koujinbi'  => $total,
                'balance'   => $balance,
                'charge'    => $tax,
                'type'      => '0',
                'name'      => (string) $member['truename'],
                'images'    => (string) $member['alipay_voucher'],
                'remark'    => $tax > 0 ? '申请提现' . $money . '元,扣除' . $tax . '作为手续费扣除' : '申请提现' . $money . '元',
                'addtime'   => time(),
            ]);
            Db::name('member')->where('id', $member['id'])->update(['yj' => $balance]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return json(['status' => 0, 'info' => '提现失败！']);
        }

        return json(['status' => 1, 'info' => '提现申请已提交，等待审核！', 'url' => '/index.php/index/emoney/withdrawList']);
    }

    /* ========================= 提现记录 ========================= */

    public function withdrawList()
    {
        $member = current_member();
        $pager  = Db::name('emoneydetail')
            ->where('member', $member['username'])
            ->order('id', 'desc')
            ->paginate(['list_rows' => 15, 'query' => request()->get()]);

        $rows = $pager->items();
        foreach ($rows as &$vo) {
            $vo['date_text']   = date('Y-m-d', (int) $vo['addtime']);
            $vo['status_text'] = $this->typeText((string) $vo['type']);
        }
        unset($vo);

        return view('emoney/withdrawlist', [
            'rows' => $rows,
            'page' => $pager->render(),
        ]);
    }

    /* ========================= 佣金明细 ========================= */

    public function yjlist()
    {
        $member = current_member();
        $pager  = Db::name('yongjindetail')
            ->where('username', $member['username'])
            ->order('addtime', 'desc')
            ->paginate(['list_rows' => 15, 'query' => request()->get()]);

        $rows = $pager->items();
        foreach ($rows as &$vo) {
            $vo['date_text'] = date('Y-m-d', (int) $vo['addtime']);
        }
        unset($vo);

        return view('emoney/yjlist', [
            'rows' => $rows,
            'page' => $pager->render(),
        ]);
    }

    /**
     * 提现状态文案（0 待处理、1 已成功、2 已打款、3 未通过）
     */
    private function typeText($type)
    {
        switch ($type) {
            case '1':
                return '已成功';
            case '2':
                return '已打款';
            case '3':
                return '未通过';
            default:
                return '待审核';
        }
    }

    /**
     * 手机号打码（对应旧站 yc_phone）
     */
    private function maskPhone($phone)
    {
        $phone = (string) $phone;
        if (strlen($phone) < 7) {
            return $phone;
        }

        return substr_replace($phone, '****', 3, 4);
    }

    /**
     * 会员等级名称（对应旧站 group）
     */
    private function groupName($level)
    {
        if ((int) $level === 0) {
            return '未认证';
        }

        return (string) Db::name('member_group')->where('level', $level)->value('name');
    }

    /**
     * 旧站 alert + 跳转 的等价输出
     */
    private function alert($info, $url)
    {
        $info = addslashes((string) $info);
        $url  = addslashes((string) $url);

        return '<meta charset="utf-8"><script>alert("' . $info . '");location.href="' . $url . '";</script>';
    }
}
