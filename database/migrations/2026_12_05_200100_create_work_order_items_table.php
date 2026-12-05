<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_order_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('work_order_id')->constrained()->cascadeOnDelete();
            // Solo referencia: descripción y precio se copian.
            $table->foreignUuid('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 8, 2);
            $table->decimal('unit_price', 10, 2);
            $table->decimal('amount', 10, 2);
            $table->unsignedSmallInteger('position');

            $table->unique(['work_order_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_items');
    }
};
