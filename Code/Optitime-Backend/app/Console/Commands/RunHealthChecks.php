<?php

namespace App\Console\Commands;

use App\Services\System\HealthChecker;
use Illuminate\Console\Command;

/** Runs the health checks and keeps the results (plan: `RunHealthChecksJob`). */
class RunHealthChecks extends Command
{
    protected $signature = 'system:health-check';

    protected $description = 'Run the system health checks and keep their results for 30 days';

    public function handle(HealthChecker $checker): int
    {
        $results = $checker->record();
        foreach ($results as $r) {
            $this->line(sprintf('%-12s %-8s %s', $r['name'], $r['status'], $r['code']));
        }

        return HealthChecker::overall($results) === HealthChecker::FAILED ? self::FAILURE : self::SUCCESS;
    }
}
