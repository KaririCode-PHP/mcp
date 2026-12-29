<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Core\Codec;

use Closure;
use KaririCode\Mcp\Core\Shape;
use KaririCode\Serializer\Exception\UnencodableDataException;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Serves one client over stdio, one message at a time. Answers leave in the
 * order the messages came, refusals included, because a refusal without an
 * id says which message it is about only by its place.
 *
 * A cancellation is seen when a tool asks for it, and before a request
 * starts and is answered. It comes too late for a tool that never asks, and
 * for an answer that is being written. It is not seen in time either behind
 * more lines than Inbox holds, which the server reports once.
 *
 * @internal
 */
final class StdioServer implements Connection
{
    private readonly Inbox $inbox;

    private int|string|null $serving = null;

    private bool $cancelled = false;

    private bool $abandoned = false;

    private bool $ended = false;

    private bool $reported = false;

    private readonly MessageWriter $writer;

    public function __construct(
        private readonly Frames $frames,
        private readonly Protocol $protocol,
        private readonly LoggerInterface $log,
        private readonly MessageReader $reader = new MessageReader(),
    ) {
        $this->inbox = new Inbox();
        $this->writer = new MessageWriter();
    }

    /**
     * Returns when the input has ended and every request was answered, when the
     * client no longer reads, or when the process cannot serve another message.
     *
     * @param Closure(): bool $healthy whether it can, asked after each request
     */
    public function run(Closure $healthy, Pulse $pulse = new Pulse()): void
    {
        $pulse->idle();

        while (!$this->ended && ($line = $this->next()) !== null) {
            $pulse->busy();
            $message = $this->read($line);

            if ($message !== null) {
                $this->serve($message, $healthy);
            }

            if ($this->abandoned) {
                // The supervisor would wait for the same client before it says that the message is over.
                $this->log->warning('MCP client gone', ['reason' => 'it did not read an answer in time']);

                return;
            }

            $pulse->idle();
        }
    }

    #[Override]
    public function isCancelled(): bool
    {
        $this->readAhead();

        if (!$this->reported && $this->inbox->isFull()) {
            $this->reported = true;
            $this->log->warning('MCP lines waiting', ['reason' => 'a cancellation behind them is seen late', 'lines' => Inbox::MAX_LINES, 'bytes' => Inbox::MAX_BYTES]);
        }

        // A client that is given up reads neither the answer nor another report.
        return $this->cancelled || $this->abandoned;
    }

    #[Override]
    public function report(Progress $progress): void
    {
        if (!$this->isCancelled()) {
            $this->send($progress);
        }
    }

    /**
     * The next line, from those that wait or from the input. The supervisor
     * counts the time of a message from here, its reading included.
     */
    private function next(): ?Frame
    {
        return $this->inbox->take() ?? $this->frames->wait();
    }

    /**
     * @param Closure(): bool $healthy
     */
    private function serve(Request|Failure $message, Closure $healthy): void
    {
        $this->serving = $message->id;
        $this->cancelled = false;

        // What arrived behind the message can already cancel it.
        if (!$this->isCancelled()) {
            $answer = $message instanceof Request ? $this->answer($message, $healthy) : $this->protocol->answer($message, $this);

            if (!$this->isCancelled()) {
                $this->send($answer);
            }
        }

        $this->serving = null;
    }

    /**
     * What a tool said is not sent when the process is not healthy after it: it
     * can be of a transaction that ends undone with its connection.
     *
     * @param Closure(): bool $healthy
     */
    private function answer(Request $request, Closure $healthy): Success|Failure
    {
        $answer = $this->protocol->answer($request, $this);
        $failure = null;

        try {
            $this->ended = !$healthy();
        } catch (Throwable $thrown) {
            [$this->ended, $failure] = [true, $thrown::class];
        }

        if ($this->ended) {
            $this->log->error('MCP server ended', ['reason' => 'the host says that it cannot serve another message', 'exception' => $failure]);

            return Failure::internal($request->id);
        }

        return $answer;
    }

    private function readAhead(): void
    {
        while (!$this->inbox->isFull() && ($line = $this->frames->poll()) !== null) {
            $message = $this->read($line);

            if ($message === null) {
                $this->inbox->pass($line);
            } else {
                $this->inbox->add($line, $message->id);
            }
        }
    }

    /**
     * The message of a line that has to be answered. A notification takes
     * effect here, before what waits.
     */
    private function read(Frame $line): Request|Failure|null
    {
        $message = $line->text === null ? Failure::tooLong($this->frames->limit) : $this->reader->read($line->text);

        if ($message instanceof Notification) {
            $this->notice($message);

            return null;
        }

        return $message;
    }

    /**
     * Takes the one notification that a client of this revision sends. Every
     * other one is ignored, and so is a cancellation of nothing, or one with
     * any member that is malformed, as the protocol recommends.
     */
    private function notice(Notification $notification): void
    {
        $id = $notification->method === 'notifications/cancelled' && self::cancellation()->broken($notification->params, 'params') === null
            ? MessageReader::id($notification->params->members['requestId'] ?? null)
            : null;

        if ($id === null) {
            return;
        }

        $this->cancelled = $this->cancelled || $id === $this->serving;
        $this->inbox->drop($id);
    }

    /**
     * What the schema says of the params of a cancellation.
     */
    private static function cancellation(): Shape
    {
        return Shape::object(
            members: ['requestId' => Shape::id(), 'reason' => Shape::text(), '_meta' => Shape::object(['io.modelcontextprotocol/subscriptionId' => Shape::id()])],
            required: ['requestId'],
        );
    }

    private function send(Success|Failure|Progress $message): void
    {
        try {
            $json = $this->writer->write($message);
        } catch (UnencodableDataException $unencodable) {
            $this->log->error('MCP answer not sent', ['exception' => $unencodable::class]);

            if ($message instanceof Success) {
                $this->send(Failure::internal($message->id));
            }

            return;
        }

        $this->abandoned = !$this->frames->write($json) || $this->abandoned;
    }
}
