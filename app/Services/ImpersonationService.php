<?php

namespace App\Services;

use App\Models\ImpersonationSession;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Penyamaran pengguna lewat tukar token.
 *
 * Sanctum di aplikasi ini berjalan dalam mode API token (tidak ada
 * `statefulApi()`; frontend mengirim Bearer dari localStorage), jadi tidak ada
 * sesi untuk ditukar — paket impersonation Laravel yang umum, termasuk
 * lab404, bekerja dengan menukar user di session guard dan tidak akan
 * berfungsi di sini. Karena itu penyamaran dilakukan dengan menerbitkan token
 * Sanctum baru atas nama user yang disamar.
 *
 * Selama menyamar berlaku seluruh kemampuan peran yang disamar, termasuk
 * menulis (keputusan pemilik sistem, 2026-11-29). Pagar di kelas ini tidak
 * membatasi peran tersebut, melainkan membatasi siapa yang boleh memulai dan
 * memastikan setiap sesi punya jejak.
 */
class ImpersonationService
{
    public function __construct(private readonly AuthService $authService) {}

    /**
     * @return array{user: array<string, mixed>, token: string}
     *
     * @throws AuthorizationException
     */
    public function start(User $pemulai, User $target, ?string $ip): array
    {
        $this->assertMayImpersonate($pemulai, $target);

        return DB::transaction(function () use ($pemulai, $target, $ip) {
            ImpersonationSession::create([
                'impersonator_id' => $pemulai->id,
                'impersonated_id' => $target->id,
                'started_at' => now(),
                'ip_address' => $ip,
            ]);

            $token = $target->createToken(config('impersonation.token_name'))->plainTextToken;

            return [
                'user' => $this->authService->getAuthenticatedUser($target),
                'token' => $token,
            ];
        });
    }

    /**
     * Kembali ke akun asli. Token samaran dimatikan supaya tidak bisa dipakai lagi.
     *
     * @return array{user: array<string, mixed>, token: string}
     *
     * @throws AuthorizationException
     */
    public function stop(User $sedangDisamar): array
    {
        $sesi = $this->activeSessionFor($sedangDisamar);

        if (! $sesi) {
            throw new AuthorizationException('Sesi ini tidak sedang menyamar.');
        }

        return DB::transaction(function () use ($sedangDisamar, $sesi) {
            $sesi->update(['ended_at' => now()]);

            // Token samaran mati bersama sesinya.
            $sedangDisamar->currentAccessToken()?->delete();

            $asli = $sesi->impersonator;
            $token = $asli->createToken('auth-token')->plainTextToken;

            return [
                'user' => $this->authService->getAuthenticatedUser($asli),
                'token' => $token,
            ];
        });
    }

    /**
     * Keadaan penyamaran sesi ini, untuk payload /auth/me — UI memakainya
     * untuk memasang spanduk yang mengingatkan admin bahwa ia sedang menyamar.
     *
     * @return array<string, mixed>
     */
    public function stateFor(User $user): array
    {
        $sesi = $this->activeSessionFor($user);

        if (! $sesi) {
            return ['active' => false];
        }

        return [
            'active' => true,
            'by' => [
                'id' => $sesi->impersonator->id,
                'name' => $sesi->impersonator->name,
                'email' => $sesi->impersonator->email,
            ],
        ];
    }

    /** True ketika token yang dipakai request ini adalah token samaran. */
    public function isImpersonating(User $user): bool
    {
        return $this->activeSessionFor($user) !== null;
    }

    private function activeSessionFor(User $user): ?ImpersonationSession
    {
        // Sesi hanya terhitung menyamar bila token request ini memang token
        // samaran. Tanpa cek ini, admin yang login biasa sebagai user yang
        // kebetulan sedang disamar akan ikut dianggap menyamar.
        $token = $user->currentAccessToken();

        // TransientToken (sesi tanpa token sungguhan, mis. actingAs) tidak punya
        // properti `name`; membacanya langsung melempar dan membuat /auth/me 500.
        if (! $token instanceof PersonalAccessToken || $token->name !== config('impersonation.token_name')) {
            return null;
        }

        return ImpersonationSession::with('impersonator')
            ->where('impersonated_id', $user->id)
            ->whereNull('ended_at')
            ->latest('started_at')
            ->first();
    }

    /** @throws AuthorizationException */
    private function assertMayImpersonate(User $pemulai, User $target): void
    {
        $diizinkan = config('impersonation.allowed_emails', []);

        if ($diizinkan === [] || ! in_array($pemulai->email, $diizinkan, true)) {
            throw new AuthorizationException('Akun ini tidak diizinkan melakukan penyamaran.');
        }

        if (! $pemulai->hasRole('super_admin')) {
            throw new AuthorizationException('Penyamaran hanya untuk super_admin.');
        }

        // Anti-rantai: token samaran tidak boleh memulai penyamaran baru, agar
        // jejaknya tidak bercabang dan selalu menunjuk satu manusia.
        if ($this->isImpersonating($pemulai)) {
            throw new AuthorizationException('Sedang menyamar; hentikan dulu sebelum menyamar sebagai orang lain.');
        }

        if ($pemulai->id === $target->id) {
            throw new AuthorizationException('Tidak bisa menyamar sebagai diri sendiri.');
        }

        if (! $target->is_active) {
            throw new AuthorizationException('Akun yang disamar tidak aktif.');
        }
    }
}
