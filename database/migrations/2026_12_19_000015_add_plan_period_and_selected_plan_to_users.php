<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->string('period_unit')->default('month');
            $table->unsignedSmallInteger('period_count')->default(1);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('selected_subscription_plan_id')
                ->nullable()
                ->constrained('subscription_plans')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('selected_subscription_plan_id');
        });

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropColumn(['period_unit', 'period_count']);
        });
    }
};
