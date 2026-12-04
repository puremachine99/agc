<?php

test('redirects stay on https when the app is served through an https tunnel', function () {
    $this->withHeaders([
        'Host' => 'stb.example.test',
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Host' => 'stb.example.test',
        'X-Forwarded-Port' => '443',
    ])
        ->get('/adminstb/dashboard')
        ->assertRedirect('https://stb.example.test/adminstb/login');
});

test('forwarded headers from an untrusted address are ignored', function () {
    $location = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->withHeaders([
            'X-Forwarded-For' => '1.2.3.4',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'attacker.example.test',
        ])
        ->get('/adminstb/dashboard')
        ->assertRedirect()
        ->headers->get('Location');

    expect($location)->toStartWith('http://')
        ->not->toContain('attacker.example.test');
});

test('the login throttle cannot be dodged by spoofing a new forwarded ip each attempt', function () {
    $user = \App\Models\User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->withHeaders(['X-Forwarded-For' => "10.0.0.{$attempt}"])
            ->post(route('login.store'), ['login' => $user->email, 'password' => 'wrong-password']);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->withHeaders(['X-Forwarded-For' => '10.0.0.99'])
        ->post(route('login.store'), ['login' => $user->email, 'password' => 'wrong-password'])
        ->assertStatus(429);
});
