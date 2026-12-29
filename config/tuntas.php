<?php

return [
    // Prasyarat yang dikuasai lebih lama dari ini diuji ulang dengan angka baru di sesi berikutnya.
    'recheck_after_hours' => (int) env('TUNTAS_RECHECK_AFTER_HOURS', 24),

    // Batas harian mode coba per IP. Menghapus cookie mengulang jatah 3 soal per tamu, tapi tidak mengulang batas jaringan ini.
    'guest_sessions_per_ip_per_day' => (int) env('TUNTAS_GUEST_SESSIONS_PER_IP_PER_DAY', 60),
    'guest_tutor_requests_per_ip_per_day' => (int) env('TUNTAS_GUEST_TUTOR_REQUESTS_PER_IP_PER_DAY', 400),

    // Latihan tamu dihapus setelah sekian hari. Halaman privasi menampilkan angka ini.
    'guest_practice_days' => (int) env('TUNTAS_GUEST_PRACTICE_DAYS', 30),

    // Batas pendaftaran akun baru per IP per jam. Cukup untuk satu kelas yang mendaftar bersamaan dari jaringan sekolah.
    'sign_ups_per_ip_per_hour' => (int) env('TUNTAS_SIGN_UPS_PER_IP_PER_HOUR', 60),
];
