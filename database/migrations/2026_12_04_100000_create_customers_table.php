<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 150);
            $table->string('phone', 10)->nullable();
            $table->string('whatsapp', 10)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('notes')->nullable();
            $table->string('tax_id', 13)->nullable();
            $table->string('legal_name', 200)->nullable();
            $table->char('tax_regime', 3)->nullable();
            $table->char('tax_zip', 5)->nullable();
            $table->string('cfdi_use', 4)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('name');
            $table->index('phone');
            $table->index('whatsapp');
            $table->index('tax_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
