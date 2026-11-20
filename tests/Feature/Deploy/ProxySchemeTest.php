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
    $this->withServerVariables([
        'REMOTE_ADDR' => '172.18.0.5',
        'HTTP_HOST' => 'storage.example.com',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_HOST' => 'storage.example.com',
    ])->get('/up');

    $url = URL::temporarySignedRoute('signed.files.view', now()->addMinutes(5), ['uuid' => 'abc']);

    expect($url)->toStartWith('https://storage.example.com/api/signed/files/abc/view');
});

test('ignores forwarded proto from a peer that is not a trusted proxy', function () {
    $this->withServerVariables([
        'REMOTE_ADDR' => '203.0.113.9',
        'HTTP_HOST' => 'storage.example.com',
        'HTTP_X_FORWARDED_PROTO' => 'https',
    ])->get('/up');

    $url = URL::temporarySignedRoute('signed.files.view', now()->addMinutes(5), ['uuid' => 'abc']);

    expect($url)->toStartWith('http://');
});
