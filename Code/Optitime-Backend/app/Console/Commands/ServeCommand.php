<?php

namespace App\Console\Commands;

use App\Support\Serving\PreparedFiles;
use Illuminate\Foundation\Console\ServeCommand as LaravelServeCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Process\Process;

use function Illuminate\Support\php_binary;

/**
 * `php artisan serve`, made quick enough to work with.
 *
 * PHP's own server compiles the framework and the application again for every
 * request, opens a new connection to the database, and answers one request at
 * a time: a page that asks for five things waits for them one after another.
 * Here
 *
 * - the compiled code stays in memory (OPcache), and on the disk for the next
 *   start;
 * - each server keeps its connection to the database;
 * - the settings and the routes are made ready beside it (PreparedFiles);
 * - several servers answer at once: the one asked for, and helpers on this
 *   machine alone, on the ports from 10,001 above it. The interface's
 *   development server shares its requests out among those it finds
 *   (`apiServers.js` there).
 *
 * A file saved is noticed within two seconds, so nothing has to be restarted
 * while working on the code.
 */
#[AsCommand(name: 'serve')]
class ServeCommand extends LaravelServeCommand
{
    /** How far above the server's own port its helpers' begin. */
    public const HELPERS_FROM = 10_001;

    /** A helper that will not start (its port is taken) is left after so many tries. */
    private const TRIES = 3;

    protected $signature = 'serve
                    {--host= : The host address to serve the application on}
                    {--port= : The port to serve the application on}
                    {--tries=10 : The max number of ports to attempt to serve from}
                    {--servers=4 : How many requests may be answered at once}
                    {--no-reload : Do not reload the development server on .env file changes}';

    /** @var array<int, Process> by their place */
    private array $helpers = [];

    /** @var array<int, int> how often each was started */
    private array $started = [];

    private ?PreparedFiles $prepared = null;

    /** @var array{at: int, left: list<string>, process: Process}|null the making under way */
    private ?array $making = null;

    private int $givenUpAt = 0;

    public function handle()
    {
        $environment = base_path($this->option('env') ? '.env.'.$this->option('env') : '.env');
        $changedAt = fn (): int => $this->option('no-reload') || ! is_file($environment) ? 0 : (int) filemtime($environment);
        $this->prepared = new PreparedFiles(base_path());
        @mkdir(base_path(PreparedFiles::FOLDER.'/opcache'), recursive: true);
        if (! $this->prepared->stand()) {
            $this->prepared->drop();
        }

        $since = $changedAt();
        $server = $this->start($this->host(), $this->port(), $this->handleProcessOutput());
        $startedAt = microtime(true);

        while ($server->isRunning()) {
            usleep(500_000);
            clearstatcache();
            if ($changedAt() !== $since) {
                $since = $changedAt();
                $this->newLine();
                $this->components->info('Environment modified. Restarting server...');
                $this->stopHelpers();
                $server->stop(5);
                $this->serverRunningHasBeenDisplayed = false;
                $server = $this->start($this->host(), $this->port(), $this->handleProcessOutput());
                $startedAt = microtime(true);
            }
            // The server asked for first: without its port there is nothing to help.
            if (microtime(true) - $startedAt > 1) {
                $this->keepHelpers();
                $this->keepPrepared();
            }
        }
        $this->stopHelpers();

        $status = $server->getExitCode();
        if ($status && $this->canTryAnotherPort()) {
            $this->portOffset += 1;

            return $this->handle();
        }

        return $status;
    }

    private function start(string $host, int|string $port, callable $output): Process
    {
        $process = new Process(
            [php_binary(), ...$this->settings(), '-S', "{$host}:{$port}", base_path('server.php')],
            public_path(),
            $this->environment(),
            timeout: null,
        );
        $this->trap(fn () => [SIGTERM, SIGINT, SIGHUP, SIGQUIT], function (int $signal) use ($process) {
            $process->stop(10, $signal);
            $this->stopHelpers();
            exit;
        });
        $process->start($output);

        return $process;
    }

    /* ---- The helpers --------------------------------------------------------------------------- */

    private function keepHelpers(): void
    {
        for ($place = 0; $place < (int) $this->option('servers') - 1; $place++) {
            if (($this->helpers[$place] ?? null)?->isRunning() || ($this->started[$place] ?? 0) >= self::TRIES) {
                continue;
            }
            $this->started[$place] = ($this->started[$place] ?? 0) + 1;
            $this->helpers[$place] = $this->start('127.0.0.1', (int) $this->port() + self::HELPERS_FROM + $place, $this->onlyErrors());
        }
    }

    private function stopHelpers(): void
    {
        foreach ($this->helpers as $helper) {
            $helper->stop(2);
        }
        $this->helpers = [];
        $this->started = [];
    }

    /** The requests are shown as the first server's are answered; from a helper, only what went wrong. */
    private function onlyErrors(): callable
    {
        return function (string $type, string $text) {
            foreach (explode("\n", $text) as $line) {
                if (preg_match('/PHP (?:Fatal|Parse|Warning|Notice|Deprecated)/', $line)) {
                    $this->output->writeln('  <fg=gray>'.trim($line).'</>');
                }
            }
        };
    }

    /* ---- The settings and the routes, made ready ------------------------------------------------- */

    /** Makes them again once something they come from has changed, one step at a time beside the servers. */
    private function keepPrepared(): void
    {
        if ($this->making !== null) {
            $this->follow();

            return;
        }
        if ($this->prepared->stand()) {
            return;
        }
        $this->prepared->drop();
        // One that could not be made is tried again when a source changes, not all the time.
        if ($this->prepared->sourcesChangedAt() > $this->givenUpAt) {
            $this->makeNext(time(), array_keys(PreparedFiles::FILES));
        }
    }

    /** @param  list<string>  $left */
    private function makeNext(int $at, array $left): void
    {
        $name = array_shift($left);
        $process = new Process(
            [php_binary(), ...$this->settings(), 'artisan', $name === 'config' ? 'config:cache' : 'route:cache'],
            base_path(),
            $this->prepared->paths($at) + $this->environment(),
            timeout: 120,
        );
        $process->start();
        $this->making = compact('at', 'left', 'process');
    }

    private function follow(): void
    {
        ['at' => $at, 'left' => $left, 'process' => $process] = $this->making;
        if ($process->isRunning()) {
            return;
        }
        $this->making = null;
        if (! $process->isSuccessful()) {
            // Requests read the files themselves, as ever: a settings file being written, say.
            $this->givenUpAt = $at;
        } elseif ($left !== []) {
            $this->makeNext($at, $left);
        } else {
            $this->prepared->made($at);
        }
    }

    /* ---- What a server starts with ------------------------------------------------------------- */

    /**
     * Nothing of `.env`, which each request reads for itself.
     *
     * @return array<string, string|false>
     */
    private function environment(): array
    {
        $kept = [];
        foreach ($_ENV as $key => $value) {
            $kept[$key] = $this->option('no-reload') || $this->shouldPassThroughEnvironmentVariable($key) ? $value : false;
        }

        // The connection is kept between requests, unless `.env` says otherwise.
        return ['DB_PERSISTENT' => (string) ($_ENV['DB_PERSISTENT'] ?? 'true')] + $kept;
    }

    /** @return list<string> */
    private function settings(): array
    {
        $load = [];
        if (! extension_loaded('Zend OPcache')) {
            // On Windows the extensions' folder is often named relative to PHP's own.
            $library = PHP_OS_FAMILY === 'Windows' ? 'php_opcache.dll' : 'opcache.so';
            $folder = (string) ini_get('extension_dir');
            if (! is_file("{$folder}/{$library}") && ! is_file(dirname(PHP_BINARY)."/{$folder}/{$library}")) {
                return [];
            }
            $load = ['-d', 'zend_extension=opcache'];
        }

        $settings = [
            'opcache.enable=1',
            'opcache.enable_cli=1',
            // One memory for this server and its helpers, apart from any other PHP on the machine.
            'opcache.cache_id=optitime-'.$this->port(),
            'opcache.file_cache='.base_path(PreparedFiles::FOLDER.'/opcache'),
            'opcache.memory_consumption=192',
            'opcache.interned_strings_buffer=32',
            'opcache.max_accelerated_files=20000',
            'opcache.validate_timestamps=1',
            'opcache.revalidate_freq=2',
            'realpath_cache_size=16M',
            'realpath_cache_ttl=600',
        ];
        foreach ($settings as $setting) {
            array_push($load, '-d', $setting);
        }

        return $load;
    }
}
