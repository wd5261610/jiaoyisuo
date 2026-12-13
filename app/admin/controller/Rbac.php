<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台权限管理（由旧站 RbacAction 迁移）
 * 注意：管理员密码沿用旧站 md5 规则，登录逻辑不做改动
 */
class Rbac extends Base
{
    /* ========================= 管理员 ========================= */

    public function index()
    {
        $rows = Db::name('user')->field('id,username,logtime,loginip,lock')->order('id', 'asc')->select()->toArray();

        $roleNames = [];
        foreach ($rows as $u) {
            $ids = Db::name('role_user')->where('user_id', (string) $u['id'])->column('role_id');
            $roleNames[$u['id']] = $ids
                ? Db::name('role')->whereIn('id', $ids)->column('name')
                : [];
        }
        foreach ($rows as &$v) {
            $v['roles']       = $roleNames[$v['id']] ?? [];
            $v['role_text']   = $v['roles'] ? implode('、', $v['roles']) : '未分配';
            $v['is_special']  = in_array($v['username'], ['admin'], true) || (int) $v['id'] === 1;
        }
        unset($v);

        return $this->fetch('rbac/index', [
            'title'     => '权限管理 / 管理员列表',
            'rows'      => $rows,
            'adminname' => $this->adminname,
        ]);
    }

    public function adminForm()
    {
        $id = input('get.id', 0, 'intval');
        $vo = [];
        if ($id) {
            $vo = Db::name('user')->field('id,username,lock')->where('id', $id)->find();
            if (!$vo) {
                return $this->back('管理员不存在');
            }
        }

        return $this->fetch('rbac/admin_form', [
            'title'        => '权限管理 / ' . ($vo ? '编辑管理员' : '添加管理员'),
            'vo'           => $vo,
            'roles'        => Db::name('role')->order('id', 'asc')->select()->toArray(),
            'selectedRole' => $id ? Db::name('role_user')->where('user_id', (string) $id)->column('role_id') : [],
        ]);
    }

    public function adminSave()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/rbac/index');
        }
        $id       = (int) input('post.id', 0);
        $username = input('post.username', '', 'trim');
        $password = (string) input('post.password', '');
        $password2 = (string) input('post.password2', '');
        $lock     = (int) input('post.lock', 0);
        $roles    = input('post.role_id/a', []);

        if ($username === '') {
            return $this->back('用户名不能为空');
        }
        if (mb_strlen($username) > 20) {
            return $this->back('用户名不能超过 20 个字符');
        }
        $dup = Db::name('user')->where('username', $username)->when($id, function ($q) use ($id) {
            $q->where('id', '<>', $id);
        })->value('id');
        if ($dup) {
            return $this->back('该用户名已被使用');
        }

        if ($password !== '' || $password2 !== '') {
            if ($password !== $password2) {
                return $this->back('两次输入的密码不一致');
            }
            if (strlen($password) < 6) {
                return $this->back('密码长度不能少于 6 位');
            }
        }

        if ($id) {
            $old = Db::name('user')->where('id', $id)->find();
            if (!$old) {
                return $this->back('管理员不存在');
            }
            if ($old['username'] === $this->adminname && $lock === 1) {
                return $this->back('不能锁定当前登录的管理员');
            }
            $data = ['username' => $username, 'lock' => $lock];
            if ($password !== '') {
                $data['password'] = md5($password);
            }
            Db::transaction(function () use ($id, $data, $roles) {
                Db::name('user')->where('id', $id)->update($data);
                Db::name('role_user')->where('user_id', (string) $id)->delete();
                if ($roles) {
                    $rows = [];
                    foreach ($roles as $rid) {
                        $rows[] = ['role_id' => (int) $rid, 'user_id' => (string) $id];
                    }
                    Db::name('role_user')->insertAll($rows);
                }
            });

            return $this->ok('编辑成功', '/index.php/admin/rbac/index');
        }

        if ($password === '') {
            return $this->back('新增管理员必须设置密码');
        }

        $uid = Db::transaction(function () use ($username, $password, $roles) {
            $uid = Db::name('user')->insertGetId([
                'username' => $username,
                'password' => md5($password),
                'logtime'  => time(),
                'loginip'  => request()->ip(),
                'lock'     => 0,
            ]);
            if ($roles) {
                $rows = [];
                foreach ($roles as $rid) {
                    $rows[] = ['role_id' => (int) $rid, 'user_id' => (string) $uid];
                }
                Db::name('role_user')->insertAll($rows);
            }

            return $uid;
        });

        return $this->ok('添加成功（ID ' . $uid . '）', '/index.php/admin/rbac/index');
    }

    public function adminDel()
    {
        $id  = input('get.id', 0, 'intval');
        $row = Db::name('user')->where('id', $id)->find();
        if (!$row) {
            return $this->back('管理员不存在');
        }
        if (in_array($row['username'], ['admin'], true) || $id === 1) {
            return $this->back('禁止删除超级管理员');
        }
        if ($row['username'] === $this->adminname) {
            return $this->back('不能删除当前登录的管理员');
        }
        if (Db::name('user')->count() <= 1) {
            return $this->back('至少需要保留一个管理员');
        }

        Db::transaction(function () use ($id) {
            Db::name('user')->where('id', $id)->delete();
            Db::name('role_user')->where('user_id', (string) $id)->delete();
        });

        return $this->ok('删除成功', '/index.php/admin/rbac/index');
    }

    /* ========================= 角色 ========================= */

    public function role()
    {
        $rows = Db::name('role')->order('id', 'asc')->select()->toArray();
        $counts = [];
        foreach (Db::name('role_user')->field('role_id,COUNT(*) AS c')->group('role_id')->select() as $r) {
            $counts[$r['role_id']] = (int) $r['c'];
        }
        foreach ($rows as &$v) {
            $v['user_count'] = $counts[$v['id']] ?? 0;
        }
        unset($v);

        return $this->fetch('rbac/role', [
            'title' => '权限管理 / 角色列表',
            'rows'  => $rows,
        ]);
    }

    public function roleForm()
    {
        $id = input('get.rid', 0, 'intval');
        $vo = [];
        if ($id) {
            $vo = Db::name('role')->where('id', $id)->find();
            if (!$vo) {
                return $this->back('角色不存在');
            }
        }

        return $this->fetch('rbac/role_form', [
            'title' => '权限管理 / ' . ($vo ? '修改角色' : '添加角色'),
            'vo'    => $vo,
        ]);
    }

    public function roleSave()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/rbac/role');
        }
        $id   = (int) input('post.id', 0);
        $name = input('post.name', '', 'trim');
        $data = [
            'name'   => $name,
            'status' => (int) input('post.status', 1),
            'remark' => input('post.remark', '', 'trim'),
        ];
        if ($name === '') {
            return $this->back('角色名称不能为空');
        }
        $dup = Db::name('role')->where('name', $name)->when($id, function ($q) use ($id) {
            $q->where('id', '<>', $id);
        })->value('id');
        if ($dup) {
            return $this->back('该角色名称已存在');
        }

        if ($id) {
            if (!Db::name('role')->where('id', $id)->find()) {
                return $this->back('角色不存在');
            }
            Db::name('role')->where('id', $id)->update($data);
            return $this->ok('角色修改成功', '/index.php/admin/rbac/role');
        }

        Db::name('role')->insert($data);
        return $this->ok('添加成功', '/index.php/admin/rbac/role');
    }

    public function roleDel()
    {
        $rid = input('get.rid', 0, 'intval');
        if (!$rid || !Db::name('role')->where('id', $rid)->find()) {
            return $this->back('角色不存在');
        }
        if (Db::name('role_user')->where('role_id', $rid)->count() > 0) {
            return $this->back('该角色下还有管理员，不能删除');
        }
        Db::transaction(function () use ($rid) {
            Db::name('role')->where('id', $rid)->delete();
            Db::name('role_user')->where('role_id', $rid)->delete();
            Db::name('access')->where('role_id', $rid)->delete();
        });

        return $this->ok('删除成功', '/index.php/admin/rbac/role');
    }

    /* ========================= 节点 ========================= */

    public function node()
    {
        $nodes = Db::name('node')->field('id,name,title,pid,level,sort,status')->order('sort', 'asc')->order('id', 'asc')->select()->toArray();

        return $this->fetch('rbac/node', [
            'title' => '权限管理 / 节点列表',
            'tree'  => $this->buildTree($nodes),
        ]);
    }

    public function nodeForm()
    {
        $nid   = input('get.nid', 0, 'intval');
        $pid   = input('get.pid', 0, 'intval');
        $vo    = [];
        if ($nid) {
            $vo = Db::name('node')->where('id', $nid)->find();
            if (!$vo) {
                return $this->back('节点不存在');
            }
        }
        $level = $vo ? (int) $vo['level'] : min(3, (int) input('get.level', 1));

        return $this->fetch('rbac/node_form', [
            'title'    => '权限管理 / ' . ($vo ? '修改节点' : '添加节点'),
            'vo'       => $vo,
            'pid'      => $vo ? (int) $vo['pid'] : $pid,
            'level'    => $level,
            'levelMap' => [1 => '应用', 2 => '控制器', 3 => '动作方法'],
            'parents'  => Db::name('node')->where('level', '<', $level)->order('sort', 'asc')->select(),
        ]);
    }

    public function nodeSave()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/rbac/node');
        }
        $id    = (int) input('post.id', 0);
        $pid   = (int) input('post.pid', 0);
        $level = (int) input('post.level', 1);
        $name  = input('post.name', '', 'trim');
        $title = input('post.title', '', 'trim');
        $sort  = (int) input('post.sort', 0);

        if ($name === '') {
            return $this->back('节点名称（name）不能为空');
        }
        if (!in_array($level, [1, 2, 3], true)) {
            return $this->back('节点类型不正确');
        }
        if ($level === 1 && $pid !== 0) {
            return $this->back('应用级节点的上级必须为顶级');
        }
        if ($level > 1) {
            $parent = Db::name('node')->where('id', $pid)->find();
            if (!$parent) {
                return $this->back('请选择上级节点');
            }
            if ((int) $parent['level'] !== $level - 1) {
                return $this->back('上级节点类型不正确');
            }
        }
        $dup = Db::name('node')->where('name', $name)->where('level', $level)->when($id, function ($q) use ($id) {
            $q->where('id', '<>', $id);
        })->value('id');
        if ($dup) {
            return $this->back('同级下已存在同名节点');
        }

        $data = [
            'name'   => $name,
            'title'  => $title !== '' ? $title : $name,
            'pid'    => $pid,
            'level'  => $level,
            'sort'   => $sort,
            'status' => (int) input('post.status', 1),
            'remark' => input('post.remark', '', 'trim'),
        ];

        if ($id) {
            $old = Db::name('node')->where('id', $id)->find();
            if (!$old) {
                return $this->back('节点不存在');
            }
            if (Db::name('node')->where('pid', $id)->count() > 0 && $pid !== (int) $old['pid']) {
                return $this->back('该节点下还有子节点，不能调整上级');
            }
            Db::name('node')->where('id', $id)->update($data);
            return $this->ok('编辑成功', '/index.php/admin/rbac/node');
        }

        Db::name('node')->insert($data);
        return $this->ok('添加成功', '/index.php/admin/rbac/node');
    }

    public function nodeDel()
    {
        $nid = input('get.nid', 0, 'intval');
        $vo  = Db::name('node')->where('id', $nid)->find();
        if (!$vo) {
            return $this->back('节点不存在');
        }
        if (Db::name('node')->where('pid', $nid)->count() > 0) {
            return $this->back('请先删除该节点下面的子节点');
        }
        Db::transaction(function () use ($nid) {
            Db::name('node')->where('id', $nid)->delete();
            Db::name('access')->where('node_id', $nid)->delete();
        });

        return $this->ok('节点删除成功', '/index.php/admin/rbac/node');
    }

    /* ========================= 角色权限 ========================= */

    public function access()
    {
        $rid  = input('get.rid', 0, 'intval');
        $role = Db::name('role')->where('id', $rid)->find();
        if (!$role) {
            return $this->back('角色不存在');
        }
        $nodes  = Db::name('node')->field('id,name,title,pid,level,sort,status')->order('sort', 'asc')->order('id', 'asc')->select()->toArray();
        $access = Db::name('access')->where('role_id', $rid)->column('node_id');

        return $this->fetch('rbac/access', [
            'title'    => '权限管理 / 配置权限',
            'role'     => $role,
            'tree'     => $this->buildNested($nodes),
            'selected' => array_map('intval', $access),
        ]);
    }

    public function accessSave()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/rbac/role');
        }
        $rid = (int) input('post.rid', 0);
        if (!$rid || !Db::name('role')->where('id', $rid)->find()) {
            return $this->back('角色不存在');
        }
        $ids = input('post.access/a', []);
        $ids = array_values(array_unique(array_map('intval', $ids)));

        Db::transaction(function () use ($rid, $ids) {
            Db::name('access')->where('role_id', $rid)->delete();
            if ($ids) {
                $levels = Db::name('node')->whereIn('id', $ids)->column('level', 'id');
                $rows   = [];
                foreach ($ids as $nid) {
                    $rows[] = [
                        'role_id' => $rid,
                        'node_id' => $nid,
                        'level'   => (int) ($levels[$nid] ?? 3),
                        'module'  => '',
                    ];
                }
                Db::name('access')->insertAll($rows);
            }
        });

        return $this->ok('权限修改成功', '/index.php/admin/rbac/role');
    }

    // 按 pid 构建节点树（扁平、带层级，用于列表缩进展示）
    protected function buildTree(array $nodes, int $pid = 0, int $depth = 0)
    {
        $tree = [];
        foreach ($nodes as $n) {
            if ((int) $n['pid'] === $pid) {
                $n['depth']      = $depth;
                $n['padding']    = 12 + $depth * 26;
                $n['next_level'] = (int) $n['level'] + 1;
                $tree[]          = $n;
                foreach ($this->buildTree($nodes, (int) $n['id'], $depth + 1) as $child) {
                    $tree[] = $child;
                }
            }
        }

        return $tree;
    }

    // 嵌套结构（用于权限勾选树）
    protected function buildNested(array $nodes, int $pid = 0)
    {
        $tree = [];
        foreach ($nodes as $n) {
            if ((int) $n['pid'] === $pid) {
                $node         = $n;
                $node['children'] = $this->buildNested($nodes, (int) $n['id']);
                $tree[]       = $node;
            }
        }

        return $tree;
    }
}
