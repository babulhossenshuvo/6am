<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Delete existing entries to prevent ID conflicts and ensure fresh start with valid UUIDs
        DB::table('addon_settings')->whereIn('key_name', ['nagad', 'upay', 'aamarpay'])->delete();

        // Insert Nagad configuration
        DB::table('addon_settings')->insert([
            'id' => \Illuminate\Support\Str::uuid(),
            'key_name' => 'nagad',
            'live_values' => json_encode([
                'merchant_id' => '',
                'merchant_number' => '',
                'public_key' => '',
                'private_key' => '',
            ]),
            'test_values' => json_encode([
                'merchant_id' => '683002007104225',
                'merchant_number' => '01711428801',
                'public_key' => 'MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAiD7WN9QVlwqIXVTjNPLsPQj2Vo4QJx9F0Y4RHnKKvnW8JmJTPbVPKMVGPPEqLnPkKvnW8JmJTPbVPKMVGPPEqLnPkKvnW8JmJTPbVPKMVGPPEqLnPk',
                'private_key' => 'MIIEvgIBADANBgkqhkiG9w0BAQEFAASCBKgwggSkAgEAAoIBAQCIP9Y31BWXCohdVOM08uw9CPZWjhAnH0XRjhEecoa+dbwmYlM9tU8oxUY88Souc+Qq+dbwmYlM9tU8oxUY88Souc+Qq+dbwmYlM9tU8oxUY88Souc+Q',
            ]),
            'settings_type' => 'payment_config',
            'mode' => 'test',
            'is_active' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Insert Upay configuration
        DB::table('addon_settings')->insert([
            'id' => \Illuminate\Support\Str::uuid(),
            'key_name' => 'upay',
            'live_values' => json_encode([
                'merchant_id' => '',
                'merchant_key' => '',
                'merchant_name' => '',
                'merchant_code' => '',
                'merchant_mobile' => '',
                'merchant_city' => '',
                'merchant_category_code' => '',
            ]),
            'test_values' => json_encode([
                'merchant_id' => 'test_merchant',
                'merchant_key' => 'test_key_123456',
                'merchant_name' => 'Test Merchant',
                'merchant_code' => 'TESTMERCHANT',
                'merchant_mobile' => '01700000000',
                'merchant_city' => 'Dhaka',
                'merchant_category_code' => '1234',
            ]),
            'settings_type' => 'payment_config',
            'mode' => 'test',
            'is_active' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Insert Aamarpay configuration
        DB::table('addon_settings')->insert([
            'id' => \Illuminate\Support\Str::uuid(),
            'key_name' => 'aamarpay',
            'live_values' => json_encode([
                'store_id' => '',
                'signature_key' => '',
            ]),
            'test_values' => json_encode([
                'store_id' => 'aamarpaytest',
                'signature_key' => 'dbb74894e82415a2f7ff0ec3a97e4183',
            ]),
            'settings_type' => 'payment_config',
            'mode' => 'test',
            'is_active' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Update existing Bkash if needed
        DB::table('addon_settings')
            ->where('key_name', 'bkash')
            ->where('settings_type', 'payment_config')
            ->update([
                'updated_at' => now(),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('addon_settings')
            ->whereIn('key_name', ['nagad', 'upay', 'aamarpay'])
            ->where('settings_type', 'payment_config')
            ->delete();
    }
};
