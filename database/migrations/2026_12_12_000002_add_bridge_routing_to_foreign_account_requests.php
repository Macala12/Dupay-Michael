<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('foreign_account_requests', function (Blueprint $table) {
            $table->string('bridge_bank_routing_number', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('foreign_account_requests', function (Blueprint $table) {
            $table->dropColumn('bridge_bank_routing_number');
        });
    }
};
