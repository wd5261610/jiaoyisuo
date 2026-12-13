<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台众权基金管理（由旧站 FundAction 迁移）
 */
class Fund extends Base
{
    /* ========================= 基金 ========================= */

    public function index()
    {
        $list = Db::name('fund')->order('sort', 'asc')->order('id', 'desc')->paginate([
            'list_rows' => 15,
            'query'     => request()->get(),
        ]);

        $holders = [];
        foreach (Db::name('fund_order')->field('fund_id,COUNT(DISTINCT uid) AS c')->group('fund_id')->select() as $r) {
            $holders[$r['fund_id']] = (int) $r['c'];
        }
        $orders = [];
        foreach (Db::name('fund_order')->field('fund_id,COUNT(*) AS c')->group('fund_id')->select() as $r) {
            $orders[$r['fund_id']] = (int) $r['c'];
        }

        $rows = $list->items();
        foreach ($rows as &$v) {
            $v['holder_count'] = $holders[$v['id']] ?? 0;
            $v['order_count']  = $orders[$v['id']] ?? 0;
        }
        unset($v);

        return $this->fetch('fund/index', [
            'title' => '众权基金 / 基金管理',
            'rows'  => $rows,
            'page'  => $list->render(),
        ]);
    }

    public function form()
    {
        $id = input('get.id', 0, 'intval');
        $vo = [];
        if ($id) {
            $vo = Db::name('fund')->where('id', $id)->find();
            if (!$vo) {
                return $this->back('基金不存在');
            }
        }

        return $this->fetch('fund/form', [
            'title' => '众权基金 / ' . ($vo ? '编辑基金' : '新增基金'),
            'vo'    => $vo,
        ]);
    }

    public function save()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/fund/index');
        }
        $id   = (int) input('post.id', 0);
        $data = [
            'name'             => input('post.name', '', 'trim'),
            'code'             => input('post.code', '', 'trim'),
            'intro'            => input('post.intro', '', 'trim'),
            'content'          => (string) input('post.content', ''),
            'min_amount'       => (float) input('post.min_amount', 0),
            'redeem_fee_rate'  => (float) input('post.redeem_fee_rate', 0),
            'hold_days'        => (int) input('post.hold_days', 0),
            'net_value'        => round((float) input('post.net_value', 1), 4),
            'status'           => (int) input('post.status', 1),
            'sort'             => (int) input('post.sort', 0),
        ];
        if ($data['name'] === '') {
            return $this->back('基金名称不能为空');
        }
        if ($data['net_value'] <= 0) {
            return $this->back('基金净值必须大于0');
        }
        if ($data['redeem_fee_rate'] < 0 || $data['redeem_fee_rate'] >= 100) {
            return $this->back('赎回费率需在 0 ~ 100 之间');
        }
        if ($data['hold_days'] < 0) {
            return $this->back('持有期不能为负数');
        }
        if ($data['min_amount'] < 0) {
            return $this->back('起投金额不能为负数');
        }

        $file = request()->file('cover');
        if ($file) {
            $ext = strtolower($file->getOriginalExtension());
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
                return $this->back('封面仅支持 jpg / png / gif 图片');
            }
            if ($file->getSize() > 2000000) {
                return $this->back('封面图片不能超过 2MB');
            }
            try {
                $saveName = uniqid() . '.' . $ext;
                $file->move(public_path() . 'Public/Funduploads', $saveName);
                $data['cover'] = $saveName;
            } catch (\Throwable $e) {
                return $this->back('封面上传失败：' . $e->getMessage());
            }
        }

        if ($id) {
            if (!Db::name('fund')->where('id', $id)->find()) {
                return $this->back('基金不存在');
            }
            Db::name('fund')->where('id', $id)->update($data);
            return $this->ok('保存成功', '/index.php/admin/fund/index');
        }

        $data['addtime']      = time();
        $data['total_shares'] = 0;
        $data['total_amount'] = 0;
        $fid = Db::name('fund')->insertGetId($data);
        Db::name('fund_nav')->insert([
            'fund_id'   => $fid,
            'net_value' => $data['net_value'],
            'nav_date'  => strtotime(date('Y-m-d')),
            'addtime'   => time(),
        ]);
        return $this->ok('添加成功', '/index.php/admin/fund/index');
    }

    // 上架 / 下架
    public function toggle()
    {
        $id = input('get.id', 0, 'intval');
        $vo = Db::name('fund')->where('id', $id)->find();
        if (!$vo) {
            return $this->back('基金不存在');
        }
        $st = (int) $vo['status'] === 1 ? 0 : 1;
        Db::name('fund')->where('id', $id)->update(['status' => $st]);
        return $this->ok($st ? '已上架' : '已下架', '/index.php/admin/fund/index');
    }

    public function del()
    {
        $id = input('get.id', 0, 'intval');
        if (!$id || !Db::name('fund')->where('id', $id)->find()) {
            return $this->back('基金不存在');
        }
        if (Db::name('fund_order')->where('fund_id', $id)->count() > 0) {
            return $this->back('该基金已有申赎记录，不能删除，请改为下架');
        }
        Db::name('fund')->where('id', $id)->delete();
        Db::name('fund_nav')->where('fund_id', $id)->delete();
        return $this->ok('删除成功', '/index.php/admin/fund/index');
    }

    /* ========================= 净值 ========================= */

    public function nav()
    {
        $funds = Db::name('fund')->order('sort', 'asc')->order('id', 'desc')->select();
        $fid   = input('get.fid', 0, 'intval');

        $query = Db::name('fund_nav');
        if ($fid) {
            $query->where('fund_id', $fid);
        }
        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => 20,
            'query'     => request()->get(),
        ]);

        $names = Db::name('fund')->column('name', 'id');
        $rows  = $list->items();
        foreach ($rows as &$v) {
            $v['fund_name'] = $names[$v['fund_id']] ?? '-';
        }
        unset($v);

        return $this->fetch('fund/nav', [
            'title'    => '众权基金 / 净值发布',
            'funds'    => $funds,
            'rows'     => $rows,
            'page'     => $list->render(),
            'fid'      => $fid,
            'navToday' => date('Y-m-d'),
        ]);
    }

    public function publishNav()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/fund/nav');
        }
        $fid     = (int) input('post.fund_id', 0);
        $nv      = round((float) input('post.net_value', 0), 4);
        $dateStr = input('post.nav_date', '', 'trim');
        $date    = $dateStr ? strtotime($dateStr) : strtotime(date('Y-m-d'));

        $fund = Db::name('fund')->where('id', $fid)->find();
        if (!$fund) {
            return $this->back('基金不存在');
        }
        if ($nv <= 0) {
            return $this->back('净值必须大于0');
        }
        if (!$date) {
            return $this->back('净值日期格式不正确');
        }

        $exists = Db::name('fund_nav')->where('fund_id', $fid)->where('nav_date', $date)->find();
        if ($exists) {
            Db::name('fund_nav')->where('id', $exists['id'])->update([
                'net_value' => $nv,
                'addtime'   => time(),
            ]);
        } else {
            Db::name('fund_nav')->insert([
                'fund_id'   => $fid,
                'net_value' => $nv,
                'nav_date'  => $date,
                'addtime'   => time(),
            ]);
        }

        $latest = Db::name('fund_nav')->where('fund_id', $fid)->order('nav_date', 'desc')->order('id', 'desc')->find();
        Db::name('fund')->where('id', $fid)->update(['net_value' => $latest['net_value']]);

        return $this->ok('净值发布成功', '/index.php/admin/fund/nav?fid=' . $fid);
    }

    /* ========================= 申赎记录 ========================= */

    public function orders()
    {
        $fid  = input('get.fid', 0, 'intval');
        $type = input('get.type', '-1', 'trim');
        $kw   = input('get.kw', '', 'trim');

        $query = Db::name('fund_order');
        if ($fid) {
            $query->where('fund_id', $fid);
        }
        if ($type !== '-1' && $type !== '') {
            $query->where('type', (int) $type);
        }
        if ($kw !== '') {
            $query->whereLike('username', '%' . $kw . '%');
        }

        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => 20,
            'query'     => request()->get(),
        ]);

        $names = Db::name('fund')->column('name', 'id');
        $rows  = $list->items();
        foreach ($rows as &$v) {
            $v['fund_name'] = $names[$v['fund_id']] ?? '-';
        }
        unset($v);

        return $this->fetch('fund/orders', [
            'title' => '众权基金 / 申赎记录',
            'funds' => Db::name('fund')->order('sort', 'asc')->order('id', 'desc')->select(),
            'rows'  => $rows,
            'page'  => $list->render(),
            'fid'   => $fid,
            'type'  => $type,
            'kw'    => $kw,
        ]);
    }
}
