<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Unit\Core;

use KaririCode\Mcp\Core\RequestDigest;
use KaririCode\Serializer\ValueObject\JsonObject;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RequestDigestTest extends TestCase
{
    #[Test]
    public function itIsTheSha256OfTheCanonicalRequest(): void
    {
        self::assertSame(
            hash('sha256', '{"arguments":{"a":1,"b":[{"c":null}]},"name":"tool"}'),
            RequestDigest::of('tool', new JsonObject(['b' => [new JsonObject(['c' => null])], 'a' => 1.0])),
        );
    }

    #[Test]
    public function anotherToolIsAnotherRequest(): void
    {
        self::assertNotSame(RequestDigest::of('one', new JsonObject()), RequestDigest::of('two', new JsonObject()));
    }

    /** A member of type number takes these, and its handler gets the nearest double. */
    #[Test]
    public function anIntegerThatADoubleDoesNotKeepHasTheDigestOfTheDouble(): void
    {
        $digest = static fn(int|float $number): string => RequestDigest::of('tool', new JsonObject(['list' => [$number], 'object' => new JsonObject(['number' => $number])]));

        self::assertSame($digest(9_007_199_254_740_992.0), $digest(9_007_199_254_740_993));
        self::assertSame($digest(-9_007_199_254_740_992.0), $digest(-9_007_199_254_740_993));
        self::assertNotSame($digest(9_007_199_254_740_991), $digest(9_007_199_254_740_993));
    }
}
