<?php

use App\Models\User;
use Tests\TestCase;

uses(TestCase::class);

it('allows admins to view the teacher roster with admin navigation', function () {
    $admin = new User([
        'user_id' => 'admin-roster-test',
        'name' => 'Admin Roster Test',
        'role' => 'admin',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.roster'))
        ->assertOk()
        ->assertSee('ROSTER PELAJARAN TAHUN')
        ->assertSee('Roster Guru')
        ->assertDontSee('Jadwal Saya');
});

it('does not allow teachers to use the admin roster route', function () {
    $teacher = new User([
        'user_id' => 'guru-roster-test',
        'name' => 'Guru Roster Test',
        'role' => 'guru',
    ]);

    $this->actingAs($teacher)
        ->get(route('admin.roster'))
        ->assertForbidden();
});
