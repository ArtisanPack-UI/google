<?php

declare( strict_types=1 );

use ArtisanPackUI\Google\Models\GoogleConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses( RefreshDatabase::class );

it( 'isExpired() does not mutate the stored expires_at attribute', function (): void {
    $connection = GoogleConnection::create( [
        'user_id'    => 1,
        'expires_at' => now()->addHour(),
        'status'     => GoogleConnection::STATUS_CONNECTED,
    ] );

    // Snapshot AFTER create so we compare against the cast-normalized value.
    $baseline = $connection->expires_at->copy();

    // Call isExpired repeatedly; each call must not shift the attribute.
    $connection->isExpired();
    $connection->isExpired();
    $connection->isExpired();

    expect( $connection->expires_at->equalTo( $baseline ) )->toBeTrue();
} );

it( 'rejects mass-assignment of columns outside the fillable allowlist', function (): void {
    $connection = new GoogleConnection();
    $connection->fill( [
        'user_id'          => 1,
        'access_token'     => 'a',
        'not_a_real_field' => 'ignored',
    ] );

    expect( $connection->getAttribute( 'not_a_real_field' ) )->toBeNull();
    expect( $connection->access_token )->toBe( 'a' );
} );

it( 'leaves the tokens out of arrays and JSON', function (): void {
    $connection = GoogleConnection::create( [
        'user_id'       => 1,
        'email'         => 'jane@example.com',
        'access_token'  => 'secret-access',
        'refresh_token' => 'secret-refresh',
        'status'        => GoogleConnection::STATUS_CONNECTED,
    ] );

    expect( $connection->toArray() )
        ->not->toHaveKeys( [ 'access_token', 'refresh_token' ] )
        ->toHaveKey( 'email' );
    expect( $connection->toJson() )->not->toContain( 'secret-' );
    expect( $connection->access_token )->toBe( 'secret-access' );
} );

it( 'deletes the stored tokens when it is marked disconnected', function (): void {
    $connection = GoogleConnection::create( [
        'user_id'       => 1,
        'email'         => 'jane@example.com',
        'access_token'  => 'a',
        'refresh_token' => 'r',
        'expires_at'    => now()->addHour(),
        'status'        => GoogleConnection::STATUS_CONNECTED,
    ] );

    $connection->markDisconnected( 'Testing.' );

    $raw = DB::table( 'google_connections' )->where( 'id', $connection->id )->first();

    expect( $raw->status )->toBe( GoogleConnection::STATUS_DISCONNECTED );
    expect( $raw->disconnect_reason )->toBe( 'Testing.' );
    expect( $raw->access_token )->toBeNull();
    expect( $raw->refresh_token )->toBeNull();
    expect( $raw->expires_at )->toBeNull();
    expect( $raw->email )->toBe( 'jane@example.com' );
} );

it( 'clears tokens of earlier disconnected connections in the migration, and only those', function (): void {
    foreach ( [ 1 => GoogleConnection::STATUS_DISCONNECTED, 2 => GoogleConnection::STATUS_CONNECTED ] as $userId => $status ) {
        GoogleConnection::create( [
            'user_id'       => $userId,
            'access_token'  => 'a',
            'refresh_token' => 'r',
            'expires_at'    => now()->addHour(),
            'status'        => $status,
        ] );
    }

    $migration = require __DIR__ . '/../../../database/migrations/2026_12_31_000000_clear_tokens_of_disconnected_google_connections.php';
    $migration->up();

    $disconnected = GoogleConnection::query()->where( 'user_id', 1 )->firstOrFail();
    $connected    = GoogleConnection::query()->where( 'user_id', 2 )->firstOrFail();

    expect( $disconnected->access_token )->toBeNull();
    expect( $disconnected->refresh_token )->toBeNull();
    expect( $disconnected->expires_at )->toBeNull();
    expect( $connected->access_token )->toBe( 'a' );
    expect( $connected->refresh_token )->toBe( 'r' );
} );
