<?php
/**
 * At-rest encryption for the shared secret.
 *
 * The key is derived from the wp-config.php salts, so a leaked database dump
 * alone does not reveal the secret.
 *
 * @package KianoSiteSyncer
 */

namespace KianoSiteSyncer;

defined( 'ABSPATH' ) || exit;

/**
 * Crypto helper.
 */
final class Crypto {

	/** Key context of this plugin. */
	const CONTEXT = 'kiano-site-syncer-secret';

	/** Key context used before the rename (Site Syncer 1.0.x). */
	const LEGACY_CONTEXT = 'site-syncer-secret';

	/**
	 * Derive the encryption key.
	 *
	 * @param string $context Key context.
	 * @return string 32 raw bytes.
	 */
	private static function key( $context = self::CONTEXT ) {
		$material = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . '|' . ( defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : '' ) . '|' . $context;
		return hash( 'sha256', $material, true );
	}

	/**
	 * Encrypt.
	 *
	 * @param string $plain Plain text.
	 * @return string
	 */
	public static function encrypt( $plain ) {
		if ( '' === $plain ) {
			return '';
		}
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return 'v1:' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		return 'v0:' . base64_encode( $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt. Returns '' when the value cannot be decrypted.
	 *
	 * @param string $stored  Stored value.
	 * @param string $context Key context (LEGACY_CONTEXT for values stored by Site Syncer 1.0.x).
	 * @return string
	 */
	public static function decrypt( $stored, $context = self::CONTEXT ) {
		$stored = (string) $stored;
		if ( 0 === strpos( $stored, 'v1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$raw = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				return '';
			}
			$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key( $context ) );
			return false === $plain ? '' : $plain;
		}
		if ( 0 === strpos( $stored, 'v0:' ) ) {
			$plain = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			return false === $plain ? '' : $plain;
		}
		return '';
	}
}
