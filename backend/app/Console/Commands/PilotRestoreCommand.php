<?php

namespace App\Console\Commands;

use App\Application\Operations\PilotBackup;
use Illuminate\Console\Command;

final class PilotRestoreCommand extends Command
{
    protected $signature = 'pilot:restore {file} {--database= : Separate empty restore connection}';

    protected $description = 'Restore a pilot snapshot only to a separate, migrated, empty _restore database in preview/testing.';

    public function handle(PilotBackup $backup): int
    {
        if (! $connection = $this->option('database')) {
            $this->error('Specify a separate restore connection. The active database is never replaced.');

            return self::FAILURE;
        }
        $result = $backup->restore($this->argument('file'), $connection);
        $this->info('Restored to the separate empty database. Existing sessions were not restored.');
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
