<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('petas', function (Blueprint $table) {
            $table->id();
            $table->string('nama_peta'); // Untuk menyimpan judul peta yang diketik user
            $table->string('nama_file_zip'); // Menyimpan nama file zip yang diupload
            $table->string('nama_tabel_postgis')->nullable(); // Menyimpan nama tabel hasil pecahan di PostGIS nanti
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('petas');
    }
};
