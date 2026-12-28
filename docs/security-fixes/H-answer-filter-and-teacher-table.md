# H. Stricter answer filter and the teacher table

## H1. The filter missed disguised answers (`GeminiSocraticService.php`)

`isSafe()` compared digits and a short list of sign words. Gemini could still hide an answer in number words, sign words,
invisible characters or another kind of dash. The filter now brings Gemini's reply, Clarvo's own text and the forbidden
answers into one plain form before comparing them. A blocked reply shows Clarvo's own wording, as before.

I compared the old and new filters on 2,736 disguised replies for 171 quadratics. The new one let through nothing that
the old one blocked. 41 still pass, all where the answer equals a number already visible in the problem. None of the
171 harmless repeats was blocked. These replies were simulated, so real Gemini still needs a test.
