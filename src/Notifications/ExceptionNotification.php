<?php

declare(strict_types=1);

namespace Faustoff\Contextify\Notifications;

use Faustoff\Contextify\Exceptions\ExceptionNotificationFailedException;
use Faustoff\Contextify\Facades\Contextify;
use Illuminate\Notifications\Messages\MailMessage;
use NotificationChannels\Telegram\TelegramMessage;

/**
 * Notification for sending exception details through Laravel notification channels.
 *
 * This notification is automatically sent when an exception occurs and is reported
 * through Laravel's exception handler. It includes the exception details and extra
 * contextual information from configured context providers.
 */
class ExceptionNotification extends AbstractNotification
{
    public string $exception;

    public function __construct(\Throwable $exception, public mixed $extraContext = [])
    {
        $this->exception = "{$exception}";
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject('Exception')
            ->view('contextify::exception', [
                'exception' => $this->exception,
                'extraContext' => $this->extraContext,
            ])
        ;
    }

    public function toTelegram(mixed $notifiable): TelegramMessage
    {
        return (new TelegramFormatter())->exception($this->exception, $this->extraContext);
    }

    /**
     * Handle a notification failure.
     *
     * Logs the failure and throws a special exception that prevents infinite loops
     * when exception notifications themselves fail.
     *
     * @throws ExceptionNotificationFailedException Always throws to prevent infinite loops
     */
    public function failed(\Throwable $e)
    {
        Contextify::error('Exception notification failed', $e);

        throw new ExceptionNotificationFailedException('Exception notification failed', 0, $e);
    }
}
