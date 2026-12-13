<?php
/**
 * 后台菜单配置
 * url 以 /index.php/admin/ 开头表示已迁移到 TP8；
 * 以 /index.php/systemlogined/ 开头表示暂由旧站承载（nginx 回落）。
 */
return [
    [
        'title' => '首页',
        'icon'  => 'icon-dashboard',
        'url'   => '/index.php/admin/index/index',
    ],
    [
        'title' => '会员管理',
        'icon'  => 'icon-edit',
        'items' => [
            ['label' => '会员等级',       'url' => '/index.php/admin/member/member_group'],
            ['label' => '未完善资料会员', 'url' => '/index.php/admin/member/unwan'],
            ['label' => '未审核会员',     'url' => '/index.php/admin/member/uncheck'],
            ['label' => '已审核会员',     'url' => '/index.php/admin/member/check'],
            ['label' => '未通过会员',     'url' => '/index.php/admin/member/notcheck'],
            ['label' => '已经封停会员',   'url' => '/index.php/admin/member/lockuser'],
            ['label' => '团队排位图',     'url' => '/index.php/admin/member/pw_list'],
            ['label' => '团队树形图',     'url' => '/index.php/admin/member/shu_list'],
            ['label' => '赠送矿机',       'url' => '/index.php/admin/member/gaward'],
            ['label' => '发放奖励',       'url' => '/index.php/admin/member/award'],
            ['label' => '发放奖励记录',   'url' => '/index.php/admin/member/awardlist'],
        ],
    ],
    [
        'title' => '合伙人管理',
        'icon'  => 'icon-group',
        'items' => [
            ['label' => '合伙人等级', 'url' => '/index.php/admin/partner/index'],
            ['label' => '合伙人成员', 'url' => '/index.php/admin/partner/members'],
        ],
    ],
    [
        'title' => '项目帮扶',
        'icon'  => 'icon-heart',
        'items' => [
            ['label' => '项目管理', 'url' => '/index.php/admin/project/index'],
            ['label' => '帮扶记录', 'url' => '/index.php/admin/project/supports'],
            ['label' => '项目申请', 'url' => '/index.php/admin/project/applies'],
            ['label' => '统计报表', 'url' => '/index.php/admin/project/stats'],
        ],
    ],
    [
        'title' => '平台回购',
        'icon'  => 'icon-refresh',
        'url'   => '/index.php/admin/buyback/index',
    ],
    [
        'title' => '直播课堂',
        'icon'  => 'icon-film',
        'url'   => '/index.php/admin/video/index',
    ],
    [
        'title' => '众权基金',
        'icon'  => 'icon-signal',
        'items' => [
            ['label' => '基金管理', 'url' => '/index.php/admin/fund/index'],
            ['label' => '净值发布', 'url' => '/index.php/admin/fund/nav'],
            ['label' => '申赎记录', 'url' => '/index.php/admin/fund/orders'],
        ],
    ],
    [
        'title' => '购物商城',
        'icon'  => 'icon-list',
        'items' => [
            ['label' => '商城滚动横幅', 'url' => '/index.php/admin/mall/shopbanner'],
            ['label' => '商户等级',     'url' => '/index.php/admin/mall/shopGroup'],
            ['label' => '商品管理',     'url' => '/index.php/admin/mall/goods'],
            ['label' => '商品发布',     'url' => '/index.php/admin/mall/goodsForm'],
            ['label' => '上架商品',     'url' => '/index.php/admin/mall/goods?st=1'],
            ['label' => '仓库商品',     'url' => '/index.php/admin/mall/goods?st=0'],
            ['label' => '已购订单',     'url' => '/index.php/admin/shop/orderlist'],
            ['label' => '游戏公告',     'url' => '/index.php/admin/game/announce'],
            ['label' => '购买列表',     'url' => '/index.php/admin/game/buyList'],
            ['label' => '开奖列表',     'url' => '/index.php/admin/game/drawList'],
        ],
    ],
    [
        'title' => '矿机管理',
        'icon'  => 'icon-random',
        'items' => [
            ['label' => '首页滚动横幅', 'url' => '/index.php/admin/shop/banner'],
            ['label' => '分类列表',     'url' => '/index.php/admin/shop/type_list'],
            ['label' => '矿机列表',     'url' => '/index.php/admin/shop/lists'],
            ['label' => '已购矿机',     'url' => '/index.php/admin/shop/orderlist'],
        ],
    ],
    [
        'title' => '资金管理',
        'icon'  => 'icon-calendar',
        'items' => [
            ['label' => '出售订单',       'url' => '/index.php/admin/finance/csdd'],
            ['label' => '求购订单',       'url' => '/index.php/admin/finance/qiugou'],
            ['label' => '交易中的订单',   'url' => '/index.php/admin/finance/jiaoyi'],
            ['label' => '求购完成订单',   'url' => '/index.php/admin/finance/jywc'],
            ['label' => '出售完成订单',   'url' => '/index.php/admin/finance/cswc'],
            ['label' => '投诉中的订单',   'url' => '/index.php/admin/finance/report_order'],
            ['label' => 'SUBY明细',       'url' => '/index.php/admin/finance/jinbi'],
            ['label' => '冻结钱包明细',   'url' => '/index.php/admin/finance/qjinbi'],
            ['label' => '充值管理',       'url' => '/index.php/admin/finance/paylist'],
            ['label' => '零售申请',       'url' => '/index.php/admin/finance/retailList'],
            ['label' => '转账管理',       'url' => '/index.php/admin/finance/point'],
            ['label' => '提现管理',       'url' => '/index.php/admin/finance/emoneyWithdraw'],
            ['label' => '交易机器人',     'url' => '/index.php/admin/bot/index'],
        ],
    ],
    [
        'title' => '信息交流',
        'icon'  => 'icon-list-alt',
        'items' => [
            ['label' => '公告管理', 'url' => '/index.php/admin/notice/announce'],
            ['label' => '公告类别', 'url' => '/index.php/admin/notice/annType'],
            ['label' => '收件箱',   'url' => '/index.php/admin/notice/msgReceive'],
            ['label' => '发件箱',   'url' => '/index.php/admin/notice/msgSend'],
        ],
    ],
    [
        'title' => '权限管理',
        'icon'  => 'icon-file',
        'items' => [
            ['label' => '管理员列表', 'url' => '/index.php/admin/rbac/index'],
            ['label' => '角色列表',   'url' => '/index.php/admin/rbac/role'],
            ['label' => '节点列表',   'url' => '/index.php/admin/rbac/node'],
        ],
    ],
    [
        'title' => '系统设置',
        'icon'  => 'icon-text-width',
        'items' => [
            ['label' => '数据备份',     'url' => '/index.php/admin/setting/backup'],
            ['label' => '自定义配置',   'url' => '/index.php/admin/setting/customSetting'],
        ],
    ],
];
