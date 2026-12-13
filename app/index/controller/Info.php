<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 信息留言（由旧站 Index:Info 迁移）
 * 旧模板为桌面版且依赖已不存在的 Home 模块，这里统一收敛到 Msg / News 页面
 */
class Info
{
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    public function news()
    {
        return redirect('/index.php/index/news/news');
    }

    public function box()
    {
        return redirect('/index.php/index/msg/msgList');
    }

    public function seedMsg()
    {
        return redirect('/index.php/index/msg/addMsg');
    }

    public function seedMsgHandle()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/index/msg/addMsg');
        }
        $title   = trim((string) input('post.subject', input('post.title', '')));
        $content = trim((string) input('post.content', ''));
        if ($title === '' || $content === '') {
            return redirect('/index.php/index/msg/addMsg');
        }
        Db::name('message')->insert([
            'sendtime'  => time(),
            'from'      => (string) old_session('username'),
            'to'        => 'admin',
            'subject'   => $title,
            'content'   => $content,
            'reply'     => '',
            'hasview'   => 0,
            'writetime' => 0,
            'status'    => '处理中',
        ]);

        return redirect('/index.php/index/msg/msgList');
    }

    public function ajaxMsg()
    {
        $id  = (int) input('id', 0);
        $msg = Db::name('message')->where('id', $id)->where('from', (string) old_session('username'))->find();
        if (!$msg) {
            return json([]);
        }
        $msg['content'] = stripslashes((string) $msg['content']);

        return json($msg);
    }

    public function deleteSeedMsg()
    {
        $id = (int) input('id', 0);
        if ($id > 0) {
            Db::name('message')->where('id', $id)->where('from', (string) old_session('username'))->delete();
        }

        return redirect('/index.php/index/msg/msgList');
    }
}
