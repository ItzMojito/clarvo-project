# H. Stricter answer filter and the teacher table

## H1. The filter missed disguised answers (`GeminiSocraticService.php`)

`isSafe()` compared digits and a short list of sign words. Gemini could still hide an answer in number words, sign words,
invisible characters or another kind of dash. The filter now brings Gemini's reply, Clarvo's own text and the forbidden
answers into one plain form before comparing them. A blocked reply shows Clarvo's own wording, as before.

I compared the old and new filters on 2,736 disguised replies for 171 quadratics. The new one let through nothing that
the old one blocked. 41 still pass, all where the answer equals a number already visible in the problem. None of the
171 harmless repeats was blocked. These replies were simulated, so real Gemini still needs a test.

ItzMojito's replay of the 108 replies found two safe ones that the new filter blocked, "two special numbers" and
"two special integers". Both now count as harmless phrases. Comparing with Clarvo's full text instead would let "one of the
numbers is two" through whenever that text says "two integers".

## H2. Students who finished still needed help (`⚡teacher.blade.php`)

A student who failed three times and then finished kept the red "Perlu bantuan" label and stayed at the top of the table.
The help note is never cleared, and the table read it before the completed status. It now reads the completed status first.
The note stays in the database.

## Tests

`SocraticLeakGuardTest` and `TeacherTableTest`. The new tests failed before the fixes. There is no migration.
