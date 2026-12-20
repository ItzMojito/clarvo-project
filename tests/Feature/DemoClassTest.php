<?php

namespace Tests\Feature;

use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\ClassDemoSeeder;
use Database\Seeders\QuadraticCurriculumSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoClassTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(QuadraticCurriculumSeeder::class);
    }

    public function test_demo_seeding_leaves_a_real_student_with_the_same_code_alone(): void
    {
        $auth = app(TuntasAuthService::class);
        $joinCode = $this->classJoinCode('Class X-2');
        $auth->registerStudent($joinCode, 'S03', '4821');
        $before = DB::table('learners')->where('code', 'S03')->first();

        $this->seed(ClassDemoSeeder::class);
        $this->seed(ClassDemoSeeder::class);

        $this->assertEquals($before, DB::table('learners')->where('code', 'S03')->first());
        $this->assertSame(0, DB::table('learning_sessions')->where('learner_id', $before->id)->count());
        $this->assertTrue($auth->loginStudent('Class X-2', 'S02', ClassDemoSeeder::DEMO_STUDENT_PIN)['ok']);
    }

    public function test_demo_seeding_on_every_start_never_takes_a_real_student_without_a_class(): void
    {
        DB::table('learners')->insert([
            'code' => 'S03', 'class_name' => 'Class X-2', 'is_private' => false, 'pin_hash' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->seed(ClassDemoSeeder::class);
        $this->seed(ClassDemoSeeder::class);

        $this->assertDatabaseHas('learners', ['code' => 'S03', 'classroom_id' => null, 'pin_hash' => null]);
    }

    public function test_demo_learners_from_before_join_codes_still_move_into_the_demo_class(): void
    {
        $this->seed(ClassDemoSeeder::class);
        DB::table('learners')->where('code', 'S01')->update(['classroom_id' => null, 'pin_hash' => null]);
        DB::table('classrooms')->delete();

        $this->seed(ClassDemoSeeder::class);

        $demoClassId = DB::table('classrooms')->where('join_code', ClassDemoSeeder::DEMO_JOIN_CODE)->value('id');
        $this->assertEquals($demoClassId, DB::table('learners')->where('code', 'S01')->value('classroom_id'));
    }

    public function test_demo_student_pins_cannot_be_reset(): void
    {
        $this->seed(ClassDemoSeeder::class);
        $auth = app(TuntasAuthService::class);
        $auth->loginTeacher(TuntasAuthService::DEMO_TEACHER_EMAIL, 'tuntas123');

        $res = $auth->resetStudentPin((int) DB::table('learners')->where('code', 'S02')->value('id'));

        $this->assertFalse($res['ok']);
        $auth->logout();
        $this->assertTrue($auth->loginStudent('Class X-2', 'S02', ClassDemoSeeder::DEMO_STUDENT_PIN)['ok']);
    }

    public function test_seeding_again_clears_a_pending_pin_change(): void
    {
        $this->seed(ClassDemoSeeder::class);
        DB::table('learners')->where('code', 'S02')->update(['pin_must_change' => true]);

        $this->seed(ClassDemoSeeder::class);

        $res = app(TuntasAuthService::class)->loginStudent('Class X-2', 'S02', ClassDemoSeeder::DEMO_STUDENT_PIN);
        $this->assertFalse($res['auth']['needs_pin']);
    }
}
