# A. Class join codes

Part of the December 2026 security pass. Each fix is in its own PR so you can merge or reject it on its own.
This PR closes two findings from the app audit.

## A1. Anyone could become a class's teacher

**Problem.** `registerTeacher` accepted any class name, and the teacher dashboard showed every learner whose
`class_name` matched it (`TuntasAuthService.php:183`, `⚡teacher.blade.php:117`). There was no invite and no check
that the person teaches that class.

**How it could be used.** A stranger signs up as a teacher with class `10A`, opens `/teacher` and sees every student
in 10A: their codes, the problems they're on, their weakest concepts and the help flags. With those codes they could
also sign in as any student who has no PIN (that part is fixed in PR B).

**What changed.**

- New `classrooms` table: each class belongs to one teacher and has a 6-character join code
  (no `0`, `O`, `1` or `I`, so it reads cleanly when dictated in class).
- Teacher sign-up creates the classroom and its code. The dashboard shows the code so the teacher can share it.
- Student sign-up needs the join code. A plain class name no longer gets a student into a class.
- The dashboard lists only learners whose `classroom_id` belongs to the signed-in teacher. Matching on class name is gone.
- Student sign-in still accepts the class name or the join code, so nobody who is already registered gets locked out.

## A2. The public demo teacher could see real students

**Problem.** The demo teacher (`guru@tuntas.local`, Class X-2) has its password in the code, and the dashboard matched
classes by name. Any real student who registered into a class called X-2 showed up on that public dashboard.

**What changed.**

- The demo class is a classroom marked `is_demo` with the fixed code `DEMOX2`.
  It holds only the seeded learners S01 to S05 (and S06 from `clarvo:demo-reset`).
- Registering a new student with the demo code is refused.
- Because the dashboard no longer matches by name, real X-2 students never reach the demo dashboard.

## Migration and existing data

`2026_12_18_000001_create_classrooms_and_join_codes`:

- creates `classrooms` and adds `learners.classroom_id`;
- gives every existing teacher (except the demo one) a classroom named after their old class, with a new join code;
- links existing learners whose class name matches that teacher's class, so each teacher keeps exactly what they could
  already see. Nobody gains access they didn't have before.

Things to check before you deploy:

1. **Who owns which class after migrating.** If two teachers registered the same class name, the one with the lower user
   id gets the learners. If someone registered as a fake teacher for a real class before this fix, they keep that class.
   Run this on production first and delete any teacher accounts you don't recognise:
   `select id, name, email, class_name, created_at from users where role = 'teacher';`
2. **Learners without a teacher** keep `classroom_id = null`. They can still sign in, and they don't appear on any
   dashboard until a teacher links them.

## UI changes

- Landing page, student form: the field reads "Kode gabung kelas" when signing up, and "Kode gabung atau nama kelas"
  when signing in. It no longer comes pre-filled with "Class 10A".
- Teacher dashboard header: one row per class, with the class name, the join code and a short line on how students use it.

## Tests

New file `tests/Feature/ClassJoinCodeTest.php` (6 tests, written before the fix and failing on `main`):

- a teacher sees their join code, and a student who joins with it shows up on their dashboard;
- a second teacher who registers the same class name sees none of the first teacher's students;
- registering with a class name or an unknown code is refused;
- the demo class refuses new students and doesn't show a learner who only shares the X-2 name;
- students can still sign in with the class name or the join code;
- the migration gives an existing teacher their class and learners, and skips the demo teacher.

Updated tests that encoded the old behaviour (a new teacher seeing learners by class name):
`RoleAuthAndLandingTest`, `SecurityHardeningTest`, `KawungUiTest`, `MultiTopicSupportAndOnboardingTest`.
They now register students with a join code, using the helpers `classJoinCode()` and `placeInDemoClass()` in
`tests/TestCase.php`.

Full suite: 96 passed.
