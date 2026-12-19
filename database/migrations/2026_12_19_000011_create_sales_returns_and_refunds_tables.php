<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->unique(['store_id', 'id']);
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('sale_id');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('return_number');
            $table->string('reason')->nullable();
            $table->boolean('restocked')->default(true);
            $table->decimal('total', 12, 2);
            $table->timestamps();
            $table->unique(['store_id', 'id']);
            $table->unique(['store_id', 'return_number']);
            $table->foreign(['store_id', 'sale_id'])
                ->references(['store_id', 'id'])
                ->on('sales')
                ->cascadeOnDelete();
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('sale_return_id');
            $table->unsignedBigInteger('sale_item_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->string('product_name');
            $table->string('variant_name')->nullable();
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('line_total', 12, 2);
            $table->timestamps();
            $table->foreign(['store_id', 'sale_return_id'])
                ->references(['store_id', 'id'])
                ->on('sale_returns')
                ->cascadeOnDelete();
            $table->foreign(['store_id', 'sale_item_id'])
                ->references(['store_id', 'id'])
                ->on('sale_items')
                ->restrictOnDelete();
            $table->foreign(['store_id', 'product_variant_id'])
                ->references(['store_id', 'id'])
                ->on('product_variants')
                ->restrictOnDelete();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('sale_return_id');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('method');
            $table->decimal('amount', 12, 2);
            $table->string('reference')->nullable();
            $table->timestamp('refunded_at')->useCurrent();
            $table->timestamps();
            $table->foreign(['store_id', 'sale_id'])
                ->references(['store_id', 'id'])
                ->on('sales')
                ->cascadeOnDelete();
            $table->foreign(['store_id', 'sale_return_id'])
                ->references(['store_id', 'id'])
                ->on('sale_returns')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('sale_return_items');
        Schema::dropIfExists('sale_returns');

        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropUnique(['store_id', 'id']);
        });
    }
};
