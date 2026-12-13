<?php
namespace app\service;

use think\facade\Db;

/**
 * 交易中心机器人
 * - 自动在大厅生成买/卖挂单，营造交易活跃度
 * - 自动与真实用户出售单成交（只结算真实用户一侧，机器人不占用真实会员账户）
 */
class Bot
{
    /** 默认配置（与 config/bot.php 保持一致，便于缺项回落） */
    protected static $defaults = [
        'open'             => 1,
        'auto_deal'        => 1,
        'target'           => 12,
        'buy_ratio'        => 50,
        'price_min'        => 0,
        'price_max'        => 0,
        'price_float'      => 0.05,
        'num_min'          => 1,
        'num_max'          => 60,
        'keep_minutes'     => 180,
        'deal_max_per_run' => 2,
    ];

    /**
     * 读取并规范化配置
     */
    public static function settings(): array
    {
        $conf = config('bot');
        $conf = is_array($conf) ? $conf : [];
        $s = array_merge(self::$defaults, $conf);

        $gMin = (float) config('pco.min_danjia');
        $gMax = (float) config('pco.max_danjia');

        if ((float) $s['price_min'] <= 0) {
            $s['price_min'] = $gMin > 0 ? $gMin : 0.001;
        }
        if ((float) $s['price_max'] <= 0) {
            $s['price_max'] = $gMax > 0 ? $gMax : 10;
        }
        if ((float) $s['price_min'] > (float) $s['price_max']) {
            [$s['price_min'], $s['price_max']] = [$s['price_max'], $s['price_min']];
        }
        $s['target'] = max(0, (int) $s['target']);
        $s['buy_ratio'] = max(0, min(100, (int) $s['buy_ratio']));
        $s['num_min'] = max(1, (int) $s['num_min']);
        $s['num_max'] = max($s['num_min'], (int) $s['num_max']);
        $s['keep_minutes'] = max(1, (int) $s['keep_minutes']);
        $s['deal_max_per_run'] = max(1, (int) $s['deal_max_per_run']);
        $s['price_float'] = max(0, (float) $s['price_float']);

        return $s;
    }

    /* ========================= 生成挂单 ========================= */

    /**
     * 补足大厅机器人挂单到目标数量
     * @return array created 新增数，buy/sell 方向新增数
     */
    public static function refill(): array
    {
        $s = self::settings();
        $res = ['created' => 0, 'buy' => 0, 'sell' => 0];
        if (empty($s['open']) || $s['target'] <= 0) {
            return $res;
        }

        self::sweep($s);

        $haveBuy  = (int) Db::name('ppdd')->where('is_bot', 1)->where('zt', 0)->where('datatype', 'qglkb')->count();
        $haveSell = (int) Db::name('ppdd')->where('is_bot', 1)->where('zt', 0)->where('datatype', 'cslkb')->count();

        $targetBuy  = (int) round($s['target'] * $s['buy_ratio'] / 100);
        $targetSell = $s['target'] - $targetBuy;

        $addBuy  = max(0, $targetBuy - $haveBuy);
        $addSell = max(0, $targetSell - $haveSell);

        for ($i = 0; $i < $addBuy; $i++) {
            if (self::createOrder('qglkb', $s)) {
                $res['created']++;
                $res['buy']++;
            }
        }
        for ($i = 0; $i < $addSell; $i++) {
            if (self::createOrder('cslkb', $s)) {
                $res['created']++;
                $res['sell']++;
            }
        }

        return $res;
    }

    /**
     * 手动生成一批（忽略现有数量，直接新增）
     */
    public static function generate(int $buy, int $sell): array
    {
        $s = self::settings();
        $res = ['created' => 0, 'buy' => 0, 'sell' => 0];
        for ($i = 0; $i < max(0, $buy); $i++) {
            if (self::createOrder('qglkb', $s)) {
                $res['created']++;
                $res['buy']++;
            }
        }
        for ($i = 0; $i < max(0, $sell); $i++) {
            if (self::createOrder('cslkb', $s)) {
                $res['created']++;
                $res['sell']++;
            }
        }

        return $res;
    }

    /**
     * 清理已完成或超时的机器人挂单（保留交易中的） 
     */
    public static function sweep(?array $s = null): int
    {
        if ($s === null) {
            $s = self::settings();
        }
        $deadline = date('Y-m-d H:i:s', time() - (int) $s['keep_minutes'] * 60);

        $n = Db::name('ppdd')->where('is_bot', 1)
            ->where(function ($q) use ($deadline) {
                $q->where('zt', 2)
                    ->whereOr(function ($q2) use ($deadline) {
                        $q2->where('zt', 0)->where('date', '<', $deadline);
                    });
            })
            ->delete();

        return (int) $n;
    }

    /**
     * 清理全部机器人挂单（含交易中的）
     */
    public static function clear(): int
    {
        return (int) Db::name('ppdd')->where('is_bot', 1)->delete();
    }

    /**
     * 写入一条机器人挂单
     */
    protected static function createOrder(string $datatype, array $s): bool
    {
        $price = self::randomPrice($s);
        $num   = self::randomNum($s);
        if ($price <= 0 || $num <= 0) {
            return false;
        }
        $bot = self::randomIdentity();

        Db::name('ppdd')->insert([
            'p_id'     => 0,
            'p_user'   => $bot['username'],
            'p_name'   => $bot['name'],
            'p_level'  => $bot['level'],
            'jb'       => round($price * $num, 8),
            'lkb'      => $num,
            'danjia'   => $price,
            'datatype' => $datatype,
            'is_bot'   => 1,
            'zt'       => 0,
            'ts_zt'    => 0,
            'date'     => date('Y-m-d H:i:s'),
        ]);

        return true;
    }

    /* ========================= 自动成交 ========================= */

    /**
     * 自动成交：
     * 1) 机器人买入真实用户的出售单
     * 2) 机器人补确认（真实用户已响应的机器人挂单，卡在交易中）
     */
    public static function autoDeal(): array
    {
        $s = self::settings();
        $res = ['dealt' => 0, 'confirmed' => 0];
        if (empty($s['open']) || empty($s['auto_deal'])) {
            return $res;
        }

        // 1) 吃掉真实用户卖单（is_bot=0、待成交、出售单）
        $orders = Db::name('ppdd')->where('is_bot', 0)->where('zt', 0)
            ->where('datatype', 'cslkb')
            ->order('id asc')->limit($s['deal_max_per_run'])->select()->toArray();
        foreach ($orders as $order) {
            if (self::buyRealSell($order)) {
                $res['dealt']++;
            }
        }

        // 2) 机器人挂单被真实用户响应后（zt=1），由机器人侧确认完成
        $pends = Db::name('ppdd')->where('is_bot', 1)->where('zt', 1)
            ->order('id asc')->limit($s['deal_max_per_run'])->select()->toArray();
        foreach ($pends as $order) {
            if (self::confirmBotOrder($order)) {
                $res['confirmed']++;
            }
        }

        return $res;
    }

    /**
     * 机器人买入真实用户卖单：真实卖家冻结金币扣减（与真人成交一致），机器人侧不记账
     */
    protected static function buyRealSell(array $order): bool
    {
        $seller = Db::name('member')->where('username', (string) $order['p_user'])->find();
        if (!$seller) {
            return false;
        }

        $bot = self::randomIdentity();
        Db::name('ppdd')->where('id', $order['id'])->update([
            'g_id'    => 0,
            'g_user'  => $bot['username'],
            'g_name'  => $bot['name'],
            'g_level' => $bot['level'],
        ]);

        return self::settle($order, (string) $order['p_user'], $bot['username']);
    }

    /**
     * 机器人挂单被真实用户响应，机器人补确认完成
     */
    protected static function confirmBotOrder(array $order): bool
    {
        if ((string) $order['g_user'] === '') {
            return false;
        }

        return self::settle($order, (string) $order['p_user'], (string) $order['g_user']);
    }

    /**
     * 结算：payer 冻结扣减，geter 余额增加；机器人（无会员记录）一侧自动跳过
     */
    protected static function settle(array $order, string $payer, string $geter): bool
    {
        $lkb = (float) $order['lkb'];
        if ($lkb <= 0) {
            return false;
        }

        $payTotal = $lkb;
        $payMember = Db::name('member')->where('username', $payer)->find();
        if ($payMember) {
            $shouxu = (float) Db::name('member_group')->where('level', $payMember['level'])->value('shouxu');
            $payTotal = $lkb + $lkb * $shouxu;

            $aff = Db::name('member')->where('id', $payMember['id'])
                ->where('qjinbi', '>=', $payTotal)->dec('qjinbi', $payTotal)->update();
            if (!$aff) {
                return false;
            }
            add_qjinbi_log($payer, $payTotal, '交易订单完成扣除', 0);
        }

        $getMember = Db::name('member')->where('username', $geter)->find();
        if ($getMember) {
            Db::name('member')->where('id', $getMember['id'])->inc('jinbi', $lkb)->update();
            add_jinbi_log($geter, $lkb, '交易订单完成获得', 1);
        }

        Db::name('ppdd')->where('id', $order['id'])->update([
            'zt'     => 2,
            'jydate' => date('Y-m-d H:i:s'),
        ]);
        Db::name('date')->insert([
            'date'  => (string) time(),
            'price' => (string) $order['danjia'],
        ]);

        return true;
    }

    /* ========================= 工具 ========================= */

    protected static function randomPrice(array $s): float
    {
        $min = (float) $s['price_min'];
        $max = (float) $s['price_max'];

        $last = (float) Db::name('date')->order('id desc')->value('price');
        $base = $last > 0 ? $last : ($min + $max) / 2;

        $low  = max($min, $base * (1 - (float) $s['price_float']));
        $high = min($max, $base * (1 + (float) $s['price_float']));
        if ($high < $low) {
            $high = $low;
        }

        $ratio = mt_rand() / mt_getrandmax();
        $price = $low + ($high - $low) * $ratio;
        $price = round($price, 3);
        if ($price <= 0) {
            $price = $min > 0 ? $min : 0.001;
        }

        return $price;
    }

    protected static function randomNum(array $s): float
    {
        $num = mt_rand((int) $s['num_min'], (int) $s['num_max']);
        $bei = (float) config('pco.bsbei');
        if ($bei > 0) {
            $num = (int) (floor($num / $bei) * $bei);
            if ($num < $bei) {
                $num = (int) $bei;
            }
        }

        return (float) max(1, $num);
    }

    protected static function randomIdentity(): array
    {
        $prefix = ['138', '139', '150', '151', '158', '159', '186', '187', '188', '199'];
        $phone  = $prefix[array_rand($prefix)] . str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT);

        return [
            'username' => $phone,
            'name'     => '会员' . substr($phone, -4),
            'level'    => mt_rand(1, 6),
        ];
    }

    /**
     * 统计信息（后台展示）
     */
    public static function stats(): array
    {
        return [
            'bot_buy'   => (int) Db::name('ppdd')->where('is_bot', 1)->where('zt', 0)->where('datatype', 'qglkb')->count(),
            'bot_sell'  => (int) Db::name('ppdd')->where('is_bot', 1)->where('zt', 0)->where('datatype', 'cslkb')->count(),
            'bot_done'  => (int) Db::name('ppdd')->where('is_bot', 1)->where('zt', 2)->count(),
            'real_buy'  => (int) Db::name('ppdd')->where('is_bot', 0)->where('zt', 0)->where('datatype', 'qglkb')->count(),
            'real_sell' => (int) Db::name('ppdd')->where('is_bot', 0)->where('zt', 0)->where('datatype', 'cslkb')->count(),
        ];
    }
}
