<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Certificates and diplomas are registered separately, each with a chosen design. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('issued_certificates', function (Blueprint $table) {
            $table->string('kind', 20)->default('certificate')->after('code')->index(); // certificate | diploma
            $table->string('design_id', 40)->nullable()->after('template');
        });
    }

    public function down(): void
    {
        Schema::table('issued_certificates', fn (Blueprint $t) => $t->dropColumn(['kind', 'design_id']));
    }
};
