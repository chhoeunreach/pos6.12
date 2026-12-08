<?php

namespace App\Console\Commands;

use App\Services\TelegramBotService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class BackupDatabaseTelegram extends Command
{
    /**
     * The name and signature of the console command.
     *
     * This command was scheduled in app/Console/Kernel.php on 2026-09-22 but
     * never written, so the scheduler logged a CommandNotFoundException on
     * every run (02:00, 09:00, 14:00, 17:00, 21:00) and no Telegram backup was
     * ever produced.
     */
    protected $signature = 'backup:database-telegram
        {--chat= : Override the Telegram chat_id (defaults to TELEGRAM_BACKUP_CHAT_ID)}
        {--skip-run : Send the newest existing archive without creating a new one}';

    protected $description = 'Run a database backup and upload the resulting archive to the Telegram backup chat';

    /**
     * Telegram Bot API hard limit is 50 MB per file.
     */
    const MAX_BYTES = 50 * 1024 * 1024;

    public function handle(): int
    {
        $failed = false;

        // ---- 1. Local archive (always attempted) -------------------------
        // Ordering matters: the LOCAL archive is created first and
        // unconditionally, because that is the copy that actually protects the
        // data. Telegram is off-site redundancy on top of it -- a missing or
        // invalid Telegram config must never prevent the local backup.
        if ($this->option('skip-run')) {
            $this->line('Skipping backup:run (--skip-run).');
        } else {
            $this->info('Running backup:run ...');
            $exit = Artisan::call('backup:run', ['--only-db' => true, '--disable-notifications' => true]);
            $output = Artisan::output();
            $this->line($output);

            if ($exit !== 0) {
                $failed = true;
                Log::error('backup:database-telegram: backup:run FAILED.', ['output' => $output]);
                $this->error('Local backup failed.');
            }
        }

        // ---- 2. Locate the newest archive --------------------------------
        $disk = (string) config('backup.backup.destination.disks.0', 'backups');
        $dir = (string) config('backup.backup.name', 'UltimatePOS');

        $files = collect(Storage::disk($disk)->files($dir))
            ->filter(fn ($f) => str_ends_with($f, '.zip'))
            ->sortByDesc(fn ($f) => Storage::disk($disk)->lastModified($f))
            ->values();

        if ($files->isEmpty()) {
            $this->error('No backup archive found on disk '.$disk.'.');
            Log::error('backup:database-telegram: no archive found.', ['disk' => $disk]);

            return self::FAILURE;
        }

        $relative = (string) $files->first();
        $size = (int) Storage::disk($disk)->size($relative);
        $this->info(sprintf('Local archive: %s (%.1f MB)', $relative, $size / 1048576));

        // ---- 3. Off-site copy to Telegram --------------------------------
        $chatId = trim((string) ($this->option('chat')
            ?: config('telegram.backup_chat_id', env('TELEGRAM_BACKUP_CHAT_ID', ''))));

        if ($chatId === '') {
            // Not fatal for the local backup, but it IS a real gap in
            // redundancy -- log it loudly and fail so it stays visible.
            $failed = true;
            $msg = 'backup:database-telegram: TELEGRAM_BACKUP_CHAT_ID is not set, so no off-site copy was sent '
                .'(local archive '.$relative.' was still created).';
            $this->warn($msg);
            Log::warning($msg);

            return self::FAILURE;
        }

        if ($size > self::MAX_BYTES) {
            $failed = true;
            $msg = sprintf(
                'backup:database-telegram: archive is %.1f MB, over the 50 MB Telegram limit.',
                $size / 1048576
            );
            $this->error($msg);
            Log::error($msg, ['file' => $relative]);

            return self::FAILURE;
        }

        // Storage::disk()->path() resolves to an absolute path on local disks.
        $absolute = Storage::disk($disk)->path($relative);

        $label = strtoupper(trim((string) config('telegram.backup_label', 'product')));

        $caption = sprintf(
            "%s database backup\n%s\n%s (%.1f MB)\nhost: %s",
            $label,
            $relative,
            now()->format('Y-m-d H:i:s'),
            $size / 1048576,
            gethostname()
        );

        try {
            (new TelegramBotService())->sendDocumentToChat($chatId, $absolute, $caption, basename($relative));
        } catch (\Throwable $e) {
            $failed = true;
            $this->error('Telegram upload failed: '.$e->getMessage());
            Log::error('backup:database-telegram: upload failed: '.$e->getMessage(), ['file' => $relative]);
        }

        if ($failed) {
            return self::FAILURE;
        }

        $this->info('Uploaded '.$relative.' ('.round($size / 1048576, 1).' MB) to chat '.$chatId);
        Log::info('backup:database-telegram: uploaded '.$relative.' ('.$size.' bytes).');

        return self::SUCCESS;
    }
}
