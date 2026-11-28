<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get(route('login'))->assertStatus(200);
        $this->get(route('register'))->assertStatus(200);
    }

    public function test_authenticated_super_admin_can_view_dashboard(): void
    {
        $this->actingAsSuperAdmin();

        $response = $this->get(route('dashboard'));
        $response->assertStatus(200);
    }
}
