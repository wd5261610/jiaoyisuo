<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 项目帮扶（由旧站 Index:Project 迁移）
 */
class Project
{
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    public function index()
    {
        $cate = trim((string) input('get.cate', ''));
        $query = Db::name('project')->whereIn('status', [1, 2]);
        if ($cate !== '') {
            $query->where('cate', $cate);
        }
        $list = $query->order('sort asc, id desc')->select()->toArray();
        foreach ($list as $k => $v) {
            $list[$k]['percent'] = (float) $v['target_amount'] > 0
                ? min(100, round($v['raised_amount'] / $v['target_amount'] * 100, 1)) : 0;
            $list[$k]['remain'] = (float) $v['target_amount'] > 0
                ? max(0, $v['target_amount'] - $v['raised_amount']) : 0;
            $list[$k]['status_text'] = (int) $v['status'] === 1 ? '进行中' : '已结束';
        }

        $cates = [];
        foreach (Db::name('project')->whereIn('status', [1, 2])->select()->toArray() as $v) {
            if ($v['cate'] !== '' && !in_array($v['cate'], $cates, true)) {
                $cates[] = $v['cate'];
            }
        }

        $uid = (int) old_session('mid');

        return view('project/index', [
            'list'     => $list,
            'cates'    => $cates,
            'cate'     => $cate,
            'myAmount' => (float) Db::name('project_support')->where('uid', $uid)->sum('amount'),
            'myCount'  => Db::name('project_support')->where('uid', $uid)->count(),
        ]);
    }

    public function detail()
    {
        $id      = (int) input('get.id', 0);
        $project = Db::name('project')->where('id', $id)->find();
        if (!$project) {
            return $this->alert('项目不存在', '/index.php/index/project/index');
        }
        $project['percent'] = (float) $project['target_amount'] > 0
            ? min(100, round($project['raised_amount'] / $project['target_amount'] * 100, 1)) : 0;
        $project['remain'] = (float) $project['target_amount'] > 0
            ? max(0, $project['target_amount'] - $project['raised_amount']) : 0;

        $now = time();
        $project['can_join'] = ((int) $project['status'] === 1)
            && ((int) $project['start_time'] === 0 || $now >= (int) $project['start_time'])
            && ((int) $project['end_time'] === 0 || $now <= (int) $project['end_time'])
            && ((float) $project['target_amount'] <= 0 || (float) $project['raised_amount'] < (float) $project['target_amount']);
        $project['days_left'] = (int) $project['end_time'] > 0
            ? max(0, (int) ceil(((int) $project['end_time'] - $now) / 86400)) : 0;
        $project['unit_daily'] = ((int) $project['settle_type'] === 1 && (int) $project['period_days'] > 0)
            ? round($project['unit_amount'] * $project['return_rate'] / 100 / $project['period_days'], 4) : 0;
        $project['content_html'] = nl2br((string) $project['content']);

        $myList = Db::name('project_support')->where('project_id', $id)->where('uid', (int) old_session('mid'))
            ->order('id desc')->select()->toArray();
        foreach ($myList as &$m) {
            $m['addtime_text'] = $m['addtime'] ? date('Y-m-d H:i', (int) $m['addtime']) : '';
        }
        unset($m);

        return view('project/detail', [
            'project' => $project,
            'myList'  => $myList,
        ]);
    }

    public function support()
    {
        if (!request()->isPost()) {
            return $this->alert('请求方式错误', '/index.php/index/project/index');
        }
        $id      = (int) input('post.id', 0);
        $shares  = (int) input('post.shares', 0);
        $project = Db::name('project')->where('id', $id)->find();
        if (!$project) {
            return $this->alert('项目不存在', '/index.php/index/project/index');
        }
        if ((int) $project['status'] !== 1) {
            return $this->alert('该项目当前不可参与', '/index.php/index/project/detail?id=' . $id);
        }
        if ((int) $project['start_time'] > 0 && time() < (int) $project['start_time']) {
            return $this->alert('项目尚未开始', '/index.php/index/project/detail?id=' . $id);
        }
        if ((int) $project['end_time'] > 0 && time() > (int) $project['end_time']) {
            return $this->alert('项目已结束', '/index.php/index/project/detail?id=' . $id);
        }
        if ($shares < 1) {
            return $this->alert('请填写参与份数', '/index.php/index/project/detail?id=' . $id);
        }
        $unit = (float) $project['unit_amount'];
        if ($unit <= 0) {
            return $this->alert('项目未设置每份金额', '/index.php/index/project/detail?id=' . $id);
        }
        $amount = round($unit * $shares, 2);
        if ((float) $project['target_amount'] > 0 && (float) $project['raised_amount'] + $amount > (float) $project['target_amount'] + 0.001) {
            return $this->alert('超出项目剩余帮扶额度', '/index.php/index/project/detail?id=' . $id);
        }
        $member = current_member();
        if ((float) $member['jinbi'] < $amount) {
            return $this->alert('余额不足，请先充值', '/index.php/index/project/detail?id=' . $id);
        }
        $expect = round($amount * (float) $project['return_rate'] / 100, 2);
        $daily  = ((int) $project['settle_type'] === 1 && (int) $project['period_days'] > 0)
            ? round($expect / $project['period_days'], 2) : 0;

        Db::startTrans();
        try {
            Db::name('member')->where('id', $member['id'])->dec('jinbi', $amount)->update();
            add_jinbi_log($member['username'], $amount, '参与项目帮扶：' . $project['title'], 0);
            Db::name('project_support')->insert([
                'project_id'    => $id,
                'uid'           => $member['id'],
                'username'      => $member['username'],
                'shares'        => $shares,
                'amount'        => $amount,
                'expect_return' => $expect,
                'return_rate'   => $project['return_rate'],
                'daily_amount'  => $daily,
                'paid_days'     => 0,
                'paid_return'   => 0,
                'last_pay_date' => time(),
                'status'        => 0,
                'addtime'       => time(),
                'settle_time'   => 0,
            ]);
            Db::name('project')->where('id', $id)->inc('raised_amount', $amount)->update();
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->alert('帮扶失败，请重试', '/index.php/index/project/detail?id=' . $id);
        }

        return $this->alert('帮扶成功，可在「我的帮扶」查看', '/index.php/index/project/my');
    }

    public function my()
    {
        $uid  = (int) old_session('mid');
        $list = Db::name('project_support')->where('uid', $uid)->order('id desc')->select()->toArray();
        $titles = [];
        foreach (Db::name('project')->select()->toArray() as $v) {
            $titles[$v['id']] = $v['title'];
        }
        $totalAmount = 0;
        $totalReturn = 0;
        $paidReturn  = 0;
        foreach ($list as $k => $v) {
            $list[$k]['project_title'] = isset($titles[$v['project_id']]) ? $titles[$v['project_id']] : '项目已删除';
            $list[$k]['total_return']  = $v['amount'] + $v['expect_return'];
            $list[$k]['addtime_text']  = $v['addtime'] ? date('Y-m-d H:i', (int) $v['addtime']) : '';
            $list[$k]['settle_text']   = $v['settle_time'] ? date('Y-m-d H:i', (int) $v['settle_time']) : '';
            $totalAmount += $v['amount'];
            $totalReturn += $v['expect_return'];
            $paidReturn  += $v['paid_return'];
        }

        return view('project/my', [
            'list'        => $list,
            'totalAmount' => $totalAmount,
            'totalReturn' => $totalReturn,
            'paidReturn'  => $paidReturn,
        ]);
    }

    public function apply()
    {
        $uid      = (int) old_session('mid');
        $partner  = Db::name('partner_user')->where('uid', $uid)->find();
        $canApply = $partner && (int) $partner['status'] === 1;
        $myList   = Db::name('project_apply')->where('uid', $uid)->order('id desc')->select()->toArray();
        foreach ($myList as $k => $v) {
            $myList[$k]['time_text'] = $v['addtime'] ? date('Y-m-d H:i', (int) $v['addtime']) : '-';
        }

        return view('project/apply', [
            'canApply' => $canApply,
            'myList'   => $myList,
        ]);
    }

    public function applyHandle()
    {
        if (!request()->isPost()) {
            return $this->alert('请求方式错误', '/index.php/index/project/apply');
        }
        $uid     = (int) old_session('mid');
        $partner = Db::name('partner_user')->where('uid', $uid)->find();
        if (!$partner || (int) $partner['status'] !== 1) {
            return $this->alert('需先开通合伙人后才能提交项目申请', '/index.php/index/project/apply');
        }
        if (Db::name('project_apply')->where('uid', $uid)->where('status', 0)->find()) {
            return $this->alert('您有正在审核中的申请，请等待处理', '/index.php/index/project/apply');
        }
        $data = [
            'uid'           => $uid,
            'username'      => (string) old_session('username'),
            'title'         => trim((string) input('post.title', '')),
            'cate'          => trim((string) input('post.cate', '')),
            'intro'         => trim((string) input('post.intro', '')),
            'content'       => trim((string) input('post.content', '')),
            'target_amount' => (float) input('post.target_amount', 0),
            'unit_amount'   => (float) input('post.unit_amount', 0),
            'return_rate'   => (float) input('post.return_rate', 0),
            'period_days'   => (int) input('post.period_days', 0),
            'contact'       => trim((string) input('post.contact', '')),
            'status'        => 0,
            'addtime'       => time(),
        ];
        if ($data['title'] === '') {
            return $this->alert('请填写项目名称', '/index.php/index/project/apply');
        }
        if ($data['unit_amount'] <= 0) {
            return $this->alert('每份金额必须大于0', '/index.php/index/project/apply');
        }
        Db::name('project_apply')->insert($data);

        return $this->alert('申请已提交，请等待管理员审核', '/index.php/index/project/apply');
    }

    private function alert($info, $url)
    {
        $info = addslashes((string) $info);
        $url  = addslashes((string) $url);

        return '<meta charset="utf-8"><script>alert("' . $info . '");location.href="' . $url . '";</script>';
    }
}
