<?php

namespace AdPresso;

defined( 'ABSPATH' ) || exit;

/**
 * Manages the creation, validation, and storage of time-limited debug support tokens.
 * Stores the token hashes in the wp_options table.
 */
class DebugTokenManager {

	/** @var string Option-Name for the Token-Hash. */
	public const OPTION_HASH = 'adpresso_debug_token_hash';
	/** @var string Option-Name for the debug token expiry timestamp. */
	public const OPTION_EXPIRES = 'adpresso_debug_token_expires';
	/** @var string Option-Name for the support note. */
	public const OPTION_NOTE = 'adpresso_debug_token_note';

	/** @var string Option-Name for the raw token (only for UI display). */
	public const OPTION_RAW = 'adpresso_debug_token_raw';

	/**
	 * Creates a new, unique support token, stores its hash and raw version, and returns the raw token.
	 *
	 * @param string $note           A note (e.g. "Support-case #12345").
	 * @param int    $duration_hours Validity time in hours (Default: 72).
	 *
	 * @return string The unencrypted raw token that must be given to the support representative.
	 */
	public static function create_token( string $note, int $duration_hours = 72 ): string {
		self::revoke_token();

		$raw_token = wp_generate_password( 64, false, false );
		$hashed_token = self::hash_token( $raw_token );
		$expires_at = time() + ( $duration_hours * HOUR_IN_SECONDS );

		update_option( self::OPTION_HASH, $hashed_token, 'no' );
		update_option( self::OPTION_RAW, $raw_token, 'no' );
		update_option( self::OPTION_EXPIRES, $expires_at, 'no' );
		update_option( self::OPTION_NOTE, sanitize_text_field( $note ), 'no' );

		return $raw_token;
	}

	/**
	 * Validates a given token against the stored hash.
	 * Deletes the token if it has expired.
	 *
	 * @param string $token_from_url The token from the GET parameter.
	 *
	 * @return bool True, if the token is valid and unexpired, false otherwise.
	 */
	public static function validate_token( string $token_from_url ): bool {
		$stored_hash = get_option( self::OPTION_HASH );
		$expires_at  = get_option( self::OPTION_EXPIRES );

		if ( empty( $stored_hash ) || empty( $expires_at ) ) {
			return false;
		}

		if ( time() > (int) $expires_at ) {
			self::revoke_token();
			return false;
		}

		$incoming_hash = self::hash_token( $token_from_url );

		return hash_equals( $stored_hash, $incoming_hash );
	}

	/**
	 * Removes the active support token from the database.
	 */
	public static function revoke_token(): void {
		delete_option( self::OPTION_HASH );
		delete_option( self::OPTION_RAW );
		delete_option( self::OPTION_EXPIRES );
		delete_option( self::OPTION_NOTE );
	}

	/**
	 * Fetches information about the active support token.
	 *
	 * @return array|null Array with ['expires_at' => int, 'note' => string, 'token' => string] or null.
	 */
	public static function get_token_info(): ?array {
		$expires_at = get_option( self::OPTION_EXPIRES );

		if ( empty( $expires_at ) ) {
			return null;
		}

		if ( time() > (int) $expires_at ) {
			self::revoke_token();
			return null;
		}

		$note      = get_option( self::OPTION_NOTE );
		$raw_token = get_option( self::OPTION_RAW );

		return [
			'expires_at' => (int) $expires_at,
			'note'       => (string) $note,
			'token'      => (string) $raw_token,
		];
	}

	/**
	 * Private helper function to hash a token with the WP Salt.
	 *
	 * @param string $token The raw token.
	 *
	 * @return string The SHA256 HMAC Hash.
	 */
	private static function hash_token( string $token ): string {
		return hash_hmac( 'sha256', $token, AUTH_SALT );
	}
}
