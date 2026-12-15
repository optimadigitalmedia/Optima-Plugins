<?php
/**
 * Overview's words, worked out from plain facts (Joy, 2026-12-09: one "Do this
 * next" card, a short setup checklist, one status sentence).
 *
 * Only text and order live here, so it runs without WordPress
 * (tools/tests/build-overview-glance.php). Optima_Hub_Overview gathers the
 * facts and draws the screen. The Do this next card reuses the Updates status
 * line (Optima_Hub_Update_Report::next()), so Overview and Updates never
 * disagree on what comes first.
 *
 * @package Optima_Build
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Hub_Glance {

	/** The setup checklist, in order: key => what to do. */
	public static function setup(): array {
		return array(
			'details'    => __( 'Fill in the business details', 'optima-build' ),
			'dashboards' => __( 'Link the dashboards', 'optima-build' ),
			'theme_key'  => __( 'Save the theme key', 'optima-build' ),
			'email'      => __( 'Make sure email sends', 'optima-build' ),
			'lock'       => __( 'Turn the site lock on', 'optima-build' ),
		);
	}

	/**
	 * The setup checklist: one row per item, each with whether it is done and
	 * where to go to do it. A key missing from $f counts as done (the feature is
	 * not on this site, so there is nothing to set up).
	 *
	 * @param array $f    details, dashboards, theme_key, email, lock: bool each (true when done).
	 * @param array $urls key => the screen that does it.
	 * @return array<int,array{key:string,label:string,done:bool,url:string}>
	 */
	public static function checklist( array $f, array $urls = array() ): array {
		$out = array();
		foreach ( self::setup() as $key => $label ) {
			if ( ! array_key_exists( $key, $f ) || null === $f[ $key ] ) {
				continue;
			}
			$out[] = array(
				'key'   => $key,
				'label' => $label,
				'done'  => (bool) $f[ $key ],
				'url'   => (string) ( $urls[ $key ] ?? '' ),
			);
		}
		return $out;
	}

	/** Is every checklist item done? Then the checklist hides. */
	public static function complete( array $list ): bool {
		return ! array_filter( $list, static fn( $row ) => ! $row['done'] );
	}

	/**
	 * The Do this next card: the first thing that needs someone.
	 *
	 * Order: what the Updates status line says needs doing (unless it says all is
	 * well), then anything waiting in the Inbox, then the first open setup item,
	 * then "All good, nothing to do."
	 *
	 * @param array  $next  From Optima_Hub_Update_Report::next(), plus 'url' (where its button goes) and 'button' (its words).
	 * @param int    $inbox The one Inbox count.
	 * @param array  $list  From checklist().
	 * @param string $inbox_url Where the Inbox is.
	 * @return array{state:string,head:string,detail:string,button:string,url:string}
	 */
	public static function do_next( array $next, int $inbox, array $list, string $inbox_url = '' ): array {
		$state = (string) ( $next['state'] ?? 'good' );
		if ( '' !== (string) ( $next['head'] ?? '' ) && 'good' !== $state ) {
			return array(
				'state'  => 'bad' === $state ? 'bad' : 'warn',
				'head'   => (string) $next['head'],
				'detail' => (string) ( $next['detail'] ?? '' ),
				'button' => '' !== (string) ( $next['button'] ?? '' ) ? (string) $next['button'] : __( 'Open Updates', 'optima-build' ),
				'url'    => (string) ( $next['url'] ?? '' ),
			);
		}
		if ( $inbox > 0 ) {
			return array(
				'state'  => 'warn',
				/* translators: %d: items waiting in the Inbox */
				'head'   => sprintf( _n( '%d thing waits in the Inbox.', '%d things wait in the Inbox.', $inbox, 'optima-build' ), $inbox ),
				'detail' => __( 'Open it and handle the first one.', 'optima-build' ),
				'button' => __( 'Open the Inbox', 'optima-build' ),
				'url'    => $inbox_url,
			);
		}
		foreach ( $list as $row ) {
			if ( ! $row['done'] ) {
				return array(
					'state'  => 'warn',
					'head'   => $row['label'] . '.',
					'detail' => __( 'One step left to finish setting up this site.', 'optima-build' ),
					'button' => __( 'Do it now', 'optima-build' ),
					'url'    => $row['url'],
				);
			}
		}
		return array(
			'state'  => 'good',
			'head'   => __( 'All good, nothing to do.', 'optima-build' ),
			'detail' => (string) ( $next['detail'] ?? '' ),
			'button' => '',
			'url'    => '',
		);
	}

	/**
	 * The one status sentence: site health, then what waits.
	 *
	 * @param string $health  good, warn or bad.
	 * @param string $text    The Site health sentence, used when it is not good.
	 * @param int    $updates Plugin updates waiting.
	 * @param int    $inbox   The one Inbox count.
	 */
	public static function sentence( string $health, string $text, int $updates, int $inbox ): string {
		$lead    = 'good' === $health ? __( 'The site is working.', 'optima-build' ) : $text;
		$waiting = array();
		if ( $updates ) {
			/* translators: %d: updates waiting */
			$waiting[] = sprintf( _n( '%d update', '%d updates', $updates, 'optima-build' ), $updates );
		}
		if ( $inbox ) {
			/* translators: %d: items in the Inbox */
			$waiting[] = sprintf( _n( '%d Inbox item', '%d Inbox items', $inbox, 'optima-build' ), $inbox );
		}
		return $waiting
			/* translators: 1: health sentence, 2: list of what is waiting */
			? sprintf( __( '%1$s %2$s waiting.', 'optima-build' ), $lead, implode( __( ' and ', 'optima-build' ), $waiting ) )
			/* translators: %s: health sentence */
			: sprintf( __( '%s Nothing is waiting.', 'optima-build' ), $lead );
	}

	/**
	 * "3 dashboards not linked", or '' when all are.
	 *
	 * @param int $missing Dashboards with no address in the setup file.
	 */
	public static function unlinked( int $missing ): string {
		/* translators: %d: dashboards with no link yet */
		return $missing ? sprintf( _n( '%d dashboard not linked.', '%d dashboards not linked.', $missing, 'optima-build' ), $missing ) : '';
	}
}
