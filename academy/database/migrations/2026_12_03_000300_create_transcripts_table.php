<?php

use App\Support\Transcript;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Transcripts (relevés de notes) become their own admin-only records: linked to an issued
 * certificate, a student account, or just a name. Existing grades stored on
 * issued_certificates.transcript are copied over (the old column is kept, unused).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transcripts', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->unique();
            $table->foreignId('issued_certificate_id')->nullable()->constrained('issued_certificates')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('holder_name', 190);
            $table->string('specialty', 190)->nullable();
            $table->longText('data')->nullable();
            $table->decimal('average', 6, 2)->nullable();
            $table->date('issued_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('holder_name');
        });

        $year = now()->year;
        $n = 0;
        foreach (DB::table('issued_certificates')->whereNotNull('transcript')->orderBy('id')->get() as $c) {
            $data = json_decode((string) $c->transcript, true);
            if (! is_array($data)) {
                continue;
            }
            $n++;
            DB::table('transcripts')->insert([
                'reference' => sprintf('RN-%d-%04d', $year, $n),
                'issued_certificate_id' => $c->id, 'user_id' => $c->user_id,
                'holder_name' => $c->holder_name, 'specialty' => $data['spec'] ?? $c->course_title,
                'data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                'average' => Transcript::averageOf($data),
                'issued_on' => $c->issued_on, 'created_by' => $c->created_by,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('transcripts');
    }
};
