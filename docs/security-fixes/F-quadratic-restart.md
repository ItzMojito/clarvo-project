# F. Quadratic sessions always restarted at step 1

Found while checking what the prototype covers. Stacked on PR E.

## F1. A prerequisite nobody could master

**Problem.** The prerequisite chain for quadratics is sign rules, product and sum, factoring, quadratic equations.
No step scored `integer_product_sum`, so its mastery stayed at the default 0.30. `weakestPrerequisites()` therefore
always found a weak prerequisite, and `startSession()` always chose step 1.

**How a student sees it.**

- A student who finishes a quadratic problem, with every score above 0.85, starts the next one at the prerequisite check
  again. Linear and modulo problems skip ahead to step 3 as intended.
- The 24-hour recheck (`TUNTAS_RECHECK_AFTER_HOURS`) never runs for quadratics, because it only applies to sessions that
  would start at step 3.
- The "Hasil kali dan jumlah" bar in the workspace never moves.

The demo and the older tests didn't show this because they set that score by hand.

**What changed.** Step 1 and Gate 1 ask for two numbers with a given product and sum. A scored answer there now updates
`integer_product_sum` as well as the sign rules, using the same BKT formula. This is `ALSO_SCORES` and
`scoreAlsoTested()` in `GateControllerService.php`.

**What stays the same.**

- Gates still open on the step's main concept only, so the scores in the essay's worked example (0.30, 0.19, 0.59, 0.89)
  don't change.
- A correct answer after a hint still scores nothing.
- Linear practice doesn't count towards product and sum.

## What to expect after deploying

- No migration. Existing students have 0.30 for product and sum, so their next quadratic starts at step 1 once more. After
  they pass Gate 1, later ones start at step 3, or at step 2 when the recheck is due.
- The teacher dashboard can now show "Hasil kali dan jumlah" as a student's weakest concept.

## The other option

Removing product and sum from the chain also fixes the restart, with less code. I kept it because the exercise does test
it, and the essay lists it as part of the chain. If you'd rather remove it, reject this PR and drop the two edges in
`QuadraticCurriculumSeeder` (the existing rows in `concept_prerequisites` need deleting too).

## Tests

`tests/Feature/QuadraticRestartTest.php` plays sessions through instead of setting scores by hand. The first three failed
before the fix; the last two guard behaviour that should stay the same.

- after a finished quadratic, the next one starts at step 3;
- after the recheck time has passed, it starts at step 2;
- a wrong pair lowers both concepts to 0.19;
- a correct pair after a hint scores neither;
- finishing a linear problem doesn't raise product and sum.

Full suite: 121 passed. The SymPy service isn't touched.
