<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台直播课堂视频管理（由旧站 VideoAction 迁移）
 */
class Video extends Base
{
    public function index()
    {
        $list = Db::name('video')->order('sort', 'asc')->order('id', 'desc')->paginate([
            'list_rows' => 20,
            'query'     => request()->get(),
        ]);

        return $this->fetch('video/index', [
            'title' => '直播课堂 / 视频管理',
            'rows'  => $list->items(),
            'page'  => $list->render(),
        ]);
    }

    public function form()
    {
        $id = input('get.id', 0, 'intval');
        $vo = [];
        if ($id) {
            $vo = Db::name('video')->where('id', $id)->find();
            if (!$vo) {
                return $this->back('视频不存在');
            }
        }

        return $this->fetch('video/form', [
            'title' => '直播课堂 / ' . ($vo ? '编辑视频' : '新增视频'),
            'vo'    => $vo,
        ]);
    }

    public function save()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/video/index');
        }
        $id   = (int) input('post.id', 0);
        $data = [
            'title'  => input('post.title', '', 'trim'),
            'url'    => input('post.url', '', 'trim'),
            'intro'  => input('post.intro', '', 'trim'),
            'status' => (int) input('post.status', 1),
            'sort'   => (int) input('post.sort', 0),
        ];
        if ($data['title'] === '') {
            return $this->back('视频标题不能为空');
        }
        if ($data['url'] === '') {
            return $this->back('视频链接不能为空');
        }

        $file = request()->file('cover');
        if ($file) {
            $ext = strtolower($file->getOriginalExtension());
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
                return $this->back('封面仅支持 jpg / png / gif 图片');
            }
            if ($file->getSize() > 3000000) {
                return $this->back('封面图片不能超过 3MB');
            }
            try {
                $saveName = uniqid() . '.' . $ext;
                $file->move(public_path() . 'Public/Videouploads', $saveName);
                $data['cover'] = $saveName;
            } catch (\Throwable $e) {
                return $this->back('封面上传失败：' . $e->getMessage());
            }
        }

        if ($id) {
            if (!Db::name('video')->where('id', $id)->find()) {
                return $this->back('视频不存在');
            }
            Db::name('video')->where('id', $id)->update($data);
            return $this->ok('保存成功', '/index.php/admin/video/index');
        }
        $data['addtime'] = time();
        $data['views']   = 0;
        Db::name('video')->insert($data);
        return $this->ok('添加成功', '/index.php/admin/video/index');
    }

    // 上架 / 下架
    public function toggle()
    {
        $id = input('get.id', 0, 'intval');
        $vo = Db::name('video')->where('id', $id)->find();
        if (!$vo) {
            return $this->back('视频不存在');
        }
        $st = (int) $vo['status'] === 1 ? 0 : 1;
        Db::name('video')->where('id', $id)->update(['status' => $st]);
        return $this->ok($st ? '已上架' : '已下架', '/index.php/admin/video/index');
    }

    public function del()
    {
        $id = input('get.id', 0, 'intval');
        if (!$id || !Db::name('video')->where('id', $id)->find()) {
            return $this->back('视频不存在');
        }
        Db::name('video')->where('id', $id)->delete();
        return $this->ok('删除成功', '/index.php/admin/video/index');
    }
}
