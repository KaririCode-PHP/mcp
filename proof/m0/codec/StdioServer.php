<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Proof\Codec;

use KaririCode\Serializer\Exception\UnencodableDataException;

/**
 * Serves one client over stdio, one message at a time. Answers leave in the
 * order the messages came, refusals included, because a refusal without an
 * id says which message it is about only by its place.
 *
 * A cancellation is seen when a tool asks for it, and before a request
 * starts and is answered. It comes too late for a tool that never asks, and
 * for an answer that is being written. It is not seen in time either behind
 * more lines than Inbox holds, which the server reports once.
 */
final class StdioServer implements Channel
{
    private readonly Inbox $inbox;

    private int|string|null $serving = null;

    private bool $cancelled = false;

    private bool $abandoned = false;

    private bool $reported = false;

    public function __construct(
        private readonly Frames $frames,
        private readonly Protocol $protocol,
        private readonly MessageReader $reader = new MessageReader(),
        private readonly MessageWriter $writer = new MessageWriter(),
    ) {
        $this->inbox = new Inbox();
    }

    /**
     * Returns when the input has ended and every request was answered, or when
     * the client no longer reads.
     */
    public function run(): void
    {
        while (!$this->abandoned && ($message = $this->next()) !== null) {
            $this->serving = $message->id;
            $this->cancelled = false;

            // What arrived behind the message can already cancel it.
            if (!$this->isCancelled()) {
                $this->serve($message);
            }

            $this->serving = null;
        }
    }

    public function isCancelled(): bool
    {
        $this->readAhead();

        if (!$this->reported && $this->inbox->isFull()) {
            $this->reported = true;
            error_log(sprintf('More than %d lines or %d bytes wait: a cancellation behind them is seen late.', Inbox::MAX_LINES, Inbox::MAX_BYTES));
        }

        return $this->cancelled;
    }

    public function report(Progress $progress): void
    {
        if (!$this->isCancelled()) {
            $this->send($progress);
        }
    }

    private function serve(Request|Failure $message): void
    {
        $answer = $message instanceof Request ? $this->protocol->answer($message, $this) : $message;

        if (!$this->isCancelled()) {
            $this->send($answer);
        }
    }

    /**
     * The next message to answer, from the lines that wait or from the input.
     */
    private function next(): Request|Failure|null
    {
        while (($line = $this->inbox->take() ?? $this->frames->wait()) !== null) {
            $message = $this->read($line);

            if ($message !== null) {
                return $message;
            }
        }

        return null;
    }

    private function readAhead(): void
    {
        while (!$this->inbox->isFull() && ($line = $this->frames->poll()) !== null) {
            $message = $this->read($line);

            if ($message !== null) {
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
            error_log($unencodable->getMessage());

            if ($message instanceof Success) {
                $this->send(Failure::internal($message->id));
            }

            return;
        }

        $this->abandoned = !$this->frames->write($json) || $this->abandoned;
    }
}
