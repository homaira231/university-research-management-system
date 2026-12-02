<?php
/**
 * Supervisor-gated SQL Backup Exporter
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'auth.php';

require_role('supervisor');
$pdo = db();

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$filename = 'research_portal_backup_' . date('Ymd_His') . '.sql';

header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

echo "-- ResearchHub SQL Backup\n";
echo "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
echo "SET FOREIGN_KEY_CHECKS=0;\n\n";

foreach ($tables as $table) {
    $createRow = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`')->fetch(PDO::FETCH_NUM);
    echo "DROP TABLE IF EXISTS `$table`;\n";
    echo $createRow[1] . ";\n\n";

    $rows = $pdo->query('SELECT * FROM `' . str_replace('`', '``', $table) . '`')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        $cols = array_map(static fn(string $c): string => '`' . str_replace('`', '``', $c) . '`', array_keys($row));
        $vals = array_map(static function ($v) use ($pdo): string {
            return $v === null ? 'NULL' : $pdo->quote((string) $v);
        }, array_values($row));
        echo "INSERT INTO `$table` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
    }
    echo "\n";
}

echo "SET FOREIGN_KEY_CHECKS=1;\n";
exit;
