<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * The public ticket page used to live at /bookings/{ref}. Refs are
     * sequential (BK-001, BK-002, ...), so anyone could walk them and read
     * every applicant's name, ID, email, phone and student list. The page now
     * answers to this random token instead; the ref stays as the
     * human-readable number on the ticket and in the admin panel.
     *
     * Nullable only so existing rows can be filled in below; Booking's
     * creating hook gives every new row one.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('access_token', 64)->nullable()->after('ref')
                ->comment('Random secret in the public ticket URL; see Booking::booted()');
        });

        DB::table('bookings')->whereNull('access_token')->orderBy('id')->select('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('bookings')->where('id', $row->id)
                        ->update(['access_token' => Str::random(40)]);
                }
            });

        Schema::table('bookings', function (Blueprint $table) {
            $table->unique('access_token');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['access_token']);
            $table->dropColumn('access_token');
        });
    }
};
