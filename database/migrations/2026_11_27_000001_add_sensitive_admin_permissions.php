<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        foreach ([
            ['name' => 'Manage Transaction Limits', 'key' => 'manage_transaction_limits'],
            ['name' => 'Fund Virtual Cards', 'key' => 'fund_virtual_cards'],
            ['name' => 'Withdraw From Virtual Cards', 'key' => 'withdraw_virtual_cards'],
        ] as $permission) {
            if (!DB::table('permissions')->where('key', $permission['key'])->exists()) {
                DB::table('permissions')->insert([
                    'name' => $permission['name'],
                    'key' => $permission['key'],
                    'module_id' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->whereIn('key', [
                'manage_transaction_limits',
                'fund_virtual_cards',
                'withdraw_virtual_cards',
            ])->delete();
        }
    }
};
