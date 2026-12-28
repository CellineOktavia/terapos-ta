<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;

class BackupController extends Controller
{
    /**
     * Path direktori tempat menyimpan file backup.
     * Di Vercel (serverless), gunakan /tmp jika storage tidak writable.
     */
    private function getBackupPath(): string
    {
        $path = storage_path('app/private/backups');

        if (!is_dir($path) || !is_writable($path)) {
            $fallbackPath = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'terapos_backups';
            File::ensureDirectoryExists($fallbackPath, 0700, true);

            return $fallbackPath;
        }

        File::ensureDirectoryExists($path, 0700, true);

        return $path;
    }

    /**
     * Menampilkan daftar backup.
     */
    public function index()
    {
        $backupDir = $this->getBackupPath();
        $files = File::exists($backupDir) ? File::files($backupDir) : [];
        $backups = [];

        foreach ($files as $file) {
            if (in_array(strtolower($file->getExtension()), ['sql', 'sqlite', 'db'], true)) {
                $backups[] = [
                    'filename'    => $file->getFilename(),
                    'size'        => $file->getSize(),
                    'modified_at' => Carbon::createFromTimestamp($file->getMTime()),
                ];
            }
        }

        usort($backups, fn ($a, $b) => $b['modified_at']->timestamp <=> $a['modified_at']->timestamp);

        $latestBackup = count($backups) > 0 ? $backups[0] : null;

        return view('backup.index', compact('backups', 'latestBackup'));
    }

    /**
     * Proses pembuatan backup database (mendukung MySQL dan SQLite).
     */
    public function store(Request $request)
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if ($driver === 'mysql') {
            return $this->backupMysql($connection);
        }

        if ($driver === 'sqlite') {
            return $this->backupSqlite($connection);
        }

        return redirect()->back()->with('error', "Driver database '{$driver}' belum didukung untuk backup otomatis.");
    }

    /**
     * Backup MySQL ke file .sql murni lewat PDO (aman untuk Vercel & Clever Cloud).
     */
    private function backupMysql($connection)
    {
        $pdo = $connection->getPdo();
        $dbName = $connection->getDatabaseName();
        $backupFileName = 'backup_terapos_' . now()->format('Y-m-d_H-i-s') . '_' . bin2hex(random_bytes(3)) . '.sql';
        $sql = "-- TERAPOS MySQL Backup\n";
        $sql .= "-- Database: {$dbName}\n";
        $sql .= "-- Generated at: " . now()->toDateTimeString() . "\n\n";
        $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

        foreach ($tables as $table) {
            $createStmt = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_ASSOC);
            $createSql = $createStmt['Create Table'] ?? null;

            if ($createSql) {
                $sql .= "DROP TABLE IF EXISTS `{$table}`;\n";
                $sql .= $createSql . ";\n\n";
            }

            $rows = $pdo->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $columns = array_map(fn ($col) => "`{$col}`", array_keys($row));
                $values = array_map(function ($val) use ($pdo) {
                    if ($val === null) {
                        return 'NULL';
                    }

                    return $pdo->quote((string) $val);
                }, array_values($row));

                $sql .= "INSERT INTO `{$table}` (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $values) . ");\n";
            }

            $sql .= "\n";
        }

        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        $destinationPath = $this->getBackupPath() . DIRECTORY_SEPARATOR . $backupFileName;
        File::put($destinationPath, $sql);

        return response()->download($destinationPath, $backupFileName, [
            'Content-Type' => 'application/sql',
        ]);
    }

    /**
     * Backup SQLite ke file .sqlite.
     */
    private function backupSqlite($connection)
    {
        $configuredPath = $connection->getDatabaseName();
        if ($configuredPath === ':memory:') {
            throw new RuntimeException('An in-memory SQLite database cannot be backed up.');
        }

        $databasePath = realpath($configuredPath) ?: realpath(base_path($configuredPath));
        if (!$databasePath || !File::isFile($databasePath)) {
            throw new RuntimeException('The configured SQLite database file could not be resolved.');
        }
        if (DB::transactionLevel() > 0) {
            throw new RuntimeException('Database backup cannot run inside an open transaction.');
        }

        $backupDir = $this->getBackupPath();
        $backupFileName = 'backup_terapos_' . now()->format('Y-m-d_H-i-s') . '_' . bin2hex(random_bytes(3)) . '.sqlite';
        $destinationPath = $backupDir . DIRECTORY_SEPARATOR . $backupFileName;
        $escapedPath = str_replace("'", "''", $destinationPath);
        $connection->statement("VACUUM INTO '{$escapedPath}'");

        $backup = new PDO('sqlite:' . $destinationPath);
        $backup->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if (
            $backup->query('PRAGMA integrity_check')->fetchColumn() !== 'ok'
            || $backup->query('PRAGMA foreign_key_check')->fetchAll()
        ) {
            File::delete($destinationPath);
            throw new RuntimeException('The generated SQLite backup failed integrity verification.');
        }

        return redirect()->back()->with('success', "Backup database berhasil dibuat: {$backupFileName}");
    }

    /**
     * Download file backup (.sql atau .sqlite).
     */
    public function download($filename)
    {
        $cleanFilename = basename($filename);
        $extension = strtolower(pathinfo($cleanFilename, PATHINFO_EXTENSION));
        $filePath = $this->getBackupPath() . DIRECTORY_SEPARATOR . $cleanFilename;

        abort_unless(in_array($extension, ['sql', 'sqlite', 'db'], true) && File::isFile($filePath), 404);

        return response()->download($filePath);
    }
}