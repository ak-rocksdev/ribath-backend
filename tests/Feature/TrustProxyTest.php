<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/proxy-test', fn (Request $request) => response()->json([
        'url' => $request->url(),
        'ip' => $request->ip(),
    ]));
});

test('local reverse proxy can forward the original https url and client ip', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-For' => '203.0.113.10',
            'X-Forwarded-Prefix' => '/spoofed',
            'X-Forwarded-Host' => 'attacker.example',
            'X-Forwarded-Port' => '8443',
        ])
        ->get('http://api.ribath.ksgdev.cloud/proxy-test')
        ->assertOk()
        ->assertJson([
            'url' => 'https://api.ribath.ksgdev.cloud/proxy-test',
            'ip' => '203.0.113.10',
        ]);
});

test('untrusted clients cannot spoof the original scheme or client ip', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'])
        ->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-For' => '203.0.113.10',
        ])
        ->get('http://api.ribath.ksgdev.cloud/proxy-test')
        ->assertOk()
        ->assertJson([
            'url' => 'http://api.ribath.ksgdev.cloud/proxy-test',
            'ip' => '203.0.113.20',
        ]);
});
