<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Moves the portal's files saved on another disk (e.g. the server's local disk) to the portal disk
 * (S3, submit-portal-bucket): resources, deal documents and support screenshots. Each file is
 * copied, checked on S3, and only then its record points at S3. The old copy stays unless
 * --delete-old is given. Running it again skips what is already moved.
 */
class AffiliatePortalMoveFiles extends Command
{
    protected $signature = 'affiliate-portal:move-files
        {--to= : The disk to move to (default: AFFILIATE_PORTAL_DISK)}
        {--dry-run : Only list what would move}
        {--delete-old : Delete each old copy once it is on the new disk}';

    protected $description = 'Move the affiliate portal files (resources, deal documents, support screenshots) to the portal disk (S3)';

    /** table => [disk column, path column] */
    private const FILES = [
        'portal_resources' => ['file_disk', 'file_path'],
        'portal_deal_documents' => ['disk', 'path'],
        'portal_support_tickets' => ['attachment_disk', 'attachment_path'],
    ];

    public function handle(): int
    {
        $to = (string) ($this->option('to') ?: config('affiliate-portal.disk'));

        if (!config("filesystems.disks.{$to}")) {
            $this->error("There is no disk named \"{$to}\".");

            return self::FAILURE;
        }

        if ($to === 'local' && !$this->option('to')) {
            $this->error('AFFILIATE_PORTAL_DISK is still "local". Set AFFILIATE_PORTAL_DISK=portal (then php artisan config:clear), or pass --to=portal.');

            return self::FAILURE;
        }

        $target = Storage::disk($to);
        $dry = (bool) $this->option('dry-run');
        $totals = ['moved' => 0, 'missing' => 0, 'failed' => 0];

        foreach (self::FILES as $table => [$diskColumn, $pathColumn]) {
            $rows = DB::table($table)->whereNotNull($pathColumn)->where($pathColumn, '!=', '')
                ->whereNotNull($diskColumn)->where($diskColumn, '!=', $to)->orderBy('id')->get(['id', $diskColumn, $pathColumn]);

            $this->line("{$table}: {$rows->count()} file(s) to move");

            foreach ($rows as $row) {
                $from = $row->{$diskColumn};
                $path = $row->{$pathColumn};
                $label = "{$table} #{$row->id} ({$from}:{$path})";

                if (!config("filesystems.disks.{$from}") || !Storage::disk($from)->exists($path)) {
                    $this->warn("  missing  {$label}");
                    $totals['missing']++;
                    continue;
                }

                if ($dry) {
                    $this->line("  would move  {$label}");
                    $totals['moved']++;
                    continue;
                }

                try {
                    $source = Storage::disk($from);
                    $stream = $source->readStream($path);
                    $written = $stream && $target->writeStream($path, $stream);

                    if (is_resource($stream)) {
                        fclose($stream);
                    }

                    if (!$written || !$target->exists($path) || $target->size($path) !== $source->size($path)) {
                        throw new \RuntimeException('the copy on the new disk could not be checked');
                    }

                    DB::table($table)->where('id', $row->id)->update([$diskColumn => $to]);

                    if ($this->option('delete-old')) {
                        $source->delete($path);
                    }

                    $this->line("  moved  {$label}");
                    $totals['moved']++;
                } catch (\Throwable $e) {
                    $this->error("  failed  {$label}: {$e->getMessage()}");
                    $totals['failed']++;
                }
            }
        }

        $this->newLine();
        $this->info(($dry ? 'Would move' : 'Moved') . ": {$totals['moved']}, missing: {$totals['missing']}, failed: {$totals['failed']}");

        return $totals['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
