<?php

use App\Services\Tuntas\AdaptiveTheoryService;
use App\Services\Tuntas\TuntasAuthService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Clarvo · Dasbor Guru')] class extends Component
{
    public string $lang = 'id';
    public string $filter = 'all';
    public string $search = '';
    #[Locked]
    public string $teacherName = 'Pengajar';
    #[Locked]
    public string $teacherClass = 'Class X-2';
    /** PIN sementara hasil reset, hanya ditampilkan sekali ke guru yang mereset. */
    #[Locked]
    public ?array $resetNotice = null;
    #[Locked]
    public ?string $resetError = null;

    public function mount(TuntasAuthService $authService): mixed
    {
        $this->lang = TuntasAuthService::locale();
        $auth = $authService->current();
        if (!$auth || ($auth['role'] ?? '') !== 'teacher') {
            return $this->redirectRoute('tuntas.landing', ['auth' => 'login', 'role' => 'teacher']);
        }

        $this->teacherName = $auth['name'] ?? ($this->lang === 'en' ? 'Instructor' : 'Pengajar');
        $this->teacherClass = $auth['class_name'] ?? 'Class X-2';
        return null;
    }

    public function setLang(string $lang): void
    {
        $this->lang = in_array($lang, ['id', 'en'], true) ? $lang : 'id';
        session([TuntasAuthService::LOCALE_SESSION_KEY => $this->lang]);
        $this->dispatch(
            'clarvo-locale',
            lang: $this->lang,
            title: $this->lang === 'en' ? 'Clarvo · Teacher Dashboard' : 'Clarvo · Dasbor Guru'
        );
    }

    public function resetPin(int $learnerId, TuntasAuthService $authService): void
    {
        $res = $authService->resetStudentPin($learnerId, $this->lang);
        $this->resetNotice = $res['ok'] ? ['code' => $res['code'], 'pin' => $res['pin']] : null;
        $this->resetError = $res['ok'] ? null : $res['error'];
    }

    public function setFilter(string $filter): void
    {
        $this->filter = $filter;
    }

    public function formatMath(string $text): string
    {
        return AdaptiveTheoryService::formatMathHtml($text);
    }

    public function conceptLabel(string $code, string $fallback): string
    {
        return AdaptiveTheoryService::conceptLabel($code, $fallback, $this->lang);
    }

    /**
     * Catatan dari GateControllerService berupa JSON {concept_code, concept, step}; catatan lama masih teks biasa.
     */
    public function helpNote(?string $note): ?string
    {
        $parts = $note ? json_decode($note, true) : null;
        $sep = $this->lang === 'en' ? ' (at ' : ' (di ';

        return is_array($parts)
            ? $this->conceptLabel($parts['concept_code'] ?? '', $parts['concept'] ?? '').$sep.$this->stepLabel($parts['step'] ?? '').')'
            : $note;
    }

    public function stepLabel(string $raw): string
    {
        if ($this->lang === 'en') {
            return match ($raw) {
                'Prerequisite check' => '01 · Prerequisite check',
                'Gate 1: new numbers' => '02 · Self-check 1: New numbers',
                'Write the factor form' => '03 · Write factor form',
                'Gate 2: factor a new one' => '04 · Self-check 2: Factor new one',
                'Find the roots' => '05 · Find the roots',
                'Transfer problem' => '06 · Transfer problem',
                'Short review' => 'Short review (Remedial)',
                'Completed' => 'Completed',
                default => AdaptiveTheoryService::stepTitle($raw, 'en'),
            };
        }

        return match ($raw) {
            'Prerequisite check' => '01 · Cek prasyarat',
            'Gate 1: new numbers' => '02 · Uji mandiri 1: Angka baru',
            'Write the factor form' => '03 · Tulis bentuk faktor',
            'Gate 2: factor a new one' => '04 · Uji mandiri 2: Faktorkan soal baru',
            'Find the roots' => '05 · Cari akar',
            'Transfer problem' => '06 · Soal transfer',
            'Short review' => 'Ulasan singkat (Remedial)',
            'Completed' => 'Selesai',
            default => AdaptiveTheoryService::stepTitle($raw, 'id'),
        };
    }

    public function with(TuntasAuthService $authService): array
    {
        $en = $this->lang === 'en';
        $dec = $en ? '.' : ',';
        $thou = $en ? ',' : '.';

        $auth = $authService->current();
        if (!$auth || ($auth['role'] ?? '') !== 'teacher') {
            return [
                'rows'  => collect(),
                'stats' => ['total' => 0, 'needs_help' => 0, 'completed' => 0, 'active' => 0],
                'classrooms' => collect(),
            ];
        }

        $this->teacherName = $auth['name'] ?? ($en ? 'Instructor' : 'Pengajar');
        $this->teacherClass = $auth['class_name'] ?? 'Class X-2';

        // Dasbor hanya memuat kelas milik guru ini; nama kelas yang sama milik guru lain tidak ikut terbaca.
        $classrooms = DB::table('classrooms')
            ->where('teacher_user_id', (int) ($auth['user_id'] ?? 0))
            ->orderBy('id')
            ->get(['id', 'name', 'join_code', 'is_demo']);
        $classroomIds = $classrooms->pluck('id')->all();

        $sessions = $classroomIds === []
            ? collect()
            // leftJoin: pelajar yang baru bergabung tetap tampil, supaya guru tahu mereka masuk dan bisa mereset PIN-nya.
            : DB::table('learners as l')
                ->leftJoin('learning_sessions as ls', 'ls.learner_id', '=', 'l.id')
                ->where('l.is_private', false)
                ->whereIn('l.classroom_id', $classroomIds)
                ->select(
                    'ls.id', 'l.id as learner_id', 'l.code as learner_code', 'l.class_name',
                    'ls.original_problem_latex', 'ls.status', 'ls.current_step_label',
                    'ls.completed_steps_count', 'ls.hints_used', 'ls.needs_help_note', 'ls.updated_at'
                )
                ->orderByDesc('ls.updated_at')
                ->get()
                // Satu baris per pelajar: sesi terbarunya (baris sudah urut dari yang terbaru).
                ->unique('learner_id')
                ->values();

        // Hanya konsep yang sudah pernah dinilai; konsep yang belum disentuh masih di default 0.30.
        $learnerIds = $sessions->pluck('learner_id')->all();
        $masteriesByLearner = $learnerIds === []
            ? collect()
            : DB::table('student_masteries as sm')
                ->join('concepts as c', 'c.id', '=', 'sm.concept_id')
                ->whereIn('sm.learner_id', $learnerIds)
                ->where('sm.total_attempts', '>', 0)
                ->select('sm.learner_id', 'c.code', 'c.name', 'sm.p_l')
                ->orderBy('sm.p_l')
                ->get()
                ->groupBy('learner_id');

        $allRows = $sessions->map(function ($s) use ($masteriesByLearner, $dec, $thou) {
            $weakest = $masteriesByLearner->get($s->learner_id)?->first();
            $weakestScore = $weakest ? (float) $weakest->p_l : 0.30;
            $weakestName = $weakest ? $this->conceptLabel($weakest->code, $weakest->name) : '-';

            $hintsPerStepRaw = $s->completed_steps_count > 0
                ? ($s->hints_used / $s->completed_steps_count)
                : 0.0;
            $hintsPerStep = number_format($hintsPerStepRaw, 2, $dec, $thou);

            return (object) [
                'learner_id'     => (int) $s->learner_id,
                'code'           => $s->learner_code,
                'class_name'     => $s->class_name,
                'status'         => $s->status ?? 'new',
                'problem'        => $s->original_problem_latex ?? '-',
                'current_step'   => $s->id ? $this->stepLabel($s->current_step_label) : ($this->lang === 'en' ? 'Not started' : 'Belum mulai'),
                'weakest_name'   => $weakestName,
                'weakest_score'  => $weakestScore,
                'weakest_label'  => "{$weakestName} (" . number_format($weakestScore, 2, $dec, $thou) . ')',
                'hints_used'     => (int) $s->hints_used,
                'hints_ratio'    => $hintsPerStepRaw,
                'hints_label'    => (int) $s->hints_used." ({$hintsPerStep})",
                'needs_help'     => $this->helpNote($s->needs_help_note),
                'last_activity'  => $s->updated_at ? \Carbon\Carbon::parse($s->updated_at)->format('d/m/Y, H:i') : '-',
            ];
        });

        $stats = [
            'total'      => $allRows->count(),
            'needs_help' => $allRows->filter(fn ($r) => !empty($r->needs_help) || $r->status === 'remedial')->count(),
            'completed'  => $allRows->where('status', 'completed')->count(),
            'active'     => $allRows->filter(fn ($r) => $r->status === 'active' && empty($r->needs_help))->count(),
        ];

        $filtered = $allRows->filter(function ($r) {
            if ($this->search !== '' && !str_contains(mb_strtolower($r->code), mb_strtolower(trim($this->search)))) {
                return false;
            }
            return match ($this->filter) {
                'help'      => !empty($r->needs_help) || $r->status === 'remedial',
                'completed' => $r->status === 'completed',
                'active'    => $r->status === 'active' && empty($r->needs_help),
                default     => true,
            };
        })->values();

        return [
            'rows'  => $filtered,
            'stats' => $stats,
            'classrooms' => $classrooms,
        ];
    }
};
?>

@php
    $en = $lang === 'en';
    $shownTeacherName = ($teacherName === 'Pengajar' && $en) ? 'Instructor' : $teacherName;
@endphp

<div class="min-h-dvh flex flex-col" wire:poll.15s>
    <x-kawung-header
        current="teacher"
        role="teacher"
        :lang="$lang"
        :privacyTag="$teacherClass"
        :badge="($en ? 'Teacher · ' : 'Guru · ') . $shownTeacherName"
        :mobileBadge="$en ? 'Teacher' : 'Guru'"
    >
        <div class="space-y-4 animate-flow-in">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-sm font-bold text-kawung-on-dark-muted">
                        {{ $en ? 'Teacher dashboard · Mastery score monitoring' : 'Dasbor guru · Pemantauan nilai penguasaan' }}
                    </p>
                    <h1 class="text-2xl sm:text-3xl font-bold text-white mt-1 tracking-tight">
                        {{ $en ? 'Class progress monitor' : 'Pemantauan kemajuan kelas' }}
                    </h1>
                </div>
                <span class="inline-flex items-center px-3 py-2 rounded-xl bg-white/10 border border-white/15 text-sm font-medium text-kawung-on-dark-muted">
                    {{ $en ? 'Target score 0.85' : 'Target skor 0,85' }}
                </span>
            </div>

            {{-- Kode gabung: satu-satunya cara pelajar masuk ke kelas ini --}}
            @foreach ($classrooms as $classroom)
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl bg-white/10 border border-white/15 px-3.5 py-2.5 text-sm text-[#D2E3DB]" data-join-code="{{ $classroom->join_code }}">
                    <span class="font-semibold text-white">{{ $classroom->name }}</span>
                    <span>{{ $en ? 'Join code' : 'Kode gabung' }}</span>
                    <span class="font-mono text-base font-bold tracking-widest text-[#EBB134] select-all">{{ $classroom->join_code }}</span>
                    <span class="text-[#9DC4B9]">
                        @if ($classroom->is_demo)
                            {{ $en ? 'Demo class, closed to new students.' : 'Kelas demo, tertutup untuk pelajar baru.' }}
                        @else
                            {{ $en ? 'Students enter this code when they sign up.' : 'Pelajar memasukkan kode ini saat mendaftar.' }}
                        @endif
                    </span>
                </div>
            @endforeach

            {{-- Summary KPI Cards Inside Kawung Header --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div class="rounded-xl bg-white/10 border border-white/15 backdrop-blur-xs p-4 sm:p-4">
                    <p class="text-sm font-bold text-kawung-on-dark-muted">{{ $en ? 'Total learners' : 'Total pelajar' }}</p>
                    <p class="text-2xl font-bold text-white mt-1 tabular-nums">{{ $stats['total'] }}</p>
                </div>

                <div class="rounded-xl p-4 sm:p-4 {{ $stats['needs_help'] > 0 ? 'bg-[#EBB134] text-kawung-forest shadow-xs' : 'bg-white/10 border border-white/15 text-white' }}">
                    <p class="text-sm font-bold {{ $stats['needs_help'] > 0 ? 'text-kawung-forest/80' : 'text-kawung-on-dark-muted' }}">{{ $en ? 'Needs help' : 'Perlu bantuan' }}</p>
                    <p class="text-2xl font-bold mt-1 tabular-nums">{{ $stats['needs_help'] }}</p>
                </div>

                <div class="rounded-xl bg-white/10 border border-white/15 backdrop-blur-xs p-4 sm:p-4">
                    <p class="text-sm font-bold text-kawung-on-dark-muted">{{ $en ? 'In progress' : 'Sedang belajar' }}</p>
                    <p class="text-2xl font-bold text-white mt-1 tabular-nums">{{ $stats['active'] }}</p>
                </div>

                <div class="rounded-xl bg-white/10 border border-white/15 backdrop-blur-xs p-4 sm:p-4">
                    <p class="text-sm font-bold text-kawung-on-dark-muted">{{ $en ? 'Completed' : 'Tuntas mandiri' }}</p>
                    <p class="text-2xl font-bold text-white mt-1 tabular-nums">{{ $stats['completed'] }}</p>
                </div>
            </div>
        </div>
    </x-kawung-header>

    <main id="main-content" tabindex="-1" class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 py-5 sm:py-6" data-lang-swap>
        <section class="bg-white rounded-2xl border border-[#D9E4E0] p-4 sm:p-6 shadow-xs space-y-5 animate-flow-in animate-flow-delay-1" aria-labelledby="class-overview-heading">
            {{-- Toolbar Filter & Search --}}
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h2 id="class-overview-heading" class="text-base sm:text-lg font-bold text-kawung-forest">
                        {{ $en ? "Learner sessions ({$rows->count()})" : "Daftar sesi pelajar ({$rows->count()})" }}
                    </h2>
                    <p class="text-sm text-kawung-muted mt-1 max-w-[65ch]">
                        {{ $en
                            ? 'Mastery score below 0.85 keeps the next step locked. Hint ratio > 1 indicates hint dependency.'
                            : 'Skor penguasaan di bawah 0,85 menahan langkah berikutnya. Rasio petunjuk > 1 menandakan pelajar bergantung pada bantuan.' }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                    <search class="w-full sm:w-auto">
                        <form wire:submit.prevent class="relative">
                            <label for="teacher-search" class="visually-hidden">{{ $en ? 'Search learner code' : 'Cari kode pelajar' }}</label>
                            <input
                                id="teacher-search"
                                type="search"
                                wire:model.live.debounce.250ms="search"
                                placeholder="{{ $en ? 'Search code (e.g. S02)' : 'Cari kode (misal: S02)' }}"
                                autocorrect="off"
                                autocapitalize="characters"
                                spellcheck="false"
                                class="w-full sm:w-56 rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-2 text-sm font-medium text-kawung-forest placeholder:text-kawung-muted focus:bg-white focus:border-[#0B352D] min-h-11"
                            >
                        </form>
                    </search>

                    @php
                        $filterLabels = $en ? [
                            'all' => 'All',
                            'help' => 'Needs help',
                            'active' => 'Active',
                            'completed' => 'Completed',
                        ] : [
                            'all' => 'Semua',
                            'help' => 'Perlu bantuan',
                            'active' => 'Aktif',
                            'completed' => 'Tuntas',
                        ];
                    @endphp
                    <div class="flex flex-wrap gap-2" role="group" aria-label="{{ $en ? 'Filter learner status' : 'Filter status pelajar' }}">
                        @foreach ($filterLabels as $key => $label)
                            <button
                                type="button"
                                wire:click="setFilter('{{ $key }}')"
                                aria-pressed="{{ $filter === $key ? 'true' : 'false' }}"
                                class="px-3 py-2 rounded-xl text-sm font-bold transition cursor-pointer min-h-11 {{ $filter === $key ? 'bg-[#0B352D] text-white shadow-xs' : 'bg-[#EAF2EF] text-kawung-forest hover:bg-[#DCEAE5]' }}"
                            >
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            @if ($resetNotice)
                <div role="status" class="rounded-xl border border-[#EBB134] bg-[#FBEFCF] px-4 py-3 text-sm text-[#0B352D]">
                    <p class="font-bold">
                        {{ $en ? "Temporary PIN for {$resetNotice['code']}:" : "PIN sementara untuk {$resetNotice['code']}:" }}
                        <span class="font-mono text-base tracking-widest select-all">{{ $resetNotice['pin'] }}</span>
                    </p>
                    <p class="mt-0.5">
                        {{ $en
                            ? 'Give it to the student. It works once: they must choose their own PIN right after signing in. It will not be shown again.'
                            : 'Berikan ke pelajar. PIN ini hanya untuk sekali masuk: pelajar wajib membuat PIN sendiri setelahnya. PIN ini tidak ditampilkan lagi.' }}
                    </p>
                </div>
            @elseif ($resetError)
                <p role="alert" class="rounded-xl border border-[#E7B4B4] bg-[#FBEAEA] px-4 py-3 text-sm font-semibold text-[#9B2C2C]">{{ $resetError }}</p>
            @endif

            {{-- Accessible Responsive Data Table --}}
            @if ($rows->isEmpty())
                <div class="rounded-xl border border-dashed border-[#C7D6D1] bg-[#FAFDFC] p-10 text-center space-y-2">
                    <p class="text-sm font-bold text-kawung-forest">
                        {{ $en ? 'No learners match this filter.' : 'Tidak ada data pelajar pada filter ini.' }}
                    </p>
                    <p class="text-sm text-kawung-muted">
                        {{ $en ? 'Change your search query or select the "All" filter.' : 'Ubah kata kunci pencarian atau pilih filter "Semua".' }}
                    </p>
                </div>
            @else
                <div tabindex="0" role="region" aria-labelledby="teacher-table-caption" class="kawung-table-wrapper">
                    <table class="kawung-table text-sm">
                        <caption id="teacher-table-caption" class="visually-hidden">
                            {{ $en
                                ? 'Summary of mastery score progress, active step, hint ratio, and learner help flags.'
                                : 'Ringkasan nilai penguasaan, langkah aktif, rasio petunjuk, dan indikator bantuan pelajar.' }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $en ? 'Learner' : 'Pelajar' }}</th>
                                <th scope="col">{{ $en ? 'Active problem' : 'Soal aktif' }}</th>
                                <th scope="col">{{ $en ? 'Current step' : 'Langkah saat ini' }}</th>
                                <th scope="col">{{ $en ? 'Weakest concept' : 'Konsep terlemah' }}</th>
                                <th scope="col">{{ $en ? 'Hints (per step)' : 'Petunjuk (per langkah)' }}</th>
                                <th scope="col">{{ $en ? 'Needs help' : 'Perlu bantuan' }}</th>
                                <th scope="col">{{ $en ? 'Last activity' : 'Aktivitas terakhir' }}</th>
                                <th scope="col">PIN</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $r)
                                @php
                                    $pct = min(round($r->weakest_score * 100), 100);
                                    $passedGate = $r->weakest_score >= 0.85;
                                    $highHintRatio = $r->hints_ratio > 1.0;
                                @endphp
                                <tr wire:key="teacher-row-{{ $r->learner_id }}">
                                    <th scope="row">
                                        <div class="flex items-center gap-2">
                                            <span class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-[#EAF2EF] text-kawung-forest border border-[#C8D7D2] text-kawung-forest font-bold text-sm shrink-0">
                                                {{ $r->code }}
                                            </span>
                                            <span class="text-sm font-medium opacity-75 md:hidden">{{ $r->class_name }}</span>
                                        </div>
                                    </th>
                                    <td data-label="{{ $en ? 'Active problem' : 'Soal aktif' }}" class="math-expr font-semibold text-kawung-forest whitespace-nowrap">
                                        <span>{!! $this->formatMath($r->problem) !!}</span>
                                    </td>
                                    <td data-label="{{ $en ? 'Current step' : 'Langkah saat ini' }}" class="text-kawung-forest font-medium">
                                        @if ($r->status === 'completed')
                                            <span class="inline-flex items-center gap-2 px-2 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 text-sm font-bold">
                                                <span aria-hidden="true">✓</span> {{ $r->current_step }}
                                            </span>
                                        @elseif ($r->status === 'remedial')
                                            <span class="inline-flex items-center gap-2 px-2 py-1 rounded-lg bg-amber-50 text-amber-900 border border-amber-200 text-sm font-bold">
                                                <span aria-hidden="true">↻</span> {{ $r->current_step }}
                                            </span>
                                        @else
                                            <span class="text-sm font-medium">{{ $r->current_step }}</span>
                                        @endif
                                    </td>
                                    <td data-label="{{ $en ? 'Weakest concept' : 'Konsep terlemah' }}">
                                        <div class="flex-1 min-w-0 max-w-[240px] sm:min-w-[170px] space-y-1">
                                            <div class="flex items-center justify-between gap-2 text-sm">
                                                <span class="font-medium text-kawung-muted">{{ $r->weakest_name }}</span>
                                                <span class="font-bold tabular-nums {{ $passedGate ? 'text-emerald-700' : 'text-kawung-forest' }}">
                                                    {{ number_format($r->weakest_score, 2, $en ? '.' : ',', $en ? ',' : '.') }}
                                                </span>
                                            </div>
                                            <div class="relative h-1.5 w-full bg-[#DCE4E1] rounded-full overflow-visible">
                                                <div
                                                    class="h-full rounded-full {{ $passedGate ? 'bg-emerald-600' : 'bg-[#0E4D42]' }}"
                                                    style="width: {{ $pct }}%"
                                                ></div>
                                                <div class="absolute -top-0.5 -bottom-0.5 w-0.5 bg-[#D49B27]" style="left: 85%" aria-hidden="true"></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td data-label="{{ $en ? 'Hints (per step)' : 'Petunjuk (per langkah)' }}" class="tabular-nums">
                                        @if ($highHintRatio)
                                            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-amber-50 text-amber-900 border border-amber-200 text-sm font-bold">
                                                <x-icon name="bulb" :size="14" /> {{ $r->hints_label }}
                                            </span>
                                        @else
                                            <span class="text-sm font-semibold text-kawung-muted">{{ $r->hints_label }}</span>
                                        @endif
                                    </td>
                                    <td data-label="{{ $en ? 'Needs help' : 'Perlu bantuan' }}">
                                        @if ($r->needs_help)
                                            <span class="inline-flex items-center gap-2 px-2 py-1 rounded-lg bg-rose-50 text-rose-800 border border-rose-200 text-sm font-bold">
                                                <x-icon name="warning" :size="14" /> {{ $r->needs_help }}
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 text-sm font-medium text-kawung-muted">
                                                {{ $en ? 'Safe' : 'Aman' }}
                                            </span>
                                        @endif
                                    </td>
                                    <td data-label="{{ $en ? 'Last activity' : 'Aktivitas terakhir' }}" class="text-sm font-medium text-kawung-muted tabular-nums whitespace-nowrap">
                                        {{ $r->last_activity }}
                                    </td>
                                    <td data-label="PIN">
                                        <button
                                            type="button"
                                            wire:click="resetPin({{ $r->learner_id }})"
                                            wire:confirm="{{ $en ? "Reset the PIN for {$r->code}? Their current PIN stops working." : "Reset PIN {$r->code}? PIN lamanya tidak berlaku lagi." }}"
                                            aria-label="{{ $en ? "Reset PIN for {$r->code}" : "Reset PIN {$r->code}" }}"
                                            class="inline-flex items-center min-h-11 px-3 rounded-lg border border-[#C7D6D1] text-sm font-semibold text-[#0B352D] hover:bg-[#EAF2EF] cursor-pointer whitespace-nowrap"
                                        >
                                            {{ $en ? 'Reset PIN' : 'Reset PIN' }}
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </main>
</div>
