<?php
/**
 * Where everything is kept: firms, their people, posts and requests.
 *
 * Four private record types, none with a screen, an address or a feed of its
 * own. A firm's name is typed on the Social screen and lives only in this
 * site's database, never in code, a file name or an address.
 *
 * Each record keeps its details in one field (_os). A few values are also kept
 * in fields of their own so they can be looked up: a person's public id, a
 * post's id in the scheduling tool, its state, and when it last changed. The
 * approval record is one _os_log line per event, only ever added to.
 *
 * @package Optima_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Social_Store {

	const FIRM    = 'optima_social_firm';
	const PERSON  = 'optima_social_person';
	const POST    = 'optima_social_post';
	const REQUEST = 'optima_social_req';

	const CHANNELS = array( 'facebook', 'instagram', 'linkedin', 'google', 'blog', 'x', 'youtube', 'tiktok', 'threads' );

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'types' ), 5 );
	}

	public static function types(): void {
		foreach ( array( self::FIRM, self::PERSON, self::POST, self::REQUEST ) as $type ) {
			register_post_type(
				$type,
				array(
					'public'              => false,
					'show_ui'             => false,
					'show_in_rest'        => false,
					'exclude_from_search' => true,
					'publicly_queryable'  => false,
					'rewrite'             => false,
					'query_var'           => false,
					'can_export'          => false,
					'supports'            => array( 'title', 'editor' ),
				)
			);
		}
	}

	/* ---- Shared ------------------------------------------------------- */

	private static function meta( int $id ): array {
		$meta = get_post_meta( $id, '_os', true );
		return is_array( $meta ) ? $meta : array();
	}

	private static function put( int $id, array $meta ): void {
		update_post_meta( $id, '_os', wp_slash( $meta ) );
		update_post_meta( $id, '_os_changed', time() );
	}

	private static function rows( string $type, int $parent = 0, array $more = array() ): array {
		return get_posts(
			array_merge(
				array(
					'post_type'        => $type,
					'post_status'      => 'publish',
					'post_parent'      => $parent,
					'numberposts'      => 500,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
				),
				$more
			)
		);
	}

	private static function insert( string $type, string $title, string $content, int $parent ): int {
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => $type,
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_content' => $content,
					'post_parent'  => $parent,
				)
			),
			true
		);
		return is_wp_error( $id ) ? 0 : (int) $id;
	}

	private static function of_type( int $id, string $type ): ?WP_Post {
		$row = $id ? get_post( $id ) : null;
		return $row && $type === $row->post_type && 'publish' === $row->post_status ? $row : null;
	}

	/** Plain text as typed: tags out, line breaks kept. */
	public static function text( $value, int $max = 5000 ): string {
		$text = sanitize_textarea_field( (string) $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	public static function is_day( string $ymd ): bool {
		return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) && false !== strtotime( $ymd );
	}

	/* ---- Firms -------------------------------------------------------- */

	private static function firm_shape( WP_Post $row ): array {
		$m = self::meta( $row->ID );
		return array(
			'id'     => (int) $row->ID,
			'name'   => (string) $row->post_title,
			'on'     => ! empty( $m['on'] ),
			'ref'    => (string) ( $m['ref'] ?? '' ),
			'recon'  => (string) ( $m['recon'] ?? '' ),
			'floor'  => (int) ( $m['floor'] ?? 0 ),
			'hours'  => array(
				1 => max( 1, (int) ( $m['hours'][1] ?? Optima_Social_Flow::HOURS ) ),
				2 => max( 1, (int) ( $m['hours'][2] ?? Optima_Social_Flow::HOURS ) ),
			),
			'sample' => ! empty( $m['sample'] ),
			// 'all': step 2 looks at every post. 'some': only at posts marked for a second look.
			'second' => 'some' === ( $m['second'] ?? '' ) ? 'some' : 'all',
		);
	}

	public static function firms(): array {
		return array_map( array( __CLASS__, 'firm_shape' ), self::rows( self::FIRM ) );
	}

	public static function firm( int $id ): ?array {
		$row = self::of_type( $id, self::FIRM );
		return $row ? self::firm_shape( $row ) : null;
	}

	public static function firm_by_ref( string $ref ): ?array {
		foreach ( self::firms() as $firm ) {
			if ( '' !== $ref && $ref === $firm['ref'] && ! $firm['sample'] ) {
				return $firm;
			}
		}
		return null;
	}

	/** Add a firm (id 0) or change one. Returns its id. */
	public static function firm_save( int $id, array $in ): int {
		$name = sanitize_text_field( (string) ( $in['name'] ?? '' ) );
		if ( ! $id ) {
			if ( '' === $name ) {
				return 0;
			}
			$id = self::insert( self::FIRM, $name, '', 0 );
			if ( ! $id ) {
				return 0;
			}
		} elseif ( ! self::of_type( $id, self::FIRM ) ) {
			return 0;
		} elseif ( '' !== $name ) {
			wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => $name ) ) );
		}
		$m = self::meta( $id );
		foreach ( array( 'on', 'sample' ) as $flag ) {
			if ( array_key_exists( $flag, $in ) ) {
				$m[ $flag ] = empty( $in[ $flag ] ) ? 0 : 1;
			}
		}
		if ( array_key_exists( 'ref', $in ) ) {
			$m['ref'] = preg_replace( '/[^A-Za-z0-9._:-]/', '', (string) $in['ref'] );
		}
		if ( array_key_exists( 'recon', $in ) ) {
			$m['recon'] = esc_url_raw( (string) $in['recon'], array( 'https' ) );
		}
		if ( array_key_exists( 'second', $in ) ) {
			$m['second'] = 'some' === $in['second'] ? 'some' : 'all';
		}
		if ( array_key_exists( 'floor', $in ) ) {
			$m['floor'] = max( 0, (int) preg_replace( '/\D+/', '', (string) $in['floor'] ) );
		}
		foreach ( array( 1, 2 ) as $step ) {
			if ( isset( $in['hours'][ $step ] ) ) {
				$m['hours'][ $step ] = min( 720, max( 1, (int) $in['hours'][ $step ] ) );
			}
		}
		self::put( $id, $m );
		return $id;
	}

	/** Remove a firm with its people, posts, requests and files. */
	public static function firm_delete( int $id ): void {
		if ( ! self::of_type( $id, self::FIRM ) ) {
			return;
		}
		foreach ( array( self::POST, self::REQUEST, self::PERSON ) as $type ) {
			foreach ( self::rows( $type, $id ) as $row ) {
				$m = self::meta( $row->ID );
				foreach ( array( 'media', 'files' ) as $key ) {
					foreach ( (array) ( $m[ $key ] ?? array() ) as $file ) {
						Optima_Social_Files::remove( $file );
					}
				}
				wp_delete_post( $row->ID, true );
			}
		}
		wp_delete_post( $id, true );
	}

	/* ---- People ------------------------------------------------------- */

	private static function person_shape( WP_Post $row ): array {
		$m = self::meta( $row->ID );
		return array(
			'id'      => (int) $row->ID,
			'firm'    => (int) $row->post_parent,
			'name'    => (string) $row->post_title,
			'email'   => (string) ( $m['email'] ?? '' ),
			'step'    => 2 === (int) ( $m['step'] ?? 1 ) ? 2 : 1,
			'pub'     => (string) ( $m['pub'] ?? '' ),
			'ver'     => max( 1, (int) ( $m['ver'] ?? 1 ) ),
			'off'     => ! empty( $m['off'] ),
			'devices' => is_array( $m['devices'] ?? null ) ? $m['devices'] : array(),
			'code'    => is_array( $m['code'] ?? null ) ? $m['code'] : array(),
			'seen'    => (int) ( $m['seen'] ?? 0 ),
			'mailed'  => (string) ( $m['mailed'] ?? '' ),
			'told'    => (string) ( $m['told'] ?? '' ),
		);
	}

	public static function people( int $firm ): array {
		return array_map( array( __CLASS__, 'person_shape' ), self::rows( self::PERSON, $firm ) );
	}

	public static function person( int $id ): ?array {
		$row = self::of_type( $id, self::PERSON );
		return $row ? self::person_shape( $row ) : null;
	}

	public static function person_by_pub( string $pub ): ?array {
		$found = get_posts(
			array(
				'post_type'        => self::PERSON,
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'meta_key'         => '_os_pub', // phpcs:ignore WordPress.DB.SlowDBQuery -- one indexed lookup per page view.
				'meta_value'       => $pub, // phpcs:ignore WordPress.DB.SlowDBQuery
				'suppress_filters' => true,
			)
		);
		return $found ? self::person_shape( $found[0] ) : null;
	}

	/** Add a person to a firm. Returns the person's id, or 0. */
	public static function person_add( int $firm, string $name, string $email, int $step ): int {
		$name  = sanitize_text_field( $name );
		$email = sanitize_email( $email );
		if ( ! self::of_type( $firm, self::FIRM ) || '' === $name || ! is_email( $email ) ) {
			return 0;
		}
		$id = self::insert( self::PERSON, $name, '', $firm );
		if ( ! $id ) {
			return 0;
		}
		$pub = Optima_Social_Access::new_pub();
		self::put(
			$id,
			array(
				'email' => $email,
				'step'  => 2 === $step ? 2 : 1,
				'pub'   => $pub,
				'ver'   => 1,
			)
		);
		update_post_meta( $id, '_os_pub', $pub );
		self::rebalance( $firm );
		return $id;
	}

	/** Change details on a person: email, step, off, ver, devices, code, seen, mailed, told. */
	public static function person_set( int $id, array $in ): void {
		$row = self::of_type( $id, self::PERSON );
		if ( ! $row ) {
			return;
		}
		$m = self::meta( $id );
		foreach ( array( 'email', 'step', 'off', 'ver', 'devices', 'code', 'seen', 'mailed', 'told' ) as $key ) {
			if ( array_key_exists( $key, $in ) ) {
				$m[ $key ] = $in[ $key ];
			}
		}
		update_post_meta( $id, '_os', wp_slash( $m ) );
		if ( array_key_exists( 'step', $in ) || array_key_exists( 'off', $in ) ) {
			self::rebalance( (int) $row->post_parent );
		}
	}

	/** End a person's link and make a new one. Every device has to prove itself again. */
	public static function person_relink( int $id ): void {
		$person = self::person( $id );
		if ( $person ) {
			self::person_set( $id, array( 'ver' => $person['ver'] + 1, 'devices' => array(), 'code' => array() ) );
		}
	}

	public static function person_delete( int $id ): void {
		$row = self::of_type( $id, self::PERSON );
		if ( $row ) {
			wp_delete_post( $id, true );
			self::rebalance( (int) $row->post_parent );
		}
	}

	/** The firm's approval steps that have someone to answer them. */
	/**
	 * The firm's steps. With a post, the steps that post takes: where the firm
	 * keeps step 2 for some posts, an unmarked post stops after step 1.
	 *
	 * @param array|null $post A post record, or only array( 'second' => bool ).
	 */
	public static function order( int $firm, ?array $post = null ): array {
		$steps = array();
		foreach ( self::people( $firm ) as $person ) {
			if ( ! $person['off'] ) {
				$steps[] = $person['step'];
			}
		}
		$order = Optima_Social_Flow::order( $steps );
		if ( null === $post ) {
			return $order;
		}
		$row = self::firm( $firm );
		return Optima_Social_Flow::order_for( $order, (bool) $row && 'some' === $row['second'], ! empty( $post['second'] ) );
	}

	/** Mark a post for a second look, or take the mark off. */
	public static function post_second( int $id, bool $on ): bool {
		$post = self::post( $id );
		$firm = $post ? self::firm( $post['firm'] ) : null;
		if ( ! $post || ! $firm || 'posted' === $post['state'] || $on === $post['second'] ) {
			return false;
		}
		list( $flow, $lines ) = Optima_Social_Flow::second( $post, $on, time(), self::order( $firm['id'] ), $firm['hours'] );
		$flow['second']       = $on ? 1 : 0;
		self::post_set( $id, $flow );
		self::post_log( $id, $lines );
		return true;
	}

	/** After the firm's people change, put every post at a step someone holds. */
	public static function rebalance( int $firm_id ): void {
		$firm = self::firm( $firm_id );
		if ( ! $firm ) {
			return;
		}
		foreach ( self::posts( $firm_id ) as $post ) {
			if ( ! in_array( $post['state'], array( 'waiting', 'writing' ), true ) ) {
				continue;
			}
			list( $flow, $lines ) = Optima_Social_Flow::reorder( $post, $post['ready'], time(), self::order( $firm_id, $post ), $firm['hours'] );
			if ( $flow['state'] !== $post['state'] || $flow['step'] !== $post['step'] ) {
				self::post_set( $post['id'], $flow );
				self::post_log( $post['id'], $lines );
			}
		}
	}

	/* ---- Posts -------------------------------------------------------- */

	private static function post_shape( WP_Post $row ): array {
		$m = self::meta( $row->ID );
		return array_merge(
			Optima_Social_Flow::shape( $m ),
			array(
				'id'       => (int) $row->ID,
				'firm'     => (int) $row->post_parent,
				'title'    => (string) $row->post_title,
				'words'    => (string) $row->post_content,
				'ext'      => (string) ( $m['ext'] ?? '' ),
				'when'     => (string) ( $m['when'] ?? '' ),
				'channels' => array_values( (array) ( $m['channels'] ?? array() ) ),
				'media'    => array_values( (array) ( $m['media'] ?? array() ) ),
				'art'      => (string) ( $m['art'] ?? '' ),
				'metrics'  => array_values( (array) ( $m['metrics'] ?? array() ) ),
				'posted'   => (string) ( $m['posted'] ?? '' ),
				'request'  => (int) ( $m['request'] ?? 0 ),
				'ready'    => ! empty( $m['ready'] ),
				'handled'  => ! empty( $m['handled'] ),
				'alarm'    => ! empty( $m['alarm'] ),
				'second'   => ! empty( $m['second'] ),
				'files'    => array_values( (array) ( $m['files'] ?? array() ) ),
				'changed'  => (int) get_post_meta( $row->ID, '_os_changed', true ),
			)
		);
	}

	public static function posts( int $firm ): array {
		return array_map( array( __CLASS__, 'post_shape' ), self::rows( self::POST, $firm ) );
	}

	public static function post( int $id ): ?array {
		$row = self::of_type( $id, self::POST );
		return $row ? self::post_shape( $row ) : null;
	}

	public static function post_by_ext( int $firm, string $ext ): ?array {
		$found = self::rows(
			self::POST,
			$firm,
			array(
				'numberposts' => 1,
				'meta_key'    => '_os_ext', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $ext, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return $found ? self::post_shape( $found[0] ) : null;
	}

	/** Change details on a post. */
	public static function post_set( int $id, array $in ): void {
		if ( ! self::of_type( $id, self::POST ) ) {
			return;
		}
		$m    = self::meta( $id );
		$keys = array( 'state', 'step', 'due', 'answers', 'version', 'hash', 'note', 'ext', 'when', 'channels', 'media', 'art', 'metrics', 'posted', 'request', 'ready', 'handled', 'alarm', 'second', 'files' );
		foreach ( $keys as $key ) {
			if ( array_key_exists( $key, $in ) ) {
				$m[ $key ] = $in[ $key ];
			}
		}
		self::put( $id, $m );
		update_post_meta( $id, '_os_state', (string) ( $m['state'] ?? 'writing' ) );
		if ( isset( $in['ext'] ) ) {
			update_post_meta( $id, '_os_ext', (string) $in['ext'] );
		}
	}

	/** Add lines to a post's approval record. Lines are never changed or removed. */
	public static function post_log( int $id, array $lines ): void {
		foreach ( $lines as $line ) {
			add_post_meta( $id, '_os_log', wp_slash( $line ) );
		}
	}

	/** The approval record for a firm, oldest first: every line with its post. */
	public static function record( int $firm ): array {
		$out = array();
		foreach ( self::posts( $firm ) as $post ) {
			foreach ( (array) get_post_meta( $post['id'], '_os_log' ) as $line ) {
				if ( is_array( $line ) ) {
					$out[] = array_merge( $line, array( 'post' => $post['id'], 'title' => $post['title'], 'ext' => $post['ext'] ) );
				}
			}
		}
		usort( $out, static fn( $a, $b ) => (int) $a['at'] <=> (int) $b['at'] );
		return $out;
	}

	/**
	 * A person answers a post.
	 *
	 * @param array[] $files File records added with a change (see Optima_Social_Files).
	 * @return array|string The post as it now stands, or why not (see Optima_Social_Flow::answer, plus gone).
	 */
	public static function answer( int $post_id, array $person, string $kind, string $note, array $files = array() ) {
		$post = self::post( $post_id );
		$firm = $post ? self::firm( $post['firm'] ) : null;
		if ( ! $post || ! $firm || $post['firm'] !== $person['firm'] ) {
			return 'gone';
		}
		$result = Optima_Social_Flow::answer( $post, $person, $kind, self::text( $note, 2000 ), time(), self::order( $firm['id'], $post ), $firm['hours'] );
		if ( is_string( $result ) ) {
			return $result;
		}
		list( $flow, $lines ) = $result;
		$flow['handled']      = 0;
		if ( 'change' === $kind ) {
			$flow['files'] = array_merge( $post['files'], $files );
		}
		self::post_set( $post_id, $flow );
		self::post_log( $post_id, $lines );
		$say = array(
			'yes'    => 'said yes to',
			'change' => 'asked for a change on',
			'dont'   => 'said not to post',
			'undo'   => 'took back an answer on',
		);
		$firm['sample'] || Optima_Social::log( 'updated', $post_id, $post['title'], sprintf( 'Social Center: %1$s %2$s "%3$s" (version %4$d).', $person['name'], $say[ $kind ], $post['title'], $post['version'] ) );
		return self::post( $post_id );
	}

	/**
	 * A post arrives from the scheduling tool, new or changed.
	 *
	 * @param array $firm The firm.
	 * @param array $in   ext, title, caption, when, channels, ready, posted, posted_on,
	 *                    review_by, metrics, request, art, media (records already stored).
	 * @return array ext, id, state, version, event.
	 */
	public static function incoming( array $firm, array $in ): array {
		$ext   = (string) $in['ext'];
		$now   = time();
		$old   = self::post_by_ext( $firm['id'], $ext );
		$media = array_values( (array) ( $in['media'] ?? array() ) );
		$hash  = Optima_Social_Flow::hash( (string) $in['caption'], array_column( $media, 'sum' ) );
		$ready = ! empty( $in['ready'] );

		// Marked for a second look: what arrived says so, or the post keeps the mark it had.
		$second = array_key_exists( 'second', $in ) ? ! empty( $in['second'] ) : ( $old ? $old['second'] : false );

		list( $flow, $lines, $event ) = Optima_Social_Flow::incoming( $old, $hash, $ready, ! empty( $in['posted'] ), $now, self::order( $firm['id'], array( 'second' => $second ) ), $firm['hours'] );
		if ( $old && $second !== $old['second'] && 'posted' !== $flow['state'] ) {
			list( $flow, $more ) = Optima_Social_Flow::second( $flow, $second, $now, self::order( $firm['id'] ), $firm['hours'] );
			$lines               = array_merge( $lines, $more );
		}

		if ( $old ) {
			$id = $old['id'];
			wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => (string) $in['title'], 'post_content' => (string) $in['caption'] ) ) );
			$keep = array_column( $media, 'file' );
			foreach ( $old['media'] as $file ) {
				if ( ! in_array( $file['file'] ?? '', $keep, true ) ) {
					Optima_Social_Files::remove( $file );
				}
			}
		} else {
			$id = self::insert( self::POST, (string) $in['title'], (string) $in['caption'], $firm['id'] );
			if ( ! $id ) {
				return array( 'ext' => $ext, 'error' => 'save' );
			}
		}

		$set = array_merge(
			$flow,
			array(
				'ext'      => $ext,
				'when'     => (string) ( $in['when'] ?? '' ),
				'channels' => array_values( (array) ( $in['channels'] ?? array() ) ),
				'media'    => $media,
				'art'      => (string) ( $in['art'] ?? '' ),
				'ready'    => $ready ? 1 : 0,
				'second'   => $second ? 1 : 0,
			)
		);
		if ( isset( $in['metrics'] ) ) {
			$set['metrics'] = array_values( (array) $in['metrics'] );
		}
		if ( ! empty( $in['request'] ) ) {
			$set['request'] = (int) $in['request'];
		}
		if ( 'posted' === $flow['state'] && ( ! $old || '' === $old['posted'] ) ) {
			$set['posted'] = self::is_day( (string) ( $in['posted_on'] ?? '' ) ) ? (string) $in['posted_on'] : Optima_Social::today();
		}
		if ( 'waiting' === $flow['state'] && in_array( $event, array( 'ready', 'version' ), true ) && self::is_day( (string) ( $in['review_by'] ?? '' ) ) ) {
			$set['due'] = (int) strtotime( $in['review_by'] . ' 23:59:59 ' . wp_timezone_string() );
		}
		if ( 'posted_without_yes' === $event ) {
			$set['alarm']   = 1;
			$set['handled'] = 0;
		}
		if ( 'version' === $event ) {
			$set['files'] = array();
			foreach ( (array) ( $old['files'] ?? array() ) as $file ) {
				Optima_Social_Files::remove( $file );
			}
		}
		self::post_set( $id, $set );
		self::post_log( $id, $lines );

		if ( ! empty( $in['request'] ) ) {
			$request = self::request( (int) $in['request'] );
			if ( $request && $request['firm'] === $firm['id'] && $request['post'] !== $id ) {
				self::request_set( $request['id'], array( 'post' => $id, 'state' => 'working' ) );
			}
		}
		return array(
			'ext'     => $ext,
			'id'      => $id,
			'state'   => $flow['state'],
			'version' => $flow['version'],
			'event'   => $event,
		);
	}

	/* ---- Requests ----------------------------------------------------- */

	private static function request_shape( WP_Post $row ): array {
		$m = self::meta( $row->ID );
		return array(
			'id'      => (int) $row->ID,
			'firm'    => (int) $row->post_parent,
			'title'   => (string) $row->post_title,
			'what'    => (string) $row->post_content,
			'when'    => (string) ( $m['when'] ?? 'pick' ),
			'date'    => (string) ( $m['date'] ?? '' ),
			'files'   => array_values( (array) ( $m['files'] ?? array() ) ),
			'shows'   => (string) ( $m['shows'] ?? '' ),
			'person'  => (int) ( $m['person'] ?? 0 ),
			'name'    => (string) ( $m['name'] ?? '' ),
			'state'   => (string) ( $m['state'] ?? 'new' ),
			'say'     => (string) ( $m['say'] ?? '' ),
			'post'    => (int) ( $m['post'] ?? 0 ),
			'asks'    => array_values( (array) ( $m['asks'] ?? array() ) ),
			'below'   => ! empty( $m['below'] ),
			'desk'    => (int) ( $m['desk'] ?? 0 ),
			'at'      => (int) ( $m['at'] ?? strtotime( $row->post_date_gmt . ' UTC' ) ),
			'changed' => (int) get_post_meta( $row->ID, '_os_changed', true ),
		);
	}

	/** A firm's requests, newest first. */
	public static function requests( int $firm ): array {
		return array_map( array( __CLASS__, 'request_shape' ), self::rows( self::REQUEST, $firm, array( 'order' => 'DESC' ) ) );
	}

	public static function request( int $id ): ?array {
		$row = self::of_type( $id, self::REQUEST );
		return $row ? self::request_shape( $row ) : null;
	}

	/** A person asks for a post. Returns the request's id, or 0. */
	public static function request_add( array $firm, array $person, array $in ): int {
		$what = self::text( $in['what'] ?? '', 3000 );
		if ( '' === $what ) {
			return 0;
		}
		$one   = trim( (string) preg_replace( '/\s+/', ' ', $what ) );
		$title = strlen( $one ) > 70 ? rtrim( substr( $one, 0, 67 ) ) . '...' : $one;
		$id    = self::insert( self::REQUEST, $title, $what, $firm['id'] );
		if ( ! $id ) {
			return 0;
		}
		$when  = in_array( (string) ( $in['when'] ?? '' ), array( 'soon', 'day', 'pick' ), true ) ? (string) $in['when'] : 'pick';
		$files = array_values( (array) ( $in['files'] ?? array() ) );
		$shows = in_array( (string) ( $in['shows'] ?? '' ), array( 'no', 'ok', 'unsure' ), true ) ? (string) $in['shows'] : '';
		self::put(
			$id,
			array(
				'when'   => $when,
				'date'   => 'day' === $when && self::is_day( (string) ( $in['date'] ?? '' ) ) ? (string) $in['date'] : '',
				'files'  => $files,
				'shows'  => $files ? $shows : '',
				'person' => $person['id'],
				'name'   => $person['name'],
				'state'  => 'new',
				'below'  => Optima_Social_Flow::below( $what, $firm['floor'] ) ? 1 : 0,
				'at'     => time(),
			)
		);
		$firm['sample'] || Optima_Social::log( 'created', $id, $title, sprintf( 'Social Center: %1$s asked for a post: "%2$s".', $person['name'], $title ) );
		return $id;
	}

	/** Change details on a request. */
	public static function request_set( int $id, array $in ): void {
		if ( ! self::of_type( $id, self::REQUEST ) ) {
			return;
		}
		$m = self::meta( $id );
		foreach ( array( 'state', 'say', 'post', 'asks', 'desk', 'files' ) as $key ) {
			if ( array_key_exists( $key, $in ) ) {
				$m[ $key ] = $in[ $key ];
			}
		}
		self::put( $id, $m );
	}

	/** A person asks about a request. One open question at a time. */
	public static function request_ask( int $id, array $person, string $text ): bool {
		$request = self::request( $id );
		$text    = self::text( $text, 2000 );
		if ( ! $request || $request['firm'] !== $person['firm'] || '' === $text ) {
			return false;
		}
		$asks   = $request['asks'];
		$asks[] = array(
			'at'       => time(),
			'text'     => $text,
			'person'   => $person['id'],
			'name'     => $person['name'],
			'answered' => 0,
		);
		self::request_set( $id, array( 'asks' => $asks ) );
		return true;
	}

	/** Mark every open question on a request as answered. */
	public static function request_answered( int $id ): void {
		$request = self::request( $id );
		if ( ! $request ) {
			return;
		}
		$asks = $request['asks'];
		foreach ( $asks as $i => $ask ) {
			$asks[ $i ]['answered'] = 1;
		}
		self::request_set( $id, array( 'asks' => $asks ) );
	}

	/* ---- What changed ------------------------------------------------- */

	/**
	 * Posts or requests of a firm that changed after a time, oldest change first.
	 *
	 * @return array[]
	 */
	public static function changed( string $type, int $firm, int $since ): array {
		$rows = self::rows(
			$type,
			$firm,
			array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- the routine's read, a few times a day.
					array(
						'key'     => '_os_changed',
						'value'   => $since,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		$out = array_map( array( __CLASS__, self::POST === $type ? 'post_shape' : 'request_shape' ), $rows );
		usort( $out, static fn( $a, $b ) => $a['changed'] <=> $b['changed'] );
		return $out;
	}
}
