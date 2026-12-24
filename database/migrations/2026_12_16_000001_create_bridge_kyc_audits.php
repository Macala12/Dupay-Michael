<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('bridge_kyc_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('foreign_account_request_id')->index();
            $table->string('bridge_customer_id')->nullable();
            $table->unsignedBigInteger('admin_id');
            $table->string('status', 20);
            $table->string('payload_hash', 64)->nullable();
            $table->text('correction_reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('request_id', 100)->nullable();
            $table->timestamp('created_at');
        });
        if (Schema::hasTable('permissions') && !DB::table('permissions')->where('key', 'submit_bridge_kyc')->exists()) {
            DB::table('permissions')->insert([
                'name' => 'Submit Bridge KYC', 'key' => 'submit_bridge_kyc',
                'module_id' => DB::table('permissions')->where('key', 'approve_foreign_account_requests')->value('module_id'),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if (Schema::hasTable('role_permissions') && Schema::hasTable('roles')) {
            $permissionId = DB::table('permissions')->where('key', 'submit_bridge_kyc')->value('id');
            $adminRoleId = DB::table('roles')->where('name', 'Admin')->value('id');
            if ($permissionId && $adminRoleId && !DB::table('role_permissions')->where('role_id', $adminRoleId)->where('permission_id', $permissionId)->exists()) {
                DB::table('role_permissions')->insert(['role_id' => $adminRoleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bridge_kyc_audits');
        if (Schema::hasTable('role_permissions')) {
            DB::table('role_permissions')->where('permission_id', DB::table('permissions')->where('key', 'submit_bridge_kyc')->value('id'))->delete();
        }
        DB::table('permissions')->where('key', 'submit_bridge_kyc')->delete();
    }
};
