<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('fulfillment_status')->nullable()->after('status');
            $table->string('fulfillment_method')->nullable()->after('fulfillment_status');
            $table->text('fulfillment_details')->nullable()->after('fulfillment_method');
            $table->string('fulfillment_reference')->nullable()->after('fulfillment_details');
            $table->timestamp('fulfilled_at')->nullable()->after('fulfillment_reference');
            $table->index(['store_id', 'type', 'fulfillment_status']);
        });

        DB::table('sales')
            ->where('type', 'order')
            ->update(['fulfillment_status' => 'pending']);
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['store_id', 'type', 'fulfillment_status']);
            $table->dropColumn([
                'fulfillment_status',
                'fulfillment_method',
                'fulfillment_details',
                'fulfillment_reference',
                'fulfilled_at',
            ]);
        });
    }
};
