<?php

namespace App\Console\Commands;

use Illuminate\Foundation\Console\OptimizeCommand;

/**
 * Laravel's "optimize", faster on the desktop app.
 *
 * NativePHP runs "optimize" on every start of the desktop app, before the window opens, because the
 * config cache has to pick up that start's API port and secret. Only the config needs that: the routes,
 * events and compiled views stay valid until the app is updated, and deleting and re-compiling every
 * view on each start is what made the app slow to open. So on the desktop app a start only refreshes
 * the config cache, and the full optimize runs again only when the installed app changed (update,
 * re-install or moved folder). Everywhere else this is exactly Laravel's optimize.
 */
class DesktopOptimizeCommand extends OptimizeCommand
{
    public function handle()
    {
        if (! $this->isDesktopApp()) {
            return parent::handle();
        }

        $stampFile = storage_path('framework/desktop-optimize.stamp');
        $stamp = $this->buildStamp();
        $alreadyCached = is_file($stampFile)
            && trim((string) @file_get_contents($stampFile)) === $stamp
            && $this->laravel->routesAreCached()
            && $this->laravel->eventsAreCached();

        if (! $alreadyCached) {
            parent::handle();

            if ($this->laravel->routesAreCached() && $this->laravel->eventsAreCached()) {
                @file_put_contents($stampFile, $stamp);
            }

            return self::SUCCESS;
        }

        $this->components->info('Caching configuration (routes, events and views are already cached for this app version).');
        $this->components->task('config', fn () => $this->callSilently('config:cache') === 0);
        $this->newLine();

        return self::SUCCESS;
    }

    /** The installed desktop app (started by NativePHP), not a developer checkout or the server. */
    private function isDesktopApp(): bool
    {
        // a real environment variable set by NativePHP: readable even while the config is cached
        return filter_var(env('NATIVEPHP_RUNNING', false), FILTER_VALIDATE_BOOL)
            && $this->laravel->environment('production');
    }

    /** Changes with every installed build: a new version, a rebuild, a re-install or a moved app folder. */
    private function buildStamp(): string
    {
        $parts = [base_path(), PHP_VERSION];
        foreach (['.env', 'composer.lock', 'routes/web.php', 'config/app.php'] as $file) {
            $parts[] = $file.':'.(@filemtime(base_path($file)) ?: 0);
        }

        return sha1(implode('|', $parts));
    }
}
