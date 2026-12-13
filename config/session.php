<?php
// 会话配置：与旧站共用 PHPSESSID，登录态可平滑衔接
return [
    'name'         => 'PHPSESSID',
    'prefix'       => '',
    'auto_start'   => true,
    'expire'       => 0,
    'use_trans_sid'=> false,
    'httponly'     => true,
];
