<?php
namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\facade\Db;

/**
 * 数据库定时备份（php think db:backup）
 */
class DbBackup extends Command
{
    protected function configure()
    {
        $this->setName('db:backup')->setDescription('备份数据库到 runtime/databak 目录');
    }

    protected function execute(Input $input, Output $output)
    {
        $dir = app()->getRuntimePath() . 'databak/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $file = $dir . 'pco-' . date('Ymd-His') . '.sql';

        $sql = "-- 云链 database backup\n-- date: " . date('Y-m-d H:i:s') . "\n"
            . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n";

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

        if (@file_put_contents($file, $sql) === false) {
            $output->error('备份文件写入失败：' . $file);

            return 1;
        }

        $output->writeln('备份成功：' . $file . '（' . number_format(filesize($file) / 1024, 1) . ' KB，共 ' . count($tables) . ' 张表）');

        // 仅保留最近 14 份
        $files = glob($dir . 'pco-*.sql') ?: [];
        usort($files, function ($a, $b) {
            return filemtime($b) <=> filemtime($a);
        });
        foreach (array_slice($files, 14) as $old) {
            @unlink($old);
        }

        return 0;
    }
}
