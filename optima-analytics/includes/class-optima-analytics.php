<?php
/**
 * The front-end part: consent defaults, the tag, the cookie notice, and the
 * click reporting every Optima feature shares.
 *
 * Order matters. Google consent mode must be set before Tag Manager (or the
 * GA4 tag) loads, so the defaults print first in <head>, then the tag.
 *
 * Google Tag Manager is the standard on every Optima client site (agency standard):
 * tags, conversions and the GA4 config live in the container, and this plugin
 * only loads it. A GA4 measurement ID on its own is the fallback for a site
 * with no container.
 *
 * Consent: "opt-out" (the US default we use) counts visits and shows a small
 * notice with a "No thanks" button; "opt-in" waits for a yes. A visitor's
 * browser sending Global Privacy Control counts as "no" either way. Ad signals
 * stay denied unless the site turns them on (only sites running paid ads).
 * Ad personalization (remarketing) is always off: the notice promises visits are
 * never used for ads, and ad signals are for measuring ads only. Consent mode
 * denies it and allow_ad_personalization_signals is set to false here, before
 * Tag Manager loads. A setting inside the container is too late: the Google
 * tag's first request on each page goes out before a container tag's gtag()
 * call is processed.
 *
 * Clicks: any link with data-optima-track="event_name" (and optionally
 * data-optima-label and data-optima-location) is reported, any element with
 * data-optima-view="event_name" reports once when the page loads, and scripts
 * can call window.optimaTrack( 'event_name', { location: '...' }, 'old_name' ).
 * With Tag Manager the event goes into the dataLayer for the container's
 * triggers; with only a GA4 tag it is sent with gtag().
 *
 * Event names (docs/plugin-first.md rule 50): call_click, text_click,
 * email_click, form_submit, booking_click, directions_click, chat_start. Each
 * carries location (where on the page: call_bar, lets_talk_sheet, team_card,
 * chat, form) and method (tel, sms, mailto, link, gravity_forms, chat). Phone
 * numbers and email addresses never go into the dataLayer: a tel:, sms: or
 * mailto: link sends its method, never its address, and a form sends its ID.
 *
 * Old names: before rule 50 the plugins sent contact_call, contact_text,
 * contact_book, contact_open, team_call, team_email, chat_open, chat_book,
 * chat_work, chat_link, chip_click, handoff and lead_submit. A site whose Tag
 * Manager triggers still listen for them sets OPTIMA_ANALYTICS_LEGACY_EVENTS
 * to true in wp-config.php (or returns true from the
 * optima_analytics_legacy_events filter), and every click then also sends its
 * old name. Off by default. See README.md.
 *
 * Gravity Forms: a confirmation sends form_submit once per submission, with
 * the form ID only. AJAX forms report on Gravity Forms' own
 * gform_confirmation_loaded event; a form that reloads the page leaves a
 * hidden marker in its confirmation; a form that redirects leaves a
 * five-minute cookie holding the form ID, read and cleared on the next page.
 *
 * Nothing loads on staging or local copies, or for people who edit the site.
 *
 * @package Optima_Analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Analytics {

	const OPTION = 'optima_analytics';
	const COOKIE = 'optima_consent';

	public static function boot(): void {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
		add_action( 'wp_body_open', array( __CLASS__, 'body_open' ), 1 );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 20 );
		add_shortcode( 'optima_privacy_choices', array( __CLASS__, 'choices_link' ) );
		add_filter( 'gform_confirmation', array( __CLASS__, 'form_confirmation' ), 20, 4 );
	}

	/** The cookie a redirecting Gravity Forms confirmation leaves for the next page. */
	const FORM_COOKIE = 'optima_form_submit';

	/**
	 * Also send the pre-rule-50 event names? Off unless wp-config sets
	 * OPTIMA_ANALYTICS_LEGACY_EVENTS to true or the filter says so.
	 */
	public static function legacy_events(): bool {
		$on = defined( 'OPTIMA_ANALYTICS_LEGACY_EVENTS' ) && (bool) OPTIMA_ANALYTICS_LEGACY_EVENTS;
		return (bool) apply_filters( 'optima_analytics_legacy_events', $on );
	}

	/**
	 * Gravity Forms confirmation: leave a marker (text confirmation) or a short
	 * cookie (redirect) so the page reports form_submit once. Only the form ID
	 * travels, never anything the visitor typed. AJAX confirmations also fire
	 * Gravity Forms' gform_confirmation_loaded, which the script uses; the marker
	 * keeps the two from counting twice.
	 *
	 * @param mixed $confirmation A message (string) or array( 'redirect' => url ).
	 * @param mixed $form         The form.
	 * @return mixed
	 */
	public static function form_confirmation( $confirmation, $form, $entry = null, $ajax = false ) {
		$id = is_array( $form ) ? absint( $form['id'] ?? 0 ) : 0;
		if ( ! $id || '' === self::tag() ) {
			return $confirmation;
		}
		if ( is_array( $confirmation ) && ! empty( $confirmation['redirect'] ) ) {
			if ( ! headers_sent() ) {
				setcookie(
					self::FORM_COOKIE,
					(string) $id,
					array(
						'expires'  => time() + 5 * MINUTE_IN_SECONDS,
						'path'     => '/', // The page script clears it at the same path.
						'secure'   => is_ssl(),
						'httponly' => false, // The page script reads and clears it.
						'samesite' => 'Lax',
					)
				);
			}
			return $confirmation;
		}
		if ( is_string( $confirmation ) ) {
			$confirmation .= '<span hidden data-optima-form-submit="' . esc_attr( (string) $id ) . '"></span>';
		}
		return $confirmation;
	}

	/** @return array{gtm:string, ga4:string, mode:string, ads:bool, skip_editors:bool, notice:string, privacy_page:int, late:bool} */
	public static function settings(): array {
		$s = (array) get_option( self::OPTION, array() );
		return array(
			'gtm'          => strtoupper( trim( (string) ( $s['gtm'] ?? '' ) ) ),
			'ga4'          => strtoupper( trim( (string) ( $s['ga4'] ?? '' ) ) ),
			'mode'         => 'optin' === ( $s['mode'] ?? '' ) ? 'optin' : 'optout',
			'ads'          => ! empty( $s['ads'] ),
			'skip_editors' => ! isset( $s['skip_editors'] ) || ! empty( $s['skip_editors'] ),
			'notice'       => (string) ( $s['notice'] ?? '' ),
			'privacy_page' => (int) ( $s['privacy_page'] ?? (int) get_option( 'wp_page_for_privacy_policy' ) ),
			// On by default: the tag loads once the page has shown, so it never slows the first screen.
			'late'         => ! isset( $s['late'] ) || ! empty( $s['late'] ),
		);
	}

	public static function valid_gtm( string $id ): bool {
		return (bool) preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $id );
	}

	public static function valid_ga4( string $id ): bool {
		return (bool) preg_match( '/^G-[A-Z0-9]{4,14}$/', $id );
	}

	/** Which tag this site loads: 'gtm', 'ga4', or '' for none. */
	public static function tag(): string {
		$s = self::settings();
		if ( self::valid_gtm( $s['gtm'] ) ) {
			return 'gtm';
		}
		return self::valid_ga4( $s['ga4'] ) ? 'ga4' : '';
	}

	/** The live, public site, with a visitor (not someone editing the site). */
	public static function should_load(): bool {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$live = '1' === (string) get_option( 'blog_public' )
			&& 'production' === wp_get_environment_type()
			&& ! self::staging_host( $host );
		$live = (bool) apply_filters( 'optima_analytics_is_live', $live );
		if ( ! $live || '' === self::tag() || is_admin() ) {
			return false;
		}
		return ! ( self::settings()['skip_editors'] && current_user_can( 'edit_posts' ) );
	}

	/**
	 * A staging, local or private address. The hosting providers' staging
	 * suffixes come from Optima Core's list (Optima_Core_Staging::HOSTS) when
	 * Optima Core is active, so every Optima plugin agrees on what staging is;
	 * without it, the two WP Engine suffixes this plugin always knew.
	 */
	public static function staging_host( string $host ): bool {
		$host     = strtolower( $host );
		$suffixes = ( class_exists( 'Optima_Core_Staging' ) && defined( 'Optima_Core_Staging::HOSTS' ) )
			? (array) Optima_Core_Staging::HOSTS
			: array( '.wpengine.com', '.wpenginepowered.com' );
		foreach ( $suffixes as $suffix ) {
			$suffix = strtolower( (string) $suffix );
			if ( '' !== $suffix && ( str_ends_with( $host, $suffix ) || ltrim( $suffix, '.' ) === $host ) ) {
				return true;
			}
		}
		return (bool) preg_match( '/(staging|\.local$|\.test$|localhost|^127\.|^10\.|^192\.168\.)/i', $host );
	}

	public static function default_notice( string $mode ): string {
		return 'optin' === $mode
			? __( 'May we count your visit? It shows us which pages help people. We never sell data or use it for ads.', 'optima-analytics' )
			: __( 'We count visits to see which pages help people. We never sell data or use it for ads.', 'optima-analytics' );
	}

	public static function head(): void {
		if ( ! self::should_load() ) {
			return;
		}
		$s   = self::settings();
		$cfg = array(
			'mode'   => $s['mode'],
			'ads'    => $s['ads'],
			'cookie' => self::COOKIE,
			'tag'    => self::tag(),
			'legacy' => self::legacy_events(),
			'form'   => self::FORM_COOKIE,
		);
		// Consent defaults first, before any Google tag.
		?>
<script id="optima-consent-default">
window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}
window.optimaConsentConfig=<?php echo wp_json_encode( $cfg ); ?>;
(function(c){var m=document.cookie.match(new RegExp('(?:^|; )'+c.cookie+'=(granted|denied)'));var gpc=navigator.globalPrivacyControl===true;
var a=m?m[1]:((c.mode==='optin'||gpc)?'denied':'granted');var ad=c.ads?a:'denied';
gtag('consent','default',{analytics_storage:a,ad_storage:ad,ad_user_data:ad,ad_personalization:'denied',functionality_storage:'granted',security_storage:'granted',wait_for_update:500});
gtag('set','ads_data_redaction',ad==='denied');gtag('set','allow_ad_personalization_signals',false);})(window.optimaConsentConfig);
</script>
		<?php
		if ( 'gtm' === self::tag() ) {
			$id = esc_js( $s['gtm'] );
			?>
<script>(function(w,d,s,l,i,late){function go(){if(w.optimaGtmLoaded)return;w.optimaGtmLoaded=1;w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);}
if(!late){go();return;}
/* After the page has shown: on load (plus a moment), or the first tap, scroll or key, whichever comes first. */
var ev=['pointerdown','keydown','scroll','touchstart'];function now(){ev.forEach(function(e){w.removeEventListener(e,now,{passive:true});});go();}
ev.forEach(function(e){w.addEventListener(e,now,{passive:true,once:true});});
function idle(){(w.requestIdleCallback||function(cb){setTimeout(cb,1500);})(go,{timeout:3000});}
if(d.readyState==='complete'){idle();}else{w.addEventListener('load',idle);}
})(window,document,'script','dataLayer','<?php echo $id; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_js above. ?>',<?php echo $s['late'] ? 'true' : 'false'; ?>);</script>
			<?php
		} else {
			$id = $s['ga4'];
			?>
<script async src="<?php echo esc_url( 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $id ) ); ?>"></script>
<script>gtag('js',new Date());gtag('config','<?php echo esc_js( $id ); ?>');</script>
			<?php
		}
	}

	/** Tag Manager's fallback for browsers with scripts off. */
	public static function body_open(): void {
		if ( 'gtm' !== self::tag() || ! self::should_load() ) {
			return;
		}
		$src = 'https://www.googletagmanager.com/ns.html?id=' . rawurlencode( self::settings()['gtm'] );
		echo '<noscript><iframe src="' . esc_url( $src ) . '" height="0" width="0" style="display:none;visibility:hidden" title="Google Tag Manager"></iframe></noscript>' . "\n";
	}

	/** The notice (hidden until the script decides to show it) and the script. */
	public static function footer(): void {
		if ( ! self::should_load() ) {
			return;
		}
		$s       = self::settings();
		$text    = '' !== trim( $s['notice'] ) ? $s['notice'] : self::default_notice( $s['mode'] );
		$privacy = $s['privacy_page'] ? get_permalink( $s['privacy_page'] ) : '';
		$yes     = 'optin' === $s['mode'] ? __( 'Allow', 'optima-analytics' ) : __( 'OK', 'optima-analytics' );
		?>
<div class="optima-consent" id="optima-consent" role="region" aria-label="<?php esc_attr_e( 'Cookie notice', 'optima-analytics' ); ?>" hidden>
	<p><?php echo esc_html( $text ); ?><?php if ( $privacy ) : ?> <a href="<?php echo esc_url( $privacy ); ?>"><?php esc_html_e( 'Privacy policy', 'optima-analytics' ); ?></a><?php endif; ?></p>
	<div class="optima-consent-actions">
		<button type="button" class="optima-consent-no" data-optima-consent="denied"><?php esc_html_e( 'No thanks', 'optima-analytics' ); ?></button>
		<button type="button" class="optima-consent-yes" data-optima-consent="granted"><?php echo esc_html( $yes ); ?></button>
	</div>
</div>
<style id="optima-consent-css"><?php echo self::css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS. ?></style>
<script id="optima-consent-js"><?php echo self::js(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static JS. ?></script>
		<?php
	}

	/** [optima_privacy_choices]: a link that reopens the notice. */
	public static function choices_link( $atts = array() ): string {
		$atts = shortcode_atts( array( 'text' => __( 'Privacy choices', 'optima-analytics' ) ), $atts );
		return '<a href="#privacy-choices" data-optima-privacy>' . esc_html( $atts['text'] ) . '</a>';
	}

	/**
	 * The notice dresses only from the --optima-* variables Optima Build prints
	 * from the theme's DESIGN.md (rule 7): surface and ink for the panel, the
	 * accent and accent-ink for the button, the theme's radii. It names every
	 * value itself, so a theme that defines --surface but not --text can no
	 * longer leave light text on a white panel. Without Optima Build the
	 * fallbacks are the browser's own neutral system colors (Canvas and
	 * CanvasText), which always read against each other. A page that sets
	 * data-theme="dark" gets the night colors.
	 */
	private static function css(): string {
		return '.optima-consent{--oc-bg:var(--optima-surface,Canvas);--oc-text:var(--optima-ink,CanvasText);--oc-muted:var(--optima-ink-2,CanvasText);'
			. '--oc-line:var(--optima-line,GrayText);--oc-accent:var(--optima-accent,CanvasText);--oc-on:var(--optima-accent-ink,Canvas);'
			. 'position:fixed;left:16px;right:16px;bottom:16px;z-index:9999;max-width:420px;padding:12px 14px;border-radius:var(--optima-radius-lg,1rem);'
			. 'background:var(--oc-bg);color:var(--oc-text);border:1px solid var(--oc-line);'
			. 'box-shadow:0 18px 50px -12px color-mix(in srgb,var(--oc-text) 35%,transparent);font-size:14px;line-height:1.45;font-family:var(--optima-font-body,inherit)}'
			. ':root[data-theme="dark"] .optima-consent{--oc-bg:var(--optima-night,CanvasText);--oc-text:var(--optima-canvas,Canvas);--oc-muted:var(--optima-night-ink-2,Canvas);--oc-line:var(--optima-night-ink-2,GrayText)}'
			. '.optima-consent[hidden]{display:none}.optima-consent p{margin:0 0 10px;color:var(--oc-muted);text-wrap:pretty}'
			. '.optima-consent a{color:var(--oc-text);text-decoration:underline}.optima-consent-actions{display:flex;gap:8px;justify-content:flex-end}'
			. '.optima-consent button{font:inherit;font-weight:var(--optima-button-weight,500);min-height:44px;padding:0 18px;border-radius:var(--optima-button-radius,999px);cursor:pointer;border:1px solid var(--oc-line);background:transparent;color:var(--oc-text)}'
			. '.optima-consent .optima-consent-yes{background:var(--oc-accent);border-color:var(--oc-accent);color:var(--oc-on)}'
			. '.optima-consent button:focus-visible{outline:2px solid var(--oc-accent);outline-offset:2px}'
			. '@media (min-width:600px){.optima-consent{right:auto;left:24px;bottom:24px;padding:16px 18px;font-size:15px}}';
	}

	private static function js(): string {
		return <<<'JS'
(function(){var c=window.optimaConsentConfig||{};var box=document.getElementById('optima-consent');
function has(){return new RegExp('(?:^|; )'+c.cookie+'=(granted|denied)').test(document.cookie);}
/* Focus moves into the notice only when the visitor opens it (Privacy choices), never on page load (WCAG 2.2), and goes back to the link that opened it. */
var opener=null;function hide(){if(!box)return;var back=box.contains(document.activeElement)?opener:null;box.hidden=true;opener=null;if(back&&back.focus)back.focus({preventScroll:true});}
function set(v){document.cookie=c.cookie+'='+v+'; Max-Age=15552000; Path=/; SameSite=Lax'+(location.protocol==='https:'?'; Secure':'');
var ad=c.ads?v:'denied';gtag('consent','update',{analytics_storage:v,ad_storage:ad,ad_user_data:ad,ad_personalization:'denied'});
window.dataLayer.push({event:'optima_consent_update',consent:v});hide();}
function show(from){if(box){opener=from||null;box.hidden=false;var b=box.querySelector('.optima-consent-yes');if(b)b.focus({preventScroll:true});}}
if(box){box.addEventListener('click',function(e){var b=e.target.closest('[data-optima-consent]');if(b)set(b.getAttribute('data-optima-consent'));});
box.addEventListener('keydown',function(e){if(e.key==='Escape')hide();});}
/* First visit: shown without taking focus; it sits in the page order for keyboard users. */
if(!has()&&navigator.globalPrivacyControl!==true&&box)box.hidden=false;
/* Rule 50 names. Old names go out too only when the site turns legacy events on. */
var ALIAS={team_call:['call_click','team_card'],team_email:['email_click','team_card']};
function push(name,params){if(c.tag==='gtm'){var o={event:name};for(var k in params){if(params[k]!==''&&params[k]!=null)o[k]=params[k];}window.dataLayer.push(o);}else{gtag('event',name,params);}}
window.optimaTrack=function(name,params,legacy){params=params||{};if(name)push(name,params);if(legacy&&c.legacy)push(legacy,params);};
function how(h){var m=/^(tel|sms|mailto):/i.exec(h||'');return m?m[1].toLowerCase():'link';}
[].forEach.call(document.querySelectorAll('[data-optima-view]'),function(v){window.optimaTrack(v.getAttribute('data-optima-view'),{link_label:v.getAttribute('data-optima-label')||document.title});});
document.addEventListener('click',function(e){var p=e.target.closest('[data-optima-privacy],a[href="#privacy-choices"]');if(p){e.preventDefault();show(p);return;}
var t=e.target.closest('[data-optima-track],[data-optima-legacy]');if(!t)return;
var name=t.getAttribute('data-optima-track')||'',old=t.getAttribute('data-optima-legacy')||'',loc=t.getAttribute('data-optima-location')||'';
if(ALIAS[name]){old=old||name;loc=loc||ALIAS[name][1];name=ALIAS[name][0];}
var h=t.getAttribute('href')||'',params={link_label:t.getAttribute('data-optima-label')||(t.textContent||'').trim().slice(0,80),method:how(h)};
if(loc)params.location=loc;if(/^https?:/i.test(t.href||''))params.link_url=t.href;
window.optimaTrack(name,params,old);});
/* Gravity Forms: form_submit once per submission, with the form ID only. */
var sent={};function formSent(id){id=String(id||'');if(!/^\d+$/.test(id))return;var now=Date.now();if(sent[id]&&now-sent[id]<5000)return;sent[id]=now;window.optimaTrack('form_submit',{form_id:id,location:'form',method:'gravity_forms'});}
[].forEach.call(document.querySelectorAll('[data-optima-form-submit]'),function(m){if(m.getAttribute('data-optima-fired'))return;m.setAttribute('data-optima-fired','1');formSent(m.getAttribute('data-optima-form-submit'));});
var fc=document.cookie.match(new RegExp('(?:^|; )'+c.form+'=(\\d+)'));if(fc){document.cookie=c.form+'=; Max-Age=0; Path=/; SameSite=Lax';formSent(fc[1]);}
function gf(){var $=window.jQuery;if(!$||gf.on)return;gf.on=1;$(document).on('gform_confirmation_loaded',function(ev,id){var mk=document.querySelector('[data-optima-form-submit="'+String(id).replace(/\D/g,'')+'"]:not([data-optima-fired])');if(mk)mk.setAttribute('data-optima-fired','1');formSent(id);});}
gf();if(!gf.on){document.addEventListener('DOMContentLoaded',gf);window.addEventListener('load',gf);}})();
JS;
	}
}
