# D. Guest budget and small fixes

Part of the December 2026 security pass. Each fix is in its own PR so you can merge or reject it on its own.
This PR is stacked on PR C, because the guest change touches `enterGuestIndividual` and the workspace limits that C
already reworked. D3 (the SymPy key check) is its own commit and cherry-picks cleanly onto `main` if you want only that.

## D1. Clearing cookies reset the guest trial, and every visit added a learner row

**Problem.** The 3-problem guest limit lived in the session cookie, and `ensureWorkspaceAuth` created a new learner row
for every visit to `/workspace` without a cookie (`TuntasAuthService.php:66`). The per-IP limit (120 tutor requests a
minute) and the global Gemini cap (3000 calls a day) still held.

**How it could be used.** A script that drops its cookies each time gets a fresh 3-problem allowance on every loop.
It adds learner rows forever and can use up the day's shared Gemini budget within hours, leaving every real user on
the plain fallback messages.

**What changed.**

- A guest gets no learner row until they start their first problem (`ensureGuestLearner()`). Opening the workspace
  writes nothing to `learners`.
- New per-IP daily caps for guests, in `config/tuntas.php`:
  - `guest_sessions_per_ip_per_day` (default 60, env `TUNTAS_GUEST_SESSIONS_PER_IP_PER_DAY`)
  - `guest_tutor_requests_per_ip_per_day` (default 400, env `TUNTAS_GUEST_TUTOR_REQUESTS_PER_IP_PER_DAY`)
  When one is reached, the guest sees "Batas … mode coba dari jaringan ini sudah habis untuk hari ini. Masuk atau
  daftar untuk lanjut." Signed-in accounts aren't affected.
- The per-minute guest limit now counts by browser session. Without this, a guest's first request would be counted
  under one key and the rest under their new learner id, a second allowance I introduced and then caught in testing.

**Pick the numbers.** 60 problems and 400 tutor requests per IP per day is a guess. A whole class trying guest mode
behind one school IP uses 3 problems each, so 60 covers about 20 students. Raise it if classes use guest mode.

**Still open.** Anyone can create a free individual account with any email (there's no email check), and signed-in
accounts aren't capped per day. If Gemini cost becomes a problem, the next step is a daily cap per IP for every tutor
request, or email verification.

## D2. Sessions were started by learner code, not by the signed-in learner

**Problem.** `GateControllerService::startSession` looked the learner up by code and quietly created a new one when the
code didn't match, while every later action checks ownership by the session's `learner_id`.

**How it could break.** If the code in the sign-in session and the learner row ever differ (a code changed in the
database, or a deleted private learner), the new session goes to a brand-new learner. After that, every answer and hint
does nothing, because `ownedSession` rejects it.

**What changed.** `startSession` takes an optional `$learnerId`. The workspace passes the signed-in learner's id, so the
session always belongs to the same learner the ownership check expects. Tests and demo commands that pass only a code
work as before.

## D3. SymPy API key compared without a constant-time check

**Problem.** `sympy-service/main.py` checked the key with `!=`, and the service can be deployed on its own
(`sympy-service/vercel.json`), where `/verify` is public.

**What changed.** `hmac.compare_digest`, so the response time doesn't reveal how much of a guessed key is right.

## D4. Em dashes in learner-facing text

**Problem.** The review flagged "Well done — all steps…" in `GateControllerService.php:389`. A search found 12 more in
the theory and hint text in `AdaptiveTheoryService.php`. The project's copy rules don't use em dashes.

**What changed.** Each em dash became a colon, a comma or a full stop. The wording is otherwise the same, so the leak
filter and the Gemini prompts see the same sentences. The 12 in `AdaptiveTheoryService` and the test are their own commit, so you can drop them if
you'd rather keep the hint wording. The `GateControllerService` line goes with D2, since D2 changes that file too.

## Tests

New, all failing before the fix:

- `tests/Feature/GuestBudgetTest.php`:
  - opening the workspace three times without cookies adds no learner, and starting a problem adds exactly one;
  - with the cap at 3, a 4th fresh guest on the same IP is refused, and a signed-in account still works;
  - with the tutor cap at 4, the 5th guest request is refused;
  - a session belongs to the signed-in learner even when the code in their sign-in session no longer matches.
- `tests/Unit/CopyHasNoEmDashTest.php`: no em dash in any PHP file under `app/` or `resources/views`.
- `sympy-service/test_main.py`, `ApiKeyCheckTest`: the key check goes through `hmac.compare_digest`, rejecting a wrong
  key and accepting the right one.

Updated: the random-code retry test from PR C now reads the code from `ensureGuestLearner()`.

Full suite: 111 PHP tests and 12 SymPy tests passed.
