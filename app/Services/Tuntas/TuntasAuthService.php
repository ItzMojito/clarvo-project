<?php

namespace App\Services\Tuntas;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Lottery;
use Illuminate\Support\Str;

class TuntasAuthService
{
    private const SESSION_KEY = 'tuntas_auth';

    public const WELCOME_SESSION_KEY = 'clarvo_just_logged_in';

    public const LOCALE_SESSION_KEY = 'clarvo_locale';

    // Satu-satunya daftar bahasa. Tambahkan bahasa di sini hanya setelah seluruh teksnya dan filter jawabannya siap.
    public const LOCALES = ['id' => 'Indonesia', 'en' => 'English', 'ms' => 'Melayu', 'vi' => 'Tiếng Việt', 'th' => 'ไทย'];

    public const PHOTO_CONSENT_SESSION_KEY = 'clarvo_photo_consent';

    public const DEMO_INDIVIDUAL_EMAIL = 'raka@tuntas.local';

    public const GUEST_SESSION_LIMIT = 3;

    public const GUEST_SESSION_COUNT_SESSION_KEY = 'clarvo_guest_session_count';

    public const DEMO_TEACHER_EMAIL = 'guru@tuntas.local';

    public const KNOWN_BROWSER_COOKIE = 'clarvo_known_browser';

    // Komputer sekolah dipakai bergantian; 30 akun terakhir masih muat dalam satu cookie.
    private const KNOWN_BROWSER_MAX_ACCOUNTS = 30;

    // Tanpa 0/O dan 1/I supaya kode gabung tidak salah baca saat didikte di kelas.
    private const JOIN_CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function generateJoinCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::JOIN_CODE_ALPHABET[random_int(0, strlen(self::JOIN_CODE_ALPHABET) - 1)];
            }
        } while (DB::table('classrooms')->where('join_code', $code)->exists());

        return $code;
    }

    public static function normalizeJoinCode(string $raw): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', $raw));
    }

    private function findClassroomByJoinCode(string $raw): ?object
    {
        $code = self::normalizeJoinCode($raw);

        return $code === '' ? null : DB::table('classrooms')->where('join_code', $code)->first();
    }

    /** Indonesia dan Vietnam memakai koma desimal; bahasa lain memakai titik. */
    public static function number(float $value, string $lang, int $decimals = 2): string
    {
        return in_array($lang, ['id', 'vi'], true)
            ? number_format($value, $decimals, ',', '.')
            : number_format($value, $decimals, '.', ',');
    }

    public static function locale(): string
    {
        return self::supportedLocale(session(self::LOCALE_SESSION_KEY));
    }

    public static function rememberLocale(string $lang): string
    {
        $lang = self::supportedLocale($lang);
        session([self::LOCALE_SESSION_KEY => $lang]);
        app()->setLocale($lang);

        return $lang;
    }

    private static function supportedLocale(mixed $lang): string
    {
        return is_string($lang) && array_key_exists($lang, self::LOCALES) ? $lang : 'id';
    }

    public function current(): ?array
    {
        $auth = session(self::SESSION_KEY);

        return is_array($auth) ? $auth : null;
    }

    public function isGuest(?array $auth = null): bool
    {
        $target = $auth ?? $this->current();

        return is_array($target)
            && ($target['role'] ?? null) === 'individual'
            && empty($target['user_id']);
    }

    public function guestSessionsUsed(): int
    {
        return max(0, (int) session(self::GUEST_SESSION_COUNT_SESSION_KEY, 0));
    }

    public function guestSessionsRemaining(): int
    {
        return max(0, self::GUEST_SESSION_LIMIT - $this->guestSessionsUsed());
    }

    public function hasReachedGuestSessionLimit(?array $auth = null): bool
    {
        return $this->isGuest($auth) && $this->guestSessionsUsed() >= self::GUEST_SESSION_LIMIT;
    }

    public function incrementGuestSessionCount(): int
    {
        $next = $this->guestSessionsUsed() + 1;
        session([self::GUEST_SESSION_COUNT_SESSION_KEY => $next]);

        return $next;
    }

    public function ensureWorkspaceAuth(): array
    {
        $current = $this->current();
        if ($current) {
            return $current;
        }

        // Pengunjung langsung ke /workspace otomatis masuk Mode Individual Tamu (100% pribadi)
        return $this->enterGuestIndividual(__('Tamu', [], self::locale()));
    }

    public function logout(): void
    {
        // Sesi lama dibuang seluruhnya (ID dan token CSRF baru); hanya bahasa dan jatah mode coba yang dibawa.
        $keep = array_filter([
            self::LOCALE_SESSION_KEY => session(self::LOCALE_SESSION_KEY),
            self::GUEST_SESSION_COUNT_SESSION_KEY => session(self::GUEST_SESSION_COUNT_SESSION_KEY),
        ], fn ($value) => $value !== null);

        session()->invalidate();
        session()->regenerateToken();
        session($keep);
    }

    private function establishAuthSession(array $auth): void
    {
        // ID sesi baru setiap kali masuk, supaya ID yang sempat diketahui orang lain sebelum login tidak ikut terautentikasi.
        session()->regenerate();
        // Pernyataan usia berlaku untuk orangnya, bukan untuk browser yang dipakai bergantian.
        session()->forget(self::PHOTO_CONSENT_SESSION_KEY);

        if (! $this->isGuest($auth)) {
            session()->forget(self::GUEST_SESSION_COUNT_SESSION_KEY);
        }

        session([
            self::SESSION_KEY => $auth,
            self::WELCOME_SESSION_KEY => true,
        ]);
    }

    public function registerStudent(string $classCode, string $learnerCode, ?string $pin = null, string $lang = 'id'): array
    {
        $code = $this->normalizeCode($learnerCode);

        if ($code === '' || strlen($code) > 20 || ! preg_match('/^[A-Z0-9_-]+$/', $code)) {
            return ['ok' => false, 'error' => __('Kode Pelajar wajib berupa huruf/angka (misal S06), maksimal 20 karakter.', [], $lang)];
        }

        $pinTrim = trim((string) $pin);
        if ($pinError = $this->newPinError($pinTrim, $lang)) {
            return ['ok' => false, 'error' => $pinError];
        }

        // Pelajar hanya bisa masuk kelas lewat kode gabung dari gurunya, jadi nama kelas tidak lagi cukup.
        $classroom = $this->findClassroomByJoinCode($classCode);
        if (! $classroom) {
            return ['ok' => false, 'error' => __('Kode gabung kelas tidak ditemukan. Minta kode 6 karakter dari gurumu.', [], $lang)];
        }

        if ($classroom->is_demo) {
            return ['ok' => false, 'error' => __('Kelas demo tidak menerima pelajar baru.', [], $lang)];
        }
        $class = $classroom->name;

        $exists = DB::table('learners')->where('code', $code)->first();
        if ($exists) {
            return ['ok' => false, 'error' => __('Kode Pelajar :code sudah terdaftar. Silakan masuk atau gunakan kode lain.', ['code' => $code], $lang)];
        }

        if ($blocked = $this->checkSignUpLimit($lang)) {
            return $blocked;
        }

        $pinHash = Hash::make($pinTrim);
        try {
            $learnerId = DB::table('learners')->insertGetId([
                'code' => $code,
                'class_name' => $class,
                'classroom_id' => $classroom->id,
                'is_private' => false,
                'pin_hash' => $pinHash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Pelajar lain mendaftarkan kode yang sama di detik yang sama, setelah cek di atas.
            return ['ok' => false, 'error' => __('Kode Pelajar :code sudah terdaftar. Silakan masuk atau gunakan kode lain.', ['code' => $code], $lang)];
        }

        $auth = [
            'role' => 'student',
            'learner_id' => $learnerId,
            'code' => $code,
            'class_name' => $class,
            'name' => null,
            'is_private' => false,
            'pin_mark' => self::pinMark($pinHash),
        ];
        $this->establishAuthSession($auth);
        $this->rememberBrowser('student', (int) $learnerId, $pinHash);
        $this->recordSignUp();

        return ['ok' => true, 'auth' => $auth];
    }

    public function loginStudent(string $classCode, string $learnerCode, ?string $pin = null, string $lang = 'id'): array
    {
        $code = $this->normalizeCode($learnerCode);
        $classInput = mb_strtolower(trim($classCode));

        if ($code === '' || $classInput === '') {
            return ['ok' => false, 'error' => __('Masukkan Kode Kelas dan Kode Pelajar anonimmu.', [], $lang)];
        }

        $learner = DB::table('learners')
            ->where('code', $code)
            ->where('is_private', false)
            ->first();
        $rightClass = $learner && $this->learnerMatchesClassInput($learner, $classInput);
        $known = $rightClass && $this->isKnownBrowser('student', (int) $learner->id, $learner->pin_hash);

        // Dihitung per kode pelajar: kode gabung dan nama kelas tidak boleh jadi dua jatah tebakan terpisah.
        $throttleId = $code;
        if ($blocked = $this->checkLoginThrottle('student', $throttleId, $lang, $known)) {
            return $blocked;
        }

        if (! $rightClass) {
            // Kelasnya saja salah, jadi ini bukan tebakan PIN: hanya jaringan ini yang dihitung, akun pelajarnya tidak ikut terkunci.
            $this->recordFailedLogin('student', $throttleId, only: ['acct_ip', 'ip', 'ip_hour']);

            return ['ok' => false, 'error' => __('Kombinasi Kode Kelas dan Kode Pelajar tidak ditemukan.', [], $lang)];
        }

        if ($learner->pin_hash && ! Hash::check(trim((string) $pin), $learner->pin_hash)) {
            $this->recordFailedLogin('student', $throttleId, $known);

            return ['ok' => false, 'error' => __('PIN akses tidak sesuai untuk kode pelajar ini.', [], $lang)];
        }

        $this->clearLoginThrottle('student', $throttleId);
        $this->rememberBrowser('student', (int) $learner->id, $learner->pin_hash);

        $auth = [
            'role' => 'student',
            'learner_id' => (int) $learner->id,
            'code' => $learner->code,
            'class_name' => $learner->class_name,
            'name' => null,
            'is_private' => false,
            // Akun lama tanpa PIN atau PIN sementara dari guru: ruang belajar terkunci sampai pelajar membuat PIN sendiri.
            'needs_pin' => ! $learner->pin_hash || (bool) $learner->pin_must_change,
            'pin_mark' => self::pinMark($learner->pin_hash),
        ];
        $this->establishAuthSession($auth);

        return ['ok' => true, 'auth' => $auth];
    }

    /** Penanda PIN yang berlaku saat masuk. Disimpan di sesi supaya hash PIN-nya sendiri tidak ikut tersimpan di sana. */
    private static function pinMark(?string $pinHash): string
    {
        return sha1((string) $pinHash);
    }

    /**
     * Mengeluarkan pelajar yang PIN-nya berganti sejak sesi ini masuk: direset guru, atau dibuat dari perangkat lain.
     */
    public function signOutIfPinChanged(): bool
    {
        $auth = $this->current();
        if (($auth['role'] ?? null) !== 'student') {
            return false;
        }

        $learner = DB::table('learners')->where('id', (int) ($auth['learner_id'] ?? 0))->first(['pin_hash']);
        if ($learner && hash_equals(self::pinMark($learner->pin_hash), (string) ($auth['pin_mark'] ?? ''))) {
            return false;
        }

        $this->logout();

        return true;
    }

    /** Mengeluarkan browser lain yang masih masuk ke akun individual yang sudah dihapus. */
    public function signOutIfAccountDeleted(): bool
    {
        $auth = $this->current();
        if (($auth['role'] ?? null) !== 'individual' || $this->isGuest($auth)
            || DB::table('users')->where('id', (int) $auth['user_id'])->exists()) {
            return false;
        }

        $this->logout();

        return true;
    }

    /** Menghapus akun individual yang sedang masuk beserta seluruh hasil latihannya, setelah kata sandinya cocok. */
    public function deleteIndividualAccount(string $password, string $lang = 'id'): array
    {
        $auth = $this->current();
        $user = is_array($auth) && ($auth['role'] ?? null) === 'individual' && ! $this->isGuest($auth)
            ? DB::table('users')->where('id', (int) $auth['user_id'])->where('role', 'individual')->first()
            : null;
        if (! $user) {
            return ['ok' => false, 'error' => __('Masuk dulu ke akun individual yang ingin dihapus.', [], $lang)];
        }
        // Kata sandi akun demo diketahui umum: siapa pun bisa menghapusnya untuk semua orang.
        if ($user->email === self::DEMO_INDIVIDUAL_EMAIL) {
            return ['ok' => false, 'error' => __('Akun demo tidak bisa dihapus.', [], $lang)];
        }

        $known = $this->isKnownBrowser('individual', (int) $user->id, $user->password);
        if ($blocked = $this->checkLoginThrottle('individual', $user->email, $lang, $known)) {
            return $blocked;
        }
        if (! Hash::check($password, $user->password)) {
            $this->recordFailedLogin('individual', $user->email, $known);

            return ['ok' => false, 'error' => __('Kata sandi tidak sesuai. Akunmu belum dihapus.', [], $lang)];
        }

        DB::transaction(function () use ($user) {
            $this->deletePractice([$user->learner_id]);
            DB::table('users')->where('id', $user->id)->delete();
            DB::table('learners')->where('id', $user->learner_id)->where('is_private', true)->delete();
        });
        $this->clearLoginThrottle('individual', $user->email);
        $this->logout();

        return ['ok' => true];
    }

    /** Dihapus satu per satu, tidak mengandalkan cascade: TiDB versi lama menerima foreign key tanpa menjalankannya. */
    private function deletePractice(array $learnerIds): void
    {
        $sessions = DB::table('learning_sessions')->whereIn('learner_id', $learnerIds)->pluck('id');
        DB::table('micro_check_attempts')->whereIn('learning_session_id', $sessions)->delete();
        DB::table('session_steps')->whereIn('learning_session_id', $sessions)->delete();
        DB::table('learning_sessions')->whereIn('id', $sessions)->delete();
        DB::table('student_masteries')->whereIn('learner_id', $learnerIds)->delete();
    }

    public static function guestPracticeDays(): int
    {
        return max(1, (int) config('tuntas.guest_practice_days', 30));
    }

    /** Menghapus latihan tamu yang sudah lama. Learner milik akun tidak pernah ikut, karena dirujuk oleh users.learner_id. */
    public function deleteOldGuestPractice(int $limit = 50): int
    {
        $cutoff = now()->subDays(self::guestPracticeDays());
        $ids = DB::table('learners as l')
            ->where('l.is_private', true)
            ->where('l.code', 'like', 'IND-%')
            ->where('l.created_at', '<', $cutoff)
            ->whereNotExists(fn ($q) => $q->from('users as u')->whereColumn('u.learner_id', 'l.id'))
            ->whereNotExists(fn ($q) => $q->from('learning_sessions as ls')->whereColumn('ls.learner_id', 'l.id')->where('ls.updated_at', '>=', $cutoff))
            ->orderBy('l.id')
            ->limit($limit)
            ->pluck('l.id')
            ->all();
        if ($ids === []) {
            return 0;
        }

        return DB::transaction(function () use ($ids) {
            $this->deletePractice($ids);

            return DB::table('learners')->whereIn('id', $ids)->delete();
        });
    }

    public static function isValidPin(string $pin): bool
    {
        return (bool) preg_match('/^\d{4,6}$/', $pin);
    }

    /** Hanya untuk PIN baru: pelajar yang sudah punya PIN mudah tetap bisa masuk. */
    private function newPinError(string $pin, string $lang): ?string
    {
        if (! self::isValidPin($pin)) {
            return __('PIN wajib 4 sampai 6 angka.', [], $lang);
        }

        return self::isEasyPin($pin)
            ? __('PIN ini mudah ditebak. Jangan pakai angka berulang, angka berurutan, atau tahun.', [], $lang)
            : null;
    }

    /** Batas 20 tebakan per jam tidak menahan PIN seperti 1234, 1212, atau tahun lahir. */
    private static function isEasyPin(string $pin): bool
    {
        return count(array_unique(str_split($pin))) <= 2
            || str_contains('0123456789', $pin)
            || str_contains('9876543210', $pin)
            || preg_match('/^(\d+)\1$/', $pin) === 1
            || preg_match('/^(?:19|20)\d{2}$/', $pin) === 1;
    }

    public function isPinSetupRequired(?array $auth = null): bool
    {
        $target = $auth ?? $this->current();

        return is_array($target) && ($target['role'] ?? null) === 'student' && ! empty($target['needs_pin']);
    }

    public function setStudentPin(string $pin, string $confirm, string $lang = 'id'): array
    {
        $auth = $this->current();
        if (! $this->isPinSetupRequired($auth)) {
            return ['ok' => false, 'error' => __('Tidak ada PIN yang perlu dibuat.', [], $lang)];
        }

        $pin = trim($pin);
        if ($pinError = $this->newPinError($pin, $lang)) {
            return ['ok' => false, 'error' => $pinError];
        }
        if (! hash_equals($pin, trim($confirm))) {
            return ['ok' => false, 'error' => __('Kedua PIN tidak sama.', [], $lang)];
        }

        $oldHash = DB::table('learners')->where('id', (int) $auth['learner_id'])->value('pin_hash');
        if ($oldHash && Hash::check($pin, $oldHash)) {
            return ['ok' => false, 'error' => __('Pilih PIN yang berbeda dari PIN sementara.', [], $lang)];
        }

        // Hanya berlaku kalau PIN belum berganti sejak sesi ini masuk, jadi layar lama tidak bisa menimpa PIN baru pelajar.
        $newHash = Hash::make($pin);
        $saved = hash_equals(self::pinMark($oldHash), (string) ($auth['pin_mark'] ?? ''))
            && DB::table('learners')->where('id', (int) $auth['learner_id'])->where('pin_hash', $oldHash)->update([
                'pin_hash' => $newHash,
                'pin_must_change' => false,
                'updated_at' => now(),
            ]) === 1;
        if (! $saved) {
            return ['ok' => false, 'error' => __('PIN ini sudah diganti. Silakan masuk lagi.', [], $lang)];
        }
        session([self::SESSION_KEY => array_merge($auth, ['needs_pin' => false, 'pin_mark' => self::pinMark($newHash)])]);
        $this->rememberBrowser('student', (int) $auth['learner_id'], $newHash);

        return ['ok' => true];
    }

    /** Pelajar lama yang gurunya baru mendaftar belakangan: belum punya kelas, jadi boleh memasukkan kode gabung sendiri. */
    public function needsClassroom(): bool
    {
        $auth = $this->current();

        return ($auth['role'] ?? null) === 'student'
            && ! $this->isPinSetupRequired($auth)
            && DB::table('learners')->where('id', (int) ($auth['learner_id'] ?? 0))->where('is_private', false)->whereNull('classroom_id')->exists();
    }

    public function joinClassroom(string $joinCode, string $lang = 'id'): array
    {
        if (! $this->needsClassroom()) {
            return ['ok' => false, 'error' => __('Akunmu sudah masuk kelas.', [], $lang)];
        }

        $auth = $this->current();
        $learnerId = (int) $auth['learner_id'];
        $triesKey = 'clarvo:join_class:'.$learnerId;
        if (RateLimiter::tooManyAttempts($triesKey, 10)) {
            $minutes = (int) ceil(max(1, RateLimiter::availableIn($triesKey)) / 60);

            return ['ok' => false, 'error' => __('Terlalu banyak percobaan. Coba lagi dalam :count menit.', ['count' => $minutes], $lang)];
        }

        $classroom = $this->findClassroomByJoinCode($joinCode);
        if (! $classroom || $classroom->is_demo) {
            RateLimiter::hit($triesKey, 3600);

            return ['ok' => false, 'error' => __('Kode gabung kelas tidak ditemukan. Minta kode 6 karakter dari gurumu.', [], $lang)];
        }

        // whereNull: pelajar yang sudah punya kelas tidak bisa dipindah, termasuk kalau tombolnya ditekan dua kali.
        $joined = DB::table('learners')->where('id', $learnerId)->whereNull('classroom_id')->update([
            'classroom_id' => $classroom->id,
            'class_name' => $classroom->name,
            'updated_at' => now(),
        ]);
        if ($joined !== 1) {
            return ['ok' => false, 'error' => __('Akunmu sudah masuk kelas.', [], $lang)];
        }

        RateLimiter::clear($triesKey);
        session([self::SESSION_KEY => array_merge($auth, ['class_name' => $classroom->name])]);

        return ['ok' => true, 'class_name' => $classroom->name];
    }

    /**
     * Guru mereset PIN pelajar di kelasnya sendiri dan mendapat PIN sementara 6 angka untuk diberikan ke pelajar.
     */
    public function resetStudentPin(int $learnerId, string $lang = 'id'): array
    {
        $auth = $this->current();
        $notAllowed = ['ok' => false, 'error' => __('Kamu hanya bisa mereset PIN pelajar di kelasmu sendiri.', [], $lang)];
        if (! is_array($auth) || ($auth['role'] ?? null) !== 'teacher' || empty($auth['user_id'])) {
            return $notAllowed;
        }

        $learner = DB::table('learners as l')
            ->join('classrooms as c', 'c.id', '=', 'l.classroom_id')
            ->where('l.id', $learnerId)
            ->where('l.is_private', false)
            ->where('c.teacher_user_id', (int) $auth['user_id'])
            ->first(['l.id', 'l.code', 'c.is_demo']);
        if (! $learner) {
            return $notAllowed;
        }

        // Akun guru demo bersifat publik: PIN yang direset pengunjung akan merusak demo untuk semua orang.
        if ($learner->is_demo) {
            return ['ok' => false, 'error' => __('PIN pelajar di kelas demo tidak bisa direset.', [], $lang)];
        }

        $tempPin = sprintf('%06d', random_int(0, 999999));
        DB::table('learners')->where('id', $learner->id)->update([
            'pin_hash' => Hash::make($tempPin),
            'pin_must_change' => true,
            'updated_at' => now(),
        ]);
        // Pelajar yang lupa PIN sering sudah terkunci karena salah tebak; PIN sementara harus langsung bisa dipakai.
        $this->clearLoginThrottle('student', $learner->code);

        return ['ok' => true, 'code' => $learner->code, 'pin' => $tempPin];
    }

    private function learnerMatchesClassInput(object $learner, string $classInput): bool
    {
        if ($learner->classroom_id) {
            $joinCode = DB::table('classrooms')->where('id', $learner->classroom_id)->value('join_code');
            if ($joinCode && hash_equals($joinCode, self::normalizeJoinCode($classInput))) {
                return true;
            }
        }

        return self::classesMatch($learner->class_name, $classInput);
    }

    public function registerTeacher(string $name, string $email, string $classCode, string $password, string $lang = 'id'): array
    {
        $cleanName = trim($name);
        $cleanEmail = mb_strtolower(trim($email));
        $class = $this->normalizeClassName($classCode);

        if ($cleanName === '' || ! filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) || $class === '') {
            return ['ok' => false, 'error' => __('Lengkapi nama, email valid, dan kode kelas yang diajar.', [], $lang)];
        }

        if (strlen($password) < 6) {
            return ['ok' => false, 'error' => __('Kata sandi minimal 6 karakter.', [], $lang)];
        }

        if (DB::table('users')->where('email', $cleanEmail)->exists()) {
            return ['ok' => false, 'error' => __('Email tersebut sudah terdaftar. Silakan masuk ke akunmu.', [], $lang)];
        }

        if ($blocked = $this->checkSignUpLimit($lang)) {
            return $blocked;
        }

        $passwordHash = Hash::make($password);
        try {
            $auth = DB::transaction(function () use ($cleanName, $cleanEmail, $class, $passwordHash) {
                [$simLearnerId, $simCode] = $this->insertPrivateLearner('SIM', $class);

                $userId = DB::table('users')->insertGetId([
                    'name' => $cleanName,
                    'email' => $cleanEmail,
                    'password' => $passwordHash,
                    'role' => 'teacher',
                    'class_name' => $class,
                    'learner_id' => $simLearnerId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('classrooms')->insert([
                    'teacher_user_id' => $userId,
                    'name' => $class,
                    'join_code' => self::generateJoinCode(),
                    'is_demo' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return [
                    'role' => 'teacher',
                    'user_id' => $userId,
                    'learner_id' => $simLearnerId,
                    'code' => $simCode,
                    'class_name' => $class,
                    'name' => $cleanName,
                    'is_private' => true,
                ];
            });
        } catch (UniqueConstraintViolationException) {
            // Dua pendaftaran dengan email yang sama di waktu bersamaan: yang kedua mendapat pesan biasa, bukan error 500.
            return ['ok' => false, 'error' => __('Email tersebut sudah terdaftar. Silakan masuk ke akunmu.', [], $lang)];
        }

        $this->establishAuthSession($auth);
        $this->rememberBrowser('teacher', $auth['user_id'], $passwordHash);
        $this->recordSignUp();

        return ['ok' => true, 'auth' => $auth];
    }

    public function loginTeacher(string $email, string $password, string $lang = 'id'): array
    {
        $cleanEmail = mb_strtolower(trim($email));

        $user = DB::table('users')
            ->where('email', $cleanEmail)
            ->where('role', 'teacher')
            ->first();
        $known = $user && $this->isKnownBrowser('teacher', (int) $user->id, $user->password);

        if ($blocked = $this->checkLoginThrottle('teacher', $cleanEmail, $lang, $known)) {
            return $blocked;
        }

        if (! $user || ! Hash::check($password, $user->password)) {
            $this->recordFailedLogin('teacher', $cleanEmail, $known);

            return ['ok' => false, 'error' => __('Email atau kata sandi Guru tidak valid.', [], $lang)];
        }

        $this->clearLoginThrottle('teacher', $cleanEmail);
        $this->rememberBrowser('teacher', (int) $user->id, $user->password);

        $simLearnerId = $user->learner_id ?: $this->ensurePrivateLearnerForUser($user->id, 'SIM', $user->class_name ?? 'Class X-2');
        $code = DB::table('learners')->where('id', $simLearnerId)->value('code') ?? ('SIM-'.$user->id);

        $auth = [
            'role' => 'teacher',
            'user_id' => (int) $user->id,
            'learner_id' => (int) $simLearnerId,
            'code' => $code,
            'class_name' => $user->class_name ?? 'Class X-2',
            'name' => $user->name,
            'is_private' => true,
        ];
        $this->establishAuthSession($auth);

        return ['ok' => true, 'auth' => $auth];
    }

    public function registerIndividual(string $name, string $email, string $password, string $lang = 'id'): array
    {
        $cleanName = trim($name);
        $cleanEmail = mb_strtolower(trim($email));

        if ($cleanName === '' || ! filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => __('Masukkan nama panggilan dan email yang valid.', [], $lang)];
        }

        if (strlen($password) < 6) {
            return ['ok' => false, 'error' => __('Kata sandi minimal 6 karakter.', [], $lang)];
        }

        if (DB::table('users')->where('email', $cleanEmail)->exists()) {
            return ['ok' => false, 'error' => __('Email sudah terdaftar. Silakan masuk melalui tab Masuk.', [], $lang)];
        }

        if ($blocked = $this->checkSignUpLimit($lang)) {
            return $blocked;
        }

        $passwordHash = Hash::make($password);
        try {
            $auth = DB::transaction(function () use ($cleanName, $cleanEmail, $passwordHash) {
                [$learnerId, $privCode] = $this->insertPrivateLearner('IND', 'Mandiri');

                $userId = DB::table('users')->insertGetId([
                    'name' => $cleanName,
                    'email' => $cleanEmail,
                    'password' => $passwordHash,
                    'role' => 'individual',
                    'class_name' => null,
                    'learner_id' => $learnerId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return [
                    'role' => 'individual',
                    'user_id' => $userId,
                    'learner_id' => $learnerId,
                    'code' => $privCode,
                    'class_name' => 'Mandiri',
                    'name' => $cleanName,
                    'is_private' => true,
                ];
            });
        } catch (UniqueConstraintViolationException) {
            return ['ok' => false, 'error' => __('Email sudah terdaftar. Silakan masuk melalui tab Masuk.', [], $lang)];
        }

        $this->establishAuthSession($auth);
        $this->rememberBrowser('individual', $auth['user_id'], $passwordHash);
        $this->recordSignUp();

        return ['ok' => true, 'auth' => $auth];
    }

    public function loginIndividual(string $email, string $password, string $lang = 'id'): array
    {
        $cleanEmail = mb_strtolower(trim($email));

        $user = DB::table('users')
            ->where('email', $cleanEmail)
            ->where('role', 'individual')
            ->first();
        $known = $user && $this->isKnownBrowser('individual', (int) $user->id, $user->password);

        if ($blocked = $this->checkLoginThrottle('individual', $cleanEmail, $lang, $known)) {
            return $blocked;
        }

        if (! $user || ! Hash::check($password, $user->password)) {
            $this->recordFailedLogin('individual', $cleanEmail, $known);

            return ['ok' => false, 'error' => __('Email atau kata sandi akun Individual tidak sesuai.', [], $lang)];
        }

        $this->clearLoginThrottle('individual', $cleanEmail);
        $this->rememberBrowser('individual', (int) $user->id, $user->password);

        $learnerId = $user->learner_id ?: $this->ensurePrivateLearnerForUser($user->id, 'IND', 'Mandiri');
        $code = DB::table('learners')->where('id', $learnerId)->value('code') ?? ('IND-'.$user->id);

        $auth = [
            'role' => 'individual',
            'user_id' => (int) $user->id,
            'learner_id' => (int) $learnerId,
            'code' => $code,
            'class_name' => 'Mandiri',
            'name' => $user->name,
            'is_private' => true,
        ];
        $this->establishAuthSession($auth);

        return ['ok' => true, 'auth' => $auth];
    }

    public function enterGuestIndividual(string $name = 'Tamu'): array
    {
        // Baris learner baru dibuat saat tamu memulai soal pertama (ensureGuestLearner), bukan di setiap kunjungan.
        $auth = [
            'role' => 'individual',
            'user_id' => null,
            'is_guest' => true,
            'learner_id' => null,
            'code' => null,
            'class_name' => 'Mandiri',
            'name' => $name,
            'is_private' => true,
        ];
        $this->establishAuthSession($auth);

        return $auth;
    }

    /**
     * Membuat learner privat berkode acak. Kode yang ternyata sudah dipakai dicoba ulang dengan kode baru, bukan jadi error 500.
     *
     * @return array{0: int, 1: string} [id, kode]
     */
    private function insertPrivateLearner(string $prefix, string $className): array
    {
        for ($attempt = 1; ; $attempt++) {
            $code = $prefix.'-'.strtoupper(Str::random(6));
            try {
                // Transaksi bersarang = savepoint, jadi insert yang gagal tidak membatalkan transaksi pemanggil.
                $id = DB::transaction(fn () => DB::table('learners')->insertGetId([
                    'code' => $code,
                    'class_name' => $className,
                    'is_private' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));

                return [(int) $id, $code];
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 5) {
                    throw $e;
                }
            }
        }
    }

    public function ensureGuestLearner(): array
    {
        $auth = $this->current() ?? [];
        if (! $this->isGuest($auth) || ! empty($auth['learner_id'])) {
            return $auth;
        }

        // Vercel tidak menjalankan penjadwal Laravel, jadi kira-kira satu dari 20 tamu baru memicu pembersihan.
        if (Lottery::odds(1, 20)->choose()) {
            rescue(fn () => $this->deleteOldGuestPractice());
        }

        [$learnerId, $code] = $this->insertPrivateLearner('IND', 'Mandiri');
        $auth = array_merge($auth, ['learner_id' => $learnerId, 'code' => $code]);
        session([self::SESSION_KEY => $auth]);

        return $auth;
    }

    private function ensurePrivateLearnerForUser(int $userId, string $prefix, string $className): int
    {
        [$learnerId] = $this->insertPrivateLearner($prefix, $className);
        DB::table('users')->where('id', $userId)->update(['learner_id' => $learnerId, 'updated_at' => now()]);

        return $learnerId;
    }

    private function throttleKeys(string $scope, string $identifier): array
    {
        $ip = (string) (request()?->ip() ?? 'cli');

        return [
            'acct_ip' => [
                'key' => "clarvo:login:{$scope}:acct_ip:".sha1($identifier.'|'.$ip),
                'max' => 5,
            ],
            'acct' => [
                'key' => "clarvo:login:{$scope}:acct:".sha1($identifier),
                'max' => 10,
            ],
            // Batas per jam: PIN 4 angka butuh ~3 minggu untuk ditebak habis, bukan kurang dari sehari.
            'acct_hour' => [
                'key' => "clarvo:login:{$scope}:acct_hour:".sha1($identifier),
                'max' => 20,
                'decay' => 3600,
            ],
            // Satu kelas biasanya keluar lewat satu IP sekolah: 30 salah ketik semenit tidak boleh mengunci semua.
            'ip' => [
                'key' => 'clarvo:login:ip:'.sha1($ip),
                'max' => 120,
            ],
            'ip_hour' => [
                'key' => 'clarvo:login:ip_hour:'.sha1($ip),
                'max' => 600,
                'decay' => 3600,
            ],
        ];
    }

    /**
     * Browser yang pernah berhasil masuk memakai jatah tebakannya sendiri, jadi orang lain tidak bisa ikut mengunci pemilik akun.
     */
    private function knownBrowserKeys(string $scope, string $identifier): array
    {
        $browser = sha1($scope.'|'.$identifier.'|'.($this->knownBrowser()['id'] ?? ''));
        $network = $this->throttleKeys($scope, $identifier);

        return [
            'browser' => ['key' => 'clarvo:login:browser:'.$browser, 'max' => 5],
            'browser_hour' => ['key' => 'clarvo:login:browser_hour:'.$browser, 'max' => 20, 'decay' => 3600],
            'ip' => $network['ip'],
            'ip_hour' => $network['ip_hour'],
        ];
    }

    /** @return array{id?: string, accounts?: array<string, string>} */
    private function knownBrowser(): array
    {
        // Laravel mengenkripsi cookie ini, jadi isinya tidak bisa dibuat atau diubah dari browser.
        $data = json_decode((string) request()?->cookie(self::KNOWN_BROWSER_COOKIE), true);

        return is_array($data) && is_string($data['id'] ?? null) && is_array($data['accounts'] ?? null) ? $data : [];
    }

    /** Ikut hash PIN atau kata sandi: sesudah PIN direset, browser lama kembali dianggap asing. */
    private static function browserMark(?string $secretHash): string
    {
        return substr(self::pinMark($secretHash), 0, 12);
    }

    private function isKnownBrowser(string $scope, int $accountId, ?string $secretHash): bool
    {
        $mark = $this->knownBrowser()['accounts'][$scope[0].$accountId] ?? null;

        return is_string($mark) && hash_equals(self::browserMark($secretHash), $mark);
    }

    private function rememberBrowser(string $scope, int $accountId, ?string $secretHash): void
    {
        $browser = $this->knownBrowser();
        $account = $scope[0].$accountId;
        $accounts = $browser['accounts'] ?? [];
        unset($accounts[$account]);
        $accounts[$account] = self::browserMark($secretHash);

        Cookie::queue(self::KNOWN_BROWSER_COOKIE, (string) json_encode([
            'id' => $browser['id'] ?? Str::random(16),
            'accounts' => array_slice($accounts, -self::KNOWN_BROWSER_MAX_ACCOUNTS, null, true),
        ]), 60 * 24 * 180);
    }

    private function checkLoginThrottle(string $scope, string $identifier, string $lang, bool $known = false): ?array
    {
        $keys = $known ? $this->knownBrowserKeys($scope, $identifier) : $this->throttleKeys($scope, $identifier);
        foreach ($keys as $entry) {
            if (RateLimiter::tooManyAttempts($entry['key'], $entry['max'])) {
                $seconds = max(1, RateLimiter::availableIn($entry['key']));
                $wait = $seconds > 90
                    ? __(':count menit', ['count' => (int) ceil($seconds / 60)], $lang)
                    : __(':count detik', ['count' => $seconds], $lang);

                return [
                    'ok' => false,
                    'error' => __('Terlalu banyak percobaan masuk. Coba lagi dalam :wait.', ['wait' => $wait], $lang),
                ];
            }
        }

        return null;
    }

    /** @param list<string>|null $only nama batas yang dihitung; null berarti semuanya */
    private function recordFailedLogin(string $scope, string $identifier, bool $known = false, ?array $only = null): void
    {
        $keys = $known ? $this->knownBrowserKeys($scope, $identifier) : $this->throttleKeys($scope, $identifier);
        foreach ($only === null ? $keys : array_intersect_key($keys, array_flip($only)) as $entry) {
            RateLimiter::hit($entry['key'], $entry['decay'] ?? 60);
        }
    }

    private function clearLoginThrottle(string $scope, string $identifier): void
    {
        $keys = $this->throttleKeys($scope, $identifier);
        RateLimiter::clear($keys['acct_ip']['key']);
        RateLimiter::clear($keys['acct']['key']);
        RateLimiter::clear($keys['acct_hour']['key']);
        $browserKeys = $this->knownBrowserKeys($scope, $identifier);
        RateLimiter::clear($browserKeys['browser']['key']);
        RateLimiter::clear($browserKeys['browser_hour']['key']);
    }

    private function signUpLimitKey(): string
    {
        return 'clarvo:signup:ip_hour:'.sha1((string) (request()?->ip() ?? 'cli'));
    }

    private function checkSignUpLimit(string $lang): ?array
    {
        if (! RateLimiter::tooManyAttempts($this->signUpLimitKey(), (int) config('tuntas.sign_ups_per_ip_per_hour', 60))) {
            return null;
        }
        $minutes = (int) ceil(max(1, RateLimiter::availableIn($this->signUpLimitKey())) / 60);

        return [
            'ok' => false,
            'error' => __('Terlalu banyak pendaftaran dari jaringan ini. Coba lagi dalam :count menit.', ['count' => $minutes], $lang),
        ];
    }

    private function recordSignUp(): void
    {
        RateLimiter::hit($this->signUpLimitKey(), 3600);
    }

    private function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    private function normalizeClassName(string $raw): string
    {
        $cleaned = preg_replace('/\s+/', ' ', trim($raw));
        if ($cleaned === null || $cleaned === '') {
            return '';
        }

        return preg_match('/^class\s+/i', $cleaned) ? $cleaned : "Class {$cleaned}";
    }

    public static function normalizeClassCore(?string $raw): string
    {
        $cleaned = preg_replace('/\s+/', ' ', trim((string) $raw));
        if ($cleaned === null || $cleaned === '') {
            return '';
        }

        $stripped = preg_replace('/^(?:(?:class|kelas)\s+)+/i', '', $cleaned);

        return mb_strtolower(trim((string) $stripped));
    }

    /**
     * Menghasilkan variasi lowercase nama kelas untuk query SQL WHERE IN yang aman di SQLite & MySQL.
     *
     * @return list<string>
     */
    public static function classFilterVariants(?string $raw): array
    {
        $core = self::normalizeClassCore($raw);
        if ($core === '') {
            return [];
        }

        $trimmed = mb_strtolower(trim((string) $raw));

        return array_values(array_unique(array_filter([
            $core,
            "class {$core}",
            "kelas {$core}",
            $trimmed,
        ])));
    }

    /**
     * Membandingkan dua label kelas secara case-insensitive sambil mengabaikan awalan "Class "/"Kelas ".
     */
    public static function classesMatch(?string $firstClass, ?string $secondClass): bool
    {
        $first = self::normalizeClassCore($firstClass);
        $second = self::normalizeClassCore($secondClass);

        return $first !== '' && $first === $second;
    }
}
