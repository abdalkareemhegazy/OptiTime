<?php

namespace App\Support\Database;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When each table was last written to, so a finished answer can be kept until
 * something it was read from changes (App\Http\Middleware\RememberAnswer).
 *
 * It follows the application's own queries: every insert, update and delete
 * leaves its table's mark, the moment it was committed, and a delete leaves
 * it on the tables whose rows may go with it. Nothing has to announce what it
 * changed, and nobody has to list what an answer depends on.
 */
final class TableWatch
{
    private const WRITE = '/^\s*(?:insert\s+(?:ignore\s+)?into|replace\s+into|update|delete\s+(?:[`"\w]+\s+)?from|truncate(?:\s+table)?|(?:create|alter|drop)\s+table(?:\s+if\s+(?:not\s+)?exists)?)\s+[`"]?(\w+)/i';

    private const READ = '/\b(?:from|join)\s+[`"]?(\w+)/i';

    /** Written by nearly every request, or by the keeping itself: an answer read from these is never kept. */
    private const RESTLESS = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'personal_access_tokens'];

    /** Columns every sign-in writes and no kept answer needs to the minute. */
    private const QUIET = ['users' => ['last_login_at', 'last_login_ip', 'failed_login_attempts', 'locked_until', 'remember_token', 'updated_at']];

    /**
     * Tables some values only count the rows of: who takes a subject, and in
     * which of its sections they sit, whatever else their rows say. Their rows
     * coming and going, or one of these columns changing, leaves a second mark
     * (`table#rows`) that such a value follows.
     */
    private const COUNTED = [
        'enrollments' => ['student_id', 'course_offering_id'],
        'enrollment_sections' => ['enrollment_id', 'section_id', 'schedule_plan_id'],
    ];

    /** A long console run marks a table at most this often, in seconds. */
    private const CONSOLE_PACE = 1.0;

    private const KEY = 'table-watch.';

    /** @var array<string, true> written inside a transaction, waiting for its commit */
    private array $uncommitted = [];

    /** @var array<string, true>|null the tables read by the answer being made */
    private ?array $reads = null;

    /** @var array<string, float> when this process last marked each table */
    private array $marked = [];

    /** @var array<string, true> marks a long console run still owes */
    private array $owed = [];

    /** @var array<string, list<string>>|null table => the tables that point at it */
    private ?array $children = null;

    public function __construct(private readonly Repository $cache) {}

    public static function follow(Application $app): void
    {
        $events = $app['events'];
        $events->listen(QueryExecuted::class, fn (QueryExecuted $query) => $app->make(self::class)->saw($query));
        $events->listen(TransactionCommitted::class, fn (TransactionCommitted $event) => $app->make(self::class)->committed($event));
        $events->listen(TransactionRolledBack::class, fn (TransactionRolledBack $event) => $app->make(self::class)->rolledBack($event));
        $app->terminating(fn () => $app->resolved(self::class) ? $app->make(self::class)->settle() : null);
    }

    /**
     * What was made under a name, given again until a table it was read from
     * is written to; made anew when it was, or after so many minutes. A null
     * is never kept, nor anything read while one of its tables was changing.
     *
     * @template T
     *
     * @param  callable(): T  $make  plain values: arrays, texts and numbers
     * @param  bool  $counting  the value only counts rows: what a COUNTED table's rows say is nothing to it
     * @return T
     */
    public function kept(string $name, int $minutes, callable $make, bool $counting = false): mixed
    {
        if (! config('optitime.remember_answers')) {
            return $make();
        }
        $kept = $this->cache->get($name);
        if (isset($kept['marks'], $kept['value']) && $this->settled(array_keys($kept['marks'])) && $this->marks(array_keys($kept['marks'])) === $kept['marks']) {
            // Whatever is being made around it follows these tables too.
            $this->reads = $this->reads === null ? null : $this->reads + array_fill_keys(array_keys($kept['marks']), true);

            return $kept['value'];
        }

        $startedAt = microtime(true);
        [$value, $tables] = $this->reading($make, $counting);
        if ($value !== null && $tables !== [] && $this->settled($tables)) {
            $marks = $this->marks($tables);
            if (max($marks) < $startedAt) {
                $this->cache->put($name, ['marks' => $marks, 'value' => $value], now()->addMinutes($minutes));
            }
        }

        return $value;
    }

    /**
     * Makes an answer, and says which tables it was read from.
     *
     * @template T
     *
     * @param  callable(): T  $make
     * @return array{0: T, 1: list<string>} no tables when it must not be kept
     */
    private function reading(callable $make, bool $counting): array
    {
        $outer = $this->reads;
        $this->reads = [];
        try {
            $answer = $make();
            if ($counting) {
                $counted = array_intersect_key($this->reads, self::COUNTED);
                $this->reads = array_diff_key($this->reads, $counted) + array_fill_keys(array_map(self::rowsOf(...), array_keys($counted)), true);
            }
            $tables = array_keys($this->reads);
        } finally {
            $inner = $this->reads;
            $this->reads = $outer === null ? null : $outer + $inner;
        }
        sort($tables);

        return [$answer, array_intersect($tables, self::RESTLESS) === [] ? $tables : []];
    }

    /**
     * Whether none of these tables was written to by the transaction still
     * running: what it sees is its own until it commits.
     *
     * @param  list<string>  $tables
     */
    private function settled(array $tables): bool
    {
        return array_intersect_key($this->uncommitted, array_flip($tables)) === [];
    }

    /**
     * When each table was last written to; 0.0 for one not written to since the marks began.
     *
     * @param  list<string>  $tables
     * @return array<string, float>
     */
    private function marks(array $tables): array
    {
        $marks = [];
        foreach ($this->cache->many(array_map(fn (string $table) => self::KEY.$table, $tables)) as $key => $mark) {
            $marks[substr($key, strlen(self::KEY))] = (float) $mark;
        }

        return $marks;
    }

    private function saw(QueryExecuted $query): void
    {
        $sql = $query->sql;
        if (preg_match('/^\s*\(*\s*(?:select|with)\b/i', $sql)) {
            if ($this->reads !== null && preg_match_all(self::READ, $sql, $found)) {
                $this->reads += array_fill_keys(array_map(strtolower(...), $found[1]), true);
            }

            return;
        }
        if (! preg_match(self::WRITE, $sql, $found)) {
            return;
        }
        $table = strtolower($found[1]);
        if (in_array($table, self::RESTLESS, true) || $this->isQuiet($table, $sql)) {
            return;
        }

        $verb = strtolower(substr(ltrim($sql), 0, 3));
        if (in_array($verb, ['cre', 'alt', 'dro'], true)) {
            $this->children = null;
            $this->cache->forget(self::KEY.'children');
        }
        $tables = [$table => true];
        if ($verb === 'del') {
            $tables += array_fill_keys($this->goingWith($table), true);
        }
        foreach (array_intersect_key(self::COUNTED, $tables) as $counted => $columns) {
            if ($verb !== 'upd' || array_intersect($columns, self::columnsSet($sql)) !== []) {
                $tables[self::rowsOf($counted)] = true;
            }
        }

        if ($query->connection->transactionLevel() > 0) {
            $this->uncommitted += $tables;
        } else {
            $this->mark($tables);
        }
    }

    private function committed(TransactionCommitted $event): void
    {
        if ($event->connection->transactionLevel() === 0 && $this->uncommitted !== []) {
            $tables = $this->uncommitted;
            $this->uncommitted = [];
            $this->mark($tables);
        }
    }

    private function rolledBack(TransactionRolledBack $event): void
    {
        if ($event->connection->transactionLevel() === 0) {
            $this->uncommitted = [];
        }
    }

    /**
     * The marks a console run still owes, left now: as it ends, and by a run
     * about to wait for more work, so nothing kept outlives what it wrote.
     */
    public function settle(): void
    {
        $owed = $this->owed;
        $this->owed = [];
        foreach (array_keys($owed) as $table) {
            $this->cache->forever(self::KEY.$table, microtime(true));
        }
    }

    /** @param  array<string, true>  $tables */
    private function mark(array $tables): void
    {
        $now = microtime(true);
        $paced = app()->runningInConsole();
        foreach (array_keys($tables + $this->owed) as $table) {
            if ($paced && $now - ($this->marked[$table] ?? 0.0) < self::CONSOLE_PACE) {
                $this->owed[$table] = true;

                continue;
            }
            unset($this->owed[$table]);
            $this->marked[$table] = $now;
            $this->cache->forever(self::KEY.$table, $now);
        }
    }

    /** An update that only says someone signed in. */
    private function isQuiet(string $table, string $sql): bool
    {
        $columns = isset(self::QUIET[$table]) ? self::columnsSet($sql) : [];

        return $columns !== [] && array_diff($columns, self::QUIET[$table]) === [];
    }

    /** @return list<string> the columns an update sets; none for any other query */
    private static function columnsSet(string $sql): array
    {
        if (! preg_match('/^\s*update\s+\S+\s+set\s+(.+?)\s+where\s/is', $sql, $found)) {
            return [];
        }
        preg_match_all('/[`"]?(\w+)[`"]?\s*=/', $found[1], $columns);

        return array_map(strtolower(...), $columns[1]);
    }

    private static function rowsOf(string $table): string
    {
        return $table.'#rows';
    }

    /**
     * The tables whose rows a delete may take with it, however far down.
     *
     * @return list<string>
     */
    private function goingWith(string $table): array
    {
        $this->children ??= $this->cache->rememberForever(self::KEY.'children', $this->readChildren(...));
        $found = [];
        $next = $this->children[$table] ?? [];
        while ($next !== []) {
            $child = array_pop($next);
            if (! isset($found[$child])) {
                $found[$child] = true;
                array_push($next, ...($this->children[$child] ?? []));
            }
        }

        return array_keys($found);
    }

    /** @return array<string, list<string>> */
    private function readChildren(): array
    {
        $children = [];
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $links = DB::select('select distinct lower(table_name) as child, lower(referenced_table_name) as parent from information_schema.key_column_usage where table_schema = database() and referenced_table_name is not null');
            foreach ($links as $link) {
                $children[$link->parent][] = $link->child;
            }

            return $children;
        }
        foreach (Schema::getTables() as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $key) {
                $children[strtolower($key['foreign_table'])][] = strtolower($table['name']);
            }
        }

        return array_map(fn (array $names) => array_values(array_unique($names)), $children);
    }
}
