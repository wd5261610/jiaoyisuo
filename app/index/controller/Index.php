<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 个人中心（由旧站 Index:Index 迁移）
 */
class Index
{
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    public function index()
    {
        $member = current_member();
        $uid    = (int) old_session('mid');

        $ann = Db::name('announce')->where('tid', 3)->order('addtime desc')->limit(12)->select()->toArray();
        $newsInfo = Db::name('announce')->order('addtime desc')->find();

        $aRead = Db::name('announce_click')->where('user_id', $uid)->count();
        $totalNews = Db::name('announce')->count();
        $wRead = max(0, $totalNews - $aRead);

        return view('index/index', [
            'minfo'        => $member,
            'ann'          => $ann,
            'news_info'    => $newsInfo,
            'w_read'       => $wRead,
            'bzjstatus'    => (int) $member['bzjstatus'],
            'direct_count' => Db::name('member')->where('parent_id', $member['id'])->count(),
        ]);
    }

    public function ajaxAnn()
    {
        $id   = (int) input('get.id', 0);
        $data = Db::name('announce')->where('id', $id)->find();
        if (!$data) {
            return '';
        }

        return "<div class='panel'><div class='panel-heading'><span class='panel-icon'><i class='fa fa-pencil'></i></span>"
            . "<span class='panel-title title'>" . $data['title'] . "</span></div>"
            . "<div class='panel-body content'>" . $data['content'] . "</div>"
            . "<div class='panel-footer text-right'></div></div>";
    }

    public function logout()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        unset($_SESSION['mid'], $_SESSION['username'], $_SESSION['member'], $_SESSION['usersecondlogin']);
        session_destroy();

        return redirect('/index.php/index/auth/index');
    }

    /**
     * 矿机收益结算（旧站 Index/Index/jiesuan）
     */
    public function jiesuan()
    {
        $id     = (int) input('post.id', 0);
        $uid    = (int) old_session('mid');
        $user   = current_member();
        if ($id <= 0) {
            return json(['result' => 0, 'info' => '参数丢失！']);
        }
        $order = Db::name('order')->where('id', $id)->where('zt', 1)->where('user_id', $uid)->find();
        if (!$order) {
            return json(['result' => 0, 'info' => '矿机不存在！']);
        }

        $interval = (int) config('pco.jiesuan_time');
        if ($interval <= 0) {
            $interval = 24;
        }
        if (time() - (int) $order['UG_getTime'] < $interval * 3600) {
            return json(['result' => 0, 'info' => '结算间隔不到' . $interval . '小时！']);
        }

        $cycle    = (float) $order['yxzq'];
        $power    = (float) $order['lixi'];
        $rate     = (float) $order['kjsl'];
        $startTs  = strtotime((string) $order['addtime']);
        $aTime    = (int) $order['UG_getTime'] - $startTs;
        $nTime    = time() - (int) $order['UG_getTime'];
        $isOver   = true;
        $data     = ['UG_getTime' => time()];
        $time     = $nTime;
        if ($aTime + $nTime > $cycle * 3600) {
            $time   = (int) ($cycle * 3600) - $aTime;
            $data['zt'] = 2;
            $isOver = false;
        }
        $shouyi = round($time / 3600 * $rate, 8);
        if ($shouyi <= 0) {
            return json(['result' => 0, 'info' => '本次结算收益为 0']);
        }

        Db::startTrans();
        try {
            Db::name('order')->where('id', $id)->where('zt', 1)->where('user_id', $uid)->inc('already_profit', $shouyi)->update();
            Db::name('order')->where('id', $id)->where('user_id', $uid)->update($data);
            Db::name('member')->where('id', $uid)->inc('jinbi', $shouyi)->update();
            if (!$isOver) {
                Db::name('member')->where('id', $uid)->dec('mygonglv', $power)->update();
            }
            add_jinbi_log($user['username'], $shouyi, '矿机结算收益', 1, 1, $id);

            $parentId = Db::name('member')->where('id', $uid)->value('parent_id');
            for ($i = 1; $i <= 6 && !empty($parentId); $i++) {
                $p = Db::name('member')->where('id', $parentId)->find();
                if (!$p) {
                    break;
                }
                $group = Db::name('member_group')->where('level', $p['level'])->find();
                if ($group && (int) $group['ldj'] >= $i) {
                    $ratio = (float) config('pco.tjj_' . $i);
                    $pShouyi = round($shouyi * $ratio, 8);
                    if ($pShouyi > 0) {
                        Db::name('member')->where('id', $parentId)->inc('jinbi', $pShouyi)->update();
                        if (!$isOver) {
                            Db::name('member')->where('id', $parentId)->dec('teamgonglv', $power)->update();
                        }
                        add_jinbi_log($p['username'], $pShouyi, $i . '/' . $uid, 1, 2, $id);
                    }
                }
                $parentId = $p['parent_id'];
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return json(['result' => 0, 'info' => '结算失败，请重试']);
        }

        return json(['result' => 1, 'info' => '结算成功！']);
    }
}
