<?php
/**
 * Email. Three rules:
 *
 * 1. Nothing reaches a firm until that firm is turned on. Before that, and
 *    always for the sample firm, every email goes to Optima's own address,
 *    marked as not sent to the firm.
 * 2. A person gets one email a day at most: what is waiting for them, when
 *    something new is waiting or a look-by date is tomorrow.
 * 3. The email never approves anything. It has one button, and that button
 *    only opens the page. Some email programs open every link to check it,
 *    and that must never count as a yes.
 *
 * @package Optima_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Social_Mail {

	public static function boot(): void {}

	/** The posts waiting for one person, soonest look-by date first. */
	public static function waiting( array $firm, array $person ): array {
		$out = array();
		foreach ( Optima_Social_Store::posts( $firm['id'] ) as $post ) {
			if ( 'waiting' === Optima_Social_Flow::seen_as( $post, $person['step'] ) ) {
				$out[] = $post;
			}
		}
		usort( $out, static fn( $a, $b ) => $a['due'] <=> $b['due'] );
		return $out;
	}

	/** The hourly pass: send today's email to each person it is due to. */
	public static function run(): void {
		if ( (int) wp_date( 'G' ) < (int) Optima_Social::get( 'mail_hour' ) ) {
			return;
		}
		$today    = Optima_Social::today();
		$tomorrow = wp_date( 'Y-m-d', time() + DAY_IN_SECONDS );
		foreach ( Optima_Social_Store::firms() as $firm ) {
			if ( $firm['sample'] ) {
				continue;
			}
			foreach ( Optima_Social_Store::people( $firm['id'] ) as $person ) {
				if ( $person['off'] || $today === $person['mailed'] ) {
					continue;
				}
				$waiting = self::waiting( $firm, $person );
				if ( ! $waiting ) {
					continue;
				}
				$told   = array_filter( explode( ',', $person['told'] ) );
				$new    = false;
				$remind = false;
				$keys   = array();
				foreach ( $waiting as $post ) {
					$key    = $post['id'] . ':' . $post['version'] . ':' . $post['step'];
					$keys[] = $key;
					$new    = $new || ! in_array( $key, $told, true );
					$remind = $remind || $tomorrow === Optima_Social::ymd( $post['due'] );
				}
				if ( ! $new && ! $remind ) {
					continue;
				}
				list( $subject, $html ) = self::daily( $firm, $person, $waiting, ! $new );
				if ( self::deliver( $firm, $person, $subject, $html ) ) {
					Optima_Social_Store::person_set( $person['id'], array( 'mailed' => $today, 'told' => implode( ',', $keys ) ) );
				}
			}
		}
	}

	/**
	 * Today's email for one person.
	 *
	 * @return array array( subject, html ).
	 */
	public static function daily( array $firm, array $person, array $waiting, bool $reminder = false ): array {
		$n   = count( $waiting );
		$due = $waiting ? Optima_Social::ymd( min( array_column( $waiting, 'due' ) ) ) : '';
		if ( $reminder ) {
			$subject = 1 === $n ? __( 'Reminder: 1 post is still waiting for you', 'optima-social' ) : sprintf( /* translators: %d: number of posts */ __( 'Reminder: %d posts are still waiting for you', 'optima-social' ), $n );
			$line    = 1 === $n
				? sprintf( /* translators: %s: firm name */ __( 'One social media post for %s is still waiting for you. It can’t go out until you say yes.', 'optima-social' ), $firm['name'] )
				: sprintf( /* translators: 1: number of posts, 2: firm name */ __( '%1$d social media posts for %2$s are still waiting for you. They can’t go out until you say yes.', 'optima-social' ), $n, $firm['name'] );
		} else {
			$subject = 1 === $n ? __( '1 post is ready for you to look at', 'optima-social' ) : sprintf( /* translators: %d: number of posts */ __( '%d posts are ready for you to look at', 'optima-social' ), $n );
			$line    = 1 === $n
				? sprintf( /* translators: %s: firm name */ __( 'We have 1 new social media post ready for %s. It can’t go out until you say yes.', 'optima-social' ), $firm['name'] )
				: sprintf( /* translators: 1: number of posts, 2: firm name */ __( 'We have %1$d new social media posts ready for %2$s. They can’t go out until you say yes.', 'optima-social' ), $n, $firm['name'] );
		}
		$body  = '<p>' . esc_html( sprintf( /* translators: %s: first name */ __( 'Hello %s,', 'optima-social' ), (string) strtok( $person['name'], ' ' ) ) ) . '</p>';
		$body .= '<p>' . esc_html( $line ) . '</p>';
		if ( '' !== $due ) {
			$body .= '<p><strong>' . esc_html( sprintf( /* translators: %s: a day, like Friday, December 4 */ __( 'Please look by %s.', 'optima-social' ), Optima_Social::day( $due ) ) ) . '</strong></p>';
		}
		$body .= self::button( Optima_Social_Access::url( $person ) . '#review', 1 === $n ? __( 'Look at the post', 'optima-social' ) : __( 'Look at the posts', 'optima-social' ) );
		$body .= '<p style="font-size:14px;color:#5d6779">' . esc_html__( 'You don’t need a password. If the button doesn’t work, reply to this email and we’ll help.', 'optima-social' ) . '</p>';
		return array( $subject, self::wrap( $body ) );
	}

	/** The code for a new device. Only ever sent to the person, and only once their firm is on. */
	public static function code( array $firm, array $person, string $code ): bool {
		$body  = '<p>' . esc_html( sprintf( /* translators: %s: first name */ __( 'Hello %s,', 'optima-social' ), (string) strtok( $person['name'], ' ' ) ) ) . '</p>';
		$body .= '<p>' . esc_html__( 'Here is your code for the social posts page:', 'optima-social' ) . '</p>';
		$body .= '<p style="font-size:30px;letter-spacing:6px;font-weight:700;margin:8px 0 16px">' . esc_html( $code ) . '</p>';
		$body .= '<p>' . esc_html__( 'Type it on the page. It works for 15 minutes. If you did not ask for a code, you can ignore this email.', 'optima-social' ) . '</p>';
		return self::deliver( $firm, $person, __( 'Your code for the social posts page', 'optima-social' ), self::wrap( $body ) );
	}

	/**
	 * Send an email for a person: to them when their firm is on, to Optima otherwise.
	 */
	public static function deliver( array $firm, array $person, string $subject, string $html ): bool {
		$real = $firm['on'] && ! $firm['sample'] && is_email( $person['email'] );
		$to   = $real ? $person['email'] : Optima_Social::notice();
		if ( ! $real ) {
			$subject = __( '[Not sent to the firm]', 'optima-social' ) . ' ' . $subject;
		}
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$reply   = Optima_Social::notice();
		if ( is_email( $reply ) ) {
			$headers[] = 'Reply-To: ' . $reply;
		}
		return (bool) wp_mail( $to, $subject, $html, $headers );
	}

	/* ---- Markup ------------------------------------------------------- */

	private static function color( string $key, string $fallback ): string {
		$tokens = class_exists( 'Optima_Hub_Design' ) ? (array) ( Optima_Hub_Design::tokens()['color'] ?? array() ) : array();
		$color  = sanitize_hex_color( (string) ( $tokens[ $key ] ?? '' ) );
		return $color ? $color : $fallback;
	}

	private static function button( string $url, string $label ): string {
		return '<p style="margin:24px 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:' . esc_attr( self::color( 'accent', '#1272C4' ) ) . ';color:' . esc_attr( self::color( 'accent-ink', '#FFFFFF' ) ) . ';font-weight:700;font-size:18px;text-decoration:none;padding:16px 28px;border-radius:12px">' . esc_html( $label ) . '</a></p>';
	}

	/**
	 * The official Optima logo at the top of every email (a PNG: most mail
	 * apps do not show SVG). '' on a white-label site.
	 */
	private static function logo(): string {
		if ( class_exists( 'Optima_Admin_UI' ) && ! Optima_Admin_UI::branded() ) {
			return '';
		}
		$url = (string) apply_filters( 'optima_social_mail_logo', OPTIMA_SOCIAL_URL . 'assets/logo-fullcolor-lightbg@2x.png' );
		return '' === $url ? '' : '<p style="margin:0 0 20px"><img src="' . esc_url( $url ) . '" alt="Optima Digital" width="127" height="48" style="display:block;border:0;width:127px;height:48px"></p>';
	}

	private static function wrap( string $body ): string {
		$ink = self::color( 'ink', '#12163A' );
		return '<div style="background:' . esc_attr( self::color( 'canvas', '#F4F7FB' ) ) . ';padding:24px 12px"><div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid ' . esc_attr( self::color( 'line', '#DDE4EE' ) ) . ';border-radius:16px;padding:28px;font-family:Arial,Helvetica,sans-serif;font-size:18px;line-height:1.6;color:' . esc_attr( $ink ) . '">' . self::logo() . $body . '</div></div>';
	}
}
