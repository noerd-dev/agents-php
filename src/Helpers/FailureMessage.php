<?php

declare(strict_types=1);

namespace Noerd\Agents\Helpers;

use Error;
use PDOException;
use Throwable;

/**
 * The text of a failure that may be shown and stored; null for a database or PHP error, which names queries, values and files.
 */
final class FailureMessage
{
    public static function of(Throwable $failure): ?string
    {
        if ($failure instanceof PDOException || $failure instanceof Error || $failure->getMessage() === '') {
            return null;
        }

        return $failure->getMessage();
    }
}
