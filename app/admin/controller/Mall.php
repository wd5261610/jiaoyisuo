<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台购物商城（由旧站 ShopAction 的 shopbanner / shop_group 与 GoodsAction 迁移）
 */
class Mall extends Base
{
    /* ========================= 商城滚动横幅 ========================= */

    public function shopbanner()
    {
        $list = Db::name('shopbanner')->order('id', 'asc')->select();

        return $this->fetch('mall/shopbanner', [
            'title' => '购物商城 / 商城滚动横幅',
            'list'  => $list,
        ]);
    }

    public function shopbannerForm()
    {
        $id = input('get.id', 0, 'intval');
        $vo = [];
        if ($id) {
            $vo = Db::name('shopbanner')->where('id', $id)->find();
            if (!$vo) {
                return $this->back('该横幅不存在');
            }
        }

        return $this->fetch('mall/shopbanner_form', [
            'title' => '购物商城 / ' . ($vo ? '编辑横幅' : '添加横幅'),
            'vo'    => $vo,
        ]);
    }

    public function shopbannerSave()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/mall/shopbanner');
        }
        $id   = (int) input('post.id', 0);
        $sort = (int) input('post.sort', 0);
        if ($id <= 0) {
            return $this->back('横幅编号必须为大于 0 的整数');
        }

        $path = input('post.old_path', '', 'trim');
        $file = request()->file('path');
        if ($file) {
            $ext = strtolower($file->getOriginalExtension());
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
                return $this->back('仅支持 jpg / png / gif 图片');
            }
            if ($file->getSize() > 1000000) {
                return $this->back('图片不能超过 1MB');
            }
            try {
                $dir      = 'Public/Uploads/' . date('Ymd');
                $saveName = uniqid() . '.' . $ext;
                $file->move(public_path() . $dir, $saveName);
                $path = '/' . $dir . '/' . $saveName;
            } catch (\Throwable $e) {
                return $this->back('图片上传失败：' . $e->getMessage());
            }
        }
        if ($path === '') {
            return $this->back('请上传横幅图片');
        }

        $exists = Db::name('shopbanner')->where('id', $id)->find();
        if ($exists) {
            if ((int) input('post.is_new', 0) === 1) {
                return $this->back('编号 ' . $id . ' 已被占用，请更换编号');
            }
            Db::name('shopbanner')->where('id', $id)->update(['path' => $path, 'sort' => $sort]);
            return $this->ok('修改成功', '/index.php/admin/mall/shopbanner');
        }
        Db::name('shopbanner')->insert(['id' => $id, 'path' => $path, 'sort' => $sort]);
        return $this->ok('添加成功', '/index.php/admin/mall/shopbanner');
    }

    public function shopbannerDel()
    {
        $id = input('get.id', 0, 'intval');
        if (!$id || !Db::name('shopbanner')->where('id', $id)->find()) {
            return $this->back('该横幅不存在');
        }
        Db::name('shopbanner')->where('id', $id)->delete();
        return $this->ok('删除成功', '/index.php/admin/mall/shopbanner');
    }

    /* ========================= 商户等级 ========================= */

    public function shopGroup()
    {
        $list = Db::name('shop_group')->order('level', 'asc')->select();

        return $this->fetch('mall/shop_group', [
            'title' => '购物商城 / 商户等级',
            'list'  => $list,
        ]);
    }

    public function shopGroupForm()
    {
        $id = input('get.groupid', 0, 'intval');
        $vo = Db::name('shop_group')->where('groupid', $id)->find();
        if (!$vo) {
            return $this->back('商户等级不存在');
        }

        return $this->fetch('mall/shop_group_form', [
            'title' => '购物商城 / 修改商户等级',
            'vo'    => $vo,
        ]);
    }

    public function shopGroupSave()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/mall/shopGroup');
        }
        $groupid = (int) input('post.groupid', 0);
        if (!Db::name('shop_group')->where('groupid', $groupid)->find()) {
            return $this->back('商户等级不存在');
        }
        $data = [
            'level'   => (int) input('post.level', 0),
            'name'    => input('post.name', '', 'trim'),
            'goosnum' => (int) input('post.goosnum', 0),
            'price'   => (int) input('post.price', 0),
            'shouxu'  => (int) input('post.shouxu', 0),
        ];
        if ($data['name'] === '') {
            return $this->back('等级名称不能为空');
        }
        if ($data['level'] <= 0) {
            return $this->back('等级值必须大于 0');
        }
        if ($data['price'] < 0 || $data['shouxu'] < 0 || $data['goosnum'] < 0) {
            return $this->back('金额与数量不能为负数');
        }

        Db::name('shop_group')->where('groupid', $groupid)->update($data);
        return $this->ok('商户等级修改成功', '/index.php/admin/mall/shopGroup');
    }

    /* ========================= 商品管理 ========================= */

    public function goods()
    {
        $kw = input('get.kw', '', 'trim');
        $st = input('get.st', '-1', 'trim');

        $query = Db::name('goods');
        if ($kw !== '') {
            $query->whereLike('gname', '%' . $kw . '%');
        }
        if ($st === '1' || $st === '0') {
            $query->where('issale', (int) $st);
        }
        $list = $query->order('gid', 'desc')->paginate([
            'list_rows' => 20,
            'query'     => request()->get(),
        ]);

        return $this->fetch('mall/goods', [
            'title' => '购物商城 / 商品' . ($st === '1' ? '（上架）' : ($st === '0' ? '（仓库）' : '管理')),
            'rows'  => $list->items(),
            'page'  => $list->render(),
            'kw'    => $kw,
            'st'    => $st,
        ]);
    }

    public function goodsForm()
    {
        $gid = input('get.gid', 0, 'intval');
        $vo  = [];
        if ($gid) {
            $vo = Db::name('goods')->where('gid', $gid)->find();
            if (!$vo) {
                return $this->back('商品不存在');
            }
        }

        return $this->fetch('mall/goods_form', [
            'title' => '购物商城 / ' . ($vo ? '编辑商品' : '发布商品'),
            'vo'    => $vo,
        ]);
    }

    public function goodsSave()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/mall/goods');
        }
        $gid  = (int) input('post.gid', 0);
        $data = [
            'gname'           => input('post.gname', '', 'trim'),
            'gintroduce'      => input('post.gintroduce', '', 'trim'),
            'goldprice'       => (int) input('post.goldprice', 0),
            'gprice'          => (int) input('post.gprice', 0),
            'goodnums'        => (int) input('post.goodnums', 0),
            'gspecifications' => input('post.gspecifications', '', 'trim'),
            'issale'          => (int) input('post.issale', 0),
            'guptime'         => time(),
        ];
        if ($data['gname'] === '') {
            return $this->back('商品名称不能为空');
        }
        if ($data['goldprice'] <= 0) {
            return $this->back('兑换价格必须大于 0');
        }
        if ($data['gprice'] <= 0) {
            $data['gprice'] = $data['goldprice'];
        }
        if ($data['goodnums'] < 0) {
            return $this->back('库存不能为负数');
        }

        $file = request()->file('gpic');
        if ($file) {
            $ext = strtolower($file->getOriginalExtension());
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
                return $this->back('商品图片仅支持 jpg / png / gif');
            }
            if ($file->getSize() > 2000000) {
                return $this->back('商品图片不能超过 2MB');
            }
            try {
                $saveName = uniqid() . '.' . $ext;
                $file->move(public_path() . 'Public/Goodsuploads', $saveName);
                $data['gpic'] = $saveName;
            } catch (\Throwable $e) {
                return $this->back('图片上传失败：' . $e->getMessage());
            }
        }

        if ($gid) {
            if (!Db::name('goods')->where('gid', $gid)->find()) {
                return $this->back('商品不存在');
            }
            Db::name('goods')->where('gid', $gid)->update($data);
            return $this->ok('保存成功', '/index.php/admin/mall/goods');
        }

        $max                 = (int) Db::name('goods')->max('gnum');
        $data['gnum']        = $max ? $max + 1 : 1001;
        $data['username']    = $this->adminname;
        $data['gclassification'] = 1;
        $data['gissuetime']  = time();
        $data['gdowntime']   = time();
        $data['gsellnums']   = 0;
        $data['gattribute']  = '';
        $data['bid']         = 1;
        if (!isset($data['gpic'])) {
            $data['gpic'] = '';
        }
        Db::name('goods')->insert($data);
        return $this->ok('添加成功', '/index.php/admin/mall/goods');
    }

    // 上架 / 下架
    public function goodsToggle()
    {
        $gid = input('get.gid', 0, 'intval');
        $vo  = Db::name('goods')->where('gid', $gid)->find();
        if (!$vo) {
            return $this->back('商品不存在');
        }
        $new = (int) $vo['issale'] ? 0 : 1;
        Db::name('goods')->where('gid', $gid)->update(['issale' => $new]);
        return $this->ok($new ? '已上架' : '已下架', '/index.php/admin/mall/goods');
    }

    public function goodsDel()
    {
        $gid = input('get.gid', 0, 'intval');
        if (!$gid || !Db::name('goods')->where('gid', $gid)->find()) {
            return $this->back('商品不存在');
        }
        Db::name('goods')->where('gid', $gid)->delete();
        return $this->ok('删除成功', '/index.php/admin/mall/goods');
    }
}
