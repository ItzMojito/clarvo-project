<?php

use App\Services\Tuntas\AdaptiveTheoryService;
use App\Services\Tuntas\GateControllerService;
use App\Services\Tuntas\GeminiSocraticService;
use App\Services\Tuntas\IsomorphicItemGeneratorService;
use App\Services\Tuntas\ProblemTopics;
use App\Services\Tuntas\TuntasAuthService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Clarvo · Ruang Belajar')] class extends Component
{
    /** Locked: browser tidak boleh mengganti identitas sesi atau pelajar di sisi klien. */
    #[Locked]
    public ?int $sessionId = null;
    public string $lang = 'id';
    #[Locked]
    public string $role = 'individual';
    #[Locked]
    public string $learnerCode = 'IND-TAMU';
    #[Locked]
    public string $className = 'Mandiri';
    #[Locked]
    public string $displayName = 'Tamu';
    #[Locked]
    public bool $isPrivate = true;
    #[Locked]
    public bool $isGuest = false;
    #[Locked]
    public int $guestSessionsUsed = 0;
    #[Locked]
    public int $guestSessionLimit = TuntasAuthService::GUEST_SESSION_LIMIT;
    /** Pelajar tanpa PIN atau dengan PIN sementara harus membuat PIN sebelum ruang belajar terbuka. */
    #[Locked]
    public bool $needsPin = false;
    public string $newPin = '';
    public string $newPinConfirm = '';
    public ?string $pinError = null;
    public string $joinCode = '';
    #[Locked]
    public ?string $joinError = null;
    #[Locked]
    public ?string $joinedClass = null;
    public string $problemInput = 'x^2 - 5x + 6 = 0';
    public string $microAnswer = '';
    public array $messages = []; // In-memory only (tidak disimpan ke DB sesuai esai)
    public ?string $formError = null;
    public bool $photoRead = false;
    public ?array $lastResult = null;

    /** Diisi ulang di setiap request; aksi berhenti kalau sesi pelajar baru saja dikeluarkan. */
    private bool $signedOut = false;

    public function boot(TuntasAuthService $authService): void
    {
        if ($authService->signOutIfPinChanged()) {
            $this->signedOut = true;
            $this->redirectRoute('tuntas.landing', ['auth' => 'login', 'role' => 'student']);
        } elseif ($authService->signOutIfAccountDeleted()) {
            $this->signedOut = true;
            $this->redirectRoute('tuntas.landing');
        }
    }

    public function mount(TuntasAuthService $authService): void
    {
        if ($this->signedOut) {
            return;
        }

        $this->lang = TuntasAuthService::locale();
        app()->setLocale($this->lang);
        $this->syncAuthActor($authService);
    }

    private function syncAuthActor(TuntasAuthService $authService): array
    {
        $auth = $authService->ensureWorkspaceAuth();
        $this->role = $auth['role'] ?? 'individual';
        $this->learnerCode = $auth['code'] ?? 'IND-TAMU';
        $this->className = $auth['class_name'] ?? 'Mandiri';
        $this->displayName = $auth['name'] ?? __('Tamu');
        $this->isPrivate = (bool) ($auth['is_private'] ?? true);
        $this->isGuest = $authService->isGuest($auth);
        $this->guestSessionsUsed = $this->isGuest ? $authService->guestSessionsUsed() : 0;
        $this->needsPin = $authService->isPinSetupRequired($auth);

        return $auth;
    }

    private function ownedSession(TuntasAuthService $authService): ?object
    {
        if ($this->signedOut || !$this->sessionId) {
            return null;
        }

        $auth = $this->syncAuthActor($authService);
        if ($this->needsPin) {
            return null;
        }
        $learnerId = !empty($auth['learner_id'])
            ? (int) $auth['learner_id']
            : (int) DB::table('learners')->where('code', $auth['code'] ?? '')->value('id');

        if ($learnerId <= 0) {
            $this->reset('sessionId', 'messages', 'lastResult');

            return null;
        }

        $session = DB::table('learning_sessions')
            ->where('id', $this->sessionId)
            ->where('learner_id', $learnerId)
            ->first();

        if (!$session) {
            $this->reset('sessionId', 'messages', 'lastResult');

            return null;
        }

        return $session;
    }

    private function tutorRateLimitError(array $auth): ?string
    {
        // Tamu dihitung per sesi browser: baris learner-nya baru dibuat di soal pertama, jadi ID-nya berubah di tengah jalan.
        $actorId = $this->isGuest
            ? 'guest:'.session()->getId()
            : (string) ($auth['learner_id'] ?? $auth['code'] ?? session()->getId());
        $ip = (string) (request()?->ip() ?? 'cli');

        $actorMinuteKey = 'clarvo:tutor:actor:'.sha1($actorId);
        $actorLimit = $this->isGuest ? 25 : 40;
        if (RateLimiter::tooManyAttempts($actorMinuteKey, $actorLimit)) {
            $seconds = max(1, RateLimiter::availableIn($actorMinuteKey));

            return __('Terlalu banyak permintaan ke tutor dalam waktu singkat. Coba lagi dalam :seconds detik.', ['seconds' => $seconds]);
        }

        if ($this->isGuest) {
            // Dihitung per IP per hari: tamu baru tanpa cookie tidak mendapat jatah baru.
            $guestIpDayKey = 'clarvo:tutor:guest_ip_day:'.sha1($ip);
            if (RateLimiter::tooManyAttempts($guestIpDayKey, (int) config('tuntas.guest_tutor_requests_per_ip_per_day', 400))) {
                return __('Batas interaksi mode coba dari jaringan ini sudah habis untuk hari ini. Masuk atau daftar untuk lanjut.');
            }

            $guestHourKey = 'clarvo:tutor:guest_hour:'.sha1($actorId);
            if (RateLimiter::tooManyAttempts($guestHourKey, 80)) {
                return __('Batas interaksi mode coba tercapai. Silakan masuk ke akun atau tunggu beberapa saat.');
            }
        }

        $ipKey = 'clarvo:tutor:ip:'.sha1($ip);
        if (RateLimiter::tooManyAttempts($ipKey, 120)) {
            $seconds = max(1, RateLimiter::availableIn($ipKey));

            return __('Terlalu banyak permintaan dari jaringan ini. Tunggu :seconds detik.', ['seconds' => $seconds]);
        }

        // Baru dihitung setelah semua batas lolos, supaya permintaan yang ditolak tidak menghabiskan jatah jaringan.
        if ($this->isGuest) {
            RateLimiter::hit($guestIpDayKey, 86400);
            RateLimiter::hit($guestHourKey, 3600);
        }
        RateLimiter::hit($actorMinuteKey, 60);
        RateLimiter::hit($ipKey, 60);

        return null;
    }

    public function savePin(TuntasAuthService $authService): void
    {
        if ($this->signedOut) {
            return;
        }

        $res = $authService->setStudentPin($this->newPin, $this->newPinConfirm, $this->lang);
        if (!$res['ok']) {
            $this->pinError = $res['error'];

            return;
        }

        $this->reset('newPin', 'newPinConfirm', 'pinError');
        $this->syncAuthActor($authService);
    }

    public function joinClass(TuntasAuthService $authService): void
    {
        if ($this->signedOut) {
            return;
        }

        $res = $authService->joinClassroom($this->joinCode, $this->lang);
        $this->joinError = $res['ok'] ? null : $res['error'];
        $this->joinedClass = $res['class_name'] ?? null;
        if ($res['ok']) {
            $this->reset('joinCode');
            $this->syncAuthActor($authService);
        }
    }

    public function setLang(string $lang): void
    {
        $this->lang = TuntasAuthService::rememberLocale($lang);
        $this->dispatch(
            'clarvo-locale',
            lang: $this->lang,
            title: __('Clarvo · Ruang Belajar')
        );
    }

    public function changeProblem(TuntasAuthService $authService): void
    {
        $this->reset('sessionId', 'messages', 'lastResult');
        $this->guestSessionsUsed = $this->isGuest ? $authService->guestSessionsUsed() : 0;
    }

    /** UU PDP: foto dari anak di bawah 18 tahun baru boleh dikirim dengan persetujuan orang tua/wali. */
    public function allowPhotos(): void
    {
        if (! $this->signedOut) {
            session([TuntasAuthService::PHOTO_CONSENT_SESSION_KEY => true]);
        }
    }

    /** Foto datang sebagai JPEG kecil dari browser, bukan unggahan berkas, supaya tidak pernah tersimpan di server. */
    public function readPhoto(string $image, GeminiSocraticService $gemini, IsomorphicItemGeneratorService $items, TuntasAuthService $authService): void
    {
        $this->photoRead = false;
        $this->formError = null;
        if ($this->signedOut || ! $gemini->canReadPhotos() || ! session(TuntasAuthService::PHOTO_CONSENT_SESSION_KEY)) {
            return;
        }

        $auth = $this->syncAuthActor($authService);
        if ($this->signedOut || $this->needsPin) {
            return;
        }

        $bytes = strlen($image) <= 900000 ? (string) base64_decode($image, true) : '';
        $isJpeg = str_starts_with($bytes, "\xFF\xD8\xFF") && (@getimagesizefromstring($bytes)['mime'] ?? '') === 'image/jpeg';
        if ($isJpeg && $limitMsg = $this->tutorRateLimitError($auth)) {
            $this->formError = $limitMsg;

            return;
        }

        $text = $isJpeg ? (string) $gemini->readProblemPhoto($image) : '';
        if ($text === '' || mb_strlen($text) > 80 || $items->parseProblem($text, $this->lang) === null) {
            $this->formError = __('Soal di foto belum terbaca atau belum didukung. Coba foto lebih dekat dan terang, atau ketik soalnya.');

            return;
        }

        $this->problemInput = $text;
        $this->photoRead = true;
    }

    public function selectPreset(string $equation): void
    {
        $this->photoRead = false;
        $this->problemInput = $equation;
        $this->formError = null;
    }

    public function startNewProblem(GateControllerService $gate, TuntasAuthService $authService): void
    {
        if ($this->signedOut) {
            return;
        }

        $this->formError = null;
        $this->photoRead = false;
        $auth = $this->syncAuthActor($authService);
        if ($this->needsPin) {
            return;
        }

        if ($limitMsg = $this->tutorRateLimitError($auth)) {
            $this->formError = $limitMsg;

            return;
        }

        $guestIpSessionKey = 'clarvo:guest:sessions:ip_day:'.sha1((string) (request()?->ip() ?? 'cli'));
        if ($this->isGuest) {
            $this->guestSessionsUsed = $authService->guestSessionsUsed();
            if ($this->guestSessionsUsed >= $this->guestSessionLimit) {
                $this->formError = __('Batas 3 sesi soal gratis di mode coba sudah tercapai. Silakan masuk atau daftar untuk melanjutkan.');

                return;
            }

            if (RateLimiter::tooManyAttempts($guestIpSessionKey, (int) config('tuntas.guest_sessions_per_ip_per_day', 60))) {
                $this->formError = __('Batas soal mode coba dari jaringan ini sudah habis untuk hari ini. Masuk atau daftar untuk lanjut.');

                return;
            }

            $auth = $authService->ensureGuestLearner();
        }

        $res = $gate->startSession(
            (string) ($auth['code'] ?? $this->learnerCode),
            $this->problemInput,
            (string) ($auth['class_name'] ?? $this->className),
            (bool) ($auth['is_private'] ?? $this->isPrivate),
            $this->lang,
            !empty($auth['learner_id']) ? (int) $auth['learner_id'] : null
        );

        if (!$res['ok']) {
            $this->formError = $res['error'];
            return;
        }

        if ($this->isGuest) {
            $this->guestSessionsUsed = $authService->incrementGuestSessionCount();
            RateLimiter::hit($guestIpSessionKey, 86400);
        }

        $this->sessionId = $res['session_id'];
        $this->messages = isset($res['theory_message'])
            ? [
                [
                    'id'         => uniqid('msg_', true),
                    'sender'     => 'tutor',
                    'text'       => $res['theory_message'],
                    'tier'       => $res['theory_tier'] ?? 'standard',
                    'tier_label' => $res['theory_tier_label'] ?? null,
                ],
                [
                    'id'     => uniqid('msg_', true),
                    'sender' => 'tutor',
                    'text'   => $res['challenge_message'] ?? $res['opening_message'],
                ],
            ]
            : [
                ['id' => uniqid('msg_', true), 'sender' => 'tutor', 'text' => $res['opening_message']],
            ];
        $this->lastResult = null;
        $this->microAnswer = '';
    }

    public function submitAnswer(GateControllerService $gate, TuntasAuthService $authService): void
    {
        if (trim($this->microAnswer) === '') {
            return;
        }

        $session = $this->ownedSession($authService);
        if (!$session) {
            return;
        }

        if ($limitMsg = $this->tutorRateLimitError($authService->ensureWorkspaceAuth())) {
            $this->messages[] = ['id' => uniqid('msg_', true), 'sender' => 'tutor', 'text' => $limitMsg];

            return;
        }

        $input = trim($this->microAnswer);
        $this->messages[] = ['id' => uniqid('msg_', true), 'sender' => 'student', 'text' => $input];
        $this->microAnswer = '';

        $res = $gate->submitAttempt((int) $session->id, $input, $this->lang);
        $this->lastResult = $res;
        $this->messages[] = [
            'id'         => uniqid('msg_', true),
            'sender'     => 'tutor',
            'text'       => $res['tutor_message'],
            'tier'       => $res['theory_tier'] ?? null,
            'tier_label' => $res['theory_tier_label'] ?? null,
        ];
    }

    public function askHint(GateControllerService $gate, TuntasAuthService $authService): void
    {
        $session = $this->ownedSession($authService);
        if (!$session) {
            return;
        }

        if ($limitMsg = $this->tutorRateLimitError($authService->ensureWorkspaceAuth())) {
            $this->messages[] = ['id' => uniqid('msg_', true), 'sender' => 'tutor', 'text' => $limitMsg];

            return;
        }

        $res = $gate->requestHint((int) $session->id, $this->lang);
        $this->messages[] = [
            'id'         => uniqid('msg_', true),
            'sender'     => 'tutor',
            'text'       => $res['message'],
            'tier'       => $res['theory_tier'] ?? null,
            'tier_label' => $res['theory_tier_label'] ?? null,
        ];
    }

    public function continueReview(GateControllerService $gate, TuntasAuthService $authService): void
    {
        $session = $this->ownedSession($authService);
        if (!$session) {
            return;
        }

        if ($limitMsg = $this->tutorRateLimitError($authService->ensureWorkspaceAuth())) {
            $this->messages[] = ['id' => uniqid('msg_', true), 'sender' => 'tutor', 'text' => $limitMsg];

            return;
        }

        $msg = $gate->continueAfterReview((int) $session->id, $this->lang);
        $this->messages[] = ['id' => uniqid('msg_', true), 'sender' => 'tutor', 'text' => $msg];
    }

    public function formatMath(string $text): string
    {
        return AdaptiveTheoryService::formatMathHtml($text);
    }

    public function stepMeta(int $stepOrder, ?object $stepRow = null, string $targetCode = 'quadratic_equations'): array
    {
        if ($targetCode === 'quadratic_equations') {
            return match ($stepOrder) {
                1 => ['num' => '01', 'title' => __('Cek prasyarat'), 'gate_badge' => null, 'pill' => __('Cek prasyarat (label langkah)'), 'pill_sub' => __('aturan tanda')],
                2 => ['num' => '02', 'title' => __('Angka baru'), 'gate_badge' => __('Uji mandiri 1'), 'pill' => __('Uji mandiri 1'), 'pill_sub' => __('angka baru')],
                3 => ['num' => '03', 'title' => __('Tulis bentuk faktor'), 'gate_badge' => null, 'pill' => __('Terpandu'), 'pill_sub' => __('bentuk faktor')],
                4 => ['num' => '04', 'title' => __('Faktorkan soal baru'), 'gate_badge' => __('Uji mandiri 2'), 'pill' => __('Uji mandiri 2'), 'pill_sub' => __('faktor baru')],
                5 => ['num' => '05', 'title' => __('Cari akar'), 'gate_badge' => null, 'pill' => __('Terpandu'), 'pill_sub' => __('nilai x')],
                default => ['num' => '06', 'title' => __('Soal transfer'), 'gate_badge' => null, 'pill' => __('Soal transfer'), 'pill_sub' => __('evaluasi mandiri')],
            };
        }

        $stepType = $stepRow->step_type ?? 'guided';
        $rawTitle = (string) ($stepRow->title ?? __('Langkah :step', ['step' => $stepOrder]));
        $rawSub = (string) ($stepRow->subtitle ?? __('latihan bertahap'));

        return [
            'num'        => str_pad((string) $stepOrder, 2, '0', STR_PAD_LEFT),
            'title'      => AdaptiveTheoryService::stepTitle($rawTitle, $this->lang),
            'gate_badge' => $stepType === 'gate_check' ? __('Uji mandiri 1') : null,
            'pill'       => match ($stepType) {
                'diagnostic' => __('Cek prasyarat (label langkah)'),
                'gate_check' => __('Uji mandiri 1'),
                'transfer'   => __('Soal transfer'),
                default      => __('Terpandu'),
            },
            'pill_sub'   => AdaptiveTheoryService::stepSubtitle($rawSub, $this->lang),
        ];
    }

    public function conceptLabel(string $code, string $fallback): string
    {
        return AdaptiveTheoryService::conceptLabel($code, $fallback, $this->lang);
    }

    public function with(GateControllerService $gate, TuntasAuthService $authService): array
    {
        $session = $this->ownedSession($authService);
        if (!$session) {
            return [
                'session' => null,
                'needsClassroom' => !$this->signedOut && $authService->needsClassroom(),
                'steps' => collect(),
                'masteries' => collect(),
                'activeStep' => null,
                'currentStepNum' => 1,
                'totalSteps' => 6,
                'targetConceptCode' => 'quadratic_equations',
                'targetConceptLabel' => __('Matematika'),
                'remedialReview' => null,
                'solvedSummary' => null,
            ];
        }
        $steps = DB::table('session_steps as ss')
            ->join('step_blueprints as sb', 'sb.id', '=', 'ss.step_blueprint_id')
            ->where('ss.learning_session_id', $this->sessionId)
            ->orderBy('sb.step_order')
            ->select('ss.status', 'sb.step_order', 'sb.title', 'sb.subtitle', 'sb.step_type', 'sb.tracked_concept_id')
            ->get();

        $targetConcept = DB::table('concepts')->where('id', $session->target_concept_id)->first(['id', 'code', 'name']);
        $targetConceptCode = $targetConcept?->code ?? 'quadratic_equations';
        $targetConceptLabel = $this->conceptLabel($targetConceptCode, $targetConcept?->name ?? __('Matematika'));

        // Kumpulkan konsep relevan (target + langkah aktif + rantai prasyaratnya) agar sidebar Penguasaanmu fokus per topik
        $relevantIds = $steps->pluck('tracked_concept_id')->push($session->target_concept_id)->all();
        if ($targetConceptCode === 'quadratic_equations') {
            $prereqIds = DB::table('concepts')
                ->whereIn('code', ['signed_integer_rules', 'integer_product_sum', 'factoring_trinomials', 'quadratic_equations'])
                ->pluck('id')
                ->all();
            $relevantIds = array_merge($relevantIds, $prereqIds);
        } else {
            $prereqIds = DB::table('concept_prerequisites')
                ->whereIn('concept_id', $relevantIds)
                ->pluck('prerequisite_id')
                ->all();
            $relevantIds = array_merge($relevantIds, $prereqIds);
        }
        $relevantIds = array_values(array_unique(array_map('intval', $relevantIds)));

        $masteries = DB::table('concepts as c')
            ->leftJoin('student_masteries as sm', function ($join) use ($session) {
                $join->on('sm.concept_id', '=', 'c.id')->where('sm.learner_id', '=', $session->learner_id);
            })
            ->whereIn('c.id', $relevantIds)
            ->select('c.code', 'c.name', DB::raw('COALESCE(sm.p_l, c.default_p_l0) as p_l'))
            ->orderBy('c.id')
            ->get();

        $totalSteps = max(1, $steps->count());
        $activeStep = $gate->getActiveStepData($this->sessionId);
        $currentStepNum = $activeStep ? (int) $activeStep['step']->step_order : $totalSteps;
        $remedialReview = ($session && $session->status === 'remedial')
            ? $gate->getRemedialReview($this->sessionId, $this->lang)
            : null;
        $solvedSummary = ($session && $session->status === 'completed')
            ? $gate->getSolvedSummary($this->sessionId, $this->lang)
            : null;

        return [
            'session' => $session,
            'steps' => $steps,
            'masteries' => $masteries,
            'activeStep' => $activeStep,
            'currentStepNum' => $currentStepNum,
            'totalSteps' => $totalSteps,
            'targetConceptCode' => $targetConceptCode,
            'targetConceptLabel' => $targetConceptLabel,
            'remedialReview' => $remedialReview,
            'solvedSummary' => $solvedSummary,
        ];
    }
};
?>

<div class="min-h-dvh flex flex-col">
    @php
        $guestSessionsRemaining = max(0, $guestSessionLimit - $guestSessionsUsed);
        $guestSessionLimitReached = $isGuest && $guestSessionsUsed >= $guestSessionLimit;
        $shownName = ($displayName === 'Tamu' || !$displayName) ? __('Tamu') : $displayName;
        if ($role === 'student') {
            $privacyTag = __('Anonim');
            $badgeFull = __('Kode :code', ['code' => $learnerCode]);
            $badgeShort = $learnerCode;
        } elseif ($role === 'teacher') {
            $privacyTag = __('Simulasi');
            $badgeFull = __('Guru · :name', ['name' => $displayName ?: __('Pengajar')]);
            $badgeShort = __('Guru');
        } else {
            $privacyTag = null;
            $badgeFull = $shownName;
            $badgeShort = $shownName;
        }
    @endphp

    <x-kawung-header current="workspace" :lang="$lang" :role="$role" :privacyTag="$privacyTag" :badge="$badgeFull" :mobileBadge="$badgeShort">
        @if (!$session)
            <div class="py-2 sm:py-4 animate-flow-in">
                <p class="text-xs font-bold text-kawung-on-dark-muted">
                    {{ __('Ruang belajar · Tutor matematika Sokratik') }}
                </p>
                <h1 class="text-2xl sm:text-3xl font-bold text-white mt-1 tracking-tight">
                    {{ __('Masukkan soal matematika') }}
                </h1>
                <p class="text-xs text-kawung-on-dark-muted mt-1 max-w-2xl">
                    {{ __('Mendukung persamaan kuadrat, persamaan linear, modulus, hasil bagi, dan rumus dasar lain dengan bimbingan Sokratik serta verifikasi SymPy.') }}
                </p>
            </div>
        @else
            {{-- Equation & Progress Header Inside Kawung Banner --}}
            @php
                $mobileGridClass = match ($totalSteps) {
                    3 => 'grid-cols-3',
                    4 => 'grid-cols-4',
                    5 => 'grid-cols-5',
                    default => 'grid-cols-6',
                };
                $desktopGridClass = match ($totalSteps) {
                    3 => 'md:grid-cols-3',
                    4 => 'md:grid-cols-4',
                    5 => 'md:grid-cols-5',
                    default => 'md:grid-cols-6',
                };
            @endphp
            <div class="space-y-4 animate-flow-in">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold text-kawung-on-dark-muted">
                            {{ __('Soalmu') }} &middot; {{ $targetConceptLabel }}
                        </p>
                        <h1 class="math-expr text-2xl sm:text-4xl font-bold text-white mt-1 tracking-tight">
                            {!! $this->formatMath($session->original_problem_latex) !!}
                        </h1>
                    </div>

                    <div class="flex items-center gap-3 text-xs">
                        <span class="text-kawung-on-dark-muted font-medium tabular-nums hidden sm:inline">
                            {{ __('Langkah') }} <strong class="text-white">{{ $currentStepNum }}</strong> {{ __('dari') }} {{ $totalSteps }}
                        </span>
                        <span class="text-kawung-on-dark-muted font-medium tabular-nums sm:hidden">
                            {{ __('Langkah') }} {{ $currentStepNum }}/{{ $totalSteps }}
                        </span>
                        <button
                            type="button"
                            wire:click="changeProblem"
                            class="text-kawung-gold hover:text-kawung-gold-hover font-bold underline underline-offset-4 transition-colors cursor-pointer px-2 rounded-lg inline-flex items-center min-h-11"
                        >
                            {{ __('Ganti soal') }}
                        </button>
                    </div>
                </div>

                {{-- Mobile Compact Stepper Bar (< md) --}}
                <div class="md:hidden space-y-2" aria-label="{{ __('Progres langkah :current dari :total', ['current' => $currentStepNum, 'total' => $totalSteps]) }}">
                    <div class="grid {{ $mobileGridClass }} gap-2">
                        @foreach ($steps as $st)
                            @php
                                $segClass = match ($st->status) {
                                    'passed' => 'bg-[#EBB134]',
                                    'active' => 'bg-white ring-2 ring-[#EBB134]',
                                    default => 'bg-white/20',
                                };
                            @endphp
                            <div class="h-2 rounded-full transition-[width,background-color] duration-500 {{ $segClass }}"></div>
                        @endforeach
                    </div>
                </div>

                {{-- Desktop Multi-Step Horizontal Stepper (>= md) --}}
                <nav aria-label="{{ __('Tahapan Penyelesaian') }}" class="hidden md:grid {{ $desktopGridClass }} gap-3">
                    @foreach ($steps as $st)
                        @php
                            $meta = $this->stepMeta((int) $st->step_order, $st, $targetConceptCode);
                            $isPassed = $st->status === 'passed';
                            $isActive = $st->status === 'active';
                            $cardStyle = match ($st->status) {
                                'passed' => 'bg-[#EBB134] text-kawung-forest border-[#F4C456] shadow-xs',
                                'active' => 'bg-white text-kawung-forest border-white ring-2 ring-[#EBB134]/70 shadow-lg scale-[1.02]',
                                default => 'bg-white/10 text-white/80 border-white/15 backdrop-blur-xs',
                            };
                        @endphp

                        <div
                            @if($isActive) aria-current="step" @endif
                            data-step-order="{{ (int) $st->step_order }}"
                            data-step-status="{{ $st->status }}"
                            class="step-card-item rounded-xl border p-3 flex flex-col justify-between min-h-[86px] transition-colors duration-300 {{ $cardStyle }}"
                        >
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-xs font-bold tabular-nums {{ $isPassed || $isActive ? 'text-kawung-forest/70' : 'text-kawung-on-dark-muted' }}">
                                    {{ $meta['num'] }}
                                </span>
                                @if ($meta['gate_badge'])
                                    <span class="text-xs font-bold px-2 py-1 rounded {{ $isActive ? 'bg-[#EAF2EF] text-kawung-forest' : ($isPassed ? 'bg-[#092B24]/15 text-kawung-forest' : 'bg-white/10 text-kawung-on-dark-muted') }}">
                                        {{ $meta['gate_badge'] }}
                                    </span>
                                @endif
                            </div>

                            <p class="text-xs font-bold leading-snug mt-2 {{ $isPassed || $isActive ? 'text-kawung-forest' : 'text-white' }}">
                                {{ $meta['title'] }}
                            </p>

                            <p class="text-xs font-semibold mt-2 flex items-center gap-2 {{ $isPassed || $isActive ? 'text-kawung-forest/80' : 'text-kawung-on-dark-muted' }}">
                                @if ($isPassed)
                                    <span aria-hidden="true">✓</span>
                                    <span>{{ __('Selesai (langkah)') }}</span>
                                @elseif ($isActive)
                                    <span class="w-2 h-2 rounded-full bg-[#0B352D] active-beacon" aria-hidden="true"></span>
                                    <span>{{ __('Sekarang') }}</span>
                                @else
                                    <span>{{ __('Terkunci') }}</span>
                                @endif
                            </p>
                        </div>
                    @endforeach
                </nav>
            </div>
        @endif
    </x-kawung-header>

    {{-- Main Body --}}
    <main id="main-content" tabindex="-1" class="flex-1 w-full" data-lang-swap>
        @if ($needsPin)
            {{-- Ruang belajar tertutup sampai pelajar membuat PIN sendiri --}}
            <div class="max-w-md w-full mx-auto px-4 py-8 sm:py-12">
                <section class="bg-white rounded-2xl border border-[#D9E4E0] shadow-sm p-6 sm:p-8 animate-flow-in" aria-labelledby="set-pin-heading">
                    <h2 id="set-pin-heading" class="text-lg sm:text-xl font-bold text-[#0B352D]">
                        {{ __('Buat PIN dulu') }}
                    </h2>
                    <p class="text-sm text-[#526B65] mt-1.5 max-w-[55ch]">
                        {{ __('Kode :code belum punya PIN sendiri. Pilih 4 sampai 6 angka supaya orang lain tidak bisa masuk dengan kodemu.', ['code' => $learnerCode]) }}
                    </p>
                    <form wire:submit="savePin" class="space-y-4 mt-5">
                        <div>
                            <label for="set-pin" class="block text-sm font-semibold text-[#0B352D] mb-1.5">{{ __('PIN baru') }}</label>
                            <input id="set-pin" type="password" inputmode="numeric" autocomplete="new-password" maxlength="6" required wire:model="newPin"
                                class="w-full rounded-xl border border-[#C7D6D1] bg-[#FAFDFC] px-3.5 py-3 text-base text-[#0B352D] focus:bg-white focus:border-[#0B352D]">
                        </div>
                        <div>
                            <label for="set-pin-confirm" class="block text-sm font-semibold text-[#0B352D] mb-1.5">{{ __('Ketik sekali lagi') }}</label>
                            <input id="set-pin-confirm" type="password" inputmode="numeric" autocomplete="new-password" maxlength="6" required wire:model="newPinConfirm"
                                @if ($pinError) aria-describedby="set-pin-error" aria-invalid="true" @endif
                                class="w-full rounded-xl border border-[#C7D6D1] bg-[#FAFDFC] px-3.5 py-3 text-base text-[#0B352D] focus:bg-white focus:border-[#0B352D]">
                        </div>
                        @if ($pinError)
                            <p id="set-pin-error" role="alert" class="text-sm font-semibold text-[#9B2C2C]">{{ $pinError }}</p>
                        @endif
                        <button type="submit" class="w-full py-3 rounded-xl bg-[#0B352D] hover:bg-[#134A3F] text-white text-sm font-bold transition cursor-pointer min-h-[46px]">
                            {{ __('Simpan PIN dan buka ruang belajar') }}
                        </button>
                    </form>
                </section>
            </div>
        @elseif (!$session)
            {{-- Di layar lebar kotak soal dan topik berdampingan, supaya soal yang dipilih langsung terlihat masuk. --}}
            <div class="{{ $guestSessionLimitReached ? 'max-w-3xl' : 'max-w-3xl lg:max-w-7xl lg:grid-cols-2' }} w-full mx-auto px-4 sm:px-6 py-5 sm:py-8 grid grid-cols-1 gap-5 items-start">
                @if ($needsClassroom)
                    {{-- Akun dari sebelum ada kode gabung yang gurunya baru mendaftar belakangan --}}
                    <section class="col-span-full bg-white rounded-2xl border border-[#D9E4E0] shadow-sm p-6 sm:p-8" aria-labelledby="join-class-heading">
                        <h2 id="join-class-heading" class="text-lg font-bold text-kawung-forest">
                            {{ __('Gabung ke kelasmu') }}
                        </h2>
                        <p class="text-sm text-kawung-muted mt-2 max-w-[60ch]">
                            {{ __('Akunmu belum masuk kelas, jadi gurumu belum bisa melihat kemajuanmu. Minta kode 6 karakter dari gurumu. Kamu tetap bisa berlatih tanpa kode ini.') }}
                        </p>
                        <form wire:submit="joinClass" class="mt-4">
                            <label for="join-class-code" class="block text-xs font-bold text-kawung-forest mb-2">{{ __('Kode gabung kelas') }}</label>
                            <div class="flex flex-col sm:flex-row gap-2">
                                <input id="join-class-code" type="text" wire:model="joinCode" required maxlength="12" autocomplete="off" autocapitalize="characters" spellcheck="false"
                                    @if ($joinError) aria-describedby="join-class-error" aria-invalid="true" @endif
                                    class="flex-1 min-w-0 rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base font-semibold text-kawung-forest focus:bg-white focus:border-[#0B352D]">
                                <button type="submit" class="px-6 py-3 rounded-xl bg-[#0B352D] hover:bg-[#134A3F] text-white text-sm font-bold transition cursor-pointer min-h-12 whitespace-nowrap">
                                    {{ __('Gabung kelas') }}
                                </button>
                            </div>
                            @if ($joinError)
                                <p id="join-class-error" role="alert" class="mt-2 text-sm font-semibold text-[#9B2C2C]">{{ $joinError }}</p>
                            @endif
                        </form>
                    </section>
                @elseif ($joinedClass)
                    <p role="status" class="col-span-full rounded-xl bg-kawung-sage border border-[#DCE6E2] px-4 py-3 text-sm font-semibold text-kawung-forest">
                        {{ __('Kamu sudah bergabung ke :class.', ['class' => $joinedClass]) }}
                    </p>
                @endif

                <section class="min-w-0 bg-white rounded-2xl border border-[#D9E4E0] shadow-sm overflow-hidden animate-flow-in animate-flow-delay-1">

                    <div class="p-6 sm:p-8">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                            <h2 class="text-lg font-bold text-kawung-forest">
                                {{ __('Mulai sesi belajar') }}
                            </h2>
                            @if ($role === 'student')
                                <span class="inline-flex items-center px-2 py-1 rounded-full bg-[#EAF2EF] text-kawung-forest text-xs font-bold">
                                    {{ __('Anonim · Kode :code (:class)', ['code' => $learnerCode, 'class' => $className]) }}
                                </span>
                            @elseif ($role === 'teacher')
                                <span class="inline-flex items-center px-2 py-1 rounded-full bg-[#EAF2EF] text-kawung-forest text-xs font-bold">
                                    {{ __('Simulasi Ruang Belajar Guru') }}
                                </span>
                            @elseif ($isGuest)
                                <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-bold tabular-nums {{ $guestSessionLimitReached ? 'bg-[#EBB134] text-kawung-forest' : 'bg-[#EAF2EF] text-kawung-forest' }}">
                                    @if ($guestSessionLimitReached)
                                        {{ __('Batas mode coba (:limit/:limit soal)', ['limit' => $guestSessionLimit]) }}
                                    @else
                                        {{ __('Mode coba · Sisa :left/:limit soal', ['left' => $guestSessionsRemaining, 'limit' => $guestSessionLimit]) }}
                                    @endif
                                </span>
                            @endif
                        </div>

                        <p class="text-xs text-kawung-muted">
                            @if ($isGuest)
                                {{ __('Mode coba bisa dipakai untuk :limit soal dulu tanpa akun. Setelahnya, masuk atau daftar untuk lanjut.', ['limit' => $guestSessionLimit]) }}
                            @elseif ($role === 'individual')
                                {{ __('Ruang latihan ini sepenuhnya pribadi: tanpa kode kelas, dan sesimu tidak muncul di daftar pantauan kelas mana pun.') }}
                            @elseif ($role === 'teacher')
                                {{ __('Coba pengalaman belajar Sokratik sebagai simulasi. Percobaan simulasi ini bersifat privat dan tidak mengotori daftar pantauan kelas.') }}
                            @else
                                {{ __('Identitasmu dijaga sebagai kode anonim. Teks jawaban dan percakapan tidak pernah disimpan ke server.') }}
                            @endif
                        </p>

                        @if ($guestSessionLimitReached)
                            <div class="mt-6 rounded-2xl bg-[#0B352D] text-white p-5 sm:p-6 border border-[#1B574B] shadow-md space-y-4">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="px-2 py-1 rounded-lg bg-[#EBB134] text-kawung-forest text-xs font-bold tabular-nums">
                                        {{ __('Batas mode coba tercapai (:limit/:limit soal)', ['limit' => $guestSessionLimit]) }}
                                    </span>
                                </div>
                                <div class="space-y-2">
                                    <h3 class="text-base sm:text-lg font-bold text-white leading-snug">
                                        {{ __('Masuk untuk lanjut latihan') }}
                                    </h3>
                                    <p class="text-xs text-kawung-on-dark-muted leading-relaxed">
                                        {{ __('Jatah :limit soal di mode coba sudah terpakai. Masuk ke akunmu atau daftar dulu supaya bisa lanjut ke soal berikutnya.', ['limit' => $guestSessionLimit]) }}
                                    </p>
                                </div>
                                <div class="pt-1 flex flex-wrap gap-2">
                                    <a
                                        href="{{ route('tuntas.auth-redirect', ['mode' => 'login', 'role' => 'student']) }}"
                                        class="px-5 py-3 rounded-xl bg-[#EBB134] hover:bg-[#F5C04B] text-kawung-forest text-sm font-bold transition inline-flex items-center min-h-[44px]"
                                    >
                                        {{ __('Masuk ke akun') }}
                                    </a>
                                    <a
                                        href="{{ route('tuntas.auth-redirect', ['mode' => 'register', 'role' => 'individual']) }}"
                                        class="clarvo-glass-btn px-5 py-3 rounded-xl text-white text-sm font-semibold inline-flex items-center min-h-[44px]"
                                    >
                                        {{ __('Buat akun baru') }}
                                    </a>
                                </div>
                            </div>
                        @else
                        <form wire:submit="startNewProblem" class="mt-6 space-y-4" data-math-wrapper>
                            @php $photosOn = app(GeminiSocraticService::class)->canReadPhotos(); @endphp
                            <div x-data="{ photo: false }">
                                <label for="problem-input" class="block text-xs font-bold text-kawung-forest mb-2">
                                    {{ __('Masukkan soal') }}
                                </label>
                                <x-math-field
                                    id="problem-input"
                                    keypad-id="problem-math-keypad"
                                    wire:model="problemInput"
                                    required
                                    :placeholder="__('contoh: x^2 - 5x + 6 = 0, 17 mod 5, 19 / 4, atau 2x + 6 = 14')"
                                >
                                    <button type="button" class="math-tool" aria-controls="photo-panel" aria-expanded="false" x-bind:aria-expanded="photo" x-on:click="photo = !photo">
                                        <x-icon name="camera" :size="20" />
                                        <span class="math-tool-label">
                                            {{ __('Foto soal') }}
                                            @unless ($photosOn)
                                                <span class="math-tool-soon">{{ __('Segera hadir') }}</span>
                                            @endunless
                                        </span>
                                    </button>
                                </x-math-field>

                                <div id="photo-panel" x-show="photo" x-cloak class="mt-2 rounded-xl border-2 border-dashed border-[#9DB2AB] bg-[#FAFDFC] p-4 sm:p-6">
                                    @if ($photosOn)
                                        <div class="space-y-2">
                                            @if (session(TuntasAuthService::PHOTO_CONSENT_SESSION_KEY))
                                                <label class="photo-button" wire:key="photo-file">
                                                    <input type="file" accept="image/*" data-problem-photo class="sr-only" aria-describedby="photo-note">
                                                    <x-icon name="camera" :size="16" />
                                                    <span wire:loading.remove wire:target="readPhoto">{{ __('Baca soal dari foto') }}</span>
                                                    <span wire:loading wire:target="readPhoto" role="status">{{ __('Membaca foto...') }}</span>
                                                </label>
                                            @else
                                                <p class="text-sm font-semibold text-kawung-forest">{{ __('Baca soal dari foto') }}</p>
                                                <label class="flex min-h-11 items-start gap-2 py-2 text-sm text-kawung-forest cursor-pointer" wire:key="photo-age">
                                                    <input type="checkbox" wire:click="allowPhotos" aria-describedby="photo-note" class="size-5 shrink-0 accent-[#0B352D] cursor-pointer">
                                                    <span>{{ __('Saya berusia 18 tahun ke atas, atau orang tua/wali saya setuju foto soal dikirim ke Google Gemini.') }}</span>
                                                </label>
                                            @endif
                                            <p id="photo-note" class="text-xs text-kawung-muted">
                                                {{ __('Foto dikirim ke Google Gemini untuk dibaca. Clarvo tidak menyimpannya. Pastikan hanya soal yang terlihat, tanpa nama atau wajah.') }}
                                            </p>
                                            @if ($photoRead)
                                                <p role="status" class="text-xs font-semibold text-kawung-forest">{{ __('Periksa dulu soal yang terbaca, lalu tekan Mulai belajar.') }}</p>
                                            @endif
                                        </div>
                                    @else
                                        <p class="text-base font-bold text-kawung-forest">{{ __('Foto soal belum tersedia') }}</p>
                                        <p class="mt-1 text-sm text-kawung-muted">
                                            {{ __('Nanti kamu bisa memotret soal dari buku. Clarvo menuliskannya ke kotak di atas, lalu kamu memeriksanya sebelum mulai.') }}
                                        </p>
                                    @endif
                                </div>
                            </div>

                            @if ($formError)
                                <div role="alert" class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs font-semibold text-rose-800 flex items-start gap-2">
                                    <x-icon name="warning" :size="16" class="mt-1" />
                                    <span>{{ $formError }}</span>
                                </div>
                            @endif

                            <button
                                type="submit"
                                data-math-dock-anchor
                                class="w-full py-4 px-6 rounded-xl bg-[#EBB134] hover:bg-[#F5C04B] text-kawung-forest text-sm font-bold shadow-xs transition cursor-pointer flex items-center justify-center gap-2 min-h-[48px]"
                            >
                                <span wire:loading.remove wire:target="startNewProblem">{{ __('Mulai belajar') }}</span>
                                <span wire:loading wire:target="startNewProblem">{{ __('Menyiapkan ruang belajar...') }}</span>
                            </button>

                            <x-math-keyboard keypad-id="problem-math-keypad" input-id="problem-input" mode="problem" :lang="$lang" />
                        </form>
                        @endif

                        <div class="mt-5 pt-4 border-t border-[#EAF0EE] flex flex-wrap items-center justify-between gap-2 text-xs text-kawung-muted">
                            <span class="flex items-center gap-2">
                                <x-icon name="shield" :size="14" />
                                <span>{{ __('Kunci jawaban tidak pernah dikirimkan ke AI maupun ditampilkan sebelum tuntas.') }}</span>
                            </span>
                            <button
                                type="button"
                                data-open-dialog="clarvo-welcome-dialog"
                                class="inline-flex items-center min-h-11 font-bold text-kawung-forest hover:text-kawung-forest underline underline-offset-2 cursor-pointer"
                            >
                                {{ __('Daftar soal yang didukung') }}
                            </button>
                        </div>
                    </div>
                </section>

                @unless ($guestSessionLimitReached)
                    <section class="min-w-0 bg-white rounded-2xl border border-[#D9E4E0] shadow-sm p-4 sm:p-8" aria-labelledby="topics-heading" x-data="{ topic: 0 }">
                        <h2 id="topics-heading" class="text-lg font-bold text-kawung-forest">{{ __('Belum punya soal?') }}</h2>
                        <p class="text-sm text-kawung-muted">{{ __('Pilih topik, baca idenya, lalu ambil satu soal.') }}</p>

                        <div role="tablist" aria-labelledby="topics-heading" class="mt-3 sm:mt-4 grid auto-rows-fr grid-cols-2 sm:grid-cols-3 lg:grid-cols-2 xl:grid-cols-3 gap-2">
                            @foreach (ProblemTopics::all($lang) as $i => $topic)
                                <button
                                    type="button"
                                    role="tab"
                                    id="topic-tab-{{ $i }}"
                                    aria-controls="topic-panel-{{ $i }}"
                                    aria-selected="{{ $i === 0 ? 'true' : 'false' }}"
                                    x-bind:aria-selected="topic === {{ $i }}"
                                    x-bind:tabindex="topic === {{ $i }} ? 0 : -1"
                                    x-on:click="topic = {{ $i }}"
                                    class="topic-tab"
                                >
                                    <span class="block text-sm sm:text-base font-bold">{{ $topic['title'] }}</span>
                                    <span class="topic-tab-sub hidden sm:block text-sm">{{ $topic['subtitle'] }}</span>
                                </button>
                            @endforeach
                        </div>

                        {{-- Semua panel bertumpuk di satu sel, jadi tingginya sama dan halaman tidak bergeser saat topik diganti. --}}
                        <div class="mt-3 sm:mt-6 grid">
                        @foreach (ProblemTopics::all($lang) as $i => $topic)
                            <div role="tabpanel" id="topic-panel-{{ $i }}" aria-labelledby="topic-tab-{{ $i }}" x-bind:class="{ 'invisible': topic !== {{ $i }} }" class="col-start-1 row-start-1 min-w-0 flex flex-col {{ $i > 0 ? 'invisible' : '' }}">
                                <p class="flex-1 rounded-xl bg-kawung-sage p-3 sm:p-4 text-sm sm:text-base text-kawung-forest text-pretty">{{ $topic['idea'] }}</p>
                                <ul class="mt-1 sm:mt-4 divide-y divide-[#EAF0EE]">
                                    @foreach ($topic['questions'] as $level => $question)
                                        <li class="grid grid-cols-[minmax(0,1fr)_auto] sm:grid-cols-[4rem_minmax(0,1fr)_auto] items-center gap-x-4 py-2 sm:py-3">
                                            <span class="text-sm text-kawung-muted">{{ [__('Mudah'), __('Sedang'), __('Sulit')][$level] }}</span>
                                            <span class="math-text max-sm:col-start-1 text-base sm:text-lg font-semibold text-kawung-forest" wire:key="topic-{{ $question }}" wire:ignore data-math-text="{{ $question }}">{{ $question }}</span>
                                            <button
                                                type="button"
                                                data-use-problem
                                                wire:click="selectPreset('{{ $question }}')"
                                                aria-label="{{ __('Pakai soal') }}: {{ $question }}"
                                                class="max-sm:col-start-2 max-sm:row-span-2 max-sm:row-start-1 min-h-11 px-4 rounded-lg border border-[#0B352D] text-sm font-bold transition cursor-pointer {{ trim($problemInput) === $question ? 'bg-[#0B352D] text-white' : 'bg-white text-kawung-forest hover:bg-[#EAF2EF]' }}"
                                            >
                                                {{ __('Pakai soal') }}
                                            </button>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                        </div>
                    </section>
                @endunless
            </div>
        @else
            <div class="max-w-7xl w-full mx-auto px-4 sm:px-6 py-5 sm:py-6 grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                {{-- KOLOM UTAMA (KIRI/TENGAH): TUTOR & KOTAK AKSI KAWUNG --}}
                <section class="lg:col-span-8 bg-white rounded-2xl border border-[#D9E4E0] p-4 sm:p-6 shadow-xs flex flex-col gap-4 animate-flow-in animate-flow-delay-1" aria-labelledby="tutor-heading">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="tutor-heading" class="text-sm font-bold text-kawung-forest">Tutor</h2>
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($isGuest)
                                <span class="text-xs font-bold px-2 py-1 rounded-full tabular-nums bg-kawung-sage text-kawung-forest border border-[#DCE6E2]">
                                    {{ __('Mode coba · Soal :used/:limit', ['used' => $guestSessionsUsed, 'limit' => $guestSessionLimit]) }}
                                </span>
                            @endif
                            <span class="text-xs font-semibold text-kawung-muted bg-[#EAF2EF] px-2 py-1 rounded-full">
                                {{ __('Bimbingan Sokratik') }}
                            </span>
                        </div>
                    </div>

                    {{-- Feed Dialog (In-memory Livewire) --}}
                    <div
                        id="tutor-chat-feed"
                        aria-live="polite"
                        class="chat-scroll-region space-y-3 max-h-[280px] sm:max-h-[360px] overflow-y-auto pr-1"
                    >
                        @foreach ($messages as $m)
                            <div wire:key="{{ $m['id'] ?? $loop->index }}">
                                @if ($m['sender'] === 'tutor')
                                    <div class="chat-bubble-flow flex justify-start">
                                        <div class="bg-[#EAF2EF] text-kawung-forest rounded-2xl rounded-tl-xs px-4 py-3 text-sm leading-relaxed max-w-[92%] sm:max-w-[85%] border border-[#DAE8E3] space-y-2">
                                            @if (!empty($m['tier_label']))
                                                @php
                                                    $tierBadgeStyle = match ($m['tier'] ?? 'standard') {
                                                        'baby'     => 'bg-amber-100 text-amber-900 border-amber-300/80',
                                                        'advanced' => 'bg-[#0B352D] text-kawung-gold border-[#1B574B]',
                                                        default    => 'bg-white text-kawung-forest border-[#C5DDD5]',
                                                    };
                                                    $tierIcon = match ($m['tier'] ?? 'standard') {
                                                        'baby'     => 'sprout',
                                                        'advanced' => 'graduation',
                                                        default    => 'book',
                                                    };
                                                @endphp
                                                <div>
                                                    <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-bold border {{ $tierBadgeStyle }}">
                                                        <x-icon :name="$tierIcon" :size="14" />
                                                        <span>{{ $m['tier_label'] }}</span>
                                                    </span>
                                                </div>
                                            @endif
                                            <span class="visually-hidden">{{ __('Tutor Clarvo: ') }}</span>
                                            <div class="math-expr whitespace-pre-line">{!! $this->formatMath($m['text']) !!}</div>
                                        </div>
                                    </div>
                                @else
                                    <div class="chat-bubble-flow flex justify-end">
                                        <div class="bg-[#0B352D] text-white rounded-2xl rounded-tr-xs px-4 py-2 text-sm font-bold shadow-xs max-w-[80%]">
                                            <span class="visually-hidden">{{ __('Jawabanmu: ') }}</span>
                                            {{ $m['text'] }}
                                        </div>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    {{-- Kotak Aksi Aktif (Remedial / Completed / Micro-Check) --}}
                    @if ($session->status === 'remedial')
                        <div class="gate-card-flow rounded-2xl bg-[#0B352D] text-white p-5 sm:p-6 border border-[#1B574B] shadow-md space-y-4">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="px-2 py-1 rounded-lg bg-[#EBB134] text-kawung-forest text-xs font-bold">
                                    {{ $remedialReview['badge'] ?? __('Ulasan singkat') }}
                                </span>
                                <span class="text-xs font-medium text-kawung-on-dark-muted">{{ $remedialReview['title'] ?? __('penyegaran konsep') }}</span>
                            </div>

                            <p class="text-sm sm:text-base text-white leading-relaxed math-expr">
                                {!! $this->formatMath($remedialReview['body'] ?? '') !!}
                            </p>

                            <div class="pt-1">
                                <button
                                    type="button"
                                    wire:click="continueReview"
                                    class="px-5 py-3 rounded-xl bg-[#EBB134] hover:bg-[#F5C04B] text-kawung-forest text-sm font-bold transition cursor-pointer min-h-[44px]"
                                >
                                    <span wire:loading.remove wire:target="continueReview">{{ __('Lanjutkan dengan angka baru') }}</span>
                                    <span wire:loading wire:target="continueReview">{{ __('Menyiapkan soal...') }}</span>
                                </button>
                            </div>
                        </div>
                    @elseif ($session->status === 'completed')
                        <div class="gate-card-flow rounded-2xl bg-[#0B352D] text-white p-5 sm:p-6 border-2 border-[#EBB134] shadow-md space-y-4">
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-1 rounded-lg bg-[#EBB134] text-kawung-forest text-xs font-bold">
                                    ✓ {{ __('Sesi Tuntas') }}
                                </span>
                                <span class="text-xs font-medium text-kawung-on-dark-muted">{{ __('nilai penguasaan tercapai') }}</span>
                            </div>

                            <p class="text-base sm:text-lg font-bold leading-snug">
                                {{ __('Selamat! Kamu menyelesaikan seluruh tahapan dan soal transfer secara mandiri.') }}
                            </p>

                            @if ($solvedSummary)
                                <div class="rounded-xl bg-white/10 border border-[#EBB134]/60 px-4 py-3 space-y-1">
                                    <p class="text-xs font-bold uppercase tracking-wide text-kawung-gold">
                                        {{ __('Jawaban akhir soalmu') }}
                                    </p>
                                    <p class="math-expr text-base sm:text-lg font-bold text-white leading-snug">
                                        {!! $this->formatMath($solvedSummary['summary']) !!}
                                    </p>
                                </div>
                            @endif

                            <p class="text-xs text-kawung-on-dark-muted">
                                {{ __('Semua pembuktian dikerjakan mandiri tanpa bocoran kunci jawaban.') }}
                            </p>

                            <div class="pt-1 flex flex-wrap gap-2">
                                @if ($guestSessionLimitReached)
                                    <a
                                        href="{{ route('tuntas.auth-redirect', ['mode' => 'login', 'role' => 'student']) }}"
                                        class="px-5 py-3 rounded-xl bg-[#EBB134] hover:bg-[#F5C04B] text-kawung-forest text-sm font-bold transition inline-flex items-center min-h-[44px]"
                                    >
                                        {{ __('Masuk untuk soal berikutnya') }}
                                    </a>
                                    <a
                                        href="{{ route('tuntas.auth-redirect', ['mode' => 'register', 'role' => 'individual']) }}"
                                        class="clarvo-glass-btn px-5 py-3 rounded-xl text-white text-sm font-semibold inline-flex items-center min-h-[44px]"
                                    >
                                        {{ __('Buat akun baru') }}
                                    </a>
                                @else
                                    <button
                                        type="button"
                                        wire:click="changeProblem"
                                        class="px-5 py-3 rounded-xl bg-[#EBB134] hover:bg-[#F5C04B] text-kawung-forest text-sm font-bold transition cursor-pointer min-h-[44px]"
                                    >
                                        {{ __('Coba Soal Baru') }}
                                    </button>
                                @endif
                                @if ($role === 'teacher')
                                    <a
                                        href="{{ route('tuntas.teacher') }}"
                                        class="px-5 py-3 rounded-xl border border-white/25 bg-white/5 hover:bg-white/15 text-white text-sm font-semibold transition inline-flex items-center min-h-[44px]"
                                    >
                                        {{ __('Lihat Dasbor Guru') }}
                                    </a>
                                @endif
                            </div>
                        </div>
                    @elseif ($activeStep && $activeStep['item'])
                        @php
                            $activeMeta = $this->stepMeta((int) $activeStep['step']->step_order, $activeStep['step'], $targetConceptCode);
                        @endphp
                        <div class="gate-card-flow rounded-2xl bg-[#0B352D] text-white p-5 sm:p-6 shadow-md space-y-4">
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-1 rounded-lg bg-[#EBB134] text-kawung-forest text-xs font-bold">
                                    {{ $activeMeta['pill'] }}
                                </span>
                                <span class="text-xs font-medium text-kawung-on-dark-muted">
                                    {{ $activeMeta['pill_sub'] }}
                                </span>
                            </div>

                            <p class="math-expr text-lg font-bold text-white leading-snug">
                                {!! $this->formatMath($activeStep['item']['prompt']) !!}
                            </p>

                            <form wire:submit="submitAnswer" class="space-y-2" data-math-wrapper>
                                <label for="micro-answer" class="block text-xs font-medium text-kawung-on-dark-muted">
                                    {{ __('Jawabanmu atau Tanya Tutor AI') }}
                                </label>

                                <div class="space-y-3">
                                    <x-math-field
                                        id="micro-answer"
                                        keypad-id="answer-math-keypad"
                                        wire:model="microAnswer"
                                        enterkeyhint="send"
                                        :placeholder="$activeStep['item']['placeholder']"
                                    />
                                    <div class="flex gap-2" data-math-dock-anchor>
                                        <button
                                            type="submit"
                                            class="flex-[2] px-6 py-3 rounded-xl bg-[#EBB134] hover:bg-[#F5C04B] text-kawung-forest text-sm font-bold transition cursor-pointer min-h-[48px] whitespace-nowrap"
                                        >
                                            <span wire:loading.remove wire:target="submitAnswer">{{ __('Periksa') }}</span>
                                            <span wire:loading wire:target="submitAnswer">{{ __('Memeriksa...') }}</span>
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="askHint"
                                            class="flex-1 px-5 py-3 rounded-xl border border-white/30 bg-white/5 hover:bg-white/15 text-white text-sm font-semibold transition cursor-pointer min-h-[48px] whitespace-nowrap"
                                        >
                                            <span wire:loading.remove wire:target="askHint">{{ __('Petunjuk') }}</span>
                                            <span wire:loading wire:target="askHint">{{ __('Memuat...') }}</span>
                                        </button>
                                    </div>
                                </div>

                                <x-math-keyboard keypad-id="answer-math-keypad" input-id="micro-answer" mode="answer" :lang="$lang" />
                            </form>

                            <p class="text-xs text-kawung-on-dark-muted pt-1">
                                {{ __('Jawaban akhir tidak pernah ditampilkan.') }}
                            </p>
                        </div>
                    @endif
                </section>

                {{-- KOLOM KANAN: PENGUASAANMU (BKT) --}}
                <aside class="lg:col-span-4 bg-white rounded-2xl border border-[#D9E4E0] p-5 sm:p-6 shadow-xs space-y-5 animate-flow-in animate-flow-delay-2" aria-labelledby="mastery-heading">
                    <div class="flex items-center justify-between">
                        <h2 id="mastery-heading" class="text-sm font-bold text-kawung-forest">
                            {{ __('Penguasaanmu') }}
                        </h2>
                        <span class="text-xs font-bold text-kawung-forest bg-[#EAF2EF] px-2 py-1 rounded-full tabular-nums">
                            {{ __('Target skor 0,85') }}
                        </span>
                    </div>

                    <div class="space-y-4">
                        @foreach ($masteries as $m)
                            @php
                                $val = (float) $m->p_l;
                                $pct = round($val * 100);
                                $passed = $val >= 0.85;
                                $label = $this->conceptLabel($m->code, $m->name);
                            @endphp
                            <div class="space-y-2">
                                <div class="flex items-baseline justify-between gap-2">
                                    <span class="text-xs font-medium text-kawung-muted">{{ $label }}</span>
                                    <span class="text-base sm:text-lg font-bold tabular-nums {{ $passed ? 'text-emerald-700' : 'text-kawung-forest' }}">
                                        {{ \App\Services\Tuntas\TuntasAuthService::number($val, $lang) }}
                                    </span>
                                </div>

                                <div
                                    class="mastery-bar-track relative h-2.5 w-full bg-[#DCE4E1] rounded-full overflow-visible"
                                    data-mastery-code="{{ $m->code }}"
                                    data-mastery-value="{{ $val }}"
                                >
                                    <div
                                        class="mastery-bar-fill relative h-full rounded-full overflow-hidden {{ $passed ? 'bg-emerald-600' : 'bg-[#0E4D42]' }}"
                                        style="width: {{ min($pct, 100) }}%"
                                    ></div>
                                    {{-- Garis Kuning Target Skor 0.85 --}}
                                    <div
                                        class="gate-threshold-mark absolute -top-1 -bottom-1 w-[3px] bg-[#D49B27] rounded-full shadow-xs"
                                        style="left: 85%"
                                        title="{{ __('Target nilai penguasaan 0,85') }}"
                                        aria-hidden="true"
                                    ></div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="pt-3 border-t border-[#E6EEEC] space-y-2 text-xs text-kawung-muted leading-relaxed">
                        <p>
                            {!! __('Garis kuning = target skor <strong class="text-kawung-forest">0,85</strong>. Hanya jawaban mandiri yang sudah diperiksa yang menaikkan skor.') !!}
                        </p>
                        <div class="flex items-center justify-between pt-1 text-xs font-semibold text-kawung-forest">
                            <span>{{ __('Petunjuk digunakan') }}</span>
                            <span class="px-2 py-1 rounded-full bg-[#EAF2EF] text-kawung-forest font-bold tabular-nums">
                                {{ $session->hints_used }}
                            </span>
                        </div>
                    </div>
                </aside>
            </div>
        @endif
    </main>
</div>
