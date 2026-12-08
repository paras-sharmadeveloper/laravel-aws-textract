<?php

namespace Tests\Feature\MerchantApplication;

use App\Models\Affiliate;
use App\Models\Lead;
use App\Models\MerchantApplication\Application;
use App\Models\Role;
use App\Models\User;

/** Admin → Affiliates: the Leads count includes the affiliate's applications not submitted yet. */
class AffiliateLeadCountTest extends ApplicationTestCase
{
    public function test_in_progress_applications_count_as_leads(): void
    {
        $louis = Affiliate::create(['name' => 'Louis Smith', 'slug' => 'louissmith', 'email' => 'louis@example.com']);
        $base = ['place_id' => 'p', 'business_name' => 'B', 'address' => 'A', 'locations' => 1, 'google_rating' => 4.5, 'establishment_type' => 'Fine dining', 'owner_first_name' => 'S', 'owner_last_name' => 'L', 'owner_email' => 's@example.com', 'owner_phone' => '6465550199'];

        Application::create($base + ['affiliate_id' => $louis->id, 'status' => 'signed']);
        Application::create($base + ['affiliate_id' => $louis->id, 'status' => 'agreement_sent']);
        // Submitted: already a lead, so it is not counted twice
        $lead = Lead::create(['affiliate_id' => $louis->id, 'business_name' => 'B', 'email' => 's@example.com', 'phone' => '6465550199', 'owner_name' => 'S L', 'status' => 'pending']);
        Application::create($base + ['affiliate_id' => $louis->id, 'status' => 'complete'])->forceFill(['lead_id' => $lead->id])->save();

        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Test-Pass-123', 'role_id' => Role::admin()->id]);

        $this->actingAs($admin)->get(route('admin.affiliates.index'))
            ->assertOk()
            ->assertSee('Louis Smith')
            ->assertSeeInOrder(['text-decoration: underline">3</a>', 'incl. 2 in progress'], false);
    }
}
