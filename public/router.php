<?php
// 内置服务器路由脚本（仅本地调试用）
if (is_file(__DIR__ . $_SERVER['SCRIPT_NAME'])) {
    return false;
}
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/index.php';
$_SERVER['PATH_INFO'] = $_SERVER['REQUEST_URI'];
require __DIR__ . '/index.php';
