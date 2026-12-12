<?php

namespace Tests\Feature;

use App\Enums\CraftsmanTrade;
use App\Enums\NotificationType;
use App\Filament\Resources\ProjectResource;
use App\Models\ClientPayment;
use App\Models\Craftsman;
use App\Models\CraftsmanAssignment;
use App\Models\Project;
use App\Models\ProjectPhase;
use App\Models\User;
use App\Services\CustodyForecast;
use App\Services\ProjectAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class CustodyForecastTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Project $project;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->admin = $this->userWithRole('admin');
        $this->actingAs($this->admin);
        $this->project = $this->makeProject(); // cost plus, 10% fee

        // 10,000 craftsman advance due in 3 days: with the fee, 11,000 needed.
        $phase = ProjectPhase::create(['project_id' => $this->project->id, 'name' => 'التشطيب', 'order_index' => 1]);
        CraftsmanAssignment::create([
            'project_id' => $this->project->id, 'project_phase_id' => $phase->id,
            'craftsman_id' => Craftsman::create(['name' => 'عم حسن', 'trade' => CraftsmanTrade::cases()[0]])->id,
            'start_date' => '2026-12-13', 'duration_days' => 10, 'agreed_amount' => 40_000, 'advance_amount' => 10_000,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function receive(float $amount): void
    {
        ClientPayment::create([
            'project_id' => $this->project->id, 'client_id' => $this->project->client_id, 'contract_id' => $this->project->contract_id,
            'payment_reference' => 'RC-'.uniqid(), 'amount' => $amount, 'payment_date' => '2026-12-10', 'payment_method' => 'cash',
        ]);
        $this->project->refresh();
    }

    public function test_the_forecast_compares_the_balance_with_the_coming_spend_and_fee(): void
    {
        $forecast = app(CustodyForecast::class)->for($this->project->fresh());
        $this->assertSame([CustodyForecast::EMPTY, 11_000.0, 11_000.0], [$forecast['status'], $forecast['need'], $forecast['request']]);
        $this->assertTrue($forecast['never_paid']);

        $this->receive(5_000);
        $forecast = app(CustodyForecast::class)->for($this->project);
        $this->assertSame([CustodyForecast::SHORT, 6_000.0], [$forecast['status'], $forecast['request']]);

        $this->receive(7_000);
        $this->assertSame(CustodyForecast::OK, app(CustodyForecast::class)->for($this->project)['status']);
    }

    public function test_fixed_price_projects_have_no_custody_to_watch(): void
    {
        $this->project->contract->update(['pricing_model' => 'fixed_price']);

        $this->assertFalse(app(CustodyForecast::class)->applies($this->project->fresh()));
    }

    public function test_the_team_is_warned_every_few_days_while_short_and_the_overview_says_how_much_to_ask(): void
    {
        $manager = $this->userWithRole('project_manager');
        $this->project->update(['project_manager_id' => $manager->id]);
        $service = app(CustodyForecast::class);

        $this->assertSame(1, $service->notifyLow());
        $this->assertSame(0, $service->notifyLow(), 'not again the same day');
        $this->assertSame(1, $manager->notifications()->where('type', NotificationType::CustodyRunningLow->value)->count());
        $this->assertSame(1, $this->admin->notifications()->where('type', NotificationType::CustodyRunningLow->value)->count());

        $this->travelTo('2026-12-13 08:00:00');
        $this->assertSame(1, $service->notifyLow(CarbonImmutable::today()), 'reminded after 3 days');

        $alert = collect(app(ProjectAlerts::class)->for($this->project, $this->admin))->firstWhere('icon', 'heroicon-o-wallet');
        $this->assertSame(ProjectAlerts::DANGER, $alert['level']);
        $this->assertStringContainsString('11,000', $alert['detail']);

        $this->get(ProjectResource::getUrl('view', ['record' => $this->project]))
            ->assertOk()
            ->assertSee('اطلب 11,000');

        $this->receive(20_000);
        $this->assertSame(0, $service->notifyLow(CarbonImmutable::today()));
        $this->assertNull($this->project->fresh()->custody_low_alerted_at, 'covered again: starts afresh');
    }
}
