<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('foreign_account_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('foreign_account_requests', 'account_id')) {
                $table->string('account_id')->nullable()->index()->after('status');
            }
            if (!Schema::hasColumn('foreign_account_requests', 'account_number')) {
                $table->string('account_number')->nullable()->after('account_id');
            }
            if (!Schema::hasColumn('foreign_account_requests', 'bank_name')) {
                $table->string('bank_name')->nullable()->after('account_number');
            }
        });
    }

    public function down(): void
    {
        Schema::table('foreign_account_requests', function (Blueprint $table) {
            foreach (['account_id', 'account_number', 'bank_name'] as $column) {
                if (Schema::hasColumn('foreign_account_requests', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
