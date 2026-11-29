<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Identity fields printed on the certificate (never shown on the public verification page). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('issued_certificates', function (Blueprint $table) {
            $table->string('holder_name_ar', 190)->nullable()->after('holder_name');
            $table->string('id_number', 40)->nullable()->after('holder_name_ar');   // CIN / passport
            $table->date('birth_date')->nullable()->after('id_number');
            $table->string('period', 40)->nullable()->after('duration');           // e.g. 2024/2026
            $table->string('serial', 40)->nullable()->after('period');             // printed N° (defaults to the code)
        });
    }

    public function down(): void
    {
        Schema::table('issued_certificates', fn (Blueprint $t) => $t->dropColumn(['holder_name_ar', 'id_number', 'birth_date', 'period', 'serial']));
    }
};
