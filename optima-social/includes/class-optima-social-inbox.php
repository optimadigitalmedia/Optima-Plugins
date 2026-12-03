<?php
/**
 * What the Social Center puts on Optima's Inbox: one kind, "social", for
 * everything a firm did that now waits on us.
 *
 *   - a new request for a post (flagged when it names a result under the
 *     firm's line, or when a client may be in a picture)
 *   - a question about a request
 *   - a change a firm asked for, or a post a firm said not to run
 *   - a post that went out without the firm's yes (should never happen; it
 *     is checked every time a post comes in)
 *
 * Optima Build's Inbox merges these rows in. The Social screen shows the
 * same list at the top, with a button to mark each one handled.
 *
 * @package Optima_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Social_Inbox {

	/** Rows shown on the Inbox; the count always covers every item. */
	const SHOW = 5;

	/**
	 * Everything waiting on Optima, most pressing first.
	 *
	 * @return array[] kind (alarm, request, ask, change, dont), firm, id, title, note, url.
	 */
	public static function waiting(): array {
		$rows = array();
		foreach ( Optima_Social_Store::firms() as $firm ) {
			if ( $firm['sample'] ) {
				continue;
			}
			$url = Optima_Social_Admin::url( array( 'firm' => $firm['id'] ) );
			foreach ( Optima_Social_Store::posts( $firm['id'] ) as $post ) {
				if ( $post['handled'] ) {
					continue;
				}
				if ( $post['alarm'] ) {
					$rows[] = array(
						'kind'  => 'alarm',
						'rank'  => 0,
						'firm'  => $firm['name'],
						'id'    => $post['id'],
						'title' => sprintf( /* translators: %s: post title */ __( 'Went out without the firm’s yes: %s', 'optima-social' ), $post['title'] ),
						'note'  => __( 'Check the scheduling tool now, then tell the firm.', 'optima-social' ),
						'url'   => $url,
					);
				} elseif ( 'changes' === $post['state'] || 'declined' === $post['state'] ) {
					$rows[] = array(
						'kind'  => 'changes' === $post['state'] ? 'change' : 'dont',
						'rank'  => 2,
						'firm'  => $firm['name'],
						'id'    => $post['id'],
						'title' => 'changes' === $post['state']
							? sprintf( /* translators: %s: post title */ __( 'Change asked for: %s', 'optima-social' ), $post['title'] )
							: sprintf( /* translators: %s: post title */ __( 'Firm said not to post: %s', 'optima-social' ), $post['title'] ),
						'note'  => '' !== $post['note'] ? $post['note'] : __( 'No note.', 'optima-social' ),
						'url'   => $url,
					);
				}
			}
			foreach ( Optima_Social_Store::requests( $firm['id'] ) as $request ) {
				if ( 'new' === $request['state'] ) {
					$note = sprintf( /* translators: %s: person's name */ __( 'From %s.', 'optima-social' ), $request['name'] );
					if ( $request['below'] ) {
						$note .= ' ' . __( 'It names a result under the firm’s line. Do not draft it.', 'optima-social' );
					}
					if ( 'unsure' === $request['shows'] ) {
						$note .= ' ' . __( 'A client may be in a picture. Hold the files until the firm confirms written permission.', 'optima-social' );
					}
					$rows[] = array(
						'kind'  => 'request',
						'rank'  => 1,
						'firm'  => $firm['name'],
						'id'    => $request['id'],
						'title' => sprintf( /* translators: %s: request title */ __( 'New request: %s', 'optima-social' ), $request['title'] ),
						'note'  => $note,
						'url'   => $url,
					);
				}
				foreach ( $request['asks'] as $ask ) {
					if ( empty( $ask['answered'] ) ) {
						$rows[] = array(
							'kind'  => 'ask',
							'rank'  => 1,
							'firm'  => $firm['name'],
							'id'    => $request['id'],
							'title' => sprintf( /* translators: %s: request title */ __( 'Question about: %s', 'optima-social' ), $request['title'] ),
							'note'  => (string) $ask['name'] . ': ' . (string) $ask['text'],
							'url'   => $url,
						);
						break;
					}
				}
			}
		}
		usort( $rows, static fn( $a, $b ) => $a['rank'] <=> $b['rank'] );
		return $rows;
	}

	/**
	 * @return array<string, array{label:string, who:string, count:int, url:string, link:string, cap:string, rows:array}>
	 */
	public static function kinds(): array {
		$waiting = self::waiting();
		if ( ! $waiting ) {
			return array();
		}
		$rows = array();
		foreach ( array_slice( $waiting, 0, self::SHOW ) as $row ) {
			$rows[] = array(
				'title' => $row['firm'] . ': ' . $row['title'],
				'note'  => $row['note'],
				'url'   => $row['url'],
			);
		}
		return array(
			'social' => array(
				'label' => __( 'Social posts waiting on us', 'optima-social' ),
				'who'   => 'optima',
				'count' => count( $waiting ),
				'url'   => Optima_Social_Admin::url(),
				'link'  => __( 'Open Social', 'optima-social' ),
				'cap'   => 'manage_options',
				'rows'  => $rows,
			),
		);
	}
}
