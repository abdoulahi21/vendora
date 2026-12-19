<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->char('country_code', 2)->default('SN')->after('currency');
            $table->string('business_name')->nullable()->after('name');
            $table->string('ninea', 50)->nullable()->after('business_name');
            $table->string('rccm', 100)->nullable()->after('ninea');
            $table->text('address')->nullable()->after('rccm');
            $table->string('phone', 40)->nullable()->after('address');
            $table->string('email')->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn([
                'country_code',
                'business_name',
                'ninea',
                'rccm',
                'address',
                'phone',
                'email',
            ]);
        });
    }
};
