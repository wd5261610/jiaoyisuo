<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台平台回购（TP8）
 */
class Buyback extends Base
{
    /**
     * 回购记录
     */
    public function index()
    {
        $username   = input('get.username', '', 'trim');
        $beAddtime  = input('get.be_addtime', '', 'trim');
        $enAddtime  = input('get.en_addtime', '', 'trim');

        $query = Db::name('buyback');
        if ($username !== '') {
            $query->whereLike('username', '%' . $username . '%');
        }
        $be = $beAddtime ? strtotime($beAddtime . ' 00:00:00') : 0;
        $en = $enAddtime ? strtotime($enAddtime . ' 23:59:59') : 0;
        if ($be && $en) {
            $query->whereBetween('addtime', [$be, $en]);
        } elseif ($be) {
            $query->where('addtime', '>=', $be);
        } elseif ($en) {
            $query->where('addtime', '<=', $en);
        }

        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => 20,
            'query'     => request()->get(),
        ]);

        $todayStart = strtotime('today');
        $cfg = Db::name('buyback_config')->where('id', 1)->find();

        return $this->fetch('buyback/index', [
            'title'        => '平台回购 / 回购记录',
            'list'         => $list,
            'page'         => $list->render(),
            'cfg'          => $cfg,
            'username'     => $username,
            'be_addtime'   => $beAddtime,
            'en_addtime'   => $enAddtime,
            'total_num'    => Db::name('buyback')->sum('num'),
            'total_amount' => Db::name('buyback')->sum('amount'),
            'today_num'    => Db::name('buyback')->where('addtime', '>=', $todayStart)->sum('num'),
            'today_amount' => Db::name('buyback')->where('addtime', '>=', $todayStart)->sum('amount'),
        ]);
    }

    /**
     * 回购设置
     */
    public function setting()
    {
        $cfg = Db::name('buyback_config')->where('id', 1)->find();
        if (!$cfg) {
            $cfg = ['status' => 0, 'price' => 0, 'min_num' => 0, 'daily_max' => 0, 'notice' => ''];
        }
        return $this->fetch('buyback/setting', [
            'title' => '平台回购 / 回购设置',
            'cfg'   => $cfg,
        ]);
    }

    /**
     * 保存回购设置
     */
    public function saveSetting()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/buyback/setting');
        }
        $price = round((float) input('post.price', 0), 4);
        if ($price <= 0) {
            return $this->back('回购单价必须大于 0');
        }
        $data = [
            'status'    => input('post.status', 0) ? 1 : 0,
            'price'     => $price,
            'min_num'   => max(0, round((float) input('post.min_num', 0), 4)),
            'daily_max' => max(0, round((float) input('post.daily_max', 0), 4)),
            'notice'    => input('post.notice', '', 'trim'),
        ];
        if (Db::name('buyback_config')->where('id', 1)->find()) {
            Db::name('buyback_config')->where('id', 1)->update($data);
        } else {
            $data['id'] = 1;
            Db::name('buyback_config')->insert($data);
        }
        return redirect('/index.php/admin/buyback/index');
    }

}
