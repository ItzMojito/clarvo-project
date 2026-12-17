# B. Student PIN

Part of the December 2026 security pass. Each fix is in its own PR so you can merge or reject it on its own.
This PR is stacked on PR A (class join codes) because the teacher PIN reset depends on A's per-teacher classes.

## B1. Anyone with a class and student code could sign in as that student

**Problem.** The PIN was optional at sign-up, and `loginStudent` only checked it when `pin_hash` was set
(`TuntasAuthService.php:162`). Class name plus student code was enough to open a PIN-less account.

**How it could be used.** Before PR A, the teacher dashboard handed out every code in a class. Even after A, codes
like S01 or S06 are easy to guess. Someone signs in as the student, works in their sessions, and changes their mastery
scores, which is what the teacher grades from.

**What changed.**

- Sign-up requires a PIN of 4 to 6 digits. Anything else is refused with "PIN wajib 4 sampai 6 angka."
- Existing students without a PIN can still sign in with class and code once. The workspace then shows
  "Buat PIN dulu" and refuses every tutor action (start, answer, hint, review) until they save their own PIN.
- The landing page field is no longer "opsional", and it only accepts digits.

**Still open.** A PIN-less account belongs to whoever signs in first after this deploys. If you want to close that
gap, a teacher can reset every legacy student's PIN (B3) and hand out the temporary PINs in class.

## B2. A 4-digit PIN could be guessed within a day

**Problem.** The sign-in limits only lasted a minute: 5 wrong tries per account and IP, 10 per account. That allows
about 14,400 guesses a day, more than the 10,000 possible 4-digit PINs.

**What changed.**

- New per-account hourly limit: 20 wrong tries an hour. Trying every 4-digit PIN now takes about three weeks.
- The student counter is keyed on the student code alone. Since PR A, sign-in accepts the join code or the class name,
  and keying on both would have given an attacker two separate counters.
- After a long lockout the message says "Coba lagi dalam 59 menit" instead of a count in seconds.
- These limits apply to teacher and individual sign-in too.

## B3. Teacher PIN reset

With PINs required, a student who forgets theirs had no way back in: students have no email.

**What changed.**

- The teacher dashboard has a "Reset PIN" button on each learner row, with a confirm prompt.
- It only works for learners in one of that teacher's own classes (checked through `classrooms.teacher_user_id`).
  Another teacher calling it gets "Kamu hanya bisa mereset PIN pelajar di kelasmu sendiri."
- A reset doesn't clear the PIN, because that would leave the account open to anyone until the student sets a new one.
  It sets a random 6-digit temporary PIN, shows it to the teacher once, and marks the account `pin_must_change`.
  The student signs in with it and must choose their own PIN before the workspace opens.
- The dashboard only lists students who have started a session, so a student who never started one can't be reset
  from it yet.

## Migration

`2026_12_18_000002_add_pin_must_change_to_learners` adds `learners.pin_must_change` (default false).
No existing data changes.

## Demo data

Demo students S01 to S06 now have PIN `1234` (`ClassDemoSeeder::DEMO_STUDENT_PIN`). The demo fill button and
`clarvo:demo-reset` use it, so the demo skips the set-PIN step. It's public in the code just like the demo teacher's password.

## Tests

New file `tests/Feature/StudentPinTest.php` (4 tests, written before the fix and failing):

- sign-up with an empty, short, non-numeric or too-long PIN is refused;
- a PIN-less student is held at "Buat PIN dulu", can't start a problem, gets an error on a mismatched PIN, and must
  use the new PIN afterwards;
- 20 wrong PINs spread over 5 minutes lock the account for the hour, and it opens again after an hour;
- a teacher resets a PIN in their own class and gets a 6-digit temporary PIN that forces a new PIN at sign-in.
  Another teacher can't reset it.

Updated tests that registered students without a PIN: `KawungUiTest`, `MultiTopicSupportAndOnboardingTest`,
`RoleAuthAndLandingTest`, `ClassJoinCodeTest` (the migration test now rolls back two steps).

Full suite: 100 passed.
