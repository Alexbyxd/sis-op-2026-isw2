<?php

use Illuminate\Support\Facades\URL;

/*
 * Production traffic reaches PHP through the nginx container, and TLS is
 * terminated upstream by the Cloudflare tunnel. Each assertion below is one
 * observable effect of trusting the private Docker networks as proxies:
 * the scheme used to build signed URLs, and the refusal to honour forwarded
 * headers coming from a peer that is not a trusted proxy.
 */

test('builds https signed urls when the docker network proxy forwards https', function () {
    // The host comes from the real Host header, never from X-Forwarded-Host.
    $this->withServerVariables([
        'REMOTE_ADDR' => '172.28.0.5',
        'HTTP_X_FORWARDED_PROTO' => 'https',
    ])->get('http://storage.example.com/up');

    $url = URL::temporarySignedRoute('signed.files.view', now()->addMinutes(5), ['uuid' => 'abc']);

    expect($url)->toStartWith('https://storage.example.com/api/signed/files/abc/view');
});

test('ignores a spoofed x-forwarded-host from a trusted proxy', function () {
    $this->withServerVariables([
        'REMOTE_ADDR' => '172.28.0.5',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_HOST' => 'attacker.example.net',
    ])->get('http://storage.example.com/up');

    $url = URL::temporarySignedRoute('signed.files.view', now()->addMinutes(5), ['uuid' => 'abc']);

    expect($url)->toStartWith('https://storage.example.com/')
        ->not->toContain('attacker.example.net');
});

test('ignores forwarded proto from a private address outside the compose subnet', function () {
    $this->withServerVariables([
        'REMOTE_ADDR' => '10.1.2.3',
        'HTTP_X_FORWARDED_PROTO' => 'https',
    ])->get('http://storage.example.com/up');

    $url = URL::temporarySignedRoute('signed.files.view', now()->addMinutes(5), ['uuid' => 'abc']);

    expect($url)->toStartWith('http://storage.example.com/');
});

test('ignores forwarded proto from a peer that is not a trusted proxy', function () {
    $this->withServerVariables([
        'REMOTE_ADDR' => '203.0.113.9',
        'HTTP_X_FORWARDED_PROTO' => 'https',
    ])->get('http://storage.example.com/up');

    $url = URL::temporarySignedRoute('signed.files.view', now()->addMinutes(5), ['uuid' => 'abc']);

    expect($url)->toStartWith('http://storage.example.com/');
});
