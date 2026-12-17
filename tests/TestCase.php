<?php

namespace Tests;

use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\ClassDemoSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    /**
     * Membuat kelas milik guru baru tanpa login, lalu mengembalikan kode gabungnya untuk pendaftaran pelajar.
     */
    protected function classJoinCode(string $className = 'Class 10A'): string
    {
        $teacherId = DB::table('users')->insertGetId([
            'name' => 'Guru Uji',
            'email' => 'guru-'.Str::lower(Str::random(8)).'@sekolah.sch.id',
            'password' => Hash::make('gurupass123'),
            'role' => 'teacher',
            'class_name' => $className,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $code = TuntasAuthService::generateJoinCode();
        DB::table('classrooms')->insert([
            'teacher_user_id' => $teacherId,
            'name' => $className,
            'join_code' => $code,
            'is_demo' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $code;
    }

    /**
     * Memasukkan pelajar yang dibuat lewat startSession ke kelas demo, seperti data demo bawaan.
     */
    protected function placeInDemoClass(string ...$codes): void
    {
        DB::table('learners')->whereIn('code', $codes)->update([
            'classroom_id' => DB::table('classrooms')->where('join_code', ClassDemoSeeder::DEMO_JOIN_CODE)->value('id'),
        ]);
    }
}
