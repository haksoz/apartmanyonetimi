<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('document_key')->unique();
            $table->string('title');
            $table->longText('body')->nullable();
            $table->text('change_note')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });
        Schema::create('contract_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_document_version_id')->unique()->constrained()->restrictOnDelete();
            $table->text('change_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Preserve all existing publication and acceptance IDs. Only add management records.
        foreach ([
            'membership' => 'Üyelik sözleşmesi',
            'distance_sales' => 'Mesafeli satış sözleşmesi',
            'pre_information' => 'Ön bilgilendirme formu',
            'resident_data' => 'Kat maliki ve kiracı verileri bildirimi',
            'privacy' => 'Gizlilik ve KVKK aydınlatması',
        ] as $key => $title) {
            $current = DB::table('legal_document_versions')->where('document_key', $key)
                ->orderByDesc('published_at')->orderByDesc('id')->first();
            $id = DB::table('contracts')->insertGetId([
                'document_key' => $key, 'title' => $current?->title ?? $title,
                'body' => $current?->body, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('legal_document_versions')->where('document_key', $key)->orderBy('id')
                ->chunkById(100, function ($versions) use ($id) {
                    foreach ($versions as $version) {
                        DB::table('contract_versions')->insert([
                            'contract_id' => $id, 'legal_document_version_id' => $version->id,
                            'change_note' => 'Önceki altyapıdan alınan sürüm',
                            'created_at' => $version->created_at, 'updated_at' => $version->updated_at,
                        ]);
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_versions');
        Schema::dropIfExists('contracts');
    }
};
