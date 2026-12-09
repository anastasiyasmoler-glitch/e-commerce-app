<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE stock_reservations ADD CONSTRAINT stock_reservations_quantity_positive CHECK (quantity > 0)');
        DB::statement("ALTER TABLE stock_reservations ADD CONSTRAINT stock_reservations_status_valid CHECK (status IN ('active', 'released', 'committed'))");
        DB::statement('ALTER TABLE stocks ADD CONSTRAINT stocks_quantity_non_negative CHECK (quantity >= 0)');
        DB::statement('ALTER TABLE stocks ADD CONSTRAINT stocks_reserved_non_negative CHECK (reserved >= 0)');
        DB::statement('ALTER TABLE stocks ADD CONSTRAINT stocks_reserved_lte_quantity CHECK (reserved <= quantity)');
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE stock_reservations DROP CONSTRAINT IF EXISTS stock_reservations_quantity_positive');
        DB::statement('ALTER TABLE stock_reservations DROP CONSTRAINT IF EXISTS stock_reservations_status_valid');
        DB::statement('ALTER TABLE stocks DROP CONSTRAINT IF EXISTS stocks_quantity_non_negative');
        DB::statement('ALTER TABLE stocks DROP CONSTRAINT IF EXISTS stocks_reserved_non_negative');
        DB::statement('ALTER TABLE stocks DROP CONSTRAINT IF EXISTS stocks_reserved_lte_quantity');
    }
};
