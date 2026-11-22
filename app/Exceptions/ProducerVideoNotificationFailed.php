<?php

namespace App\Exceptions;

use App\Models\Video;
use RuntimeException;
use Throwable;

/**
 * A notification failed only after the content transaction committed.
 *
 * The row is deliberately kept (web behaviour). The exact Video is carried on
 * the exception so an API caller can answer with its real id instead of
 * guessing "the latest row" from the database.
 */
final class ProducerVideoNotificationFailed extends RuntimeException
{
    public function __construct(
        public readonly Video $video,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            $previous !== null ? $previous->getMessage() : 'Notification failed after commit.',
            0,
            $previous,
        );
    }
}
