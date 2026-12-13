<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 公告/帮助（由旧站 Index:New 迁移）
 */
class News
{
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    public function news()
    {
        $member = current_member();
        $pager  = Db::name('announce')->order('addtime desc')->paginate(['list_rows' => 10, 'query' => request()->get()]);
        $list   = $pager->items();

        foreach ($list as $vo) {
            $exists = Db::name('announce_click')->where('user_id', $member['id'])->where('news_id', $vo['id'])->count();
            if (!$exists) {
                Db::name('announce_click')->insert(['user_id' => $member['id'], 'news_id' => $vo['id']]);
            }
        }
        foreach ($list as &$vo) {
            $vo['date_text'] = $vo['addtime'] ? date('Y-m-d', (int) $vo['addtime']) : '';
        }
        unset($vo);

        return view('new/news', [
            'list'       => $list,
            'page'       => $pager->render(),
            'memberinfo' => $member,
        ]);
    }

    public function newsdetails()
    {
        $newsId = (int) input('get.news_id', 0);
        if ($newsId <= 0) {
            return $this->alert('页面不存在！', '/index.php/index/emoney/shouye');
        }
        $new = Db::name('announce')->where('id', $newsId)->find();
        if (!$new) {
            return $this->alert('页面不存在！', '/index.php/index/emoney/shouye');
        }

        return view('new/newsview', [
            'new'        => $new,
            'memberinfo' => current_member(),
        ]);
    }

    public function newsView()
    {
        $id  = (int) input('get.id', 0);
        $new = Db::name('announce')->where('id', $id)->find();
        if (!$new) {
            return $this->alert('页面不存在！', '/index.php/index/emoney/shouye');
        }

        return view('new/newsview', [
            'new'        => $new,
            'memberinfo' => current_member(),
        ]);
    }

    public function help()
    {
        $pager = Db::name('announce')->where('tid', 7)->order('id desc')->paginate(['list_rows' => 12, 'query' => request()->get()]);

        return view('new/help', [
            'list' => $pager->items(),
            'page' => $pager->render(),
        ]);
    }

    private function alert($info, $url)
    {
        $info = addslashes((string) $info);
        $url  = addslashes((string) $url);

        return '<meta charset="utf-8"><script>alert("' . $info . '");location.href="' . $url . '";</script>';
    }
}
