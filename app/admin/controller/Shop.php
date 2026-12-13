<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台矿机管理（由旧站 ShopAction 中 banner / type_list / lists / orderlist 迁移）
 */
class Shop extends Base
{
    /* ========================= 首页滚动横幅 ========================= */

    public function banner()
    {
        $list = Db::name('banner')->order('id', 'asc')->select();

        return $this->fetch('shop/banner', [
            'title' => '矿机管理 / 首页滚动横幅',
            'list'  => $list,
        ]);
    }

    public function bannerForm()
    {
        $id  = input('get.id', 0, 'intval');
        $vo  = [];
        if ($id) {
            $vo = Db::name('banner')->where('id', $id)->find();
            if (!$vo) {
                return $this->back('该横幅不存在');
            }
        }

        return $this->fetch('shop/banner_form', [
            'title' => '矿机管理 / ' . ($vo ? '编辑横幅' : '添加横幅'),
            'vo'    => $vo,
        ]);
    }

    public function bannerSave()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/shop/banner');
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

        $exists = Db::name('banner')->where('id', $id)->find();
        if ($exists) {
            if ((int) input('post.is_new', 0) === 1) {
                return $this->back('编号 ' . $id . ' 已被占用，请更换编号');
            }
            Db::name('banner')->where('id', $id)->update(['path' => $path, 'sort' => $sort]);
            return $this->ok('修改成功', '/index.php/admin/shop/banner');
        }
        Db::name('banner')->insert(['id' => $id, 'path' => $path, 'sort' => $sort]);
        return $this->ok('添加成功', '/index.php/admin/shop/banner');
    }

    public function bannerDel()
    {
        $id = input('get.id', 0, 'intval');
        if (!$id || !Db::name('banner')->where('id', $id)->find()) {
            return $this->back('该横幅不存在');
        }
        Db::name('banner')->where('id', $id)->delete();
        return $this->ok('删除成功', '/index.php/admin/shop/banner');
    }

    /* ========================= 矿机分类 ========================= */

    public function type_list()
    {
        $types = Db::name('type')->orderRaw("concat(path,'-',id)")->select()->toArray();

        $hasSon = [];
        foreach ($types as $t) {
            if ((int) $t['pid'] > 0) {
                $hasSon[$t['pid']] = 1;
            }
        }
        $usedTids = [];
        foreach (Db::name('product')->field('tid,COUNT(*) AS c')->group('tid')->select() as $r) {
            $usedTids[$r['tid']] = (int) $r['c'];
        }

        foreach ($types as &$t) {
            $t['level']     = (int) $t['pid'] === 0 ? 1 : 2;
            $t['has_son']   = $hasSon[$t['id']] ?? 0;
            $t['used']      = $usedTids[$t['id']] ?? 0;
        }
        unset($t);

        return $this->fetch('shop/type_list', [
            'title'      => '矿机管理 / 分类列表',
            'list'       => $types,
            'parentList' => Db::name('type')->where('pid', 0)->order('id', 'asc')->select(),
        ]);
    }

    public function typeForm()
    {
        $id  = input('get.id', 0, 'intval');
        $pid = input('get.pid', 0, 'intval');
        $vo  = [];
        if ($id) {
            $vo = Db::name('type')->where('id', $id)->find();
            if (!$vo) {
                return $this->back('分类不存在');
            }
        }

        return $this->fetch('shop/type_form', [
            'title'      => '矿机管理 / ' . ($vo ? '修改分类' : '添加分类'),
            'vo'         => $vo,
            'pid'        => $vo ? (int) $vo['pid'] : $pid,
            'parentList' => Db::name('type')->where('pid', 0)->order('id', 'asc')->select(),
        ]);
    }

    public function typeSave()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/shop/type_list');
        }
        $id   = (int) input('post.id', 0);
        $pid  = (int) input('post.pid', 0);
        $name = input('post.name', '', 'trim');
        if ($name === '') {
            return $this->back('分类名称不能为空');
        }
        $dup = Db::name('type')->where('name', $name)->when($id, function ($q) use ($id) {
            $q->where('id', '<>', $id);
        })->value('id');
        if ($dup) {
            return $this->back('该分类名称已存在');
        }

        if ($pid > 0) {
            $parent = Db::name('type')->where('id', $pid)->find();
            if (!$parent) {
                return $this->back('上级分类不存在');
            }
            if ((int) $parent['pid'] !== 0) {
                return $this->back('仅支持两级分类');
            }
            $path = '0-' . $pid;
        } else {
            $path = '0';
        }

        if ($id) {
            $old = Db::name('type')->where('id', $id)->find();
            if (!$old) {
                return $this->back('分类不存在');
            }
            if ($pid > 0 && $id === $pid) {
                return $this->back('上级分类不能选择自己');
            }
            Db::name('type')->where('id', $id)->update(['name' => $name, 'pid' => $pid, 'path' => $path]);
            return $this->ok('分类修改成功', '/index.php/admin/shop/type_list');
        }

        Db::name('type')->insert(['name' => $name, 'pid' => $pid, 'path' => $path]);
        return $this->ok('添加成功', '/index.php/admin/shop/type_list');
    }

    public function typeDel()
    {
        $id = input('get.id', 0, 'intval');
        $vo = Db::name('type')->where('id', $id)->find();
        if (!$vo) {
            return $this->back('分类不存在');
        }
        if (Db::name('type')->where('pid', $id)->count() > 0) {
            return $this->back('该分类下还有子分类，请先删除子分类');
        }
        if (Db::name('product')->where('tid', $id)->count() > 0) {
            return $this->back('该分类下还有矿机，不能删除');
        }
        Db::name('type')->where('id', $id)->delete();
        return $this->ok('删除分类成功', '/index.php/admin/shop/type_list');
    }

    /* ========================= 矿机列表 ========================= */

    public function lists()
    {
        $title = input('get.title', '', 'trim');

        $query = Db::name('product');
        if ($title !== '') {
            $query->whereLike('title', '%' . $title . '%');
        }
        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => 10,
            'query'     => request()->get(),
        ]);

        $sells = [];
        foreach (Db::name('order')->field('sid,COUNT(*) AS c')->group('sid')->select() as $r) {
            $sells[$r['sid']] = (int) $r['c'];
        }

        $rows = $list->items();
        foreach ($rows as &$v) {
            $v['sell'] = $sells[$v['id']] ?? 0;
        }
        unset($v);

        return $this->fetch('shop/product_list', [
            'title' => '矿机管理 / 矿机列表',
            'rows'  => $rows,
            'page'  => $list->render(),
            'kw'    => $title,
        ]);
    }

    public function productForm()
    {
        $id  = input('get.id', 0, 'intval');
        $vo  = [];
        if ($id) {
            $vo = Db::name('product')->where('id', $id)->find();
            if (!$vo) {
                return $this->back('矿机不存在');
            }
        }

        return $this->fetch('shop/product_form', [
            'title'  => '矿机管理 / ' . ($vo ? '修改矿机' : '添加矿机'),
            'vo'     => $vo,
            'types'  => Db::name('type')->where('pid', '>', 0)->order('path', 'asc')->order('id', 'asc')->select(),
        ]);
    }

    public function productSave()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/shop/lists');
        }
        $id   = (int) input('post.id', 0);
        $tid  = (int) input('post.tid', 0);
        $type = Db::name('type')->where('id', $tid)->find();
        if (!$type) {
            return $this->back('请选择矿机分类');
        }

        $data = [
            'tid'      => $tid,
            'pid'      => (int) $type['pid'],
            'title'    => input('post.title', '', 'trim'),
            'price'    => (float) input('post.price', 0),
            'stock'    => (int) input('post.stock', 0),
            'gonglv'   => (float) input('post.gonglv', 0),
            'yszq'     => (int) input('post.yszq', 0),
            'shouyi'   => (float) input('post.shouyi', 0),
            'content'  => (string) input('post.content', ''),
            'xiangou'  => (int) input('post.xiangou', 0),
            'xianshou' => (int) input('post.xianshou', 0),
            'is_on'    => (int) input('post.is_on', 0),
        ];
        if ($data['title'] === '') {
            return $this->back('矿机名称不能为空');
        }
        if ($data['price'] <= 0) {
            return $this->back('矿机单价必须大于0');
        }
        if ($data['yszq'] <= 0) {
            return $this->back('运行周期必须大于0');
        }

        $file = request()->file('thumb');
        if ($file) {
            $ext = strtolower($file->getOriginalExtension());
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
                return $this->back('缩略图仅支持 jpg / png / gif');
            }
            if ($file->getSize() > 1000000) {
                return $this->back('缩略图不能超过 1MB');
            }
            try {
                $dir      = 'Public/Uploads/' . date('Ymd');
                $saveName = uniqid() . '.' . $ext;
                $file->move(public_path() . $dir, $saveName);
                $data['thumb'] = '/' . $dir . '/' . $saveName;
            } catch (\Throwable $e) {
                return $this->back('缩略图上传失败：' . $e->getMessage());
            }
        }

        if ($id) {
            Db::name('product')->where('id', $id)->update($data);
            return $this->ok('修改成功', '/index.php/admin/shop/lists');
        }
        $data['inputtime'] = time();
        Db::name('product')->insert($data);
        return $this->ok('添加成功', '/index.php/admin/shop/lists');
    }

    public function productDel()
    {
        $id = input('get.id', 0, 'intval');
        if (!$id || !Db::name('product')->where('id', $id)->find()) {
            return $this->back('矿机不存在');
        }
        Db::name('product')->where('id', $id)->delete();
        return $this->ok('删除矿机成功', '/index.php/admin/shop/lists');
    }

    /* ========================= 已购矿机 ========================= */

    public function orderlist()
    {
        $kw = input('get.kw', '', 'trim');

        $query = Db::name('order');
        if ($kw !== '') {
            $query->whereLike('user', '%' . $kw . '%');
        }

        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => 20,
            'query'     => request()->get(),
        ]);

        return $this->fetch('shop/order_list', [
            'title' => '矿机管理 / 已购矿机',
            'rows'  => $list->items(),
            'page'  => $list->render(),
            'kw'    => $kw,
        ]);
    }

    public function orderDetail()
    {
        $id    = input('get.id', 0, 'intval');
        $order = Db::name('order')->where('id', $id)->find();
        if (!$order) {
            return $this->back('订单不存在');
        }

        return $this->fetch('shop/order_detail', [
            'title' => '矿机管理 / 订单详情',
            'order' => $order,
        ]);
    }

    public function orderDel()
    {
        $id = input('get.id', 0, 'intval');
        if (!$id || !Db::name('order')->where('id', $id)->find()) {
            return $this->back('订单不存在');
        }
        Db::name('order')->where('id', $id)->delete();
        return $this->ok('删除订单成功', '/index.php/admin/shop/orderlist');
    }
}
