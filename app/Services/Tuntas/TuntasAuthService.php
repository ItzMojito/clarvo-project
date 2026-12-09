<?php

namespace App\Services\Tuntas;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TuntasAuthService
{
    private const SESSION_KEY = 'tuntas_auth';

    public const WELCOME_SESSION_KEY = 'clarvo_just_logged_in';

    public const LOCALE_SESSION_KEY = 'clarvo_locale';

    public const GUEST_SESSION_LIMIT = 3;

    public const GUEST_SESSION_COUNT_SESSION_KEY = 'clarvo_guest_session_count';

    public static function locale(): string
    {
        return session(self::LOCALE_SESSION_KEY, 'id') === 'en' ? 'en' : 'id';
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
        return $this->enterGuestIndividual(self::locale() === 'en' ? 'Guest' : 'Tamu');
    }

    public function logout(): void
    {
        session()->forget([self::SESSION_KEY, self::WELCOME_SESSION_KEY]);
    }

    private function establishAuthSession(array $auth): void
    {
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
        $en = $lang === 'en';
        $code = $this->normalizeCode($learnerCode);
        $class = $this->normalizeClassName($classCode);

        if ($code === '' || strlen($code) > 20 || ! preg_match('/^[A-Z0-9_-]+$/', $code)) {
            return ['ok' => false, 'error' => $en ? 'Student code must use letters/numbers (e.g. S06), max 20 characters.' : 'Kode Pelajar wajib berupa huruf/angka (misal S06), maksimal 20 karakter.'];
        }

        if ($class === '') {
            return ['ok' => false, 'error' => $en ? 'Class code is required (e.g. 10A or X-2).' : 'Kode Kelas wajib diisi (misal 10A atau X-2).'];
        }

        $exists = DB::table('learners')->where('code', $code)->first();
        if ($exists) {
            return ['ok' => false, 'error' => $en ? "Student code {$code} is already registered. Please sign in or pick another code." : "Kode Pelajar {$code} sudah terdaftar. Silakan masuk atau gunakan kode lain."];
        }

        $pinTrim = trim((string) $pin);
        $learnerId = DB::table('learners')->insertGetId([
            'code' => $code,
            'class_name' => $class,
            'is_private' => false,
            'pin_hash' => $pinTrim !== '' ? Hash::make($pinTrim) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $auth = [
            'role' => 'student',
            'learner_id' => $learnerId,
            'code' => $code,
            'class_name' => $class,
            'name' => null,
            'is_private' => false,
        ];
        $this->establishAuthSession($auth);

        return ['ok' => true, 'auth' => $auth];
    }

    public function loginStudent(string $classCode, string $learnerCode, ?string $pin = null, string $lang = 'id'): array
    {
        $en = $lang === 'en';
        $code = $this->normalizeCode($learnerCode);
        $classInput = mb_strtolower(trim($classCode));

        if ($code === '' || $classInput === '') {
            return ['ok' => false, 'error' => $en ? 'Enter your Class Code and anonymous Student Code.' : 'Masukkan Kode Kelas dan Kode Pelajar anonimmu.'];
        }

        $learner = DB::table('learners')
            ->where('code', $code)
            ->where('is_private', false)
            ->first();

        if (! $learner || ! self::classesMatch($learner->class_name, $classInput)) {
            return ['ok' => false, 'error' => $en ? 'Class Code and Student Code combination was not found.' : 'Kombinasi Kode Kelas dan Kode Pelajar tidak ditemukan.'];
        }

        if ($learner->pin_hash && ! Hash::check(trim((string) $pin), $learner->pin_hash)) {
            return ['ok' => false, 'error' => $en ? 'Invalid access PIN for this student code.' : 'PIN akses tidak sesuai untuk kode pelajar ini.'];
        }

        $auth = [
            'role' => 'student',
            'learner_id' => (int) $learner->id,
            'code' => $learner->code,
            'class_name' => $learner->class_name,
            'name' => null,
            'is_private' => false,
        ];
        $this->establishAuthSession($auth);

        return ['ok' => true, 'auth' => $auth];
    }

    public function registerTeacher(string $name, string $email, string $classCode, string $password, string $lang = 'id'): array
    {
        $en = $lang === 'en';
        $cleanName = trim($name);
        $cleanEmail = mb_strtolower(trim($email));
        $class = $this->normalizeClassName($classCode);

        if ($cleanName === '' || ! filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) || $class === '') {
            return ['ok' => false, 'error' => $en ? 'Complete your name, valid email, and the class code you teach.' : 'Lengkapi nama, email valid, dan kode kelas yang diajar.'];
        }

        if (strlen($password) < 6) {
            return ['ok' => false, 'error' => $en ? 'Password must be at least 6 characters.' : 'Kata sandi minimal 6 karakter.'];
        }

        if (DB::table('users')->where('email', $cleanEmail)->exists()) {
            return ['ok' => false, 'error' => $en ? 'That email is already registered. Please sign in.' : 'Email tersebut sudah terdaftar. Silakan masuk ke akunmu.'];
        }

        $auth = DB::transaction(function () use ($cleanName, $cleanEmail, $class, $password) {
            $simCode = 'SIM-'.strtoupper(Str::random(6));
            $simLearnerId = DB::table('learners')->insertGetId([
                'code' => $simCode,
                'class_name' => $class,
                'is_private' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $userId = DB::table('users')->insertGetId([
                'name' => $cleanName,
                'email' => $cleanEmail,
                'password' => Hash::make($password),
                'role' => 'teacher',
                'class_name' => $class,
                'learner_id' => $simLearnerId,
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

        $this->establishAuthSession($auth);

        return ['ok' => true, 'auth' => $auth];
    }

    public function loginTeacher(string $email, string $password, string $lang = 'id'): array
    {
        $en = $lang === 'en';
        $cleanEmail = mb_strtolower(trim($email));
        $user = DB::table('users')
            ->where('email', $cleanEmail)
            ->where('role', 'teacher')
            ->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            return ['ok' => false, 'error' => $en ? 'Invalid Teacher email or password.' : 'Email atau kata sandi Guru tidak valid.'];
        }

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
        $en = $lang === 'en';
        $cleanName = trim($name);
        $cleanEmail = mb_strtolower(trim($email));

        if ($cleanName === '' || ! filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => $en ? 'Enter a display name and valid email address.' : 'Masukkan nama panggilan dan email yang valid.'];
        }

        if (strlen($password) < 6) {
            return ['ok' => false, 'error' => $en ? 'Password must be at least 6 characters.' : 'Kata sandi minimal 6 karakter.'];
        }

        if (DB::table('users')->where('email', $cleanEmail)->exists()) {
            return ['ok' => false, 'error' => $en ? 'Email is already registered. Please sign in via the Sign in tab.' : 'Email sudah terdaftar. Silakan masuk melalui tab Masuk.'];
        }

        $auth = DB::transaction(function () use ($cleanName, $cleanEmail, $password) {
            $privCode = 'IND-'.strtoupper(Str::random(6));
            $learnerId = DB::table('learners')->insertGetId([
                'code' => $privCode,
                'class_name' => 'Mandiri',
                'is_private' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $userId = DB::table('users')->insertGetId([
                'name' => $cleanName,
                'email' => $cleanEmail,
                'password' => Hash::make($password),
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

        $this->establishAuthSession($auth);

        return ['ok' => true, 'auth' => $auth];
    }

    public function loginIndividual(string $email, string $password, string $lang = 'id'): array
    {
        $en = $lang === 'en';
        $cleanEmail = mb_strtolower(trim($email));
        $user = DB::table('users')
            ->where('email', $cleanEmail)
            ->where('role', 'individual')
            ->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            return ['ok' => false, 'error' => $en ? 'Invalid Individual account email or password.' : 'Email atau kata sandi akun Individual tidak sesuai.'];
        }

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
        $privCode = 'IND-'.strtoupper(Str::random(6));
        $learnerId = DB::table('learners')->insertGetId([
            'code' => $privCode,
            'class_name' => 'Mandiri',
            'is_private' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $auth = [
            'role' => 'individual',
            'user_id' => null,
            'is_guest' => true,
            'learner_id' => $learnerId,
            'code' => $privCode,
            'class_name' => 'Mandiri',
            'name' => $name,
            'is_private' => true,
        ];
        $this->establishAuthSession($auth);

        return $auth;
    }

    private function ensurePrivateLearnerForUser(int $userId, string $prefix, string $className): int
    {
        $code = $prefix.'-'.strtoupper(Str::random(6));
        $learnerId = DB::table('learners')->insertGetId([
            'code' => $code,
            'class_name' => $className,
            'is_private' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('users')->where('id', $userId)->update(['learner_id' => $learnerId, 'updated_at' => now()]);

        return $learnerId;
    }

    private function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    private function normalizeClassName(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        return preg_match('/^class\s+/i', $trimmed) ? $trimmed : "Class {$trimmed}";
    }

    /**
     * Membandingkan dua label kelas secara case-insensitive sambil mengabaikan awalan "Class "/"Kelas ".
     */
    public static function classesMatch(?string $firstClass, ?string $secondClass): bool
    {
        $normalize = static function (?string $raw): string {
            $cleaned = preg_replace('/\s+/', ' ', trim((string) $raw));
            if ($cleaned === null || $cleaned === '') {
                return '';
            }
            $stripped = preg_replace('/^(?:(?:class|kelas)\s+)+/i', '', $cleaned);

            return mb_strtolower(trim((string) $stripped));
        };

        $first = $normalize($firstClass);
        $second = $normalize($secondClass);

        return $first !== '' && $first === $second;
    }
}
