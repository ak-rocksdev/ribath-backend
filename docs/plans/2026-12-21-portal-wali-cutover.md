# Portal Wali tahap 1 — Cutover dan Rollback Production

Pasangan dari `2026-12-21-portal-wali-jadwal-implementation.md` (Task 6). Dokumen ini **bukan izin deploy**: setiap langkah production dijalankan hanya atas instruksi eksplisit admin.

## Yang berubah saat rilis

| Repo | Commit | Isi |
|---|---|---|
| ribath-backend | `07824f4` | Pivot `guardian_student` (backfill + hapus `students.guardian_user_id`), API admin hubungan wali, `guardian_user_ids` di `POST /students`, `children` dari pivot, PSB menautkan lewat pivot, permission `view-own-child-schedules` |
| ribath-backend | `e2ab561` | `GET /wali/children/{student}/schedule` |
| ribath-masjid-hub | `a42b93d` | UI admin hubungan wali (tanpa Supabase) |
| ribath-masjid-hub | `f2f62dd` | Jadwal Anak dari Laravel, pagar sesi di `apiClient`/`AuthContext` |

Backend dan frontend adalah **satu unit rilis**. Migration menghapus kolom yang dipakai kode backend lama; frontend lama mengirim `guardian_user_id` (bahkan `null`) di Tambah Cepat santri, yang kini ditolak 422.

## Fakta yang sudah diverifikasi (21 Des 2026)

- **Preflight data**: salinan production 21 Des (DB dev `ribath_app_dev`): 7 hubungan wali, 0 tidak valid (school kosong/beda, user hilang/terhapus), 1 milik santri soft-deleted. Migration di dev sukses, 7 baris pivot. Hitungan agregat saja; tidak ada data pribadi yang dicetak.
- **Migration**: transaksi eksplisit di SQLite dan PostgreSQL; gagal di tengah → skema dan data kembali utuh, bisa diulang. Diuji di SQLite dan PostgreSQL 16 terisolasi (`GuardianStudentMigrationTest`, 9 tes).
- **End-to-end sintetis** (DB PostgreSQL baru, backend + frontend branch ini): 21/21 skenario API (dua wali satu anak, satu wali dua anak, pencabutan langsung berlaku pada token yang sama, super_admin tanpa hubungan 404, field lama 422); di browser jadwal tampil per anak, tidak ada request Supabase, dan setelah pencabutan halaman berganti dalam satu putaran verifikasi (≤30 dtk).
- **Supabase lama sudah tidak ada**: host `VITE_SUPABASE_URL` tidak resolve (NXDOMAIN). Klien PWA lama tidak dapat memakai jalur jadwal/hubungan wali Supabase; cache `NetworkFirst` Supabase berumur ≤5 menit dan hanya berisi respons lama dari akun itu sendiri. Karena itu uji Playwright `wali-pwa-cutover.spec.ts` dari plan tidak dibangun: risiko yang ingin ditangkapnya sudah tertutup oleh hilangnya backend lama. Respons Laravel tidak masuk `runtimeCaching` service worker, jadi jadwal privat tidak tersimpan di cache SW.

## Jangan

- **Jangan pakai `deploy.sh --seed`.** Seeder penuh menjalankan `RolePermissionSeeder::syncPermissions()` untuk pengurus dan ustadz (izin yang diubah lewat UI kembali ke bawaan), dapat membuat akun admin bawaan, dan pernah menghasilkan sekolah ganda. Berikan permission baru secara terarah (langkah 5).
- Jangan restore backup lama di atas transaksi yang terjadi setelah rilis.
- Jangan rollback otomatis setelah ada santri dengan lebih dari satu wali (lihat Rollback).

## Langkah cutover (atas instruksi admin)

1. **Merge** PR #3 kedua repo ke `main` — frontend **jangan di-push ke `main` dulu**: push ke `main` frontend = auto-deploy (GitHub Actions). Siapkan merge frontend, push setelah langkah 6.
2. **Preflight production (baca saja, agregat)** di hyperscore-vps, dari release `current` backend: jumlah hubungan dan jumlah yang tidak valid dengan kueri yang sama seperti migration (lihat `up()`). Tidak valid ≠ 0 → **berhenti**, rekonsiliasi diputuskan admin (bukan auto-match nama/kontak).
3. **Maintenance**: `php artisan down --retry=60` di release `current` backend. Mencegah kode lama melayani request selama migration (deploy.sh menjalankan migrate sebelum memindah symlink).
4. **Deploy backend**: `deploy.sh --migrate` (otomatis `pg_dump` ke `backups/` sebelum migrate). Catat nama file backup.
5. **Permission terarah** di release baru: `Permission::firstOrCreate(['name' => 'view-own-child-schedules', 'guard_name' => 'web'])`, berikan ke role `wali_santri` (`givePermissionTo`, bukan `syncPermissions`), lalu `forgetCachedPermissions()`. Cocokkan `guardian_student` count dengan preflight.
6. **Buka**: `php artisan up`. Segera push frontend ke `main` (auto-deploy ±2–4 menit). Selama jendela ini, Tambah Cepat santri dari frontend lama gagal 422 — beri tahu admin pesantren atau jalankan di luar jam kerja.
7. **Smoke test** dengan akun uji terpisah (bukan akun kerja admin): login wali uji yang ditautkan ke santri uji, buka Jadwal Anak, cabut hubungan, pastikan request berikutnya 404; buat santri via Tambah Cepat dengan satu akun wali; terima satu pendaftaran PSB uji bila ada. Hapus data uji sesudahnya.

## Rollback

- **Sebelum ada hubungan jamak** (setiap santri ≤1 wali): `php artisan down`; kembalikan symlink `current` backend ke release sebelumnya **setelah** menjalankan `down()` migration dari release baru (`php artisan migrate:rollback --step=1` di release baru — memulihkan kolom tunggal dari pivot dalam transaksi); kembalikan frontend ke release sebelumnya; `php artisan up`.
- **Sesudah ada hubungan jamak**: `down()` menolak (dengan sengaja) sebelum mengubah apa pun. Jangan kembali ke model kolom tunggal; hentikan penulisan dan rilis perbaikan maju, atau rekonsiliasi yang disetujui admin (wali mana yang dipertahankan per santri).
- Backup `pg_dump` dari langkah 4 hanya untuk bencana, bukan jalur rollback normal: memulihkannya membuang semua transaksi sesudah rilis.
