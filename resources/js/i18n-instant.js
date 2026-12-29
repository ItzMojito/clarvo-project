// Instant client-side ID <-> EN UI text swap so language switching has 0ms perceived delay
// while Livewire persists the session locale and syncs dynamic server strings in the background.

const EXACT_PAIRS = [
    // Common navigation & chrome
    ['Paham dulu, baru lanjut.', 'Understand first, then move on.'],
    ['Kembali ke Beranda Clarvo', 'Back to Clarvo Home'],
    ['Utama', 'Primary'],
    ['Ruang Belajar', 'Workspace'],
    ['Dasbor Guru', 'Teacher Dashboard'],
    ['Cakupan Soal', 'Problem Scope'],
    ['Cakupan soal', 'Problem scope'],
    ['Tentang', 'About'],
    ['Tentang Clarvo', 'About Clarvo'],
    ['Bahasa', 'Language'],
    ['Keluar', 'Sign out'],
    ['Keluar atau ganti akun', 'Sign out or switch account'],
    ['Buka menu navigasi', 'Open navigation menu'],
    ['Pilihan akun', 'Account options'],
    ['Cara kerja', 'How it works'],
    ['Tanya jawab', 'Questions'],
    ['Masuk', 'Sign in'],
    ['Daftar', 'Sign up'],
    ['Anonim', 'Anonymous'],
    ['Simulasi', 'Simulation'],
    ['Tamu', 'Guest'],
    ['Guru', 'Teacher'],
    ['Pengajar', 'Instructor'],
    ['Kode sumber (AGPL-3.0)', 'Source code (AGPL-3.0)'],

    // Landing hero & preview card
    ['Bukan sekadar jawaban instan.', 'Not just instant answers.'],
    [
        'Clarvo membimbingmu memecahkan soal langkah demi langkah, melacak konsep prasyarat yang terlewat, memeriksa matematika secara simbolik dengan SymPy, dan mengunci langkah berikutnya hingga kamu benar-benar mandiri.',
        'Clarvo guides you step by step, traces missed prerequisite concepts backward, verifies algebra with SymPy, and keeps the next step locked until you master it independently.',
    ],
    ['Daftar sekarang', 'Sign up now'],
    ['Masuk ke akun', 'Sign in'],
    ['Coba', 'Try'],
    ['Membuka...', 'Opening...'],
    ['Coba dulu (3 soal)', 'Try free (3 problems)'],
    [
        'Mau coba dulu tanpa daftar? Bisa dipakai untuk 3 soal pertama.',
        'Want to try it first? You get 3 problems without signing in.',
    ],
    ['Simulasi ruang belajar', 'Workspace preview'],
    ['Sebelum memfaktorkan', 'Before factoring'],
    [
        ', cari dua bilangan bulat dengan hasil kali +6 dan hasil jumlah −5.',
        ', find two integers whose product is +6 and sum is −5.',
    ],
    ['Target skor ≥ 0,85', 'Target score ≥ 0.85'],
    ['Aturan bilangan bulat bertanda', 'Signed-integer rules'],
    ['0,89 (tuntas)', '0.89 (passed)'],
    ['Kunci jawaban ditahan di dalam kode', 'Answer key locked in backend'],
    ['SymPy · Nilai penguasaan', 'SymPy · Mastery score'],
    ['Lihat selengkapnya', 'Explore Clarvo'],
    ['Gulir ke pilihan akun', 'Scroll down to account options'],

    // Landing account options
    ['Pilih cara kamu memakai Clarvo', 'Choose how you use Clarvo'],
    [
        'Berlatih bersama kelas, memantau kelas sebagai guru, atau belajar sendiri.',
        'Practise with your class, follow a class as a teacher, or learn on your own.',
    ],
    ['Siswa', 'Student'],
    ['Kode kelas, tanpa nama asli', 'Class code, no real name'],
    [
        'Untuk pelajar SMP, SMA, dan mahasiswa yang berlatih bersama kelas.',
        'For secondary-school and university learners who practise with a class.',
    ],
    ['Kode pelajar anonim, misalnya S06', 'Anonymous learner code, for example S06'],
    ['Teks jawabanmu tidak pernah disimpan', 'Your answer text is never stored'],
    [
        'Guru diberi tanda setelah tiga kali salah di uji mandiri',
        'Your teacher sees a flag after three missed self-checks',
    ],
    ['Daftar sebagai siswa', 'Sign up as a student'],
    ['Satu dasbor untuk kelasmu', 'One dashboard for your class'],
    [
        'Lihat langkah, konsep terlemah, dan pelajar yang butuh bantuan tanpa mengoreksi satu per satu.',
        "See each learner's step, weakest concept and who needs help, without grading by hand.",
    ],
    ['Dasbor guru dan ruang belajar', 'Teacher dashboard and the learning space'],
    ['Konsep terlemah dan jumlah petunjuk tiap pelajar', 'Weakest concept and hints used per learner'],
    ['Tanda otomatis untuk pelajar yang butuh bimbingan', 'Learners who need guidance are flagged automatically'],
    ['Daftar sebagai guru', 'Sign up as a teacher'],
    ['Latihan pribadi tanpa kelas', 'Private practice, no class'],
    ['Untuk belajar sendiri atau bersiap menghadapi ujian.', 'For practising on your own or preparing for an exam.'],
    ['Tidak perlu kode kelas', 'No class code needed'],
    ['Tidak pernah muncul di dasbor guru', 'Never shown on a teacher dashboard'],
    ['Bimbingan dan skor penguasaan yang sama', 'Same guidance and mastery score'],
    ['Daftar individual', 'Sign up individually'],

    // Landing how it works
    ['AI menjelaskan, aturan pasti yang menilai', 'AI explains, exact rules decide'],
    [
        'Empat cara Clarvo memastikan kamu menguasai konsep, bukan menyalin solusi.',
        'Four ways Clarvo makes sure you master a concept instead of copying a solution.',
    ],
    ['Lacak prasyarat mundur', 'Backward prerequisite trace'],
    [
        'Mendeteksi bila kesulitanmu berasal dari konsep dasar sebelumnya, misalnya aturan tanda bilangan bulat.',
        'Detects when a struggle comes from an earlier concept, such as signed-integer rules.',
    ],
    ['Tangga tiga petunjuk', 'Three-step hint ladder'],
    [
        'Memberi petunjuk bertahap yang memancing cara berpikir tanpa pernah membocorkan kunci jawaban.',
        'Gives hints one step at a time that prompt your thinking, without ever revealing the answer key.',
    ],
    ['Pemeriksaan simbolik SymPy', 'SymPy symbolic checking'],
    [
        'Memeriksa kesetaraan aljabar dan bentuk faktor yang diminta secara pasti, bukan tebakan AI.',
        'Checks algebraic equivalence and the requested factor form exactly, not by an AI guess.',
    ],
    ['Target skor mandiri 0,85', 'Unaided target score 0.85'],
    [
        'Membuka langkah berikutnya hanya setelah kamu menjawab soal dengan angka baru tanpa bantuan.',
        'Opens the next step only after you answer a problem with new numbers without help.',
    ],

    // Landing FAQ
    ['Yang paling sering ditanyakan', 'What teachers and learners ask first'],
    [
        'Jawaban singkat tentang kunci jawaban, penilaian, privasi, dan pemakaian tanpa internet.',
        'Short answers about answers, grading, privacy and offline use.',
    ],
    ['Apakah Clarvo memberi jawaban akhir?', 'Does Clarvo give the final answer?'],
    [
        'Tidak. Tutor memberi petunjuk bertahap dan ulasan singkat, lalu soal baru dengan angka berbeda. Kunci jawaban tidak pernah dikirim ke AI dan tidak ditampilkan kepadamu.',
        'No. The tutor gives step-by-step hints and a short review, then a new problem with different numbers. The answer key is never sent to the AI and never shown to you.',
    ],
    ['Siapa yang memeriksa jawabanku?', 'Who checks my answer?'],
    [
        'SymPy, pustaka matematika simbolik, memeriksa apakah jawabanmu setara dan sudah dalam bentuk yang diminta. AI (Gemini, opsional) hanya menyusun ulang kalimat umpan balik, dan saringan isSafe() menolak kalimat yang menambahkan angka atau bentuk jawaban yang tidak ada di pesan Clarvo.',
        'SymPy, a symbolic maths library, checks whether your answer is equivalent and in the requested form. The AI (Gemini, optional) only rewords the feedback, and the isSafe() filter rejects any reply that adds numbers or answer forms Clarvo did not write.',
    ],
    ['Kapan langkah berikutnya terbuka?', 'When does the next step open?'],
    [
        'Saat nilai penguasaan mencapai target 0,85. Hanya jawaban mandiri tanpa petunjuk yang dihitung. Konsep yang dikuasai lebih dari sehari lalu diuji ulang dengan angka baru di sesi berikutnya.',
        'When your mastery score reaches 0.85. Only answers given without a hint count. A concept mastered more than a day ago is checked again with new numbers in your next session.',
    ],
    ['Apa yang dilihat guru?', 'What does the teacher see?'],
    [
        'Kode pelajar, soal yang sedang dikerjakan, langkah saat ini, konsep terlemah, jumlah petunjuk, dan tanda perlu bantuan. Guru tidak melihat teks jawabanmu. Pelajar mode individual tidak pernah muncul di dasbor guru.',
        'The learner code, the current problem and step, the weakest concept, the number of hints, and a needs-help flag. Teachers do not see your answer text. Individual learners never appear on a teacher dashboard.',
    ],
    ['Apakah jawabanku disimpan?', 'Is my answer stored?'],
    [
        'Teks jawaban tidak disimpan. Clarvo hanya mencatat hasil benar atau salah dan perubahan penguasaan. Percakapan dengan tutor hilang saat halaman ditutup. Pendaftaran individual menyimpan nama panggilan dan email.',
        'Your answer text is not stored. Clarvo only records whether it was right and how your mastery changed. The tutor conversation is gone when you close the page. Individual sign-up stores a nickname and an email.',
    ],
    ['Topik apa saja yang didukung?', 'Which topics are supported?'],
    [
        'Persamaan kuadrat dalam enam langkah, serta persamaan linear, modulus, pembagian bersisa, dan rumus dasar seperti persen, Pythagoras, luas, akar, dan pangkat.',
        'Quadratic equations in six steps, plus linear equations, modulo, division with remainder, and basic formulas such as percentages, Pythagoras, area, square roots and powers.',
    ],
    ['Bisakah dipakai tanpa internet?', 'Does it work without internet?'],
    [
        'Bisa, bila Clarvo dijalankan di satu laptop, misalnya di kelas. Pemeriksaan SymPy berjalan di laptop itu. Tanpa internet, hanya penyusunan ulang kalimat oleh Gemini yang tidak aktif, dan umpan balik tetap tampil.',
        'Yes, when Clarvo runs on one laptop, for example in a classroom. SymPy checking runs on that laptop. Without internet only the Gemini rewording is off, and feedback still appears.',
    ],

    // Workspace start screen & trial limit
    ['Ruang belajar · Tutor matematika Sokratik', 'Workspace · Socratic math tutor'],
    ['Masukkan soal matematika', 'Enter a math problem'],
    [
        'Mendukung persamaan kuadrat, persamaan linear, modulus, hasil bagi, dan rumus dasar lain dengan bimbingan Sokratik serta verifikasi SymPy.',
        'Supports quadratic equations, linear equations, modulo, division, and core formulas with Socratic guidance and SymPy verification.',
    ],
    ['Mulai sesi belajar', 'Start learning session'],
    ['Simulasi Ruang Belajar Guru', 'Teacher Workspace Simulation'],
    [
        'Mode coba bisa dipakai untuk 3 soal dulu tanpa akun. Setelahnya, masuk atau daftar untuk lanjut.',
        'Trial mode lets you work on up to 3 problems without signing in. Sign in afterward to continue.',
    ],
    [
        'Ruang latihan ini sepenuhnya pribadi: tanpa kode kelas, dan sesimu tidak muncul di daftar pantauan kelas mana pun.',
        'This practice space is completely private: no class code is needed, and your sessions never appear on any teacher dashboard.',
    ],
    [
        'Coba pengalaman belajar Sokratik sebagai simulasi. Percobaan simulasi ini bersifat privat dan tidak mengotori daftar pantauan kelas.',
        'Experience Socratic tutoring in simulation mode. Simulation runs remain private and never pollute class monitoring logs.',
    ],
    [
        'Identitasmu dijaga sebagai kode anonim. Teks jawaban dan percakapan tidak pernah disimpan ke server.',
        'Your identity stays behind an anonymous code. Your written answers and chat messages are never saved to the server.',
    ],
    ['Masuk untuk lanjut latihan', 'Sign in to keep practicing'],
    [
        'Jatah 3 soal di mode coba sudah terpakai. Masuk ke akunmu atau daftar dulu supaya bisa lanjut ke soal berikutnya.',
        'You have used 3 problems in trial mode. Sign in or create an account to keep solving and save your progress.',
    ],
    ['Buat akun baru', 'Create account'],
    ['Masukkan soal', 'Enter problem'],
    [
        'contoh: x^2 - 5x + 6 = 0, 17 mod 5, 19 / 4, atau 2x + 6 = 14',
        'e.g. x^2 - 5x + 6 = 0, 17 mod 5, 19 / 4, or 2x + 6 = 14',
    ],
    ['Tampilkan atau sembunyikan keyboard matematika', 'Show or hide math keyboard'],
    ['Pemfaktoran', 'Factoring'],
    ['Kalau semua suku habis dibagi bilangan yang sama, bagi dulu. Lalu cari dua bilangan yang hasil kalinya sama dengan konstanta dan jumlahnya sama dengan koefisien x.', 'If every term divides by the same number, divide first. Then find two numbers whose product is the constant and whose sum is the coefficient of x.'],
    ['Satu variabel', 'One variable'],
    ['Kumpulkan suku x di satu sisi dan bilangan di sisi lain. Lakukan hal yang sama di kedua sisi.', 'Collect the x terms on one side and the numbers on the other. Do the same thing to both sides.'],
    ['Pembagian dan modulo', 'Division and modulo'],
    ['Hasil bagi dan sisa', 'Quotient and remainder'],
    ['Hitung berapa kali pembagi muat di bilangan itu. Yang tersisa adalah sisa pembagian.', 'Count how many times the divisor fits into the number. What is left over is the remainder.'],
    ['Persen', 'Percent'],
    ['Bagian dari seratus', 'Parts of a hundred'],
    ['Persen berarti per seratus. Ubah dulu persennya menjadi pecahan, lalu kalikan dengan bilangannya.', 'Percent means per hundred. Turn the percentage into a fraction first, then multiply it by the number.'],
    ['Geometri dasar', 'Basic geometry'],
    ['Luas dan Pythagoras', 'Area and Pythagoras'],
    ['Gambar bangunnya dan tulis ukuran yang diketahui. Setelah itu, pilih rumus yang cocok.', 'Draw the shape and write down the sizes you know. Then choose the formula that fits.'],
    ['Akar dan pangkat', 'Roots and powers'],
    ['Perkalian berulang', 'Repeated multiplication'],
    ['Pangkat adalah perkalian berulang. Akar kuadrat mencari bilangan yang dikalikan dengan dirinya sendiri.', 'A power is repeated multiplication. A square root asks which number was multiplied by itself.'],
    ['Hapus', 'Clear'],
    ['Foto soal', 'Photo'],
    ['Segera hadir', 'Coming soon'],
    ['Foto soal belum tersedia', 'Photos are not available yet'],
    ['Nanti kamu bisa memotret soal dari buku. Clarvo menuliskannya ke kotak di atas, lalu kamu memeriksanya sebelum mulai.', 'Later you can take a photo of a problem in your book. Clarvo writes it in the box above, and you check it before you start.'],
    ['Belum punya soal?', 'Need a problem?'],
    ['Pilih topik, baca idenya, lalu ambil satu soal.', 'Choose a topic, read the idea, then pick a problem.'],
    ['Mudah', 'Easy'],
    ['Sedang', 'Medium'],
    ['Sulit', 'Hard'],
    ['Pakai soal', 'Use this'],
    ['25% dari 80', '25% of 80'],
    ['luas persegi panjang 8 x 5', 'rectangle area 8 x 5'],
    ['Mulai belajar', 'Start learning'],
    ['Menyiapkan ruang belajar...', 'Preparing workspace...'],
    [
        'Kunci jawaban tidak pernah dikirimkan ke AI maupun ditampilkan sebelum tuntas.',
        'Answer keys are never sent to AI or shown before mastery.',
    ],
    ['Daftar soal yang didukung', 'Supported problem types'],

    // Workspace active session
    ['Ganti soal', 'Change problem'],
    ['Langkah', 'Step'],
    ['dari', 'of'],
    ['Tahapan Penyelesaian', 'Solution steps'],
    ['Cek prasyarat', 'Check prerequisite'],
    ['Angka baru', 'New numbers'],
    ['Uji mandiri 1', 'Self-check 1'],
    ['Uji mandiri 2', 'Self-check 2'],
    ['Tulis bentuk faktor', 'Write factor form'],
    ['Faktorkan soal baru', 'Factor new one'],
    ['Cari akar', 'Find the roots'],
    ['Soal transfer', 'Transfer problem'],
    ['Terpandu', 'Guided'],
    ['aturan tanda', 'sign rules'],
    ['angka baru', 'new numbers'],
    ['bentuk faktor', 'factor form'],
    ['faktor baru', 'new factors'],
    ['nilai x', 'values of x'],
    ['evaluasi mandiri', 'independent check'],
    ['Selesai', 'Done'],
    ['Sekarang', 'Now'],
    ['Terkunci', 'Locked'],
    ['Bimbingan Sokratik', 'Socratic guidance'],
    ['Tutor Clarvo:', 'Clarvo Tutor:'],
    ['Jawabanmu:', 'Your answer:'],
    ['Ulasan singkat', 'Quick review'],
    ['penyegaran konsep', 'concept refresher'],
    ['Lanjutkan dengan angka baru', 'Continue with new numbers'],
    ['Menyiapkan soal...', 'Preparing item...'],
    ['✓ Sesi Tuntas', '✓ Session Complete'],
    ['nilai penguasaan tercapai', 'target score reached'],
    [
        'Selamat! Kamu menyelesaikan seluruh tahapan dan soal transfer secara mandiri.',
        'Well done! You completed every step and the transfer problem independently.',
    ],
    ['Jawaban akhir soalmu', 'Final answer to your problem'],
    [
        'Semua pembuktian dikerjakan mandiri tanpa bocoran kunci jawaban.',
        'All checks were solved independently without answer spoilers.',
    ],
    ['Masuk untuk soal berikutnya', 'Sign in for more problems'],
    ['Coba Soal Baru', 'Try New Problem'],
    ['Lihat Dasbor Guru', 'View Teacher Dashboard'],
    ['Jawabanmu atau Tanya Tutor AI', 'Your answer or Ask AI Tutor'],
    ['Periksa', 'Check'],
    ['Memeriksa...', 'Checking...'],
    ['Petunjuk', 'Hint'],
    ['Memuat...', 'Loading...'],
    ['Jawaban akhir tidak pernah ditampilkan.', 'Final answers are never revealed.'],
    ['Penguasaanmu', 'Your Mastery'],
    ['Target skor 0,85', 'Target score 0.85'],
    ['Target nilai penguasaan 0,85', 'Target score 0.85'],
    ['Garis kuning = target skor', 'Yellow line ='],
    [
        '. Hanya jawaban mandiri yang sudah diperiksa yang menaikkan skor.',
        'target score. Only checked independent answers raise this score.',
    ],
    ['Petunjuk digunakan', 'Hints used'],

    // Concepts & math keyboard
    ['Aturan tanda bilangan bulat', 'Signed integer rules'],
    ['Hasil kali & jumlah bilangan', 'Integer product & sum'],
    ['Pemfaktoran trinomial', 'Factoring trinomials'],
    ['Persamaan kuadrat', 'Quadratic equations'],
    ['Persamaan linear', 'Linear equations'],
    ['Modulus (sisa bagi)', 'Modulo (remainder)'],
    ['Pembagian & hasil bagi', 'Division & quotient'],
    ['Rumus & aritmetika dasar', 'Core formulas & arithmetic'],
    ['Matematika', 'Mathematics'],
    ['% dari', '% of'],
    ['luas pp', 'rect area'],
    ['Tutup', 'Close'],
    ['Keyboard matematika bawaan', 'Built-in math keyboard'],
    ['Tutup keyboard matematika', 'Close math keyboard'],

    // Teacher dashboard
    ['Dasbor guru · Pemantauan nilai penguasaan', 'Teacher dashboard · Mastery score monitoring'],
    ['Pemantauan kemajuan kelas', 'Class progress monitor'],
    ['Total pelajar', 'Total learners'],
    ['Perlu bantuan', 'Needs help'],
    ['Sedang belajar', 'In progress'],
    ['Tuntas mandiri', 'Completed'],
    [
        'Skor penguasaan di bawah 0,85 menahan langkah berikutnya. Rasio petunjuk > 1 menandakan pelajar bergantung pada bantuan.',
        'Mastery score below 0.85 keeps the next step locked. Hint ratio > 1 indicates hint dependency.',
    ],
    ['Cari kode pelajar', 'Search learner code'],
    ['Cari kode (misal: S02)', 'Search code (e.g. S02)'],
    ['Filter status pelajar', 'Filter learner status'],
    ['Semua', 'All'],
    ['Aktif', 'Active'],
    ['Tuntas', 'Completed'],
    ['Tidak ada data pelajar pada filter ini.', 'No learners match this filter.'],
    ['Ubah kata kunci pencarian atau pilih filter "Semua".', 'Change your search query or select the "All" filter.'],
    ['Pelajar', 'Learner'],
    ['Soal aktif', 'Active problem'],
    ['Soal dan langkah', 'Problem and step'],
    ['Konsep terlemah', 'Weakest concept'],
    ['Petunjuk (per langkah)', 'Hints (per step)'],
    ['Aktivitas terakhir', 'Last activity'],
    ['Aman', 'Safe'],
];

const ID_TO_EN = new Map();
const EN_TO_ID = new Map();

for (const [idText, enText] of EXACT_PAIRS) {
    if (!ID_TO_EN.has(idText)) ID_TO_EN.set(idText, enText);
    if (!EN_TO_ID.has(enText)) EN_TO_ID.set(enText, idText);
}

const REGEX_TO_EN = [
    [/^Mode coba · Sisa (\d+\/\d+) soal$/, 'Trial · $1 problems left'],
    [/^Mode coba · Soal (\d+\/\d+)$/, 'Trial · Problem $1'],
    [/^Batas mode coba \((\d+\/\d+) soal\)$/, 'Trial limit reached ($1)'],
    [/^Batas mode coba tercapai \((\d+\/\d+) soal\)$/, 'Trial limit reached ($1 problems)'],
    [/^Daftar sesi pelajar \((\d+)\)$/, 'Learner sessions ($1)'],
    [/^Anonim · Kode ([^\s]+) \((.+)\)$/, 'Anonymous · Code $1 ($2)'],
    [/^Kode ([A-Z0-9_-]+)$/, 'Code $1'],
    [/^Guru · (.+)$/, 'Teacher · $1'],
    [/^Soalmu · (.+)$/, (_, topic) => `Your problem · ${ID_TO_EN.get(topic) ?? topic}`],
    [/^Langkah (\d+\/\d+)$/, 'Step $1'],
    [/^Progres langkah (\d+) dari (\d+)$/, 'Step progress $1 of $2'],
    [/^0,85$/, '0.85'],
    [/^(\d),(\d{2})$/, '$1.$2'],
];

const REGEX_TO_ID = [
    [/^Trial · (\d+\/\d+) problems left$/, 'Mode coba · Sisa $1 soal'],
    [/^Trial · Problem (\d+\/\d+)$/, 'Mode coba · Soal $1'],
    [/^Trial limit reached \((\d+\/\d+)\)$/, 'Batas mode coba ($1 soal)'],
    [/^Trial limit reached \((\d+\/\d+) problems\)$/, 'Batas mode coba tercapai ($1 soal)'],
    [/^Learner sessions \((\d+)\)$/, 'Daftar sesi pelajar ($1)'],
    [/^Anonymous · Code ([^\s]+) \((.+)\)$/, 'Anonim · Kode $1 ($2)'],
    [/^Code ([A-Z0-9_-]+)$/, 'Kode $1'],
    [/^Teacher · (.+)$/, 'Guru · $1'],
    [/^Your problem · (.+)$/, (_, topic) => `Soalmu · ${EN_TO_ID.get(topic) ?? topic}`],
    [/^Step (\d+\/\d+)$/, 'Langkah $1'],
    [/^Step progress (\d+) of (\d+)$/, 'Progres langkah $1 dari $2'],
    [/^0\.85$/, '0,85'],
    [/^(\d)\.(\d{2})$/, '$1,$2'],
];

const originalByNode = new WeakMap();
const originalByAttr = new WeakMap();

function translateString(trimmed, targetLang) {
    if (!trimmed) return null;
    const map = targetLang === 'en' ? ID_TO_EN : EN_TO_ID;
    const direct = map.get(trimmed);
    if (direct !== undefined) return direct;

    const rules = targetLang === 'en' ? REGEX_TO_EN : REGEX_TO_ID;
    for (const [pattern, replacement] of rules) {
        if (pattern.test(trimmed)) {
            return trimmed.replace(pattern, replacement);
        }
    }
    return null;
}

function updateDocumentTitle(targetLang) {
    const path = window.location.pathname;
    if (path.startsWith('/workspace')) {
        document.title = targetLang === 'en' ? 'Clarvo · Workspace' : 'Clarvo · Ruang Belajar';
    } else if (path.startsWith('/teacher')) {
        document.title = targetLang === 'en' ? 'Clarvo · Teacher Dashboard' : 'Clarvo · Dasbor Guru';
    } else {
        document.title =
            targetLang === 'en'
                ? 'Clarvo · Understand first, then move on.'
                : 'Clarvo · Paham dulu, baru lanjut.';
    }
}

export function applyInstantLocaleSwap(targetLang) {
    const prevLang = document.documentElement.dataset.clarvoLang === 'en' ? 'en' : 'id';

    document.documentElement.lang = targetLang;
    document.documentElement.dataset.clarvoLang = targetLang;
    updateDocumentTitle(targetLang);

    if (!document.body) return;

    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, {
        acceptNode(node) {
            const parent = node.parentElement;
            if (!parent) return NodeFilter.FILTER_REJECT;
            const tag = parent.tagName;
            if (tag === 'SCRIPT' || tag === 'STYLE' || tag === 'TEXTAREA' || tag === 'NOSCRIPT') {
                return NodeFilter.FILTER_REJECT;
            }
            if (parent.closest('[data-locale], [data-lang-select]')) {
                return NodeFilter.FILTER_REJECT;
            }
            return node.nodeValue && node.nodeValue.trim().length > 0
                ? NodeFilter.FILTER_ACCEPT
                : NodeFilter.FILTER_SKIP;
        },
    });

    const textNodes = [];
    let current = walker.nextNode();
    while (current) {
        textNodes.push(current);
        current = walker.nextNode();
    }

    for (const node of textNodes) {
        const raw = node.nodeValue;
        const saved = originalByNode.get(node);
        if (saved && saved.lang === targetLang) {
            node.nodeValue = saved.raw;
            continue;
        }

        const leading = raw.match(/^\s*/)?.[0] ?? '';
        const trailing = raw.match(/\s*$/)?.[0] ?? '';
        const trimmed = raw.trim();
        const translated = translateString(trimmed, targetLang);
        if (translated !== null) {
            if (!saved) {
                originalByNode.set(node, { lang: prevLang, raw });
            }
            node.nodeValue = `${leading}${translated}${trailing}`;
        }
    }

    document.querySelectorAll('[placeholder], [title], [aria-label]').forEach((el) => {
        if (el.closest('[data-locale]')) return;
        for (const attr of ['placeholder', 'title', 'aria-label']) {
            const val = el.getAttribute(attr);
            if (!val) continue;
            let savedMap = originalByAttr.get(el);
            if (savedMap && savedMap[attr]?.lang === targetLang) {
                el.setAttribute(attr, savedMap[attr].val);
                continue;
            }
            const translated = translateString(val.trim(), targetLang);
            if (translated !== null) {
                if (!savedMap) {
                    savedMap = {};
                    originalByAttr.set(el, savedMap);
                }
                if (!savedMap[attr]) {
                    savedMap[attr] = { lang: prevLang, val };
                }
                el.setAttribute(attr, translated);
            }
        }
    });
}
