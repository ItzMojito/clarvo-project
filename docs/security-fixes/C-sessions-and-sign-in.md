# C. Sessions and sign-in

Part of the December 2026 security pass. Each fix is in its own PR so you can merge or reject it on its own.
This PR is stacked on PR B (student PIN): it changes the same sign-in limits B added, so building it on `main` would
conflict with B in almost every function.

## C1. The session ID never changed at sign-in or sign-out

**Problem.** `establishAuthSession` wrote the signed-in user into the existing session without
`session()->regenerate()`, and `logout()` only removed two keys (`TuntasAuthService.php:77-92`). The same session ID
and CSRF token carried on from before sign-in to after sign-out.

**How it could be used.** On a shared school computer, whoever got hold of a session cookie before a student signed in
would hold a signed-in session afterwards (session fixation). After sign-out, the next person on that browser kept the
same session ID, along with any leftover keys.

**What changed.**

- Every sign-in (student, teacher, individual, guest, and registration) gets a new session ID.
- Sign-out throws the session away (`invalidate()`) and issues a new CSRF token. It carries over only two keys:
  the chosen language and the guest trial count. Resetting the trial count on sign-out would have handed guests a free
  reset.

## C2. One classroom mistyping at once could lock out the whole school

**Problem.** Any 30 failed sign-ins from one IP within a minute blocked every account on that IP. A class usually sits
behind one school IP, so 30 students mistyping their PIN at the start of a lesson locked everyone out, including
students who typed correctly.

**What changed.**

- The per-IP limit is 120 failed attempts a minute, plus a new cap of 600 an hour.
- The per-account limits from PR B still stop guessing on any single account. The IP limits now only slow down someone
  trying many accounts from one place.

## C3. Two sign-ups at the same moment ended in a server error

**Problem.** Registration checked "does this code or email exist?" and then inserted. If two students registered the
same code at the same time, both passed the check, and the second insert hit the unique index: a 500 error page instead
of "already registered". The random private codes (`IND-…`, `SIM-…`) had the same issue if two ever collided.

**What changed.**

- Student registration catches the unique-constraint error and shows the usual "Kode Pelajar … sudah terdaftar" message.
- Teacher and individual registration do the same for a duplicate email.
- New helper `insertPrivateLearner()` creates the private learner for guests, individuals and teachers. If the random
  code is already taken, it retries with a new one (up to 5 times). Each try runs in its own savepoint, so a failed
  insert doesn't roll back the caller's transaction.

## Tests

New file `tests/Feature/SessionAndSignInTest.php` (6 tests, all failing before the fix):

- each sign-in route gives a new session ID;
- sign-out changes the session ID and CSRF token, drops other keys, and keeps the language and guest count;
- 40 students failing once from the same IP within a minute don't block the 41st from signing in;
- a code registered a moment earlier (simulated with a SQLite trigger that inserts the same code just before ours)
  shows the friendly error instead of a 500;
- a repeated random guest code is retried with a new one;
- two teacher sign-ups with one email end in the "sudah terdaftar" message.

Full suite: 106 passed.

## Not checked

I didn't try sign-in and sign-out in a real browser, because the preview server uses the local dev database and
would need these migrations. The Livewire tests cover the flows, but please sign in and out once on staging: the session
cookie changes on every sign-in now, and that's the part a test can't fully show.
