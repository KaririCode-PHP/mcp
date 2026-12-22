<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

/**
 * Tells the supervisor, outside the process, whether a message is being
 * served. It is one byte on a pipe of its own: "1" when a message starts, "0"
 * when the server waits for the next one. Nothing is read back, and a write
 * never waits, so a supervisor cannot hold the server.
 *
 * @internal
 */
final readonly class Pulse
{
    /** The variable in which the supervisor says the number of the descriptor. */
    public const string VARIABLE = 'KARIRICODE_MCP_PULSE';

    /**
     * @param resource|null $stream
     */
    public function __construct(
        private mixed $stream = null,
    ) {
        if ($stream !== null) {
            stream_set_blocking($stream, false);
        }
    }

    public static function toSupervisor(): self
    {
        $number = getenv(self::VARIABLE);
        $stream = is_string($number) && ctype_digit($number) ? @fopen("php://fd/{$number}", 'wb') : false;

        return new self($stream === false ? null : $stream);
    }

    public function isWatched(): bool
    {
        return $this->stream !== null;
    }

    public function busy(): void
    {
        $this->say('1');
    }

    public function idle(): void
    {
        $this->say('0');
    }

    private function say(string $state): void
    {
        if ($this->stream !== null) {
            @fwrite($this->stream, $state);
        }
    }
}
