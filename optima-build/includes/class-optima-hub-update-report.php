<?php
/**
 * Optima tools, Updates: the words of the screen, worked out from plain facts.
 *
 * Three things live here, ported from the upstream Build (0.13.0 and 0.14.0):
 * the update report copied for the chat (one plain-text block, in the same
 * order as the screen), the six steps in a few words each, and the status line
 * on top. Only text building lives here, so it runs without WordPress
 * (tools/tests/build-update-report.php). Optima_Hub_Updates gathers the facts
 * and draws the screen; the Site health part of the report is the Site health
 * copy, word for word.
 *
 * @package Optima_Build
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Hub_Update_Report {

	/** Optima Core goes first among waiting updates: every other Optima plugin calls it. */
	const CORE = 'optima-core';

	/**
	 * Plugin rows with every waiting update on top, Optima Core first among them,
	 * then the rest, each group by name.
	 *
	 * @param array<int,array{slug:string,name:string,available:string}> $rows
	 * @return array<int,array>
	 */
	public static function sort( array $rows ): array {
		usort(
			$rows,
			static function ( array $a, array $b ): int {
				$wait_a = '' !== (string) ( $a['available'] ?? '' );
				$wait_b = '' !== (string) ( $b['available'] ?? '' );
				if ( $wait_a !== $wait_b ) {
					return $wait_a ? -1 : 1;
				}
				if ( $wait_a ) {
					$core_a = self::CORE === ( $a['slug'] ?? '' );
					$core_b = self::CORE === ( $b['slug'] ?? '' );
					if ( $core_a !== $core_b ) {
						return $core_a ? -1 : 1;
					}
				}
				return strcasecmp( (string) ( $a['name'] ?? $a['slug'] ?? '' ), (string) ( $b['name'] ?? $b['slug'] ?? '' ) );
			}
		);
		return array_values( $rows );
	}

	/** Rows a staging copy expects, by id: search engines and AI tools hidden. */
	const STAGING_OK = array( 'search-hidden', 'ai-hidden' );

	/**
	 * One Site health row as fix, look or ok (Joy, 2026-12-15). Red is a fix. A
	 * row that needs nobody is ok even when it is not green: on a staging copy,
	 * search engines and AI tools hidden (STAGING_OK), and a row whose only words,
	 * past "Checked 3 hours ago.", are "For the host, nothing to do here".
	 *
	 * @param array{state?:string,id?:string,note?:string,host?:bool} $row
	 * @param bool $staging True on a staging copy.
	 * @return string fix, look or ok.
	 */
	public static function grade( array $row, bool $staging = false ): string {
		$state = (string) ( $row['state'] ?? '' );
		if ( 'good' === $state ) {
			return 'ok';
		}
		if ( 'bad' === $state ) {
			return 'fix';
		}
		if ( $staging && in_array( (string) ( $row['id'] ?? '' ), self::STAGING_OK, true ) ) {
			return 'ok';
		}
		if ( ! empty( $row['host'] ) ) {
			return 'ok';
		}
		$note = trim( (string) preg_replace( '/\bChecked [^.]* ago\./i', '', (string) ( $row['note'] ?? '' ) ) );
		if ( '' !== $note && preg_match( '/^For the host, nothing to do here\b[^.]*\.?$/i', $note ) ) {
			return 'ok';
		}
		return 'look';
	}

	/**
	 * Site health rows sorted into fix, look and ok, in their own order.
	 *
	 * @param array<int,array> $rows
	 * @return array{fix:array,look:array,ok:array}
	 */
	public static function groups( array $rows, bool $staging = false ): array {
		$out = array( 'fix' => array(), 'look' => array(), 'ok' => array() );
		foreach ( $rows as $row ) {
			$out[ self::grade( (array) $row, $staging ) ][] = $row;
		}
		return $out;
	}

	/**
	 * Site health rows counted the way the copied report marks them: [ok], [look], [fix].
	 *
	 * @param array<int,array{label:string,state:string}> $rows state is good, warn or bad.
	 * @param bool $staging True on a staging copy (see grade()).
	 * @return array{ok:int,look:int,fix:int,fix_names:string[]}
	 */
	public static function counts( array $rows, bool $staging = false ): array {
		$g = self::groups( $rows, $staging );
		return array(
			'ok'        => count( $g['ok'] ),
			'look'      => count( $g['look'] ),
			'fix'       => count( $g['fix'] ),
			'fix_names' => array_map( static fn( $r ) => (string) ( $r['label'] ?? '' ), $g['fix'] ),
		);
	}

	/**
	 * The theme key's state in the report's words. Never the key.
	 *
	 * @param string $state config, saved, unreadable or none.
	 */
	public static function key_word( string $state ): string {
		$words = array(
			'config'     => 'set in wp-config.php',
			'saved'      => 'saved',
			'unreadable' => 'can\'t be read (paste it again)',
			'none'       => 'not set',
		);
		return $words[ $state ] ?? '';
	}

	/** Email addresses and keys out of a line we wrote. */
	public static function scrub( string $text ): string {
		$text = (string) preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email hidden]', $text );
		return self::scrub_keys( $text );
	}

	/**
	 * Anything shaped like an access key: GitHub tokens, API secrets, AWS and Slack keys.
	 * Run over the whole report, Site health part included; a real report never has one.
	 */
	public static function scrub_keys( string $text ): string {
		return (string) preg_replace( '/\b(github_pat_[A-Za-z0-9_]{20,}|gh[pousr]_[A-Za-z0-9]{20,}|sk-[A-Za-z0-9_\-]{20,}|AKIA[0-9A-Z]{16}|xox[abpr]-[A-Za-z0-9\-]{10,})\b/', '[key hidden]', $text );
	}

	/**
	 * The six steps in a few words each, and whether each needs someone now. The
	 * status line reads the same facts, so the list and the status line agree.
	 *
	 * @param array $f {
	 *     @type string $ago     Time since the last check, e.g. "3 hours", or '' when never checked.
	 *     @type bool   $offline True when GitHub could not be reached.
	 *     @type array  $plugins Rows: slug, name, installed, available.
	 *     @type array  $theme   name, version, self (updates itself from its repo), key (saved, none, unreadable, config), ready (new version or ''), problem ('' or a sentence).
	 *     @type array  $copy    waiting (new approved copy to apply), problems (pages missing or files that failed), used (false when the site has no approved copy), note (why not, in a few words).
	 *     @type int    $changes Pages edited in WordPress since the approved copy.
	 *     @type array  $checks  From counts().
	 * }
	 * @return array<int,array{title:string,line:string,needs:bool,mark:string,word:string}> Keyed 1 to 6. mark is good, warn, bad or off;
	 *         word is the one-word state a closed step shows (Joy, 2026-12-15): Checked, Up to date, Done or Not used.
	 */
	public static function steps( array $f ): array {
		$out = self::lines( $f );
		$say = array( 1 => __( 'Checked', 'optima-build' ), 2 => __( 'Up to date', 'optima-build' ), 3 => __( 'Up to date', 'optima-build' ), 4 => __( 'Done', 'optima-build' ), 5 => __( 'Done', 'optima-build' ), 6 => __( 'Done', 'optima-build' ) );
		foreach ( $out as $n => $step ) {
			$out[ $n ]['word'] = 'off' === $step['mark'] ? __( 'Not used', 'optima-build' ) : ( $step['needs'] ? '' : $say[ $n ] );
		}
		return $out;
	}

	/** The six steps' titles, lines, needs and marks (steps() adds the one-word state). */
	private static function lines( array $f ): array {
		$f      = self::facts( $f );
		$out    = array();
		$ago    = $f['ago'];
		$checks = $f['checks'];

		// 1. Check for new versions.
		if ( $f['offline'] ) {
			$line = __( 'could not reach GitHub', 'optima-build' );
		} elseif ( '' !== $ago ) {
			/* translators: %s: time since, e.g. "5 minutes" */
			$line = sprintf( __( 'checked %s ago', 'optima-build' ), $ago );
		} else {
			$line = __( 'not checked yet', 'optima-build' );
		}
		$out[1] = array(
			'title' => __( 'Check for new versions', 'optima-build' ),
			'line'  => $line,
			'needs' => $f['offline'] || '' === $ago,
			'mark'  => $f['offline'] ? 'warn' : ( '' !== $ago ? 'good' : 'off' ),
		);

		// 2. Plugins.
		$ready = count( array_filter( $f['plugins'], static fn( $p ) => '' !== (string) ( $p['available'] ?? '' ) ) );
		$current = count( $f['plugins'] ) - $ready;
		$out[2]  = array(
			'title' => __( 'Plugins', 'optima-build' ),
			/* translators: %d: plugins */
			'line'  => $ready ? sprintf( _n( '%d waiting', '%d waiting', $ready, 'optima-build' ), $ready ) : sprintf( _n( '%d up to date', '%d up to date', $current, 'optima-build' ), $current ),
			'needs' => $ready > 0,
			'mark'  => $ready ? 'warn' : 'good',
		);

		// 3. Theme.
		$theme = $f['theme'];
		$name  = trim( $theme['name'] . ' ' . $theme['version'] );
		if ( ! $theme['self'] ) {
			/* translators: %s: theme name and version */
			$out[3] = array( 'title' => __( 'Theme', 'optima-build' ), 'line' => sprintf( __( '%s, not connected to its repo yet', 'optima-build' ), $name ), 'needs' => true, 'mark' => 'warn' );
		} elseif ( '' !== $theme['problem'] ) {
			$out[3] = array( 'title' => __( 'Theme', 'optima-build' ), 'line' => $name . ', ' . self::plain( $theme['problem'] ), 'needs' => true, 'mark' => 'unreadable' === $theme['key'] ? 'bad' : 'warn' );
		} elseif ( '' !== $theme['ready'] ) {
			/* translators: 1: theme name and version, 2: new version */
			$out[3] = array( 'title' => __( 'Theme', 'optima-build' ), 'line' => sprintf( __( '%1$s, %2$s is ready', 'optima-build' ), $name, $theme['ready'] ), 'needs' => true, 'mark' => 'warn' );
		} else {
			$out[3] = array(
				'title' => __( 'Theme', 'optima-build' ),
				/* translators: %s: theme name and version */
				'line'  => 'config' === $theme['key'] ? sprintf( __( '%s, key in the site\'s config file', 'optima-build' ), $name ) : sprintf( __( '%s, key saved', 'optima-build' ), $name ),
				'needs' => false,
				'mark'  => 'good',
			);
		}

		// 4. Page copy (Optima Core's Page copy).
		$copy = $f['copy'];
		if ( ! $copy['used'] ) {
			$line = '' !== $copy['note'] ? self::plain( $copy['note'] ) : __( 'no approved copy on this site yet', 'optima-build' );
		} elseif ( $copy['waiting'] ) {
			/* translators: %d: pages and posts */
			$line = sprintf( _n( '%d waiting to apply', '%d waiting to apply', $copy['waiting'], 'optima-build' ), $copy['waiting'] );
		} elseif ( $copy['problems'] ) {
			/* translators: %d: pages and posts */
			$line = sprintf( _n( '%d needs a look', '%d need a look', $copy['problems'], 'optima-build' ), $copy['problems'] );
		} else {
			$line = __( 'in sync', 'optima-build' );
		}
		$needs  = $copy['used'] && ( $copy['waiting'] || $copy['problems'] );
		$out[4] = array( 'title' => __( 'Page copy', 'optima-build' ), 'line' => $line, 'needs' => $needs, 'mark' => ! $copy['used'] ? 'off' : ( $needs ? 'warn' : 'good' ) );

		// 5. Save site edits to the repo: words edited in WordPress go back to the site repo (rule 31).
		$n      = $f['changes'];
		$out[5] = array(
			'title' => __( 'Save site edits to the repo', 'optima-build' ),
			/* translators: %d: pages and posts */
			'line'  => ! $copy['used'] ? __( 'not used here', 'optima-build' ) : ( $n ? sprintf( _n( '%d edited in WordPress', '%d edited in WordPress', $n, 'optima-build' ), $n ) : __( 'nothing waiting', 'optima-build' ) ),
			'needs' => $copy['used'] && $n > 0,
			'mark'  => ! $copy['used'] ? 'off' : ( $n ? 'warn' : 'good' ),
		);

		// 6. Check the site: only a fix needs someone; a look waits for the next pass.
		/* translators: 1: checks that are fine, 2: checks to look at */
		$line = sprintf( __( '%1$d ok, %2$d to look at', 'optima-build' ), $checks['ok'], $checks['look'] );
		if ( $checks['fix'] ) {
			/* translators: %d: checks to fix */
			$line .= ', ' . sprintf( __( '%d to fix', 'optima-build' ), $checks['fix'] );
		}
		$out[6] = array( 'title' => __( 'Check the site', 'optima-build' ), 'line' => $line, 'needs' => $checks['fix'] > 0, 'mark' => $checks['fix'] ? 'bad' : 'good' );
		return $out;
	}

	/**
	 * The status line on top: what needs doing first, or that nothing does.
	 *
	 * @param array $f The same facts as steps(), plus 'other': names of Other tools that need someone.
	 * @return array{state:string,head:string,detail:string,go:string} go names the button: check, update:<slug>, theme, copy, changes, health, other, or ''.
	 */
	public static function next( array $f ): array {
		$f     = self::facts( $f );
		$ready = self::sort( array_values( array_filter( $f['plugins'], static fn( $p ) => '' !== (string) ( $p['available'] ?? '' ) ) ) );
		if ( $f['offline'] ) {
			return array( 'state' => 'warn', 'head' => __( 'Could not reach GitHub.', 'optima-build' ), 'detail' => __( 'Try again in 15 minutes.', 'optima-build' ), 'go' => 'check' );
		}
		if ( '' === $f['ago'] ) {
			return array( 'state' => 'off', 'head' => __( 'Not checked yet.', 'optima-build' ), 'detail' => __( 'Check for new versions to see what is waiting.', 'optima-build' ), 'go' => 'check' );
		}
		if ( $ready ) {
			$n = count( $ready );
			return array(
				'state'  => 'warn',
				/* translators: %d: plugins with an update */
				'head'   => sprintf( _n( '%d plugin waiting.', '%d plugins waiting.', $n, 'optima-build' ), $n ),
				'detail' => self::CORE === $ready[0]['slug'] ? __( 'Update Optima Core first.', 'optima-build' ) : '',
				'go'     => 'update:' . $ready[0]['slug'],
			);
		}
		$theme = $f['theme'];
		if ( 'unreadable' === $theme['key'] && $theme['self'] ) {
			return array( 'state' => 'bad', 'head' => __( 'Theme updates stopped.', 'optima-build' ), 'detail' => __( 'The saved key can\'t be read anymore. Paste it again.', 'optima-build' ), 'go' => 'theme' );
		}
		if ( $theme['self'] && '' === $theme['problem'] && '' !== $theme['ready'] ) {
			/* translators: %s: version */
			return array( 'state' => 'warn', 'head' => __( 'The theme has an update.', 'optima-build' ), 'detail' => sprintf( __( '%s is ready.', 'optima-build' ), $theme['ready'] ), 'go' => 'theme' );
		}
		if ( ! $theme['self'] || '' !== $theme['problem'] ) {
			return array( 'state' => 'warn', 'head' => __( 'Theme:', 'optima-build' ) . ' ' . ( $theme['self'] ? $theme['problem'] : __( 'not connected to its repo yet.', 'optima-build' ) ), 'detail' => '', 'go' => 'theme' );
		}
		$copy = $f['copy'];
		if ( $copy['used'] && $copy['waiting'] ) {
			/* translators: %d: pages and posts */
			return array( 'state' => 'warn', 'head' => sprintf( _n( 'Page copy: %d waiting to apply.', 'Page copy: %d waiting to apply.', $copy['waiting'], 'optima-build' ), $copy['waiting'] ), 'detail' => '', 'go' => 'copy' );
		}
		if ( $copy['used'] && $copy['problems'] ) {
			/* translators: %d: pages and posts */
			return array( 'state' => 'warn', 'head' => sprintf( _n( 'Page copy: %d needs a look.', 'Page copy: %d need a look.', $copy['problems'], 'optima-build' ), $copy['problems'] ), 'detail' => '', 'go' => 'copy' );
		}
		if ( $copy['used'] && $f['changes'] ) {
			return array(
				'state'  => 'warn',
				/* translators: %d: pages and posts */
				'head'   => sprintf( _n( '%d page edited in WordPress.', '%d pages edited in WordPress.', $f['changes'], 'optima-build' ), $f['changes'] ),
				'detail' => __( 'Save the edits to the site repo in step 5.', 'optima-build' ),
				'go'     => 'changes',
			);
		}
		$checks = $f['checks'];
		if ( $checks['fix'] ) {
			// One plain line with the thing to fix by name (Joy, 2026-12-15).
			return array(
				'state'  => 'bad',
				/* translators: 1: site checks to fix, 2: their names */
				'head'   => sprintf( _n( 'Fix %1$d thing: %2$s', 'Fix %1$d things: %2$s', $checks['fix'], 'optima-build' ), $checks['fix'], implode( ', ', $checks['fix_names'] ) ),
				'detail' => '',
				'go'     => 'health',
			);
		}
		if ( $f['other'] ) {
			/* translators: %s: names of the other tools, e.g. "Email" */
			return array( 'state' => 'warn', 'head' => sprintf( __( 'One thing left: %s', 'optima-build' ), implode( ', ', $f['other'] ) ), 'detail' => '', 'go' => 'other' );
		}
		/* translators: %s: time since, e.g. "5 minutes" */
		return array( 'state' => 'good', 'head' => __( 'All up to date', 'optima-build' ), 'detail' => sprintf( __( 'Checked %s ago.', 'optima-build' ), $f['ago'] ), 'go' => 'check' );
	}

	/**
	 * The whole report.
	 *
	 * @param array $d {
	 *     @type string $site     Site name.
	 *     @type string $url      Home address.
	 *     @type string $time     When the report was made, e.g. "2026-12-02 14:10".
	 *     @type string $wp       WordPress version.
	 *     @type string $php      PHP version.
	 *     @type string $build    Optima Build version.
	 *     @type string $channel  Release channel: Stable or Test.
	 *     @type array  $theme    name, version, state (one short line), key (from key_word()), repo.
	 *     @type string $checked  When the versions were last checked, e.g. "5 minutes ago", or ''.
	 *     @type bool   $offline  True when GitHub could not be reached.
	 *     @type array  $plugins  Rows: slug, name, installed, available, on, status.
	 *     @type string $copy     Page copy state, one line.
	 *     @type string $changes  Save site edits to the repo state, one line.
	 *     @type array  $checks   From counts().
	 *     @type string $health   The Site health report text, word for word.
	 * }
	 */
	public static function text( array $d ): string {
		$plugins = self::sort( (array) ( $d['plugins'] ?? array() ) );
		$waiting = array_values( array_filter( $plugins, static fn( $p ) => '' !== (string) ( $p['available'] ?? '' ) ) );
		$theme   = (array) ( $d['theme'] ?? array() );
		$checks  = (array) ( $d['checks'] ?? array() ) + array( 'ok' => 0, 'look' => 0, 'fix' => 0, 'fix_names' => array() );

		$lines = array(
			sprintf( 'Update report: %s (%s)', (string) ( $d['site'] ?? '' ), (string) ( $d['url'] ?? '' ) ),
			'Made ' . (string) ( $d['time'] ?? '' ),
			sprintf( 'WordPress %s, PHP %s, theme %s %s', (string) ( $d['wp'] ?? '' ), (string) ( $d['php'] ?? '' ), (string) ( $theme['name'] ?? '' ), (string) ( $theme['version'] ?? '' ) ),
			sprintf( 'Optima Build %s, release channel %s', (string) ( $d['build'] ?? '' ), (string) ( $d['channel'] ?? '' ) ),
			'',
			'1. CHECK FOR NEW VERSIONS',
		);
		if ( ! empty( $d['offline'] ) ) {
			$lines[] = 'Could not reach GitHub on the last check.';
		}
		$lines[] = '' !== (string) ( $d['checked'] ?? '' ) ? 'Last checked ' . $d['checked'] . '.' : 'Not checked yet.';

		$lines[] = '';
		$lines[] = sprintf( '2. PLUGINS (%d waiting)', count( $waiting ) );
		if ( $waiting && self::CORE === ( $waiting[0]['slug'] ?? '' ) ) {
			$lines[] = 'Update Optima Core first.';
		}
		foreach ( $plugins as $p ) {
			// The folder name too: the catalog name of Optima Core is "Business info and SEO".
			$slug    = (string) ( $p['slug'] ?? '' );
			$name    = (string) ( $p['name'] ?? $slug ) . ( '' !== $slug ? ' [' . $slug . ']' : '' ) . ( empty( $p['on'] ) ? ' (off)' : '' );
			$version = (string) ( $p['installed'] ?? '' );
			$new     = (string) ( $p['available'] ?? '' );
			$line    = '- ' . $name . ' ' . $version . ( '' !== $new ? ', new ' . $new : '' );
			$status  = (string) ( $p['status'] ?? '' );
			$lines[] = $line . ( '' !== $status ? ': ' . $status : '' );
		}

		$lines[] = '';
		$lines[] = '3. THEME';
		$lines[] = trim( (string) ( $theme['name'] ?? '' ) . ' ' . (string) ( $theme['version'] ?? '' ) ) . ( '' !== (string) ( $theme['state'] ?? '' ) ? ': ' . $theme['state'] : '' );
		if ( '' !== (string) ( $theme['repo'] ?? '' ) ) {
			$lines[] = 'Repo: ' . $theme['repo'];
		}
		if ( '' !== (string) ( $theme['key'] ?? '' ) ) {
			$lines[] = 'Theme key: ' . $theme['key'];
		}

		$lines[] = '';
		$lines[] = '4. PAGE COPY';
		$lines[] = (string) ( $d['copy'] ?? '' );

		$lines[] = '';
		$lines[] = '5. SAVE SITE EDITS TO THE REPO';
		$lines[] = (string) ( $d['changes'] ?? '' );

		$lines[] = '';
		$lines[] = '6. CHECK THE SITE';
		$lines[] = sprintf( '%d ok, %d look, %d fix.', $checks['ok'], $checks['look'], $checks['fix'] ) . ( $checks['fix_names'] ? ' Fix: ' . implode( ', ', $checks['fix_names'] ) . '.' : '' );

		// Everything above is ours, so it never carries an address or a key.
		$text = self::scrub( implode( "\n", $lines ) );

		// The Site health copy, unchanged, so it reads the same as Copy report there.
		$health = trim( (string) ( $d['health'] ?? '' ) );
		if ( '' !== $health ) {
			$text .= "\n\nSITE HEALTH\n" . $health;
		}
		return self::scrub_keys( $text );
	}

	/** A state after "Name:" reads as the rest of the sentence: no capital, no period. */
	private static function plain( string $head ): string {
		return lcfirst( rtrim( trim( $head ), '.' ) );
	}

	/** The facts with every key present, so a missing one reads as "nothing". */
	private static function facts( array $f ): array {
		$f            = $f + array( 'ago' => '', 'offline' => false, 'plugins' => array(), 'theme' => array(), 'copy' => array(), 'changes' => 0, 'checks' => array(), 'other' => array() );
		$f['theme']   = (array) $f['theme'] + array( 'name' => '', 'version' => '', 'self' => false, 'key' => '', 'ready' => '', 'problem' => '' );
		$f['copy']    = (array) $f['copy'] + array( 'used' => false, 'waiting' => 0, 'problems' => 0, 'note' => '' );
		$f['copy']['note'] = (string) $f['copy']['note'];
		$f['checks']  = (array) $f['checks'] + array( 'ok' => 0, 'look' => 0, 'fix' => 0, 'fix_names' => array() );
		$f['ago']     = (string) $f['ago'];
		$f['offline'] = (bool) $f['offline'];
		$f['changes'] = (int) $f['changes'];
		$f['plugins'] = array_values( (array) $f['plugins'] );
		$f['other']   = array_values( array_filter( (array) $f['other'], 'strlen' ) );
		return $f;
	}
}
