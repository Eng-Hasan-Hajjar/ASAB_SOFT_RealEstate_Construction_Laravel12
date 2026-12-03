<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicHomepageRedesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_renders_redesign_shell_and_real_search_form(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('id="smart-city"', false);
        $response->assertSee('action="' . route('public.catalogue') . '"', false);
        $response->assertSee('name="intent"', false);
        $response->assertSee('id="solutions"', false);
        $response->assertSee('id="workflow"', false);
        $response->assertSee('id="assistant"', false);
        $response->assertSee('id="faq"', false);
        $response->assertDontSee('Bot');
    }

    public function test_homepage_has_limited_english_mode_and_local_three_assets(): void
    {
        $response = $this->get('/?lang=en');

        $response->assertOk();
        $response->assertSee('Smart real-estate and construction platform');
        $response->assertSee('Explore properties');

        $this->assertFileExists(public_path('assets/three/three.module.min.js'));
        $this->assertFileExists(public_path('assets/three/three.core.min.js'));
        $this->assertFileExists(public_path('assets/js/homepage.js'));
        $this->assertFileExists(public_path('assets/js/homepage-city.js'));
        $this->assertFileExists(public_path('assets/css/homepage.css'));
    }
}
