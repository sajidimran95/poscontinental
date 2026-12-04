<?php

namespace App\Providers;

use App\Sync\Desktop\DesktopDatabase;
use App\Sync\SyncNode;
use App\Sync\SyncSchema;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the offline desktop sync (config/sync.php) into the app.
 */
class SyncServiceProvider extends ServiceProvider
{
    public function register()
    {
        // Every MySQL connection creates IDs on this node's lane (see SyncNode::connectionInitSql).
        // Set here, before any connection is opened, and re-run by PDO on every reconnect.
        $init = SyncNode::connectionInitSql();
        if (! empty($init)) {
            $options = config('database.connections.mysql.options', []);
            $options[\PDO::MYSQL_ATTR_INIT_COMMAND] = $init;
            config(['database.connections.mysql.options' => $options]);
        }
    }

    public function boot()
    {
        // synced rows must arrive exactly as sent: '' is not NULL and spaces matter
        $isSyncApi = fn ($request) => $request->is('api/sync/*');
        TrimStrings::skipWhen($isSyncApi);
        ConvertEmptyStringsToNull::skipWhen($isSyncApi);

        if (SyncNode::mode() === 'off') {
            return;
        }

        // NativePHP switches the app to its own SQLite file; this app needs MySQL.
        if (config('nativephp-internal.running')) {
            config([
                'database.default' => 'mysql',
                'queue.default' => 'sync',
                'queue.failed.database' => 'mysql',
                'queue.batching.database' => 'mysql',
                'queue.connections.database.connection' => 'mysql',
            ]);
        }

        // New tables / columns from migrations need fresh triggers.
        Event::listen(MigrationsEnded::class, function () {
            try {
                SyncSchema::installTriggers();
            } catch (\Throwable $e) {
                report($e);
            }
        });

        // Desktop app: NativePHP runs "migrate" before the window opens, before DesktopRuntime starts the
        // bundled MySQL, so that migrate failed on every start and was tried again on the next one.
        // On a PC that is set up, start MySQL first (a new PC gets its tables in the setup screen).
        if (SyncNode::isClient() && config('nativephp-internal.running') && $this->app->runningInConsole()) {
            Event::listen(CommandStarting::class, function (CommandStarting $event) {
                if ($event->command !== 'migrate' || ! SyncNode::isConfigured() || DesktopDatabase::isRunning()) {
                    return;
                }
                try {
                    DesktopDatabase::start();
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            if (SyncNode::isClient()) {
                // every 15s: an order made on one PC reaches the server and the other PCs in about 20-30s
                $schedule->command('sync:run')->everyFifteenSeconds()->withoutOverlapping(30)->runInBackground();
            }
            if (SyncNode::isServer()) {
                $schedule->command('sync:prune')->dailyAt('03:30');
            }
        });
    }
}
