<?php
namespace app\admin\controller;

use think\facade\Db;

/**
 * 后台系统设置（由旧站 SystemAction 迁移）
 */
class Setting extends Base
{
    // 旧站配置真源（过渡期双写，保证旧前台继续生效）
    protected $oldConf = '/www/wwwroot/pco/APP/Conf/system.php';

    protected function newConfPath()
    {
        return app()->getRootPath() . 'config/pco.php';
    }

    /* ========================= 自定义配置 ========================= */

    public function customSetting()
    {
        return $this->fetch('setting/custom', [
            'title'  => '系统设置 / 自定义配置',
            'config' => $this->loadConfig(),
        ]);
    }

    public function settingSave()
    {
        if (!request()->isPost()) {
            return redirect('/index.php/admin/setting/customSetting');
        }
        $group  = input('post.group', '', 'trim');
        $config = $this->loadConfig();

        $map = $this->fieldMap();
        if (!isset($map[$group])) {
            return $this->back('未知的配置分组');
        }

        foreach ($map[$group] as $key => $type) {
            $postName = strtolower($key);
            $raw      = input('post.' . $postName, null);
            if ($raw === null) {
                continue;
            }
            $raw = is_string($raw) ? trim($raw) : $raw;
            switch ($type) {
                case 'int':
                    $config[$key] = (int) $raw;
                    break;
                case 'float':
                    $config[$key] = (float) $raw;
                    break;
                case 'bool':
                    $config[$key] = $raw === 'on' || $raw === '1' ? 'on' : 'off';
                    break;
                default:
                    $config[$key] = (string) $raw;
            }
        }

        if ($group === 'bonus') {
            if ($config['min_danjia'] > $config['max_danjia']) {
                return $this->back('最低单价不能大于最高单价');
            }
            if ($config['min_cslkb'] > $config['max_cslkb']) {
                return $this->back('最低出售数量不能大于最高出售数量');
            }
        }
        if ($group === 'withdraw' && (int) $config['WITHDRAW_TAX'] < 0) {
            return $this->back('提现费率不能为负数');
        }
        if ($group === 'recharge' && (int) $config['RECHARGE_MIN'] > (int) $config['RECHARGE_MAX']) {
            return $this->back('最低充值金额不能大于最高充值金额');
        }
        if ($group === 'member' && (int) $config['ACCOUNT_LENGTH'] < 0) {
            return $this->back('账号长度不能为负数');
        }

        $err = $this->saveConfig($config);
        if ($err !== '') {
            return $this->back($err);
        }

        return $this->ok('修改成功', '/index.php/admin/setting/customSetting');
    }

    // 字段白名单：配置键 => 类型
    protected function fieldMap()
    {
        return [
            'site' => [
                'site_name' => 'string',
                'site_title' => 'string',
                'site_keywords' => 'string',
                'site_desc' => 'string',
            ],
            'bonus' => [
                'z_num' => 'float', 'zs_num' => 'float', 'min_danjia' => 'float', 'max_danjia' => 'float',
                'qdzs' => 'float', 'qdjiangli' => 'float',
                'everyday_rose' => 'float', 'everyday_drop' => 'float', 'everyday_last_time' => 'int',
                'bsbei' => 'float', 'max_qglkb' => 'float', 'max_cslkb' => 'float', 'min_cslkb' => 'float',
                'min_zhitui' => 'float', 'yykjsl' => 'float', 'min_buy' => 'float', 'max_sell' => 'float',
                'min_buyje' => 'float', 'tousu_time' => 'int', 'rmb_hl' => 'float', 'btc_hl' => 'float',
                'tjj' => 'float', 'tjj_1' => 'float', 'tjj_2' => 'float', 'tjj_3' => 'float',
                'tjj_4' => 'float', 'tjj_5' => 'float', 'tjj_6' => 'float',
                'jy_open' => 'int', 'jy_time' => 'string', 'adurl' => 'string',
                'open_web' => 'int', 'open_web_notice' => 'string', 'jiesuan_time' => 'float',
            ],
            'withdraw' => [
                'WITHDRAW_STATUS' => 'bool', 'WITHDRAW_BANK' => 'bool', 'WITHDRAW_PASS2' => 'bool',
                'WITHDRAW_IN_DAY_NUM' => 'int', 'WITHDRAW_TAX_IN' => 'int', 'WITHDRAW_TAX' => 'float',
                'WITHDRAW_TAX_MIN' => 'int', 'WITHDRAW_TAX_MAX' => 'int', 'WITHDRAW_MIN' => 'int',
                'WITHDRAW_INT' => 'int',
            ],
            'transfer' => [
                'TRANSFER_STATUS' => 'bool', 'TRANSFER_PASS2' => 'bool', 'TRANSFER_MIN' => 'int',
                'TRANSFER_MAX' => 'int', 'TRANSFER_TAX' => 'float', 'TRANSFER_TAX_MIN' => 'int',
                'TRANSFER_TAX_MAX' => 'int', 'TRANSFER_PROPORTION' => 'int', 'TRANSFER_GROUP' => 'int',
            ],
            'recharge' => [
                'RECHARGE_MIN' => 'int', 'RECHARGE_MAX' => 'int', 'RECHARGE_PROPORTION' => 'string',
                'RECHARGE_GIFT' => 'int', 'recharge_note' => 'string', 'recharge_is' => 'int',
                'recharge_type' => 'int', 'recharge_examine_type' => 'int',
                'kuangji_id' => 'int', 'kuangji_num' => 'int',
            ],
            'member' => [
                'MEMBER_LOGIN' => 'bool', 'MEMBER_REG' => 'bool',
                'NO_LOGIN_MSG' => 'string', 'NO_REG_MSG' => 'string',
                'AUTO_ACCOUNT' => 'string', 'ATUO_ACCOUNT_RND' => 'string',
                'ACCOUNT_PREFIX' => 'string', 'ACCOUNT_LENGTH' => 'int',
                'CODE_APIKEY' => 'string', 'CODE_CF' => 'int', 'CODE_GQ' => 'int',
                'sid' => 'string', 'token' => 'string', 'appid' => 'string',
                'templateId' => 'string', 'sms_type' => 'string',
            ],
        ];
    }

    protected function loadConfig()
    {
        foreach ([$this->newConfPath(), $this->oldConf] as $file) {
            if (is_file($file)) {
                $conf = include $file;
                if (is_array($conf) && $conf) {
                    return $conf;
                }
            }
        }

        return [];
    }

    // 双写：新站副本 + 旧站配置文件
    protected function saveConfig(array $config)
    {
        $data = "<?php\r\nreturn " . var_export($config, true) . ";\r\n";
        $newConf = $this->newConfPath();
        $dir  = dirname($newConf);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (@file_put_contents($newConf, $data) === false) {
            return '写入新站配置失败，请检查 config 目录权限';
        }
        if (is_file($this->oldConf)) {
            if (@file_put_contents($this->oldConf, $data) === false) {
                return '写入旧站配置失败，请检查 App/Conf/system.php 的写权限';
            }
        }

        return '';
    }

    /* ========================= 数据备份 ========================= */

    public function backup()
    {
        $files = [];
        $dir   = $this->backupDir();
        foreach (glob($dir . '*.sql') ?: [] as $path) {
            $files[] = [
                'file'      => basename($path),
                'size'      => filesize($path),
                'size_text' => $this->formatSize(filesize($path)),
                'time'      => filemtime($path),
            ];
        }
        usort($files, function ($a, $b) {
            return $b['time'] <=> $a['time'];
        });

        return $this->fetch('setting/backup', [
            'title' => '系统设置 / 数据备份',
            'files' => $files,
        ]);
    }

    public function backupDo()
    {
        $dir  = $this->backupDir();
        $file = $dir . 'pco-' . date('Ymd-His') . '.sql';

        try {
            $sql = $this->dumpDatabase();
        } catch (\Throwable $e) {
            return $this->back('备份失败：' . $e->getMessage());
        }
        if (@file_put_contents($file, $sql) === false) {
            return $this->back('备份文件写入失败，请检查 runtime 目录权限');
        }

        return $this->ok('备份成功：' . basename($file) . '（' . $this->formatSize(filesize($file)) . '）', '/index.php/admin/setting/backup');
    }

    public function backupRestore()
    {
        $name = $this->safeName(input('get.file', '', 'trim'));
        $path = $this->backupDir() . $name;
        if ($name === '' || !is_file($path)) {
            return $this->back('备份文件不存在');
        }

        $content = file_get_contents($path);
        if ($content === false || $content === '') {
            return $this->back('备份文件为空或不可读');
        }

        $buf  = '';
        $done = 0;
        foreach (preg_split('/\r?\n/', $content) as $line) {
            $trim = trim($line);
            if ($trim === '' || strpos($trim, '--') === 0) {
                continue;
            }
            $buf .= $line . "\n";
            if (substr(rtrim($line), -1) === ';') {
                try {
                    Db::execute($buf);
                    $done++;
                } catch (\Throwable $e) {
                    return $this->back('还原中断（已执行 ' . $done . ' 条）：' . $e->getMessage());
                }
                $buf = '';
            }
        }

        return $this->ok('数据库已还原：' . $name, '/index.php/admin/setting/backup');
    }

    // 纯 PHP 导出整库（不依赖 exec / mysqldump）
    protected function dumpDatabase()
    {
        $sql = "-- 云链 database backup\n-- date: " . date('Y-m-d H:i:s') . "\n"
            . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n";
        $db = config('database.connections.mysql')['database'];

        $tables = [];
        foreach (Db::query('SHOW TABLES') as $row) {
            $tables[] = array_values($row)[0];
        }

        foreach ($tables as $table) {
            $create = Db::query('SHOW CREATE TABLE `' . $table . '`');
            $ddl    = $create[0]['Create Table'] ?? '';
            if ($ddl === '') {
                continue;
            }
            $sql .= "\nDROP TABLE IF EXISTS `" . $table . "`;\n" . $ddl . ";\n";

            $total = (int) Db::table($table)->count();
            for ($offset = 0; $offset < $total; $offset += 500) {
                $rows = Db::table($table)->limit($offset, 500)->select()->toArray();
                if (!$rows) {
                    break;
                }
                foreach ($rows as $row) {
                    $cols = [];
                    $vals = [];
                    foreach ($row as $col => $val) {
                        $cols[] = '`' . $col . '`';
                        if ($val === null) {
                            $vals[] = 'NULL';
                        } else {
                            $vals[] = "'" . str_replace(
                                ["\\", "'", "\r", "\n"],
                                ["\\\\", "\\'", "\\r", "\\n"],
                                (string) $val
                            ) . "'";
                        }
                    }
                    $sql .= 'INSERT INTO `' . $table . '` (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ");\n";
                }
            }
        }

        $sql .= "\nSET FOREIGN_KEY_CHECKS=1;\n";

        return $sql;
    }

    public function backupDel()
    {
        $name = $this->safeName(input('get.file', '', 'trim'));
        $path = $this->backupDir() . $name;
        if ($name === '' || !is_file($path)) {
            return $this->back('备份文件不存在');
        }
        @unlink($path);

        return $this->ok('已删除备份文件', '/index.php/admin/setting/backup');
    }

    public function backupDown()
    {
        $name = $this->safeName(input('get.file', '', 'trim'));
        $path = $this->backupDir() . $name;
        if ($name === '' || !is_file($path)) {
            return $this->back('备份文件不存在');
        }

        return response(file_get_contents($path))
            ->header([
                'Content-Type'        => 'application/octet-stream',
                'Content-Length'      => filesize($path),
                'Content-Disposition' => 'attachment; filename="' . $name . '"',
            ]);
    }

    protected function backupDir()
    {
        $dir = app()->getRuntimePath() . 'databak/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        return $dir;
    }

    protected function safeName($name)
    {
        $name = basename($name);
        if (!preg_match('/^[A-Za-z0-9_\-\.]+\.sql$/', $name)) {
            return '';
        }

        return $name;
    }

    protected function formatSize($size)
    {
        if ($size >= 1048576) {
            return round($size / 1048576, 2) . ' MB';
        }
        if ($size >= 1024) {
            return round($size / 1024, 1) . ' KB';
        }

        return $size . ' B';
    }
}
