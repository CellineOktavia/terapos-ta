<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discount_settings', function (Blueprint $table): void {
            $table->string('nama_kebijakan')->default('Diskon Reguler');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::table('discount_settings')
            ->whereNull('nama_kebijakan')
            ->update(['nama_kebijakan' => 'Diskon Reguler']);

        Schema::create('discount_setting_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('discount_setting_id')
                ->constrained('discount_settings', 'id', 'dsh_discount_fk')
                ->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('jenis_perubahan', 40);
            $table->json('data_sebelum')->nullable();
            $table->json('data_sesudah');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['discount_setting_id', 'created_at'], 'dsh_discount_created_idx');
        });

        Schema::table('penjualans', function (Blueprint $table): void {
            $table->foreignId('discount_setting_id')
                ->nullable()
                ->constrained('discount_settings')
                ->nullOnDelete();
            $table->string('diskon_nama_kebijakan')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('penjualans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('discount_setting_id');
            $table->dropColumn('diskon_nama_kebijakan');
        });

        Schema::dropIfExists('discount_setting_histories');

        Schema::table('discount_settings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('nama_kebijakan');
        });
    }
};