<?php

namespace App\Application\Operations;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class PilotBackup
{
    private const OMIT = ['migrations', 'cache', 'cache_locks', 'sessions', 'password_reset_tokens', 'personal_access_tokens', 'jobs', 'job_batches', 'failed_jobs'];

    private function tables(string $connection): array
    {
        return array_values(array_diff(array_column(Schema::connection($connection)->getTables(), 'name'), self::OMIT));
    }

    private function fingerprint(): string
    {
        $files = glob(database_path('migrations/*.php'));
        sort($files);

        return hash('sha256', implode('', array_map(fn ($p) => basename($p).hash_file('sha256', $p), $files)));
    }

    public function create(string $output): array
    {
        $connection = config('database.default');
        $db = DB::connection($connection);
        $ownsTransaction = $db->transactionLevel() === 0;
        $data = $db->transaction(function () use ($connection, $db, $ownsTransaction) {
            if ($ownsTransaction && $db->getDriverName() === 'pgsql') {
                $db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            }
            $tables = [];
            foreach ($this->tables($connection) as $name) {
                $tables[$name] = $db->table($name)->get()->map(fn ($r) => (array) $r)->all();
            }

            return ['format' => 1, 'created_at' => now()->toISOString(), 'schema' => $this->fingerprint(), 'tables' => $tables];
        });
        // Pilot-sized databases only. Large installations should use native streaming backups.
        $json = json_encode($data, JSON_THROW_ON_ERROR);
        if (strlen($json) > 100 * 1024 * 1024) {
            throw new RuntimeException('Pilot snapshot exceeds 100 MB. Use native database backup tooling.');
        }
        $encrypted = Crypt::encryptString(base64_encode(gzencode($json, 6)));
        if (file_exists($output)) {
            throw new RuntimeException('Refusing to overwrite an existing backup.');
        }
        $handle = fopen($output, 'xb');
        if (! $handle) {
            throw new RuntimeException('Cannot create backup at the selected path.');
        }
        try {
            if (fwrite($handle, $encrypted) !== strlen($encrypted)) {
                throw new RuntimeException('Backup could not be written completely.');
            }
        } finally {
            fclose($handle);
        }
        @chmod($output, 0600);

        return ['tables' => count($data['tables']), 'rows' => array_sum(array_map('count', $data['tables'])), 'sha256' => hash_file('sha256', $output)];
    }

    public function restore(string $input, string $connection): array
    {
        $config = config('database.connections.'.$connection);
        $original = config('database.connections.'.config('database.default').'.database');
        $target = $config['database'] ?? '';
        if (! app()->environment(['preview', 'testing']) || $connection === config('database.default') || $target === $original || ! preg_match('/_restore(?:\.sqlite)?$/', $target)) {
            throw new RuntimeException('Restore requires preview/testing, a separate connection and a different database ending in _restore or _restore.sqlite.');
        }
        $resolvedTarget = DB::connection($connection)->getDatabaseName();
        $resolvedSource = DB::connection()->getDatabaseName();
        if ($resolvedTarget !== $target || $resolvedTarget === $resolvedSource || (is_file($target) && is_file($resolvedSource) && realpath($target) === realpath($resolvedSource))) {
            throw new RuntimeException('Restore connection resolves to an unexpected database or aliases the active database.');
        }
        $payload = file_get_contents($input);
        if ($payload === false || strlen($payload) > 150 * 1024 * 1024) {
            throw new RuntimeException('Invalid pilot backup size.');
        }
        $compressed = base64_decode(Crypt::decryptString($payload), true);
        $json = $compressed === false ? false : gzdecode($compressed, 100 * 1024 * 1024);
        if ($json === false) {
            throw new RuntimeException('Invalid backup payload.');
        }
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (($data['format'] ?? null) !== 1 || ($data['schema'] ?? null) !== $this->fingerprint()) {
            throw new RuntimeException('Backup format or application migration version differs. Use the matching release.');
        }
        $allowed = $this->tables($connection);
        if (array_diff(array_keys($data['tables']), $allowed) || array_diff($allowed, array_keys($data['tables']))) {
            throw new RuntimeException('Target schema does not match the backup. Run migrations on the empty restore database first.');
        }
        $pending = $allowed;
        $ordered = [];
        while ($pending) {
            $progress = false;
            foreach ($pending as $i => $table) {
                $parents = array_column(Schema::connection($connection)->getForeignKeys($table), 'foreign_table');
                if (array_intersect(array_diff($parents, [$table]), $pending)) {
                    continue;
                }
                $ordered[] = $table;
                unset($pending[$i]);
                $progress = true;
            }
            if (! $progress) {
                throw new RuntimeException('Circular table dependencies require native restore tooling.');
            }
        }
        $db = DB::connection($connection);

        return $db->transaction(function () use ($db, $connection, $ordered, $data) {
            foreach ($ordered as $table) {
                if ($db->table($table)->exists()) {
                    throw new RuntimeException('Restore target contains business data. Nothing was replaced.');
                }
            }
            foreach ($ordered as $table) {
                $columns = Schema::connection($connection)->getColumnListing($table);
                $rows = $data['tables'][$table];
                // Self-referencing source documents are created before their descendants.
                if (in_array('id', $columns, true)) {
                    usort($rows, fn ($a, $b) => $a['id'] <=> $b['id']);
                }
                foreach (array_chunk($rows, 100) as $chunk) {
                    foreach ($chunk as $row) {
                        if (array_diff(array_keys($row), $columns)) {
                            throw new RuntimeException('Unexpected backup columns.');
                        }
                    }
                    $db->table($table)->insert($chunk);
                }
                if ($db->getDriverName() === 'pgsql' && in_array('id', $columns, true)) {
                    $sequence = $db->selectOne('SELECT pg_get_serial_sequence(?, ?) AS seq', [$table, 'id'])->seq;
                    if ($sequence) {
                        $max = $db->table($table)->max('id');
                        $db->select('SELECT setval(?::regclass, ?, ?)', [$sequence, $max ?? 1, $max !== null]);
                    }
                }
            }

            return ['tables' => count($ordered), 'rows' => array_sum(array_map('count', $data['tables']))];
        });
    }
}
