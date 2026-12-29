# J. Photo consent, privacy page and account deletion

**J1. Photos could be sent without an age statement.** Before the first photo, the student now confirms they are 18 or
older, or that a parent or guardian agrees. The server checks this too, and asks again after another person signs in on the
same browser. This does not settle whether Google allows Gemini in an app for under-18s. Keep `CLARVO_PHOTO_INPUT=false`
until the team has decided that.

**J2. The privacy texts left out photos.** The README describes the exception. The homepage FAQ and the privacy page mention
photos when photo input is on.

**J3. There was no privacy page.** `/privasi` explains what is stored, who receives it and how to delete it, in all five
languages. Every page and the individual sign-up form link to it.

**J4. Accounts could not be deleted (`TuntasAuthService.php`).** Individual learners can delete their account and all
practice results on `/privasi` with their password. Wrong passwords count towards the sign-in limit, and
guesses from other browsers can't stop the owner. The privacy page also names the 180-day cookie from PR #27. Other browsers that
are still signed in are signed out. The demo account can't be deleted, because its password is public.

## Decided: deletion requests by email

Students and teachers write to triverga.tech@gmail.com instead of the public issues page. The team should check with
the class teacher before deleting a student's data, because anyone can send that email.

## Waiting for your decision

1. Deleting a teacher also affects a whole class, so that needs its own rules first.

## Tests

`ProblemPhotoTest` and `PrivacyPageTest`. There is no migration.
