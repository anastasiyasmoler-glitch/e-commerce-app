<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_idempotency_keys', function (Blueprint $table) {
            $table->char('request_fingerprint', 64)->nullable()->after('idempotency_key_hash');
        });
    }

    public function down(): void
    {
        Schema::table('order_idempotency_keys', function (Blueprint $table) {
            $table->dropColumn('request_fingerprint');
        });
    }
};
