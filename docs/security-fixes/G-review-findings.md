# G. Fixes from reviewing PRs A to F

I ran a code review and a security review over A to F and found bugs in my own changes. This PR fixes 12 of them.
Three more need your decision and are listed at the end. Stacked on PR F (#25), so please merge it together with A to F:
PR B on its own has PIN resets that don't fully work.

## PIN and sign-in (`TuntasAuthService.php`, workspace page)

**G1. An old set-PIN screen could replace a student's PIN.** Someone who signed in to an account with no PIN and left the
screen open could still set a PIN after the student had chosen one. Each sign-in now remembers which PIN was in force,
and a new PIN is saved only if that hasn't changed.

**G2. A PIN reset left existing sign-ins open.** If a classmate knew the PIN, they stayed signed in after the teacher
reset it. The workspace now checks on every request, and a student whose PIN changed goes back to the sign-in form.
This costs one small query per request, for students only.

**G3. The temporary PIN failed during a lockout.** A student who forgot the PIN and guessed too often had to wait up to an
hour, even with the right temporary PIN. A reset now clears that student's lockout.

**G4. The temporary PIN could be kept.** The set-PIN screen accepted the same digits again. It now asks for a different PIN.

**G5. Old PINs longer than 6 characters couldn't be typed.** PINs from before PR B could be any text, but the sign-in field
stopped at 6 digits. That limit now applies to sign-up only.

## Teacher dashboard and demo class

**G6. Students who hadn't started a problem were missing.** The teacher couldn't see that they had joined or reset their
PIN. They now appear as "Belum mulai".

**G7. Demo seeding could take over a real student.** With `CLARVO_SEED_DEMO=true`, a real student coded S01 to S05 got the
public PIN 1234 and moved into the public demo class. The seeder now skips codes used outside the demo class and prints
a warning.

**G8. Anyone could break the demo sign-in.** The demo teacher's password is public, so a visitor could reset S02's PIN. PINs
in the demo class can't be reset any more, and seeding again clears a pending PIN change.

## Limits (guest page, `GeminiSocraticService.php`, config)

**G9. Refused guest requests used up the network's daily limit.** One guest over their own hourly limit kept adding to the
count shared by the whole network. Requests now count only after every limit has passed.

**G10. Free sign-ups got around the guest limits.** Two new limits, both set in `.env`:

| Setting | Default | What happens at the limit |
|---|---|---|
| `TUNTAS_SIGN_UPS_PER_IP_PER_HOUR` | 60 | New sign-ups from that network wait. Enough for one class signing up together |
| `GEMINI_DAILY_MAX_CALLS_PER_IP` | 1000 | That network gets Clarvo's own wording for the rest of the day. Lessons carry on |

The second one touches your Gemini service: only `withinDailyBudget()` changed.

## Guides

**G11.** `docs/DEMO.md` now gives S06's PIN, and the README describes join codes and the required PIN.

**G12.** The README asks for Python 3.11, because the pinned FastAPI and Uvicorn don't install on 3.10.

## Deploying

There is no new migration. Students who are signed in while this deploys have to sign in once more.

## Waiting for your decision

1. **Lockout.** After 20 wrong tries in an hour, a student code is blocked for everyone, even from another network and with
   a made-up class name. Student codes are easy to guess, so someone can lock classmates out on purpose.
2. **Students from before the migration.** A student whose teacher registers after the migration can't be added to the new
   class. Nothing in the app links them.
3. **Two teachers with the same class name.** The older account gets all the students (also noted in PR A).

## Tests

Every code fix has a test. The tests for G1 to G10 failed before the fixes. The new file is `tests/Feature/DemoClassTest.php`; the others are in `StudentPinTest`, `ClassJoinCodeTest` and `GuestBudgetTest`.
I also checked the sign-out after a reset (G2) and the "Belum mulai" row (G6) in a browser with a temporary database.

Full suite: 134 passed. The SymPy service isn't touched.
