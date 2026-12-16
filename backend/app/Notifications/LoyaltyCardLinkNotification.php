<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The guest's link to their loyalty card page (after joining, or when they join again with the same address).
 * Wording in lang/<locale>/loyalty.php.
 */
final class LoyaltyCardLinkNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $restaurant,
        private readonly string $program,
        private readonly string $url,
    ) {}

    /** @return list<string> */
    public function via(AnonymousNotifiable $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(AnonymousNotifiable $notifiable): MailMessage
    {
        $replace = [
            'restaurant' => MarkdownText::escape($this->restaurant),
            'program' => MarkdownText::escape($this->program),
        ];

        return (new MailMessage)
            ->subject(__('loyalty.mail.subject', ['restaurant' => $this->restaurant]))
            ->greeting(__('loyalty.mail.headline'))
            ->line(__('loyalty.mail.intro', $replace))
            ->action(__('loyalty.mail.button'), $this->url)
            ->line(__('loyalty.mail.keep'))
            ->salutation(__('loyalty.mail.signature', $replace));
    }
}
