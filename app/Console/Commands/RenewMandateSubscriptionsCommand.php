<?php

namespace App\Console\Commands;

use App\Enums\BillingMethod;
use App\Enums\SubscriptionStatus;
use App\Models\Scopes\OrganizationScope;
use App\Models\Subscription;
use App\Services\PayMongo\PayMongoClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class RenewMandateSubscriptionsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'subscriptions:renew-mandates';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Charge expiring BPI Auto-Debit SaaS subscriptions using stored PayMongo mandates.';

    /**
     * Execute the console command.
     */
    public function handle(PayMongoClient $client): int
    {
        $expiringSubscriptions = Subscription::withoutGlobalScope(OrganizationScope::class)
            ->where('payment_method', BillingMethod::BpiAutoDebit->value)
            ->where('status', SubscriptionStatus::Active->value)
            ->whereNotNull('paymongo_mandate_id')
            ->whereNotNull('current_period_ends_at')
            ->where('current_period_ends_at', '<=', now()->addDay())
            ->get();

        $processedCount = 0;

        foreach ($expiringSubscriptions as $subscription) {
            $periodKey = $subscription->current_period_ends_at?->format('Ymd') ?? now()->format('Ymd');
            $idempotencyKey = "gawatrack-renew-{$subscription->id}-{$periodKey}";

            try {
                $client->chargeRecurringMandate(
                    $subscription,
                    $subscription->plan_tier,
                    $idempotencyKey,
                );
                $processedCount++;
            } catch (Throwable $e) {
                Log::error('Failed to charge recurring BPI mandate for subscription.', [
                    'subscription_id' => $subscription->id,
                    'organization_id' => $subscription->organization_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Processed {$processedCount} expiring BPI Auto-Debit subscription(s).");

        return self::SUCCESS;
    }
}
