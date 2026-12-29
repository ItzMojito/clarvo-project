# K. Audit findings

The audit on 29 December 2026 found no critical problems and no leaked keys. These are the six findings it did report.

**K1. Easy PINs were accepted (`TuntasAuthService.php`).** A student could choose `1234` or `0000`. Class names and codes
like S01 are easy to guess, and 20 tries an hour are enough for the most common PINs. A new PIN is now refused when it has
only one or two different digits, runs up or down in order, repeats itself (`123123`) or looks like a year (`2009`).
Students who already have an easy PIN can still sign in. Their teacher can reset it.

**K2. Some wrong answers reached Gemini (`GateControllerService.php`).** When a pair of numbers was wrong, the checker's note
repeated them ("Belum tepat: -77 × 83 = ..."), and that note was part of the text Gemini reworded. The privacy page says
answers aren't sent. The student still sees the note, word for word, but Gemini now gets only Clarvo's own explanation.

**K3. Nested squares were slow to check (`sympy-service/main.py`).** Nine nested squares took about 2 seconds. An answer may
now use at most three powers. Normal answers such as `(x-1)^2(x-2)^2` still work.

**K4. The checker's API docs were public.** `/docs`, `/redoc` and `/openapi.json` are off.

**K5. Pages had no security headers (`SecurityHeaders.php`).** Pages now send `nosniff`, a referrer policy, HSTS on HTTPS,
and a short content policy that stops other sites from showing Clarvo in a frame. On Hugging Face, huggingface.co is
still allowed to, because Spaces run inside one. The policy doesn't restrict scripts yet.

**K6. Guest practice was kept forever.** Practice from guests is deleted 30 days after their last activity
(`TUNTAS_GUEST_PRACTICE_DAYS`). About one in 20 new guests triggers the clean-up, up to 50 guests at a time, because Vercel
doesn't run Laravel's scheduler. Accounts and class students are never included. The privacy page states the period.

## Before merging

- K6 permanently deletes old guest rows from the live database. Change the number of days first if the team wants to keep
  them longer.
- K3 and K4 take effect when `clarvo-sympy` is deployed again.
- There is no migration.

## Tests

`AuditFixesTest` for K1, K2, K5 and K6, and `test_main.py` for K3 and K4.
