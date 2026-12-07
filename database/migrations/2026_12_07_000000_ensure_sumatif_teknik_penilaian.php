<?php

use App\Models\TeknikPenilaian;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        TeknikPenilaian::ensureSumatifDefaults();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Intentionally left blank to avoid removing active assessment type references.
    }
};
