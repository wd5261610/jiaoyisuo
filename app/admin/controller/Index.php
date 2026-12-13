<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台首页 / 仪表盘
 */
class Index extends Base
{
    public function index()
    {
        $todayStart = strtotime('today');
        $yesterdayStart = strtotime('-1 day', $todayStart);

        $stats = [
            'member_total'   => Db::name('member')->count(),
            'member_today'   => Db::name('member')->where('regdate', '>=', $todayStart)->count(),
            'member_yesterday' => Db::name('member')
                ->whereBetween('regdate', [$yesterdayStart, $todayStart - 1])->count(),
            'member_online'  => Db::name('member')->where('online_time', '>', time() - 300)->count(),
            'jinbi_total'    => Db::name('member')->sum('jinbi'),
            'yj_total'       => Db::name('member')->sum('yj'),
            'buyback_today_num'    => Db::name('buyback')->where('addtime', '>=', $todayStart)->sum('num'),
            'buyback_today_amount' => Db::name('buyback')->where('addtime', '>=', $todayStart)->sum('amount'),
            'buyback_total_amount' => Db::name('buyback')->sum('amount'),
            'order_total'    => Db::name('order')->count(),
        ];

        $recent = Db::name('buyback')->order('id', 'desc')->limit(8)->select()->toArray();
        $cfg = Db::name('buyback_config')->where('id', 1)->find();

        return $this->fetch('index/index', [
            'title'  => '控制台',
            'stats'  => $stats,
            'recent' => $recent,
            'cfg'    => $cfg,
        ]);
    }
}
