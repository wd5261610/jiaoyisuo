<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台游戏公告 / 抽奖记录（由旧站 ShaiAction 迁移）
 */
class Game extends Base
{
    protected $oldConf = '/www/wwwroot/pco/APP/Conf/system.php';

    protected function newConfPath()
    {
        return app()->getRootPath() . 'config/pco.php';
    }

    /* ========================= 游戏公告 ========================= */

    public function announce()
    {
        $config = $this->loadConfig();

        return $this->fetch('game/announce', [
            'title' => '购物商城 / 游戏公告',
            'yxgg'  => $config['yxgg'] ?? '',
        ]);
    }

    public function announceSave()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/game/announce');
        }
        $yxgg   = trim((string) input('post.yxgg', ''));
        $config = $this->loadConfig();
        $config['yxgg'] = $yxgg;

        $data = "<?php\r\nreturn " . var_export($config, true) . ";\r\n";
        if (@file_put_contents($this->newConfPath(), $data) === false) {
            return $this->back('写入新站配置失败，请检查 config 目录权限');
        }
        if (is_file($this->oldConf) && @file_put_contents($this->oldConf, $data) === false) {
            return $this->back('写入旧站配置失败，请检查 App/Conf/system.php 的写权限');
        }

        return $this->ok('修改成功', '/index.php/admin/game/announce');
    }

    protected function loadConfig()
    {
        foreach ([$this->newConfPath(), $this->oldConf] as $file) {
            if (is_file($file)) {
                $conf = include $file;
                if (is_array($conf) && $conf) {
                    return $conf;
                }
            }
        }

        return [];
    }

    /* ========================= 开奖列表 ========================= */

    public function drawList()
    {
        $start = input('get.start_time', '', 'trim');
        $end   = input('get.end_time', '', 'trim');

        $query = Db::name('kailog');
        if ($start !== '') {
            $query->where('starttime', '>=', strtotime($start));
        }
        if ($end !== '') {
            $query->where('starttime', '<=', strtotime($end . ' 23:59:59'));
        }
        $list = $query->order('starttime', 'desc')->paginate([
            'list_rows' => 50,
            'query'     => request()->get(),
        ]);

        return $this->fetch('game/drawlist', [
            'title' => '购物商城 / 开奖列表',
            'rows'  => $list->items(),
            'page'  => $list->render(),
            'start' => $start,
            'end'   => $end,
        ]);
    }

    /* ========================= 购买列表 ========================= */

    public function buyList()
    {
        $uid   = input('get.uid', '', 'trim');
        $start = input('get.start_time', '', 'trim');
        $end   = input('get.end_time', '', 'trim');

        $query = Db::name('buylog');
        if ($uid !== '') {
            $query->where('uid', (int) $uid);
        }
        if ($start !== '') {
            $query->where('starttime', '>=', strtotime($start));
        }
        if ($end !== '') {
            $query->where('starttime', '<=', strtotime($end . ' 23:59:59'));
        }
        $list = $query->order('starttime', 'desc')->paginate([
            'list_rows' => 50,
            'query'     => request()->get(),
        ]);

        $rows = $list->items();
        if ($rows) {
            $names = Db::name('member')->whereIn('id', array_column($rows, 'uid'))->column('username', 'id');
            foreach ($rows as &$v) {
                $v['username'] = $names[$v['uid']] ?? '';
            }
            unset($v);
        }

        // 汇总与旧站一致：按当前筛选条件统计
        $sumQuery = Db::name('buylog');
        if ($uid !== '') {
            $sumQuery->where('uid', (int) $uid);
        }
        if ($start !== '') {
            $sumQuery->where('starttime', '>=', strtotime($start));
        }
        if ($end !== '') {
            $sumQuery->where('starttime', '<=', strtotime($end . ' 23:59:59'));
        }
        $zgoumai   = (float) $sumQuery->sum('money');
        $zyingmoney = (float) $sumQuery->sum('yingmoney');

        return $this->fetch('game/buylist', [
            'title'      => '购物商城 / 购买列表',
            'rows'       => $rows,
            'page'       => $list->render(),
            'uid'        => $uid,
            'start'      => $start,
            'end'        => $end,
            'zgoumai'    => $zgoumai,
            'zyingmoney' => $zyingmoney,
            'yixiaochu'  => $zgoumai - $zyingmoney,
        ]);
    }
}
