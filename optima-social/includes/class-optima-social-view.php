<?php
/**
 * What one person sees: the firm's posts, requests and last month's results,
 * shaped for the page. The page asks for this each time it opens and after
 * every answer, so it always shows what is true on the site.
 *
 * @package Optima_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Social_View {

	/** A place a post goes, in the words a firm uses. */
	const PLACES = array(
		'facebook'  => 'Facebook',
		'instagram' => 'Instagram',
		'linkedin'  => 'LinkedIn',
		'google'    => 'your Google listing',
		'blog'      => 'the blog on your website',
		'x'         => 'X',
		'youtube'   => 'YouTube',
		'tiktok'    => 'TikTok',
		'threads'   => 'Threads',
	);

	/** The same places as a short label beside a number. */
	const SHORT = array(
		'google' => 'Google listing',
		'blog'   => 'Blog',
	);

	public static function place( string $channel ): string {
		return self::PLACES[ $channel ] ?? ucfirst( $channel );
	}

	public static function short( string $channel ): string {
		return self::SHORT[ $channel ] ?? self::place( $channel );
	}

	/** The shape of a post's picture: portrait, wide or land. */
	private static function shape( array $post ): string {
		$first = $post['media'][0] ?? array();
		if ( ! empty( $first['w'] ) && ! empty( $first['h'] ) ) {
			$ratio = $first['w'] / $first['h'];
			return $ratio < 0.95 ? 'portrait' : ( $ratio > 1.55 ? 'wide' : 'land' );
		}
		if ( array_intersect( $post['channels'], array( 'blog', 'linkedin', 'youtube' ) ) && ! array_intersect( $post['channels'], array( 'facebook', 'instagram' ) ) ) {
			return 'wide';
		}
		return in_array( 'google', $post['channels'], true ) ? 'land' : 'portrait';
	}

	/** One post, as one person sees it. */
	public static function post( array $post, array $person, array $order ): array {
		$see  = Optima_Social_Flow::seen_as( $post, $person['step'] );
		$mine = ! empty( $post['answers'][ $person['step'] ] ) && (int) $post['answers'][ $person['step'] ]['person'] === $person['id'];
		$last = $order ? max( $order ) : 0;
		$art  = array();
		foreach ( $post['media'] as $file ) {
			$url = Optima_Social_Files::url( $file );
			if ( '' !== $url ) {
				$art[] = array(
					'url'   => $url,
					'image' => 0 === strpos( (string) ( $file['type'] ?? '' ), 'image/' ) && 'image/heic' !== ( $file['type'] ?? '' ),
					'video' => 'video' === ( $file['kind'] ?? '' ),
					'view'  => (string) ( $file['view'] ?? '' ),
				);
			}
		}
		return array(
			'id'     => $post['id'],
			'title'  => $post['title'],
			'words'  => $post['words'],
			'date'   => $post['when'],
			'out'    => $post['posted'],
			'places' => array_map( array( __CLASS__, 'place' ), $post['channels'] ),
			'art'    => $art,
			'sample' => $post['art'],
			'shape'  => self::shape( $post ),
			'see'    => $see,
			'mine'   => $mine,
			'undo'   => Optima_Social_Flow::can_undo( $post, $person['step'], $person['id'] ),
			'note'   => in_array( $post['state'], array( 'changes', 'declined' ), true ) ? $post['note'] : '',
			'by'     => 'waiting' === $post['state'] ? Optima_Social::ymd( $post['due'] ) : '',
			'second' => $person['step'] < $last,
			'v'      => $post['version'],
		);
	}

	/** Everything the page needs for one person. */
	public static function state( array $firm, array $person, bool $preview, bool $can ): array {
		$order   = Optima_Social_Store::order( $firm['id'] );
		$all     = Optima_Social_Store::posts( $firm['id'] );
		$posts   = array();
		$by_id   = array();
		$writing = 0;
		foreach ( $all as $post ) {
			$by_id[ $post['id'] ] = $post;
			if ( 'writing' === $post['state'] ) {
				++$writing;
				continue; // Not ready to show yet.
			}
			if ( 'changes' === $post['state'] ) {
				++$writing; // Back with us for a fix.
			}
			// The steps this post takes. A post that skips this person's step is not theirs to see.
			$steps = Optima_Social_Store::order( $firm['id'], $post );
			if ( $order && ! in_array( $person['step'], $steps, true ) && in_array( $person['step'], $order, true ) ) {
				continue;
			}
			$posts[] = self::post( $post, $person, $steps );
		}

		$requests = array();
		foreach ( Optima_Social_Store::requests( $firm['id'] ) as $request ) {
			$linked = $request['post'] && isset( $by_id[ $request['post'] ] ) ? $by_id[ $request['post'] ] : null;
			$open   = false;
			foreach ( $request['asks'] as $ask ) {
				$open = $open || empty( $ask['answered'] );
			}
			if ( ! $linked && 'closed' !== $request['state'] ) {
				++$writing; // A request with a post is counted once, as its post.
			}
			$requests[] = array(
				'id'     => $request['id'],
				'title'  => $request['title'],
				'post'   => $linked && 'writing' !== $linked['state'] ? $linked['id'] : 0,
				'state'  => $request['state'],
				'say'    => $request['say'],
				'asked'  => $open,
				'held'   => 'unsure' === $request['shows'] && ! $linked && 'closed' !== $request['state'],
			);
		}

		$today = Optima_Social::today();
		return array(
			'firm'     => $firm['name'],
			'name'     => (string) strtok( $person['name'], ' ' ),
			'preview'  => $preview,
			'can'      => $can,
			'sample'   => $firm['sample'],
			'today'    => $today,
			'two'      => count( $order ) > 1,
			'posts'    => $posts,
			'requests' => $requests,
			'writing'  => $writing,
			'results'  => self::results( $firm, $all, $today ),
			'max_mb'   => (int) Optima_Social::get( 'max_mb' ),
		);
	}

	/**
	 * Last month's posts and how many people saw each one. One row per post and
	 * place; no totals for the firm.
	 */
	public static function results( array $firm, array $posts, string $today ): array {
		$first = strtotime( gmdate( 'Y-m-01', strtotime( $today . ' 12:00:00' ) ) . ' -1 month' );
		$from  = gmdate( 'Y-m-01', $first );
		$to    = gmdate( 'Y-m-t', $first );
		$rows  = array();
		$out   = 0;
		$quiet = 0;
		foreach ( $posts as $post ) {
			if ( 'posted' !== $post['state'] || $post['posted'] < $from || $post['posted'] > $to ) {
				continue;
			}
			++$out;
			$counted = array();
			foreach ( $post['metrics'] as $metric ) {
				$n = (int) ( $metric['n'] ?? 0 );
				if ( $n > 0 ) {
					$counted[] = (string) ( $metric['channel'] ?? '' );
					$rows[]    = array(
						'title' => $post['title'],
						'place' => self::short( (string) ( $metric['channel'] ?? '' ) ),
						'n'     => $n,
						'unit'  => 'views' === ( $metric['unit'] ?? '' ) ? 'views' : 'people',
					);
				}
			}
			if ( in_array( 'google', $post['channels'], true ) && ! in_array( 'google', $counted, true ) ) {
				++$quiet;
			}
		}
		usort( $rows, static fn( $a, $b ) => $b['n'] <=> $a['n'] );
		return array(
			'month'  => gmdate( 'F', $first ),
			'year'   => gmdate( 'Y', $first ),
			'from'   => gmdate( 'M j', $first ),
			'to'     => gmdate( 'j, Y', strtotime( $to ) ),
			'out'    => $out,
			'rows'   => array_slice( $rows, 0, 12 ),
			'google' => $quiet,
			'recon'  => $firm['recon'],
		);
	}
}
