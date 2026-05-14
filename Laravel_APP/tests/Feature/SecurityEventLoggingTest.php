<?php

use App\Models\SecurityEvent;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

test('http requests are stored as security events', function () {
    $response = $this->get('/');

    $response->assertOk();

    expect(SecurityEvent::query()->count())->toBe(1);

    $event = SecurityEvent::query()->first();

    expect($event)
        ->event_type->toBe('REQUEST')
        ->endpoint->toBe('/')
        ->method->toBe('GET')
        ->status_code->toBe(200)
        ->status->toBe(SecurityEvent::STATUS_PENDING);
});

test('failed logins are stored as security events', function () {
    $response = $this->post(route('login.store'), [
        'email' => 'nobody@example.com',
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrorsIn('email');

    expect(SecurityEvent::query()->where('event_type', 'LOGIN_FAILED')->exists())->toBeTrue();
});
