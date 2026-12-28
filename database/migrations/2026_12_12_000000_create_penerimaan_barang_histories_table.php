<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penerimaan_barangs', function (Blueprint $table): void {
            $table->unsignedInteger('edit_version')->default(0);
        });

        Schema::create('penerimaan_barang_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('penerimaan_barang_id')
                ->constrained('penerimaan_barangs', 'id', 'pbh_penerimaan_fk')
                ->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('data_sebelum');
            $table->json('data_sesudah');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['penerimaan_barang_id', 'created_at'], 'pbh_penerimaan_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penerimaan_barang_histories');

        Schema::table('penerimaan_barangs', function (Blueprint $table): void {
            $table->dropColumn('edit_version');
        });
    }
};