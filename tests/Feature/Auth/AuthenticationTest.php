<?php

use App\Models\User;
use App\Models\Teacher;

test('login screen can be rendered', function () {
    $response = $this->get('/login');

    $response->assertStatus(200);
    $response->assertSee('Kembali ke Beranda');
    $response->assertSee('href="' . route('home') . '"', false);
    $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->withSession(['url.intended' => '/admin/dashboard'])
        ->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('teachers can authenticate with their short username', function () {
    $user = User::factory()->guru()->create([
        'user_id' => 'NIP123',
    ]);

    Teacher::create([
        'nip' => $user->user_id,
        'username' => 'bu_rina',
        'status' => 'aktif',
    ]);

    $this->post('/login', [
        'email' => 'bu_rina',
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/logout');

    $this->assertGuest();
    $response->assertRedirect('/');
});
