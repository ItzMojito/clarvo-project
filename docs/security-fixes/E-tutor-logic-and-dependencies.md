# E. Tutor logic and dependencies

Part of the December 2026 review pass, from the full code review of the tutoring logic. Stacked on PR D. There are
three commits (answer leaks, problem input, dependencies), so you can take or drop each one.

## E1. Format examples showed the answer on two presets

**Problem.** Two hard-coded examples sometimes matched the answer being asked for:

- the single-answer box placeholder, "format: satu nilai (misal 8 atau -3)" (`IsomorphicItemGeneratorService.php:12`
  and `:16`);
- the quotient-remainder hint after a wrong answer, "contoh: 4, 3" (`AdaptiveTheoryService.php:583` and `:588`).

**How a student sees it.** The preset `2x + 6 = 14` asks for 8 at steps 1 and 5, and the answer box says "misal 8".
The preset `19 / 4` has the answer 4, 3 at step 3, and a wrong answer there shows "contoh: 4, 3". Both are preset
buttons in the workspace, so these are the problems students try first.

**What changed.** Neither example has digits any more: "format: satu angka, boleh negatif" and "Tulis dua angka dipisah
koma: hasil_bagi, sisa". A digit-free example can never match an answer, which is also what the comment above the
placeholder constants already promised.

## E2. The leak guard missed answers written as words or with other digits

**Problem.** `GeminiSocraticService::isSafe()` rejects a Gemini reply that adds a new number, but it only looked for
ASCII digits. An answer written as words ("dua dan tiga", "two and three") passed every check. Its patterns also ran
without the Unicode flag, so fullwidth digits like `２` weren't counted as numbers.

**How a student would see it.** Gemini is told not to reveal answers, so this needs the model to slip first. If it does,
nothing in the code catches it. This is the guarantee the deck and poster describe.

**What changed.**

- Number words (nol to sebelas, belas, puluh, ratus, setengah, sepertiga, seperempat, zero to twenty, thirty to fifty,
  hundred, half, third, quarter) count as numbers. A reply that uses one the system message doesn't contain is rejected,
  and the student gets the original system message instead.
- Digits are matched with `\p{Nd}` and the `u` flag, so digits from any script count.

**Trade-off.** Common words like "satu" and "one" also trigger this when the system message doesn't use them. When that
happens, the student sees the deterministic message instead of Gemini's paraphrase. It costs some paraphrases, never an
answer.

## E3. Huge numbers in a problem crashed the request

**Problem.** Linear and arithmetic problems had no size limit. PHP integers overflow to floats, and
`formatFraction()`/`gcd()` reject floats with a `TypeError`.

**How a student sees it.** Typing `99999999999 * 99999999999` (or a linear equation with a 19-digit constant) shows an
error page instead of "Format soal belum dikenali". Found by fuzzing `parseProblem()` and every step generator with
about 90 edge-case inputs.

**What changed.**

- Every number in a linear or arithmetic problem must be at most 10,000, the same limit modulo and division already
  had. Bigger numbers get the normal "format not recognised" message.
- Arithmetic stops and treats the input as unrecognised if an intermediate result goes past 10^12 or turns into a float,
  so a long chain of in-range multiplications can't overflow either.
- After the change, the fuzz pass reports 0 errors.

## E4. `sqrt(0)` contradicted its own prompt

**Problem.** `sqrt(0)` was accepted, but step 1 asks for "bilangan bulat positif" whose square is 0, and then marks 0
(not positive) correct.

**What changed.** Square-root problems need n ≥ 1. `sqrt(0)` gets the normal "format not recognised" message.

## E5. PHP packages had known advisories

**Problem.** `composer.lock` dated from 23 November. `composer audit` listed advisories in Laravel 13.43.0 (including IP
spoofing and forwarded-prefix URL injection), Guzzle 8.5.4 (a request's proxy header used as the HTTP proxy) and Symfony
8.1. Clarvo trusts every proxy and counts every sign-in, tutor and guest limit by IP, and Guzzle carries the Gemini key.

**What changed.** `composer update` within the existing version ranges. Only `composer.lock` changed. Main bumps:
Laravel 13.48.0, Guzzle 8.8.1, Livewire 4.4.13, Symfony 8.2. `composer audit` now reports no advisories.
`npm audit` was already clean.

## E6. SymPy service dependencies weren't pinned

**Problem.** `sympy-service/requirements.txt` used `>=`, so every Docker build installed the newest releases without
testing them.

**What changed.** Pinned to the exact versions in the `.venv` that passes `test_main.py`: fastapi 0.165.0,
uvicorn 0.55.0, sympy 1.14.0, mpmath 1.3.0, pydantic 2.14.4, python-dotenv 1.2.4.

**Please check one Docker build.** CI tests these on Python 3.12, but the Docker image uses Debian bookworm's Python 3.11.
I couldn't run that build here.

## Not in this PR: wrong answers after a hint

`GateControllerService.php:283` scores a wrong answer even after a hint, while a correct answer after a hint changes
nothing. The comment above it says scoring needs "tanpa hint". Which is intended?

- **No scoring after any hint:** change it to `! $hintUsed`, plus a test.
- **Penalise misses even with help:** keep the code and fix the comment.

Both are a few lines. I'll add whichever you pick.

## Tests

New, written before each fix and failing on D:

- `tests/Feature/AnswerLeakTest.php`:
  - for every preset button and step, in both languages, the placeholder and the wrong-answer hint don't contain that
    step's answer;
  - `isSafe()` rejects "dua dan tiga", "negatif dua dan negatif tiga", "two and three" and "２ dan ３", and still
    accepts a normal paraphrase.
- `tests/Feature/ProblemInputLimitsTest.php`:
  - the five inputs that crashed now show "Format soal belum dikenali" in the workspace;
  - numbers inside the limit still work, including an intermediate result above 10,000;
  - `sqrt(0)` is refused and `sqrt(1)` still works.

Full suite: 116 PHP and 12 SymPy tests passed, and `composer audit` reports no advisories.
