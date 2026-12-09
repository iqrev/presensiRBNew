<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Terisi saat karyawan mencapai batas terlambat per bulan; presensi ditolak sampai admin membuka blokir.
            $table->timestamp('late_blocked_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('late_blocked_at');
        });
    }
};
