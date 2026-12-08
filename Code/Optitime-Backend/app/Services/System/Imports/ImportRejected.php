<?php

namespace App\Services\System\Imports;

/**
 * Thrown inside an all-or-nothing import when a row fails, so the
 * transaction rolls back every row written before it. Carries the counts
 * and errors of the run for the report.
 */
final class ImportRejected extends \RuntimeException
{
    /** @param  array{0: int, 1: int, 2: list<array>, 3: int}  $result */
    public function __construct(public readonly array $result)
    {
        parent::__construct('The import was rejected: at least one row failed.');
    }
}
