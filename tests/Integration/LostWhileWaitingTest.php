<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Integration;

use Closure;
use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Core\Wire;
use KaririCode\Mcp\Enum\CallOutcome;
use KaririCode\Mcp\Tests\Support\Caller;
use KaririCode\Mcp\Tests\Support\Desk;
use KaririCode\Mcp\Tests\Support\Talk;
use KaririCode\Mcp\ValueObject\Limits;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * KC-AI-007-R04 after the wait: a claim waits while another transaction holds
 * the key, and what the call could count on before can be gone when it returns.
 */
#[Group('fail-closed')]
final class LostWhileWaitingTest extends TestCase
{
    private const string ARGUMENTS = '{"customer":"Bia","total":2500}';

    /**
     * @param Closure(Desk): void $lose
     */
    #[Test]
    #[DataProvider('losses')]
    public function aCallerWithoutTheRightStartsNoEffectAndLeavesNoKey(Closure $lose): void
    {
        $desk = self::desk();
        $clerk = $desk->caller;
        $desk->claims->meanwhile = static fn() => $lose($desk);

        $answer = $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);

        self::assertTrue($answer->isRefusal());
        self::assertSame(CallOutcome::NotAllowed->text(), $answer->text());
        self::assertNull($answer->state());
        self::assertSame([0, 0, 0], self::left($desk));
        self::assertSame(['not_allowed'], $desk->log->outcomes());
        self::assertFalse($desk->pdo->inTransaction());

        // The key is free, so the same call runs when the right is there again.
        $desk->claims->meanwhile = null;
        $desk->rights->restore('open_invoice');
        $desk->caller = $clerk;
        self::assertTrue($desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->isAnswer());
        self::assertSame([1, 1, 1], self::left($desk));
    }

    /**
     * @param Closure(Desk): void $lose
     */
    #[Test]
    #[DataProvider('losses')]
    public function aCallerWithoutTheRightReadsNoStoredResult(Closure $lose): void
    {
        $desk = self::desk();
        self::assertTrue($desk->call('open_invoice', self::ARGUMENTS, Desk::KEY)->isAnswer());
        $desk->claims->meanwhile = static fn() => $lose($desk);

        $answer = $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);

        self::assertTrue($answer->isRefusal());
        self::assertSame(CallOutcome::NotAllowed->text(), $answer->text());
        self::assertNull($answer->state(), 'nothing says that the key was used');
        self::assertSame([1, 1, 1], self::left($desk), 'the earlier call stays as it was');
        self::assertSame(['answered', 'not_allowed'], $desk->log->outcomes());
    }

    /**
     * @return iterable<string, array{Closure(Desk): void}>
     */
    public static function losses(): iterable
    {
        yield 'the right is taken away' => [static function (Desk $desk): void {
            $desk->rights->revoke('open_invoice');
        }];

        foreach ([
            'the role is taken away' => Caller::of('ana', 'acme'),
            'another person signed in' => Caller::of('bento', 'acme', 'clerk'),
            'the person is in another tenant' => Caller::of('ana', 'globex', 'clerk'),
            'the session became anonymous' => Caller::nobody(),
            'nobody is signed in' => null,
        ] as $loss => $caller) {
            yield $loss => [static function (Desk $desk) use ($caller): void {
                $desk->caller = $caller;
            }];
        }
    }

    /**
     * @param Closure(Desk): void $break
     */
    #[Test]
    #[DataProvider('failures')]
    public function aDecisionThatFailsStartsNoEffectAndLeavesNoKey(Closure $break): void
    {
        $desk = self::desk();
        $desk->claims->meanwhile = static fn() => $break($desk);

        $answer = $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);

        self::assertSame(-32_603, $answer->error());
        self::assertSame([0, 0, 0], self::left($desk));
        self::assertSame(['failed'], $desk->log->outcomes());
        self::assertFalse($desk->pdo->inTransaction());
    }

    /**
     * @return iterable<string, array{Closure(Desk): void}>
     */
    public static function failures(): iterable
    {
        yield 'the authority cannot decide' => [static function (Desk $desk): void {
            $desk->rights->broken = true;
        }];

        yield 'the host cannot find the caller' => [static function (Desk $desk): void {
            $desk->identity = static fn() => throw new RuntimeException('The directory is gone.');
        }];
    }

    #[Test]
    #[TestWith([false])]
    #[TestWith([true])]
    public function aCancelledCallStartsNoEffectAndReadsNoStoredResult(bool $stored): void
    {
        $desk = self::desk();

        if ($stored) {
            $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);
        }

        $before = self::left($desk);
        [$client, $server] = Talk::pair();
        $output = Talk::file();
        fwrite($client, Desk::line('open_invoice', self::ARGUMENTS, Desk::KEY) . "\n");
        $desk->claims->meanwhile = static function () use ($client): void {
            fwrite($client, Desk::cancel() . "\n");
            fclose($client);
        };

        $desk->server()->serve(Wire::of($server, $output));

        self::assertSame($before, self::left($desk));
        self::assertSame([...($stored ? ['answered'] : []), 'cancelled'], $desk->log->outcomes());
        rewind($output);
        self::assertSame('', stream_get_contents($output), 'the client wants no answer to it');
        self::assertFalse($desk->pdo->inTransaction());
    }

    /** The authority is asked last, and what it takes is time of the call. */
    #[Test]
    public function aDecisionThatTakesTheRestOfTheTimeIsTooLate(): void
    {
        $desk = new Desk(Caller::of('ana', 'acme', 'clerk'), limits: new Limits(callMilliseconds: 500));
        $desk->claims->meanwhile = static function () use ($desk): void {
            $desk->rights->takes = 550;
        };

        $answer = $desk->call('open_invoice', self::ARGUMENTS, Desk::KEY);

        self::assertSame(CallOutcome::Late->text(), $answer->text());
        self::assertCount(2, $desk->rights->inputs(), 'it was asked after the claim, and said yes');
        self::assertSame([0, 0, 0], self::left($desk));
    }

    /** An open_invoice of this desk needs a role of the caller beside the right. */
    private static function desk(): Desk
    {
        $desk = new Desk(Caller::of('ana', 'acme', 'clerk'));
        $desk->rights->rule = static fn(Identity $caller): bool => $caller->hasRole('clerk');

        return $desk;
    }

    /**
     * @return array{int, int, int} how often the effect ran, its rows and the keys
     */
    private static function left(Desk $desk): array
    {
        return [$desk->openInvoice->runs, $desk->rows('invoices'), $desk->rows('idempotency_keys')];
    }
}
