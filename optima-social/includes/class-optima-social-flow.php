<?php
/**
 * The steps a post takes, as plain functions with no WordPress calls, so the
 * rules can be tested on their own (tools/tests/social-flow.php).
 *
 * A post is a small record:
 *   state    writing, waiting, changes, approved, declined or posted
 *   step     the approval step it waits at (1 or 2) while waiting
 *   due      when that step should be answered by (a time, 0 when not waiting)
 *   answers  step => [ person, name, kind, at ] for the current version only
 *   version  goes up by one each time the words or the art change
 *   hash     the words and the art of the current version
 *   note     what the firm typed with a change or a "don't post"
 *
 * The rules:
 * - An answer belongs to one exact version. New words or new art make a new
 *   version, clear every answer and ask again from the first step.
 * - A firm has one or two approval steps. A yes at the last step approves the
 *   post. A change or a "don't post" at any step stops it.
 * - Nothing here ever approves a post by itself. A time limit only decides
 *   when a reminder goes out.
 * - A person can undo their own answer until the post is out, unless a later
 *   step has already answered.
 *
 * @package Optima_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Social_Flow {

	const STATES = array( 'writing', 'waiting', 'changes', 'approved', 'declined', 'posted' );

	/** Hours a step has when the firm set none. */
	const HOURS = 48;

	/** A post record with every key present. */
	public static function shape( array $post ): array {
		return array(
			'state'   => in_array( (string) ( $post['state'] ?? '' ), self::STATES, true ) ? (string) $post['state'] : 'writing',
			'step'    => (int) ( $post['step'] ?? 0 ),
			'due'     => (int) ( $post['due'] ?? 0 ),
			'answers' => is_array( $post['answers'] ?? null ) ? $post['answers'] : array(),
			'version' => max( 1, (int) ( $post['version'] ?? 1 ) ),
			'hash'    => (string) ( $post['hash'] ?? '' ),
			'note'    => (string) ( $post['note'] ?? '' ),
		);
	}

	/**
	 * The words and the art as one value. Line endings and outer spaces do not
	 * count as a change; anything else does.
	 *
	 * @param string   $caption The words people will read.
	 * @param string[] $art     One checksum per picture, in order.
	 */
	public static function hash( string $caption, array $art ): string {
		$words = trim( str_replace( array( "\r\n", "\r" ), "\n", $caption ) );
		return hash( 'sha256', $words . "\n\x1e" . implode( "\x1e", array_map( 'strval', array_values( $art ) ) ) );
	}

	/**
	 * The steps that have someone to answer them, lowest first.
	 *
	 * @param int[] $steps The step of every person whose link is on.
	 * @return int[] array( 1 ), array( 1, 2 ), array( 2 ) or an empty array.
	 */
	public static function order( array $steps ): array {
		$order = array_values( array_unique( array_filter( array_map( 'intval', $steps ), static fn( $s ) => 1 === $s || 2 === $s ) ) );
		sort( $order );
		return $order;
	}

	/**
	 * The steps one post takes. A firm can keep its second step for some posts
	 * only ($some): then a post goes to step 2 only when it is marked for a
	 * second look, and every other post is done after step 1.
	 *
	 * @param int[] $order  The firm's steps (see order()).
	 * @param bool  $some   True when step 2 looks at marked posts only.
	 * @param bool  $second True when this post is marked for a second look.
	 * @return int[]
	 */
	public static function order_for( array $order, bool $some, bool $second ): array {
		if ( $some && ! $second && in_array( 1, $order, true ) ) {
			return array( 1 );
		}
		return $order;
	}

	/**
	 * A post's second look is switched on or off (only matters where the firm
	 * keeps step 2 for some posts). Switched on after step 1 said yes, the post
	 * goes back to waiting, at step 2, and step 1's yes stands. Switched off
	 * while step 2 has it, step 1's yes is enough and the post is ready.
	 *
	 * @param int[] $order The firm's steps, all of them.
	 * @return array array( post, log lines ).
	 */
	public static function second( array $post, bool $on, int $now, array $order, array $hours ): array {
		$post  = self::shape( $post );
		$both  = in_array( 1, $order, true ) && in_array( 2, $order, true );
		$blank = array( 'id' => 0, 'name' => '', 'email' => '', 'step' => 0 );
		$line  = self::line( $on ? 'second_on' : 'second_off', $post, $blank, $now );
		if ( $both && $on && 'approved' === $post['state'] && empty( $post['answers'][2] ) ) {
			$post['state'] = 'waiting';
			$post['step']  = 2;
			$post['due']   = $now + self::limit( $hours, 2 );
		} elseif ( $both && ! $on && 'waiting' === $post['state'] && 2 === $post['step'] && ! empty( $post['answers'][1] ) ) {
			$post['state'] = 'approved';
			$post['due']   = 0;
		}
		return array( $post, array( $line ) );
	}

	/** The time limit for a step, in seconds. */
	private static function limit( array $hours, int $step ): int {
		$h = (int) ( $hours[ $step ] ?? self::HOURS );
		return max( 1, $h ) * 3600;
	}

	/** Put a post in front of the firm, at its first step. */
	public static function ask( array $post, int $now, array $order, array $hours ): array {
		$post['answers'] = array();
		$post['note']    = '';
		if ( ! $order ) {
			// Nobody at the firm can answer yet: it stays with us.
			$post['state'] = 'writing';
			$post['step']  = 0;
			$post['due']   = 0;
			return $post;
		}
		$post['state'] = 'waiting';
		$post['step']  = $order[0];
		$post['due']   = $now + self::limit( $hours, $order[0] );
		return $post;
	}

	/** One line for the approval record. */
	private static function line( string $kind, array $post, array $who, int $now, string $note = '' ): array {
		return array(
			'at'      => $now,
			'kind'    => $kind,
			'person'  => (int) ( $who['id'] ?? 0 ),
			'name'    => (string) ( $who['name'] ?? '' ),
			'email'   => (string) ( $who['email'] ?? '' ),
			'step'    => (int) ( $who['step'] ?? 0 ),
			'version' => (int) $post['version'],
			'hash'    => (string) $post['hash'],
			'note'    => $note,
		);
	}

	/**
	 * A person answers a post.
	 *
	 * @param array  $post   The post record.
	 * @param array  $person id, name, email, step.
	 * @param string $kind   yes, change, dont or undo.
	 * @param string $note   What they typed (a change needs one).
	 * @param int    $now    The time of the answer.
	 * @param int[]  $order  The firm's steps (see order()).
	 * @param array  $hours  step => hours.
	 * @return array|string array( post, log lines ), or why not: posted, later,
	 *                      nothing, not_waiting, not_yours, note, kind.
	 */
	public static function answer( array $post, array $person, string $kind, string $note, int $now, array $order, array $hours ) {
		$post = self::shape( $post );
		$step = (int) ( $person['step'] ?? 0 );
		$note = trim( $note );
		if ( 'posted' === $post['state'] ) {
			return 'posted';
		}
		if ( ! in_array( $step, $order, true ) ) {
			return 'not_yours';
		}

		if ( 'undo' === $kind ) {
			if ( empty( $post['answers'][ $step ] ) ) {
				return 'nothing';
			}
			if ( (int) ( $post['answers'][ $step ]['person'] ?? 0 ) !== (int) ( $person['id'] ?? 0 ) ) {
				return 'not_yours';
			}
			foreach ( array_keys( $post['answers'] ) as $answered ) {
				if ( (int) $answered > $step ) {
					return 'later';
				}
			}
			$line = self::line( 'undo', $post, $person, $now, (string) ( $post['answers'][ $step ]['kind'] ?? '' ) );
			unset( $post['answers'][ $step ] );
			$post['state'] = 'waiting';
			$post['step']  = $step;
			$post['due']   = $now + self::limit( $hours, $step );
			$post['note']  = '';
			return array( $post, array( $line ) );
		}

		if ( ! in_array( $kind, array( 'yes', 'change', 'dont' ), true ) ) {
			return 'kind';
		}
		if ( 'waiting' !== $post['state'] ) {
			return 'not_waiting';
		}
		if ( $post['step'] !== $step ) {
			return 'not_yours';
		}
		if ( 'change' === $kind && '' === $note ) {
			return 'note';
		}

		$post['answers'][ $step ] = array(
			'person' => (int) ( $person['id'] ?? 0 ),
			'name'   => (string) ( $person['name'] ?? '' ),
			'kind'   => $kind,
			'at'     => $now,
		);
		$line = self::line( $kind, $post, $person, $now, 'yes' === $kind ? '' : $note );

		if ( 'yes' === $kind ) {
			$next = 0;
			foreach ( $order as $s ) {
				if ( $s > $step ) {
					$next = $s;
					break;
				}
			}
			if ( $next ) {
				$post['step'] = $next;
				$post['due']  = $now + self::limit( $hours, $next );
			} else {
				$post['state'] = 'approved';
				$post['due']   = 0;
			}
		} else {
			$post['state'] = 'change' === $kind ? 'changes' : 'declined';
			$post['note']  = $note;
			$post['due']   = 0;
		}
		return array( $post, array( $line ) );
	}

	/**
	 * The scheduling tool's side of a post arrives.
	 *
	 * @param array|null $post   The post record, or null for a post seen for the first time.
	 * @param string     $hash   The words and art that arrived (see hash()).
	 * @param bool       $ready  True when it is ready for the firm to look at.
	 * @param bool       $posted True when it has gone out.
	 * @param int        $now    The time it arrived.
	 * @param int[]      $order  The firm's steps.
	 * @param array      $hours  step => hours.
	 * @return array array( post, log lines, event ). Event: new, ready, version,
	 *               posted, posted_without_yes or '' when nothing changed.
	 */
	public static function incoming( ?array $post, string $hash, bool $ready, bool $posted, int $now, array $order, array $hours ): array {
		$system = array( 'id' => 0, 'name' => '', 'email' => '', 'step' => 0 );
		if ( null === $post ) {
			$post = self::shape( array( 'hash' => $hash ) );
			$log  = array();
			if ( $posted ) {
				// Already out before this site ever saw it: kept for the record, never shown as approved here.
				$post['state'] = 'posted';
				$log[]         = self::line( 'posted_unseen', $post, $system, $now );
				return array( $post, $log, 'posted' );
			}
			if ( $ready ) {
				$post = self::ask( $post, $now, $order, $hours );
			}
			return array( $post, $log, 'waiting' === $post['state'] ? 'ready' : 'new' );
		}

		$post = self::shape( $post );
		if ( 'posted' === $post['state'] ) {
			return array( $post, array(), '' );
		}
		if ( $posted ) {
			$fine = 'approved' === $post['state'] && $hash === $post['hash'];
			$line = self::line( $fine ? 'posted' : 'posted_without_yes', $post, $system, $now );
			$post['state'] = 'posted';
			$post['due']   = 0;
			return array( $post, array( $line ), $fine ? 'posted' : 'posted_without_yes' );
		}
		if ( $hash !== $post['hash'] ) {
			$log = array();
			foreach ( $post['answers'] as $a ) {
				if ( 'yes' === ( $a['kind'] ?? '' ) ) {
					// The yes was for other words or other art. It no longer counts.
					$log[] = self::line( 'void', $post, array( 'id' => (int) $a['person'], 'name' => (string) $a['name'], 'email' => '', 'step' => 0 ), $now, 'The words or the art changed' );
				}
			}
			++$post['version'];
			$post['hash'] = $hash;
			$log[]        = self::line( 'version', $post, $system, $now );
			if ( $ready ) {
				$post = self::ask( $post, $now, $order, $hours );
			} else {
				$post['state']   = 'writing';
				$post['step']    = 0;
				$post['due']     = 0;
				$post['answers'] = array();
				$post['note']    = '';
			}
			return array( $post, $log, 'version' );
		}
		if ( $ready && 'writing' === $post['state'] ) {
			return array( self::ask( $post, $now, $order, $hours ), array(), 'ready' );
		}
		return array( $post, array(), '' );
	}

	/**
	 * The firm's people changed. A post waiting at a step nobody holds any more
	 * is asked again from the first step, and a finished post nobody could
	 * answer before is put in front of the firm now that someone can.
	 *
	 * @return array array( post, log lines ).
	 */
	public static function reorder( array $post, bool $ready, int $now, array $order, array $hours ): array {
		$post = self::shape( $post );
		if ( 'waiting' === $post['state'] && ! in_array( $post['step'], $order, true ) ) {
			$line = self::line( 'reset', $post, array( 'id' => 0, 'name' => '', 'email' => '', 'step' => 0 ), $now, 'The approval order changed' );
			return array( self::ask( $post, $now, $order, $hours ), array( $line ) );
		}
		if ( 'writing' === $post['state'] && $ready && $order ) {
			return array( self::ask( $post, $now, $order, $hours ), array() );
		}
		return array( $post, array() );
	}

	/**
	 * Every dollar amount written in a sentence, as whole dollars.
	 * "$250,000", "$1.2 million", "$750k" and "2 million dollars" all count.
	 *
	 * @return int[]
	 */
	public static function amounts( string $text ): array {
		$out = array();
		if ( preg_match_all( '/(\$\s*)?(\d{1,3}(?:,\d{3})+|\d+(?:\.\d+)?)\s*(million|mil|m|thousand|k)?\b(\s*dollars)?/i', $text, $found, PREG_SET_ORDER ) ) {
			foreach ( $found as $m ) {
				$unit = strtolower( (string) ( $m[3] ?? '' ) );
				if ( '' === ( $m[1] ?? '' ) && '' === ( $m[4] ?? '' ) && ! in_array( $unit, array( 'million', 'mil' ), true ) ) {
					continue; // A bare number is a date, a count or a time, not money.
				}
				$n = (float) str_replace( ',', '', $m[2] );
				if ( in_array( $unit, array( 'million', 'mil', 'm' ), true ) ) {
					$n *= 1000000;
				} elseif ( in_array( $unit, array( 'thousand', 'k' ), true ) ) {
					$n *= 1000;
				}
				$out[] = (int) round( $n );
			}
		}
		return $out;
	}

	/**
	 * Does a request name a result under the firm's line? True only when it
	 * names at least one amount and the largest one is below the line.
	 */
	public static function below( string $text, int $floor ): bool {
		$amounts = self::amounts( $text );
		return $floor > 0 && $amounts && max( $amounts ) < $floor;
	}

	/**
	 * How one person sees a post.
	 *
	 * @return string waiting (their turn), first (an earlier step looks first),
	 *                next (they said yes, a later step looks next), changes,
	 *                approved, declined, posted or writing.
	 */
	public static function seen_as( array $post, int $step ): string {
		$post = self::shape( $post );
		if ( 'waiting' !== $post['state'] ) {
			return $post['state'];
		}
		if ( $post['step'] === $step ) {
			return 'waiting';
		}
		return $post['step'] < $step ? 'first' : 'next';
	}

	/** Can this person take back their answer on this post? */
	public static function can_undo( array $post, int $step, int $person ): bool {
		$post = self::shape( $post );
		if ( 'posted' === $post['state'] || empty( $post['answers'][ $step ] ) || (int) ( $post['answers'][ $step ]['person'] ?? 0 ) !== $person ) {
			return false;
		}
		foreach ( array_keys( $post['answers'] ) as $answered ) {
			if ( (int) $answered > $step ) {
				return false;
			}
		}
		return true;
	}
}
