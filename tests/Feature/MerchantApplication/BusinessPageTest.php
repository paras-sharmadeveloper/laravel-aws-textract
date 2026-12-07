<?php

namespace Tests\Feature\MerchantApplication;

use App\Models\Affiliate;

class BusinessPageTest extends ApplicationTestCase
{
    public function test_step_one_renders_on_the_root_and_affiliate_links(): void
    {
        Affiliate::create(['name' => 'Jane Doe', 'slug' => 'janedoe', 'email' => 'jane@example.com']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Your business')
            ->assertSee('Review &amp; sign', false)
            ->assertSee('Casual / Sit-down')
            ->assertSee('action="' . route('apply.store') . '"', false)
            ->assertDontSee('test-places-key');

        $this->get('/janedoe')->assertOk()->assertSee('name="affiliate" value="janedoe"', false);
    }

    public function test_server_errors_show_on_the_page_with_the_input_kept(): void
    {
        $this->fakeApis(['rating' => 3.8]);

        $this->from('/')->followingRedirects()
            ->post(route('apply.store'), $this->step1(['place_name' => 'Bella Notte Trattoria', 'place_address' => '12 Court St']))
            ->assertOk()
            ->assertSee('Please check the form.')
            ->assertSee('This establishment has a 3.8 Google rating.')
            ->assertSee('value="Sam"', false)
            ->assertSee('Bella Notte Trattoria');
    }

    public function test_pipeline_block_shows_on_its_check_card(): void
    {
        $this->fakeApis(ghl: ['duplicate' => ['id' => 'contact-old'], 'opportunities' => [['id' => 'opp-1']]]);

        $this->from('/')->followingRedirects()
            ->post(route('apply.store'), $this->step1())
            ->assertOk()
            ->assertSee('id="checkPipeline" data-state="fail"', false)
            ->assertSee('already working with our sales team');
    }
}
