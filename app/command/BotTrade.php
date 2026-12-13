<?php
namespace app\command;

use app\service\Bot;
use think\console\Command;
use think\console\Input;
use think\console\Output;

/**
 * 交易中心机器人维持（php think bot:trade）
 * - 清理过期/已完成机器人挂单
 * - 补足大厅机器人挂单数量
 * - 机器人自动与真实用户卖单成交
 */
class BotTrade extends Command
{
    protected function configure()
    {
        $this->setName('bot:trade')->setDescription('交易中心机器人：维持挂单并自动成交');
    }

    protected function execute(Input $input, Output $output)
    {
        $s = Bot::settings();
        if (empty($s['open'])) {
            $output->writeln('机器人已关闭（config/bot.php 的 open=0），本次不处理。');

            return 0;
        }

        $cleared = Bot::sweep($s);
        $refill  = Bot::refill();
        $deal    = Bot::autoDeal();

        $output->writeln(sprintf(
            '机器人执行完成：清理 %d 条，新增挂单 %d 条（买 %d / 卖 %d），自动成交 %d 单，补确认 %d 单。',
            $cleared,
            $refill['created'],
            $refill['buy'],
            $refill['sell'],
            $deal['dealt'],
            $deal['confirmed']
        ));

        return 0;
    }
}
