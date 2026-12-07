<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // SHA-256 del token en hexadecimal: el token nunca se guarda.
            $table->char('token_hash', 64)->unique();
            // De una cotización o de una orden (una de las dos).
            $table->foreignUuid('quote_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('work_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->dateTime('created_at');
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('revoked_at')->nullable();

            $table->index(['quote_id', 'created_at']);
            $table->index(['work_order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_links');
    }
};
