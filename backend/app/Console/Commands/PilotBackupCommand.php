<?php

namespace App\Console\Commands;

use App\Application\Operations\PilotBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

final class PilotBackupCommand extends Command
{
    protected $signature = 'pilot:backup {--output= : New encrypted snapshot path}';

    protected $description = 'Create an encrypted pilot database snapshot; excludes sessions and queued jobs.';

    public function handle(PilotBackup $backup): int
    {
        $directory = storage_path('app/private/backups');
        File::ensureDirectoryExists($directory, 0700);
        $output = $this->option('output') ?: $directory.'/pilot-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3)).'.mdrbackup';
        $result = $backup->create($output);
        $this->info('Encrypted backup created: '.$output);
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));
        $this->warn('Keep the matching application release and APP_KEY separately. This snapshot does not include uploaded files.');

        return self::SUCCESS;
    }
}
