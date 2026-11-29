<?php

return [
    /*
     * Akun yang boleh memulai penyamaran. Harus super_admin DAN ada di daftar
     * ini — dua syarat, bukan salah satu.
     *
     * Disimpan di .env, bukan di kode: alamat email adalah data pribadi yang
     * tidak layak tersimpan permanen di repositori, dan mengubah siapa yang
     * boleh tidak seharusnya menuntut deploy ulang. Daftar kosong (default)
     * mematikan fitur ini sepenuhnya.
     */
    'allowed_emails' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('IMPERSONATION_ALLOWED_EMAILS', ''))
    ))),

    /*
     * Nama token Sanctum untuk sesi samaran. Dipakai juga sebagai penanda:
     * token dengan nama ini tidak boleh memulai penyamaran baru (anti-rantai).
     */
    'token_name' => 'impersonation-token',
];
