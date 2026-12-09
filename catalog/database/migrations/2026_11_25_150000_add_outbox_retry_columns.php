<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbox_messages', function (Blueprint $table) {
            $table->unsignedInteger('attempts')->default(0)->after('published_at');
            $table->timestamp('locked_until')->nullable()->after('attempts');
            $table->text('last_error')->nullable()->after('locked_until');
            $table->timestamp('dead_at')->nullable()->after('last_error');

            $table->index('locked_until');
        });
    }

    public function down(): void
    {
        Schema::table('outbox_messages', function (Blueprint $table) {
            $table->dropIndex(['locked_until']);
            $table->dropColumn(['attempts', 'locked_until', 'last_error', 'dead_at']);
        });
    }
};
