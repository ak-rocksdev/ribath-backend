<?php

use App\Models\ImpersonationSession;
use App\Models\User;
use Spatie\Permission\Models\Role;

/*
 * Penyamaran pengguna (impersonation).
 *
 * Keputusan pemilik sistem, 2026-11-29: hanya akun pada daftar izin yang boleh
 * menyamar, aktif juga di produksi, dan selama menyamar berlaku seluruh
 * kemampuan peran yang disamar tanpa kecuali — termasuk menulis.
 *
 * Karena akses tulis penuh itulah pagar di sini tidak membatasi peran yang
 * disamar, melainkan membatasi MEKANISMENYA: siapa yang boleh memulai, tidak
 * boleh berantai, dan setiap sesi tercatat agar perubahan data selalu bisa
 * ditelusuri ke manusia yang sebenarnya melakukannya.
 */

beforeEach(function () {
    foreach (['super_admin', 'wali_santri', 'ustadz'] as $nama) {
        Role::findOrCreate($nama, 'web');
    }

    $this->admin = User::factory()->create(['email' => 'boleh@contoh.test', 'is_active' => true]);
    $this->admin->assignRole('super_admin');

    $this->wali = User::factory()->create(['email' => 'wali@contoh.test', 'is_active' => true]);
    $this->wali->assignRole('wali_santri');

    config()->set('impersonation.allowed_emails', ['boleh@contoh.test']);
});

/** Token yang dipegang sesi $user, seolah-olah ia baru login. */
function tokenUntuk(User $user): string
{
    return $user->createToken('auth-token')->plainTextToken;
}

/*
 * Dalam satu test, guard Laravel menyimpan user yang sudah diselesaikan pada
 * request sebelumnya, sehingga request berikutnya memakai user lama meski
 * tokennya berbeda. Di produksi tiap request adalah instance baru, jadi ini
 * artefak pengujian — dibersihkan di sini supaya test benar-benar menguji token.
 */
function lupakanGuard(): void
{
    app('auth')->forgetGuards();
}

it('memberi admin pada daftar izin sebuah token yang bertindak sebagai user yang disamar', function () {
    $respons = $this->withToken(tokenUntuk($this->admin))
        ->postJson("/api/v1/auth/impersonate/{$this->wali->id}")
        ->assertOk();

    $tokenSamaran = $respons->json('data.token');
    expect($tokenSamaran)->not->toBeEmpty();

    lupakanGuard();

    $this->withToken($tokenSamaran)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $this->wali->id)
        ->assertJsonPath('data.roles.0', 'wali_santri');
});

it('menyatakan sedang menyamar dan oleh siapa, supaya UI bisa memasang spanduk', function () {
    $tokenSamaran = $this->withToken(tokenUntuk($this->admin))
        ->postJson("/api/v1/auth/impersonate/{$this->wali->id}")
        ->json('data.token');

    lupakanGuard();

    $this->withToken($tokenSamaran)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.impersonation.active', true)
        ->assertJsonPath('data.impersonation.by.email', 'boleh@contoh.test');
});

it('tidak menyatakan menyamar pada sesi biasa', function () {
    $this->withToken(tokenUntuk($this->admin))->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.impersonation.active', false);
});

it('mencatat setiap penyamaran agar perubahan data bisa ditelusuri ke pelaku sebenarnya', function () {
    $this->withToken(tokenUntuk($this->admin))
        ->postJson("/api/v1/auth/impersonate/{$this->wali->id}")
        ->assertOk();

    $sesi = ImpersonationSession::sole();

    expect($sesi->impersonator_id)->toBe($this->admin->id)
        ->and($sesi->impersonated_id)->toBe($this->wali->id)
        ->and($sesi->started_at)->not->toBeNull()
        ->and($sesi->ended_at)->toBeNull();
});

it('menolak super_admin yang tidak ada di daftar izin', function () {
    $adminLain = User::factory()->create(['email' => 'tidak-diizinkan@contoh.test', 'is_active' => true]);
    $adminLain->assignRole('super_admin');

    $this->withToken(tokenUntuk($adminLain))
        ->postJson("/api/v1/auth/impersonate/{$this->wali->id}")
        ->assertForbidden();

    expect(ImpersonationSession::count())->toBe(0);
});

it('menolak akun yang bukan super_admin meski emailnya ada di daftar izin', function () {
    $ustadz = User::factory()->create(['email' => 'boleh@contoh.test2', 'is_active' => true]);
    $ustadz->assignRole('ustadz');
    config()->set('impersonation.allowed_emails', ['boleh@contoh.test', 'boleh@contoh.test2']);

    $this->withToken(tokenUntuk($ustadz))
        ->postJson("/api/v1/auth/impersonate/{$this->wali->id}")
        ->assertForbidden();
});

it('menolak menyamar sebagai diri sendiri', function () {
    $this->withToken(tokenUntuk($this->admin))
        ->postJson("/api/v1/auth/impersonate/{$this->admin->id}")
        ->assertForbidden();
});

it('menolak penyamaran berantai: token samaran tidak boleh memulai penyamaran baru', function () {
    $ustadz = User::factory()->create(['is_active' => true]);
    $ustadz->assignRole('ustadz');

    $tokenSamaran = $this->withToken(tokenUntuk($this->admin))
        ->postJson("/api/v1/auth/impersonate/{$this->wali->id}")
        ->json('data.token');

    lupakanGuard();

    $this->withToken($tokenSamaran)
        ->postJson("/api/v1/auth/impersonate/{$ustadz->id}")
        ->assertForbidden();
});

it('menolak menyamar sebagai akun nonaktif', function () {
    $nonaktif = User::factory()->create(['is_active' => false]);
    $nonaktif->assignRole('wali_santri');

    $this->withToken(tokenUntuk($this->admin))
        ->postJson("/api/v1/auth/impersonate/{$nonaktif->id}")
        ->assertForbidden();
});

it('mengembalikan sesi ke admin aslinya saat berhenti, dan menutup catatannya', function () {
    $tokenSamaran = $this->withToken(tokenUntuk($this->admin))
        ->postJson("/api/v1/auth/impersonate/{$this->wali->id}")
        ->json('data.token');

    lupakanGuard();

    $tokenKembali = $this->withToken($tokenSamaran)
        ->postJson('/api/v1/auth/impersonate/stop')
        ->assertOk()
        ->json('data.token');

    lupakanGuard();

    $this->withToken($tokenKembali)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $this->admin->id)
        ->assertJsonPath('data.impersonation.active', false);

    expect(ImpersonationSession::sole()->ended_at)->not->toBeNull();
});

it('mematikan token samaran setelah berhenti, supaya tidak bisa dipakai lagi', function () {
    $tokenSamaran = $this->withToken(tokenUntuk($this->admin))
        ->postJson("/api/v1/auth/impersonate/{$this->wali->id}")
        ->json('data.token');

    lupakanGuard();
    $this->withToken($tokenSamaran)->postJson('/api/v1/auth/impersonate/stop')->assertOk();
    lupakanGuard();

    lupakanGuard();

    $this->withToken($tokenSamaran)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('menolak berhenti pada sesi yang memang tidak sedang menyamar', function () {
    $this->withToken(tokenUntuk($this->admin))
        ->postJson('/api/v1/auth/impersonate/stop')
        ->assertForbidden();
});

it('menolak semua penyamaran ketika daftar izin kosong', function () {
    config()->set('impersonation.allowed_emails', []);

    $this->withToken(tokenUntuk($this->admin))
        ->postJson("/api/v1/auth/impersonate/{$this->wali->id}")
        ->assertForbidden();
});

it('menyatakan siapa yang boleh memulai penyamaran, agar UI tidak menawarkan tombol yang pasti ditolak', function () {
    $this->withToken(tokenUntuk($this->admin))->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.impersonation.can_start', true);

    app('auth')->forgetGuards();

    $this->withToken(tokenUntuk($this->wali))->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.impersonation.can_start', false);
});

it('tidak menawarkan tombol penyamaran pada sesi yang sedang menyamar', function () {
    $tokenSamaran = $this->withToken(tokenUntuk($this->admin))
        ->postJson("/api/v1/auth/impersonate/{$this->wali->id}")
        ->json('data.token');

    app('auth')->forgetGuards();

    $this->withToken($tokenSamaran)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.impersonation.can_start', false);
});
