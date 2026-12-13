<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * 前台商城：矿机商场、购物商城、订单（由旧站 Index:Shop 迁移，第一批）
 */
class Shop
{
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    /* ========================= 矿机商场 ========================= */

    public function plist()
    {
        $tid = (int) input('get.id', 0);

        $query = Db::name('product')->where('is_on', 0);
        if ($tid > 0) {
            $query->where('tid', $tid);
        }
        $pager = $query->order('id asc')->paginate(['list_rows' => 14, 'query' => request()->get()]);

        return view('shop/plist', [
            'typeData' => $pager->items(),
            'types'    => Db::name('type')->where('pid', 0)->select()->toArray(),
            'page'     => $pager->render(),
        ]);
    }

    public function pcontent()
    {
        $id      = (int) input('get.id', 0);
        $product = Db::name('product')->where('id', $id)->find();
        if (!$product) {
            return $this->alert('信息不存在', '/index.php/index/shop/plist');
        }

        return view('shop/pcontent', ['product' => $product]);
    }

    /* ========================= 购物商城 ========================= */

    public function shop()
    {
        $goods = Db::name('goods')->order('gissuetime asc')->select()->toArray();
        foreach ($goods as &$vo) {
            $pics    = explode(',', (string) $vo['gpic']);
            $vo['gpic'] = $pics[0];
        }
        unset($vo);

        return view('shop/shop', [
            'goods'       => $goods,
            'banner_list' => Db::name('shopbanner')->order('sort desc')->select()->toArray(),
        ]);
    }

    public function shopmarket()
    {
        $list = Db::name('goods')
            ->field('gid,gclassification cid,gname,gpic,goldprice,gsellnums,gattribute attr')
            ->order('gid desc')->select()->toArray();
        foreach ($list as &$vo) {
            $pics    = explode(',', (string) $vo['gpic']);
            $vo['gpic'] = $pics[0];
        }
        unset($vo);

        return view('shop/shopmarket', ['goods_list' => $list]);
    }

    public function search()
    {
        $cid  = (int) input('get.cid', 0);
        $tree = Db::name('classify')->field('cid,cname')->where('parentid', 0)->order('cid desc')->select()->toArray();
        $childIds = Db::name('classify')->where('parentid', $cid)->column('cid');
        $childIds[] = $cid;

        $query = Db::name('goods')->field('gid,gclassification cid,gname,gpic,goldprice,gsellnums,gattribute attr');
        if ($cid > 0) {
            $query->whereIn('gclassification', $childIds);
        }
        $list = $query->order('gid desc')->select()->toArray();

        $gao    = (float) config('pco.max_danjia');
        $rmbHl  = (float) config('pco.rmb_hl');
        foreach ($list as &$vo) {
            $pics    = explode(',', (string) $vo['gpic']);
            $vo['gpic'] = $pics[0];
            $vo['spjiage'] = sprintf('%.2f', $rmbHl > 0 && $gao > 0 ? $vo['goldprice'] / $rmbHl / $gao : 0);
        }
        unset($vo);

        return view('shop/search', [
            'goods_list' => $list,
            'classdata'  => $tree,
            'cid'        => $cid,
        ]);
    }

    public function index()
    {
        $gid   = (int) input('get.gid', 0);
        $goods = Db::name('goods')->where('gid', $gid)->find();
        if (!$goods) {
            return $this->alert('商品不存在', '/index.php/index/shop/shopmarket');
        }

        $gao   = (float) config('pco.max_danjia');
        $rmbHl = (float) config('pco.rmb_hl');
        $spjiage = sprintf('%.2f', $rmbHl > 0 && $gao > 0 ? $goods['goldprice'] / $rmbHl / $gao : 0);

        $pics = explode(',', (string) $goods['gpic']);

        // 评价表在部分环境未建表，缺失时按无评价处理
        $reviews = [];
        try {
            $reviews = Db::name('goodsreview')->where('gid', $gid)->select()->toArray();
        } catch (\Throwable $e) {
            $reviews = [];
        }
        $sum  = count($reviews) * 5;
        $sum1 = 0;
        foreach ($reviews as $row) {
            $sum1 += (int) $row['integral'];
        }
        $nums = $sum > 0 ? round($sum1 / $sum * 100, 2) : 0;

        $reviewData = [];
        try {
            $reviewData = Db::name('goodsreview')->alias('r')
                ->join('member m', 'r.uid=m.uid')
                ->field('m.uname,r.integral,r.content')
                ->where('r.gid', $gid)
                ->order('r.rid desc')->limit(20)->select()->toArray();
        } catch (\Throwable $e) {
            $reviewData = [];
        }

        $brandData = Db::name('goods')->where('bid', $goods['bid'])->where('gid', '<>', $gid)
            ->field('gid,gpic,gname,goldprice')->order('gsellnums desc')->limit(5)->select()->toArray();
        foreach ($brandData as &$vo) {
            $vo['gpic'] = explode(',', (string) $vo['gpic'])[0];
        }
        unset($vo);

        $cart = S('gouwuche_' . old_session('mid'));
        $flag = false;
        if (!empty($cart)) {
            foreach ($cart as $row) {
                if ($gid == $row['gid']) {
                    $flag = true;
                }
            }
        }

        return view('shop/item', [
            'item'          => $goods,
            'sxw_goodsPic'  => $pics,
            'spjiage'       => $spjiage,
            'reviewdata'    => $reviewData,
            'branddata'     => $brandData,
            'nums'          => $nums,
            'count'         => count($reviews),
            'flag'          => $flag,
            'title'         => $goods['gname'],
        ]);
    }

    /* ========================= 购物车 / 下单 ========================= */

    public function addgouwuche()
    {
        $gid   = (int) input('post.gid', 0);
        $goods = Db::name('goods')->where('gid', $gid)->find();
        if (!$goods) {
            return json(['status' => -1, 'message' => '商品不存在！']);
        }
        $mid  = (int) old_session('mid');
        $cart = S('gouwuche_' . $mid);
        if (empty($cart) || !is_array($cart)) {
            $cart = [];
        }
        $cart[] = [
            'gid'   => $gid,
            'mid'   => $mid,
            'nums'  => 1,
            'price' => $goods['goldprice'],
        ];
        S('gouwuche_' . $mid, $cart);

        return json(['status' => 1, 'message' => '加入购物车成功！']);
    }

    public function gouwuche()
    {
        $gid = (int) input('get.gid', 0);
        if ($gid <= 0) {
            return '<meta charset="utf-8"><script>alert("缺少参数！");history.back();</script>';
        }
        $goods = Db::name('goods')->where('gid', $gid)->select()->toArray();
        if (empty($goods)) {
            return '<meta charset="utf-8"><script>alert("商品不存在！");history.back();</script>';
        }

        $gao   = (float) config('pco.max_danjia');
        $rmbHl = (float) config('pco.rmb_hl');
        $info  = $goods[0];
        $spjiage = sprintf('%.2f', $rmbHl > 0 && $gao > 0 ? $info['goldprice'] / $rmbHl / $gao : 0);

        foreach ($goods as &$vo) {
            $pic = explode(',', (string) $vo['gpic']);
            $vo['gthumb']  = '/60_' . $pic[0];
            $vo['nums']    = 1;
            $vo['spjiage'] = $spjiage;
        }
        unset($vo);

        return view('shop/gouwuche', [
            'cartdata' => $goods,
            'spjiage'  => $spjiage,
            'gid1'     => $info['gid'],
            'jiages'   => $info['goldprice'],
            'gname'    => $info['gname'],
        ]);
    }

    public function checkButton()
    {
        return response(old_session('mid') ? '1' : '0');
    }

    public function tijiaodingdan()
    {
        if (!request()->isPost()) {
            return $this->alert('请求方式错误', '/index.php/index/shop/shopmarket');
        }

        $member = current_member();
        $name    = trim((string) input('post.name', ''));
        $photo   = trim((string) input('post.photo', ''));
        $address = trim((string) input('post.address', ''));
        $remarks = trim((string) input('post.remarks', ''));
        $gid     = (int) input('post.gid', 0);

        if ($name === '') {
            return $this->alert('请输入收货人姓名！', '');
        }
        if ($photo === '') {
            return $this->alert('请输入收货人电话！', '');
        }
        if ($address === '') {
            return $this->alert('请输入收货人地址！', '');
        }
        if (md5((string) input('post.password2', '')) !== (string) $member['password2']) {
            return $this->alert('对不起!二级密码不正确!', '');
        }
        if ((int) $member['level'] === 0) {
            return $this->alert('请先完善个人资料提交系统审核！', '/index.php/index/personal_set/myInfo');
        }
        if ((int) $member['checkstatus'] === 2) {
            return $this->alert('账户信息审核失败,请先完善个人资料提交系统审核！', '/index.php/index/personal_set/myInfo');
        }
        if ((int) $member['checkstatus'] !== 3) {
            return $this->alert('资料信息正在审核！', '/index.php/index/personal_set/myInfo');
        }

        $goods = Db::name('goods')->where('gid', $gid)->find();
        if (!$goods) {
            return $this->alert('商品不存在！', '/index.php/index/shop/shopmarket');
        }

        // 价格以服务端计算为准，避免表单篡改
        $gao   = (float) config('pco.max_danjia');
        $rmbHl = (float) config('pco.rmb_hl');
        $price = $rmbHl > 0 && $gao > 0 ? round($goods['goldprice'] / $rmbHl / $gao, 2) : 0;
        if ($price <= 0) {
            return $this->alert('商品价格异常！', '/index.php/index/shop/shopmarket');
        }
        if ((float) $member['jinbi'] < $price) {
            return $this->alert('账户余额不足！', '');
        }

        Db::startTrans();
        try {
            Db::name('orders')->insert([
                'onumber'         => date('YmdHis') . random_int(10, 99),
                'username'        => (string) $goods['username'],
                'uid'             => (int) $member['id'],
                'name'            => $name,
                'photo'           => $photo,
                'total'           => $price,
                'shangname'       => (string) $goods['gname'],
                'remarks'         => $remarks,
                'otime'           => date('Y-m-d'),
                'paymethod'       => 1,
                'deliveryaddress' => $address,
                'kuaidiname'      => '',
                'expressnum'      => '',
                'freight'         => 0,
                'status'          => 0,
            ]);
            Db::name('member')->where('id', $member['id'])->dec('jinbi', $price)->update();
            add_jinbi_log($member['username'], $price, '购买商品' . $goods['gname'], 0);
            Db::name('member')->where('id', $member['id'])->inc('qjinbi', $price)->update();
            add_qjinbi_log($member['username'], $price, '冻结购买商品' . $goods['gname'], 1);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->alert('购买失败，请重试', '/index.php/index/shop/shopmarket');
        }

        return $this->alert('购买成功，钻石链有你更精彩', '/index.php/index/shop/dingdan');
    }

    /* ========================= 订单管理 ========================= */

    public function dingdan()
    {
        return $this->orderView(null, 'shop/dingdan');
    }

    public function daifa()
    {
        return $this->orderView(0, 'shop/daifa');
    }

    public function daishou()
    {
        return $this->orderView(1, 'shop/daishou');
    }

    public function wancheng()
    {
        return $this->orderView(2, 'shop/wancheng');
    }

    private function orderView($status, $tpl)
    {
        $member = current_member();
        $query  = Db::name('orders')->where('uid', $member['id']);
        if ($status !== null) {
            $query->where('status', $status);
        }
        $rows = $query->order('otime desc')->select()->toArray();

        return view($tpl, ['orders_info' => $rows]);
    }

    public function deldingdan()
    {
        $onumber = (string) input('get.onumber', '');
        $member  = current_member();
        $order   = Db::name('orders')->where('onumber', $onumber)->where('uid', $member['id'])->find();
        if (!$order) {
            return $this->alert('订单不存在', '/index.php/index/shop/dingdan');
        }
        if ((int) $order['status'] !== 0) {
            return $this->alert('当前订单状态不可取消', '/index.php/index/shop/dingdan');
        }

        Db::startTrans();
        try {
            Db::name('member')->where('id', $member['id'])->inc('jinbi', (float) $order['total'])->update();
            add_jinbi_log($member['username'], (float) $order['total'], '商品买家取消订单返回', 1);
            Db::name('member')->where('id', $member['id'])->dec('qjinbi', (float) $order['total'])->update();
            add_qjinbi_log($member['username'], (float) $order['total'], '商品买家取消订单扣除', 0);
            Db::name('orders')->where('onumber', $onumber)->delete();
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->alert('取消订单失败', '/index.php/index/shop/dingdan');
        }

        return $this->alert('取消订单成功', '/index.php/index/shop/dingdan');
    }

    public function shouhuo()
    {
        $onumber = (string) input('get.onumber', '');
        $member  = current_member();
        $order   = Db::name('orders')->where('onumber', $onumber)->where('uid', $member['id'])->find();
        if (!$order) {
            return $this->alert('订单不存在', '/index.php/index/shop/dingdan');
        }
        if ((int) $order['status'] !== 1) {
            return $this->alert('当前订单状态不可确认收货', '/index.php/index/shop/dingdan');
        }

        $seller = Db::name('member')->where('username', $order['username'])->find();
        $shouxu = (float) Db::name('shop_group')->where('level', $seller ? $seller['shoplevel'] : 0)->value('shouxu');
        $income = (float) $order['total'] - (float) $order['total'] * $shouxu / 100;

        Db::startTrans();
        try {
            Db::name('member')->where('id', $member['id'])->dec('qjinbi', (float) $order['total'])->update();
            add_qjinbi_log($member['username'], (float) $order['total'], '商品交易订单完成扣除', 0);
            Db::name('member')->where('username', $order['username'])->inc('jinbi', $income)->update();
            add_jinbi_log($order['username'], $income, '商品交易订单完成获得', 1);
            Db::name('orders')->where('onumber', $onumber)->update(['status' => 2]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->alert('确认收货失败', '/index.php/index/shop/dingdan');
        }

        return $this->alert('确认收货成功', '/index.php/index/shop/dingdan');
    }

    /* ========================= 矿机购买 ========================= */

    public function buy()
    {
        $member = current_member();
        if ((int) $member['level'] === 0) {
            return $this->alert('请先完善个人资料提交系统审核！', '/index.php/index/personal_set/myInfo');
        }
        if ((int) $member['checkstatus'] === 2) {
            return $this->alert('账户信息审核失败,请先完善个人资料提交系统审核！', '/index.php/index/personal_set/myInfo');
        }
        if ((int) $member['checkstatus'] !== 3) {
            return $this->alert('资料信息正在审核！', '/index.php/index/personal_set/myInfo');
        }

        $id      = (int) input('get.id', 0);
        $product = Db::name('product')->where('id', $id)->find();
        if (!$product) {
            return $this->alert('信息不存在', '/index.php/index/shop/plist');
        }

        $suanli   = (float) $member['mygonglv'] + (float) $product['gonglv'];
        $maxSl    = (float) Db::name('member_group')->where('level', $member['level'])->value('mysuanli');
        if ($suanli > $maxSl) {
            return $this->alert('超过您的最大可拥有算力' . $maxSl . ',不能购买', '/index.php/index/shop/plist');
        }

        $buyCount = Db::name('order')->where('user', $member['username'])->where('sid', $id)->count();
        if ($buyCount >= (int) $product['xiangou']) {
            return $this->alert('已经达到你购买本矿机上线！', '');
        }

        $freeCount  = Db::name('order')->where('user', $member['username'])->where('sid', 1)->count();
        $freeTotal  = Db::name('order')->where('sid', 1)->count();
        if ($freeTotal >= (int) config('pco.z_num')) {
            return $this->alert('此类型免费矿机已赠送完毕！', '');
        }
        if ($freeCount >= (int) config('pco.zs_num') && $id === 1) {
            return $this->alert('你已经拥有足够数量的免费矿机！', '');
        }
        if ((float) $member['jinbi'] < (float) $product['price']) {
            return $this->alert('账户余额不足！', '');
        }

        Db::startTrans();
        try {
            Db::name('member')->where('id', $member['id'])->dec('jinbi', (float) $product['price'])->update();
            add_jinbi_log($member['username'], (float) $product['price'], '购买' . $product['title'], 0);

            Db::name('order')->insert([
                'kjbh'        => 'S' . date('d') . substr((string) time(), -5) . sprintf('%02d', random_int(0, 99)),
                'user'        => $member['username'],
                'user_id'     => $member['id'],
                'project'     => $product['title'],
                'sid'         => $product['id'],
                'yxzq'        => $product['yszq'],
                'sumprice'    => $product['price'],
                'addtime'     => date('Y-m-d H:i:s'),
                'imagepath'   => $product['thumb'],
                'lixi'        => $product['gonglv'],
                'kjsl'        => $product['shouyi'],
                'zt'          => 1,
                'UG_getTime'  => time(),
                'already_profit' => 0,
            ]);
            Db::name('product')->where('id', $id)->dec('stock')->update();

            // 上级团队算力
            $path = explode('|', (string) $member['parentpath']);
            array_pop($path);
            foreach (array_reverse($path) as $pid) {
                $pid = (int) $pid;
                if ($pid > 0) {
                    Db::name('member')->where('id', $pid)->inc('teamgonglv', (float) $product['gonglv'])->update();
                }
            }
            Db::name('member')->where('id', $member['id'])->inc('mygonglv', (float) $product['gonglv'])->update();
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->alert('购买失败，请重试', '/index.php/index/shop/plist');
        }

        return $this->alert('矿机购买成功', '/index.php/index/shop/orderlist');
    }

    public function orderlist()
    {
        $member = current_member();
        $pager  = Db::name('order')->where('user', $member['username'])
            ->order('id desc')->paginate(['list_rows' => 10, 'query' => request()->get()]);

        return view('shop/orderlist', [
            'list'       => $pager->items(),
            'page'       => $pager->render(),
            'memberinfo' => $member,
        ]);
    }

    public function wakuang()
    {
        $id     = (int) input('get.id', 0);
        $member = current_member();
        $order  = Db::name('order')->where('id', $id)->where('user', $member['username'])->find();
        if (!$order) {
            return $this->alert('矿机不存在！', '');
        }

        $elapsed = time() - (int) $order['UG_getTime'];
        $jrsy    = 0;
        $mmsy    = (float) $order['kjsl'] / 3600;
        $downTime = time() - strtotime($order['addtime']);
        if ($downTime > (int) $order['yxzq'] * 3600) {
            $downTime = (int) $order['yxzq'] * 3600;
        }
        $totalSy = $downTime * $mmsy;

        return view('shop/wakuang', [
            'kcmc'         => $order['project'],
            'status'       => $order['zt'],
            'yjzsy'        => number_format($elapsed * $jrsy, 8),
            'jrsy'         => $jrsy,
            'mmsy'         => number_format($mmsy, 8),
            'total_sy'     => $totalSy,
            'gonglv'       => $order['lixi'],
            'qwsl'         => number_format((float) Db::name('order')->where('zt', 1)->sum('lixi'), 2),
            'data_b_total' => (float) Db::name('jinbidetail')->where('type', 1)->sum('adds'),
            'memberinfo'   => $member,
        ]);
    }

    /* ========================= 商城加盟 / 升级 ========================= */

    public function jiameng()
    {
        $member = current_member();

        return view('shop/jiameng', [
            'member'      => $member,
            'shop_group'  => Db::name('shop_group')->select()->toArray(),
            'memberinfo'  => $member,
        ]);
    }

    public function tijiaojiameng()
    {
        if (!request()->isPost()) {
            return $this->alert('请求方式错误', '/index.php/index/shop/jiameng');
        }
        $member  = current_member();
        $shopname = trim((string) input('post.shopname', ''));
        $level    = trim((string) input('post.shoplevel', ''));
        if ($shopname === '') {
            return $this->alert('请输入商户名称', '/index.php/index/shop/jiameng');
        }
        if ($level === '') {
            return $this->alert('请输入加盟等级', '/index.php/index/shop/jiameng');
        }
        if (md5((string) input('post.password2', '')) !== (string) $member['password2']) {
            return $this->alert('对不起!二级密码不正确!', '/index.php/index/shop/jiameng');
        }
        $price = (float) Db::name('shop_group')->where('level', $level)->value('price');
        if ((int) $member['level'] === 0) {
            return $this->alert('请先完善个人资料提交系统审核！', '/index.php/index/personal_set/myInfo');
        }
        if ((float) $member['jinbi'] < $price) {
            return $this->alert('您的余额不足，请前往商城购买云链币', '/index.php/index/emoney/index');
        }

        Db::startTrans();
        try {
            Db::name('member')->where('id', $member['id'])->update([
                'shopname'   => $shopname,
                'shoplevel'  => $level,
                'shopstatus' => 1,
                'uname'      => $member['username'],
                'uid'        => $member['id'],
            ]);
            Db::name('member')->where('id', $member['id'])->dec('jinbi', $price)->update();
            add_jinbi_log($member['username'], $price, '开通商城', 0);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->alert('入驻失败，请重新提交', '/index.php/index/shop/jiameng');
        }

        return $this->alert('加盟成功，云链有你更精彩', '/index.php/index/shop/jiameng');
    }

    public function shengji()
    {
        $member = current_member();

        return view('shop/shengji', [
            'member'     => $member,
            'shop_group' => Db::name('shop_group')->where('level', '>', (int) $member['shoplevel'])->select()->toArray(),
            'memberinfo' => $member,
        ]);
    }

    public function tijiaoshengji()
    {
        if (!request()->isPost()) {
            return $this->alert('请求方式错误', '/index.php/index/shop/shengji');
        }
        $member = current_member();
        $level  = trim((string) input('post.shoplevel', ''));
        if ($level === '') {
            return $this->alert('请输入要升级的等级', '/index.php/index/shop/shengji');
        }
        if (md5((string) input('post.password2', '')) !== (string) $member['password2']) {
            return $this->alert('对不起!二级密码不正确!', '/index.php/index/shop/shengji');
        }
        $newPrice = (float) Db::name('shop_group')->where('level', $level)->value('price');
        $oldPrice = (float) Db::name('shop_group')->where('level', $member['shoplevel'])->value('price');
        $diff     = $newPrice - $oldPrice;
        if ((int) $member['level'] === 0) {
            return $this->alert('请先完善个人资料提交系统审核！', '/index.php/index/personal_set/myInfo');
        }
        if ((float) $member['jinbi'] < $diff) {
            return $this->alert('您的余额不足，请前往商城购买云链币', '/index.php/index/emoney/index');
        }

        Db::startTrans();
        try {
            Db::name('member')->where('id', $member['id'])->update([
                'shoplevel'  => $level,
                'shopstatus' => 1,
                'uname'      => $member['username'],
                'uid'        => $member['id'],
            ]);
            Db::name('member')->where('id', $member['id'])->dec('jinbi', $diff)->update();
            add_jinbi_log($member['username'], $diff, '升级加盟等级', 0);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->alert('升级失败，请重新提交', '/index.php/index/shop/shengji');
        }

        return $this->alert('升级成功，云链有你更精彩', '/index.php/index/shop/jiameng');
    }

    /* ========================= 签到 ========================= */

    public function qiandao()
    {
        $member  = current_member();
        $start   = strtotime(date('Y-m-d 00:00:01'));
        $end     = strtotime(date('Y-m-d 23:59:59'));
        $jiangli = (float) config('pco.qdjiangli');
        $maxNum  = (int) config('pco.qdzs');

        $todayTotal = Db::name('members_sign')->where('stime', '>', $start)->where('stime', '<', $end)->count();
        if ($todayTotal >= $maxNum) {
            return $this->alert('每天最多签到' . $maxNum . '人次!', '/index.php/index/emoney/shouye');
        }
        $mine = Db::name('members_sign')->where('stime', '>', $start)->where('stime', '<', $end)
            ->where('user_id', $member['id'])->count();
        if ($mine > 0) {
            return $this->alert('您今日已经签过到了,快去推广吧!', '/index.php/index/emoney/shouye');
        }

        Db::startTrans();
        try {
            Db::name('members_sign')->insert([
                'user_id'  => $member['id'],
                'username' => $member['username'],
                'jiangli'  => $jiangli,
                'stime'    => time(),
                'desc'     => '签到奖励',
            ]);
            Db::name('member')->where('id', $member['id'])->inc('jinbi', $jiangli)->update();
            add_jinbi_log($member['username'], $jiangli, '签到奖励', 1);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->alert('签到失败,请刷新重试!', '/index.php/index/emoney/shouye');
        }

        return $this->alert('签到成功,获得' . $jiangli . '个币的签到奖励,快去推广吧!', '/index.php/index/emoney/shouye');
    }

    /* ========================= 充值申请 ========================= */

    public function payList()
    {
        $member = current_member();
        $rows   = Db::name('paydetail')->where('member', $member['username'])->order('id desc')->select()->toArray();
        foreach ($rows as &$vo) {
            $vo['date_text']  = date('Y-m-d H:i:s', (int) $vo['addtime']);
            $vo['status_text'] = (int) $vo['status'] === 2 ? '已通过' : ((int) $vo['status'] === 1 ? '未通过' : '审核中');
        }
        unset($vo);

        return view('shop/paylist', ['data' => $rows]);
    }

    public function pay()
    {
        $member = current_member();

        if (request()->isPost()) {
            $money   = (int) input('post.money', 0);
            $type    = trim((string) input('post.type', ''));
            $account = trim((string) input('post.account', ''));
            $name    = trim((string) input('post.name', ''));
            $content = trim((string) input('post.content', ''));

            if ($type === '' || $account === '' || $name === '' || $content === '') {
                return $this->alert('请完善零售信息！', '/index.php/index/shop/pay');
            }
            if ($money === 0) {
                return $this->alert('充值金额不能为0！', '/index.php/index/shop/pay');
            }
            if (md5((string) input('post.password2', '')) !== (string) $member['password2']) {
                return $this->alert('对不起!二级密码不正确!', '/index.php/index/shop/pay');
            }

            Db::name('paydetail')->insert([
                'member'  => $member['username'],
                'amount'  => $money,
                'type'    => $type,
                'account' => $account,
                'name'    => $name,
                'content' => $content,
                'remark'  => '',
                'addtime' => time(),
                'status'  => 0,
            ]);

            return $this->alert('提交成功，等待审核！', '/index.php/index/shop/payList');
        }

        return view('shop/pay', [
            'member' => $member,
            'status' => config('pco.WITHDRAW_STATUS'),
        ]);
    }

    private function alert($info, $url)
    {
        $info = addslashes((string) $info);
        if ($url === '') {
            return '<meta charset="utf-8"><script>alert("' . $info . '");history.back(-1);</script>';
        }
        $url = addslashes((string) $url);

        return '<meta charset="utf-8"><script>alert("' . $info . '");location.href="' . $url . '";</script>';
    }
}
