<?php

declare(strict_types=1);

namespace Faustoff\Contextify\Tests\Console;

use Faustoff\Contextify\Console\Outputable;
use Faustoff\Contextify\Console\TerminatableV70;
use Faustoff\Contextify\Console\Trackable;
use Faustoff\Contextify\Facades\Contextify;
use Faustoff\Contextify\Tests\TestCase;
use Illuminate\Console\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class ConsoleTraitsTest extends TestCase
{
    public function testOutputAndTrackingTraitsRunAsLaravelCommand(): void
    {
        Contextify::shouldReceive('debug')->once()->with('Starting...');
        Contextify::shouldReceive('debug')->once()->with('Run with arguments', ['name' => 'contextify']);
        Contextify::shouldReceive('notice')->once()->with('Hello contextify');
        Contextify::shouldReceive('debug')->once()->withArgs(function (string $message): bool {
            return str_starts_with($message, 'Execution time: ');
        });

        $command = new TrackedCommand();
        $command->setLaravel($this->app);
        $output = new BufferedOutput();

        $exitCode = $command->run(new ArrayInput(['name' => 'contextify']), $output);
        $command->logFinish();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Hello contextify', $output->fetch());
    }

    public function testSignalTraitContinuesCommandAndInvokesTerminationCallback(): void
    {
        Contextify::shouldReceive('warning')->once()->with('Received SIGTERM (' . SIGTERM . ') shutdown signal');
        $command = new TerminatableCommand();
        $called = false;
        $command->setTerminateCallback(function () use (&$called): void {
            $called = true;
        });

        $this->assertSame([SIGQUIT, SIGINT, SIGTERM], $command->getSubscribedSignals());
        $this->assertFalse($command->handleSignal(SIGTERM, 0));
        $this->assertTrue($command->isTerminating());
        $this->assertTrue($called);
    }

    public function testSignalTraitStillTerminatesWhenLoggingFails(): void
    {
        Contextify::shouldReceive('warning')->once()->andThrow(new \RuntimeException('Logger unavailable'));
        $command = new TerminatableCommand();

        $this->assertFalse($command->handleSignal(SIGTERM));
        $this->assertTrue($command->isTerminating());
    }
}

class TrackedCommand extends Command
{
    use Outputable;
    use Trackable;

    protected $signature = 'contextify:tracked {name}';

    public function handle(): int
    {
        $this->info('Hello ' . $this->argument('name'));

        return 0;
    }
}

class TerminatableCommand extends Command implements SignalableCommandInterface
{
    use TerminatableV70;

    public function isTerminating(): bool
    {
        return $this->shouldTerminate;
    }
}
