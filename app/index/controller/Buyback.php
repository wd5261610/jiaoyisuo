<?php
namespace app\index\controller;

use think\facade\Db;
use think\facade\Session;
use think\response\Json;

/**
 * 前台平台回购（TP8 迁移试点）
 */
class Buyback
{
    // 登录校验
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    /**
     * 回购页面
     */
    public function index()
    {
        $cfg = Db::name('buyback_config')->where('id', 1)->find();
        if (!$cfg) {
            $cfg = ['status' => 0, 'price' => 0, 'min_num' => 0, 'daily_max' => 0, 'notice' => ''];
        }
        $member = current_member();
        $todayNum = $this->todayNum($member['id']);
        $left = -1;
        if ($cfg['daily_max'] > 0) {
            $left = max(0, $cfg['daily_max'] - $todayNum);
        }
        $records = Db::name('buyback')
            ->where('uid', $member['id'])
            ->order('id', 'desc')
            ->limit(20)
            ->select()
            ->toArray();

        return view('buyback/index', [
            'cfg'       => $cfg,
            'member'    => $member,
            'today_num' => $todayNum,
            'left'      => $left,
            'records'   => $records,
        ]);
    }

    /**
     * 提交回购
     */
    public function submit(): Json
    {
        if (!request()->isPost()) {
            return json(['info' => '请求方式错误', 'status' => 0]);
        }
        $cfg = Db::name('buyback_config')->where('id', 1)->find();
        if (!$cfg || $cfg['status'] != 1) {
            return json(['info' => '平台回购暂未开放', 'status' => 0]);
        }
        $member = current_member();
        if (!$member) {
            return json(['info' => '账号不存在', 'status' => 0]);
        }
        $num = round((float) input('post.num', 0), 4);
        if ($num <= 0) {
            return json(['info' => '请输入回购数量', 'status' => 0]);
        }
        if ($cfg['min_num'] > 0 && $num < $cfg['min_num']) {
            return json(['info' => '单笔最少回购 ' . $cfg['min_num'] . ' 枚', 'status' => 0]);
        }
        if ($num > $member['jinbi']) {
            return json(['info' => '可回购余额不足，当前可用 ' . $member['jinbi'] . ' 云链', 'status' => 0]);
        }
        $todayNum = $this->todayNum($member['id']);
        if ($cfg['daily_max'] > 0 && ($todayNum + $num) > $cfg['daily_max']) {
            $left = max(0, $cfg['daily_max'] - $todayNum);
            return json(['info' => '超出每日回购上限，今日还可回购 ' . $left . ' 枚', 'status' => 0]);
        }
        $amount = round($num * $cfg['price'], 4);
        if ($amount <= 0) {
            return json(['info' => '回购金额异常', 'status' => 0]);
        }

        Db::startTrans();
        try {
            // 扣币、加可提现余额
            Db::name('member')->where('id', $member['id'])->dec('jinbi', $num)->update();
            Db::name('member')->where('id', $member['id'])->inc('yj', $amount)->update();
            $newYj = Db::name('member')->where('id', $member['id'])->value('yj');

            // 回购记录
            Db::name('buyback')->insert([
                'uid'      => $member['id'],
                'username' => $member['username'],
                'num'      => $num,
                'price'    => $cfg['price'],
                'amount'   => $amount,
                'addtime'  => time(),
                'status'   => 1,
            ]);

            // 币种流水
            add_jinbi_log($member['username'], $num, '平台回购 ' . $num . ' 云链，单价' . $cfg['price'] . '元，到账' . $amount . '元', 0, 10);

            // 余额流水
            add_emoney_log($member['username'], '平台回购', $amount, $newYj, '回购云链 ' . $num . ' 枚，单价' . $cfg['price'] . '元');

            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return json(['info' => '回购失败：' . $e->getMessage(), 'status' => 0]);
        }

        return json(['info' => '回购成功，' . $amount . ' 元已到账可提现余额', 'status' => 1]);
    }

    /**
     * 今日已回购数量
     */
    private function todayNum($uid)
    {
        return (float) Db::name('buyback')
            ->where('uid', $uid)
            ->whereBetween('addtime', [strtotime('today'), time()])
            ->sum('num');
    }
}
