<?php

declare(strict_types=1);

namespace Faustoff\Contextify\Tests\Notifications;

use Faustoff\Contextify\Notifications\ExceptionNotification;
use Faustoff\Contextify\Notifications\LogNotification;
use Faustoff\Contextify\Tests\TestCase;

class TelegramFormatterTest extends TestCase
{
    public function testNestedStacksSelectApplicationFramesAndPreserveOriginalData(): void
    {
        $stack = $this->stack();
        $context = ['nested' => ['exception' => $stack], 'object' => (object) []];
        $notification = new LogNotification('error', 'RotateProxyCity', $context, ['request' => 'full']);
        $restored = unserialize(serialize($notification));
        $text = $restored->toTelegram(null)->toArray()['text'];
        preg_match_all('/#(\d+) /', $text, $frames);

        $this->assertSame(['0', '26', '27', '28', '29'], $frames[1]);
        $this->assertStringContainsString('[Stack frames omitted]', $text);
        $this->assertStringContainsString('"object": {}', $text);
        $this->assertEquals($context, $restored->context);
        $this->assertEquals($context, $restored->toMail(null)->viewData['context']);
        $this->assertSame($stack, $notification->context['nested']['exception']);
    }

    public function testExceptionChainsKeepEveryHeaderAndLimitEachStack(): void
    {
        $notification = new ExceptionNotification(new \RuntimeException('placeholder'));
        $notification->exception = "RuntimeException: root in /tmp/root.php:1\n"
            . $this->stack() . "\n\nNext LogicException: outer in /tmp/outer.php:2\n" . $this->stack();
        $restored = unserialize(serialize($notification));
        $text = $restored->toTelegram(null)->toArray()['text'];
        preg_match_all('/^#(\d+) /m', $text, $frames);

        $this->assertSame(['0', '26', '27', '28', '29', '0', '26', '27', '28', '29'], $frames[1]);
        $this->assertStringContainsString('RuntimeException: root in /tmp/root.php:1', $text);
        $this->assertStringContainsString('Next LogicException: outer in /tmp/outer.php:2', $text);
        $this->assertSame($notification->exception, $restored->toMail(null)->viewData['exception']);
    }

    public function testStacksWithoutApplicationFramesUseFirstFiveAndShortStacksStayIntact(): void
    {
        foreach ([3, 10] as $count) {
            $stack = "Stack trace:\n" . implode("\n", array_map(
                fn (int $i): string => "#{$i} /vendor/app/f.php: call()",
                range(0, $count - 1)
            ));
            $text = (new LogNotification('error', 'test', $stack))->toTelegram(null)->toArray()['text'];
            preg_match_all('/^#(\d+) /m', $text, $frames);
            $this->assertSame(array_map('strval', range(0, min(5, $count) - 1)), $frames[1]);
            if ($count === 3) {
                $this->assertStringContainsString($stack, $text);
                $this->assertStringNotContainsString('[Stack frames omitted]', $text);
            }
        }
    }

    public function testContextBudgetUsesUnicodeCodePointsAndKeepsMandatoryContent(): void
    {
        foreach (['a', 'я', '😀', "e\u{0301}"] as $character) {
            $header = str_repeat($character, 250);
            $extra = str_repeat($character, 300);
            $notification = new LogNotification('error', $header, str_repeat($character, 6000), $extra);
            $message = $notification->toTelegram(null);
            $text = $message->toArray()['text'];

            $this->assertSame(4096, mb_strlen($text, 'UTF-8'));
            $this->assertSame(0, $message->chunkSize);
            $this->assertStringStartsWith('ERROR: ' . $header, $text);
            $this->assertStringEndsWith($extra, $text);
            $this->assertStringContainsString('[Context truncated; fragment follows]', $text);
            $this->assertTrue(mb_check_encoding($text, 'UTF-8'));
        }
    }

    public function testExactBudgetAndOverflowOnlyEnableChunkingWhenRequired(): void
    {
        foreach ([4095, 4096, 4097] as $length) {
            $message = (new LogNotification('info', str_repeat('😀', $length - 6)))->toTelegram(null);
            $this->assertSame($length, mb_strlen($message->toArray()['text'], 'UTF-8'));
            $this->assertSame($length > 4096 ? 4096 : 0, $message->chunkSize);
        }
        $header = str_repeat('я', 5000);
        $extra = str_repeat('😀', 5000);
        $message = (new LogNotification('error', $header, 'SECRET DIAGNOSTIC', $extra))->toTelegram(null);
        $text = $message->toArray()['text'];
        $this->assertSame(4096, $message->chunkSize);
        $this->assertStringContainsString($header, $text);
        $this->assertStringContainsString($extra, $text);
        $this->assertStringContainsString('[Context omitted]', $text);
        $this->assertStringNotContainsString('SECRET DIAGNOSTIC', $text);
    }

    public function testContextThatFitsIsPreservedExactlyAndEmptySectionsAreAbsent(): void
    {
        $message = (new LogNotification('info', 'test', ['key' => 'value'], 'extra'))->toTelegram(null);
        $this->assertSame(
            "INFO: test\n\nContext:\n\n{\n    \"key\": \"value\"\n}\n\nExtra context:\n\nextra",
            $message->toArray()['text']
        );
        $this->assertSame('INFO: test', (new LogNotification('info', 'test'))->toTelegram(null)->toArray()['text']);
    }

    public function testNumberedOrdinaryTextIsNotMistakenForStack(): void
    {
        $context = implode("\n", array_map(fn (int $i): string => "#{$i} task", range(0, 10)));
        $text = (new LogNotification('info', 'test', $context))->toTelegram(null)->toArray()['text'];
        $this->assertSame("INFO: test\n\nContext:\n\n" . $context, $text);
    }

    public function testMissingApplicationFramesAreFilledWithoutDuplicates(): void
    {
        $frames = [];
        foreach (range(0, 7) as $index) {
            $path = in_array($index, [0, 6], true) ? app_path('Jobs/Test.php') : '/vendor/app/f.php';
            $frames[] = "#{$index} {$path}(1): call()";
        }
        $notification = new LogNotification('error', 'test', "Stack trace:\n" . implode("\n", $frames));
        $text = $notification->toTelegram(null)->toArray()['text'];
        preg_match_all('/^#(\d+) /m', $text, $selected);
        $this->assertSame(['0', '1', '2', '3', '6'], $selected[1]);
    }

    public function testMandatoryBoundaryIncludesOmissionMarkerInChunkingDecision(): void
    {
        foreach ([4070, 4090, 4096] as $length) {
            $header = str_repeat('a', $length - 6);
            $message = (new LogNotification('error', $header, str_repeat('b', 5000)))->toTelegram(null);
            $text = $message->toArray()['text'];
            $this->assertStringStartsWith('ERROR: ' . $header, $text);
            $this->assertStringContainsString('[Context omitted]', $text);
            $this->assertSame(mb_strlen($text, 'UTF-8') > 4096 ? 4096 : 0, $message->chunkSize);
        }
    }

    public function testUnicodeContextBudgetDoesNotCountBytes(): void
    {
        $context = str_repeat('😀', 1500);
        $message = (new LogNotification('info', 'test', $context))->toTelegram(null);
        $this->assertSame("INFO: test\n\nContext:\n\n" . $context, $message->toArray()['text']);
        $this->assertSame(0, $message->chunkSize);
    }

    private function stack(): string
    {
        return "Stack trace:\n" . implode("\n", array_map(
            fn (int $i): string => '#' . $i . ' ' . ($i >= 26 ? app_path('Jobs/Test.php') : '/vendor/app/f.php')
                . '(1): call()',
            range(0, 35)
        ));
    }
}
