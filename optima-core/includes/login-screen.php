<?php
/**
 * The Optima login screen (Joy, 2026-12-09): the official logo on navy with an
 * azure button, so the first screen of the dashboard looks like the rest of it.
 *
 * Only the login screen changes; every other stock WordPress screen stays as
 * WordPress made it. A white-label site (OPTIMA_HUB_BRAND false) keeps the
 * plain login, and Optima Members keeps its own login look (the business's
 * logo for its members), so neither is touched here.
 *
 * The logo is the official file (design-system/assets/optima-logo-white-text.svg,
 * paths unchanged), never retyped.
 *
 * @package Optima_Core
 */

defined( 'ABSPATH' ) || exit;

/** Optima look on wp-login.php. */
final class Optima_Core_Login_Screen {

	/** Hook in. */
	public static function boot(): void {
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'style' ) );
		add_filter( 'login_headerurl', array( __CLASS__, 'url' ) );
		add_filter( 'login_headertext', array( __CLASS__, 'text' ) );
	}

	/** True when this login screen wears the Optima look. */
	public static function on(): bool {
		if ( defined( 'OPTIMA_HUB_BRAND' ) && ! OPTIMA_HUB_BRAND ) {
			return false;
		}
		// Optima Members styles the login for the business's own members.
		return ! class_exists( 'Optima_Members_Front' );
	}

	/** The logo links home, not to WordPress.org. */
	public static function url( $url ) {
		return self::on() ? home_url( '/' ) : $url;
	}

	/** The logo's text for screen readers. */
	public static function text( $text ) {
		return self::on() ? 'Optima' : $text;
	}

	/** Navy page, white card, azure button. Brand colors only. */
	public static function style(): void {
		if ( ! self::on() ) {
			return;
		}
		$logo = plugins_url( 'assets/optima-logo-white-text.svg', OPTIMA_CORE_FILE );
		$css  = 'body.login{background:#1B2150;}'
			. '.login h1 a{background:url("' . esc_url( $logo ) . '") no-repeat center/contain;width:240px;height:76px;margin:0 auto 24px;}'
			. '.login form{background:#fff;border:0;border-radius:12px;box-shadow:0 8px 30px rgba(18,22,58,.35);padding:26px 24px;}'
			. '.login label{color:#1B2150;font-weight:600;}'
			. '.login input[type=text]:focus,.login input[type=password]:focus,.login input[type=email]:focus{border-color:#1272C4;box-shadow:0 0 0 1px #1272C4;}'
			. '.wp-core-ui .button-primary{background:#1272C4;border-color:#1272C4;border-radius:8px;}'
			. '.wp-core-ui .button-primary:hover,.wp-core-ui .button-primary:focus{background:#0E5DA2;border-color:#0E5DA2;}'
			. '.login .button.wp-hide-pw .dashicons{color:#1272C4;}'
			. '.login #nav a,.login #backtoblog a,.login .privacy-policy-page-link a{color:#fff;}'
			. '.login #nav a:hover,.login #backtoblog a:hover{color:#FDC134;}'
			. '.login .message,.login .notice,.login .success{border-left-color:#1272C4;border-radius:8px;}'
			. '.login #login_error{border-left-color:#B32419;border-radius:8px;}'
			. '.language-switcher label .dashicons{color:#fff;}';
		echo '<style id="optima-login">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed CSS, the one URL is escaped.
	}
}

Optima_Core_Login_Screen::boot();
