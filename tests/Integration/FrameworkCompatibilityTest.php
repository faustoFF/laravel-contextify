<?php

declare(strict_types=1);

namespace Faustoff\Contextify\Tests\Integration;

use Faustoff\Contextify\Context\Providers\TraceIdContextProvider;
use Faustoff\Contextify\Facades\Contextify;
use Faustoff\Contextify\Notifications\ExceptionNotification;
use Faustoff\Contextify\Notifications\LogNotification;
use Faustoff\Contextify\Notifications\Notifiable;
use Faustoff\Contextify\Tests\TestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Monolog\Handler\TestHandler;
use NotificationChannels\Telegram\Telegram;
use NotificationChannels\Telegram\TelegramChannel;

class FrameworkCompatibilityTest extends TestCase
{
    public function testLoggerProcessorEnrichesRealLogRecords(): void
    {
        $handler = new TestHandler();
        $logger = Log::driver()->getLogger();
        $logger->pushHandler($handler);

        try {
            Contextify::error('Integration failure', ['order_id' => 42]);

            $records = $handler->getRecords();
            $this->assertCount(1, $records);
            $this->assertSame('Integration failure', $records[0]['message']);
            $this->assertSame(42, $records[0]['context']['order_id']);
            $this->assertMatchesRegularExpression('/^[a-f0-9]{16}$/', $records[0]['extra']['trace_id']);
        } finally {
            $logger->popHandler();
        }
    }

    public function testApplicationExceptionHandlerSendsConfiguredNotification(): void
    {
        Notification::fake();
        config(['contextify.notifications.notifiable' => AnonymousNotifiable::class]);
        $this->app->singleton(ExceptionHandler::class, Handler::class);

        $this->app->make(ExceptionHandler::class)->report(new \RuntimeException('Reported integration failure'));

        Notification::assertSentOnDemand(
            ExceptionNotification::class,
            function (ExceptionNotification $notification): bool {
                return str_contains($notification->exception, 'Reported integration failure')
                    && isset($notification->extraContext['trace_id']);
            }
        );
    }

    public function testSerializedNotificationsRenderThroughRealMailChannel(): void
    {
        config([
            'contextify.notifications.channels' => ['mail'],
            'contextify.notifications.mail_addresses' => ['recipient@example.test'],
            'mail.default' => 'array',
            'mail.mailers.array.transport' => 'array',
            'mail.from.address' => 'sender@example.test',
        ]);
        $notifications = [
            new LogNotification('error', 'Mail log failure', ['order_id' => 42]),
            new ExceptionNotification(new \RuntimeException('Mail exception failure')),
        ];

        foreach ($notifications as $notification) {
            (new Notifiable())->notify(unserialize(serialize($notification)));
        }

        $messages = Mail::mailer()->getSymfonyTransport()->messages();
        $this->assertCount(2, $messages);
        $logMessage = $messages[0]->getOriginalMessage();
        $this->assertSame('Error: Mail log failure', $logMessage->getSubject());
        $this->assertSame('recipient@example.test', $logMessage->getTo()[0]->getAddress());
        $this->assertStringContainsString('Mail log failure', $logMessage->getHtmlBody());
        $this->assertStringContainsString('Mail exception failure', $messages[1]->getOriginalMessage()->getHtmlBody());
    }

    public function testSerializedNotificationsUseRealTelegramChannelWithFakeTransport(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, [], '{"ok":true,"result":{"message_id":1}}'),
            new Response(200, [], '{"ok":true,"result":{"message_id":2}}'),
        ]));
        $stack->push(Middleware::history($history));
        $telegram = new Telegram('test-token', new Client(['handler' => $stack]));
        $this->app->instance(Telegram::class, $telegram);

        $notifications = [
            new LogNotification('error', 'Serialized log failure', ['order_id' => 42], ['trace_id' => 'test-trace']),
            new ExceptionNotification(
                new \RuntimeException('Serialized exception failure'),
                ['trace_id' => 'test-trace']
            ),
        ];

        foreach ($notifications as $notification) {
            (new Notifiable())->notify(unserialize(serialize($notification)));
        }

        $this->assertCount(2, $history);
        foreach ($history as $transaction) {
            parse_str((string) $transaction['request']->getBody(), $payload);
            $this->assertSame('12345', $payload['chat_id']);
            $this->assertStringContainsString('test-trace', $payload['text']);
            $this->assertSame('', $payload['parse_mode']);
        }
        $this->assertStringContainsString(
            'Serialized log failure',
            urldecode((string) $history[0]['request']->getBody())
        );
        $this->assertStringContainsString(
            'Serialized exception failure',
            urldecode((string) $history[1]['request']->getBody())
        );
    }

    protected function defineEnvironment(mixed $app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('contextify.logs.providers', [TraceIdContextProvider::class]);
        $app['config']->set('contextify.notifications.providers', [TraceIdContextProvider::class]);
        $app['config']->set('contextify.notifications.channels', [TelegramChannel::class]);
        $app['config']->set('contextify.notifications.telegram_chat_id', '12345');
    }
}
