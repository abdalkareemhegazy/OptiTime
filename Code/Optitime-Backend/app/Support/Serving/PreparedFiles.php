<?php

namespace App\Support\Serving;

/**
 * The settings and the routes worked out beforehand, for `php artisan serve`.
 *
 * Laravel reads `.env`, the settings files and every route again at every
 * request, a quarter of what a small one costs. `php artisan
 * optimize` spares that on a live server, which then knows nothing of an edit
 * until it is run again. Here the command keeps them made (ServeCommand): it
 * looks twice a second whether anything they come from has changed, takes them
 * away when it has, so the requests read the files themselves, and makes them
 * again.
 *
 * Nothing of the framework is used: `server.php` asks before any of it is loaded.
 */
final class PreparedFiles
{
    public const FOLDER = 'storage/framework/serve';

    /** Made from these: files, and folders with the files directly in them. */
    private const SOURCES = ['.env', 'composer.lock', 'bootstrap/app.php', 'app/Http/Kernel.php', 'app/Providers', 'config', 'routes'];

    /** The framework's name for each file it may read instead of its sources. */
    public const FILES = ['config' => 'APP_CONFIG_CACHE', 'routes' => 'APP_ROUTES_CACHE'];

    public function __construct(private readonly string $base) {}

    /** Points the framework at the prepared files, when there are any. */
    public function use(): void
    {
        $madeAt = $this->madeAt();
        foreach ($madeAt === null ? [] : $this->paths($madeAt) as $variable => $path) {
            $_SERVER[$variable] = $_ENV[$variable] = $path;
        }
    }

    /** Whether they were made after everything they were made from last changed. */
    public function stand(): bool
    {
        $madeAt = $this->madeAt();

        return $madeAt !== null && $madeAt > $this->sourcesChangedAt();
    }

    /**
     * The files of one making, each under the framework's name for it. A making
     * has files of its own, so none is ever rewritten while it is being read.
     *
     * @return array<string, string> relative to the application
     */
    public function paths(int $at): array
    {
        $paths = [];
        foreach (self::FILES as $name => $variable) {
            $paths[$variable] = self::FOLDER."/{$name}-{$at}.php";
        }

        return $paths;
    }

    /** From here on these are the ones to use; the ones before them go. */
    public function made(int $at): void
    {
        $mark = $this->mark();
        file_put_contents("{$mark}.next", (string) $at);
        rename("{$mark}.next", $mark);
        $kept = array_map(fn (string $path) => "{$this->base}/{$path}", $this->paths($at));
        foreach (array_diff(glob($this->base.'/'.self::FOLDER.'/*.php') ?: [], $kept) as $old) {
            @unlink($old);
        }
    }

    /** No request uses them from here on. */
    public function drop(): void
    {
        @unlink($this->mark());
    }

    private function madeAt(): ?int
    {
        $at = @file_get_contents($this->mark());

        return $at === false || $at === '' ? null : (int) $at;
    }

    private function mark(): string
    {
        return $this->base.'/'.self::FOLDER.'/made';
    }

    /** When anything they are made from was last changed. */
    public function sourcesChangedAt(): int
    {
        $latest = 0;
        foreach (self::SOURCES as $source) {
            $path = "{$this->base}/{$source}";
            // A folder's own time moves when a file is added to it or taken away.
            $latest = max($latest, (int) @filemtime($path));
            if (is_dir($path)) {
                foreach (glob("{$path}/*.php") ?: [] as $file) {
                    $latest = max($latest, (int) @filemtime($file));
                }
            }
        }

        return $latest;
    }
}
