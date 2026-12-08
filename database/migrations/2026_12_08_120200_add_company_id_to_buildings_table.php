<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE buildings ADD COLUMN company_id INTEGER REFERENCES companies(id) ON DELETE SET NULL');
            Schema::table('buildings', function (Blueprint $table): void {
                $table->index('company_id');
            });

            return;
        }

        Schema::table('buildings', function (Blueprint $table): void {
            $table->foreignId('company_id')->nullable()->index()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('buildings', function (Blueprint $table): void {
                $table->dropIndex(['company_id']);
            });
            DB::statement('ALTER TABLE buildings DROP COLUMN company_id');

            return;
        }

        Schema::table('buildings', function (Blueprint $table): void {
            $table->dropForeign(['company_id']);
            $table->dropIndex(['company_id']);
            $table->dropColumn('company_id');
        });
    }
};
