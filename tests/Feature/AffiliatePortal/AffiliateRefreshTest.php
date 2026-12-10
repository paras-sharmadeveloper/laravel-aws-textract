<?php

namespace Tests\Feature\AffiliatePortal;

use App\Models\AffiliatePortal\Deal;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * The affiliate's own Refresh button: only their Pipedrive deals come in (whoever owns the deal
 * in Pipedrive), 5 refreshes a minute. Admin → Affiliates shows the same board count.
 */
class AffiliateRefreshTest extends PortalTestCase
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

    private function deal(int $id, string $affiliateEmail, int $ownerId, string $status = 'open'): array
    {
        return ['id' => $id, 'title' => "Taqueria $id", 'org_name' => "Taqueria $id Holdings LLC", 'status' => $status, 'pipeline_id' => 9, 'stage_id' => 93,
            'user_id' => ['id' => $ownerId, 'name' => "Owner $ownerId"], 'add_time' => '2026-11-01 15:00:00',
            'org_id' => ['name' => "Taqueria $id Holdings LLC", 'value' => 700 + $id, 'address' => '5 Main St'],
            'person_id' => ['name' => 'Rosa Diaz', 'value' => 800 + $id, 'email' => [['value' => 'rosa@example.com', 'primary' => true]]],
            'affkey' => ['name' => 'X', 'value' => 5, 'email' => [['value' => $affiliateEmail, 'primary' => true]]]];
    }

    private function fakePipedrive(): void
    {
        Http::fake(function (Request $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return match (true) {
                str_contains($path, '/dealFields') => Http::response(['data' => [['key' => 'affkey', 'name' => 'Affiliate']]]),
                $path === '/v1/deals' => Http::response(['data' => ($q['status'] ?? '') === 'open' ? [
                    $this->deal(1, 'JaneDoe@Example.com', 11),    // ours, owned by one user
                    $this->deal(2, 'janedoe@example.com', 22),    // ours, owned by another
                    $this->deal(3, 'someone@else.com', 11),       // another affiliate's
                ] : [], 'additional_data' => ['pagination' => ['more_items_in_collection' => false]]]),
                default => Http::response(['data' => null]),
            };
        });
    }

    public function test_refresh_brings_in_the_affiliates_deals_whoever_owns_them(): void
    {
        $account = $this->signIn();
        $this->fakePipedrive();

        $this->from(route('portal.deals.index'))->post(route('portal.fetch'))
            ->assertRedirect(route('portal.deals.index'))
            ->assertSessionHas('success', 'Up to date: 2 new deals.');

        $this->assertEqualsCanonicalizing([1, 2], Deal::pluck('pipedrive_deal_id')->map(fn($id) => (int) $id)->all());
        $this->assertSame(2, Deal::where('affiliate_id', $account->affiliate_id)->count());

        // Admin → Affiliates shows the same board count
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Test-Pass-123', 'role_id' => Role::admin()->id]);
        $this->actingAs($admin)->get(route('admin.affiliates.index'))->assertOk()->assertSee('Board deals')->assertSeeInOrder(['<span class="strong">2</span>', 'on My deals'], false);
    }

    public function test_refresh_is_limited_to_five_a_minute(): void
    {
        $this->signIn();
        $this->fakePipedrive();

        foreach (range(1, 5) as $i) {
            $this->from(route('portal.applications.index'))->post(route('portal.fetch'))->assertSessionHas('success');
        }
        $this->from(route('portal.applications.index'))->post(route('portal.fetch'))
            ->assertRedirect(route('portal.applications.index'))
            ->assertSessionHas('error', fn($m) => str_starts_with($m, 'You can sync 5 times a minute.'));

        $this->travel(61)->seconds();
        $this->post(route('portal.fetch'))->assertSessionHas('success');
    }

    public function test_the_button_is_on_my_deals_and_my_applications(): void
    {
        $this->signIn();

        $this->get(route('portal.deals.index'))->assertSee(route('portal.fetch'), false)->assertSee('Sync deals');
        $this->get(route('portal.applications.index'))->assertSee(route('portal.fetch'), false)->assertSee('Sync deals');
    }
}
