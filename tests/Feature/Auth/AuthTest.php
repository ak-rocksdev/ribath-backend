<?php

use App\Models\ClassLevel;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'super_admin']);

    $this->adminUser = User::factory()->create([
        'email' => 'admin@test.com',
        'password' => bcrypt('password123'),
    ]);
    $this->adminUser->assignRole('super_admin');
});

test('user can login with valid credentials', function () {
    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@test.com',
        'password' => 'password123',
    ]);

    $response->assertOk()
        ->assertJsonStructure([
            'success',
            'data' => [
                'user' => ['id', 'name', 'email', 'roles'],
                'token',
                'session_timeout_minutes',
                'token_expires_in_minutes',
            ],
            'message',
        ])
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.email', 'admin@test.com')
        ->assertJsonPath('data.user.roles.0', 'super_admin')
        ->assertJsonPath('data.session_timeout_minutes', 60)
        ->assertJsonPath('data.token_expires_in_minutes', 480);
});

test('login fails with invalid credentials', function () {
    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@test.com',
        'password' => 'wrong-password',
    ]);

    $response->assertUnauthorized()
        ->assertJsonPath('success', false);
});

test('login validates required fields', function () {
    $response = $this->postJson('/api/v1/auth/login', []);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password']);
});

test('authenticated user can get profile', function () {
    $response = $this->actingAs($this->adminUser)
        ->getJson('/api/v1/auth/me');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.email', 'admin@test.com')
        ->assertJsonPath('data.roles.0', 'super_admin')
        ->assertJsonPath('data.session_timeout_minutes', 60)
        ->assertJsonPath('data.token_expires_in_minutes', 480);
});

test('unauthenticated user cannot get profile', function () {
    $response = $this->getJson('/api/v1/auth/me');

    $response->assertUnauthorized();
});

test('authenticated user can logout', function () {
    $token = $this->adminUser->createToken('test-token')->plainTextToken;

    $response = $this->withHeaders(['Authorization' => "Bearer $token"])
        ->postJson('/api/v1/auth/logout');

    $response->assertOk()
        ->assertJsonPath('success', true);

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

test('authenticated user can change password', function () {
    $response = $this->actingAs($this->adminUser)
        ->putJson('/api/v1/auth/change-password', [
            'current_password' => 'password123',
            'new_password' => 'new-password456',
            'new_password_confirmation' => 'new-password456',
        ]);

    $response->assertOk()
        ->assertJsonPath('success', true);

    expect(Hash::check('new-password456', $this->adminUser->fresh()->password))->toBeTrue();
});

test('change password fails with wrong current password', function () {
    $response = $this->actingAs($this->adminUser)
        ->putJson('/api/v1/auth/change-password', [
            'current_password' => 'wrong-current',
            'new_password' => 'new-password456',
            'new_password_confirmation' => 'new-password456',
        ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['current_password']);
});

test('expired token is rejected with 401', function () {
    $token = $this->adminUser->createToken('test-token');

    // Backdate the token beyond the configured expiration (480 min)
    PersonalAccessToken::where('id', $token->accessToken->id)
        ->update(['created_at' => now()->subMinutes(481)]);

    $response = $this->withHeaders(['Authorization' => "Bearer {$token->plainTextToken}"])
        ->getJson('/api/v1/auth/me');

    $response->assertUnauthorized();
});

test('active token within expiration window is accepted', function () {
    $token = $this->adminUser->createToken('test-token');

    // Token created 100 min ago — well within the 480 min window
    PersonalAccessToken::where('id', $token->accessToken->id)
        ->update(['created_at' => now()->subMinutes(100)]);

    $response = $this->withHeaders(['Authorization' => "Bearer {$token->plainTextToken}"])
        ->getJson('/api/v1/auth/me');

    $response->assertOk()
        ->assertJsonPath('data.email', 'admin@test.com');
});

test('inactive user is rejected on login', function () {
    $this->adminUser->update(['is_active' => false]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@test.com',
        'password' => 'password123',
    ]);

    $response->assertUnauthorized();
});

/*
 * Daftar anak milik wali ikut di payload auth.
 *
 * Dua jalur diuji terpisah dengan sengaja: AuthService membangun bentuk user di
 * dua tempat yang disalin tangan — getAuthenticatedUser() untuk /auth/me dan blok
 * inline di attemptLogin() untuk /auth/login. Menambahkan `children` hanya di satu
 * tempat membuat wali yang baru login tidak melihat anaknya sampai me-refresh.
 */

function waliDenganAnak(array $atribusiAnak = []): array
{
    $kelas = ClassLevel::factory()->create(['label' => 'Ibtida 1']);

    $wali = User::factory()->create([
        'email' => 'wali@test.com',
        'password' => bcrypt('password123'),
        'school_id' => $kelas->school_id,
    ]);
    Role::firstOrCreate(['name' => 'wali_santri']);
    $wali->assignRole('wali_santri');

    $anak = Student::factory()->create(array_merge([
        'school_id' => $kelas->school_id,
        'class_level_id' => $kelas->id,
        'full_name' => 'Muhammad Abdurrahman Gesit',
        'program' => 'regular',
        'status' => 'active',
        'entry_date' => '2026-06-17',
    ], $atribusiAnak));
    $anak->guardians()->attach($wali->id, ['school_id' => $kelas->school_id]);

    return [$wali, $anak, $kelas];
}

test('login membawa daftar anak milik wali', function () {
    [$wali, $anak] = waliDenganAnak();

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $wali->email,
        'password' => 'password123',
    ]);

    $response->assertOk()
        ->assertJsonCount(1, 'data.user.children')
        ->assertJsonPath('data.user.children.0.full_name', 'Muhammad Abdurrahman Gesit')
        ->assertJsonPath('data.user.children.0.class_level', 'Ibtida 1')
        ->assertJsonPath('data.user.children.0.program', 'regular')
        ->assertJsonPath('data.user.children.0.status', 'active')
        ->assertJsonPath('data.user.children.0.entry_date', '2026-06-17')
        ->assertJsonPath('data.user.children.0.id', $anak->id);
});

test('auth/me membawa daftar anak yang sama', function () {
    [$wali] = waliDenganAnak();

    $response = $this->actingAs($wali)->getJson('/api/v1/auth/me');

    $response->assertOk()
        ->assertJsonCount(1, 'data.children')
        ->assertJsonPath('data.children.0.full_name', 'Muhammad Abdurrahman Gesit')
        ->assertJsonPath('data.children.0.class_level', 'Ibtida 1');
});

test('wali dengan dua anak mendapat keduanya, terurut berdasarkan tanggal masuk', function () {
    // Anak yang masuk BELAKANGAN dibuat LEBIH DULU: kalau urutannya hanya
    // mengikuti urutan penyisipan, test ini gagal.
    [$wali, , $kelas] = waliDenganAnak([
        'full_name' => 'Kakak Masuk Duluan',
        'entry_date' => '2026-06-17',
    ]);

    $adik = Student::factory()->create([
        'school_id' => $kelas->school_id,
        'class_level_id' => $kelas->id,
        'full_name' => 'Adik Masuk Belakangan',
        'entry_date' => '2026-09-01',
    ]);
    $adik->guardians()->attach($wali->id, ['school_id' => $kelas->school_id]);
    $adik->forceFill(['created_at' => now()->subYear()])->save();

    $response = $this->actingAs($wali)->getJson('/api/v1/auth/me');

    $response->assertJsonCount(2, 'data.children')
        ->assertJsonPath('data.children.0.full_name', 'Kakak Masuk Duluan')
        ->assertJsonPath('data.children.1.full_name', 'Adik Masuk Belakangan');
});

test('dua anak yang masuk pada hari sama diurutkan berdasarkan nama', function () {
    [$wali, , $kelas] = waliDenganAnak([
        'full_name' => 'Zulfikar',
        'entry_date' => '2026-06-17',
    ]);

    $anakKedua = Student::factory()->create([
        'school_id' => $kelas->school_id,
        'class_level_id' => $kelas->id,
        'full_name' => 'Abdullah',
        'entry_date' => '2026-06-17',
    ]);
    $anakKedua->guardians()->attach($wali->id, ['school_id' => $kelas->school_id]);

    $response = $this->actingAs($wali)->getJson('/api/v1/auth/me');

    $response->assertJsonPath('data.children.0.full_name', 'Abdullah')
        ->assertJsonPath('data.children.1.full_name', 'Zulfikar');
});

test('anak wali lain tidak ikut terbawa', function () {
    [$wali, , $kelas] = waliDenganAnak();

    $waliLain = User::factory()->create(['email' => 'wali-lain@test.com', 'school_id' => $kelas->school_id]);
    $anakLain = Student::factory()->create([
        'school_id' => $kelas->school_id,
        'class_level_id' => $kelas->id,
        'full_name' => 'Anak Wali Lain',
    ]);
    $anakLain->guardians()->attach($waliLain->id, ['school_id' => $kelas->school_id]);

    $response = $this->actingAs($wali)->getJson('/api/v1/auth/me');

    $response->assertJsonCount(1, 'data.children')
        ->assertJsonMissing(['full_name' => 'Anak Wali Lain']);
});

test('santri yang akunnya sendiri milik wali tidak dianggap anaknya', function () {
    // students.user_id adalah akun milik SANTRI, bukan walinya. Memakai FK yang
    // keliru akan membuat santri ini muncul sebagai "anak" dari akun tersebut.
    [$wali, , $kelas] = waliDenganAnak();

    Student::factory()->create([
        'school_id' => $kelas->school_id,
        'user_id' => $wali->id,
        'class_level_id' => $kelas->id,
        'full_name' => 'Santri Pemilik Akun',
    ]);

    $response = $this->actingAs($wali)->getJson('/api/v1/auth/me');

    $response->assertJsonCount(1, 'data.children')
        ->assertJsonMissing(['full_name' => 'Santri Pemilik Akun']);
});

test('akun tanpa anak tertaut mendapat children kosong, bukan null', function () {
    $response = $this->actingAs($this->adminUser)->getJson('/api/v1/auth/me');

    $response->assertOk()->assertJsonPath('data.children', []);
});

test('santri yang dihapus tidak ikut, santri lulus tetap ikut', function () {
    [$wali, $anak, $kelas] = waliDenganAnak(['status' => 'graduated']);

    $deletedChild = Student::factory()->create([
        'school_id' => $kelas->school_id,
        'class_level_id' => $kelas->id,
        'full_name' => 'Santri Yang Dihapus',
    ]);
    $deletedChild->guardians()->attach($wali->id, ['school_id' => $kelas->school_id]);
    $deletedChild->delete();

    $response = $this->actingAs($wali)->getJson('/api/v1/auth/me');

    $response->assertJsonCount(1, 'data.children')
        ->assertJsonPath('data.children.0.status', 'graduated')
        ->assertJsonPath('data.children.0.id', $anak->id);
});
