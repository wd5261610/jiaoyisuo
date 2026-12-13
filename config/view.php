<?php
// 模板配置：保留旧站 <if>/<foreach>/<include> 标签写法，减少迁移改动
return [
    'type'          => 'Think',
    'view_dir_name' => 'view',
    'view_suffix'   => 'html',
    'view_depr'     => DIRECTORY_SEPARATOR,
    'tpl_begin'     => '{',
    'tpl_end'       => '}',
    'taglib_begin'  => '<',
    'taglib_end'    => '>',
    'tpl_cache'     => false,
];
