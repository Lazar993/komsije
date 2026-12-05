<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\AnnouncementCreated;
use App\Events\AnnouncementImportantUpdated;
use App\Events\AnnouncementPublished;
use App\Models\Announcement;
use App\Models\AnnouncementAttachment;
use App\Models\Building;
use App\Models\User;
use App\Repositories\Contracts\AnnouncementRepositoryInterface;
use App\Support\Cache\CacheKey;
use App\Support\Images\ImageResizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use stdClass;

final class AnnouncementService
{
    public function __construct(
        private readonly AnnouncementRepositoryInterface $announcements,
        private readonly ImageResizer $imageResizer,
    ) {}

    /**
     * @return Collection<int, stdClass>
     */
    public function getLatestForBuilding(int $buildingId, bool $includeDrafts = false): Collection
    {
        if ($includeDrafts) {
            return $this->hydrateAnnouncements($this->fetchLatestAnnouncements($buildingId, true));
        }

        $announcements = Cache::remember(
            CacheKey::buildingAnnouncements($buildingId),
            now()->addMinutes(10),
            fn (): array => $this->fetchLatestAnnouncements($buildingId, false),
        );

        return $this->hydrateAnnouncements($announcements);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Building $building, User $author, array $data): Announcement
    {
        return DB::transaction(function () use ($building, $author, $data): Announcement {
            $publishedAt = $data['published_at'] ?? null;
            $resolvedLinks = $this->resolveLinksFromPayload($data, null, null);

            if ($publishedAt === null && $author->isBuildingAdmin((int) $building->getKey())) {
                $publishedAt = now();
            }

            $announcement = $this->announcements->create([
                'author_id' => $author->getKey(),
                'building_id' => $building->getKey(),
                'content' => $data['content'],
                'link_url' => $resolvedLinks[0] ?? null,
                'links' => $resolvedLinks !== [] ? $resolvedLinks : null,
                'is_important' => (bool) ($data['is_important'] ?? false),
                'published_at' => $publishedAt,
                'title' => $data['title'],
            ]);

            $this->storeAttachments($announcement, $author, $data['attachments'] ?? []);
            $this->storeImages($announcement, $author, $data['images'] ?? []);

            $announcement->load('author', 'attachments')->loadCount('reads');

            event(new AnnouncementCreated($announcement));

            if ($announcement->published_at !== null) {
                event(new AnnouncementPublished($announcement));
            }

            return $announcement;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Announcement $announcement, array $data, ?User $actor = null): Announcement
    {
        return DB::transaction(function () use ($announcement, $data, $actor): Announcement {
            $wasPublished = $announcement->published_at !== null;
            $resolvedLinks = $this->resolveLinksFromPayload($data, $announcement->links, $announcement->link_url);

            $updatedAnnouncement = $this->announcements->update($announcement, [
                'content' => $data['content'] ?? $announcement->content,
                'link_url' => $resolvedLinks[0] ?? null,
                'links' => $resolvedLinks !== [] ? $resolvedLinks : null,
                'is_important' => array_key_exists('is_important', $data)
                    ? (bool) $data['is_important']
                    : $announcement->is_important,
                'published_at' => $data['published_at'] ?? $announcement->published_at,
                'title' => $data['title'] ?? $announcement->title,
            ]);

            $this->removeAttachments($updatedAnnouncement, $data['remove_attachments'] ?? []);
            $this->storeAttachments($updatedAnnouncement, $actor, $data['attachments'] ?? []);

            $updatedAnnouncement->load('author', 'attachments')->loadCount('reads');

            if (! $wasPublished && $updatedAnnouncement->published_at !== null) {
                event(new AnnouncementPublished($updatedAnnouncement));
            } elseif (
                $wasPublished
                && $updatedAnnouncement->published_at !== null
                && $updatedAnnouncement->is_important
                && ! empty($data['notify_residents'])
            ) {
                event(new AnnouncementImportantUpdated($updatedAnnouncement, $actor));
            }

            return $updatedAnnouncement;
        });
    }

    public function markAsRead(Announcement $announcement, User $user): void
    {
        $this->announcements->markAsRead($announcement, $user);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchLatestAnnouncements(int $buildingId, bool $includeDrafts): array
    {
        return Announcement::query()
            ->where('building_id', $buildingId)
            ->when(! $includeDrafts, fn ($query) => $query->whereNotNull('published_at'))
            ->with('author:id,name')
            ->latest('published_at')
            ->latest('created_at')
            ->limit(5)
            ->get()
            ->map(function (Announcement $announcement): array {
                return [
                    'id' => (int) $announcement->getKey(),
                    'title' => $announcement->title,
                    'content' => $announcement->content,
                    'link_url' => $announcement->link_url,
                    'links' => $announcement->resolvedLinks(),
                    'published_at' => $announcement->published_at?->toIso8601String(),
                    'author' => $announcement->author !== null
                        ? ['id' => (int) $announcement->author->getKey(), 'name' => $announcement->author->name]
                        : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $announcements
     * @return Collection<int, stdClass>
     */
    private function hydrateAnnouncements(array $announcements): Collection
    {
        return collect($announcements)->map(function (array $announcement): stdClass {
            return (object) [
                'id' => (int) $announcement['id'],
                'title' => (string) $announcement['title'],
                'content' => (string) $announcement['content'],
                'link_url' => isset($announcement['link_url']) ? $announcement['link_url'] : null,
                'links' => isset($announcement['links']) && is_array($announcement['links'])
                    ? $announcement['links']
                    : [],
                'published_at' => isset($announcement['published_at']) && $announcement['published_at'] !== null
                    ? CarbonImmutable::parse((string) $announcement['published_at'])
                    : null,
                'author' => isset($announcement['author']) && is_array($announcement['author'])
                    ? (object) $announcement['author']
                    : null,
            ];
        })->values();
    }

    /**
     * @param  array<int, mixed>  $files
     */
    private function storeAttachments(Announcement $announcement, ?User $uploader, array $files): void
    {
        $disk = 'local';
        $directory = "announcements/{$announcement->getKey()}";

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }

            $path = $file->store($directory, $disk);

            if (! is_string($path) || $path === '') {
                continue;
            }

            AnnouncementAttachment::query()->create([
                'announcement_id' => $announcement->getKey(),
                'uploaded_by' => $uploader?->getKey(),
                'disk' => $disk,
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size' => (int) $file->getSize(),
            ]);
        }
    }

    /**
     * @param  array<int, mixed>  $files
     */
    private function storeImages(Announcement $announcement, User $uploader, array $files): void
    {
        $disk = 'local';
        $directory = "announcements/{$announcement->getKey()}";

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }

            $image = $this->imageResizer->resize($file);
            $path = $image->store($directory, $disk);

            if (! is_string($path) || $path === '') {
                continue;
            }

            AnnouncementAttachment::query()->create([
                'announcement_id' => $announcement->getKey(),
                'uploaded_by' => $uploader->getKey(),
                'disk' => $disk,
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $image->getMimeType(),
                'size' => (int) $image->getSize(),
            ]);
        }
    }

    /**
     * @param  array<int, int|string>  $ids
     */
    private function removeAttachments(Announcement $announcement, array $ids): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));

        if ($ids === []) {
            return;
        }

        $attachments = AnnouncementAttachment::query()
            ->where('announcement_id', $announcement->getKey())
            ->whereIn('id', $ids)
            ->get();

        foreach ($attachments as $attachment) {
            $attachment->deleteFile();
            $attachment->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, mixed>|null  $existingLinks
     * @return array<int, string>
     */
    private function resolveLinksFromPayload(array $data, ?array $existingLinks, ?string $existingLegacyLink): array
    {
        $hasLinksInPayload = array_key_exists('links', $data) || array_key_exists('link_url', $data);

        if (! $hasLinksInPayload) {
            return $this->normalizeLinks($existingLinks ?? [], $existingLegacyLink);
        }

        return $this->normalizeLinks($data['links'] ?? [], $data['link_url'] ?? null);
    }

    /**
     * @param  array<int, mixed>  $links
     * @return array<int, string>
     */
    private function normalizeLinks(array $links, ?string $legacyLink): array
    {
        $normalized = [];

        foreach ($links as $value) {
            if (is_array($value)) {
                $value = $value['url'] ?? null;
            }

            if (! is_string($value)) {
                continue;
            }

            $url = trim($value);

            if ($url === '') {
                continue;
            }

            $normalized[] = $url;
        }

        $legacyLink = trim((string) $legacyLink);

        if ($legacyLink !== '') {
            array_unshift($normalized, $legacyLink);
        }

        return array_values(array_unique($normalized));
    }
}
