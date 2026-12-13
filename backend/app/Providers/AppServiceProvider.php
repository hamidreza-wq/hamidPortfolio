<?php

namespace App\Providers;

use App\Http\Controllers\Admin\MailboxController;
use App\Models\User;
use App\Services\DestructiveDatabaseGuard;
use App\Services\Mailbox\MailboxClient;
use App\Services\Mailbox\WebklexMailboxClient;
use App\Services\MenuBuilder;
use App\Support\Roles;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(MailboxClient::class, fn () => new WebklexMailboxClient((array) config('mailbox.imap')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The standalone public pages share the homepage's footer menu.
        View::composer('portfolio.partials.site-footer', fn ($view) => $view->with('footerMenu', app(MenuBuilder::class)->links('footer')));

        // Every ->links() renders the studio's own pager. Laravel's default is
        // the Tailwind view, whose utilities the admin does not load, so its
        // chevron SVGs grew to fill the page (seen on Security, 0.6.3).
        Paginator::defaultView('admin.partials.pagination');
        Paginator::defaultSimpleView('admin.partials.pagination-simple');

        Event::listen(CommandStarting::class, [DestructiveDatabaseGuard::class, 'handle']);

        // Admin passwords: at least 12 characters; in production also refused
        // when they appear in a known breach (Have I Been Pwned range API, which
        // only ever receives the first five characters of the SHA-1 hash).
        Password::defaults(fn () => $this->app->isProduction() ? Password::min(12)->uncompromised() : Password::min(12));

        // Site-wide caps on the public forms, on top of the per-IP route
        // throttles, so spam spread across many addresses is still bounded.
        RateLimiter::for('contact-global', fn () => Limit::perHour((int) config('portfolio.contact_global_per_hour', 30))->by('contact-global'));
        RateLimiter::for('testimonial-global', fn () => Limit::perHour((int) config('portfolio.testimonial_global_per_hour', 20))->by('testimonial-global'));

        // One gate per role permission, for @can('content') and friends in views.
        foreach (array_keys(Roles::PERMISSIONS) as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }

        // Named, so search-as-you-type keeps its own counter instead of sharing
        // the per-user counter that plain throttle:N,M routes use.
        RateLimiter::for('admin-search', fn (Request $request) => Limit::perMinute(120)->by('admin-search:'.$request->user()?->id));
        // The Mailbox has its own counters, so reading mail never uses up the
        // shared per-user counter that guards deploys, backups and 2FA.
        $limitReached = fn (Request $request, string $message) => fn () => app(MailboxController::class)->refill($request, ['mailbox' => [$message]], 429, lookup: false);
        RateLimiter::for('mailbox-send', fn (Request $request) => [
            Limit::perHour((int) config('mailbox.sends_per_hour', 30))->by('mailbox-send-hour:'.$request->user()?->id)
                ->response($limitReached($request, 'You have sent the most emails allowed in an hour. Try again later.')),
            Limit::perDay((int) config('mailbox.sends_per_day', 100))->by('mailbox-send-day:'.$request->user()?->id)
                ->response($limitReached($request, 'You have sent the most emails allowed in a day. Try again tomorrow.')),
        ]);
        RateLimiter::for('mailbox-read', fn (Request $request) => Limit::perMinute(90)->by('mailbox-read:'.$request->user()?->id));
        RateLimiter::for('mailbox-poll', fn (Request $request) => Limit::perMinute(20)->by('mailbox-poll:'.$request->user()?->id));
        RateLimiter::for('mailbox-change', fn (Request $request) => Limit::perMinute(30)->by('mailbox-change:'.$request->user()?->id));
    }
}
