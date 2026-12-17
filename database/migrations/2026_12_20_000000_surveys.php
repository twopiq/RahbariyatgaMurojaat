<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surveys', function (Blueprint $t) {
            $t->id();
            $t->string('audience', 10);                 // staff | student | parent
            $t->text('title');                          // json {uz,oz,ru,en}
            $t->boolean('anonymous')->default(false);   // admin tanlaydi: anonim so'rovnomada F.I.Sh./telefon so'ralmaydi
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('survey_questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('survey_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('position')->default(0);
            $t->string('type', 10);                     // single | multi
            $t->text('text');                           // json {uz,oz,ru,en}
            $t->text('options');                        // json [{uz,oz,ru,en}, ...]
            $t->boolean('other')->default(true);        // «Boshqa» (erkin matn)
            $t->timestamps();
        });
        Schema::create('survey_responses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('survey_id')->constrained()->cascadeOnDelete();
            $t->foreignId('applicant_id')->nullable();
            $t->string('name', 80)->nullable();
            $t->string('phone', 20)->nullable();
            $t->text('answers');                        // json {question_id: {opts:[index...], other:"matn"}}
            $t->string('lang', 2)->nullable();
            $t->string('source_qr', 40)->nullable();
            $t->timestamps();
            $t->index(['survey_id', 'phone']);
        });

        // Namunadagi uchta so'rovnoma (tm.edu.uz «Ta'lim ovozi»): admin panelda tahrirlash mumkin
        $data = json_decode(file_get_contents(database_path('data/surveys.json')), true);
        foreach ($data as $s) {
            $id = DB::table('surveys')->insertGetId(['audience' => $s['audience'], 'title' => json_encode($s['title'], JSON_UNESCAPED_UNICODE),
                'anonymous' => $s['anonymous'], 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($s['questions'] as $i => $q) {
                DB::table('survey_questions')->insert(['survey_id' => $id, 'position' => $i + 1, 'type' => $q['type'],
                    'text' => json_encode($q['text'], JSON_UNESCAPED_UNICODE), 'options' => json_encode($q['options'], JSON_UNESCAPED_UNICODE),
                    'other' => $q['other'], 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_responses');
        Schema::dropIfExists('survey_questions');
        Schema::dropIfExists('surveys');
    }
};
