<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台项目帮扶管理（由旧站 ProjectAction 迁移）
 */
class Project extends Base
{
    protected $listRows = 15;

    /* ========================= 项目管理 ========================= */

    public function index()
    {
        $kw = input('get.kw', '', 'trim');
        $st = input('get.st', '-1', 'trim');

        $query = Db::name('project');
        if ($kw !== '') {
            $query->whereLike('title', '%' . $kw . '%');
        }
        if ($st !== '-1' && $st !== '') {
            $query->where('status', (int) $st);
        }

        $list = $query->order('sort', 'asc')->order('id', 'desc')->paginate([
            'list_rows' => $this->listRows,
            'query'     => request()->get(),
        ]);

        $counts = [];
        foreach (Db::name('project_support')->field('project_id,COUNT(*) AS cnt')->group('project_id')->select() as $r) {
            $counts[$r['project_id']] = (int) $r['cnt'];
        }

        $rows = $list->items();
        foreach ($rows as &$v) {
            $v['percent'] = $v['target_amount'] > 0
                ? min(100, round($v['raised_amount'] / $v['target_amount'] * 100, 1))
                : 0;
            $v['support_count'] = $counts[$v['id']] ?? 0;
            $v['time_text'] = ($v['start_time'] ? date('Y-m-d', $v['start_time']) : '不限')
                . ' ~ ' . ($v['end_time'] ? date('Y-m-d', $v['end_time']) : '不限');
        }
        unset($v);

        return $this->fetch('project/index', [
            'title' => '项目帮扶 / 项目管理',
            'rows'  => $rows,
            'page'  => $list->render(),
            'kw'    => $kw,
            'st'    => $st,
        ]);
    }

    public function form()
    {
        $id = input('get.id', 0, 'intval');
        $vo = [];
        if ($id) {
            $vo = Db::name('project')->where('id', $id)->find();
            if (!$vo) {
                return $this->back('项目不存在');
            }
        }

        return $this->fetch('project/form', [
            'title' => '项目帮扶 / ' . ($vo ? '编辑项目' : '新增项目'),
            'vo'    => $vo,
        ]);
    }

    public function save()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/project/index');
        }
        $id   = (int) input('post.id', 0);
        $data = [
            'title'         => input('post.title', '', 'trim'),
            'cate'          => input('post.cate', '', 'trim'),
            'intro'         => input('post.intro', '', 'trim'),
            'content'       => (string) input('post.content', ''),
            'target_amount' => (float) input('post.target_amount', 0),
            'unit_amount'   => (float) input('post.unit_amount', 0),
            'return_rate'   => (float) input('post.return_rate', 0),
            'period_days'   => (int) input('post.period_days', 0),
            'settle_type'   => (int) input('post.settle_type', 0),
            'start_time'    => input('post.start_time') ? strtotime((string) input('post.start_time')) : 0,
            'end_time'      => input('post.end_time') ? strtotime((string) input('post.end_time')) : 0,
            'status'        => (int) input('post.status', 1),
            'sort'          => (int) input('post.sort', 0),
        ];
        if ($data['title'] === '') {
            return $this->back('项目名称不能为空');
        }
        if ($data['unit_amount'] <= 0) {
            return $this->back('每份金额必须大于0');
        }
        if ($data['settle_type'] == 1 && $data['period_days'] <= 0) {
            return $this->back('按日收益模式必须填写项目周期（天）');
        }
        if ($data['target_amount'] < 0 || $data['return_rate'] < 0) {
            return $this->back('目标金额和收益率不能为负数');
        }

        $file = request()->file('cover');
        if ($file) {
            $ext = strtolower($file->getOriginalExtension());
            if (!in_array($ext, ['jpg', 'gif', 'png', 'jpeg'], true)) {
                return $this->back('封面仅支持 jpg / png / gif 图片');
            }
            if ($file->getSize() > 2000000) {
                return $this->back('封面图片不能超过 2MB');
            }
            try {
                $saveName = uniqid() . '.' . $ext;
                $file->move(public_path() . 'Public/Projectuploads', $saveName);
                $data['cover'] = $saveName;
            } catch (\Throwable $e) {
                return $this->back('图片上传失败：' . $e->getMessage());
            }
        }

        if ($id) {
            Db::name('project')->where('id', $id)->update($data);
            return $this->ok('保存成功', '/index.php/admin/project/index');
        }
        $data['addtime']       = time();
        $data['raised_amount'] = 0;
        Db::name('project')->insert($data);
        return $this->ok('添加成功', '/index.php/admin/project/index');
    }

    // 上架 / 下架
    public function toggle()
    {
        $id = input('get.id', 0, 'intval');
        $vo = Db::name('project')->where('id', $id)->find();
        if (!$vo) {
            return $this->back('项目不存在');
        }
        $st = (int) $vo['status'] === 1 ? 0 : 1;
        Db::name('project')->where('id', $id)->update(['status' => $st]);
        return $this->ok($st ? '已上架' : '已下架', '/index.php/admin/project/index');
    }

    public function del()
    {
        $id = input('get.id', 0, 'intval');
        if (!$id || !Db::name('project')->where('id', $id)->find()) {
            return $this->back('项目不存在');
        }
        if (Db::name('project_support')->where('project_id', $id)->count() > 0) {
            return $this->back('该项目已有帮扶记录，不能删除，请改为下架');
        }
        Db::name('project')->where('id', $id)->delete();
        return $this->ok('删除成功', '/index.php/admin/project/index');
    }

    /* ========================= 帮扶记录 ========================= */

    public function supports()
    {
        $pid = input('get.pid', 0, 'intval');
        $kw  = input('get.kw', '', 'trim');

        $query = Db::name('project_support');
        if ($pid) {
            $query->where('project_id', $pid);
        }
        if ($kw !== '') {
            $query->whereLike('username', '%' . $kw . '%');
        }

        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => 20,
            'query'     => request()->get(),
        ]);

        $projects = Db::name('project')->order('id', 'desc')->select()->toArray();
        $titles   = array_column($projects, 'title', 'id');

        $rows = $list->items();
        foreach ($rows as &$v) {
            $v['project_title'] = $titles[$v['project_id']] ?? '-';
            $v['total_return']  = $v['amount'] + $v['expect_return'];
        }
        unset($v);

        return $this->fetch('project/supports', [
            'title'    => '项目帮扶 / 帮扶记录',
            'rows'     => $rows,
            'projects' => $projects,
            'page'     => $list->render(),
            'pid'      => $pid,
            'kw'       => $kw,
        ]);
    }

    // 结算：一次性模式发放本金+收益；按日模式发放本金+剩余收益
    public function settle()
    {
        $id      = input('get.id', 0, 'intval');
        $project = Db::name('project')->where('id', $id)->find();
        if (!$project) {
            return $this->back('项目不存在');
        }
        if ((int) $project['status'] === 3) {
            return $this->back('该项目已结算');
        }
        $list = Db::name('project_support')->where('project_id', $id)->where('status', 0)->select();
        if (!$list) {
            return $this->back('没有待结算的帮扶记录');
        }

        $total = 0;
        foreach ($list as $v) {
            if ((int) $project['settle_type'] === 1) {
                $unpaidDays = max(0, (int) $project['period_days'] - (int) $v['paid_days']);
                $pending    = round((float) $v['daily_amount'] * $unpaidDays, 2);
                $money      = (float) $v['amount'] + $pending;
                $desc       = '项目帮扶到期结算（本金+剩余收益）：' . $project['title'];
            } else {
                $money = (float) $v['amount'] + (float) $v['expect_return'];
                $desc  = '项目帮扶结算（本金+收益）：' . $project['title'];
            }

            Db::name('member')->where('id', $v['uid'])->inc('jinbi', $money)->update();
            add_jinbi_log($v['username'], $money, $desc, 1, 0);
            Db::name('project_support')->where('id', $v['id'])->update([
                'status'      => 1,
                'settle_time' => time(),
                'paid_return' => (float) $v['paid_return'] + ($money - (float) $v['amount']),
            ]);
            $total += $money;
        }
        Db::name('project')->where('id', $id)->update(['status' => 3]);

        return $this->ok('结算完成，共发放 ' . $total . ' 元，涉及 ' . count($list) . ' 笔记录', '/index.php/admin/project/index');
    }

    // 按日收益发放
    public function payDaily()
    {
        $id      = input('get.id', 0, 'intval');
        $project = Db::name('project')->where('id', $id)->find();
        if (!$project) {
            return $this->back('项目不存在');
        }
        if ((int) $project['settle_type'] !== 1) {
            return $this->back('该项目不是按日收益模式');
        }
        if ((int) $project['status'] === 3) {
            return $this->back('该项目已结算');
        }
        $list = Db::name('project_support')->where('project_id', $id)->where('status', 0)->select();
        if (!$list) {
            return $this->back('没有可发放收益的记录');
        }

        $now   = time();
        $total = 0;
        $cnt   = 0;
        foreach ($list as $v) {
            $last       = $v['last_pay_date'] ? (int) $v['last_pay_date'] : (int) $v['addtime'];
            $dueDays    = (int) floor(($now - $last) / 86400);
            $remainDays = max(0, (int) $project['period_days'] - (int) $v['paid_days']);
            $days       = min($dueDays, $remainDays);
            if ($days <= 0) {
                continue;
            }
            $money = round((float) $v['daily_amount'] * $days, 2);
            if ($money <= 0) {
                continue;
            }

            Db::name('member')->where('id', $v['uid'])->inc('jinbi', $money)->update();
            add_jinbi_log($v['username'], $money, '项目帮扶每日收益：' . $project['title'], 1, 0);
            Db::name('project_support')->where('id', $v['id'])->update([
                'paid_days'     => (int) $v['paid_days'] + $days,
                'paid_return'   => (float) $v['paid_return'] + $money,
                'last_pay_date' => $last + $days * 86400,
            ]);
            $total += $money;
            $cnt++;
        }
        if (!$cnt) {
            return $this->back('暂无可发放收益（未满 1 天或已发放完周期）');
        }

        return $this->ok('收益发放完成，共 ' . $total . ' 元，涉及 ' . $cnt . ' 笔', '/index.php/admin/project/index');
    }

    /* ========================= 项目申请 ========================= */

    public function applies()
    {
        $st = input('get.st', '-1', 'trim');

        $query = Db::name('project_apply');
        if ($st !== '-1' && $st !== '') {
            $query->where('status', (int) $st);
        }

        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => 20,
            'query'     => request()->get(),
        ]);

        return $this->fetch('project/applies', [
            'title' => '项目帮扶 / 项目申请',
            'rows'  => $list->items(),
            'page'  => $list->render(),
            'st'    => $st,
        ]);
    }

    // 审核：st=1 通过并生成项目，st=2 拒绝
    public function auditApply()
    {
        $id = input('get.id', 0, 'intval');
        $st = (int) input('get.st', 0);
        if (!in_array($st, [1, 2], true)) {
            return $this->back('参数错误');
        }
        $vo = Db::name('project_apply')->where('id', $id)->find();
        if (!$vo) {
            return $this->back('申请不存在');
        }
        if ((int) $vo['status'] !== 0) {
            return $this->back('该申请已处理');
        }

        if ($st === 1) {
            $pid = Db::name('project')->insertGetId([
                'title'         => $vo['title'],
                'cover'         => '',
                'cate'          => $vo['cate'],
                'intro'         => $vo['intro'],
                'content'       => $vo['content'],
                'target_amount' => $vo['target_amount'],
                'unit_amount'   => $vo['unit_amount'],
                'return_rate'   => $vo['return_rate'],
                'period_days'   => $vo['period_days'],
                'settle_type'   => 0,
                'start_time'    => 0,
                'end_time'      => 0,
                'raised_amount' => 0,
                'status'        => 1,
                'apply_id'      => $id,
                'sort'          => 0,
                'addtime'       => time(),
            ]);
            Db::name('project_apply')->where('id', $id)->update([
                'status'     => 1,
                'project_id' => $pid,
                'audit_time' => time(),
                'auditor'    => $this->adminname,
            ]);
            return $this->ok('已通过，并生成帮扶项目', '/index.php/admin/project/index');
        }

        Db::name('project_apply')->where('id', $id)->update([
            'status'     => 2,
            'audit_time' => time(),
            'auditor'    => $this->adminname,
        ]);
        return $this->ok('已拒绝该申请', '/index.php/admin/project/applies');
    }

    /* ========================= 统计报表 ========================= */

    public function stats()
    {
        $projects = Db::name('project')->order('id', 'desc')->select()->toArray();
        $counts  = [];
        $pending = [];
        $paid    = [];
        foreach (Db::name('project_support')->field('project_id,COUNT(*) AS cnt')->group('project_id')->select() as $r) {
            $counts[$r['project_id']] = (int) $r['cnt'];
        }
        foreach (Db::name('project_support')->where('status', 0)
                     ->field('project_id,SUM(amount) AS s')->group('project_id')->select() as $r) {
            $pending[$r['project_id']] = (float) $r['s'];
        }
        foreach (Db::name('project_support')
                     ->field('project_id,SUM(paid_return) AS s')->group('project_id')->select() as $r) {
            $paid[$r['project_id']] = (float) $r['s'];
        }

        foreach ($projects as &$v) {
            $v['support_count']  = $counts[$v['id']] ?? 0;
            $v['pending_amount'] = (float) ($pending[$v['id']] ?? 0);
            $v['paid_total']     = (float) ($paid[$v['id']] ?? 0);
        }
        unset($v);

        $top = Db::name('project_support')
            ->field('username,SUM(amount) AS total,COUNT(*) AS cnt')
            ->group('username')
            ->order('total', 'desc')
            ->limit(10)
            ->select();

        return $this->fetch('project/stats', [
            'title'            => '项目帮扶 / 统计报表',
            'projects'         => $projects,
            'top'              => $top,
            'projectCount'     => Db::name('project')->count(),
            'raised'           => (float) Db::name('project')->sum('raised_amount'),
            'supportCount'     => Db::name('project_support')->count(),
            'pendingPrincipal' => (float) Db::name('project_support')->where('status', 0)->sum('amount'),
            'paidReturn'       => (float) Db::name('project_support')->sum('paid_return'),
        ]);
    }

    // 导出帮扶明细 CSV
    public function export()
    {
        $list   = Db::name('project_support')->order('id', 'desc')->select();
        $titles = Db::name('project')->column('title', 'id');

        $fp = fopen('php://temp', 'r+');
        fputcsv($fp, ['ID', '项目', '会员', '份数', '出资金额', '收益率(%)', '预期收益', '每日收益', '已发放天数', '已发放收益', '状态', '参与时间', '结算时间']);
        foreach ($list as $v) {
            fputcsv($fp, [
                $v['id'],
                $titles[$v['project_id']] ?? '-',
                $v['username'],
                $v['shares'],
                $v['amount'],
                $v['return_rate'],
                $v['expect_return'],
                $v['daily_amount'],
                $v['paid_days'],
                $v['paid_return'],
                (int) $v['status'] === 1 ? '已结算' : '进行中',
                $v['addtime'] ? date('Y-m-d H:i', $v['addtime']) : '',
                $v['settle_time'] ? date('Y-m-d H:i', $v['settle_time']) : '',
            ]);
        }
        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);

        return response("\xEF\xBB\xBF" . $csv)
            ->header([
                'Content-Type'        => 'text/csv; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="bangfu_' . date('YmdHis') . '.csv"',
            ]);
    }
}
