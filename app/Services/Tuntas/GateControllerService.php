<?php

namespace App\Services\Tuntas;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GateControllerService
{
    public const FAILURE_CAP = 3;

    /**
     * Soal "dua bilangan dengan hasil kali dan jumlah tertentu" juga menguji konsep hasil kali dan jumlah.
     * Tanpa ini konsep itu tidak pernah dinilai, selalu dianggap lemah, dan soal kuadrat selalu mulai lagi dari langkah 1.
     */
    private const ALSO_SCORES = ['integers_pair' => ['integer_product_sum']];

    private const REVIEW_PENDING = 'Baca ulasan singkat dulu, lalu tekan Lanjut dengan angka baru.';

    private const REVIEW_PENDING_EN = 'Read the short review first, then click Continue with new numbers.';

    public function __construct(
        private BktEngineService $bkt,
        private SymbolicVerifierService $verifier,
        private GeminiSocraticService $gemini,
        private IsomorphicItemGeneratorService $items,
        private PrerequisiteGraphService $graph,
        private AdaptiveTheoryService $theory,
    ) {}

    private function reviewPending(string $lang): string
    {
        return $lang === 'en' ? self::REVIEW_PENDING_EN : self::REVIEW_PENDING;
    }

    public function startSession(string $learnerCode, string $problemInput, string $className = 'Class 10A', bool $isPrivate = false, string $lang = 'id', ?int $learnerId = null): array
    {
        $en = $lang === 'en';
        $code = strtoupper(trim($learnerCode)) ?: 'S06';
        $parsed = $this->items->parseProblem($problemInput, $lang);

        if (! $parsed) {
            return [
                'ok' => false,
                'error' => $en
                    ? 'Problem format not recognized yet. Try: Quadratic (x^2 - 5x + 6 = 0), Linear (2x + 6 = 14), Modulo (17 mod 5), Division (19 / 4), or Core Formulas (25% of 80, pythagoras 3, 4, rectangle area 8 x 5, sqrt(144)).'
                    : 'Format soal belum dikenali. Coba masukkan: Kuadrat (x^2 - 5x + 6 = 0), Linear (2x + 6 = 14), Modulus (17 mod 5), Hasil Bagi (19 / 4), atau Rumus Dasar (25% dari 80, pythagoras 3, 4, luas persegi panjang 8 x 5, sqrt(144)).',
            ];
        }

        $targetConcept = DB::table('concepts')->where('code', $parsed['concept_code'])->firstOrFail();

        $sessionId = DB::transaction(function () use ($code, $parsed, $targetConcept, $className, $isPrivate, $lang, $learnerId) {
            // Pemanggil yang sudah login memberi learner_id-nya sendiri, jadi sesi selalu milik pelajar yang sama dengan cek kepemilikan.
            $existingLearner = $learnerId
                ? DB::table('learners')->where('id', $learnerId)->first()
                : DB::table('learners')->where('code', $code)->first();
            if ($existingLearner) {
                $learnerId = $existingLearner->id;
            } else {
                $learnerId = DB::table('learners')->insertGetId([
                    'code' => $code,
                    'class_name' => $className,
                    'is_private' => $isPrivate,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach (DB::table('concepts')->get() as $c) {
                DB::table('student_masteries')->insertOrIgnore([
                    'learner_id' => $learnerId,
                    'concept_id' => $c->id,
                    'p_l' => $c->default_p_l0,
                    'total_attempts' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Diagnosis mundur pada DAG prasyarat
            $hasPrereqs = DB::table('concept_prerequisites')->where('concept_id', $targetConcept->id)->exists();
            $weakPrereqs = $hasPrereqs ? $this->graph->weakestPrerequisites($learnerId, $targetConcept->id) : collect();
            $startOrder = (! $hasPrereqs || $weakPrereqs->isNotEmpty()) ? 1 : 3;

            $blueprints = DB::table('step_blueprints')
                ->where('concept_id', $targetConcept->id)
                ->orderBy('step_order')
                ->get();

            // Penguasaan yang dibuktikan di sesi lama diuji ulang lewat gerbang angka baru (langkah 2).
            $gateBp = $blueprints->firstWhere('step_order', 2);
            if ($startOrder === 3 && $gateBp && $this->masteryIsStale($learnerId, (int) $gateBp->tracked_concept_id)) {
                $startOrder = 2;
            }

            $firstBp = $blueprints->firstWhere('step_order', $startOrder) ?? $blueprints->first();

            $sessionId = DB::table('learning_sessions')->insertGetId([
                'learner_id' => $learnerId,
                'target_concept_id' => $targetConcept->id,
                'original_problem_latex' => $parsed['latex'],
                'problem_params_json' => json_encode($parsed),
                'status' => 'active',
                'current_step_label' => $firstBp->title,
                'completed_steps_count' => $startOrder - 1,
                'hints_used' => 0,
                'max_hints' => 3,
                'hint_level_current_item' => 0,
                'failed_attempts_current_gate' => 0,
                'final_answer_shown' => false,
                'needs_help_note' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($blueprints as $bp) {
                $status = $bp->step_order < $startOrder
                    ? 'passed'
                    : ($bp->step_order === $startOrder ? 'active' : 'locked');

                $item = $status === 'active'
                    ? $this->items->forMainProblem((int) $bp->step_order, $parsed, $lang)
                    : null;

                DB::table('session_steps')->insert([
                    'learning_session_id' => $sessionId,
                    'step_blueprint_id' => $bp->id,
                    'status' => $status,
                    'active_micro_item_json' => $item ? json_encode($item) : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $sessionId;
        });

        $active = $this->getActiveStepData($sessionId);
        $sessionRow = DB::table('learning_sessions')
            ->where('id', $sessionId)
            ->first(['learner_id', 'problem_params_json']);

        $params = json_decode((string) ($sessionRow->problem_params_json ?? '[]'), true) ?: [];
        $initialPL = (float) (DB::table('student_masteries')
            ->where('learner_id', $sessionRow->learner_id)
            ->where('concept_id', $active['step']->tracked_concept_id)
            ->value('p_l') ?? 0.30);

        $tier = $this->theory->resolveTier($initialPL, 0, 0, false);
        $theoryRaw = $this->theory->buildTheoryIntro($active['step']->required_form, $params, $tier, $lang);
        $theoryMessage = $this->gemini->adaptTheoryMessage($theoryRaw, $tier, $active['item']['forbidden'] ?? [], $lang);
        $startsWithRecheck = (int) $active['step']->step_order === 2;
        if ($en) {
            $introAction = $startsWithRecheck
                ? "Your mastery of {$this->trackedConceptPhrase($active['step'], $lang)} was proven in an earlier session, so recheck with new numbers before continuing {$parsed['latex']}."
                : match ($parsed['family'] ?? 'quadratic') {
                    'modulo' => "Before computing {$parsed['latex']}, let us verify the core step first.",
                    'division' => "Before solving {$parsed['latex']}, let us check the division basics.",
                    'linear' => "Before solving {$parsed['latex']}, let us isolate the constant first.",
                    'formula' => "Before solving {$parsed['latex']}, let us break down the calculation steps.",
                    default => (int) $active['step']->step_order === 1
                        ? "Before factoring {$parsed['latex']}, let us check the prerequisite first."
                        : "Prerequisites for {$parsed['latex']} already meet the 0.85 target score, so this session begins at factoring.",
                };
        } else {
            $introAction = $startsWithRecheck
                ? "Penguasaan {$this->trackedConceptPhrase($active['step'], $lang)} terakhir kamu buktikan di sesi sebelumnya, jadi cek ulang dulu dengan angka baru sebelum melanjutkan {$parsed['latex']}."
                : match ($parsed['family'] ?? 'quadratic') {
                    'modulo' => "Sebelum menghitung {$parsed['latex']}, mari pahami langkah dasarnya dulu.",
                    'division' => "Sebelum menyelesaikan pembagian {$parsed['latex']}, mari cek konsep dasarnya.",
                    'linear' => "Sebelum menyelesaikan persamaan {$parsed['latex']}, mari cek langkah awalnya.",
                    'formula' => "Sebelum menyelesaikan soal {$parsed['latex']}, mari pecah langkah perhitungannya.",
                    default => (int) $active['step']->step_order === 1
                        ? "Sebelum memfaktorkan {$parsed['latex']}, mari cek prasyarat yang kamu butuhkan."
                        : "Prasyarat untuk {$parsed['latex']} sudah mencapai target skor 0,85, jadi sesi dimulai dari bentuk faktor.",
                };
        }
        $challengeMessage = "{$introAction}\n\n{$active['item']['prompt']}";
        $opening = "{$theoryMessage}\n\n{$challengeMessage}";

        return [
            'ok' => true,
            'session_id' => $sessionId,
            'opening_message' => $opening,
            'theory_message' => $theoryMessage,
            'challenge_message' => $challengeMessage,
            'theory_tier' => $tier,
            'theory_tier_label' => $this->theory->tierLabel($tier, $lang),
        ];
    }

    private function masteryIsStale(int $learnerId, int $conceptId): bool
    {
        $row = DB::table('student_masteries')
            ->where('learner_id', $learnerId)
            ->where('concept_id', $conceptId)
            ->first(['p_l', 'last_practiced_at']);

        if (! $row || $row->last_practiced_at === null || (float) $row->p_l < BktEngineService::GATE_THRESHOLD) {
            return false;
        }

        return Carbon::parse($row->last_practiced_at)->lt(now()->subHours(config('tuntas.recheck_after_hours', 24)));
    }

    private function trackedConceptPhrase(object $step, string $lang = 'id'): string
    {
        $label = AdaptiveTheoryService::conceptLabel((string) $step->concept_code, (string) $step->concept_name, $lang);

        return mb_strtolower(mb_substr($label, 0, 1)).mb_substr($label, 1);
    }

    public function startOrResumeSession(int $learnerId, bool $resetDemo = false, string $defaultProblem = 'x^2 - 5x + 6 = 0', string $lang = 'id'): int
    {
        if ($resetDemo) {
            DB::table('student_masteries')->where('learner_id', $learnerId)->delete();
            DB::table('learning_sessions')->where('learner_id', $learnerId)->delete();
        } else {
            $existing = DB::table('learning_sessions')
                ->where('learner_id', $learnerId)
                ->latest('id')
                ->first();

            if ($existing) {
                $hasSteps = DB::table('session_steps')->where('learning_session_id', $existing->id)->exists();
                if ($hasSteps) {
                    return (int) $existing->id;
                }
                DB::table('learning_sessions')->where('id', $existing->id)->delete();
            }
        }

        $code = DB::table('learners')->where('id', $learnerId)->value('code') ?: 'S01';
        $res = $this->startSession($code, $defaultProblem, 'Class 10A', false, $lang);

        return (int) ($res['session_id'] ?? 0);
    }

    public function getActiveStepData(int $sessionId): ?array
    {
        $row = DB::table('session_steps as ss')
            ->join('step_blueprints as sb', 'sb.id', '=', 'ss.step_blueprint_id')
            ->join('concepts as c', 'c.id', '=', 'sb.tracked_concept_id')
            ->where('ss.learning_session_id', $sessionId)
            ->where('ss.status', 'active')
            ->select(
                'ss.id as session_step_id', 'ss.active_micro_item_json',
                'sb.step_order', 'sb.title', 'sb.step_type', 'sb.required_form', 'sb.is_scored_step',
                'sb.tracked_concept_id', 'c.code as concept_code', 'c.name as concept_name',
                'c.default_p_t', 'c.default_p_s', 'c.default_p_g'
            )
            ->first();

        if (! $row) {
            return null;
        }

        return [
            'step' => $row,
            'item' => $row->active_micro_item_json ? json_decode($row->active_micro_item_json, true) : null,
        ];
    }

    public function submitAttempt(int $sessionId, string $studentInput, string $lang = 'id'): array
    {
        $en = $lang === 'en';
        $session = DB::table('learning_sessions')->where('id', $sessionId)->firstOrFail();
        $active = $this->getActiveStepData($sessionId);

        if (! $active || ! $active['item']) {
            return ['status' => 'completed', 'tutor_message' => $en ? 'All steps are already completed.' : 'Seluruh langkah sudah tuntas.'];
        }
        if ($session->status !== 'active') {
            return ['status' => $session->status, 'tutor_message' => $this->reviewPending($lang)];
        }

        $step = $active['step'];
        $item = $active['item'];
        $params = json_decode($session->problem_params_json, true);

        // 1. Verifikasi simbolik deterministik
        $verification = $this->verifier->verify($studentInput, $item['expected_expr'], $item['required_form'], $lang);
        $vStatus = $verification['status'] ?? 'ignored_non_answer';
        $isCorrect = (bool) ($verification['is_correct'] ?? false);
        $diagNote = $verification['diagnostic_note'] ?? ($en ? 'Double-check your input.' : 'Periksa kembali masukanmu.');

        // 2. Cek apakah butir boleh diberi skor BKT (sesuai esai: bukan non-answer, bukan guided, dan tanpa hint)
        $hintUsed = $session->hint_level_current_item > 0;
        $isValidMath = ! in_array($vStatus, ['ignored_non_answer', 'verifier_error'], true);
        $shouldScore = $isValidMath && (bool) $step->is_scored_step && ! ($isCorrect && $hintUsed);

        $pBefore = (float) DB::table('student_masteries')
            ->where('learner_id', $session->learner_id)
            ->where('concept_id', $step->tracked_concept_id)
            ->value('p_l');

        $pAfter = $pBefore;
        $gateOpened = false;
        $enteredRemedial = false;
        $systemFeedback = $diagNote;
        $tierBefore = $this->theory->resolveTier(
            $pBefore,
            (int) $session->failed_attempts_current_gate,
            (int) $session->hint_level_current_item,
            false
        );
        $tier = $tierBefore;
        $useAdaptiveTheory = false;
        $extraForbidden = [];
        // Ditempel setelah parafrase Gemini supaya Gemini tidak bisa membuangnya.
        $ownProblemBefore = '';
        $ownProblemAfter = '';

        DB::transaction(function () use (
            $sessionId, $session, $step, $item, $params, $vStatus, $isCorrect, $studentInput, $diagNote,
            $isValidMath, $shouldScore, $hintUsed, $pBefore, $tierBefore, $lang, $en,
            &$pAfter, &$gateOpened, &$enteredRemedial, &$systemFeedback, &$tier, &$useAdaptiveTheory, &$extraForbidden,
            &$ownProblemBefore, &$ownProblemAfter
        ) {
            // _score(): perbarui BKT jika syarat scoring terpenuhi
            if ($shouldScore) {
                $pAfter = $this->bkt->updateMastery(
                    $pBefore,
                    $isCorrect,
                    (float) $step->default_p_t,
                    (float) $step->default_p_s,
                    (float) $step->default_p_g
                );

                DB::table('student_masteries')
                    ->where('learner_id', $session->learner_id)
                    ->where('concept_id', $step->tracked_concept_id)
                    ->update([
                        'p_l' => $pAfter,
                        'total_attempts' => DB::raw('total_attempts + 1'),
                        'last_practiced_at' => now(),
                        'updated_at' => now(),
                    ]);
                $this->scoreAlsoTested($step, (int) $session->learner_id, $isCorrect);
            }

            if ($isCorrect) {
                DB::table('learning_sessions')->where('id', $sessionId)->update([
                    'failed_attempts_current_gate' => 0,
                    'hint_level_current_item' => 0,
                    'status' => 'active',
                    'updated_at' => now(),
                ]);

                // Jika benar tapi dibantu hint pada langkah gate -> tidak dinilai, beri soal baru mandiri
                if ($hintUsed && $step->step_type === 'gate_check') {
                    $fresh = $this->items->regenerateStepItem((int) $step->step_order, $params, [$item['expected_expr']], $lang);

                    DB::table('session_steps')->where('id', $step->session_step_id)->update([
                        'active_micro_item_json' => json_encode($fresh),
                        'updated_at' => now(),
                    ]);
                    $tier = $this->theory->resolveTier($pAfter, 0, 0, false);
                    $systemFeedback = $en
                        ? "Correct, but because you used a hint, this attempt did not update your mastery score. Try a fresh problem on your own: {$fresh['prompt']}"
                        : "Benar, tetapi karena kamu memakai petunjuk, jawaban ini belum mengubah skor penguasaan. Coba kerjakan soal baru secara mandiri: {$fresh['prompt']}";
                } else {
                    $needsThreshold = $step->step_type === 'gate_check';
                    $canOpen = $needsThreshold ? $this->bkt->isGateOpen($pAfter) : true;

                    if ($canOpen) {
                        $gateOpened = true;
                        $this->unlockNextStep($sessionId, (int) $step->session_step_id, (int) $step->step_order, $params, $lang);
                        $nextActive = $this->getActiveStepData($sessionId);

                        if ($nextActive) {
                            $nextPL = (float) (DB::table('student_masteries')
                                ->where('learner_id', $session->learner_id)
                                ->where('concept_id', $nextActive['step']->tracked_concept_id)
                                ->value('p_l') ?? 0.30);

                            $seedPL = ($nextPL >= 0.30 && $pAfter >= 0.85 && ! $hintUsed && (int) $session->failed_attempts_current_gate === 0)
                                ? max($nextPL, 0.68)
                                : $nextPL;
                            $tier = $this->theory->resolveTier($seedPL, 0, 0, false);
                            $nextTheory = $this->theory->buildTheoryIntro($nextActive['step']->required_form, $params, $tier, $lang);
                            $extraForbidden = $nextActive['item']['forbidden'] ?? [];
                            $useAdaptiveTheory = true;

                            $systemFeedback = $this->masteryLine($step, $shouldScore, $hintUsed, $pBefore, $pAfter, $lang)
                                .($en
                                    ? " The next step is now open.\n\n{$nextTheory}\n\nNext step: {$nextActive['item']['prompt']}"
                                    : " Langkah berikutnya sudah terbuka.\n\n{$nextTheory}\n\nLangkah berikutnya: {$nextActive['item']['prompt']}");

                            // Langkah sebelum transfer = langkah terakhir soal milik siswa.
                            if ($nextActive['step']->step_type === 'transfer') {
                                $ownProblemBefore = $this->ownProblemSolvedLine($params, (string) $item['expected_expr'], $lang);
                            }
                        } else {
                            $tier = $this->theory->resolveTier($pAfter, 0, 0, false);
                            $systemFeedback = $this->masteryLine($step, $shouldScore, $hintUsed, $pBefore, $pAfter, $lang)
                                .($en ? ' Well done, all steps in this problem are complete!' : ' Selamat, seluruh langkah soal ini telah tuntas!');

                            // Jawaban soal milik siswa ada di langkah tepat sebelum transfer (kecuali akar kuadrat: nilai akarnya di langkah 1).
                            if ($step->step_type === 'transfer') {
                                $ownAnswer = ($params['subtype'] ?? '') === 'root'
                                    ? (string) ($params['root'] ?? '')
                                    : (string) ($this->items->forMainProblem((int) $step->step_order - 1, $params, $lang)['expected_expr'] ?? '');
                                $ownProblemAfter = $this->ownProblemClosingLine($params, $ownAnswer, $lang);
                            }
                        }
                    } else {
                        $fresh = $this->items->regenerateStepItem((int) $step->step_order, $params, [$item['expected_expr']], $lang);

                        DB::table('session_steps')->where('id', $step->session_step_id)->update([
                            'active_micro_item_json' => json_encode($fresh),
                            'updated_at' => now(),
                        ]);

                        $tier = $this->theory->resolveTier($pAfter, 0, 0, false);
                        $extraForbidden = $fresh['forbidden'] ?? [];
                        $systemFeedback = $en
                            ? 'Correct. Mastery score rose to '.number_format($pAfter, 2, '.', ',').' (target score 0.85).'
                            : 'Benar. Nilai penguasaan naik menjadi '.number_format($pAfter, 2, ',', '.').' (target skor 0,85).';
                        if ($tier !== $tierBefore || $tier === 'advanced') {
                            $reinforcement = $this->theory->buildTheoryIntro($step->required_form, $params, $tier, $lang);
                            $systemFeedback .= "\n\n{$reinforcement}";
                            $useAdaptiveTheory = true;
                        }
                        $systemFeedback .= ($en ? " Prove it once more with new numbers: {$fresh['prompt']}" : " Buktikan sekali lagi dengan angka baru: {$fresh['prompt']}");
                    }
                }
            } elseif ($isValidMath) {
                $fails = ((int) $session->failed_attempts_current_gate) + 1;
                $capReached = $this->capReached($fails);
                $justDropped = $pAfter < $pBefore;
                $tier = $this->theory->resolveTier($pAfter, $fails, (int) $session->hint_level_current_item, $justDropped);
                $scaffold = $this->theory->buildWrongAnswerScaffold($step->required_form, $params, $tier, $lang);
                $useAdaptiveTheory = true;

                if ((int) $step->step_order === 1 || $capReached) {
                    $enteredRemedial = true;
                    $this->enterRemediate($sessionId, $step, $fails, $capReached);
                    $systemFeedback .= "\n\n{$scaffold}\n\n".($en ? 'Let us review briefly before trying new numbers.' : 'Mari lihat ulasan singkat sebelum mencoba angka baru.');
                } else {
                    DB::table('learning_sessions')->where('id', $sessionId)->update([
                        'failed_attempts_current_gate' => $fails,
                        'updated_at' => now(),
                    ]);
                    $systemFeedback .= "\n\n{$scaffold}";
                }
            } elseif ($vStatus === 'verifier_error' && $this->classifyMessage($studentInput) === 'other') {
                $systemFeedback = $en
                    ? 'The answer verifier is temporarily unreachable, so this attempt was not scored. Please try again shortly.'
                    : 'Pemeriksa jawaban sedang tidak bisa dihubungi, jadi jawaban ini belum dinilai. Coba kirim lagi sebentar lagi.';
            } elseif (! preg_match('/\p{L}{2,}/u', $studentInput) && $this->classifyMessage($studentInput) === 'other') {
                // Malformed math such as "+3": keep the verifier's own note about the expected format.
                $systemFeedback = $diagNote;
            } else {
                $classification = $this->classifyMessage($studentInput);
                if ($classification === 'help') {
                    $hint = $this->advanceHint($session, $step, $lang);
                    $tier = $hint['tier'];
                    $systemFeedback = $hint['text'];
                    $useAdaptiveTheory = true;
                } elseif ($classification === 'answer_demand') {
                    $systemFeedback = $en
                        ? 'Clarvo does not reveal the final answer. Try working through this step yourself, or click Hint if you need a clue.'
                        : 'Clarvo tidak memberikan jawaban akhir. Coba kerjakan langkah ini sendiri, atau tekan Hint kalau butuh petunjuk.';
                } else {
                    $systemFeedback = $en
                        ? "Enter your answer in this box using {$item['placeholder']}. Click Hint if you get stuck."
                        : "Tulis jawabanmu di kotak ini dengan {$item['placeholder']}. Kalau bingung, tekan Hint.";
                }
            }

            // Simpan log TANPA student_input mentah (sesuai klausul privasi esai)
            DB::table('micro_check_attempts')->insert([
                'learning_session_id' => $sessionId,
                'session_step_id' => $step->session_step_id,
                'concept_id' => $step->tracked_concept_id,
                'verifier_status' => $vStatus,
                'is_scored' => $shouldScore,
                'hint_used_before_attempt' => $hintUsed,
                'p_l_before' => $pBefore,
                'p_l_after' => $pAfter,
                'gate_status_after' => $gateOpened ? 'open' : 'locked',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        // Parafrase opsional lewat Gemini dengan guard isSafe()
        $forbidden = $gateOpened
            ? array_values(array_unique($extraForbidden))
            : array_values(array_unique(array_merge($item['forbidden'] ?? [], $extraForbidden)));
        $finalMessage = $useAdaptiveTheory
            ? $this->gemini->adaptTheoryMessage($systemFeedback, $tier, $forbidden, $lang)
            : $this->gemini->rewordFeedback($systemFeedback, $forbidden, $lang);
        $finalMessage = implode("\n\n", array_filter([$ownProblemBefore, $finalMessage, $ownProblemAfter]));

        return [
            'status' => $vStatus,
            'is_correct' => $isCorrect,
            'is_scored' => $shouldScore,
            'p_l_before' => number_format($pBefore, 2),
            'p_l_after' => number_format($pAfter, 2),
            'gate_opened' => $gateOpened,
            'entered_remedial' => $enteredRemedial,
            'theory_tier' => $tier,
            'theory_tier_label' => $this->theory->tierLabel($tier, $lang),
            'tutor_message' => $finalMessage,
            // Aliases for compatibility
            'tutor_reply' => $finalMessage,
            'diagnostic_note' => $diagNote,
        ];
    }

    public function submitMicroCheck(int $sessionId, string $studentInput, string $lang = 'id'): array
    {
        return $this->submitAttempt($sessionId, $studentInput, $lang);
    }

    public function continueAfterReview(int $sessionId, string $lang = 'id'): string
    {
        $en = $lang === 'en';
        $session = DB::table('learning_sessions')->where('id', $sessionId)->firstOrFail();
        $active = $this->getActiveStepData($sessionId);
        $params = json_decode($session->problem_params_json, true);

        if (! $active) {
            return $en ? 'Session completed.' : 'Sesi telah selesai.';
        }
        if ($session->status !== 'remedial') {
            return $en ? 'No active review in progress. Continue with the current item.' : 'Tidak ada ulasan yang sedang berjalan. Lanjutkan soal yang ada.';
        }

        $step = $active['step'];

        // Jika masih di langkah 1 (Prerequisite check), pindah ke Gate 1: new numbers seperti Figure 2
        if ((int) $step->step_order === 1) {
            $this->unlockNextStep($sessionId, (int) $step->session_step_id, 1, $params, $lang);
            $newActive = $this->getActiveStepData($sessionId);
            DB::table('learning_sessions')->where('id', $sessionId)->update([
                'status' => 'active',
                'failed_attempts_current_gate' => 0,
                'hint_level_current_item' => 0,
                'current_step_label' => $newActive['step']->title,
                'updated_at' => now(),
            ]);

            $nextPL = (float) (DB::table('student_masteries')
                ->where('learner_id', $session->learner_id)
                ->where('concept_id', $newActive['step']->tracked_concept_id)
                ->value('p_l') ?? 0.30);
            $tier = $this->theory->resolveTier($nextPL, 0, 0, $nextPL < 0.30);
            $theoryIntro = $this->gemini->adaptTheoryMessage(
                $this->theory->buildTheoryIntro($newActive['step']->required_form, $params, $tier, $lang),
                $tier,
                $newActive['item']['forbidden'] ?? [],
                $lang
            );

            return $en
                ? "{$theoryIntro}\n\nNow try with new numbers: {$newActive['item']['prompt']}"
                : "{$theoryIntro}\n\nSekarang coba dengan angka baru: {$newActive['item']['prompt']}";
        }

        // Jika di Gate lain, bangkitkan angka baru dan reset hitungan gagal
        $fresh = $this->items->regenerateStepItem((int) $step->step_order, $params, [$active['item']['expected_expr'] ?? ''], $lang);

        DB::table('session_steps')->where('id', $step->session_step_id)->update([
            'active_micro_item_json' => json_encode($fresh),
            'updated_at' => now(),
        ]);

        DB::table('learning_sessions')->where('id', $sessionId)->update([
            'status' => 'active',
            'failed_attempts_current_gate' => 0,
            'hint_level_current_item' => 0,
            'current_step_label' => $step->title,
            'updated_at' => now(),
        ]);

        $nextPL = (float) (DB::table('student_masteries')
            ->where('learner_id', $session->learner_id)
            ->where('concept_id', $step->tracked_concept_id)
            ->value('p_l') ?? 0.30);
        $tier = $this->theory->resolveTier($nextPL, 0, 0, $nextPL < 0.30);
        $theoryIntro = $this->gemini->adaptTheoryMessage(
            $this->theory->buildTheoryIntro($step->required_form, $params, $tier, $lang),
            $tier,
            $fresh['forbidden'] ?? [],
            $lang
        );

        return $en
            ? "Review finished.\n\n{$theoryIntro}\n\nTry these new numbers: {$fresh['prompt']}"
            : "Ulasan selesai.\n\n{$theoryIntro}\n\nCoba angka baru ini: {$fresh['prompt']}";
    }

    public function getRemedialReview(int $sessionId, string $lang = 'id'): array
    {
        $session = DB::table('learning_sessions')->where('id', $sessionId)->first();
        $active = $this->getActiveStepData($sessionId);

        if (! $session || ! $active) {
            return $this->theory->buildRemedialReview('integers_pair', ['b' => 0, 'c' => 0], 'baby', $lang);
        }

        $params = json_decode((string) $session->problem_params_json, true) ?: [];
        $pL = (float) (DB::table('student_masteries')
            ->where('learner_id', $session->learner_id)
            ->where('concept_id', $active['step']->tracked_concept_id)
            ->value('p_l') ?? 0.30);

        $tier = $this->theory->resolveTier(
            $pL,
            (int) $session->failed_attempts_current_gate,
            (int) $session->hint_level_current_item,
            $pL < 0.30
        );

        return $this->theory->buildRemedialReview($active['step']->required_form, $params, $tier, $lang);
    }

    /**
     * Mengembalikan ringkasan jawaban akhir soal asli HANYA ketika sesi sudah tuntas (completed).
     *
     * @return array{problem: string, answer: string, summary: string}|null
     */
    public function getSolvedSummary(int $sessionId, string $lang = 'id'): ?array
    {
        $session = DB::table('learning_sessions')->where('id', $sessionId)->first(['status', 'problem_params_json']);
        if (! $session || $session->status !== 'completed') {
            return null;
        }

        $params = json_decode((string) $session->problem_params_json, true) ?: [];

        return $this->items->formatSolvedSummary($params, $lang);
    }

    public function requestHint(int $sessionId, string $lang = 'id'): array
    {
        $en = $lang === 'en';
        $session = DB::table('learning_sessions')->where('id', $sessionId)->firstOrFail();
        $active = $this->getActiveStepData($sessionId);

        if (! $active) {
            return ['ok' => false, 'message' => $en ? 'Session is already finished.' : 'Sesi sudah selesai.'];
        }
        if ($session->status !== 'active') {
            return ['ok' => false, 'message' => $this->reviewPending($lang)];
        }

        $hint = $this->advanceHint($session, $active['step'], $lang);
        $msg = $this->gemini->adaptTheoryMessage($hint['text'], $hint['tier'], $active['item']['forbidden'] ?? [], $lang);

        return [
            'ok' => true,
            'hint_level' => $hint['level'],
            'theory_tier' => $hint['tier'],
            'theory_tier_label' => $this->theory->tierLabel($hint['tier'], $lang),
            'message' => $msg,
            // Aliases for compatibility
            'reply' => $msg,
            'hints_used' => $hint['hints_used'],
        ];
    }

    /**
     * Sorts a message that is not math: 'help' (the learner is stuck), 'answer_demand', or 'other'.
     * Help wins unless the message also asks for the answer outright ("langsung", "kunci").
     */
    public function classifyMessage(string $text): string
    {
        $t = trim(mb_strtolower($text));
        if ($t === '') {
            return 'other';
        }

        if (preg_match('/^\?+$/', $t) === 1) {
            return 'help';
        }

        $demandsOutright = (bool) preg_match('/\b(langsung|kunci|bocoran|bocorin)\b/u', $t);
        $asksAnswerNoun = (bool) preg_match('/\b(jawaban\w*|answer|solusi\w*|solution)\b/u', $t)
            && ! preg_match('/\b(cara|langkah|proses|bagaimana|gimana|gmn|how|why|steps?|explain)\b/u', $t)
            && ! preg_match('/\b(?:ga|gak|gk|tidak|nggak)\s+minta\b/u', $t)
            && ! preg_match('/\bjawaban\s+(?:saya|aku|ku)\b/u', $t);
        $imperativeJawab = (bool) preg_match('/\bjawab(?:in)?\b/u', $t)
            && ! preg_match('/(?:(?:ga|gak|gk|nggak|ndak|tidak|belum|belom|susah|sulit|bingung)\s+(?:bisa\s+)?|gabisa\s+|cara\s+|langkah\s+|bagaimana\s+|gimana\s+|gmn\s+)jawab/u', $t);

        if ($demandsOutright || $asksAnswerNoun || $imperativeJawab) {
            return 'answer_demand';
        }

        $asksHelp = (bool) preg_match(
            '/(?:\b(?:paham|ngerti|mengerti|mudeng|bingung|gimana|gmn|bagaimana|bgmn|caranya|jelas(?:in|kan)?|maksud(?:nya)?|kenapa|mengapa|knp|bantu(?:in)?|tolong|tlg|ajar(?:in|i)?|pandu|bimbing|susah|sulit|pusing|mumet|ribet|nyerah|menyerah|lupa|blank|stuck|help|hint|petunjuk|ulasan|teori|explain|confused|understand|how|why)\b|(?:(?:ga|gak|gk|nggak|ndak|tak|kurang|belum|belom)\s*(?:paham\w*|ngerti\w*|mengerti|mudeng|tau|tahu|bisa|jelas))|\b(?:gatau|gapaham|gangerti|gabisa|gbs|gajelas)\b|\bkok\s+(?:bisa|gitu|salah|gagal|susah)\b)/u',
            $t
        );

        if ($asksHelp) {
            return 'help';
        }

        return 'other';
    }

    /**
     * Moves the learner one rung up the 3-step hint ladder and returns the hint text (never an answer number).
     *
     * @return array{level: int, text: string, tier: string, hints_used: int}
     */
    private function advanceHint(object $session, object $step, string $lang = 'id'): array
    {
        $currentLevel = (int) $session->hint_level_current_item;
        $nextLevel = min(3, $currentLevel + 1);
        $params = json_decode((string) $session->problem_params_json, true) ?: [];
        $pL = (float) (DB::table('student_masteries')
            ->where('learner_id', $session->learner_id)
            ->where('concept_id', $step->tracked_concept_id)
            ->value('p_l') ?? 0.30);

        $tier = $this->theory->resolveTier(
            $pL,
            (int) $session->failed_attempts_current_gate,
            $nextLevel,
            false
        );
        $text = $this->theory->buildAdaptiveHint($step->required_form, $nextLevel, $params, $tier, $lang);

        if ($currentLevel >= 3) {
            $tier = 'baby';
            $extraScaffold = $this->theory->buildWrongAnswerScaffold($step->required_form, $params, 'baby', $lang);
            $text .= "\n\n{$extraScaffold}";
        }

        DB::table('learning_sessions')->where('id', $session->id)->update([
            'hints_used' => $session->hints_used + 1,
            'hint_level_current_item' => $nextLevel,
            'updated_at' => now(),
        ]);

        return [
            'level' => $nextLevel,
            'text' => $text,
            'tier' => $tier,
            'hints_used' => $session->hints_used + 1,
        ];
    }

    public function sendChatMessage(int $sessionId, string $message, string $lang = 'id'): ?array
    {
        $message = trim($message);
        if ($message === '') {
            return null;
        }

        $reply = $this->gemini->rewordFeedback(
            $lang === 'en'
                ? 'Good question. To continue, please enter your answer in the Micro-Check box below.'
                : 'Pertanyaan bagus. Untuk melanjutkan, silakan masukkan jawabanmu pada kotak Micro-Check yang tersedia.',
            [],
            $lang
        );

        return [
            'reply' => $reply,
        ];
    }

    /** Jawaban boleh disebut karena siswa baru saja menjawabnya dengan benar. */
    private function ownProblemSolvedLine(array $params, string $answer, string $lang = 'id'): string
    {
        $problem = (string) ($params['latex'] ?? '');

        return $lang === 'en'
            ? "You solved your problem, {$problem}: the answer is {$answer}. Last, solve one more of the same kind with new numbers, on your own."
            : "Kamu sudah menyelesaikan soalmu, {$problem}: jawabannya {$answer}. Terakhir, kerjakan sendiri satu soal sejenis dengan angka baru.";
    }

    private function ownProblemClosingLine(array $params, string $answer, string $lang = 'id'): string
    {
        $problem = (string) ($params['latex'] ?? '');

        return $lang === 'en'
            ? "You answered your problem, {$problem} ({$answer}), and solved one more of the same kind on your own."
            : "Kamu sudah menjawab soalmu, {$problem} ({$answer}), dan mengerjakan sendiri satu soal sejenis.";
    }

    /**
     * Kalimat pembuka untuk jawaban benar. Hanya jawaban yang dinilai yang menyebut perubahan penguasaan;
     * langkah terbimbing atau yang dibantu hint menyebut skor tetap, bukan "0,30 → 0,30".
     */
    private function masteryLine(object $step, bool $scored, bool $hintUsed, float $pBefore, float $pAfter, string $lang = 'id'): string
    {
        $en = $lang === 'en';
        if ($scored) {
            $concept = Str::lcfirst(AdaptiveTheoryService::conceptLabel($step->concept_code, $step->concept_name, $lang));

            if ($en) {
                return "Correct. Mastery of {$concept}: ".number_format($pBefore, 2, '.', ',').' → '.number_format($pAfter, 2, '.', ',').'.';
            }

            return "Benar. Penguasaan {$concept}: ".number_format($pBefore, 2, ',', '.').' → '.number_format($pAfter, 2, ',', '.').'.';
        }

        if ($en) {
            return $hintUsed
                ? 'Correct. Because you used a hint, this answer did not change your mastery score.'
                : 'Correct. This guided step is unscored, so your mastery score remains unchanged.';
        }

        return $hintUsed
            ? 'Benar. Karena kamu memakai petunjuk, jawaban ini tidak mengubah skor penguasaan.'
            : 'Benar. Langkah terbimbing ini tidak dinilai, jadi skor penguasaan tetap.';
    }

    /**
     * Skor dan gerbang langkah tetap mengikuti konsep utamanya; konsep tambahan hanya memperbarui nilainya sendiri.
     */
    private function scoreAlsoTested(object $step, int $learnerId, bool $isCorrect): void
    {
        $rows = DB::table('student_masteries as sm')
            ->join('concepts as c', 'c.id', '=', 'sm.concept_id')
            ->where('sm.learner_id', $learnerId)
            ->whereIn('c.code', self::ALSO_SCORES[$step->required_form] ?? [])
            ->where('c.id', '!=', $step->tracked_concept_id)
            ->get(['sm.concept_id', 'sm.p_l', 'c.default_p_t', 'c.default_p_s', 'c.default_p_g']);

        foreach ($rows as $row) {
            DB::table('student_masteries')
                ->where('learner_id', $learnerId)
                ->where('concept_id', $row->concept_id)
                ->update([
                    'p_l' => $this->bkt->updateMastery(
                        (float) $row->p_l,
                        $isCorrect,
                        (float) $row->default_p_t,
                        (float) $row->default_p_s,
                        (float) $row->default_p_g
                    ),
                    'total_attempts' => DB::raw('total_attempts + 1'),
                    'last_practiced_at' => now(),
                    'updated_at' => now(),
                ]);
        }
    }

    private function capReached(int $failedAttempts): bool
    {
        return $failedAttempts >= self::FAILURE_CAP;
    }

    private function enterRemediate(int $sessionId, object $step, int $fails, bool $flagTeacher): void
    {
        $update = [
            'failed_attempts_current_gate' => $fails,
            'status' => 'remedial',
            'current_step_label' => 'Short review',
            'updated_at' => now(),
        ];

        if ($flagTeacher) {
            // Disimpan sebagai JSON supaya dasbor guru bisa menampilkan label konsep dan langkah dalam bahasa aktif.
            $update['needs_help_note'] = json_encode([
                'concept_code' => $step->concept_code,
                'concept' => $step->concept_name,
                'step' => $step->title,
            ]);
        }

        DB::table('learning_sessions')->where('id', $sessionId)->update($update);
    }

    private function unlockNextStep(int $sessionId, int $currentSessionStepId, int $currentOrder, array $params, string $lang = 'id'): void
    {
        DB::table('session_steps')->where('id', $currentSessionStepId)->update([
            'status' => 'passed', 'updated_at' => now(),
        ]);

        $nextStep = DB::table('session_steps as ss')
            ->join('step_blueprints as sb', 'sb.id', '=', 'ss.step_blueprint_id')
            ->where('ss.learning_session_id', $sessionId)
            ->where('sb.step_order', $currentOrder + 1)
            ->select('ss.id', 'sb.step_order', 'sb.title')
            ->first();

        if ($nextStep) {
            $nextItem = $this->items->forMainProblem((int) $nextStep->step_order, $params, $lang);
            DB::table('session_steps')->where('id', $nextStep->id)->update([
                'status' => 'active',
                'active_micro_item_json' => json_encode($nextItem),
                'updated_at' => now(),
            ]);

            DB::table('learning_sessions')->where('id', $sessionId)->update([
                'current_step_label' => $nextStep->title,
                'completed_steps_count' => $currentOrder,
                'updated_at' => now(),
            ]);
        } else {
            DB::table('learning_sessions')->where('id', $sessionId)->update([
                'status' => 'completed',
                'current_step_label' => 'Completed',
                'completed_steps_count' => $currentOrder,
                'final_answer_shown' => true,
                'updated_at' => now(),
            ]);
        }
    }
}
