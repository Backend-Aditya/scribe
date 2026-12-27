<?php

namespace App\Providers;

use App\Ai\Offline\OfflineProvider;
use App\Auth\AccessToken;
use App\Auth\ClientMetadataResolver;
use App\Auth\Principal;
use App\Enums\Scope;
use App\Jobs\Ingestion\IngestionJob;
use App\Jobs\Ingestion\ReplayIngestion;
use App\Jobs\RunAgent;
use App\Jobs\SendWebhook;
use App\Listeners\TrackModelCalls;
use App\Models\OAuthClient;
use App\Services\Evaluation\Judge;
use App\Services\Evaluation\LexicalJudge;
use App\Services\Evaluation\ModelJudge;
use App\Services\Ingestion\MarkdownChunker;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Ai\Ai;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Holds the start time of calls in progress, so the start and end events must reach the same instance.
        $this->app->scoped(TrackModelCalls::class);

        $this->app->bind(MarkdownChunker::class, fn (): MarkdownChunker => new MarkdownChunker(
            config()->integer('scribe.ingestion.chunk_tokens'),
            config()->integer('scribe.ingestion.overlap_tokens'),
        ));

        $this->app->bind(Judge::class, config('scribe.offline_models') ? LexicalJudge::class : ModelJudge::class);

        $this->app->bind(Principal::class, fn (): Principal => request()->attributes->get(Principal::class)
            ?? throw new LogicException('No client is authenticated on this request.'));

        // Nothing here uses the device flow, and every open grant is one more way in.
        // Set here because Passport reads it while booting.
        Passport::$deviceCodeGrantEnabled = false;
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureModels();
        $this->configureOAuth();
        $this->configureQueues();
        $this->configureRateLimits();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    protected function configureModels(): void
    {
        Ai::extend('offline', fn ($app, array $config): OfflineProvider => new OfflineProvider($config, $app->make(Dispatcher::class)));

        Event::subscribe(TrackModelCalls::class);
    }

    protected function configureOAuth(): void
    {
        Passport::useClientModel(OAuthClient::class);
        Passport::useAccessTokenEntity(AccessToken::class);
        Passport::tokensCan(Scope::descriptions());
        Passport::tokensExpireIn(CarbonInterval::hour());
        Passport::refreshTokensExpireIn(CarbonInterval::days(30));
        Passport::authorizationView('mcp.authorize');
        Passport::resolveClientsUsing(fn (string $id, ?Client $stored): ?Client => app(ClientMetadataResolver::class)($id, $stored));
    }

    protected function configureQueues(): void
    {
        Queue::route([
            IngestionJob::class => 'ingestion',
            ReplayIngestion::class => 'dead-letter',
            RunAgent::class => 'agents',
            SendWebhook::class => 'webhooks',
        ]);
    }

    protected function configureRateLimits(): void
    {
        RateLimiter::for('tenant', fn (): Limit => Limit::perMinute(config()->integer('scribe.rate_limit_per_minute'))->by('tenant:'.CurrentTenant::id()));
        RateLimiter::for('registration', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));
    }
}
