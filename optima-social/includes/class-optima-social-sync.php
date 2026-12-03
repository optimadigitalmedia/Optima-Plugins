<?php
/**
 * The routine's side (optima-social/v1/sync/...).
 *
 * This site never holds a key to the scheduling tool. A scheduled routine
 * that does hold one moves things both ways: it sends this site each firm's
 * posts, and it reads back the firm's answers, requests and questions. The
 * routine proves itself with one long key, made on the Social screen, shown
 * once and kept here only as a keyed hash.
 *
 *   GET  sync/firms                      the firms that are set up, by their id in the scheduling tool
 *   POST sync/posts    {ref, posts[]}    posts, new or changed
 *   GET  sync/changes  ?ref=&since=      answers, requests and questions since a time
 *   POST sync/requests {ref, requests[]} what was done about a request
 *
 * A post that is waiting for an answer has no yes. The routine must never
 * schedule a post whose state here is anything but approved, at the version
 * it holds.
 *
 * @package Optima_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Social_Sync {

	const MAX = 50;

	public static function boot(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		$routes = array(
			'firms'    => array( 'GET', 'firms' ),
			'posts'    => array( 'POST', 'posts' ),
			'changes'  => array( 'GET', 'changes' ),
			'requests' => array( 'POST', 'requests' ),
		);
		foreach ( $routes as $route => $how ) {
			register_rest_route(
				Optima_Social_Api::NS,
				'/sync/' . $route,
				array(
					'methods'             => $how[0],
					'callback'            => array( __CLASS__, $how[1] ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
				)
			);
		}
	}

	/* ---- The key ------------------------------------------------------ */

	/** Make a new key. The old one stops working. Returns the key, to show once. */
	public static function new_key(): string {
		$key = 'os_' . wp_generate_password( 48, false );
		Optima_Social::save( array( 'sync' => Optima_Social_Access::keyed( 'sync', $key, Optima_Social::salt() ) ) );
		return $key;
	}

	public static function revoke(): void {
		Optima_Social::save( array( 'sync' => '' ) );
	}

	public static function has_key(): bool {
		return '' !== (string) Optima_Social::get( 'sync' );
	}

	public static function allowed( WP_REST_Request $request ) {
		$stored = (string) Optima_Social::get( 'sync' );
		$sent   = (string) $request->get_header( 'x_optima_social_key' );
		if ( '' === $sent && preg_match( '/^Bearer\s+(\S+)$/i', (string) $request->get_header( 'authorization' ), $m ) ) {
			$sent = $m[1];
		}
		if ( '' === $stored || '' === $sent || ! Optima_Social_Access::allow( 'sync', 600, 600 ) ) {
			return new WP_Error( 'optima_social_key', 'A sync key is needed.', array( 'status' => 401 ) );
		}
		if ( ! hash_equals( $stored, Optima_Social_Access::keyed( 'sync', $sent, Optima_Social::salt() ) ) ) {
			return new WP_Error( 'optima_social_key', 'That sync key is not right.', array( 'status' => 403 ) );
		}
		return true;
	}

	private static function firm_for( WP_REST_Request $request ) {
		$firm = Optima_Social_Store::firm_by_ref( (string) $request->get_param( 'ref' ) );
		return $firm ? $firm : new WP_Error( 'optima_social_ref', 'No firm is set up with that id.', array( 'status' => 404 ) );
	}

	/* ---- Calls -------------------------------------------------------- */

	public static function firms(): WP_REST_Response {
		$out = array();
		foreach ( Optima_Social_Store::firms() as $firm ) {
			if ( $firm['sample'] || '' === $firm['ref'] ) {
				continue;
			}
			$out[] = array(
				'ref'   => $firm['ref'],
				'on'    => $firm['on'],
				'steps' => Optima_Social_Store::order( $firm['id'] ),
				'floor' => $firm['floor'],
				// 'all': the second step looks at every post. 'some': only at posts sent with second = true.
				'second' => $firm['second'],
			);
		}
		return new WP_REST_Response( array( 'now' => time(), 'firms' => $out ), 200 );
	}

	/** One picture that came with a post: reuse the copy already here, or take the new one. */
	private static function art( array $item, array $have ) {
		$sum = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) ( $item['sum'] ?? '' ) ) );
		foreach ( $have as $file ) {
			if ( '' !== $sum && $sum === ( $file['sum'] ?? '' ) && empty( $file['gone'] ) ) {
				return $file;
			}
		}
		$name = sanitize_file_name( (string) ( $item['name'] ?? '' ) );
		if ( ! empty( $item['data'] ) ) {
			$bytes  = base64_decode( (string) $item['data'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a picture sent as text.
			$record = false === $bytes ? 'type' : Optima_Social_Files::bytes( $bytes, '' !== $name ? $name : 'picture.jpg' );
		} elseif ( ! empty( $item['url'] ) ) {
			$record = Optima_Social_Files::fetch( esc_url_raw( (string) $item['url'], array( 'https' ) ), $name );
		} else {
			return 'type';
		}
		if ( is_array( $record ) ) {
			if ( 'video' === ( $item['kind'] ?? '' ) ) {
				$record['kind'] = 'video';
			}
			if ( ! empty( $item['view'] ) ) {
				$record['view'] = esc_url_raw( (string) $item['view'], array( 'https' ) );
			}
		}
		return $record;
	}

	public static function posts( WP_REST_Request $request ) {
		$firm = self::firm_for( $request );
		if ( is_wp_error( $firm ) ) {
			return $firm;
		}
		$results = array();
		foreach ( array_slice( (array) $request->get_param( 'posts' ), 0, self::MAX ) as $in ) {
			$in  = (array) $in;
			$ext = preg_replace( '/[^A-Za-z0-9._:-]/', '', (string) ( $in['ext'] ?? '' ) );
			if ( '' === $ext ) {
				$results[] = array( 'ext' => '', 'error' => 'ext' );
				continue;
			}
			$old   = Optima_Social_Store::post_by_ext( $firm['id'], $ext );
			$media = array();
			$fresh = array();
			$fail  = '';
			foreach ( array_slice( (array) ( $in['media'] ?? array() ), 0, 10 ) as $item ) {
				$record = self::art( (array) $item, $old ? $old['media'] : array() );
				if ( ! is_array( $record ) ) {
					$fail = $record;
					break;
				}
				$media[] = $record;
				if ( ! $old || ! in_array( $record['file'], array_column( $old['media'], 'file' ), true ) ) {
					$fresh[] = $record;
				}
			}
			if ( '' !== $fail ) {
				foreach ( $fresh as $file ) {
					Optima_Social_Files::remove( $file );
				}
				$results[] = array( 'ext' => $ext, 'error' => 'media_' . $fail );
				continue;
			}
			$metrics = array();
			foreach ( (array) ( $in['metrics'] ?? array() ) as $metric ) {
				$channel = sanitize_key( (string) ( $metric['channel'] ?? '' ) );
				if ( in_array( $channel, Optima_Social_Store::CHANNELS, true ) ) {
					$metrics[] = array(
						'channel' => $channel,
						'n'       => max( 0, (int) ( $metric['n'] ?? 0 ) ),
						'unit'    => 'views' === ( $metric['unit'] ?? '' ) ? 'views' : 'people',
					);
				}
			}
			$when = (string) ( $in['when'] ?? '' );
			$set  = array(
				'ext'       => $ext,
				'title'     => sanitize_text_field( (string) ( $in['title'] ?? '' ) ),
				'caption'   => Optima_Social_Store::text( $in['caption'] ?? '', 20000 ),
				'when'      => Optima_Social_Store::is_day( $when ) ? $when : '',
				'channels'  => array_values( array_intersect( array_map( 'sanitize_key', (array) ( $in['channels'] ?? array() ) ), Optima_Social_Store::CHANNELS ) ),
				'media'     => $media,
				'ready'     => ! empty( $in['ready'] ),
				'posted'    => ! empty( $in['posted'] ),
				'posted_on' => (string) ( $in['posted_on'] ?? '' ),
				'review_by' => (string) ( $in['review_by'] ?? '' ),
				'request'   => (int) ( $in['request'] ?? 0 ),
			);
			if ( isset( $in['metrics'] ) ) {
				$set['metrics'] = $metrics;
			}
			if ( array_key_exists( 'second', $in ) ) {
				$set['second'] = ! empty( $in['second'] ); // Left out, the post keeps the mark it has.
			}
			if ( '' === $set['title'] ) {
				$one          = trim( (string) preg_replace( '/\s+/', ' ', $set['caption'] ) );
				$set['title'] = strlen( $one ) > 60 ? rtrim( substr( $one, 0, 57 ) ) . '...' : $one;
			}
			$results[] = Optima_Social_Store::incoming( $firm, $set );
		}
		return new WP_REST_Response( array( 'now' => time(), 'results' => $results ), 200 );
	}

	public static function changes( WP_REST_Request $request ) {
		$firm = self::firm_for( $request );
		if ( is_wp_error( $firm ) ) {
			return $firm;
		}
		$since = max( 0, (int) $request->get_param( 'since' ) );
		$now   = time();
		$posts = array();
		foreach ( Optima_Social_Store::changed( Optima_Social_Store::POST, $firm['id'], $since ) as $post ) {
			$answers = array();
			foreach ( $post['answers'] as $step => $a ) {
				$answers[] = array(
					'step' => (int) $step,
					'name' => (string) $a['name'],
					'kind' => (string) $a['kind'],
					'at'   => (int) $a['at'],
				);
			}
			$posts[] = array(
				'ext'     => $post['ext'],
				'id'      => $post['id'],
				'state'   => $post['state'],
				'version' => $post['version'],
				'hash'    => $post['hash'],
				'note'    => $post['note'],
				'answers' => $answers,
				'files'   => self::files( $post['files'] ),
				'alarm'   => $post['alarm'],
				'second'  => $post['second'],
				'changed' => $post['changed'],
			);
		}
		$requests = array();
		foreach ( Optima_Social_Store::changed( Optima_Social_Store::REQUEST, $firm['id'], $since ) as $r ) {
			$linked     = $r['post'] ? Optima_Social_Store::post( $r['post'] ) : null;
			$requests[] = array(
				'id'      => $r['id'],
				'title'   => $r['title'],
				'what'    => $r['what'],
				'when'    => $r['when'],
				'date'    => $r['date'],
				'by'      => $r['name'],
				'at'      => $r['at'],
				'state'   => $r['state'],
				'shows'   => $r['shows'],
				'hold'    => 'unsure' === $r['shows'],
				'below'   => $r['below'],
				'files'   => self::files( $r['files'] ),
				'asks'    => $r['asks'],
				'post'    => $linked ? $linked['ext'] : '',
				'desk'    => $r['desk'],
				'changed' => $r['changed'],
			);
		}
		return new WP_REST_Response(
			array(
				'now'      => $now,
				'ref'      => $firm['ref'],
				'on'       => $firm['on'],
				'posts'    => $posts,
				'requests' => $requests,
			),
			200
		);
	}

	private static function files( array $files ): array {
		$out = array();
		foreach ( $files as $file ) {
			$out[] = array(
				'name' => (string) ( $file['name'] ?? '' ),
				'type' => (string) ( $file['type'] ?? '' ),
				'gone' => ! empty( $file['gone'] ),
				'url'  => Optima_Social_Files::url( $file ),
			);
		}
		return $out;
	}

	public static function requests( WP_REST_Request $request ) {
		$firm = self::firm_for( $request );
		if ( is_wp_error( $firm ) ) {
			return $firm;
		}
		$done = array();
		foreach ( array_slice( (array) $request->get_param( 'requests' ), 0, self::MAX ) as $in ) {
			$in = (array) $in;
			$r  = Optima_Social_Store::request( (int) ( $in['id'] ?? 0 ) );
			if ( ! $r || $r['firm'] !== $firm['id'] ) {
				continue;
			}
			$set = array();
			if ( in_array( (string) ( $in['state'] ?? '' ), array( 'new', 'working', 'closed' ), true ) ) {
				$set['state'] = (string) $in['state'];
			}
			if ( isset( $in['say'] ) ) {
				$set['say'] = sanitize_text_field( (string) $in['say'] );
			}
			if ( ! empty( $in['desk'] ) ) {
				$set['desk'] = time();
			}
			if ( $set ) {
				Optima_Social_Store::request_set( $r['id'], $set );
			}
			if ( ! empty( $in['answered'] ) ) {
				Optima_Social_Store::request_answered( $r['id'] );
			}
			$done[] = $r['id'];
		}
		return new WP_REST_Response( array( 'now' => time(), 'done' => $done ), 200 );
	}
}
