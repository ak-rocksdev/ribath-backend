<?php

use App\Models\User;

/*
 * Respons login dan /auth/me harus membawa bentuk user yang sama persis.
 *
 * Dulu keduanya ditulis tangan di dua tempat terpisah di AuthService, dan
 * field yang lupa ditambahkan di salah satunya membuat "baru login" berbeda
 * dari "setelah refresh" — wali yang baru masuk melihat portal kosong sampai
 * sesinya dimuat ulang. Test ini mengunci keduanya pada satu sumber.
 */

it('memberi bentuk user yang sama di respons login dan /auth/me', function () {
    $user = User::factory()->create(['is_active' => true, 'password' => bcrypt('rahasia123')]);

    $login = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'rahasia123',
    ])->assertOk();

    $me = $this->withToken($login->json('data.token'))
        ->getJson('/api/v1/auth/me')->assertOk();

    $dariLogin = $login->json('data.user');
    $dariMe = $me->json('data');

    // /auth/me ikut membawa field sesi; yang dibandingkan adalah field user.
    $hilang = array_diff(array_keys($dariLogin), array_keys($dariMe));

    expect($hilang)->toBe([], 'field ini ada di respons login tetapi hilang dari /auth/me: '.implode(', ', $hilang));

    expect(array_keys($dariLogin))->toContain('roles', 'permissions', 'teacher', 'children');
});
