<?php
/**
 * The private page: /social/<private link>.
 *
 * The page renders by itself, without the theme's header, menu or footer, so a
 * firm sees one thing with nothing to wander off to. It dresses from the
 * theme's DESIGN.md like every Optima feature, and because it renders without
 * the theme it loads the DESIGN.md fonts itself (plugin-first rule 8).
 *
 * It is never indexed, never cached, sends no referrer and holds nothing in
 * its own markup: everything a person sees is fetched after the link has been
 * checked (Optima_Social_Api).
 *
 * @package Optima_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Social_Page {

	const QUERY = 'optima_social';

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'rules' ), 15 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'dispatch' ), 0 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'no_canonical' ) );
	}

	public static function rules(): void {
		$base = preg_quote( (string) Optima_Social::get( 'base' ), '#' );
		$len  = Optima_Social_Access::PUB_LEN + Optima_Social_Access::SIG_LEN;
		add_rewrite_rule( '^' . $base . '/([A-Za-z0-9_-]{' . $len . '})/?$', 'index.php?' . self::QUERY . '=$matches[1]', 'top' );
		if ( get_option( Optima_Social::FLUSH ) ) {
			delete_option( Optima_Social::FLUSH );
			flush_rewrite_rules( false );
		}
	}

	public static function query_vars( array $vars ): array {
		$vars[] = self::QUERY;
		return $vars;
	}

	/** The private page keeps the address it was opened at. */
	public static function no_canonical( $redirect ) {
		return '' !== (string) get_query_var( self::QUERY ) ? false : $redirect;
	}

	public static function dispatch(): void {
		$word = (string) get_query_var( self::QUERY );
		if ( '' === $word ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'Cache-Control: no-store, private, max-age=0' );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Frame-Options: DENY' );
		header( 'X-Content-Type-Options: nosniff' );

		$operator = is_user_logged_in() && Optima_Social::operator();
		if ( ! $operator && ! Optima_Social_Access::allow( 'open', 120, 600 ) ) {
			self::closed( 429, __( 'Please wait a few minutes, then open your link again.', 'optima-social' ) );
		}
		$person = Optima_Social_Access::person( $word );
		$firm   = $person ? Optima_Social_Store::firm( $person['firm'] ) : null;
		if ( ! $person || ! $firm ) {
			Optima_Social_Access::allow( 'bad', 20, 900 );
			self::closed( 404, __( 'This link doesn’t work any more.', 'optima-social' ) );
		}
		if ( ! $operator && ! $firm['on'] ) {
			self::closed( 403, __( 'This page isn’t open yet.', 'optima-social' ) );
		}
		self::shell(
			array(
				'api'   => esc_url_raw( rest_url( 'optima-social/v1/' ) ),
				'link'  => $word,
				'nonce' => $operator ? wp_create_nonce( 'wp_rest' ) : '',
			)
		);
		exit;
	}

	/* ---- Markup ------------------------------------------------------- */

	/**
	 * The DESIGN.md font names: display, body, mono. A name that is not a plain
	 * font name is left out, and the page falls back to the system font for it.
	 *
	 * @return array<string,string>
	 */
	private static function font_names(): array {
		$font = class_exists( 'Optima_Hub_Design' ) ? (array) ( Optima_Hub_Design::tokens()['font'] ?? array() ) : array();
		$want = array(
			'display' => (string) ( $font['display'] ?? 'Montserrat' ),
			'body'    => (string) ( $font['body'] ?? 'IBM Plex Sans' ),
			'mono'    => (string) ( $font['mono'] ?? 'IBM Plex Mono' ),
		);
		return array_filter( $want, static fn( $name ) => 1 === preg_match( '/^[A-Za-z0-9 ]{2,40}$/', $name ) );
	}

	/** The DESIGN.md fonts, as one stylesheet address. '' when there is none to load. */
	private static function fonts(): string {
		$weights = array(
			'display' => 'wght@700;800',
			'body'    => 'wght@400;500;600',
			'mono'    => 'wght@500',
		);
		$parts   = array();
		foreach ( self::font_names() as $role => $name ) {
			$parts[ $name ] = 'family=' . str_replace( ' ', '+', $name ) . ':' . $weights[ $role ];
		}
		return $parts ? 'https://fonts.googleapis.com/css2?' . implode( '&', $parts ) . '&display=swap' : '';
	}

	private static function head( string $title ): void {
		echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
		echo '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">';
		echo '<meta name="robots" content="noindex, nofollow, noarchive"><meta name="referrer" content="no-referrer">';
		echo '<title>' . esc_html( $title ) . '</title>';
		$fonts = self::fonts();
		if ( '' !== $fonts ) {
			echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
			echo '<link rel="stylesheet" href="' . esc_url( $fonts ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources -- this page renders without the theme.
		}
		if ( class_exists( 'Optima_Hub_Design' ) ) {
			Optima_Hub_Design::print_vars();
		} else {
			// Without Optima Build there is no DESIGN.md reader: the Optima design system values stand in.
			echo '<style id="optima-tokens">:root{--optima-ink:#12163A;--optima-ink-2:#4A5378;--optima-surface:#FFFFFF;--optima-canvas:#F4F7FB;--optima-line:#DDE4EE;--optima-accent:#1272C4;--optima-accent-ink:#FFFFFF;--optima-highlight:#FDC134;--optima-night:#0B0E26;--optima-positive:#2BA24B;--optima-negative:#E23B2E;--optima-caution:#8A5A00;--optima-night-ink-2:#B7C0D6;--optima-radius-sm:8px;--optima-radius-md:12px;--optima-radius-lg:24px}</style>';
		}
		// The page's three font names, from the same DESIGN.md values (names are letters, digits and spaces only).
		$names = '';
		foreach ( self::font_names() as $role => $name ) {
			$names .= '--optima-social-' . $role . ':"' . $name . '";';
		}
		echo '<style id="optima-social-fonts">:root{' . $names . '}</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- checked against a plain-name pattern in font_names().
		echo '<link rel="stylesheet" href="' . esc_url( OPTIMA_SOCIAL_URL . 'assets/social.css?ver=' . OPTIMA_SOCIAL_VERSION ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources
		echo '</head><body>';
	}

	/**
	 * The logo in the top band. The official Optima logo file (the ring and
	 * arrow with the name) ships with the plugin and is never retyped as text.
	 * A white-label site (OPTIMA_HUB_BRAND false) gets '' and shows its own
	 * name, or its own image through the optima_social_logo filter.
	 *
	 * @return array{0:string,1:string} Image address and its alt text.
	 */
	public static function logo(): array {
		$own = ! class_exists( 'Optima_Admin_UI' ) || Optima_Admin_UI::branded();
		$url = $own ? OPTIMA_SOCIAL_URL . 'assets/optima-logo-white-text.svg' : '';
		$alt = $own ? 'Optima Digital' : (string) get_bloginfo( 'name' );
		return array( (string) apply_filters( 'optima_social_logo', $url ), $alt );
	}

	/** The top band: the logo, and whose page this is. */
	private static function band(): void {
		list( $logo, $alt ) = self::logo();
		echo '<div class="dark"><header class="bar"><div class="wrap">';
		if ( '' !== $logo ) {
			echo '<span class="logo"><img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $alt ) . '" width="126" height="40"></span>';
		} else {
			echo '<span class="logo name">' . esc_html( get_bloginfo( 'name' ) ) . '</span>';
		}
		echo '<div class="firm"><span class="eyebrow">' . esc_html__( 'Social posts', 'optima-social' ) . '</span><span id="os-firm"></span></div>';
		echo '</div></header><section class="hero"><div class="wrap" id="top">';
	}

	private static function foot(): void {
		echo '<footer class="dark foot"><div class="wrap">';
		echo '<h2>' . esc_html__( 'Stuck, or not sure', 'optima-social' ) . ' <span class="g">' . esc_html__( 'what to press?', 'optima-social' ) . '</span></h2>';
		echo '<p>' . esc_html__( 'Reply to any email from us and a person at Optima will help you.', 'optima-social' ) . '</p>';
		echo '</div></footer>';
	}

	/** The page itself. Everything inside it is drawn by social.js from what the API returns. */
	private static function shell( array $config ): void {
		self::head( __( 'Social posts', 'optima-social' ) );
		self::band();
		echo '<h1 tabindex="-1">' . esc_html__( 'One moment.', 'optima-social' ) . '</h1>';
		echo '</div></section></div>';
		echo '<main class="wrap" id="view"><noscript><div class="note warn">' . esc_html__( 'This page needs JavaScript. Reply to any email from us and a person at Optima will help you.', 'optima-social' ) . '</div></noscript></main>';
		self::foot();
		echo '<script>window.optimaSocial=' . wp_json_encode( $config ) . ';</script>';
		echo '<script src="' . esc_url( OPTIMA_SOCIAL_URL . 'assets/social.js?ver=' . OPTIMA_SOCIAL_VERSION ) . '"></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources
		echo '</body></html>';
	}

	/** A page for a link that cannot be opened. Says the same thing whatever the reason. */
	private static function closed( int $status, string $say ): void {
		status_header( $status );
		self::head( __( 'Social posts', 'optima-social' ) );
		self::band();
		echo '<h1>' . esc_html( $say ) . '</h1>';
		echo '<p class="lead">' . esc_html__( 'Reply to any email from us and a person at Optima will send you a new link.', 'optima-social' ) . '</p>';
		echo '</div></section></div><main class="wrap"></main>';
		echo '</body></html>';
		exit;
	}
}
