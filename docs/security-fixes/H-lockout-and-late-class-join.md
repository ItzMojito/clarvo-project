# H. Fairer lockout and joining a class later

The two decisions you approved on 23 December, on top of the merged PRs A to G.

## H1. Classmates could lock a student out

**Problem.** After 20 wrong tries in an hour, a student code was blocked for everyone. A made-up class name counted too, and
codes like S06 are easy to guess, so anyone could lock a student out on purpose.

**What changed** (`TuntasAuthService.php`).

- A try counts against the student only if the class is right. With a wrong class, only the limits for that network count.
- A browser that has signed in to the account before gets its own allowance: 5 wrong tries a minute and 20 an hour. Tries
  from other browsers no longer block it.
- Resetting the PIN or changing it makes older browsers strangers again.
- Teacher and individual accounts work the same way, because they shared the same problem.

**What stays the same.** Browsers the account has never used are still limited to 20 wrong tries an hour per account, all
together, so a 4-digit PIN still takes weeks to guess. The per-network limits also apply to every browser.

**The cookie.** `clarvo_known_browser` holds a random browser number and, for up to 30 accounts, a short fingerprint of the
PIN or password hash. Laravel encrypts it, JavaScript can't read it, and it lasts 180 days. It never signs anyone in: the
PIN is still needed every time.

**What's left.** A student on a new device can still be locked out by a classmate who knows their class. The teacher can
reset the PIN, which clears the lockout.

## H2. Students from before the migration couldn't join a class

**Problem.** The migration linked students only to teachers who already had an account. If a teacher registers later, their
older students stay without a class, and nothing in the app could link them.

**What changed.** A student without a class sees "Gabung ke kelasmu" on the start page after signing in. They enter the
teacher's join code and appear on that dashboard, with their earlier progress.

- A student who already has a class can't move to another one.
- The demo class is refused.
- Ten wrong codes in an hour pause further tries for that student.
- The student can keep practising without a code.

After joining, the student signs in with the new class name or the join code. Their old class name stops working if it was
different.

## Deploying

There is no new migration. Nobody is signed out. A browser counts as known after its next successful sign-in.

## Tests

Eight new tests in `StudentPinTest` and `ClassJoinCodeTest`: a wrong class doesn't lock the account, a known browser gets in
while the account is locked, a known browser still has its own limit, a reset removes that trust, a teacher's browser works
the same way, a student without a class can join one, a student with a class can't move, and join-code guesses are limited.

Full suite: 143 passed. The SymPy service isn't touched.
