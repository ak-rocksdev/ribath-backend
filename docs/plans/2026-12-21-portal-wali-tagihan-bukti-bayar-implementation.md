# Portal Wali Tahap 2: Tagihan dan Bukti Pembayaran Implementation Plan

> **For agentic workers:** Use `executing-plans` or delegated implementation task-by-task. Steps use checkbox syntax. This document does not authorize implementation.

**Goal:** Wali membaca tagihan Laravel dan mengajukan bukti transfer; pengurus memverifikasi sebelum pencatatan.
**Architecture:** Pengajuan privat terpisah dari pembayaran tercatat. Approval memakai writer keuangan Laravel yang sama dengan input manual, dengan transaksi bersama. React beralih dari jalur Supabase hanya untuk fitur ini.
**Tech stack:** Laravel 12, PHP 8.2, Sanctum, Spatie, Pest, PostgreSQL/SQLite; React 18, TypeScript, TanStack Query, Vitest, Playwright.
**Spec:** `ribath-masjid-hub/docs/superpowers/specs/2026-12-21-portal-wali-tagihan-bukti-bayar-spec.md`.

## Global Constraints

- Setelah PR #3 kedua repo di-merge dan plan direview, buat branch implementasi baru dari `main` terbaru di masing-masing repo (usulan `bot/wali-tagihan-bukti-bayar`), bukan dari branch dokumentasi/stage 1. Dua PR implementasi tertaut, satu unit review/rilis. Tidak ada perubahan tahap 1 selain konsumsi kontraknya.
- Laravel-only untuk tahap ini; Sanctum, Spatie, `School::activeOrFail()`, pemeriksaan role, hubungan, tenant dan kepemilikan file di server. Tidak menambah Laravel Policy. Gunakan format API dan pagination repo.
- Satu file JPG/PNG/WebP/PDF maksimal 5 MB; nominal rupiah positif dan tanggal transfer tidak di masa depan. Satu pengajuan pending per tagihan. Pending tidak mengubah saldo, tidak menghasilkan Buku Kas, dan tidak memblokir pencatatan manual.
- Semua test memakai data sintetis, storage terisolasi, SQLite atau PostgreSQL test terpisah. Jangan menjalankan perintah destruktif pada DB dev/production. Jangan log payload privat atau data file. Nama/komentar kode Inggris dan UI Indonesia.

## Kontrak bersama

Semua path di bawah berprefix `/api/v1`. Sukses dan pagination mengikuti envelope Laravel (`data`, `meta`). Urutkan daftar stabil (tanggal terbaru, ID sebagai tie-breaker); dukung `page` dan `per_page` dengan batas server. Gunakan tanggal `YYYY-MM-DD`, jumlah rupiah integer, dan ID tagihan/pengajuan/pembayaran UUID sesuai model. Gunakan 401 untuk sesi tidak valid, 403 untuk role/permission tidak cukup, 404 untuk objek/relasi/tenant yang tidak terlihat, 422 untuk validasi payload, 409 untuk konflik domain. Jangan kirim storage path atau URL publik.

- **Wali:** `GET /wali/children/{student}/bills` → `id`, `fee_label`, `billing_period_start`, `billing_period_end`, `due_date`, `expected_amount`, `paid_amount`, `remaining_amount`, `status`, `has_pending_submission`. `GET /wali/children/{student}/payments` → `id`, `bill_id`, `fee_label`, `amount`, `payment_date`, `payment_method` (hanya pembayaran belum dibatalkan).
- **Wali:** `GET /wali/children/{student}/payment-proof-submissions` → hanya riwayat sendiri. `POST /wali/children/{student}/bills/{bill}/payment-proof-submissions` → multipart `amount`, `payment_date`, `proof`; 201. `GET /wali/children/{student}/payment-proof-submissions/{submission}/proof` → authenticated file, `Cache-Control: private, no-store`. Proyeksi pengirim: `id`, `bill_id`, `amount`, `payment_date`, `status`, `created_at`, `reviewed_at`, `rejection_reason`, `payment_id`, `payment_reversed`.
- **Pengurus:** `GET /payment-proof-submissions?status=pending` (default), dukung filter `approved` dan `rejected`; proyeksi pengirim di atas ditambah identitas Santri/pengirim seperlunya dan sisa tagihan terbaru. `GET /payment-proof-submissions/{submission}/proof`; `POST /payment-proof-submissions/{submission}/approve` tanpa payload; `POST /payment-proof-submissions/{submission}/reject` dengan `reason` wajib, trim, maksimal 500 karakter. Respons keputusan 200 dan proyeksi terbaru; retry keputusan sama tidak mengganti auditor/alasan dan tidak posting ulang, walaupun pembayaran sudah dibatalkan. Keputusan berlawanan 409. Konflik posting saat pending 409 dan pengajuan tetap pending. Pemeriksaan mutasi/duplikat manual tidak boleh dipresentasikan sebagai verifikasi otomatis.

## Review Focus

- Blob dan respons sesi wali lama tidak tampil setelah pergantian akun/anak, revoke, atau request lama yang selesai terlambat (T5).
- Submit paralel, respons jaringan hilang, atau private disk mengembalikan `false` tidak menghasilkan pengajuan ganda, row tanpa file, atau bukti publik (T2).
- Input manual, persetujuan ganda, reject bersamaan, dan pembayaran yang sudah dibatalkan tidak merusak saldo/audit (T3–T4).
- Soft-delete tagihan dan unggahan bersamaan tidak memutus referensi bukti (T4).
- Klien lama, termasuk PWA dengan cache Supabase yang sudah terisi, tidak bisa memakai jalur lama setelah cutover, sementara modul Supabase lain tetap berjalan (T7).

## File map dan urutan

T1–T4 backend: endpoint wali (`routes/api.php`, controller `app/Http/Controllers/Api/Wali/`), model/storage/pengajuan dan endpoint finance (`app/Models/`, `app/Services/Keuangan/`, `app/Http/Controllers/Api/Keuangan/`), permission (`database/seeders/RolePermissionSeeder.php`), test HTTP (`tests/Feature/Wali/` dan `tests/Feature/Keuangan/`). T5–T6 frontend: `src/pages/wali-santri/TagihanPage.tsx`, service di `src/services/api/`, tab di `src/pages/keuangan/tagihan/`, test di `src/test/wali/` dan `src/test/fees/`. T7 lintas repo. Kontrak di atas adalah seam antartask. Semua langkah berikut adalah pekerjaan untuk branch implementasi, bukan checklist selesai saat dokumen ini ditulis.

### T1 — Tagihan dan pembayaran wali read-only (backend)

**Files:** buat `app/Http/Controllers/Api/Wali/ChildFinanceController.php`, `tests/Feature/Wali/ChildFinanceTest.php`; ubah `routes/api.php`.

- [ ] **RED:** `wali_reads_only_linked_child_finance`: uji 401/403/404, akun multi-Santri, dua wali pada satu Santri, lintas sekolah, revoke saat sesi aktif, nonaktif tetap 200 dan soft-deleted 404. Uji keempat status, `remaining_amount` yang benar, riwayat tanpa attachment/internal fields atau pembayaran dibatalkan, pagination, dan tanggal historis.
- [ ] Jalankan `./vendor/bin/pest tests/Feature/Wali/ChildFinanceTest.php`; pastikan gagal pada endpoint belum tersedia.
- [ ] **GREEN:** implement `ChildFinanceController::bills(Request $request, Student $student): JsonResponse` dan `::payments(...)` dengan guard eksplisit seperti tahap 1. Proyeksi pending sementara `false`; T2 menambahkan indikator nyata sebelum rilis. Response privat/no-store.
- [ ] Jalankan ulang suite T1; PASS. Commit slice read-only.

### T2 — Submit, file privat, dan riwayat pengirim (backend)

**Files:** buat migration `create_payment_proof_submissions_table`, `app/Models/PaymentProofSubmission.php`, `app/Services/Keuangan/PaymentProofSubmissionService.php`, `app/Http/Requests/Keuangan/StorePaymentProofSubmissionRequest.php`, `app/Http/Controllers/Api/Wali/ChildPaymentProofSubmissionController.php`, `tests/Feature/Wali/ChildPaymentProofSubmissionTest.php`; ubah `ChildFinanceController.php`, `routes/api.php`. Reuse pola private disk/streaming dari `PaymentProofStorageService`, dengan namespace file pengajuan terpisah.

- [ ] **RED:** `submission_does_not_post`, `rejects_invalid_proof_and_non_payable_bill`, `only_submitter_can_read_proof`, `concurrent_submissions_create_one_pending`. Uji nominal/tanggal/MIME/ukuran, tagihan beda anak/sekolah, status paid/waived, 201 untuk cicilan valid, pending kedua 409, indikator true untuk kedua wali tetapi file/detail hanya pengirim, revoke 404, storage error tidak membuat row, dan cleanup file jika transaksi gagal. Uji file no-store dan loss/retry jaringan (query ulang menemukan pengajuan pertama).
- [ ] Jalankan `./vendor/bin/pest tests/Feature/Wali/ChildPaymentProofSubmissionTest.php`; RED. Jalankan kasus race secara terpisah dengan PostgreSQL test, dua koneksi/request dan fixture yang sudah committed; jangan mengandalkan outer transaction SQLite.
- [ ] **GREEN:** model mencatat `school_id`, `bill_id`, `submitted_by`, nominal/tanggal, path/MIME privat, status `pending/approved/rejected`, reviewer/waktu/alasan dan payment FK nullable unik. Turunkan Santri dari `Bill`, jangan duplikasi input identitas. DB unique untuk `bill_id WHERE status = 'pending'` diuji pada SQLite dan PostgreSQL; migration portable dalam konvensi repo. `submit(Bill $bill, User $submitter, array $data, UploadedFile $proof): PaymentProofSubmission` menyimpan file privat unik tanpa menahan lock; dalam transaksi lock Bill lalu validasi hubungan/kelayakan lagi dan simpan row. Hapus file bila transaksi dipastikan rollback; jangan hapus file yang sudah punya row bila hasil commit tidak pasti. Dokumentasikan cleanup orphan pasca-crash dengan pemeriksaan referensi DB.
- [ ] Jalankan T1+T2 dan race PostgreSQL; PASS. Commit slice pengajuan.

**Gate storage T2:** `config/filesystems.php` menetapkan disk `local` dengan `throw=false`; helper bukti manual saat ini mengabaikan hasil `putFileAs()`. Jangan salin perilaku itu. Assert write `false` **dan** exception sama-sama menghasilkan 5xx tanpa row/pending dan tanpa mengubah saldo; respons sukses hanya setelah write dan commit terkonfirmasi. Uji multipart tepat 5 MiB (5.242.880 byte) via jalur reverse proxy/PHP di T7, bukan hanya Laravel test client.

#### Operasional storage privat (T2)

- Jika cleanup gagal atau hasil commit tidak diketahui, perlakukan file sebagai kandidat rekonsiliasi, bukan langsung dihapus. Jangan mencatat path atau payload di log aplikasi.
- Saat jalur submit ditutup dan request yang sedang berjalan sudah selesai, inventaris **read-only** hanya di disk `local` prefix `payment_proof_submissions/`. Abaikan file berumur kurang dari 24 jam; cocokkan path lengkap dengan `payment_proof_submissions.proof_path` dari database aktif dan ulangi pemeriksaan sebelum tindakan apa pun. Jika database tidak dapat diverifikasi, hentikan.
- Jangan hapus file yang masih direferensikan apa pun status pengajuannya. Kandidat tanpa referensi ditangani admin setelah backup dan persetujuan; tidak ada sweep otomatis atau penghapusan saat deploy.

### T3 — Antrean, approve dan reject (backend)

**Files:** buat `app/Http/Controllers/Api/Keuangan/PaymentProofSubmissionController.php`, `app/Http/Requests/Keuangan/RejectPaymentProofSubmissionRequest.php`, `tests/Feature/Keuangan/PaymentProofReviewTest.php`; ubah `PaymentProofSubmissionService.php`, `app/Services/Keuangan/StudentPaymentService.php`, `RolePermissionSeeder.php`, `routes/api.php`.

- [ ] **RED:** `reviews_only_with_dedicated_permission`, `approval_posts_exactly_once`, `rejection_keeps_balance`, `approval_rechecks_manual_payment`, `rollback_keeps_submission_pending`. Assert 403 untuk permission finance biasa, 404 beda sekolah, file privat untuk reviewer, review tetap berjalan sesudah revoke, alasan wajib, ajukan ulang setelah ditolak, retry/keputusan lawan, hanya satu pemasukan dan bukti masih utuh. Uji cicilan dan lunas serta kegagalan posting/audit yang me-rollback semuanya.
- [ ] Jalankan `./vendor/bin/pest tests/Feature/Keuangan/PaymentProofReviewTest.php`; RED. Siapkan harness race seperti T2 untuk approve–approve, approve–reject, dan approve–manual.
- [ ] **GREEN:** `approve(PaymentProofSubmission $submission, User $reviewer): PaymentProofSubmission`, `reject(PaymentProofSubmission $submission, User $reviewer, string $reason): PaymentProofSubmission`. Lock Bill lalu pengajuan dan baca ulang status; jangan ambil lock dengan urutan kebalikan pada jalur baru. Ekstrak core posting tanpa file ke `StudentPaymentService::recordAgainstLockedBill(Bill $bill, array $data, int $userId): StudentPayment`, hanya untuk transaksi aktif dengan Bill terkunci; panggil dari jalur manual dan approval agar aturan sisa/tagihan/ledger tidak bercabang. Bentuk transfer dari data pengajuan, reviewer sebagai konfirmator. Jangan salin file ke lampiran pembayaran manual atau menjalankan I/O file pasca-commit untuk approve. Gunakan permission khusus; grant ke pengurus yang ditunjuk, jangan memperluas role biasa secara diam-diam. Audit/event yang bergantung commit jangan bocor jika rollback.
- [ ] Jalankan suite T3, race PostgreSQL dan `./vendor/bin/pest tests/Feature/Keuangan/StudentPaymentTest.php`; PASS. Commit slice review.

### T4 — Pembatalan dan guard hapus tagihan (backend)

**Files:** ubah `app/Http/Controllers/Api/Keuangan/BillController.php`, proyeksi pengajuan, `tests/Feature/Keuangan/PaymentProofReviewTest.php` dan `tests/Feature/Wali/ChildPaymentProofSubmissionTest.php`.

- [ ] **RED:** `reversal_preserves_approval_and_private_evidence` (saldo/Buku Kas kembali, pembayaran hilang dari riwayat aktif, `payment_reversed=true`, replay approve tidak posting, file tetap bisa dibaca oleh pihak berhak); `bill_with_any_submission_cannot_be_deleted` untuk pending/approved/rejected, dan kontrol tanpa pengajuan. Uji submit–delete PostgreSQL: hanya satu jalur berhasil; tidak boleh ada pengajuan pada tagihan terhapus.
- [ ] **RED:** tambah race manual–delete di PostgreSQL: bila pembayaran menang, hapus 409; bila hapus menang, pencatatan gagal tanpa ledger.
- [ ] Jalankan suite terkait; RED. **GREEN:** proyeksikan pembatalan dari `StudentPayment` termasuk soft-deleted, tanpa mengubah status persetujuan. Ambil ulang Bill memakai lock yang sama dari jalur submit/posting, lalu cek tenant, pengajuan dan guard lama `payments()->exists()` di dalam lock, bukan pada route binding yang bisa stale. Pastikan pembatalan dan approval bisa berjalan bersamaan tanpa mengunci payment lama dari jalur approve.
- [ ] Jalankan ulang T1–T4, `./vendor/bin/pest tests/Feature/Keuangan`, dan race PostgreSQL; PASS. Commit slice audit.

### T5 — Halaman Tagihan Wali di React

**Files:** ubah `src/pages/wali-santri/TagihanPage.tsx`, `src/test/wali/TagihanPage.test.tsx` dan `src/test/wali/waliPagesErrorState.test.tsx` bila terdampak; buat `src/services/api/waliFinanceService.ts` dan `src/hooks/useWaliFinance.ts`; hapus `src/components/finance/PaymentProofUpload.tsx` setelah pengganti terpakai.

- [ ] **RED:** test interaksi satu/banyak anak, status dan nominal, nonaktif, page switching, empty vs error/retry, cicilan multipart, indikator pending milik wali lain tanpa file, detail/alasan sendiri dan ajukan ulang. Uji 404 setelah revoke, tab kembali aktif, offline/error validasi, request lama tidak muncul kembali setelah ganti akun/anak, dan revoke URL blob saat unmount/ganti scope. Test tidak melakukan call Supabase.
- [ ] Jalankan `npx vitest run src/test/wali/TagihanPage.test.tsx src/test/wali/waliPagesErrorState.test.tsx`; RED. **GREEN:** service mengikuti kontrak API (Bearer dan multipart, jangan set boundary manual), helper authenticated blob untuk file. Scope TanStack QK ke akun/sekolah bila tersedia/anak, batalkan dan bersihkan query serta file pada scope berubah, revalidasi dengan pola tahap 1, invalidasi bill/submission setelah upload. Bila POST tidak pasti berhasil, refresh sebelum mendorong upload ulang. Jangan masukkan data ke PWA/offline cache.
- [ ] Jalankan suite wali `npx vitest run src/test/wali`; PASS. Commit slice portal.

### T6 — Antrean verifikasi Pengurus di React

**Files:** ubah `src/pages/keuangan/tagihan/index.tsx`; buat `src/pages/keuangan/tagihan/components/PaymentProofReviewTab.tsx`, `src/services/api/paymentProofReviewService.ts`, `src/test/fees/PaymentProofReviewTab.test.tsx`; hapus `src/components/finance/PaymentProofReview.tsx` yang tidak direferensikan.

- [ ] **RED:** queue loading/empty/error, permission visibility, status filter/pagination, file privat, approve setelah pengurus menyatakan sudah mencocokkan mutasi/riwayat, reject reason wajib, 409 saldo berubah tetap pending, dan invalidasi daftar/bill/payment setelah keputusan. Pastikan tab dan API pencatatan manual tetap berjalan.
- [ ] Jalankan `npx vitest run src/test/fees/PaymentProofReviewTab.test.tsx`; RED. **GREEN:** tab permission-gated, service sesuai kontrak, tombol submit terkunci saat request, refresh setelah konflik dan jangan memberi status sukses palsu. Terapkan guard cache/file seperti T5.
- [ ] Jalankan `npx vitest run src/test/fees src/test/wali` dan `npm run build`; PASS. Periksa import legacy yang relevan dengan `git grep`; jangan hapus konsumen lain hanya karena tabelnya sama. Commit slice review UI.

### T7 — Uji end-to-end dan release gate

**Files:** buat `tests/portal-wali-finance.spec.ts` di frontend dan runbook `docs/plans/portal-wali-finance-cutover.md` di backend pada branch implementasi.

- [ ] Tambahkan E2E dua akun wali pada satu Santri + reviewer: unggah cicilan, wali lain melihat pending tanpa bukti, pengurus menolak, ajukan ulang, approve, verifikasi satu StudentPayment/satu Buku Kas via pembacaan API pengurus serta saldo wali. Uji kebocoran cache ketika ganti akun dan regresi Jadwal Anak. Jalankan `npx playwright test tests/portal-wali-finance.spec.ts` dengan backend/storage/test DB terisolasi; simpan hasil run. Jalankan full suite kedua repo, Pint check pada PHP yang berubah, dan build frontend sebelum membuka dua PR tertaut.
- [ ] Rehearsal cutover: inventaris `finance_tagihan`, `payment_proofs`, file/policy, job generator lama, report/dashboard/export dan klien PWA lama; petakan mana yang dimiliki portal ini versus konsumen bersama. Siapkan freeze yang spesifik, backup data/file, catatan rekonsiliasi tagihan buka dan bukti pending, dan sign-off pengurus. Jangan memakai data produksi dalam artefak pengujian atau mencetaknya ke log/chat.
- [ ] Dengan data sintetis, buktikan versi lama gagal membaca/menulis jalur yang digantikan setelah freeze/cutover, termasuk URL bukti legacy, sementara modul bersama yang tidak bermigrasi tetap berfungsi. Uji upgrade dari PWA lama yang sudah memuat tagihan dan bukti: `vite.config.ts` memakai cache `supabase-api-v4` (NetworkFirst) dan `supabase-storage-v4` (CacheFirst). Seed entri legacy, uji offline dan setelah ganti sesi, lalu verifikasi strategi retirement tidak menyajikan ulang entri fitur ini atau menghapus cache modul lain secara global. Penolakan server saja bukan bukti cache klien sudah aman; jangan janjikan remote wipe data yang pernah dilihat/disalin. Jika versi lama atau cache fitur belum bisa ditangani, atau rekonsiliasi belum tuntas, tahan cutover dan eskalasi; tidak ada fallback aktif Supabase.
- [ ] Rehearsal rollback sebelum dan sesudah ada pengajuan/posting baru: bekukan penulisan, backup, pertahankan audit, file dan saldo, rekonsiliasi sebelum membuka jalur lagi. Jangan down-migrate data baru atau menjalankan kedua jalur tulis. Catat bukti run dan gate yang masih tertahan. Commit E2E dan runbook; deploy hanya dengan instruksi eksplisit.
