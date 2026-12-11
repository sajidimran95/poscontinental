<?php

namespace App\Providers;

use App\Models\DeliveryRoute;
use App\Policies\DeliveryRoutePolicy;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

use function Livewire\after;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $helpers = app_path('Support/helpers.php');
        if (is_file($helpers)) {
            require_once $helpers;
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(DeliveryRoute::class, DeliveryRoutePolicy::class);

        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Auth\Events\Authenticated::class,
            function ($event): void {
                // Only load role for User models, not Customer models
                if ($event->user instanceof \App\Models\User) {
                    $event->user->loadMissing('role');
                }
            }
        );

        \Illuminate\Support\Facades\View::composer('store.*', function ($view): void {
            $attrs = request()->attributes;
            if (! $attrs->has('store.view_shared')) {
                $companyId = \App\Support\Store\StoreContext::companyId();
                $attrs->set('store.view_shared', [
                    'shop' => \App\Support\Store\StoreContext::shopInfo(),
                    'nav_categories' => $companyId ? \App\Support\Store\StoreCatalog::headerCategories($companyId) : collect(),
                    'nav_brands' => $companyId ? \App\Support\Store\StoreCatalog::brands($companyId)->sortByDesc('products_count')->take(20)->values() : collect(),
                    'cart_totals' => ['count' => $companyId ? app(\App\Support\Store\StoreCart::class)->badgeCount() : 0],
                    // Customer group login: "Ordering for" store switcher in the header.
                    'store_group' => $companyId ? \App\Support\Store\StoreGroupSession::viewData() : null,
                ]);
            }
            $view->with($attrs->get('store.view_shared'));
        });

        $this->registerSalesAppNotifications();

        Blade::directive('userTime', function ($expression) {
            return "<?php echo user_time($expression); ?>";
        });

        // Livewire 3 puts StreamedResponse/BinaryFileResponse into effects.returns,
        // which cannot be JSON-encoded ("Type is not supported"). Fixed in Livewire 4
        // (livewire/livewire#10327); neutralize those returns after the download effect is stored.
        after('call', function () {
            return function ($return) {
                if ($return instanceof StreamedResponse || $return instanceof BinaryFileResponse) {
                    return false;
                }
            };
        });
    }

    /**
     * Sales App push / in-app notifications:
     *  - new Team Chat message → other channel members
     *  - sales order invoiced / status changed by someone else → the order's sales rep
     * Failures never block the original save.
     */
    protected function registerSalesAppNotifications(): void
    {
        $push = fn () => app(\App\Services\SalesAppPushService::class);
        $later = function (callable $fn): void {
            \Illuminate\Support\Facades\DB::afterCommit(function () use ($fn) {
                try {
                    $fn();
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('SalesApp notify: '.$e->getMessage());
                }
            });
        };

        \App\Models\ChatMessage::created(function (\App\Models\ChatMessage $message) use ($push, $later): void {
            $later(function () use ($message, $push) {
                $channel = \App\Models\ChatChannel::query()->find($message->channel_id);
                if (! $channel) {
                    return;
                }
                $recipients = \App\Models\ChatChannelMember::query()
                    ->where('channel_id', $channel->id)
                    ->where('user_id', '!=', $message->sender_id)
                    ->pluck('user_id')
                    ->all();
                if ($recipients === []) {
                    return;
                }
                $sender = (string) (\App\Models\User::query()->whereKey($message->sender_id)->value('name') ?: 'Someone');
                $body = trim(preg_replace('/\s+/', ' ', (string) $message->body) ?? '');
                $title = $channel->isDm() ? $sender : '#'.$channel->name.' · '.$sender;
                $push()->notify(
                    (int) $channel->company_id,
                    $recipients,
                    \App\Services\SalesAppPushService::TYPE_CHAT,
                    $title,
                    $body !== '' ? \Illuminate\Support\Str::limit($body, 140) : '📎 Attachment',
                    ['screen' => 'chat', 'channel_id' => (int) $channel->id],
                    $channel->isDm()
                );
            });
        });

        \App\Models\Invoice::created(function (\App\Models\Invoice $invoice) use ($push, $later): void {
            if (! $invoice->sales_order_id) {
                return;
            }
            $later(function () use ($invoice, $push) {
                $order = \App\Models\SalesOrder::query()->find($invoice->sales_order_id);
                if (! $order || ! $order->sales_rep_id || (int) $order->sales_rep_id === (int) auth()->id()) {
                    return;
                }
                $push()->notify(
                    (int) $order->company_id,
                    (int) $order->sales_rep_id,
                    \App\Services\SalesAppPushService::TYPE_ORDER,
                    'Order '.$order->order_number.' invoiced',
                    'Invoice '.$invoice->invoice_number.' was created for your order.',
                    ['screen' => 'order', 'order_id' => (int) $order->id],
                    true
                );
            });
        });

        \App\Models\SalesOrder::updated(function (\App\Models\SalesOrder $order) use ($push, $later): void {
            if (! $order->wasChanged('status') || ! $order->sales_rep_id || (int) $order->sales_rep_id === (int) auth()->id()) {
                return;
            }
            $status = (string) $order->status;
            if ($status === 'Invoiced') {
                return; // covered by the Invoice hook
            }
            $later(fn () => $push()->notify(
                (int) $order->company_id,
                (int) $order->sales_rep_id,
                \App\Services\SalesAppPushService::TYPE_ORDER,
                'Order '.$order->order_number.' updated',
                'Status changed to '.$status.'.',
                ['screen' => 'order', 'order_id' => (int) $order->id],
                in_array($status, ['Cancelled', 'Void'], true)
            ));
        });
    }
}
