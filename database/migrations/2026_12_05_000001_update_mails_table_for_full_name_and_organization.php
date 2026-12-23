<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('mails', function (Blueprint $table) {
            $table->string('full_name')->nullable()->after('id');
            $table->string('organization')->nullable()->after('full_name');
        });

        DB::table('mails')
            ->select('id', 'first_name', 'last_name')
            ->orderBy('id')
            ->chunk(100, function ($rows) {
                foreach ($rows as $row) {
                    $fullName = trim(implode(' ', array_filter([
                        $row->first_name ?? '',
                        $row->last_name ?? '',
                    ], static fn ($part) => trim((string) $part) !== '')));

                    DB::table('mails')
                        ->where('id', $row->id)
                        ->update([
                            'full_name' => $fullName !== '' ? $fullName : 'Guest',
                        ]);
                }
            });

        Schema::table('mails', function (Blueprint $table) {
            $table->string('full_name')->nullable(false)->change();
            $table->dropColumn(['first_name', 'last_name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('mails', function (Blueprint $table) {
            $table->string('first_name')->nullable()->after('id');
            $table->string('last_name')->nullable()->after('first_name');
        });

        DB::table('mails')
            ->select('id', 'full_name')
            ->orderBy('id')
            ->chunk(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('mails')
                        ->where('id', $row->id)
                        ->update([
                            'first_name' => $row->full_name ?: 'Guest',
                            'last_name' => null,
                        ]);
                }
            });

        Schema::table('mails', function (Blueprint $table) {
            $table->string('first_name')->nullable(false)->change();
            $table->dropColumn(['full_name', 'organization']);
        });
    }
};
