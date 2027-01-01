<?php

/**
 * Google connection model.
 *
 * @package    ArtisanPack_UI
 * @subpackage Google
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\Google\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents a single connected Google account for a user.
 *
 * Access and refresh tokens are stored encrypted via Eloquent's
 * `encrypted` cast. Scopes are stored as a JSON array. Status is
 * one of `connected` or `disconnected`.
 *
 * @since 1.0.0
 *
 * @property int    $id
 * @property int    $user_id
 * @property string|null $google_user_id
 * @property string|null $email
 * @property string|null $access_token
 * @property string|null $refresh_token
 * @property string $token_type
 * @property array<int, string>|null $scopes
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property string $status
 * @property string|null $disconnect_reason
 */
class GoogleConnection extends Model
{
    public const STATUS_CONNECTED    = 'connected';

    public const STATUS_DISCONNECTED = 'disconnected';

    protected $table = 'google_connections';

    protected $fillable = [
        'user_id',
        'google_user_id',
        'email',
        'access_token',
        'refresh_token',
        'token_type',
        'scopes',
        'expires_at',
        'status',
        'disconnect_reason',
    ];

    /**
     * The casts decrypt the tokens, so they're kept out of arrays and JSON.
     *
     * @since 1.3.1
     *
     * @var list<string>
     */
    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    /**
     * The user that owns this Google connection.
     *
     * @since 1.0.0
     *
     * @return BelongsTo<Model, self>
     */
    public function user(): BelongsTo
    {
        /** @var class-string<Model> $userModel */
        $userModel = config( 'google.user_model', 'App\\Models\\User' );

        return $this->belongsTo( $userModel, 'user_id' );
    }

    /**
     * Whether the stored access token is expired (or expires within 60s).
     *
     * @since 1.0.0
     */
    public function isExpired(): bool
    {
        if ( null === $this->expires_at ) {
            return true;
        }

        return $this->expires_at->copy()->subSeconds( 60 )->isPast();
    }

    /**
     * Whether the connection is usable for API calls.
     *
     * @since 1.0.0
     */
    public function isConnected(): bool
    {
        return self::STATUS_CONNECTED === $this->status;
    }

    /**
     * The scopes granted by Google to this connection, normalized to a list.
     *
     * @since 1.0.0
     *
     * @return list<string>
     */
    public function grantedScopes(): array
    {
        $scopes = $this->scopes;

        if ( ! is_array( $scopes ) ) {
            return [];
        }

        return array_values( array_map( 'strval', $scopes ) );
    }

    /**
     * Mark this connection disconnected (e.g. after a refresh failure) and
     * delete its stored tokens. The grant at Google isn't revoked.
     *
     * @since 1.0.0
     * @since 1.3.1 Clears the stored tokens.
     */
    public function markDisconnected( ?string $reason = null ): void
    {
        $this->status            = self::STATUS_DISCONNECTED;
        $this->disconnect_reason = $reason;
        $this->access_token      = null;
        $this->refresh_token     = null;
        $this->expires_at        = null;
        $this->save();
    }

    protected function casts(): array
    {
        return [
            'access_token'  => 'encrypted',
            'refresh_token' => 'encrypted',
            'scopes'        => 'array',
            'expires_at'    => 'datetime',
        ];
    }
}
