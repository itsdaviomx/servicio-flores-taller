<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Último folio usado por serie ("quotes-2026"): ver DocumentSequence.
        Schema::create('document_sequences', function (Blueprint $table): void {
            $table->string('series', 40)->primary();
            $table->unsignedInteger('last_value');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
    }
};
