<?php
/**
 * What the private page talks to (optima-social/v1).
 *
 * Every call carries the person's link in a header and is checked the same
 * way: the link is right and on, the firm is on, and this device has passed
 * the emailed code when codes are on. Because the link travels in a header
 * the page sets itself, another website cannot make a visitor's browser send
 * an answer.
 *
 * A signed-in operator who opens a link sees a preview. On a real firm the
 * preview saves nothing: an approval only ever comes from the person's own
 * link. On the sample firm every button works, so the whole page can be tried.
 *
 * An answer names the version of the post the person was looking at. If the
 * words or the art changed in the meantime the answer is refused and the page
 * shows the new version, so nobody approves something they did not see.
 *
 * @package Optima_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Social_Api {

	const NS = 'optima-social/v1';

	public static function boot(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		$open = array( 'permission_callback' => '__return_true' );
		foreach ( array( 'state', 'answer', 'request', 'ask', 'code/send', 'code/check' ) as $route ) {
			register_rest_route(
				self::NS,
				'/' . $route,
				array_merge(
					$open,
					array(
						'methods'  => 'POST',
						'callback' => array( __CLASS__, str_replace( '/', '_', $route ) ),
					)
				)
			);
		}
		register_rest_route(
			self::NS,
			'/file',
			array_merge(
				$open,
				array(
					'methods'  => 'GET',
					'callback' => array( __CLASS__, 'file' ),
				)
			)
		);
	}

	/* ---- Who is asking ------------------------------------------------ */

	private static function no( string $why, int $status, array $more = array() ): WP_REST_Response {
		$out = new WP_REST_Response( array_merge( array( 'ok' => false, 'why' => $why ), $more ), $status );
		$out->header( 'Cache-Control', 'no-store, private' );
		return $out;
	}

	private static function yes( array $data ): WP_REST_Response {
		$out = new WP_REST_Response( array_merge( array( 'ok' => true ), $data ), 200 );
		$out->header( 'Cache-Control', 'no-store, private' );
		return $out;
	}

	/** An email with most of it hidden, to show where a code went. */
	private static function mask( string $email ): string {
		$at = strpos( $email, '@' );
		return false === $at ? '' : substr( $email, 0, 1 ) . str_repeat( '•', max( 2, min( 6, $at - 1 ) ) ) . substr( $email, $at );
	}

	/**
	 * Check the caller.
	 *
	 * @param bool $code_ok True for the two calls that send and check the code itself.
	 * @return array|WP_REST_Response firm, person, preview, can; or the refusal.
	 */
	private static function who( WP_REST_Request $request, bool $code_ok = false ) {
		$word     = (string) $request->get_header( 'x_optima_social' );
		$operator = is_user_logged_in() && Optima_Social::operator();
		if ( ! $operator && ! Optima_Social_Access::allow( 'api', 600, 600 ) ) {
			return self::no( 'slow', 429 );
		}
		$person = Optima_Social_Access::person( $word );
		$firm   = $person ? Optima_Social_Store::firm( $person['firm'] ) : null;
		if ( ! $person || ! $firm ) {
			Optima_Social_Access::allow( 'bad', 20, 900 );
			return self::no( 'link', 403 );
		}
		if ( $operator ) {
			return array(
				'firm'    => $firm,
				'person'  => $person,
				'preview' => true,
				'can'     => $firm['sample'],
			);
		}
		if ( ! $firm['on'] ) {
			return self::no( 'closed', 403 );
		}
		if ( ! $code_ok && Optima_Social::get( 'code' ) && ! Optima_Social_Access::device_ok( $person ) ) {
			return self::no( 'code', 401, array( 'email' => self::mask( $person['email'] ) ) );
		}
		if ( ! $code_ok && $person['seen'] < time() - HOUR_IN_SECONDS ) {
			Optima_Social_Store::person_set( $person['id'], array( 'seen' => time() ) );
		}
		return array(
			'firm'    => $firm,
			'person'  => $person,
			'preview' => false,
			'can'     => true,
		);
	}

	private static function page( array $who, array $more = array() ): WP_REST_Response {
		return self::yes( array_merge( $more, array( 'state' => Optima_Social_View::state( $who['firm'], $who['person'], $who['preview'], $who['can'] ) ) ) );
	}

	/* ---- Calls -------------------------------------------------------- */

	public static function state( WP_REST_Request $request ) {
		$who = self::who( $request );
		return is_array( $who ) ? self::page( $who ) : $who;
	}

	public static function answer( WP_REST_Request $request ) {
		$who = self::who( $request );
		if ( ! is_array( $who ) ) {
			return $who;
		}
		if ( ! $who['can'] ) {
			return self::no( 'preview', 403 );
		}
		if ( ! Optima_Social_Access::allow( 'answer', 120, 600, 'p' . $who['person']['id'] ) ) {
			return self::no( 'slow', 429 );
		}
		$kind = (string) $request->get_param( 'kind' );
		$post = Optima_Social_Store::post( (int) $request->get_param( 'post' ) );
		if ( ! $post || $post['firm'] !== $who['firm']['id'] ) {
			return self::no( 'gone', 404 );
		}
		if ( 'undo' !== $kind && (int) $request->get_param( 'v' ) !== $post['version'] ) {
			return self::page( $who, array( 'ok' => false, 'why' => 'changed' ) );
		}
		$note  = (string) $request->get_param( 'note' );
		$files = array();
		$bad   = array();
		if ( 'change' === $kind && '' !== trim( $note ) ) {
			$sent = $request->get_file_params();
			if ( ! empty( $sent['files'] ) ) {
				list( $files, $bad ) = Optima_Social_Files::uploads( (array) $sent['files'], 3 );
			}
		}
		$result = Optima_Social_Store::answer( $post['id'], $who['person'], $kind, $note, $files );
		if ( is_string( $result ) ) {
			foreach ( $files as $file ) {
				Optima_Social_Files::remove( $file );
			}
			return self::page( $who, array( 'ok' => false, 'why' => $result ) );
		}
		return self::page( $who, array( 'bad' => $bad ) );
	}

	public static function request( WP_REST_Request $request ) {
		$who = self::who( $request );
		if ( ! is_array( $who ) ) {
			return $who;
		}
		if ( ! $who['can'] ) {
			return self::no( 'preview', 403 );
		}
		if ( ! Optima_Social_Access::allow( 'request', 12, DAY_IN_SECONDS, 'p' . $who['person']['id'] ) ) {
			return self::no( 'slow', 429 );
		}
		$what = trim( (string) $request->get_param( 'what' ) );
		if ( '' === $what ) {
			return self::no( 'what', 400 );
		}
		$files = array();
		$bad   = array();
		$sent  = $request->get_file_params();
		if ( ! empty( $sent['files'] ) ) {
			list( $files, $bad ) = Optima_Social_Files::uploads( (array) $sent['files'], 6 );
		}
		$shows = (string) $request->get_param( 'shows' );
		if ( $bad || ( $files && ! in_array( $shows, array( 'no', 'ok', 'unsure' ), true ) ) ) {
			foreach ( $files as $file ) {
				Optima_Social_Files::remove( $file );
			}
			return self::no( $bad ? 'files' : 'shows', 400, array( 'bad' => $bad ) );
		}
		$id = Optima_Social_Store::request_add(
			$who['firm'],
			$who['person'],
			array(
				'what'  => $what,
				'when'  => (string) $request->get_param( 'when' ),
				'date'  => (string) $request->get_param( 'date' ),
				'files' => $files,
				'shows' => $shows,
			)
		);
		if ( ! $id ) {
			return self::no( 'save', 500 );
		}
		return self::page( $who );
	}

	public static function ask( WP_REST_Request $request ) {
		$who = self::who( $request );
		if ( ! is_array( $who ) ) {
			return $who;
		}
		if ( ! $who['can'] ) {
			return self::no( 'preview', 403 );
		}
		if ( ! Optima_Social_Access::allow( 'ask', 20, DAY_IN_SECONDS, 'p' . $who['person']['id'] ) ) {
			return self::no( 'slow', 429 );
		}
		if ( ! Optima_Social_Store::request_ask( (int) $request->get_param( 'request' ), $who['person'], (string) $request->get_param( 'text' ) ) ) {
			return self::no( 'text', 400 );
		}
		return self::page( $who );
	}

	public static function code_send( WP_REST_Request $request ) {
		$who = self::who( $request, true );
		if ( ! is_array( $who ) ) {
			return $who;
		}
		if ( $who['preview'] ) {
			return self::yes( array() );
		}
		if ( ! Optima_Social_Access::allow( 'code', 3, HOUR_IN_SECONDS, 'p' . $who['person']['id'] ) ) {
			return self::no( 'slow', 429 );
		}
		$code = Optima_Social_Access::new_code();
		Optima_Social_Store::person_set( $who['person']['id'], array( 'code' => Optima_Social_Access::code_record( $code, time(), Optima_Social::salt() ) ) );
		if ( ! Optima_Social_Mail::code( $who['firm'], $who['person'], $code ) ) {
			return self::no( 'mail', 500 );
		}
		return self::yes( array( 'email' => self::mask( $who['person']['email'] ) ) );
	}

	public static function code_check( WP_REST_Request $request ) {
		$who = self::who( $request, true );
		if ( ! is_array( $who ) ) {
			return $who;
		}
		if ( $who['preview'] ) {
			return self::yes( array() );
		}
		list( $result, $record ) = Optima_Social_Access::code_check( $who['person']['code'], (string) $request->get_param( 'code' ), time(), Optima_Social::salt() );
		Optima_Social_Store::person_set( $who['person']['id'], array( 'code' => $record ) );
		if ( 'ok' !== $result ) {
			return self::no( $result, 400 );
		}
		Optima_Social_Access::device_trust( $who['person'] );
		return self::yes( array() );
	}

	public static function file( WP_REST_Request $request ) {
		Optima_Social_Files::serve( (string) $request->get_param( 'f' ), (int) $request->get_param( 'e' ), (string) $request->get_param( 's' ) );
	}
}
