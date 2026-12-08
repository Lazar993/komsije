<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Announcement;
use App\Notifications\Concerns\AuthorizesBuildingContentDelivery;
use App\Notifications\Concerns\ResolvesChannels;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class AnnouncementPublishedNotification extends Notification implements ShouldQueue
{
    use AuthorizesBuildingContentDelivery;
    use Queueable;
    use ResolvesChannels;

    public function __construct(private readonly Announcement $announcement) {}

    protected function notificationSubject(): Announcement
    {
        return $this->announcement;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->resolveChannels(
            $notifiable,
            category: 'announcements',
            critical: (bool) $this->announcement->is_important,
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Recipients are building tenants; link to the tenant-facing portal
        // route so the email never points at /admin (which 403s for tenants).
        return (new MailMessage)
            ->subject(__('New building announcement'))
            ->line(__('A new announcement was published in :building.', ['building' => $this->announcement->building->name]))
            ->line($this->announcement->title)
            ->action(__('Read announcement'), route('portal.announcements.show', $this->announcement));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'announcement_id' => $this->announcement->getKey(),
            'building_id' => $this->announcement->building_id,
            'message' => __('A new building announcement is available.'),
            'title' => $this->announcement->title,
            'type' => 'announcement_published',
        ];
    }

    /**
     * @return array{title: string, body: string, data: array<string, scalar|null>}
     */
    public function toFcm(object $notifiable): array
    {
        return [
            'title' => $this->announcement->title,
            'body' => __('New announcement in :building', ['building' => $this->announcement->building->name]),
            'data' => [
                'type' => 'announcement_published',
                'announcement_id' => $this->announcement->getKey(),
                'building_id' => $this->announcement->building_id,
                'url' => route('portal.announcements.show', $this->announcement, false),
            ],
        ];
    }
}
