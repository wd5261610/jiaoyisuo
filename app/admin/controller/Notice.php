<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台信息交流（由旧站 InfoAction 迁移）
 */
class Notice extends Base
{
    /* ========================= 公告管理 ========================= */

    public function announce()
    {
        $rows = Db::name('announce')->alias('a')
            ->leftJoin('announcetype t', 'a.tid = t.id')
            ->field('a.*,t.name as type_name')
            ->order('a.id', 'desc')
            ->select()
            ->toArray();

        return $this->fetch('notice/announce', [
            'title' => '信息交流 / 公告管理',
            'rows'  => $rows,
        ]);
    }

    public function announceForm()
    {
        $id = input('get.id', 0, 'intval');
        $vo = [];
        if ($id) {
            $vo = Db::name('announce')->where('id', $id)->find();
            if (!$vo) {
                return $this->back('公告不存在');
            }
        }

        return $this->fetch('notice/announce_form', [
            'title' => '信息交流 / ' . ($vo ? '编辑公告' : '发布公告'),
            'vo'    => $vo,
            'types' => Db::name('announcetype')->order('id', 'asc')->select(),
        ]);
    }

    public function announceSave()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/notice/announce');
        }
        $id   = (int) input('post.id', 0);
        $data = [
            'title'    => input('post.title', '', 'trim'),
            'tid'      => (int) input('post.tid', 0),
            'content'  => (string) input('post.content', ''),
            'operator' => input('post.operator', $this->adminname, 'trim'),
            'viewer'   => input('post.viewer', 'all', 'trim'),
        ];
        if ($data['title'] === '') {
            return $this->back('公告标题不能为空');
        }
        if (!$data['tid'] || !Db::name('announcetype')->where('id', $data['tid'])->find()) {
            return $this->back('请选择公告类别');
        }
        if ($data['viewer'] === '') {
            $data['viewer'] = 'all';
        }

        $addtime = input('post.addtime', '', 'trim');
        $ts      = $addtime ? strtotime($addtime) : time();
        if (!$ts) {
            return $this->back('发布时间格式不正确');
        }

        if ($id) {
            if (!Db::name('announce')->where('id', $id)->find()) {
                return $this->back('公告不存在');
            }
            $data['edittime'] = time();
            Db::name('announce')->where('id', $id)->update($data);
            return $this->ok('修改成功', '/index.php/admin/notice/announce');
        }

        $data['addtime']  = $ts;
        $data['edittime'] = $ts;
        Db::name('announce')->insert($data);
        return $this->ok('发布成功', '/index.php/admin/notice/announce');
    }

    public function announceDel()
    {
        $id = input('get.id', 0, 'intval');
        if (!$id || !Db::name('announce')->where('id', $id)->find()) {
            return $this->back('公告不存在');
        }
        Db::transaction(function () use ($id) {
            Db::name('announce')->where('id', $id)->delete();
            Db::name('announce_click')->where('news_id', $id)->delete();
        });

        return $this->ok('删除成功', '/index.php/admin/notice/announce');
    }

    /* ========================= 公告类别 ========================= */

    public function annType()
    {
        $rows = Db::name('announcetype')->order('id', 'asc')->select()->toArray();
        $counts = [];
        foreach (Db::name('announce')->field('tid,COUNT(*) AS c')->group('tid')->select() as $r) {
            $counts[$r['tid']] = (int) $r['c'];
        }
        foreach ($rows as &$v) {
            $v['used'] = $counts[$v['id']] ?? 0;
        }
        unset($v);

        return $this->fetch('notice/anntype', [
            'title' => '信息交流 / 公告类别',
            'rows'  => $rows,
        ]);
    }

    public function annTypeForm()
    {
        $id = input('get.id', 0, 'intval');
        $vo = [];
        if ($id) {
            $vo = Db::name('announcetype')->where('id', $id)->find();
            if (!$vo) {
                return $this->back('类别不存在');
            }
        }

        return $this->fetch('notice/anntype_form', [
            'title' => '信息交流 / ' . ($vo ? '修改类别' : '添加类别'),
            'vo'    => $vo,
        ]);
    }

    public function annTypeSave()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/notice/annType');
        }
        $id   = (int) input('post.id', 0);
        $name = input('post.name', '', 'trim');
        if ($name === '') {
            return $this->back('类别名称不能为空');
        }
        $dup = Db::name('announcetype')->where('name', $name)->when($id, function ($q) use ($id) {
            $q->where('id', '<>', $id);
        })->value('id');
        if ($dup) {
            return $this->back('该类别名称已存在');
        }

        if ($id) {
            if (!Db::name('announcetype')->where('id', $id)->find()) {
                return $this->back('类别不存在');
            }
            Db::name('announcetype')->where('id', $id)->update(['name' => $name]);
            return $this->ok('修改类别名称成功', '/index.php/admin/notice/annType');
        }

        Db::name('announcetype')->insert(['name' => $name]);
        return $this->ok('添加成功', '/index.php/admin/notice/annType');
    }

    public function annTypeDel()
    {
        $id = input('get.id', 0, 'intval');
        if (!$id || !Db::name('announcetype')->where('id', $id)->find()) {
            return $this->back('类别不存在');
        }
        if (Db::name('announce')->where('tid', $id)->count() > 0) {
            return $this->back('该分类下面有公告，不能删除');
        }
        Db::name('announcetype')->where('id', $id)->delete();
        return $this->ok('删除成功', '/index.php/admin/notice/annType');
    }

    /* ========================= 收件箱 ========================= */

    public function msgReceive()
    {
        $list = Db::name('message')->alias('a')
            ->leftJoin('member b', 'a.from = b.username')
            ->field('a.*,b.id as user_id')
            ->where('a.to', '')
            ->order('a.sendtime', 'desc')
            ->paginate([
                'list_rows' => 30,
                'query'     => request()->get(),
            ]);

        return $this->fetch('notice/msgreceive', [
            'title' => '信息交流 / 收件箱',
            'rows'  => $list->items(),
            'page'  => $list->render(),
        ]);
    }

    // 读取留言详情并标记已读
    public function msgView()
    {
        $id = input('get.id', 0, 'intval');
        $vo = Db::name('message')->where('id', $id)->find();
        if (!$vo) {
            return json(['status' => 0, 'info' => '留言不存在']);
        }
        Db::name('message')->where('id', $id)->update(['hasview' => 1]);

        return json([
            'status' => 1,
            'data'   => [
                'id'       => $vo['id'],
                'from'     => $vo['from'],
                'subject'  => $vo['subject'],
                'content'  => $vo['content'],
                'reply'    => $vo['reply'],
                'status'   => $vo['status'],
                'sendtime' => $vo['sendtime'] ? date('Y-m-d H:i:s', $vo['sendtime']) : '',
                'writetime' => $vo['writetime'] ? date('Y-m-d H:i:s', $vo['writetime']) : '',
            ],
        ]);
    }

    public function msgReply()
    {
        if (!request()->isPost()) {
            return json(['status' => 0, 'info' => '请求方式错误']);
        }
        $id    = (int) input('post.id', 0);
        $reply = trim((string) input('post.reply', ''));
        if (!$id || !Db::name('message')->where('id', $id)->find()) {
            return json(['status' => 0, 'info' => '留言不存在']);
        }
        if ($reply === '') {
            return json(['status' => 0, 'info' => '回复内容不能为空']);
        }

        Db::name('message')->where('id', $id)->update([
            'reply'     => $reply,
            'status'    => '已回復',
            'hasview'   => 1,
            'writetime' => time(),
        ]);

        return json(['status' => 1, 'info' => '回复成功']);
    }

    public function msgDel()
    {
        $id = input('get.id', 0, 'intval');
        if (!$id || !Db::name('message')->where('id', $id)->find()) {
            return $this->back('留言不存在');
        }
        Db::name('message')->where('id', $id)->delete();
        return $this->ok('删除成功', '/index.php/admin/notice/msgReceive');
    }

    /* ========================= 发件箱 ========================= */

    public function msgSend()
    {
        $rows = Db::name('message')
            ->where(function ($q) {
                $q->where('from', 'admin')->whereOr('reply', '<>', '');
            })
            ->order('writetime', 'desc')
            ->order('sendtime', 'desc')
            ->select()
            ->toArray();

        return $this->fetch('notice/msgsend', [
            'title' => '信息交流 / 发件箱',
            'rows'  => $rows,
        ]);
    }
}
