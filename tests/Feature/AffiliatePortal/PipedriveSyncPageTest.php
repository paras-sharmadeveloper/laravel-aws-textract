<?php

namespace Tests\Feature\AffiliatePortal;

use App\Jobs\AffiliatePortal\FetchAllFromPipedrive;
use App\Models\AffiliatePortal\Deal;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/** Admin → Pipedrive sync: "Fetch all leads" brings the deals in and lists what is still missing. */
class PipedriveSyncPageTest extends PortalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'affiliate-portal-pipedrive.enabled' => true,
            'services.pipedrive.base_url' => 'https://acme.pipedrive.com/v1',
            'services.pipedrive.api_key' => 'test-token',
        ]);
    }

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Test-Pass-123', 'role_id' => Role::admin()->id]);
    }

    private function deal(int $id, array $affiliate): array
    {
        return ['id' => $id, 'title' => "Taqueria $id", 'org_name' => "Taqueria $id Holdings LLC", 'status' => 'won', 'pipeline_id' => 9, 'stage_id' => 85,
            'add_time' => '2026-11-01 15:00:00', 'won_time' => '2026-11-20 15:00:00',
            'org_id' => ['name' => "Taqueria $id Holdings LLC", 'value' => 700 + $id, 'address' => '5 Main St'],
            'person_id' => ['name' => 'Rosa Diaz', 'value' => 800 + $id, 'email' => [['value' => 'rosa@example.com', 'primary' => true]]],
            'affkey' => $affiliate, 'commkey' => 1500, 'fundkey' => 50000];
    }

    public function test_fetch_all_leads_brings_deals_in_and_lists_the_missing_ones(): void
    {
        $this->makeAccount();
        Http::fake(function (Request $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return match (true) {
                str_contains($path, '/dealFields') => Http::response(['data' => [
                    ['key' => 'affkey', 'name' => 'Affiliate'], ['key' => 'fundkey', 'name' => 'Funding'], ['key' => 'commkey', 'name' => 'Affiliate Commission']]]),
                $path === '/v1/deals' => Http::response(['data' => ($q['status'] ?? '') === 'won' ? [
                    $this->deal(1, ['name' => 'Jane Doe', 'value' => 5, 'email' => [['value' => 'janedoe@example.com', 'primary' => true]]]),
                    $this->deal(2, ['name' => 'Desh Singh', 'value' => 6, 'email' => [['value' => 'desh@example.com', 'primary' => true]]]),
                ] : [], 'additional_data' => ['pagination' => ['more_items_in_collection' => false]]]),
                default => Http::response(['data' => []]),
            };
        });

        $this->actingAs($this->admin());
        $this->get(route('admin.pipedrive-sync.index'))->assertOk()->assertSee('Fetch all leads')->assertSee('Not fetched from here yet');

        // The queue runs it right away in tests
        $this->post(route('admin.pipedrive-sync.fetch'))->assertRedirect()->assertSessionHas('success');

        $this->assertSame([1], Deal::pluck('pipedrive_deal_id')->map(fn($id) => (int) $id)->all());
        $this->get(route('admin.pipedrive-sync.index'))->assertOk()
            ->assertSee('Done')
            ->assertSee('On the board')
            ->assertSee('No portal affiliate with that email')
            ->assertSee('Desh Singh — desh@example.com')
            ->assertSee('https://app.pipedrive.com/deal/2', false);
    }

    public function test_a_running_fetch_is_not_started_twice(): void
    {
        Queue::fake();
        Cache::forever(FetchAllFromPipedrive::CACHE_KEY, ['state' => 'running', 'started_at' => now()->toIso8601String()]);

        $this->actingAs($this->admin())->post(route('admin.pipedrive-sync.fetch'))->assertSessionHas('success', 'A fetch is already running. This page shows the result when it ends.');
        Queue::assertNothingPushed();
        $this->get(route('admin.pipedrive-sync.index'))->assertSee('Fetching…')->assertSee('http-equiv="refresh"', false);
    }

    public function test_only_affiliate_managers_open_it(): void
    {
        $viewer = User::create(['name' => 'V', 'email' => 'v@example.com', 'password' => 'Test-Pass-123', 'role_id' => Role::create(['name' => 'Viewer', 'permissions' => ['leads.view']])->id]);

        $this->actingAs($viewer)->get(route('admin.pipedrive-sync.index'))->assertForbidden();
        $this->post(route('admin.pipedrive-sync.fetch'))->assertForbidden();
    }
}
