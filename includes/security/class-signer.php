<?php
/**
 * HMAC-SHA256 request and response signing.
 *
 * @package KianoSiteSyncer
 */

namespace KianoSiteSyncer\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Signer.
 */
final class Signer {

	const WINDOW = 300;

	/**
	 * Canonical query string (sorted, RFC 3986), excluding rest_route.
	 *
	 * @param array $query Query args.
	 * @return string
	 */
	public static function canonical_query( array $query ) {
		unset( $query['rest_route'] );
		if ( ! $query ) {
			return '';
		}
		ksort( $query );
		$pairs = array();
		foreach ( $query as $k => $v ) {
			if ( is_array( $v ) ) {
				continue;
			}
			$pairs[] = rawurlencode( (string) $k ) . '=' . rawurlencode( (string) $v );
		}
		return implode( '&', $pairs );
	}

	/**
	 * String to sign for a request.
	 *
	 * @param string $method Method.
	 * @param string $route  REST route, e.g. /kiano-site-syncer/v1/events.
	 * @param array  $query  Query args.
	 * @param string $ts     Timestamp.
	 * @param string $nonce  Nonce.
	 * @param string $body   Raw body.
	 * @return string
	 */
	public static function request_string( $method, $route, array $query, $ts, $nonce, $body ) {
		$q = self::canonical_query( $query );
		return implode(
			"\n",
			array(
				KIANO_SITE_SYNCER_PROTOCOL,
				strtoupper( $method ),
				$route . ( '' !== $q ? '?' . $q : '' ),
				(string) $ts,
				(string) $nonce,
				hash( 'sha256', (string) $body ),
			)
		);
	}

	/**
	 * Sign a request.
	 *
	 * @param string $secret Secret.
	 * @param string $method Method.
	 * @param string $route  Route.
	 * @param array  $query  Query.
	 * @param string $body   Body.
	 * @param string $site   Source site UUID.
	 * @return array Headers.
	 */
	public static function sign_request( $secret, $method, $route, array $query, $body, $site ) {
		$ts    = (string) time();
		$nonce = bin2hex( random_bytes( 16 ) );
		return array(
			'X-Kiano-Site-Syncer-Site'      => $site,
			'X-Kiano-Site-Syncer-Timestamp' => $ts,
			'X-Kiano-Site-Syncer-Nonce'     => $nonce,
			'X-Kiano-Site-Syncer-Signature' => hash_hmac( 'sha256', self::request_string( $method, $route, $query, $ts, $nonce, $body ), $secret ),
		);
	}

	/**
	 * Response signature.
	 *
	 * @param string $secret Secret.
	 * @param string $nonce  Request nonce.
	 * @param string $body   Response body.
	 * @return string
	 */
	public static function response_signature( $secret, $nonce, $body ) {
		return hash_hmac( 'sha256', KIANO_SITE_SYNCER_PROTOCOL . "-RESP\n" . $nonce . "\n" . hash( 'sha256', (string) $body ), $secret );
	}
}
