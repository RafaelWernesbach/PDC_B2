<?php

use App\Models\SecurityEvent;
use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

test('security event lab is publicly accessible', function () {
    $response = $this->get(route('security-event-lab.index'));

    $response
        ->assertOk()
        ->assertSee('Security Event Lab')
        ->assertSee('LOGIN_FAILED');
});

test('security event lab can trigger a single event', function () {
    $response = $this->post(route('security-event-lab.trigger', 'LOGIN_FAILED'));

    $response->assertRedirect();

    expect(SecurityEvent::query()->where('event_type', 'LOGIN_FAILED')->exists())->toBeTrue();
});

test('security event lab includes the authenticated user when available', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->post(route('security-event-lab.trigger', 'PASSWORD_RESET'));

    $response->assertRedirect();

    expect(SecurityEvent::query()
        ->where('event_type', 'PASSWORD_RESET')
        ->where('user_id', $user->id)
        ->exists())->toBeTrue();
});

test('security event lab can trigger a brute force scenario', function () {
    $response = $this->post(route('security-event-lab.scenario', 'brute-force-burst'));

    $response->assertRedirect();

    expect(SecurityEvent::query()->where('event_type', 'LOGIN_FAILED')->count())->toBe(5);
});
