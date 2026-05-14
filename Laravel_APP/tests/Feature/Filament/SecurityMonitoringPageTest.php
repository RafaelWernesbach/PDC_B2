<?php

use App\Models\SecurityAlert;
use App\Models\SecurityEvent;
use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

test('security monitoring page is available in the admin panel', function () {
    $user = User::factory()->create();

    SecurityEvent::create([
        'event_type' => 'LOGIN_FAILED',
        'user_id' => $user->id,
        'ip' => '127.0.0.1',
        'endpoint' => 'login',
        'method' => 'POST',
        'status_code' => 401,
        'user_agent' => 'Pest',
        'metadata' => ['guard' => 'web'],
        'status' => SecurityEvent::STATUS_PENDING,
    ]);

    SecurityAlert::create([
        'alert_type' => 'BRUTE_FORCE',
        'severity' => 'high',
        'user_id' => $user->id,
        'ip' => '127.0.0.1',
        'message' => 'Multiple failed logins detected.',
        'metadata' => ['source' => 'test'],
    ]);

    $response = $this
        ->actingAs($user)
        ->get('/admin/security-monitoring');

    $response
        ->assertOk()
        ->assertSee('Panorama Operacional')
        ->assertSee('Atividades Suspeitas Recentes');
});
