<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Requests can be for a certificate or a diploma; a course says which one it awards. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificate_requests', function (Blueprint $table) {
            $table->string('kind', 20)->default('certificate')->after('course_id')->index();
        });
        Schema::table('courses', function (Blueprint $table) {
            $table->string('award_kind', 20)->default('certificate');
        });
    }

    public function down(): void
    {
        Schema::table('certificate_requests', fn (Blueprint $t) => $t->dropColumn('kind'));
        Schema::table('courses', fn (Blueprint $t) => $t->dropColumn('award_kind'));
    }
};
