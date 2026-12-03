<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Transcript of marks (relevé de notes), admin-only, stored per issued certificate. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('issued_certificates', function (Blueprint $table) {
            $table->longText('transcript')->nullable()->after('serial');
        });
    }

    public function down(): void
    {
        Schema::table('issued_certificates', fn (Blueprint $t) => $t->dropColumn('transcript'));
    }
};
