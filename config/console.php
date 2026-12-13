<?php
// 控制台命令配置
return [
    'commands' => [
        'db:backup' => \app\command\DbBackup::class,
        'bot:trade' => \app\command\BotTrade::class,
    ],
];
