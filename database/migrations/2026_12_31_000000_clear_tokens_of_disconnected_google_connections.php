<?php

declare( strict_types=1 );

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Clear the tokens that connections kept when they were disconnected
     * before 1.3.1. Reconnecting always stores new ones.
     */
    public function up(): void
    {
        DB::table( 'google_connections' )
            ->where( 'status', 'disconnected' )
            ->update( [
                'access_token'  => null,
                'refresh_token' => null,
                'expires_at'    => null,
            ] );
    }

    /**
     * The cleared tokens can't be brought back.
     */
    public function down(): void
    {
    }
};
