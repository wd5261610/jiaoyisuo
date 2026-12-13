<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 客服留言（由旧站 Index:Msg 迁移）
 */
class Msg
{
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    public function index()
    {
        return redirect('/index.php/index/msg/addMsg');
    }

    public function addMsg()
    {
        if (request()->isPost()) {
            $title   = trim((string) input('post.title', ''));
            $content = trim((string) input('post.content', ''));
            if ($title === '') {
                return $this->alert('请输入标题', '/index.php/index/msg/addMsg');
            }
            if ($content === '') {
                return $this->alert('请输入内容', '/index.php/index/msg/addMsg');
            }
            $data = [
                'sendtime'  => time(),
                'from'      => (string) old_session('username'),
                'to'        => 'admin',
                'subject'   => $title,
                'content'   => $content,
                'reply'     => '',
                'hasview'   => 0,
                'writetime' => 0,
                'status'    => '处理中',
            ];
            if (Db::name('message')->insert($data)) {
                return $this->alert('留言成功！请等待客服回复！', '/index.php/index/msg/msgList');
            }

            return $this->alert('留言失败', '/index.php/index/msg/addMsg');
        }

        return view('msg/addmsg');
    }

    public function viewMsg()
    {
        $id  = (int) input('get.id', 0);
        $msg = Db::name('message')->where('id', $id)->where('from', (string) old_session('username'))->find();
        if (!$msg) {
            return $this->alert('留言不存在', '/index.php/index/msg/msgList');
        }
        $msg['sendtime_text'] = $msg['sendtime'] ? date('Y-m-d H:i:s', (int) $msg['sendtime']) : '';
        $msg['writetime_text'] = $msg['writetime'] ? date('Y-m-d H:i:s', (int) $msg['writetime']) : '';

        return view('msg/viewmsg', ['msg' => $msg]);
    }

    public function closeMsg()
    {
        $id = (int) input('get.id', 0);
        $ok = Db::name('message')->where('id', $id)->where('from', (string) old_session('username'))->update([
            'status'    => '已关闭',
            'writetime' => time(),
            'reply'     => '备注：此留言被玩家自行关闭无需处理！',
        ]);
        if ($ok) {
            return $this->alert('操作成功！', '/index.php/index/msg/msgList');
        }

        return $this->alert('操作失败', '/index.php/index/msg/msgList');
    }

    public function msgList()
    {
        $pager = Db::name('message')->where('from', (string) old_session('username'))
            ->order('id desc')->paginate(['list_rows' => 15, 'query' => request()->get()]);
        $list = $pager->items();
        foreach ($list as &$vo) {
            $vo['sendtime_text'] = $vo['sendtime'] ? date('Y-m-d H:i:s', (int) $vo['sendtime']) : '';
        }
        unset($vo);

        return view('msg/msglist', [
            'list' => $list,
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
