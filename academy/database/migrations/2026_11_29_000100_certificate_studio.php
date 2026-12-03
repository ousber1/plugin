<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Private contact fields and per-certificate print options for the official certificate PDF. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('issued_certificates', function (Blueprint $table) {
            $table->string('city', 80)->nullable()->after('course_title');   // private (admin only)
            $table->string('phone', 40)->nullable()->after('city');          // private (admin only)
            $table->string('gender', 1)->default('m')->after('phone');       // m | f | n (title before the name)
            $table->string('duration', 60)->nullable()->after('gender');
            $table->string('lang', 2)->nullable()->after('duration');        // certificate language; null = studio default
            $table->string('cert_type', 20)->nullable()->after('lang');
            $table->string('template', 30)->nullable()->after('cert_type');
        });
    }

    public function down(): void
    {
        Schema::table('issued_certificates', fn (Blueprint $t) => $t->dropColumn(['city', 'phone', 'gender', 'duration', 'lang', 'cert_type', 'template']));
    }
};
