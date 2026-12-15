<?php
/**
 * Optima tools, Updates: everything it takes to update a site, on one screen,
 * calm when nothing needs doing (ported from the upstream Build 0.13.0 and 0.14.0).
 *
 * Top to bottom (dummy-proofed, Joy 2026-12-15): one plain card with one
 * button ("Fix 1 thing: WordPress checks", or "All up to date" in green), the
 * Steps heading with Copy the update report as a small link beside it, then the
 * six steps: Check for new versions, Plugins, Theme, Page copy, Save site edits
 * to the repo, Check the site. Only a step that needs someone opens, on top;
 * the rest are one short list, a check mark, the step's name and one word
 * (Done, Up to date), and each row opens its full section under it. Step 6
 * shows only what to fix; what to look at and what is fine sit in two closed
 * folds. The rarer tools (Refill blank fields from setup file, Get test
 * versions, Email, Site lock, Recent changes) sit in one closed Other tools
 * fold; one that needs someone opens on top instead. Notices from other
 * plugins and WordPress sit in the admin kit's Messages fold under the title.
 *
 * Nothing here is a new feature: every section reads the code that already
 * does the job (Optima_Hub_Features, Optima_Hub_Themes, Optima_Hub_Setup,
 * Optima_Sync, Optima_Hub_Mail, Optima_Hub_Health, Optima_Hub_Lock), every
 * button posts to the same action as before and comes back here, and every
 * old anchor (#sh-theme, #sh-up-copy, #sh-up-fill, #sh-up-mail, #sh-lock)
 * still opens its section. The words come from Optima_Hub_Update_Report.
 *
 * The release list asks GitHub again when it is older than an hour, so this
 * screen and Overview never say "nothing waiting" while an update is.
 *
 * @package Optima_Build
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Hub_Updates {

	/** Each step's anchor: links from other screens and saved forms land on these. */
	const ANCHORS = array(
		1 => 'sh-step-1',
		2 => 'sh-up-plugins',
		3 => 'sh-theme',
		4 => 'sh-up-copy',
		5 => 'sh-step-5',
		6 => 'sh-up-health',
	);

	/** A button that posts to Optima_Hub_Features::handle() and returns here. */
	private static function action( string $slug, string $do, string $label, bool $primary = false ): string {
		return Optima_Hub_Features::button( $slug, $do, $label, $primary ? 'button button-primary' : 'button' );
	}

	public static function render(): void {
		if ( ! Optima_Hub_Access::is_operator() ) {
			return; // Optima tools is for operators (rule 9); Optima_Hub_Admin sends anyone else to Overview.
		}
		Optima_Hub_Features::ensure_fresh();
		$f     = self::facts();
		$steps = Optima_Hub_Update_Report::steps( $f );
		$tools = self::other_tools();
		$needy = array_values( array_filter( $tools, static fn( $t ) => $t['needs'] ) );
		$next  = Optima_Hub_Update_Report::next( $f + array( 'other' => array_column( $needy, 'title' ) ) );
		$body  = array(
			1 => self::step_check( $f ),
			2 => self::step_plugins( $f ),
			3 => self::step_theme( $f['theme'] ),
			4 => self::step_copy( $f['copy'] ),
			5 => self::step_changes( $f['copy'] ),
			6 => self::step_health( $f ),
		);

		self::styles();
		echo '<div class="sh-upd">';
		echo '<textarea id="sh-upd-report" class="sh-upd-report" hidden readonly aria-hidden="true">' . esc_textarea( self::report( $f, $steps ) ) . '</textarea>';
		self::status_line( $next, $f, $needy );
		// The steps' heading, with Copy the update report as a small link beside it (Joy, 2026-12-15).
		echo '<div class="sh-upd-bar"><h2 class="sh-upd-h">' . esc_html__( 'Steps', 'optima-build' ) . '</h2>';
		self::copy_button();
		echo '</div>';

		// The steps that need someone come first, open, then any other tool that does.
		$open = array_keys( array_filter( $steps, static fn( $st ) => $st['needs'] ) );
		foreach ( $open as $n ) {
			/* translators: 1: step number, 2: step name */
			self::fold( sprintf( __( 'Step %1$d: %2$s', 'optima-build' ), $n, $steps[ $n ]['title'] ), self::ANCHORS[ $n ], $body[ $n ] );
		}
		foreach ( $needy as $tool ) {
			self::fold( $tool['title'], $tool['id'], '<p>' . esc_html( $tool['line'] ) . '</p>' . ( '' !== $tool['html'] ? '<div class="sh-btns">' . $tool['html'] . '</div>' : '' ) );
		}

		// The rest: one short list. Each row is a closed fold that opens its section under it.
		$rest = array_values( array_diff( array_keys( $steps ), $open ) );
		if ( $rest ) {
			// A step that needs nobody is one closed row: its name and one word (Done, Up to date).
			echo '<section class="sh-box sh-upd-sums" aria-label="' . esc_attr( $open ? __( 'The other steps', 'optima-build' ) : __( 'The six steps', 'optima-build' ) ) . '"><ul class="sh-upd-list">';
			foreach ( $rest as $n ) {
				$st = $steps[ $n ];
				echo '<li class="sh-upd-sum is-' . esc_attr( $st['mark'] ) . '"><details id="' . esc_attr( self::ANCHORS[ $n ] ) . '"><summary>'
					. '<span class="sh-upd-mark" aria-hidden="true"></span>'
					/* translators: 1: step number, 2: step name */
					. '<span class="sh-upd-sum-text"><strong>' . esc_html( sprintf( __( '%1$d. %2$s', 'optima-build' ), $n, $st['title'] ) ) . '</strong></span>'
					. '<span class="sh-upd-word">' . esc_html( $st['word'] ) . '</span>'
					. '<span class="sh-upd-sum-go" aria-hidden="true">&rsaquo;</span></summary>'
					. '<div class="sh-upd-step">' . $body[ $n ] . '</div></details></li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- each section's HTML is escaped where it is built.
			}
			echo '</ul></section>';
		}

		self::other_fold( array_values( array_filter( $tools, static fn( $t ) => ! $t['needs'] ) ) );
		echo '</div>';
		self::script();
	}

	/**
	 * The status line's next step, for Overview's Do this next card: the same
	 * facts and the same words as the top of this screen, with where its button
	 * goes (this screen, at the step that needs someone) and what it says.
	 *
	 * @return array{state:string,head:string,detail:string,go:string,url:string,button:string,waiting:int}
	 */
	public static function next_step(): array {
		$f     = self::facts();
		$needy = array_values( array_filter( self::other_tools(), static fn( $t ) => $t['needs'] ) );
		$next  = Optima_Hub_Update_Report::next( $f + array( 'other' => array_column( $needy, 'title' ) ) );
		$base  = Optima_Hub_Admin::url( 'updates' );
		$wait  = count( array_filter( $f['plugins'], static fn( $p ) => '' !== $p['available'] ) );
		$go    = $next['go'];
		if ( 0 === strpos( $go, 'update:' ) ) {
			/* translators: %d: plugins waiting */
			$button = sprintf( _n( 'Update %d plugin', 'Update %d plugins', $wait, 'optima-build' ), $wait );
			$url    = $base . '#' . self::ANCHORS[2];
		} elseif ( 'theme' === $go ) {
			$button = __( 'Go to the theme', 'optima-build' );
			$url    = $base . '#' . self::ANCHORS[3];
		} elseif ( 'copy' === $go ) {
			$button = __( 'Go to page copy', 'optima-build' );
			$url    = $base . '#' . self::ANCHORS[4];
		} elseif ( 'changes' === $go ) {
			$button = __( 'Go to step 5', 'optima-build' );
			$url    = $base . '#' . self::ANCHORS[5];
		} elseif ( 'health' === $go ) {
			$button = __( 'See what to fix', 'optima-build' );
			$url    = self::fix_url( $f );
		} elseif ( 'other' === $go && $needy ) {
			/* translators: %s: tool name, e.g. "Email" */
			$button = sprintf( __( 'Go to %s', 'optima-build' ), $needy[0]['title'] );
			$url    = $base . '#' . $needy[0]['id'];
		} else {
			$button = __( 'Check for updates', 'optima-build' );
			$url    = $base;
		}
		return $next + array( 'url' => $url, 'button' => $button, 'waiting' => $wait );
	}

	/* The facts ---------------------------------------------------------- */

	/** Everything the screen and the report say, read once. */
	private static function facts(): array {
		$checked = Optima_Hub_Features::last_checked();
		$plugins = self::plugin_rows();
		$waiting = array_filter( $plugins, static fn( $p ) => '' !== $p['available'] );
		$rows    = Optima_Hub_Health::every_check();
		$staging = Optima_Hub_Health::staging_copy();
		$copy    = self::copy_facts();
		return array(
			'checked' => $checked,
			'ago'     => $checked ? human_time_diff( $checked ) : '',
			// The check failed, so "up to date" would be a guess.
			'offline' => ! $waiting && Optima_Hub_Catalog::unreachable(),
			'plugins' => $plugins,
			'theme'   => self::theme_facts(),
			'copy'    => $copy,
			'changes' => $copy['edited'],
			// What a staging copy expects, and a row with nothing to do, count as ok (grade()).
			'checks'  => Optima_Hub_Update_Report::counts( $rows, $staging ),
			'groups'  => Optima_Hub_Update_Report::groups( $rows, $staging ),
		);
	}

	/** Where the first thing to fix is fixed: its own link, else Site health. */
	private static function fix_url( array $f ): string {
		$first = $f['groups']['fix'][0] ?? array();
		return ! empty( $first['link'] ) ? (string) $first['link'] : Optima_Hub_Admin::url( 'health' );
	}

	/**
	 * Every installed Optima plugin as one row, Optima Build included, waiting
	 * updates on top with Optima Core first.
	 *
	 * @return array<int,array{slug:string,name:string,installed:string,available:string,on:bool,test:bool,status:string}>
	 */
	private static function plugin_rows(): array {
		$rows = array();
		$list = array( 'optima-build' => array( 'name' => __( 'Optima Build', 'optima-build' ) ) ) + Optima_Hub_Catalog::features();
		foreach ( $list as $slug => $feature ) {
			$slug = (string) $slug;
			$st   = Optima_Hub_Features::status( $slug );
			if ( '' === $st['version'] ) {
				continue;
			}
			$new = '' !== $st['update'] && version_compare( $st['update'], $st['version'], '>' ) ? $st['update'] : '';
			if ( '' !== $new ) {
				$status = ! empty( $st['test'] ) ? __( 'test release ready', 'optima-build' ) : __( 'update ready', 'optima-build' );
			} elseif ( '' !== Optima_Hub_Features::held( $slug ) ) {
				$status = __( 'up to date, automatic updates paused after going back a version', 'optima-build' );
			} else {
				$status = __( 'up to date', 'optima-build' );
			}
			$rows[] = array(
				'slug'      => $slug,
				'name'      => (string) ( $feature['name'] ?? $slug ),
				'installed' => $st['version'],
				'available' => $new,
				'on'        => 'on' === $st['state'],
				'test'      => '' !== $new && ! empty( $st['test'] ),
				'status'    => $status,
			);
		}
		return Optima_Hub_Update_Report::sort( $rows );
	}

	/** The active theme: its repo, its key and whether a newer release is waiting. Same checks as before. */
	private static function theme_facts(): array {
		$theme = wp_get_theme();
		$src   = Optima_Hub_Themes::source( $theme );
		if ( ! $src ) {
			return array(
				'name'    => (string) $theme->get( 'Name' ),
				'version' => (string) $theme->get( 'Version' ),
				'repo'    => '',
				'self'    => false,
				'key'     => '',
				'ready'   => '',
				'button'  => false,
				'problem' => '',
			);
		}
		$has_key = '' !== Optima_Hub_Themes::token();
		$rel     = $has_key ? Optima_Hub_Themes::latest( $src ) : null;
		$updates = get_site_transient( 'update_themes' );
		$wp_has  = is_object( $updates ) && isset( $updates->response[ $src['stylesheet'] ]['new_version'] ) ? (string) $updates->response[ $src['stylesheet'] ]['new_version'] : '';
		$newer   = '' !== $wp_has ? $wp_has : ( ( $rel && '' === $rel['error'] && version_compare( $rel['version'], $src['version'], '>' ) ) ? $rel['version'] : '' );
		$state   = ( defined( 'OPTIMA_THEME_TOKEN' ) && '' !== (string) OPTIMA_THEME_TOKEN ) ? 'config' : Optima_Hub_Themes::key_state();
		$problem = '';
		if ( 'unreadable' === $state && ! $has_key ) {
			$problem = __( 'The saved key can\'t be read anymore. Paste it again.', 'optima-build' );
		} elseif ( ! $has_key ) {
			$problem = __( 'It needs its read-only key to update itself.', 'optima-build' );
		} elseif ( $rel && 'key' === $rel['error'] ) {
			$problem = __( 'GitHub turned the key down. Save a new one.', 'optima-build' );
		} elseif ( $rel && 'offline' === $rel['error'] ) {
			$problem = __( 'Could not reach GitHub. Try again in 15 minutes.', 'optima-build' );
		}
		return array(
			'name'    => $src['name'],
			'version' => $src['version'],
			'repo'    => $src['repo'],
			'self'    => true,
			'key'     => $state,
			'ready'   => $newer,
			// Update theme runs WordPress's own theme update, so WordPress must know of the release.
			'button'  => $has_key && '' !== $wp_has && current_user_can( 'update_themes' ),
			'problem' => $problem,
		);
	}

	/** Optima Core's Page copy: what waits to apply, what was edited in WordPress. */
	private static function copy_facts(): array {
		$out    = array( 'used' => false, 'waiting' => 0, 'problems' => 0, 'edited' => 0, 'note' => '', 'screen' => array(), 'own' => false );
		$screen = Optima_Hub_Menu::content_screen();
		if ( ! $screen ) {
			$out['note'] = __( 'Optima Core is off', 'optima-build' );
			return $out;
		}
		$out['screen'] = $screen;
		if ( ! class_exists( 'Optima_Sync' ) || ! class_exists( 'Optima_Sync_Admin' ) ) {
			$out['own']  = true;
			$out['note'] = __( 'applied on the theme\'s own screen', 'optima-build' );
			return $out;
		}
		$sum = Optima_Sync::summary( true );
		if ( empty( $sum['manifest'] ) ) {
			$out['note'] = __( 'no approved copy in this theme yet', 'optima-build' );
			return $out;
		}
		$c = (array) ( $sum['counts'] ?? array() );
		$n = static fn( string $k ): int => (int) ( $c[ $k ] ?? 0 );
		// "Apply now" writes every safe update and every page the theme asks to create.
		$out['used']     = true;
		$out['waiting']  = $n( Optima_Sync::UPDATE ) + $n( Optima_Sync::CREATE );
		$out['problems'] = $n( Optima_Sync::MISSING ) + (int) ( $sum['errors'] ?? 0 );
		$out['edited']   = $n( Optima_Sync::EDITED ) + $n( Optima_Sync::CONFLICT );
		return $out;
	}

	/* The status line and the report ------------------------------------ */

	/** The status line on top, with the one button for what it names. */
	private static function status_line( array $next, array $f, array $needy ): void {
		$go = '';
		if ( 'check' === $next['go'] ) {
			$go = self::action( '', 'refresh', $f['checked'] ? __( 'Check again', 'optima-build' ) : __( 'Check for new versions', 'optima-build' ), 'good' !== $next['state'] );
		} elseif ( 0 === strpos( $next['go'], 'update:' ) ) {
			$slug = substr( $next['go'], 7 );
			$name = $slug;
			foreach ( $f['plugins'] as $p ) {
				$name = $p['slug'] === $slug ? self::plugin_name( $p ) : $name;
			}
			$many = count( array_filter( $f['plugins'], static fn( $p ) => '' !== $p['available'] ) ) > 1;
			// One button (Joy, 2026-12-15): Update all runs Optima Core first anyway.
			/* translators: %s: plugin name */
			$go = $many ? self::action( '', 'update_all', __( 'Update all', 'optima-build' ), true ) : self::action( $slug, 'update', sprintf( __( 'Update %s', 'optima-build' ), $name ), true );
		} elseif ( 'theme' === $next['go'] ) {
			$go = $f['theme']['button'] && '' === $f['theme']['problem']
				? self::action( '', 'theme', __( 'Update theme', 'optima-build' ), true )
				: self::link( __( 'Go to the theme', 'optima-build' ), '#' . self::ANCHORS[3] );
		} elseif ( 'copy' === $next['go'] ) {
			$go = self::link( __( 'Go to page copy', 'optima-build' ), '#' . self::ANCHORS[4] );
		} elseif ( 'changes' === $next['go'] ) {
			$go = self::link( __( 'Go to step 5', 'optima-build' ), '#' . self::ANCHORS[5] );
		} elseif ( 'health' === $next['go'] ) {
			$go = self::link( __( 'See what to fix', 'optima-build' ), self::fix_url( $f ) );
		} elseif ( 'other' === $next['go'] && $needy ) {
			/* translators: %s: tool name, e.g. "Email" */
			$go = self::link( sprintf( __( 'Go to %s', 'optima-build' ), $needy[0]['title'] ), '#' . $needy[0]['id'] );
		}
		echo '<section class="sh-box sh-upd-status is-' . esc_attr( $next['state'] ) . '" aria-live="polite">'
			. '<span class="sh-upd-dot" aria-hidden="true"></span>'
			. '<p class="sh-upd-line-text"><strong>' . esc_html( $next['head'] ) . '</strong>'
			. ( '' !== $next['detail'] ? ' <span>' . esc_html( $next['detail'] ) . '</span>' : '' ) . '</p>'
			. ( '' !== $go ? '<div class="sh-upd-go">' . $go . '</div>' : '' ) // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
			. '</section>';
	}

	/** Optima Core's catalog name is "Business info and SEO"; the steps call it Optima Core, so both show. */
	private static function plugin_name( array $p ): string {
		return Optima_Hub_Update_Report::CORE === $p['slug'] ? __( 'Optima Core', 'optima-build' ) . ' (' . $p['name'] . ')' : $p['name'];
	}

	/** A primary link button. */
	private static function link( string $label, string $url ): string {
		return '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}

	/** Copy the update report: a small link beside the Steps heading; it reads "Copied" once done. */
	private static function copy_button(): void {
		echo '<button type="button" class="button-link sh-upd-copy" data-sh-copy="sh-upd-report" data-sh-done="' . esc_attr__( 'Copied. Paste it into the chat.', 'optima-build' ) . '">' . esc_html__( 'Copy the update report', 'optima-build' ) . '</button>'
			. '<span class="screen-reader-text" aria-live="polite"></span>';
	}

	/** The update report text, for the chat. Never a key, never an email address. */
	private static function report( array $f, array $steps ): string {
		$theme = $f['theme'];
		if ( ! $theme['self'] ) {
			$state = 'not connected to its repo yet (no Update URI), updated by uploading it';
		} elseif ( '' !== $theme['problem'] ) {
			$state = $theme['problem'];
		} else {
			$state = '' !== $theme['ready'] ? $theme['ready'] . ' ready' : 'up to date';
		}
		return Optima_Hub_Update_Report::text(
			array(
				'site'    => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				'url'     => home_url( '/' ),
				'time'    => wp_date( 'Y-m-d H:i' ),
				'wp'      => (string) get_bloginfo( 'version' ),
				'php'     => PHP_VERSION,
				'build'   => OPTIMA_HUB_VERSION,
				'channel' => 'test' === Optima_Hub_Access::channel() ? 'Test' : 'Stable',
				'theme'   => array(
					'name'    => $theme['name'],
					'version' => $theme['version'],
					'state'   => $state,
					'repo'    => $theme['repo'],
					'key'     => $theme['self'] ? Optima_Hub_Update_Report::key_word( $theme['key'] ) : '',
				),
				'checked' => '' !== $f['ago'] ? $f['ago'] . ' ago' : '',
				'offline' => $f['offline'],
				'plugins' => $f['plugins'],
				'copy'    => ucfirst( $steps[4]['line'] ) . '.',
				'changes' => ucfirst( $steps[5]['line'] ) . '.',
				'checks'  => $f['checks'],
				// The same builder as Site health, so this part matches its Copy report text.
				'health'  => Optima_Hub_Admin::report_text(),
			)
		);
	}

	/* The six steps ------------------------------------------------------ */

	/** Step 1: ask GitHub for new versions. */
	private static function step_check( array $f ): string {
		$ready = count( array_filter( $f['plugins'], static fn( $p ) => '' !== $p['available'] ) );
		$html  = '<div class="sh-upd-row">';
		if ( $f['offline'] ) {
			$html .= '<span class="sh-tag is-held">' . esc_html__( 'Could not reach GitHub. Try again in 15 minutes.', 'optima-build' ) . '</span>';
		} elseif ( $ready ) {
			/* translators: %d: plugins with an update */
			$html .= '<span class="sh-tag is-update">' . esc_html( sprintf( _n( '%d update ready', '%d updates ready', $ready, 'optima-build' ), $ready ) ) . '</span>';
		}
		$html .= '<span>' . esc_html( Optima_Hub_Features::checked_words() ) . '.</span>';
		$html .= self::action( '', 'refresh', '' !== $f['ago'] ? __( 'Check again', 'optima-build' ) : __( 'Check for new versions', 'optima-build' ), '' === $f['ago'] );
		$html .= '</div><p class="sh-note">' . esc_html__( 'If it says up to date right after a release, check again in 2 minutes.', 'optima-build' ) . '</p>';
		return $html;
	}

	/** Step 2: every Optima plugin, waiting ones on top with Optima Core first. */
	private static function step_plugins( array $f ): string {
		$html    = '';
		$waiting = count( array_filter( $f['plugins'], static fn( $p ) => '' !== $p['available'] ) );
		if ( $waiting > 1 ) {
			/* translators: %d: number of plugins waiting */
			$html .= '<p class="sh-note">' . esc_html( sprintf( __( '%d updates are waiting. Update all runs them in order: Optima Core first, Optima Build last.', 'optima-build' ), $waiting ) ) . '</p>'
				. '<div class="sh-btns">' . self::action( '', 'update_all', __( 'Update all', 'optima-build' ), true ) . '</div>';
		}
		$html .= '<ul class="sh-waiting">';
		foreach ( $f['plugins'] as $p ) {
			$html .= '<li><div><strong>' . esc_html( self::plugin_name( $p ) ) . '</strong><p class="sh-note">';
			$html .= esc_html(
				'' !== $p['available']
					/* translators: 1: installed version, 2: new version */
					? sprintf( __( 'v%1$s to v%2$s', 'optima-build' ), $p['installed'], $p['available'] )
					/* translators: %s: version */
					: sprintf( __( 'v%s', 'optima-build' ), $p['installed'] )
			);
			$html .= $p['on'] ? '' : ' ' . esc_html__( '(off)', 'optima-build' );
			if ( $p['test'] ) {
				$html .= ' <span class="sh-tag is-held">' . esc_html__( 'Test release', 'optima-build' ) . '</span>';
			}
			$html .= '</p></div>';
			$html .= '' !== $p['available']
				? self::action( $p['slug'], 'update', __( 'Update now', 'optima-build' ), true )
				: '<span class="sh-tag is-current">' . esc_html__( 'Up to date', 'optima-build' ) . '</span>';
			$html .= '</li>';
		}
		$html .= '</ul><p class="sh-note">' . esc_html__( 'Update Optima Core first when it is waiting: every other Optima plugin calls it. Turn features on or off on Features.', 'optima-build' ) . '</p>';
		return $html;
	}

	/** Step 3: the theme, its repo and its read-only key. The same form and actions as before. */
	private static function step_theme( array $t ): string {
		if ( ! $t['self'] ) {
			/* translators: 1: theme name, 2: version. */
			return '<p>' . esc_html( sprintf( __( '%1$s %2$s. This theme is updated by uploading it; it does not update itself from its repo yet.', 'optima-build' ), $t['name'], $t['version'] ) ) . '</p>'
				. self::theme_dev_note( false );
		}
		$has_key = '' !== Optima_Hub_Themes::token();
		$html    = '<p><strong>' . esc_html( $t['name'] . ' ' . $t['version'] ) . '</strong>. ';
		/* translators: %s: owner/repo */
		$html .= esc_html( sprintf( __( 'Repo: %s.', 'optima-build' ), $t['repo'] ) ) . ' ';
		$html .= esc_html( $has_key ? __( 'Key saved.', 'optima-build' ) : ( 'unreadable' === $t['key'] ? __( 'Key can\'t be read.', 'optima-build' ) : __( 'No key yet.', 'optima-build' ) ) ) . ' ';
		if ( '' !== $t['problem'] ) {
			$html .= esc_html( $t['problem'] );
		} elseif ( '' !== $t['ready'] ) {
			/* translators: %s: version */
			$html .= esc_html( sprintf( __( '%s is ready.', 'optima-build' ), $t['ready'] ) );
		} else {
			$html .= esc_html__( 'Up to date.', 'optima-build' );
		}
		$html .= '</p>';
		if ( $t['button'] ) {
			$html .= '<div class="sh-btns">' . self::action( '', 'theme', __( 'Update theme', 'optima-build' ), true ) . '</div>';
		}
		if ( current_user_can( 'update_themes' ) && 'config' !== $t['key'] ) {
			$html .= '<details class="sh-upd-key"' . ( $has_key ? '' : ' open' ) . '><summary>' . esc_html( $has_key ? __( 'Change key', 'optima-build' ) : __( 'Connect the theme repo', 'optima-build' ) ) . '</summary>';
			$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sh-btns sh-upd-keyform"><input type="hidden" name="action" value="' . esc_attr( Optima_Hub_Themes::ACTION ) . '">';
			$html .= wp_nonce_field( Optima_Hub_Themes::ACTION, '_wpnonce', true, false );
			/* translators: %s: owner/repo. */
			$html .= '<label for="sh-theme-key">' . esc_html( sprintf( __( 'Read-only key for %s', 'optima-build' ), $t['repo'] ) ) . '</label>';
			$html .= '<input type="password" id="sh-theme-key" name="optima_theme_key" autocomplete="off" placeholder="' . esc_attr( $has_key ? __( 'Saved. Paste a new one to replace it.', 'optima-build' ) : 'github_pat_' ) . '" class="regular-text">';
			$html .= '<button type="submit" class="button">' . esc_html__( 'Save key', 'optima-build' ) . '</button>';
			if ( $has_key ) {
				$html .= '<button type="submit" name="forget" value="1" class="button sh-quiet">' . esc_html__( 'Remove key', 'optima-build' ) . '</button>';
			}
			$html .= '</form><p class="sh-note">' . esc_html__( 'A GitHub fine-grained token with read-only Contents access to this one repository. It is stored encrypted and only ever sent to GitHub.', 'optima-build' ) . '</p></details>';
		}
		return $html . self::theme_dev_note( true );
	}

	/** What the theme's files need, for the developer: Update URI and the dashboards list. */
	private static function theme_dev_note( bool $connected ): string {
		ob_start();
		Optima_Admin_UI::dev_open();
		if ( ! $connected ) {
			echo '<p class="sh-note">' . esc_html__( 'To let the theme update itself, its style.css names its repo in the Update URI header (https://github.com/optimadigitalmedia/<Client>), and a read-only key is saved here.', 'optima-build' ) . '</p>';
		}
		echo '<p class="sh-note">' . esc_html__( 'Overview\'s dashboards row reads the theme\'s setup file: "dashboards" with recon, analytics, search_console, business_profile and host, each an https address.', 'optima-build' ) . '</p>';
		Optima_Admin_UI::dev_close();
		return (string) ob_get_clean();
	}

	/** Step 4: approved copy from the theme (Optima Core's Page copy). The same Apply form as before. */
	private static function step_copy( array $c ): string {
		$screen = $c['screen'];
		if ( ! $screen ) {
			return '<p>' . esc_html__( 'Turn on Business info and SEO (Optima Core) to apply approved copy from the theme.', 'optima-build' ) . '</p>';
		}
		if ( $c['own'] ) {
			/* translators: %s: who provides the screen */
			return '<p>' . esc_html( sprintf( __( 'New words from this site\'s repo are applied on the theme\'s own screen (provided by %s).', 'optima-build' ), $screen['by'] ) ) . '</p>'
				. '<div class="sh-btns"><a class="button" href="' . esc_url( $screen['url'] ) . '">' . esc_html( $screen['label'] ) . '</a></div>';
		}
		if ( ! $c['used'] ) {
			return '<p>' . esc_html__( 'This theme carries no approved copy yet. Approved words reach the site with the next theme release.', 'optima-build' ) . '</p>';
		}
		/* translators: 1: items waiting, 2: items that need a look */
		$html = '<p>' . esc_html( sprintf( __( '%1$d with new approved copy waiting. %2$d missing on the site or need a look.', 'optima-build' ), $c['waiting'], $c['problems'] ) ) . '</p><div class="sh-btns">';
		if ( $c['waiting'] ) {
			$plan  = Optima_Sync::plan();
			$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sh-inline">';
			$html .= '<input type="hidden" name="action" value="' . esc_attr( Optima_Sync_Admin::ACTION ) . '"><input type="hidden" name="step" value="safe"><input type="hidden" name="back" value="updates">';
			$html .= '<input type="hidden" name="review" value="' . esc_attr( (string) $plan['hash'] ) . '">';
			$html .= wp_nonce_field( Optima_Sync_Admin::ACTION, '_wpnonce', true, false );
			/* translators: %d: items */
			$html .= '<button type="submit" class="button button-primary">' . esc_html( sprintf( _n( 'Apply %d now', 'Apply %d now', $c['waiting'], 'optima-build' ), $c['waiting'] ) ) . '</button></form>';
		}
		$html .= '<a class="button" href="' . esc_url( $screen['url'] ) . '">' . esc_html( $c['problems'] ? __( 'Review', 'optima-build' ) : __( 'Open Page copy', 'optima-build' ) ) . '</a></div>';
		return $html;
	}

	/** Step 5: words edited in WordPress go back to the site repo (rule 31). */
	private static function step_changes( array $c ): string {
		if ( ! $c['used'] ) {
			return '<p>' . esc_html__( 'This site has no approved copy yet, so there is nothing to bring back.', 'optima-build' ) . '</p>';
		}
		if ( ! $c['edited'] ) {
			return '<p>' . esc_html__( 'Nothing was edited in WordPress since the approved copy.', 'optima-build' ) . '</p>';
		}
		/* translators: %d: pages and posts */
		return '<p>' . esc_html( sprintf( _n( '%d page or post was edited in WordPress since the approved copy.', '%d pages or posts were edited in WordPress since the approved copy.', $c['edited'], 'optima-build' ), $c['edited'] ) ) . ' '
			. esc_html__( 'Words live in the site repo: copy each change there, then keep or replace it on Page copy.', 'optima-build' ) . '</p>'
			. '<div class="sh-btns"><a class="button" href="' . esc_url( $c['screen']['url'] ) . '">' . esc_html__( 'Review on Page copy', 'optima-build' ) . '</a></div>';
	}

	/**
	 * Step 6: only what to fix, open (Joy, 2026-12-15). What to look at and what is
	 * fine sit in two closed folds under it. On a staging copy, search engines and
	 * AI tools hidden count as fine (Optima_Hub_Update_Report::grade()).
	 */
	private static function step_health( array $f ): string {
		$g    = $f['groups'];
		$html = '';
		if ( $g['fix'] ) {
			// The card on top already says how many; the rows say what.
			$html .= self::check_rows( $g['fix'], true );
		} else {
			$html .= '<p>' . esc_html__( 'Nothing to fix.', 'optima-build' ) . '</p>';
		}
		if ( $g['look'] ) {
			/* translators: %d: checks to look at */
			$html .= '<details class="sh-upd-more"><summary>' . esc_html( sprintf( $g['fix'] ? _n( '%d more to look at', '%d more to look at', count( $g['look'] ), 'optima-build' ) : _n( '%d to look at', '%d to look at', count( $g['look'] ), 'optima-build' ), count( $g['look'] ) ) ) . '</summary>'
				. self::check_rows( $g['look'], true ) . '</details>';
		}
		if ( $g['ok'] ) {
			/* translators: %d: checks that are fine */
			$html .= '<details class="sh-upd-more"><summary>' . esc_html( sprintf( __( '%d ok', 'optima-build' ), count( $g['ok'] ) ) ) . '</summary>'
				. self::check_rows( $g['ok'], false ) . '</details>';
		}
		$html .= '<div class="sh-btns">' . self::action( '', 'recheck', __( 'Check again', 'optima-build' ) )
			. '<a class="button sh-quiet" href="' . esc_url( Optima_Hub_Admin::url( 'health' ) ) . '">' . esc_html__( 'Site health', 'optima-build' ) . ' &rsaquo;</a></div>';
		return $html;
	}

	/** Site health rows as a list: name and state, the note under it, and its button. */
	private static function check_rows( array $rows, bool $buttons ): string {
		$html = '<ul class="sh-waiting">';
		foreach ( $rows as $row ) {
			$html .= '<li><div><strong>' . esc_html( $row['label'] . ': ' . $row['value'] ) . '</strong><p class="sh-note">' . esc_html( (string) ( $row['note'] ?? '' ) ) . '</p></div>';
			if ( $buttons ) {
				$link  = ! empty( $row['link'] ) ? (string) $row['link'] : Optima_Hub_Admin::url( 'health' );
				$html .= '<a class="button" href="' . esc_url( $link ) . '">' . esc_html( ! empty( $row['link_text'] ) ? (string) $row['link_text'] : __( 'Open', 'optima-build' ) ) . '</a>';
			}
			$html .= '</li>';
		}
		return $html . '</ul>';
	}

	/* Other tools -------------------------------------------------------- */

	/**
	 * The rarer tools, each with whether it needs someone now.
	 *
	 * @return array<int,array{id:string,title:string,line:string,needs:bool,html:string}>
	 */
	private static function other_tools(): array {
		$tools = array( self::tool_fill(), self::tool_channel() );
		if ( class_exists( 'Optima_Hub_Mail' ) ) {
			$tools[] = self::tool_mail();
		}
		$tools[] = self::tool_lock();
		$tools[] = self::tool_log();
		return $tools;
	}

	/** Refill blank fields from setup file: the setup file into blank fields. */
	private static function tool_fill(): array {
		$title = __( 'Refill blank fields from setup file', 'optima-build' );
		$data  = Optima_Hub_Setup::data();
		if ( ! $data ) {
			return array( 'id' => 'sh-up-fill', 'title' => $title, 'needs' => false, 'line' => __( 'This theme has no setup file yet, so there is nothing to fill.', 'optima-build' ), 'html' => '' );
		}
		$done = (array) get_option( Optima_Hub_Setup::DONE, array() );
		// A section counts only when the feature that reads it is on (seo is read by Optima Core).
		$owner    = array( 'team' => 'optima-team', 'reviews' => 'optima-reviews', 'chat' => 'optima-chat', 'hours' => 'optima-hours', 'analytics' => 'optima-analytics', 'cards' => 'optima-cards', 'contact' => 'optima-contact', 'seo' => 'optima-core', 'offices' => 'optima-core', 'law' => 'optima-results', 'languages' => 'optima-build', 'layout' => 'optima-build' );
		$active   = (array) get_option( 'active_plugins', array() );
		$sections = array_keys( array_filter( $data, static fn( $v, $k ) => is_array( $v ) && isset( $owner[ $k ] ) && in_array( $owner[ $k ] . '/' . $owner[ $k ] . '.php', $active, true ), ARRAY_FILTER_USE_BOTH ) );
		$left     = array_values( array_diff( $sections, array_keys( $done ) ) );
		$version  = (string) wp_get_theme()->get( 'Version' );
		$line     = $left
			/* translators: 1: theme version, 2: list of sections */
			? sprintf( __( 'Setup file %1$s has sections not filled in yet: %2$s. Only blank or default fields change.', 'optima-build' ), $version, implode( ', ', $left ) )
			/* translators: %s: theme version */
			: sprintf( __( 'Setup file %s matches the site. Fill again after a theme update brings new facts; only blank or default fields change.', 'optima-build' ), $version );
		return array( 'id' => 'sh-up-fill', 'title' => $title, 'needs' => false, 'line' => $line, 'html' => self::action( '', 'refill', __( 'Fill again', 'optima-build' ), (bool) $left ) );
	}

	/** Get test versions: Test gets each release first, Stable after it is checked. */
	private static function tool_channel(): array {
		$test   = 'test' === Optima_Hub_Access::channel();
		$builds = Optima_Hub_Health::test_builds();
		$n      = 'good' === $builds['state'] ? 0 : count( (array) ( $builds['list'] ?? array() ) );
		$line   = ( $test ? __( 'Test. This site gets each release first, before the client sites.', 'optima-build' ) : __( 'Stable. This site gets releases after they are checked on the test site.', 'optima-build' ) )
			/* translators: %d: test builds */
			. ' ' . sprintf( _n( '%d test build on this site.', '%d test builds on this site.', $n, 'optima-build' ), $n );
		$html   = Optima_Hub_Access::channel_fixed()
			? '<span class="sh-note">' . esc_html__( 'The web team set this in the site\'s config file, so it cannot be changed here.', 'optima-build' ) . '</span>'
			: self::action( '', 'channel', $test ? __( 'Switch to Stable', 'optima-build' ) : __( 'Switch to Test', 'optima-build' ) );
		return array( 'id' => 'sh-up-channel', 'title' => __( 'Get test versions', 'optima-build' ), 'needs' => ! $test && $n > 0, 'line' => $line, 'html' => $html );
	}

	/** Email: how the site sends, and a test. The same test form as before. */
	private static function tool_mail(): array {
		$check = Optima_Hub_Mail::check();
		$ready = Optima_Hub_Mail::ready();
		$needs = ! $ready || 'bad' === $check['state'];
		$html  = '';
		if ( $ready ) {
			$me    = wp_get_current_user();
			$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sh-inline"><input type="hidden" name="action" value="' . esc_attr( Optima_Hub_Mail::TEST ) . '"><input type="hidden" name="back" value="updates">';
			$html .= '<input type="hidden" name="to" value="' . esc_attr( (string) $me->user_email ) . '">';
			$html .= wp_nonce_field( Optima_Hub_Mail::TEST, '_wpnonce', true, false );
			/* translators: %s: email address */
			$html .= '<button type="submit" class="button' . ( $needs ? ' button-primary' : '' ) . '">' . esc_html( sprintf( __( 'Send a test to %s', 'optima-build' ), (string) $me->user_email ) ) . '</button></form>';
		}
		$html .= '<a class="button' . ( $ready ? '' : ' button-primary' ) . '" href="' . esc_url( Optima_Hub_Mail::url() ) . '">' . esc_html( $ready ? __( 'Email settings', 'optima-build' ) : __( 'Set up Email', 'optima-build' ) ) . '</a>';
		// Not set up: the Cloudflare nudge. Set up: the route by name, or what a failed test means.
		return array( 'id' => 'sh-up-mail', 'title' => __( 'Email', 'optima-build' ), 'needs' => $needs, 'line' => $ready ? (string) $check['note'] : Optima_Hub_Mail::not_set_up_text(), 'html' => $html );
	}

	/** Site lock: only operators edit the site. The same switch as before. */
	private static function tool_lock(): array {
		$option = '0' !== (string) get_option( Optima_Hub_Lock::OPTION, '1' );
		$state  = Optima_Hub_Lock::state();
		$notes  = array(
			'on'      => __( 'On. Only operators edit the site; everyone else sees Overview, Site health and Inbox, and sends requests.', 'optima-build' ),
			'waiting' => __( 'Switched on, but no user on this site passes the operator check yet, so nobody is locked. It starts by itself once an operator account exists.', 'optima-build' ),
			'off'     => __( 'Off. Everyone edits the site as their WordPress role allows.', 'optima-build' ),
		);
		$line = $notes[ $state ] ?? '';
		if ( Optima_Hub_Lock::enabled() !== $option ) {
			$line .= ' ' . __( 'The web team set this in the site\'s code, so this switch has no effect until that changes.', 'optima-build' );
		}
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sh-inline">';
		$html .= '<input type="hidden" name="action" value="' . esc_attr( Optima_Hub_Lock::ACTION ) . '"><input type="hidden" name="on" value="' . ( $option ? '' : '1' ) . '">';
		$html .= wp_nonce_field( Optima_Hub_Lock::ACTION, '_wpnonce', true, false );
		$html .= '<button type="submit" class="button">' . esc_html( $option ? __( 'Turn off', 'optima-build' ) : __( 'Turn on', 'optima-build' ) ) . '</button></form>';
		return array( 'id' => 'sh-lock', 'title' => __( 'Site lock', 'optima-build' ), 'needs' => 'waiting' === $state, 'line' => $line, 'html' => $html );
	}

	/** Recent changes: the newest update, with the full list on Features. */
	private static function tool_log(): array {
		$line = self::last_line();
		return array(
			'id'    => 'sh-up-log',
			'title' => __( 'Last update', 'optima-build' ),
			'needs' => false,
			'line'  => '' !== $line ? $line : __( 'Nothing updated from Optima tools yet.', 'optima-build' ),
			'html'  => '<a class="button sh-quiet" href="' . esc_url( Optima_Hub_Admin::url( 'features' ) . '#sh-log' ) . '">' . esc_html__( 'Recent changes on Features', 'optima-build' ) . ' &rsaquo;</a>',
		);
	}

	/** Other tools, in one closed fold. A link or saved form that points into it opens it. */
	private static function other_fold( array $tools ): void {
		if ( ! $tools ) {
			return;
		}
		echo '<details class="sh-box sh-upd-fold sh-upd-other" id="sh-other-tools"><summary>' . esc_html__( 'Other tools', 'optima-build' ) . '<span class="sh-note">' . esc_html( implode( ', ', array_column( $tools, 'title' ) ) ) . '</span></summary>';
		foreach ( $tools as $tool ) {
			echo '<section class="sh-upd-tool" id="' . esc_attr( $tool['id'] ) . '"><h3>' . esc_html( $tool['title'] ) . '</h3><p>' . esc_html( $tool['line'] ) . '</p>';
			if ( '' !== $tool['html'] ) {
				echo '<div class="sh-btns">' . $tool['html'] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
			}
			echo '</section>';
		}
		echo '</details>';
	}

	/** One open fold with a title, for a step or tool that needs someone. */
	private static function fold( string $title, string $id, string $html ): void {
		echo '<details class="sh-box sh-upd-fold sh-upd-open" id="' . esc_attr( $id ) . '" open><summary>' . esc_html( $title ) . '</summary>'
			. '<div class="sh-upd-step">' . $html . '</div></details>'; // phpcs:ignore WordPress.Security.EscapeOutput -- each section's HTML is escaped where it is built.
	}

	/* Last update -------------------------------------------------------- */

	/** One line for the newest log entry: when, who, what. Also used on Overview. */
	public static function last_line(): string {
		$log = Optima_Hub_Features::recent_log();
		if ( ! $log ) {
			return '';
		}
		$row      = (array) $log[0];
		$features = Optima_Hub_Catalog::features();
		$name     = 'theme' === $row['slug'] ? __( 'the theme', 'optima-build' ) : ( 'optima-build' === $row['slug'] ? __( 'Optima Build', 'optima-build' ) : (string) ( $features[ $row['slug'] ]['name'] ?? $row['slug'] ) );
		$verbs    = array(
			'on'      => __( 'turned on %s', 'optima-build' ),
			'off'     => __( 'turned off %s', 'optima-build' ),
			'back'    => __( 'took %s back a version', 'optima-build' ),
			'update'  => __( 'updated %s', 'optima-build' ),
			'channel' => __( 'switched the release channel', 'optima-build' ),
		);
		$what = sprintf( $verbs[ $row['do'] ] ?? '%s', $name );
		if ( 'update' === $row['do'] && ! empty( $row['ok'] ) && false !== strpos( (string) $row['note'], '>' ) ) {
			/* translators: %s: version */
			$what .= ' ' . sprintf( __( 'to v%s', 'optima-build' ), trim( (string) substr( (string) $row['note'], strrpos( (string) $row['note'], '>' ) + 1 ) ) );
		}
		if ( 'theme' === $row['slug'] && ! empty( $row['ok'] ) && '' !== (string) $row['note'] ) {
			/* translators: %s: version */
			$what .= ' ' . sprintf( __( 'to %s', 'optima-build' ), (string) $row['note'] );
		}
		/* translators: 1: date and time, 2: person, 3: what they did */
		$line = sprintf( __( '%1$s. %2$s %3$s.', 'optima-build' ), wp_date( 'M j, g:i a', (int) $row['time'] ), (string) $row['who'], $what );
		return empty( $row['ok'] ) ? $line . ' ' . __( 'It did not finish.', 'optima-build' ) : $line;
	}

	/* Look and behavior -------------------------------------------------- */

	/** Styles for this screen only: the admin kit's variables, no new colors. */
	private static function styles(): void {
		?>
		<style>
		.sh-upd > .sh-box{margin-top:16px}
		.sh-upd-status{display:flex;flex-wrap:wrap;align-items:center;gap:12px 16px}
		.sh-upd-dot{flex:none;width:12px;height:12px;border-radius:50%;background:var(--sh-good)}
		.sh-upd-status.is-warn .sh-upd-dot{background:var(--sh-warn)}
		.sh-upd-status.is-bad .sh-upd-dot{background:var(--sh-bad)}
		.sh-upd-status.is-off .sh-upd-dot{background:var(--sh-text-3)}
		.sh-upd-status.is-good{background:color-mix(in srgb,var(--sh-good) 7%,var(--sh-surface));border-color:color-mix(in srgb,var(--sh-good) 25%,transparent)}
		.sh-upd-status.is-bad{border-color:color-mix(in srgb,var(--sh-bad) 30%,transparent)}
		.sh-upd-line-text{flex:1 1 300px;margin:0;font-size:16px;color:var(--sh-text-2)}
		.sh-upd-line-text strong{font-family:var(--sh-display);font-weight:700;color:var(--sh-navy)}
		.sh-upd-go,.sh-upd .sh-btns,.sh-upd-row{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
		.sh-upd-go form,.sh-upd .sh-btns form,.sh-upd-row form{margin:0}
		.sh-upd .sh-btns{margin-top:12px}
		.sh-upd-row{gap:8px 12px}
		.sh-upd-bar{display:flex;flex-wrap:wrap;align-items:baseline;justify-content:space-between;gap:6px 16px;margin:26px 0 0}
		.sh .sh-upd .sh-upd-bar .sh-upd-h{margin:0}
		.sh .sh-upd button.sh-upd-copy{padding:0;font-size:13px;font-weight:500;color:var(--sh-accent-text);text-decoration:underline;text-underline-offset:3px;cursor:pointer}
		.sh-upd-bar + .sh-box{margin-top:10px}
		.sh-upd-fold>summary{cursor:pointer;font-family:var(--sh-display);font-size:17px;font-weight:700;color:var(--sh-navy)}
		.sh-upd-fold>summary::marker{color:var(--sh-accent-text)}
		.sh-upd-fold>summary .sh-note{margin-left:10px;font-family:var(--sh-body);font-size:13px;font-weight:400}
		.sh-upd-step{padding-top:12px}
		.sh-upd-step>p:first-child{margin-top:0}
		.sh .sh-upd .sh-upd-h{margin:0 0 6px;font-family:var(--sh-display);font-size:19px;font-weight:700;color:var(--sh-navy)}
		.sh-upd-list{list-style:none;margin:0;padding:0}
		.sh-upd-sum{margin:0;border-top:1px solid var(--sh-border)}
		.sh-upd-sum:first-child{border-top:0}
		.sh-upd-sum summary{display:flex;align-items:center;gap:14px;min-height:56px;padding:10px 8px;margin:0 -8px;list-style:none;cursor:pointer;color:var(--sh-text-2);font-size:15px;border-radius:12px}
		.sh-upd-sum summary::-webkit-details-marker{display:none}
		.sh-upd-sum summary:hover{background:var(--sh-surface-2)}
		.sh-upd-sum summary:focus-visible{outline:2px solid var(--sh-accent-text);outline-offset:2px}
		.sh-upd-sum strong{color:var(--sh-navy);font-weight:700}
		.sh-upd-sum-text{flex:1;min-width:0}
		.sh-upd-word{flex:none;font-size:13px;font-weight:500;color:var(--sh-good)}
		.sh-upd-sum.is-off .sh-upd-word{color:var(--sh-text-3)}
		.sh-upd-more{margin-top:10px;border-top:1px solid var(--sh-border);padding-top:8px}
		.sh-upd-more>summary{cursor:pointer;padding:4px 0;font-weight:600;color:var(--sh-text-2)}
		.sh-upd-more[open]>summary{margin-bottom:8px}
		.sh-upd-more>summary:focus-visible{outline:2px solid var(--sh-accent-text);outline-offset:2px}
		.sh-upd-sum-go{color:var(--sh-accent-text);font-size:22px;line-height:1;transition:transform .15s ease}
		.sh-upd-sum details[open] .sh-upd-sum-go{transform:rotate(90deg)}
		.sh-upd-sum .sh-upd-step{padding:4px 0 18px 42px}
		.sh-upd-sum summary{min-height:48px}
		.sh-upd-mark{flex:none;position:relative;width:28px;height:28px;border-radius:50%;background:color-mix(in srgb,var(--sh-good) 14%,transparent)}
		.sh-upd-mark::after{content:"";position:absolute;left:10px;top:6px;width:6px;height:11px;border:solid var(--sh-good);border-width:0 2.5px 2.5px 0;transform:rotate(45deg)}
		.sh-upd-sum.is-off .sh-upd-mark{background:var(--sh-surface-2)}
		.sh-upd-sum.is-off .sh-upd-mark::after{left:9px;top:13px;width:10px;height:0;border-width:0 0 2px;border-color:var(--sh-text-3);transform:none}
		.sh-upd-tool{margin-top:16px;padding-top:16px;border-top:1px solid var(--sh-border)}
		.sh-upd-tool:first-of-type{margin-top:12px}
		.sh-upd-tool h3{margin:0;font-family:var(--sh-display);font-size:15px;font-weight:700;color:var(--sh-navy)}
		.sh-upd-tool p{margin:4px 0 0;color:var(--sh-text-2)}
		.sh-upd-tool .sh-btns{margin-top:10px}
		.sh-upd-key{margin-top:14px;padding-top:10px;border-top:1px solid var(--sh-border)}
		.sh-upd-key summary{cursor:pointer;font-weight:600}
		.sh-upd-keyform label{flex-basis:100%}
		.sh-upd-keyform input[type=password]{flex:1 1 16em;min-width:0;max-width:100%}
		@media (max-width:782px){.sh-upd-sum .sh-upd-step{padding-left:0}}
		@media (prefers-reduced-motion:reduce){.sh-upd-sum-go{transition:none}}
		</style>
		<?php
	}

	/**
	 * The copy buttons (the clipboard on a secure page, the hidden text box
	 * otherwise), and opening a closed fold when a link or a saved form points
	 * at something inside it.
	 */
	private static function script(): void {
		?>
		<script>
		( function () {
			document.querySelectorAll( '.sh-upd [data-sh-copy]' ).forEach( function ( button ) {
				button.addEventListener( 'click', function () {
					var box  = document.getElementById( button.getAttribute( 'data-sh-copy' ) );
					var note = button.nextElementSibling;
					var label = button.getAttribute( 'data-sh-label' ) || button.textContent;
					var done = function () {
						button.setAttribute( 'data-sh-label', label );
						button.textContent = button.getAttribute( 'data-sh-done' );
						if ( note ) { note.textContent = button.getAttribute( 'data-sh-done' ); }
						setTimeout( function () { button.textContent = label; }, 5000 );
					};
					if ( ! box ) {
						return;
					}
					if ( navigator.clipboard && window.isSecureContext ) {
						navigator.clipboard.writeText( box.value ).then( done );
						return;
					}
					box.hidden = false;
					box.select();
					document.execCommand( 'copy' );
					box.hidden = true;
					done();
				} );
			} );
			var reveal = function ( id ) {
				var target = id ? document.getElementById( id ) : null;
				if ( ! target ) {
					return false;
				}
				for ( var fold = target.closest( 'details' ); fold; fold = fold.parentElement ? fold.parentElement.closest( 'details' ) : null ) {
					fold.open = true;
				}
				if ( 'DETAILS' === target.tagName ) {
					target.open = true;
				}
				target.scrollIntoView();
				return true;
			};
			reveal( decodeURIComponent( location.hash.slice( 1 ) ) );
			document.querySelectorAll( '.sh-upd a[href^="#"]' ).forEach( function ( link ) {
				link.addEventListener( 'click', function ( e ) {
					var id = link.getAttribute( 'href' ).slice( 1 );
					if ( reveal( id ) ) {
						e.preventDefault();
						history.replaceState( null, '', '#' + id );
					}
				} );
			} );
		}() );
		</script>
		<?php
	}
}
