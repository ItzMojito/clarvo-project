<?php

use App\Services\Tuntas\TuntasAuthService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kelas dimiliki satu guru; pelajar bergabung lewat kode gabung buatan sistem, bukan nama kelas bebas.
        Schema::create('classrooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 50);
            $table->string('join_code', 12)->unique();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::table('learners', function (Blueprint $table) {
            $table->foreignId('classroom_id')->nullable()->after('class_name')->constrained('classrooms')->nullOnDelete();
        });

        // Guru yang sudah ada mendapat kelas berisi pelajar yang memang sudah tampil di dasbornya sebelum perbaikan ini.
        // Guru demo dilewati: kelasnya dibuat seeder, supaya pelajar sungguhan bernama kelas X-2 tidak ikut terbuka.
        $teachers = DB::table('users')
            ->where('role', 'teacher')
            ->where('email', '!=', TuntasAuthService::DEMO_TEACHER_EMAIL)
            ->orderBy('id')
            ->get(['id', 'class_name']);

        foreach ($teachers as $teacher) {
            $name = $teacher->class_name ?: 'Class X-2';
            $classroomId = DB::table('classrooms')->insertGetId([
                'teacher_user_id' => $teacher->id,
                'name' => $name,
                'join_code' => TuntasAuthService::generateJoinCode(),
                'is_demo' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $variants = TuntasAuthService::classFilterVariants($name);
            DB::table('learners')
                ->whereNull('classroom_id')
                ->where('is_private', false)
                ->whereIn(DB::raw('LOWER(TRIM(class_name))'), $variants)
                ->get(['id', 'class_name'])
                ->filter(fn ($l) => TuntasAuthService::classesMatch($l->class_name, $name))
                ->each(fn ($l) => DB::table('learners')->where('id', $l->id)->update(['classroom_id' => $classroomId]));
        }
    }

    public function down(): void
    {
        Schema::table('learners', function (Blueprint $table) {
            $table->dropConstrainedForeignId('classroom_id');
        });

        Schema::dropIfExists('classrooms');
    }
};
