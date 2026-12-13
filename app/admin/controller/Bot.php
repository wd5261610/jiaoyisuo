<?php
namespace app\admin\controller;

use app\service\Bot as BotService;
use think\facade\Db;

/**
 * 交易中心机器人管理（资金管理 → 交易机器人）
 */
class Bot extends Base
{
    /** 可保存的配置项 */
    protected $intKeys = ['target', 'buy_ratio', 'num_min', 'num_max', 'keep_minutes', 'deal_max_per_run'];
    protected $floatKeys = ['price_min', 'price_max', 'price_float'];

    protected function confPath()
    {
        return app()->getRootPath() . 'config/bot.php';
    }

    /**
     * 管理页：配置 + 统计 + 最近机器人挂单
     */
    public function index()
    {
        $conf  = BotService::settings();
        $stats = BotService::stats();

        $rows = Db::name('ppdd')->where('is_bot', 1)
            ->order('id', 'desc')->limit(30)->select()->toArray();
        foreach ($rows as &$vo) {
            $vo['type_text']   = $vo['datatype'] === 'qglkb' ? '求购' : '出售';
            $vo['status_text'] = ((int) $vo['zt'] === 0) ? '待成交' : (((int) $vo['zt'] === 1) ? '交易中' : '已完成');
        }
        unset($vo);

        return $this->fetch('bot/index', [
            'conf'  => $conf,
            'stats' => $stats,
            'rows'  => $rows,
        ]);
    }

    /**
     * 保存配置
     */
    public function save()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/bot/index');
        }

        $raw  = is_array(config('bot')) ? config('bot') : [];
        $conf = $raw;

        $conf['open']      = input('post.open', 0) ? 1 : 0;
        $conf['auto_deal'] = input('post.auto_deal', 0) ? 1 : 0;
        foreach ($this->intKeys as $k) {
            $conf[$k] = (int) input('post.' . $k, isset($raw[$k]) ? $raw[$k] : 0);
        }
        foreach ($this->floatKeys as $k) {
            $conf[$k] = (float) input('post.' . $k, isset($raw[$k]) ? $raw[$k] : 0);
        }

        // 只保留白名单，避免写入杂项
        $allowed = array_merge(['open', 'auto_deal'], $this->intKeys, $this->floatKeys);
        $conf = array_intersect_key($conf, array_flip($allowed));

        $data = "<?php\n// 交易中心机器人配置\nreturn " . var_export($conf, true) . ";\n";
        if (@file_put_contents($this->confPath(), $data) === false) {
            return $this->back('写入配置失败，请检查 config 目录权限');
        }

        return $this->ok('配置已保存', '/index.php/admin/bot/index');
    }

    /**
     * 一键生成一批机器人挂单
     */
    public function generate()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/bot/index');
        }

        $buy  = input('post.buy', null);
        $sell = input('post.sell', null);

        if ($buy === null && $sell === null) {
            $s     = BotService::settings();
            $buy   = (int) round($s['target'] * $s['buy_ratio'] / 100);
            $sell  = $s['target'] - $buy;
        }

        $res = BotService::generate((int) $buy, (int) $sell);

        return $this->ok(
            '已生成机器人挂单 ' . $res['created'] . ' 条（买 ' . $res['buy'] . ' / 卖 ' . $res['sell'] . '）',
            '/index.php/admin/bot/index'
        );
    }

    /**
     * 立即执行一次维持（清理 + 补量 + 自动成交）
     */
    public function run()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/bot/index');
        }

        $s       = BotService::settings();
        $cleared = BotService::sweep($s);
        $refill  = BotService::refill();
        $deal    = BotService::autoDeal();

        return $this->ok(
            '执行完成：清理 ' . $cleared . ' 条，新增 ' . $refill['created'] . ' 条（买 ' . $refill['buy'] . ' / 卖 ' . $refill['sell'] . '），自动成交 ' . $deal['dealt'] . ' 单',
            '/index.php/admin/bot/index'
        );
    }

    /**
     * 清理全部机器人挂单
     */
    public function clear()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/bot/index');
        }

        $n = BotService::clear();

        return $this->ok('已清理机器人挂单 ' . $n . ' 条', '/index.php/admin/bot/index');
    }
}
