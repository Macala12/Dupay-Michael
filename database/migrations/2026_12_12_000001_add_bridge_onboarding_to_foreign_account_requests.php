<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('foreign_account_requests', function (Blueprint $table) {
            $table->string('bridge_customer_id')->nullable()->index();
            $table->string('bridge_customer_status')->nullable();
            $table->string('bridge_agreement_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('foreign_account_requests', function (Blueprint $table) {
            $table->dropIndex(['bridge_customer_id']);
            $table->dropColumn(['bridge_customer_id', 'bridge_customer_status', 'bridge_agreement_id']);
        });
    }
};
