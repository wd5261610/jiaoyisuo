<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台会员管理（由旧站 MemberAction 迁移）
 */
class Member extends Base
{
    // 列表每页条数
    protected $listRows = 20;

    // 奖衔名称（旧站 xian()）
    const XIAN = [
        0 => '普通会员',
        1 => '主    任',
        2 => '一星经理',
        3 => '二星经理',
        4 => '三星经理',
        5 => '四星经理',
        6 => '五星经理',
        7 => '董    事',
    ];

    /* ========================= 会员等级 ========================= */

    public function member_group()
    {
        $list = Db::name('member_group')->order('level', 'asc')->select();
        return $this->fetch('member/member_group', [
            'title' => '会员管理 / 会员等级',
            'list'  => $list,
        ]);
    }

    public function editGroup()
    {
        $groupid = input('get.groupid', 0, 'intval');
        $group   = Db::name('member_group')->where('groupid', $groupid)->find();
        if (!$group) {
            return $this->back('会员组不存在');
        }
        return $this->fetch('member/edit_group', [
            'title' => '会员管理 / 修改会员等级',
            'group' => $group,
        ]);
    }

    public function saveGroup()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/member/member_group');
        }
        $groupid = input('post.groupid', 0, 'intval');
        $group   = Db::name('member_group')->where('groupid', $groupid)->find();
        if (!$group) {
            return $this->back('会员组不存在');
        }
        $name = input('post.name', '', 'trim');
        if ($name === '') {
            return $this->back('会员组名称不能为空');
        }
        Db::name('member_group')->where('groupid', $groupid)->update([
            'name'       => $name,
            'tjjnum'     => (int) input('post.tjjnum', 0),
            'teamnum'    => (int) input('post.teamnum', 0),
            'teamsuanli' => (float) input('post.teamsuanli', 0),
            'mysuanli'   => (float) input('post.mysuanli', 0),
            'csbl'       => (float) input('post.csbl', 0),
            'shouxu'     => (float) input('post.shouxu', 0),
            'ldj'        => (int) input('post.ldj', 0),
        ]);
        return $this->ok('会员组修改成功', '/index.php/admin/member/member_group');
    }

    /* ========================= 会员列表 ========================= */

    // 未完善资料会员：level=0 且 未填真实姓名
    public function unwan()
    {
        $query = Db::name('member')
            ->where('level', 0)
            ->where('checkstatus', 0)
            ->where('truename', '');
        return $this->reviewList($query, 'member/review', '会员管理 / 未完善资料会员');
    }

    // 未审核会员：已提交资料待审核
    public function uncheck()
    {
        $query = Db::name('member')
            ->where('checkstatus', 0)
            ->where('truename', '<>', '')
            ->where('bzjstatus', 1);
        return $this->reviewList($query, 'member/review', '会员管理 / 未审核会员');
    }

    // 未通过会员
    public function notcheck()
    {
        $query = Db::name('member')
            ->where('level', 0)
            ->where('checkstatus', 2);
        $list = $this->reviewPaginate($query);
        return $this->fetch('member/notcheck', [
            'title'    => '会员管理 / 未通过会员',
            'rows'     => $list['rows'],
            'page'     => $list['page'],
            'username' => $list['username'],
        ]);
    }

    // 已审核会员
    public function check()
    {
        $query = Db::name('member')->where('level', '>', 0)->where('checkstatus', 3);

        $pid = input('get.pid', 0, 'intval');
        if ($pid) {
            $query->where('parent_id', $pid);
        }

        $type     = input('get.type', 0, 'intval');
        $typename = input('get.typename', '', 'trim');
        if ($typename !== '') {
            if ($type === 1) {
                $query->where('id', (int) $typename);
            } elseif ($type === 2) {
                $query->where('truename', $typename);
            } elseif ($type === 3) {
                $query->where('mobile', $typename);
            } elseif ($type === 4) {
                $query->where('username', $typename);
            }
        }

        list($order, $sort) = $this->sortOf([
            'id', 'parentcount', 'gamecount', 'mygonglv', 'teamgonglv',
            'jinbi', 'qjinbi', 'shopstatus', 'regdate', 'checkdate',
        ]);

        $list = $query->order($order, $sort)->paginate([
            'list_rows' => $this->listRows,
            'query'     => request()->get(),
        ]);

        return $this->fetch('member/check', [
            'title'    => '会员管理 / 已审核会员',
            'rows'     => $this->withLevelName($list->items()),
            'page'     => $list->render(),
            'type'     => $type,
            'typename' => $typename,
            'pid'      => $pid,
            'order'    => $order,
            'sort'     => $sort,
        ]);
    }

    // 已封停会员
    public function lockuser()
    {
        $query = Db::name('member')
            ->where('lock', 1)
            ->where('level', '>', 0)
            ->where('checkstatus', 3);

        $type     = input('get.type', 0, 'intval');
        $typename = input('get.typename', '', 'trim');
        if ($typename !== '') {
            if ($type === 1) {
                $query->where('id', (int) $typename);
            } elseif ($type === 2) {
                $query->where('truename', $typename);
            } elseif ($type === 3) {
                $query->where('mobile', $typename);
            }
        }

        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => $this->listRows,
            'query'     => request()->get(),
        ]);

        return $this->fetch('member/lockuser', [
            'title'    => '会员管理 / 已经封停会员',
            'rows'     => $this->withLevelName($list->items()),
            'page'     => $list->render(),
            'type'     => $type,
            'typename' => $typename,
        ]);
    }

    /* ========================= 会员审核 ========================= */

    public function chekuser()
    {
        $id     = input('get.id', 0, 'intval');
        $member = Db::name('member')->where('id', $id)->find();
        if (!$member) {
            return $this->back('会员不存在');
        }
        if ((int) $member['checkstatus'] === 3) {
            return $this->ok('该会员已经审核通过', '/index.php/admin/member/check');
        }

        $nextId = Db::name('member')
            ->where('id', '>', $id)
            ->where('checkstatus', 0)
            ->where('truename', '<>', '')
            ->order('id', 'asc')
            ->value('id');

        return $this->fetch('member/chekuser', [
            'title'  => '会员管理 / 会员审核',
            'member' => $member,
            'nextId' => $nextId ?: 0,
        ]);
    }

    public function chekuserHandle()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/member/uncheck');
        }
        $id      = (int) input('post.id', 0);
        $status  = (int) input('post.checkstatus', 0);
        $member  = Db::name('member')->where('id', $id)->find();
        if (!$member) {
            return $this->back('会员不存在');
        }
        if (!in_array($status, [2, 3], true)) {
            return $this->back('请选择审核结果');
        }

        $data = ['checkstatus' => $status];
        if ($status === 3) {
            $data['liyou'] = '';
            $data['level'] = 1;
            $res = $this->rewardFreeMiner($id);
            if (!$res['ok']) {
                return $this->back($res['msg']);
            }
        } else {
            $data['liyou'] = input('post.liyou', '', 'trim');
        }

        Db::name('member')->where('id', $id)->update($data);

        $nextId = Db::name('member')
            ->where('checkstatus', 0)
            ->where('truename', '<>', '')
            ->order('id', 'asc')
            ->value('id');
        if ($nextId) {
            return $this->ok('审核成功', '/index.php/admin/member/chekuser?id=' . $nextId);
        }
        return $this->ok('审核成功', '/index.php/admin/member/check');
    }

    /* ========================= 会员操作 ========================= */

    // 封号 / 解封
    public function setLock()
    {
        $id   = input('get.id', 0, 'intval');
        $lock = input('get.lock', 0, 'intval') ? 1 : 0;
        if (!$id || !Db::name('member')->where('id', $id)->find()) {
            return $this->back('会员不存在');
        }
        Db::name('member')->where('id', $id)->update(['lock' => $lock]);
        return $this->ok($lock ? '已封停' : '已解封', '/index.php/admin/member/check');
    }

    // 开通 / 查封商户
    public function editShop()
    {
        $id         = input('get.id', 0, 'intval');
        $shopstatus = input('get.shopstatus', 0, 'intval');
        if (!$id || !Db::name('member')->where('id', $id)->find()) {
            return $this->back('会员不存在');
        }
        Db::name('member')->where('id', $id)->update(['shopstatus' => $shopstatus]);
        return $this->ok('商户状态已更新', '/index.php/admin/member/check');
    }

    // 批量封停 / 解封
    public function setuser()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/member/check');
        }
        $ids  = input('post.userid/a', []);
        $type = (int) input('post.set_type', 0);
        $ids  = array_values(array_filter(array_map('intval', (array) $ids)));
        if (!$ids) {
            return $this->back('请选择会员');
        }
        if (!in_array($type, [1, 2], true)) {
            return $this->back('请选择操作类型');
        }
        Db::name('member')->whereIn('id', $ids)->update(['lock' => $type === 1 ? 1 : 0]);
        return $this->ok('操作成功', '/index.php/admin/member/check');
    }

    public function editMember()
    {
        $id     = input('get.id', 0, 'intval');
        $member = Db::name('member')->where('id', $id)->find();
        if (!$member) {
            return $this->back('会员不存在');
        }
        return $this->fetch('member/edit_member', [
            'title'  => '会员管理 / 修改会员信息',
            'member' => $member,
            'groups' => Db::name('member_group')->order('level', 'asc')->select(),
        ]);
    }

    public function saveMember()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/member/check');
        }
        $id     = (int) input('post.id', 0);
        $member = Db::name('member')->where('id', $id)->find();
        if (!$member) {
            return $this->back('会员不存在');
        }
        $username = input('post.username', '', 'trim');
        if ($username === '') {
            return $this->back('会员账号不能为空');
        }
        $exists = Db::name('member')->where('username', $username)->where('id', '<>', $id)->value('id');
        if ($exists) {
            return $this->back('该会员账号已存在');
        }

        $data = [
            'username' => $username,
            'truename' => input('post.truename', '', 'trim'),
            'mobile'   => input('post.mobile', '', 'trim'),
            'level'    => (int) input('post.level', $member['level']),
        ];
        $password = (string) input('post.password', '');
        if ($password !== '') {
            $data['password'] = md5($password);
        }
        $password2 = (string) input('post.password2', '');
        if ($password2 !== '') {
            $data['password2'] = md5($password2);
        }

        Db::name('member')->where('id', $id)->update($data);
        return $this->ok('编辑成功', '/index.php/admin/member/check');
    }

    // 删除未审核会员
    public function deleteMember()
    {
        $id     = input('get.id', 0, 'intval');
        $member = Db::name('member')->where('id', $id)->find();
        if (!$member) {
            return $this->back('会员不存在');
        }
        $deleted = Db::name('member')->where('id', $id)->where('status', 0)->delete();
        if (!$deleted) {
            return $this->back('删除失败，该会员状态不允许删除');
        }
        // 清理安置人左右区信息
        if ($member['my_jd'] === 'left') {
            Db::name('member')->where('username', $member['fparent'])->update(['left' => null]);
        } elseif ($member['my_jd'] === 'right') {
            Db::name('member')->where('username', $member['fparent'])->update(['right' => null]);
        }
        return $this->ok('删除成功', '/index.php/admin/member/uncheck');
    }

    // 后台直接登录会员前台
    public function inMember()
    {
        $username = input('get.u', '', 'trim');
        $member   = Db::name('member')->where('username', $username)->find();
        if (!$member) {
            return $this->back('会员不存在');
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $_SESSION['mid']              = (int) $member['id'];
        $_SESSION['username']         = $member['username'];
        $_SESSION['usersecondlogin']  = '1';
        $_SESSION['member']           = 'adminlogin';
        return redirect('/');
    }

    /* ========================= 金币充值 ========================= */

    public function addJinbi()
    {
        $id     = input('get.id', 0, 'intval');
        $member = Db::name('member')->where('id', $id)->find();
        if (!$member) {
            return $this->back('会员不存在');
        }
        $list = Db::name('jinbidetail')
            ->where('member', $member['username'])
            ->where('desc', '平台充值')
            ->order('id', 'desc')
            ->paginate([
                'list_rows' => $this->listRows,
                'query'     => request()->get(),
            ]);

        return $this->fetch('member/add_jinbi', [
            'title'  => '会员管理 / 会员充值',
            'member' => $member,
            'rows'   => $list->items(),
            'page'   => $list->render(),
        ]);
    }

    public function addJinbiHandle()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/member/check');
        }
        $id     = (int) input('post.id', 0);
        $jinbi  = (float) input('post.jinbi', 0);
        $member = Db::name('member')->where('id', $id)->find();
        if (!$member) {
            return $this->back('会员不存在');
        }
        if ($jinbi == 0) {
            return $this->back('请输入充值金额');
        }

        $old = (float) $member['jinbi'];
        if ($jinbi > 0) {
            Db::name('member')->where('id', $id)->inc('jinbi', $jinbi)->update();
            $row = ['adds' => $jinbi, 'reduce' => 0, 'balance' => $old + $jinbi];
            $msg = '充值成功';
        } else {
            $jinbi = abs($jinbi);
            Db::name('member')->where('id', $id)->dec('jinbi', $jinbi)->update();
            $row = ['adds' => 0, 'reduce' => $jinbi, 'balance' => max(0, $old - $jinbi)];
            $msg = '扣除成功';
        }

        Db::name('jinbidetail')->insert(array_merge($row, [
            'jid'        => 0,
            'type'       => 0,
            'member'     => $member['username'],
            'addtime'    => time(),
            'statustime' => 0,
            'desc'       => '平台充值',
            'status'     => 1,
        ]));

        return $this->ok($msg, '/index.php/admin/member/check');
    }

    /* ========================= 赠送矿机 / 发放奖励 ========================= */

    // 赠送矿机
    public function gaward()
    {
        return $this->fetch('member/gaward', [
            'title'    => '会员管理 / 赠送矿机',
            'products' => $this->products(),
        ]);
    }

    public function gawardPost()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/member/gaward');
        }
        $username  = input('post.username', '', 'trim');
        $productId = (int) input('post.num', 0);
        if ($username === '') {
            return $this->back('请输入会员账号');
        }
        if (!$productId) {
            return $this->back('请选择矿机');
        }
        $member  = Db::name('member')->where('username', $username)->find();
        $product = Db::name('product')->where('id', $productId)->find();
        if (!$member) {
            return $this->back('没有该会员，请正确输入');
        }
        if (!$product) {
            return $this->back('矿机不存在');
        }

        $this->giveMiner((int) $member['id'], $productId, 1);
        $this->addAwardLog((int) $member['id'], 1, 0, 1, $productId);

        return $this->ok('执行成功', '/index.php/admin/member/gaward');
    }

    // 发放奖励
    public function award()
    {
        return $this->fetch('member/award', [
            'title'    => '会员管理 / 发放奖励',
            'groups'   => Db::name('member_group')->order('level', 'asc')->select(),
            'products' => $this->products(),
        ]);
    }

    public function awardPost()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/member/award');
        }
        $groupLevel = (int) input('post.userortype_id', 0);
        $sendStyle  = (int) input('post.send_style', 0);
        $productId  = (int) input('post.num', 0);
        $jinbiNum   = (float) input('post.num2', 0);
        $isInclude  = (int) input('post.is_include', 0);

        if (!$groupLevel) {
            return $this->back('请选择会员级别');
        }
        if ($sendStyle === 1 && !$productId) {
            return $this->back('请选择矿机');
        }
        if ($sendStyle === 2 && $jinbiNum <= 0) {
            return $this->back('请输入金币数量');
        }
        if (!in_array($sendStyle, [1, 2], true)) {
            return $this->back('请选择发放种类');
        }

        $query = Db::name('member')->where('level', $groupLevel);
        if (!$isInclude) {
            $sent = Db::name('member_award_log')
                ->where('send_type', 1)
                ->where('userortype_id', $groupLevel)
                ->where('send_style', $sendStyle)
                ->when($sendStyle === 1, function ($q) use ($productId) {
                    $q->where('num', $productId);
                })
                ->column('user_id');
            if ($sent) {
                $query->whereNotIn('id', $sent);
            }
        }

        $members = $query->field('id')->select();
        foreach ($members as $m) {
            if ($sendStyle === 1) {
                $this->giveMiner((int) $m['id'], $productId, 1);
                $this->addAwardLog((int) $m['id'], 1, $groupLevel, 1, $productId);
            } else {
                Db::name('member')->where('id', $m['id'])->inc('jinbi', $jinbiNum)->update();
                $this->addAwardLog((int) $m['id'], 1, $groupLevel, 2, (int) $jinbiNum);
            }
        }

        return $this->ok('执行成功', '/index.php/admin/member/award');
    }

    // 可发放人数（旧站 getpnum 异步接口）
    public function getpnum()
    {
        $groupLevel = (int) input('post.userortype_id', 0);
        $isInclude  = (int) input('post.is_include', 0);
        $sendStyle  = (int) input('post.send_style', 0);
        $productId  = (int) input('post.num', 0);

        $count = 0;
        if ($groupLevel && in_array($sendStyle, [1, 2], true)) {
            $query = Db::name('member')->where('level', $groupLevel);
            if (!$isInclude) {
                $sent = Db::name('member_award_log')
                    ->where('send_type', 1)
                    ->where('userortype_id', $groupLevel)
                    ->where('send_style', $sendStyle)
                    ->when($sendStyle === 1 && $productId, function ($q) use ($productId) {
                        $q->where('num', $productId);
                    })
                    ->column('user_id');
                if ($sent) {
                    $query->whereNotIn('id', $sent);
                }
            }
            $count = $query->count();
        }
        return json(['memberid_count' => $count]);
    }

    // 发放记录
    public function awardlist()
    {
        $userId = input('get.user_id', '', 'trim');
        $query  = Db::name('member_award_log');
        if ($userId !== '') {
            $query->where('user_id', (int) $userId);
        }
        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => 30,
            'query'     => request()->get(),
        ]);

        $rows = $list->items();
        if ($rows) {
            $uids = array_unique(array_column($rows, 'user_id'));
            $usernames = Db::name('member')->whereIn('id', $uids)->column('username', 'id');
            $levels    = Db::name('member_group')->column('name', 'level');
            $products  = Db::name('product')->column('title', 'id');
            foreach ($rows as &$r) {
                $r['username']   = $usernames[$r['user_id']] ?? '';
                $r['level_name'] = $levels[$r['userortype_id']] ?? '';
                $r['as_name']    = $r['send_style'] == 1
                    ? ($products[$r['num']] ?? '')
                    : $r['num'];
            }
            unset($r);
        }

        return $this->fetch('member/awardlist', [
            'title'  => '会员管理 / 发放奖励记录',
            'rows'   => $rows,
            'page'   => $list->render(),
            'userId' => $userId,
        ]);
    }

    /* ========================= 团队图 ========================= */

    // 团队排位图
    public function pw_list()
    {
        $top = Db::name('member')->where('username', '889001')->find();
        if (!$top) {
            $top = Db::name('member')->where('parent_id', 0)->order('id', 'asc')->find();
        }
        if (!$top) {
            return $this->back('暂无会员数据，无法生成排位图');
        }

        $down = $this->allMemberDown([$top['left'], $top['right']]);
        $cs   = input('get.cs', '', 'trim');
        if ($cs === '' || !in_array($cs, $down, true)) {
            $cs = $top['username'];
        }

        return $this->fetch('member/pw_list', [
            'title'         => '会员管理 / 团队排位图',
            'html'          => $this->pyramid($cs, 1),
            'root_username' => $top['username'],
            'cs'            => $cs,
        ]);
    }

    // 团队树形图
    public function shu_list()
    {
        $rows = Db::name('member')
            ->field('id,username,parentcount,parent')
            ->order('id', 'asc')
            ->select();

        $byParent = [];
        foreach ($rows as $r) {
            $byParent[(string) $r['parent']][] = $r;
        }
        $roots = $byParent[''] ?? [];

        return $this->fetch('member/shu_list', [
            'title' => '会员管理 / 团队树形图',
            'html'  => $this->treeHtml($byParent, '', 0, []),
            'total' => count($rows),
            'roots' => count($roots),
        ]);
    }

    /* ========================= 内部方法 ========================= */

    /**
     * 审核类列表（未完善 / 未审核）
     */
    protected function reviewList($query, $view, $title)
    {
        $list = $this->reviewPaginate($query);
        return $this->fetch($view, [
            'title'    => $title,
            'rows'     => $list['rows'],
            'page'     => $list['page'],
            'username' => $list['username'],
            'base'     => '/index.php/admin/member/' . request()->action(),
        ]);
    }

    protected function reviewPaginate($query)
    {
        $username = input('get.username', '', 'trim');
        if ($username !== '') {
            $query->whereLike('username', '%' . $username . '%');
        }
        $list = $query->order('id', 'desc')->paginate([
            'list_rows' => $this->listRows,
            'query'     => request()->get(),
        ]);
        return [
            'rows'     => $list->items(),
            'page'     => $list->render(),
            'username' => $username,
        ];
    }

    /**
     * 排序参数（兼容旧站 _order / _sort）
     */
    protected function sortOf(array $allow)
    {
        $order = (string) input('get._order', 'id');
        if (!in_array($order, $allow, true)) {
            $order = 'id';
        }
        $flag = input('get._sort', null);
        $sort = ($flag !== null && $flag !== '' && (int) $flag !== 0) ? 'asc' : 'desc';
        return [$order, $sort];
    }

    /**
     * 补充会员等级名称
     */
    protected function withLevelName(array $rows)
    {
        $levels = Db::name('member_group')->column('name', 'level');
        foreach ($rows as &$r) {
            $r['level_name'] = $levels[$r['level']] ?? '未认证';
        }
        unset($r);
        return $rows;
    }

    protected function products()
    {
        return Db::name('product')->where('is_on', 0)->select();
    }

    /**
     * 写入赠送记录
     */
    protected function addAwardLog($userId, $sendType, $userTypeId, $sendStyle, $num)
    {
        Db::name('member_award_log')->insert([
            'user_id'       => (int) $userId,
            'send_type'     => (int) $sendType,
            'userortype_id' => (int) $userTypeId,
            'send_style'    => (int) $sendStyle,
            'num'           => (int) $num,
            'add_time'      => time(),
        ]);
    }

    /**
     * 给会员发放矿机（旧站 reg_jl3 逻辑）
     */
    protected function giveMiner($userId, $productId, $num)
    {
        $member  = Db::name('member')->where('id', $userId)->find();
        $product = Db::name('product')->where('id', $productId)->find();
        if (!$member || !$product) {
            return false;
        }
        $parents = $this->parentIds((string) $member['parentpath']);

        for ($i = 0; $i < $num; $i++) {
            Db::name('order')->insert([
                'kjbh'      => 'S' . date('d') . substr((string) time(), -5) . sprintf('%02d', rand(0, 99)),
                'user'      => $member['username'],
                'user_id'   => $member['id'],
                'project'   => $product['title'],
                'sid'       => $product['id'],
                'yxzq'      => $product['yszq'],
                'sumprice'  => $product['price'],
                'addtime'   => date('Y-m-d H:i:s'),
                'imagepath' => $product['thumb'],
                'lixi'      => $product['gonglv'],
                'kjsl'      => $product['shouyi'],
                'zt'        => 1,
                'UG_getTime' => time(),
                'already_profit' => 0,
            ]);
            Db::name('member')->where('id', $member['id'])->inc('mygonglv', $product['gonglv'])->update();
            if ($product['stock'] > 0) {
                Db::name('product')->where('id', $product['id'])->dec('stock', 1)->update();
            }
            foreach ($parents as $pid) {
                Db::name('member')->where('id', $pid)->inc('teamgonglv', $product['gonglv'])->update();
            }
        }
        return true;
    }

    /**
     * 审核通过赠送免费矿机（旧站 reg_jl 逻辑）
     */
    protected function rewardFreeMiner($userId)
    {
        $member = Db::name('member')->where('id', $userId)->find();
        if (!$member) {
            return ['ok' => false, 'msg' => '会员不存在'];
        }
        $product = Db::name('product')->where('id', 1)->find();
        if (!$product) {
            return ['ok' => false, 'msg' => '赠送矿机不存在'];
        }

        // 推荐人佣金
        $parent = Db::name('member')->where('username', (string) $member['parent'])->find();
        if ($parent) {
            Db::name('member')->where('id', $parent['id'])->inc('yj', 10)->update();
            Db::name('yongjindetail')->insert([
                'username' => $parent['username'],
                'member'   => $member['username'],
                'name'     => (string) $member['truename'],
                'yongjin'  => 10,
                'balance'  => (float) $parent['yj'] + 10,
                'addtime'  => time(),
            ]);
        }

        $zsNum = 10; // 与旧站 system.php 中 zs_num 一致
        $has   = Db::name('order')->where('user', $member['username'])->where('sid', 1)->count();
        if ($has >= $zsNum) {
            return ['ok' => true, 'msg' => '免费矿机已经存在'];
        }
        $this->giveMiner($userId, 1, $zsNum);

        return ['ok' => true, 'msg' => '成功'];
    }

    /**
     * parentpath 中除自身以外的上级ID（旧站倒序累加团队算力）
     */
    protected function parentIds($parentpath)
    {
        if ($parentpath === '') {
            return [];
        }
        $ids = explode('|', $parentpath);
        array_pop($ids);
        $ids = array_reverse($ids);
        return array_values(array_filter(array_map('intval', $ids)));
    }

    /**
     * 递归获取团队所有下级会员编号
     */
    protected function allMemberDown(array $names, array $seen = [])
    {
        foreach ($names as $name) {
            $name = (string) $name;
            if ($name === '' || isset($seen[$name])) {
                continue;
            }
            $seen[$name] = 1;
            $row = Db::name('member')
                ->where('username', $name)
                ->where('status', 1)
                ->field('left,right')
                ->find();
            if ($row) {
                $seen = array_merge(
                    $seen,
                    array_flip($this->allMemberDown([$row['left'], $row['right']], $seen))
                );
            }
        }
        return array_keys($seen);
    }

    /**
     * 排位图节点渲染（最多4层）
     */
    protected function pyramid($username, $n = 1)
    {
        $o = $username !== '' ? Db::name('member')->where('username', $username)->find() : null;
        if (!$o) {
            return '<li><span class="tree-empty">未加入</span></li>';
        }

        $xian  = self::XIAN[(int) $o['ji']] ?? '';
        if ($n === 1) {
            $class  = 'card-root';
            $type   = '';
        } elseif ((int) $o['status'] === 1) {
            $class  = 'card-active';
            $type   = '已激活';
        } else {
            $class  = 'card-unactive';
            $type   = '未激活';
        }

        $link = '/index.php/admin/member/pw_list?cs=' . urlencode((string) $o['username']);
        $html = $n === 1
            ? '<li><div class="tree-card ' . $class . '">'
            : '<li><a class="tree-card ' . $class . '" href="' . $link . '">';
        $html .= '<div class="card-head">' . $this->e($o['username']);
        if ($type !== '') {
            $html .= ' <span class="card-status">' . $type . '</span>';
        }
        $html .= '<br><em>' . $this->e($xian) . '</em></div>';
        $html .= '<table class="card-table"><tbody>';
        $html .= '<tr><td>总</td><td>' . (int) $o['leftpro'] . '(' . (int) $o['leftnum'] . ')</td>'
              . '<td>' . (int) $o['rightpro'] . '(' . (int) $o['rightnum'] . ')</td></tr>';
        $html .= '<tr><td>剩</td><td>' . (int) $o['leftpeng'] . '</td><td>' . (int) $o['rightpeng'] . '</td></tr>';
        $html .= '</tbody></table>';
        $html .= $n === 1 ? '</div>' : '</a>';

        if ($n < 4) {
            $html .= '<ul class="tree-children">';
            $html .= $this->pyramid((string) $o['left'], $n + 1);
            $html .= $this->pyramid((string) $o['right'], $n + 1);
            $html .= '</ul>';
        }
        $html .= '</li>';
        return $html;
    }

    /**
     * 树形图缩进渲染
     */
    protected function treeHtml(array $byParent, $parent, $depth, array $seen)
    {
        $html  = '';
        $nodes = $byParent[$parent] ?? [];
        $total = count($nodes);
        foreach ($nodes as $i => $node) {
            $username = (string) $node['username'];
            if (isset($seen[$username])) {
                continue;
            }
            $seen[$username] = 1;

            if ($depth === 0) {
                $branch = '';
            } else {
                $branch = $i === $total - 1 ? '└─ ' : '├─ ';
            }
            $html .= '<li style="padding-left:' . ($depth * 20) . 'px;">'
                   . '<span class="tree-branch">' . $branch . '</span>'
                   . '<a class="link-blue" href="/index.php/admin/member/check?pid=' . (int) $node['id'] . '">'
                   . $this->e($username) . '</a>'
                   . ' <span class="tree-sub">直推 ' . (int) $node['parentcount'] . ' 人</span>'
                   . '</li>';
            $html .= $this->treeHtml($byParent, $username, $depth + 1, $seen);
        }
        return $html;
    }

    protected function e($str)
    {
        return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
    }
}
