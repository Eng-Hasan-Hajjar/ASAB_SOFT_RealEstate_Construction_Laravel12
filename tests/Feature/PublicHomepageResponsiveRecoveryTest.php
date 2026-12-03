<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Property;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicHomepageResponsiveRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_recovery_shell_preserves_search_filters_and_accessible_controls(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('class="public-home public-ar"', false);
        $response->assertSee('asab-soft-logo-full-light.svg', false);
        $response->assertSee('role="group"', false);
        $response->assertSee('aria-pressed="true"', false);
        $response->assertSee('for="ai-question"', false);
        $response->assertSee('id="ai-demo" role="log"', false);

        foreach (['q', 'country', 'city', 'type', 'intent', 'min', 'max', 'rooms'] as $filter) {
            $response->assertSee('name="' . $filter . '"', false);
        }

        $this->assertSame(1, substr_count($response->getContent(), 'id="contact"'));
        $this->assertFileExists(public_path('assets/images/asab-soft-logo-full-light.svg'));
        $this->assertFileExists(public_path('assets/images/asab-soft-logo-full-dark.svg'));
        $this->assertFileExists(public_path('assets/images/asab-soft-icon.svg'));
    }

    public function test_public_metrics_and_whatsapp_demo_are_server_rendered(): void
    {
        $company = Company::create([
            'name' => 'Homepage Test Company',
            'slug' => 'homepage-test-company',
            'country_code' => 'SA',
            'currency' => 'SAR',
            'is_active' => true,
        ]);
        $property = Property::create([
            'company_id' => $company->id,
            'name' => 'Homepage Public Test Property',
            'country_code' => 'SA',
            'city' => 'Dammam',
            'status' => 'active',
            'is_published' => true,
            'published_at' => now(),
        ]);
        Unit::create([
            'company_id' => $company->id,
            'property_id' => $property->id,
            'code' => 'HP-1',
            'status' => 'available',
            'is_listed' => true,
            'monthly_rent' => 3000,
            'type' => 'apartment',
            'listing_type' => 'rent',
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('<strong data-count="1">1</strong>', false);
        $response->assertSee('Homepage Public Test Property');
        $response->assertSee('هل تتوفر شقة مفروشة في الخبر؟');
    }

    public function test_limited_english_mode_keeps_direction_and_real_search_action(): void
    {
        $response = $this->get('/?lang=en');

        $response->assertOk();
        $response->assertSee('<html lang="en" dir="ltr">', false);
        $response->assertSee('action="' . route('public.catalogue') . '"', false);
        $response->assertSee('Visual mockup with no metrics or customer data');
        $response->assertSee('aria-label="Open site menu"', false);
    }
}
