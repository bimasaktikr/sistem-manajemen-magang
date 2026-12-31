<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class PruneOldBackups extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'backup:prune {--keep= : Jumlah file backup terbaru yang dipertahankan}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Hapus file backup lama jika jumlahnya melebihi batas yang ditentukan';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $keepOption = $this->option('keep');
        $keep = $keepOption !== null && $keepOption !== ''
            ? max(1, (int) $keepOption)
            : self::configuredLimit();
        $result = self::prune($keep);

        if ($result['deleted'] === 0) {
            $this->info("Jumlah backup ({$result['remaining']}) tidak melebihi batas {$keep} file. Tidak ada yang dihapus.");

            return self::SUCCESS;
        }

        $this->info("Berhasil menghapus {$result['deleted']} file backup lama (menyisakan {$result['remaining']} file terbaru).");

        return self::SUCCESS;
    }

    /**
     * Read the configured maximum number of backup files to retain.
     */
    public static function configuredLimit(): int
    {
        try {
            if (! Schema::hasTable('settings')) {
                return 10;
            }

            $value = Setting::where('key', 'db_backup_max_files')->value('value');
            if ($value === null || $value === '') {
                return 10;
            }

            return max(1, min(100, (int) $value));
        } catch (\Throwable $e) {
            return 10;
        }
    }

    /**
     * Prune old backup zip files on the backups disk, keeping only the newest $keep files.
     *
     * @return array{deleted: int, deleted_files: array<int, string>, remaining: int}
     */
    public static function prune(int $keep = 10): array
    {
        $keep = max(1, $keep);
        $disk = Storage::disk('backups');
        $files = [];

        foreach ($disk->allFiles() as $path) {
            if (! str_ends_with(strtolower($path), '.zip')) {
                continue;
            }

            $files[] = [
                'path' => $path,
                'timestamp' => $disk->lastModified($path),
            ];
        }

        usort($files, static function (array $a, array $b): int {
            return ($b['timestamp'] <=> $a['timestamp']) ?: strcmp($b['path'], $a['path']);
        });

        if (count($files) <= $keep) {
            return [
                'deleted' => 0,
                'deleted_files' => [],
                'remaining' => count($files),
            ];
        }

        $toDelete = array_slice($files, $keep);
        $deletedFiles = [];

        foreach ($toDelete as $file) {
            if ($disk->delete($file['path'])) {
                $deletedFiles[] = basename($file['path']);
            }
        }

        return [
            'deleted' => count($deletedFiles),
            'deleted_files' => $deletedFiles,
            'remaining' => count($files) - count($deletedFiles),
        ];
    }
}
