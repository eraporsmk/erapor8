<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengajar_pkl', function (Blueprint $table) {
            $table->foreignUuid('pembelajaran_id')->constrained('pembelajaran', 'pembelajaran_id')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignUuid('guru_id')->constrained('guru', 'guru_id')->cascadeOnUpdate()->cascadeOnDelete();
            $table->primary(['pembelajaran_id', 'guru_id']);
            $table->index('guru_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajar_pkl');
    }
};
