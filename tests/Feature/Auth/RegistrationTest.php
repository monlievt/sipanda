<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_screen_is_disabled(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(404);
    }

    public function test_public_self_registration_cannot_create_account(): void
    {
        $response = $this->post('/register', [
            'name' => 'Unauthorized Tester',
            'email' => 'uji1uxz9i@gmail.com',
            'password' => 'Trenggalek123!',
            'password_confirmation' => 'Trenggalek123!',
        ]);

        $response->assertStatus(404);
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'uji1uxz9i@gmail.com']);
    }
}
