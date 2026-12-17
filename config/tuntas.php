<?php

return [
    // Prasyarat yang dikuasai lebih lama dari ini diuji ulang dengan angka baru di sesi berikutnya.
    'recheck_after_hours' => (int) env('TUNTAS_RECHECK_AFTER_HOURS', 24),

    // Batas harian mode coba per IP. Menghapus cookie mengulang jatah 3 soal per tamu, tapi tidak mengulang batas jaringan ini.
    'guest_sessions_per_ip_per_day' => (int) env('TUNTAS_GUEST_SESSIONS_PER_IP_PER_DAY', 60),
    'guest_tutor_requests_per_ip_per_day' => (int) env('TUNTAS_GUEST_TUTOR_REQUESTS_PER_IP_PER_DAY', 400),
];
