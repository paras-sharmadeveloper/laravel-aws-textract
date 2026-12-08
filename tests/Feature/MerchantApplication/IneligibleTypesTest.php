<?php

namespace Tests\Feature\MerchantApplication;

use App\Models\MerchantApplication\Application;

/** Catering only, Ghost kitchen and Food truck are not eligible: Step 1 stops them. */
class IneligibleTypesTest extends ApplicationTestCase
{
    public function test_catering_ghost_kitchens_and_food_trucks_are_blocked(): void
    {
        $this->fakeApis();

        foreach (['Catering only', 'Ghost kitchen', 'Food truck'] as $type) {
            $this->post(route('apply.store'), $this->step1(['establishment_type' => $type]))
                ->assertSessionHasErrors(['establishment_type' => "We don't fund catering-only businesses, ghost kitchens, food trucks or other types."]);
        }
        $this->assertSame(0, Application::count());

        $this->post(route('apply.store'), $this->step1(['establishment_type' => 'Food hall']))->assertSessionHasNoErrors();
        $this->assertSame(1, Application::count());
    }
}
