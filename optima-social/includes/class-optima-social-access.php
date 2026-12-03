<?php
/**
 * Private links, the one-time code for a new device, and the limits that keep
 * both from being guessed.
 *
 * A link is two parts in one word: a public id for the person (12 characters)
 * and a signature (32 characters) made from that id, the link's version and
 * this site's key. Nothing in it names the firm or the person. Turning a link
 * off, or making a new one (the version goes up), ends the old link at once.
 *
 * The first time a link opens on a device, the page can ask for a six-digit
 * code sent to the person's own email. The code is kept only as a keyed hash,
 * lasts 15 minutes and allows five tries. A device that passes is remembered
 * with one cookie for 180 days; the site keeps only that cookie's hash.
 *
 * The first half of this class is plain functions with no WordPress calls, so
 * they can be tested on their own (tools/tests/social-flow.php).
 *
 * @package Optima_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Social_Access {

	const PUB_LEN   = 12;
	const SIG_LEN   = 32;
	const CODE_LIFE = 900;
	const CODE_TRY  = 5;
	const COOKIE    = 'optima_social_device';
	const HEADER    = 'x_optima_social';

	/* ---- Plain functions ---------------------------------------------- */

	private static function b64( string $bytes ): string {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- address-safe signature text.
	}

	/** The signature for a person's link at one version. */
	public static function sign( string $pub, int $ver, string $salt ): string {
		return substr( self::b64( hash_hmac( 'sha256', 'link:' . $pub . ':' . $ver, $salt, true ) ), 0, self::SIG_LEN );
	}

	/** The whole link word. */
	public static function link( string $pub, int $ver, string $salt ): string {
		return $pub . self::sign( $pub, $ver, $salt );
	}

	/**
	 * Split a link word into its two parts.
	 *
	 * @return array|null array( pub, signature ), or null when it is not shaped like a link.
	 */
	public static function parse( string $word ): ?array {
		if ( ! preg_match( '/^[a-z0-9]{' . self::PUB_LEN . '}[A-Za-z0-9_-]{' . self::SIG_LEN . '}$/', $word ) ) {
			return null;
		}
		return array( substr( $word, 0, self::PUB_LEN ), substr( $word, self::PUB_LEN ) );
	}

	/** Is this link word the right one for the person at this version? */
	public static function check( string $word, string $pub, int $ver, string $salt ): bool {
		$parts = self::parse( $word );
		return null !== $parts && hash_equals( $pub, $parts[0] ) && hash_equals( self::sign( $pub, $ver, $salt ), $parts[1] );
	}

	/** A keyed hash, so nothing guessable is ever kept as typed. */
	public static function keyed( string $kind, string $value, string $salt ): string {
		return hash_hmac( 'sha256', $kind . ':' . $value, $salt );
	}

	/** A new code record for a six-digit code. */
	public static function code_record( string $code, int $now, string $salt ): array {
		return array(
			'hash'  => self::keyed( 'code', $code, $salt ),
			'until' => $now + self::CODE_LIFE,
			'tries' => 0,
		);
	}

	/**
	 * Check a typed code against its record.
	 *
	 * @return array array( result, record ). Result: ok, wrong, expired or locked.
	 *               The record comes back with the try counted, or empty when used up.
	 */
	public static function code_check( array $record, string $typed, int $now, string $salt ): array {
		if ( empty( $record['hash'] ) || $now > (int) ( $record['until'] ?? 0 ) ) {
			return array( 'expired', array() );
		}
		if ( (int) ( $record['tries'] ?? 0 ) >= self::CODE_TRY ) {
			return array( 'locked', array() );
		}
		$typed = preg_replace( '/\D+/', '', $typed );
		if ( hash_equals( (string) $record['hash'], self::keyed( 'code', (string) $typed, $salt ) ) ) {
			return array( 'ok', array() );
		}
		$record['tries'] = (int) ( $record['tries'] ?? 0 ) + 1;
		return array( $record['tries'] >= self::CODE_TRY ? 'locked' : 'wrong', $record['tries'] >= self::CODE_TRY ? array() : $record );
	}

	/* ---- On the site -------------------------------------------------- */

	/** A new public id: 12 lowercase letters and digits. */
	public static function new_pub(): string {
		$chars = 'abcdefghijkmnpqrstuvwxyz23456789';
		$out   = '';
		for ( $i = 0; $i < self::PUB_LEN; $i++ ) {
			$out .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
		}
		return $out;
	}

	/** A new six-digit code. */
	public static function new_code(): string {
		return str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
	}

	/** This visitor, as a hash that is thrown away with the limit it counts. */
	private static function visitor(): string {
		$ip = function_exists( 'optima_client_ip' ) ? (string) optima_client_ip() : (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- hashed, never stored as sent.
		return substr( self::keyed( 'ip', $ip, Optima_Social::salt() ), 0, 20 );
	}

	/**
	 * Count one try against a limit.
	 *
	 * @return bool True while the visitor (or the given key) is under the limit.
	 */
	public static function allow( string $what, int $max, int $seconds, string $key = '' ): bool {
		$name  = 'optima_social_' . $what . '_' . ( '' === $key ? self::visitor() : substr( md5( $key ), 0, 20 ) );
		$count = (int) get_transient( $name );
		if ( $count >= $max ) {
			return false;
		}
		set_transient( $name, $count + 1, $seconds );
		return true;
	}

	/**
	 * The person a link word belongs to.
	 *
	 * @return array|null The person, or null for a link that is wrong, old or turned off.
	 */
	public static function person( string $word ): ?array {
		$parts = self::parse( $word );
		if ( null === $parts ) {
			return null;
		}
		$person = Optima_Social_Store::person_by_pub( $parts[0] );
		if ( ! $person || $person['off'] || ! self::check( $word, $person['pub'], $person['ver'], Optima_Social::salt() ) ) {
			return null;
		}
		return $person;
	}

	/** The page address for a person. */
	public static function url( array $person ): string {
		$word = self::link( $person['pub'], $person['ver'], Optima_Social::salt() );
		$base = (string) Optima_Social::get( 'base' );
		return get_option( 'permalink_structure' ) ? home_url( user_trailingslashit( $base . '/' . $word ) ) : add_query_arg( Optima_Social_Page::QUERY, $word, home_url( '/' ) );
	}

	/** Does this browser hold a device cookie the person's record knows? */
	public static function device_ok( array $person ): bool {
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		if ( '' === $cookie ) {
			return false;
		}
		$hash = self::keyed( 'device:' . $person['id'], $cookie, Optima_Social::salt() );
		return isset( $person['devices'][ $hash ] ) && (int) $person['devices'][ $hash ] > time();
	}

	/** Remember this browser for the person. */
	public static function device_trust( array $person ): void {
		$cookie  = wp_generate_password( 40, false );
		$until   = time() + 180 * DAY_IN_SECONDS;
		$devices = array_filter( (array) $person['devices'], static fn( $t ) => (int) $t > time() );
		if ( count( $devices ) >= 10 ) {
			asort( $devices );
			$devices = array_slice( $devices, -9, null, true );
		}
		$devices[ self::keyed( 'device:' . $person['id'], $cookie, Optima_Social::salt() ) ] = $until;
		Optima_Social_Store::person_set( $person['id'], array( 'devices' => $devices ) );
		setcookie(
			self::COOKIE,
			$cookie,
			array(
				'expires'  => $until,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}
