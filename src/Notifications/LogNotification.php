<?php

declare(strict_types=1);

namespace Faustoff\Contextify\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use NotificationChannels\Telegram\TelegramMessage;

/**
 * Notification for sending log messages through Laravel notification channels.
 *
 * Supports filtering channels using only() and except() methods.
 */
class LogNotification extends AbstractNotification
{
    public function __construct(
        public string $level,
        public string $message,
        public mixed $context = [],
        public mixed $extraContext = []
    ) {
        $this->context = $context instanceof \Throwable ? "{$context}" : $context;
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject(ucfirst($this->level) . ': ' . $this->message)
            ->view('contextify::log', [
                'level' => $this->level,
                'msg' => $this->message,
                'context' => $this->context,
                'extraContext' => $this->extraContext,
            ])
        ;
    }

    public function toTelegram(mixed $notifiable): TelegramMessage
    {
        return (new TelegramFormatter())->log($this->level, $this->message, $this->context, $this->extraContext);
    }
}
