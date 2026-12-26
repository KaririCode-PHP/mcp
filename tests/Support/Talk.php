<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Tests\Support;

use Closure;
use KaririCode\Mcp\Core\Codec\Frames;
use KaririCode\Mcp\Core\Codec\MessageReader;
use KaririCode\Mcp\Core\Codec\Protocol;
use KaririCode\Mcp\Core\Codec\StdioServer;
use KaririCode\Mcp\Core\Codec\ToolSet;
use LogicException;
use PHPUnit\Framework\Assert;

/**
 * The codec alone, over any set of tools.
 */
final readonly class Talk
{
    /** @var Closure(): bool */
    public Closure $healthy;

    /**
     * @param Closure(): bool|null $healthy
     */
    public function __construct(private ToolSet $tools, public Records $log = new Records(), private int $bytes = Frames::DEFAULT_LIMIT, ?Closure $healthy = null)
    {
        $this->healthy = $healthy ?? static fn(): bool => true;
    }

    /**
     * @param resource $input
     * @param resource $output
     */
    public function over(mixed $input, mixed $output, int $writeMilliseconds = 10_000): StdioServer
    {
        return new StdioServer(
            new Frames($input, $output, $this->bytes, $writeMilliseconds),
            new Protocol($this->tools, $this->log, 'kariricode-mcp-m0-proof', '0.0.0'),
            $this->log,
            new MessageReader(names: 100),
        );
    }

    /**
     * What the server writes for these bytes, after which the input ends.
     *
     * @return list<string>
     */
    public function lines(string $bytes): array
    {
        [$input, $output] = [self::file(), self::file()];
        fwrite($input, $bytes);
        rewind($input);
        $this->over($input, $output)->run($this->healthy);
        rewind($output);
        $text = (string) stream_get_contents($output);

        return $text === '' ? [] : explode("\n", substr($text, 0, -1));
    }

    /**
     * @return resource
     */
    public static function file(): mixed
    {
        $file = tmpfile();

        return $file === false ? throw new LogicException('There is no temporary file.') : $file;
    }

    /**
     * Read synchronous fixture output only after a bounded readiness assertion.
     * A missing output is a failed assertion, not an unbounded fixture wait.
     * The production stream's blocking mode and deadline are unchanged.
     *
     * @param resource $stream
     * @param positive-int $length
     */
    public static function readExpected(mixed $stream, int $length): string
    {
        $read = [$stream];
        $write = null;
        $except = null;
        Assert::assertSame(1, stream_select(read: $read, write: $write, except: $except, seconds: 1), 'The expected fixture output was not ready.');
        $bytes = fread($stream, $length);
        Assert::assertIsString($bytes);

        return $bytes;
    }

    /**
     * Two ends of one connection.
     *
     * @return array{resource, resource}
     */
    public static function pair(): array
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);

        return $pair === false ? throw new LogicException('There is no socket.') : [$pair[0], $pair[1]];
    }
}
