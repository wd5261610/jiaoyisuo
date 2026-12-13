<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 直播课堂（由旧站 Index:Video 迁移）
 */
class Video
{
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    public function index()
    {
        $list = Db::name('video')->where('status', 1)->order('sort asc, id desc')->select()->toArray();
        foreach ($list as &$vo) {
            $vo['date_text'] = $vo['addtime'] ? date('Y-m-d', (int) $vo['addtime']) : '';
        }
        unset($vo);

        return view('video/index', ['list' => $list]);
    }

    public function detail()
    {
        $id    = (int) input('get.id', 0);
        $video = Db::name('video')->where('id', $id)->where('status', 1)->find();
        if (!$video) {
            return '<meta charset="utf-8"><script>alert("视频不存在或已下架");location.href="/index.php/index/video/index";</script>';
        }
        Db::name('video')->where('id', $id)->inc('views')->update();

        $more = Db::name('video')->where('status', 1)->where('id', '<>', $id)
            ->order('sort asc, id desc')->limit(6)->select()->toArray();

        $video['date_text']  = $video['addtime'] ? date('Y-m-d', (int) $video['addtime']) : '';
        $video['intro_html'] = nl2br((string) $video['intro']);

        return view('video/detail', [
            'video'  => $video,
            'player' => $this->player((string) $video['url']),
            'more'   => $more,
        ]);
    }

    private function player($url)
    {
        $url = trim($url);
        if (preg_match('/\.(mp4|m3u8)(\?|$)/i', $url)) {
            return ['type' => 'video', 'src' => $url];
        }
        if (preg_match('/BV([0-9A-Za-z]{10})/', $url, $m)) {
            return ['type' => 'iframe', 'src' => '//player.bilibili.com/player.html?bvid=BV' . $m[1] . '&high_quality=1&autoplay=0'];
        }
        if (preg_match('#(?:youtu\.be/|v=)([A-Za-z0-9_-]{6,})#', $url, $m)) {
            return ['type' => 'iframe', 'src' => '//www.youtube.com/embed/' . $m[1]];
        }

        return ['type' => 'iframe', 'src' => $url];
    }
}
