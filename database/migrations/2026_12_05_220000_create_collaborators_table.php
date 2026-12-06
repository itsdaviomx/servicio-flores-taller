<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collaborators', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('contact_name', 150);
            $table->string('workshop_name', 150)->nullable();
            $table->string('specialty', 20);
            // 10 dígitos sin formato, como en clientes: se buscan igual como sea que se capturen.
            $table->string('phone', 10)->nullable();
            $table->string('whatsapp', 10)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('maps_url', 500)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('contact_name');
            $table->index('workshop_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collaborators');
    }
};
