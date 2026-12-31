<?php

namespace App\Providers;

use App\Contracts\Verification\EWayBillOcrInterface;
use App\Contracts\Verification\EWayBillRegistryInterface;
use App\Contracts\Verification\GstRegistryInterface;
use App\Contracts\Verification\InvoiceOcrInterface;
use App\Contracts\Verification\LedgerOcrInterface;
use App\Contracts\Verification\VahanRegistryInterface;
use App\Integrations\Aws\AwsKms;
use App\Integrations\Aws\AwsS3Storage;
use App\Integrations\Aws\AwsSecretsManager;
use App\Integrations\Aws\AwsSesNotification;
use App\Integrations\Ocr\ConfiguredEWayBillOcr;
use App\Integrations\Ocr\ConfiguredInvoiceOcr;
use App\Integrations\Ocr\ConfiguredLedgerOcr;
use App\Integrations\Registry\ConfiguredEWayBillRegistry;
use App\Integrations\Registry\ConfiguredGstRegistry;
use App\Integrations\Registry\ConfiguredVahanRegistry;
use App\Models\Customer;
use App\Models\User;
use App\Policies\CustomerPolicy;
use Aws\Kms\KmsClient;
use Aws\S3\S3Client;
use Aws\SecretsManager\SecretsManagerClient;
use Aws\Ses\SesClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $region = (string) config('aws.region', env('AWS_DEFAULT_REGION', 'us-east-1'));

        $this->app->singleton(AwsS3Storage::class, fn () => new AwsS3Storage(new S3Client([
            'region' => $region,
            'version' => 'latest',
        ])));
        $this->app->singleton(AwsSecretsManager::class, fn () => new AwsSecretsManager(new SecretsManagerClient([
            'region' => $region,
            'version' => 'latest',
        ])));
        $this->app->singleton(AwsKms::class, fn () => new AwsKms(new KmsClient([
            'region' => $region,
            'version' => 'latest',
        ])));
        $this->app->singleton(AwsSesNotification::class, fn () => new AwsSesNotification(new SesClient([
            'region' => $region,
            'version' => 'latest',
        ])));
        $this->app->singleton(InvoiceOcrInterface::class, fn () => new ConfiguredInvoiceOcr);
        $this->app->singleton(LedgerOcrInterface::class, fn () => new ConfiguredLedgerOcr);
        $this->app->singleton(EWayBillOcrInterface::class, fn () => new ConfiguredEWayBillOcr);
        $this->app->singleton(GstRegistryInterface::class, fn () => new ConfiguredGstRegistry);
        $this->app->singleton(VahanRegistryInterface::class, fn () => new ConfiguredVahanRegistry);
        $this->app->singleton(EWayBillRegistryInterface::class, fn () => new ConfiguredEWayBillRegistry);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(! app()->isProduction());

        Gate::before(function (User $user, string $ability) {
            if ($user->hasRole('ADMIN')) {
                return true;
            }

            return null;
        });

        Gate::define('manage-customers', fn (User $user) => $user->hasPermission('ledger.manage') || $user->hasPermission('invoice.submit') || $user->hasRole('ADMIN'));
        Gate::define('view-customers', fn (User $user) => $user->hasPermission('ledger.view') || $user->hasPermission('invoice.view') || $user->hasRole('ADMIN'));

        Gate::define('view-dashboard', fn (User $user) => $user->hasPermission('dashboard.view') || $user->hasRole('ADMIN'));
        Gate::define('view-invoices', fn (User $user) => $user->hasPermission('invoice.view') || $user->hasRole('ADMIN'));
        Gate::define('withdraw-invoices', fn (User $user) => $user->hasPermission('invoice.submit') || $user->hasRole('ADMIN'));
        Gate::define('view-ledgers', fn (User $user) => $user->hasPermission('ledger.view') || $user->hasRole('ADMIN'));
        Gate::define('manage-ledgers', fn (User $user) => $user->hasPermission('ledger.manage') || $user->hasRole('ADMIN'));
        Gate::define('view-manual-verification', fn (User $user) => $user->hasPermission('verification.view') || $user->hasRole('ADMIN'));
        Gate::define('verify-manual-invoices', fn (User $user) => $user->hasPermission('verification.verify') || $user->hasPermission('invoice.verify') || $user->hasRole('ADMIN'));
        Gate::define('approve-manual-invoices', fn (User $user) => $user->hasPermission('verification.approve') || $user->hasPermission('invoice.approve') || $user->hasRole('ADMIN'));
        Gate::define('manage-platform-settings', fn (User $user) => $user->hasPermission('settings.manage') || $user->hasPermission('platform.admin') || $user->hasRole('ADMIN'));
        Gate::define('manage-users', fn (User $user) => $user->hasPermission('user.manage') || $user->hasPermission('platform.admin') || $user->hasRole('ADMIN'));
        Gate::define('manage-rules', fn (User $user) => $user->hasPermission('rule.manage') || $user->hasPermission('platform.admin') || $user->hasRole('ADMIN'));
        Gate::define('manage-integrations', fn (User $user) => $user->hasPermission('integration.manage') || $user->hasPermission('platform.admin') || $user->hasRole('ADMIN'));
        Gate::define('view-audit', fn (User $user) => $user->hasPermission('audit.view') || $user->hasPermission('platform.admin') || $user->hasRole('ADMIN'));

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('otp', fn (Request $request) => Limit::perMinute(10)->by((string) ($request->session()->get('otp_user_id') ?: $request->ip())));
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(3)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('api-lms', fn (Request $request) => Limit::perMinute((int) env('LMS_API_RATE_LIMIT', 60))->by((string) $request->attributes->get('tenant_id').'|'.$request->ip()));
        RateLimiter::for('ewaybill-lookup', fn (Request $request) => Limit::perMinute(10)->by((string) ($request->user()?->tenant_id ?? $request->ip()).'|'.$request->ip()));

        Gate::policy(Customer::class, CustomerPolicy::class);
    }
}
