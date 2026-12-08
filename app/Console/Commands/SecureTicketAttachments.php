<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\TicketAttachment;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class SecureTicketAttachments extends Command
{
    protected $signature = 'tickets:secure-attachments {--remove-public : Delete verified public copies after migration}';

    protected $description = 'Copy ticket attachments to private storage and optionally remove verified public copies';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');

        TicketAttachment::query()->where('disk', 'public')->orderBy('id')->each(function (TicketAttachment $attachment) use ($public, $private): void {
            $path = $attachment->path;
            $this->assertTicketPath($attachment);
            $sourceHash = $this->fileHash($public, $path);

            if (! $private->exists($path)) {
                $stream = $public->readStream($path);
                if (! is_resource($stream)) {
                    throw new RuntimeException("Cannot read public attachment: {$path}");
                }

                try {
                    if (! $private->put($path, $stream)) {
                        throw new RuntimeException("Cannot copy attachment to private storage: {$path}");
                    }
                } finally {
                    fclose($stream);
                }
            }

            if ($sourceHash !== $this->fileHash($private, $path)) {
                throw new RuntimeException("Attachment verification failed: {$path}");
            }

            $attachment->forceFill(['disk' => 'local'])->save();
        });

        TicketAttachment::query()->where('disk', 'local')->orderBy('id')->each(function (TicketAttachment $attachment) use ($public, $private): void {
            $path = $attachment->path;
            $this->assertTicketPath($attachment);
            $privateHash = $this->fileHash($private, $path);

            if (! $public->exists($path)) {
                return;
            }

            if (TicketAttachment::query()->where('disk', 'public')->where('path', $path)->exists()
                || $this->fileHash($public, $path) !== $privateHash) {
                throw new RuntimeException("Attachment verification failed: {$path}");
            }

            if ($this->option('remove-public')) {
                if (! $public->delete($path)) {
                    throw new RuntimeException("Cannot remove public attachment: {$path}");
                }
            }
        });

        if (! $this->option('remove-public')) {
            $this->warn('Public copies remain accessible until they are blocked and removed.');
        }

        $this->info('Ticket attachment migration completed.');

        return self::SUCCESS;
    }

    private function assertTicketPath(TicketAttachment $attachment): void
    {
        $path = $attachment->path;
        if (! str_starts_with($path, 'tickets/'.$attachment->ticket_id.'/')
            || in_array('..', explode('/', $path), true) || str_contains($path, '\\')) {
            throw new RuntimeException("Unexpected ticket attachment path: {$path}");
        }
    }

    private function fileHash(Filesystem $disk, string $path): string
    {
        $stream = $disk->readStream($path);
        if (! is_resource($stream)) {
            throw new RuntimeException("Cannot read attachment: {$path}");
        }

        try {
            $hash = hash_init('sha256');
            if (hash_update_stream($hash, $stream) === false) {
                throw new RuntimeException("Cannot hash attachment: {$path}");
            }

            return hash_final($hash);
        } finally {
            fclose($stream);
        }
    }
}
