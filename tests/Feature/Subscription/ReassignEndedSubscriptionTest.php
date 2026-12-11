<?php

namespace Tests\Feature\Subscription;

use Coderstm\Contracts\SubscriptionStatus;
use Coderstm\Models\Subscription;
use Coderstm\Models\Subscription\Plan;
use Coderstm\Models\User;
use Coderstm\Services\Admin\SubscriptionService;
use Coderstm\Services\PaymentProvider;
use Database\Seeders\NotificationSeeder;
use Tests\Feature\FeatureTestCase;

/**
 * Assigning a plan to a subscription that was cancelled immediately must
 * produce a valid subscription instead of reviving the ended record.
 */
class ReassignEndedSubscriptionTest extends FeatureTestCase
{
    protected $user;

    protected Plan $plan;

    protected $paymentMethod;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(NotificationSeeder::class);

        $this->user = User::factory()->create();

        $this->plan = Plan::factory()->create([
            'label' => 'Monthly',
            'interval' => 'month',
            'interval_count' => 1,
            'price' => 10.00,
            'trial_days' => 0,
        ]);

        $this->paymentMethod = PaymentProvider::create([
            'provider' => PaymentProvider::MANUAL,
            'name' => 'Manual Payment',
            'enabled' => true,
        ]);
    }

    protected function createImmediatelyCancelledSubscription(): Subscription
    {
        $subscription = Subscription::factory()->create([
            'user_id' => $this->user->id,
            'plan_id' => $this->plan->id,
            'status' => SubscriptionStatus::ACTIVE,
            'starts_at' => now()->subDays(10),
            'expires_at' => now()->addDays(20),
        ]);

        $subscription->cancelNow();
        $this->travel(1)->minute();

        return $subscription->fresh();
    }

    public function test_assigning_same_plan_to_ended_subscription_creates_valid_subscription(): void
    {
        $ended = $this->createImmediatelyCancelledSubscription();
        $this->assertTrue($ended->ended());

        $assigned = app(SubscriptionService::class)->createOrUpdate($this->user, [
            'plan' => $this->plan->id,
            'mark_as_paid' => true,
            'payment_method' => $this->paymentMethod->id,
            'generate_invoice' => true,
        ], $ended);

        $this->assertNotEquals($ended->id, $assigned->id);
        $this->assertNull($assigned->cancels_at);
        $this->assertFalse($assigned->ended());
        $this->assertTrue($assigned->valid());
        $this->assertEquals(SubscriptionStatus::ACTIVE, $assigned->status);
        $this->assertEquals($this->plan->id, $assigned->plan_id);
        $this->assertEquals($ended->type, $assigned->type);
        $this->assertTrue($assigned->expires_at->isFuture());
        $this->assertEquals($assigned->id, $this->user->fresh()->subscription()->id);
    }

    public function test_ended_subscription_keeps_its_cancellation_history(): void
    {
        $ended = $this->createImmediatelyCancelledSubscription();

        app(SubscriptionService::class)->createOrUpdate($this->user, [
            'plan' => $this->plan->id,
            'generate_invoice' => true,
        ], $ended);

        $ended->refresh();
        $this->assertEquals(SubscriptionStatus::CANCELED, $ended->status);
        $this->assertNotNull($ended->cancels_at);
    }

    public function test_assigning_plan_without_payment_leaves_new_subscription_pending(): void
    {
        $ended = $this->createImmediatelyCancelledSubscription();

        $assigned = app(SubscriptionService::class)->createOrUpdate($this->user, [
            'plan' => $this->plan->id,
            'generate_invoice' => true,
        ], $ended);

        $this->assertNotEquals($ended->id, $assigned->id);
        $this->assertFalse($assigned->canceled());
        $this->assertTrue($assigned->hasIncompletePayment());
        $this->assertNotNull($assigned->latestInvoice);
    }
}
