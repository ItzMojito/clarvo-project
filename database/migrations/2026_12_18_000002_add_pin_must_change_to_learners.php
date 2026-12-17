<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ditandai true setelah guru mereset PIN: PIN sementara hanya berlaku sampai pelajar membuat PIN sendiri.
        Schema::table('learners', function (Blueprint $table) {
            $table->boolean('pin_must_change')->default(false)->after('pin_hash');
        });
    }

    public function down(): void
    {
        Schema::table('learners', function (Blueprint $table) {
            $table->dropColumn('pin_must_change');
        });
    }
};
