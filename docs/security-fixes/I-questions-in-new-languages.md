# I. Typed questions in Malay, Vietnamese and Thai

## I1. Thai questions were graded as answers (`sympy-service/main.py`)

The checker recognised a sentence by its Latin letters only. A Thai question that named two numbers counted as a wrong
answer, and the mastery score fell from 0.30 to 0.19. It now recognises letters of any script. The Vietnamese and Thai
words for "and" and "or" are still accepted between two numbers.

## I2. Requests for help were not understood (`GateControllerService.php`)

`classifyMessage()` knew Indonesian and English words only, so "tôi không hiểu" got a reminder about the answer format.
It now knows common Malay, Vietnamese and Thai words for asking for help and for asking for the answer. A native speaker
should check the lists.

## Beta label

Malay, Vietnamese and Thai show "(Beta)" in the language menu, because no native speaker has checked them. To remove a
label, take the language code out of the list in `language-menu.blade.php`.

## Deploying

Redeploy the SymPy service as well as the app. There is no migration.

## Tests

`OtherLanguagesTest` in `sympy-service/test_main.py`, and `HelpWordsTest`. Both failed before the fixes.
