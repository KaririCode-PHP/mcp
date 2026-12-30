<?php

declare(strict_types=1);

namespace KaririCode\Mcp\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;

/**
 * Every failure of this package, for a caller that handles them alike.
 *
 * Preconditions: none.
 *
 * Thread-safety: a marker.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Mcp\Exception\McpException;
 * use KaririCode\Mcp\ValueObject\Limits;
 *
 * try {
 *     new Limits(resultBytes: 0);
 * } catch (McpException $failure) {   // any failure of this package
 *     assert($failure->getCode() === 5602);
 * }
 * assert(isset($failure));
 * ```
 *
 * References: KaririCode Specification 4.12.0 §8.4.
 *
 * @experimental
 */
interface McpException extends ExceptionInterface {}
