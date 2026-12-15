<?php
/**
 * Reviews > Settings: each platform's overall rating and review count, the
 * "leave us a review" links, and an optional disclaimer.
 *
 * Why the totals are typed in here instead of averaged from the reviews on
 * the site: the site shows a hand-picked set. Averaging only those would
 * overstate the rating, which the FTC treats as a misleading review claim.
 * The summary always shows the platform's own numbers. Google sync (0.2.0)
 * will fill the Google row automatically.
 *
 * @package Optima_Reviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Reviews_Settings {

	const OPTION = 'optima_reviews_settings';
	const PAGE   = 'optima-reviews-settings';

	/** When the totals were last saved (a Unix time). Optima Build's Site health reads it to flag stale counts. */
	const STAMP = 'optima_reviews_totals_updated';

	/** @var bool True while code (not the form) writes the option. */
	private static $internal_write = false;

	public static function defaults(): array {
		return array(
			'profiles'           => array(), // slug => { rating, count, url, write_url }.
			'disclaimer'         => '',
			'load_styles'        => true,
			'auto_add_five'      => false, // Publish new 5-star Google reviews without the inbox. Ignored on law sites.
			'purge_on_uninstall' => false,
			// Law sites (release 1): the state rule set ('' = follow Case results, or none)
			// and who approved the testimonial disclaimer, when, for which state and wording.
			'state'                   => '',
			'disclaimer_approver'     => '',
			'disclaimer_approved_on'  => '',
			'disclaimer_approved_for' => '',
			// Release 2: review topic slug => practice slug, for the practice-reviews slot. A topic not listed maps to its own slug.
			'practice_map'            => array(),
		);
	}

	/**
	 * The practice slug a topic's reviews belong to: the one saved under
	 * Display, else the topic's own slug.
	 */
	public static function practice_for_topic( string $topic ): string {
		$map = (array) self::get()['practice_map'];
		$to  = (string) ( $map[ $topic ] ?? '' );
		return '' !== $to ? $to : $topic;
	}

	/** The topics whose reviews belong on a practice page. */
	public static function topics_for_practice( string $practice ): array {
		$practice = trim( $practice, '/' );
		$out      = array();
		foreach ( Optima_Reviews_Topics::all() as $term ) {
			if ( self::practice_for_topic( $term->slug ) === $practice ) {
				$out[] = $term->slug;
			}
		}
		return $out;
	}

	/** A practice slug as typed: lowercase words and dashes, with an optional sub-practice after a slash. */
	public static function clean_practice( string $value ): string {
		$value = strtolower( trim( sanitize_text_field( $value ), " /\t\n\r" ) );
		return preg_match( '#^[a-z0-9]+(?:-[a-z0-9]+)*(?:/[a-z0-9]+(?:-[a-z0-9]+)*)*$#', $value ) ? $value : '';
	}

	public static function get(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One platform's profile: { rating: float, count: int, url, write_url }.
	 */
	public static function profile( string $slug ): array {
		$settings = self::get();
		$profile  = $settings['profiles'][ $slug ] ?? array();
		return array(
			'rating'    => (float) ( $profile['rating'] ?? 0 ),
			'count'     => (int) ( $profile['count'] ?? 0 ),
			'url'       => (string) ( $profile['url'] ?? '' ),
			'write_url' => (string) ( $profile['write_url'] ?? '' ),
		);
	}

	public static function register(): void {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	public static function menu(): void {
		add_submenu_page(
			Optima_Reviews_Menu::parent(),
			'' !== Optima_Reviews_Menu::build() ? __( 'Reviews settings', 'optima-reviews' ) : __( 'Settings', 'optima-reviews' ),
			'' !== Optima_Reviews_Menu::build() ? __( 'Reviews settings', 'optima-reviews' ) : __( 'Settings', 'optima-reviews' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'page' )
		);
	}

	/**
	 * Replace one platform's totals from code (the Google sync or the daily
	 * Google check), without going through the form's rules. The row is stamped
	 * as checked now.
	 */
	public static function set_profile( string $slug, array $profile ): void {
		$settings                      = self::get();
		$settings['profiles'][ $slug ] = array_merge( self::profile( $slug ), $profile, array( 'checked' => time() ) );
		self::$internal_write          = true;
		update_option( self::OPTION, $settings );
		self::$internal_write = false;
		update_option( self::STAMP, time(), false );
		Optima_Reviews_Query::flush();
	}

	/**
	 * Write several platforms' totals that someone checked on a given day (the
	 * theme's optima-setup.json, through Optima Build). Each row keeps its review
	 * link and remembers its own check time, and the saved stamp moves to that
	 * day, never to now, so the freshness warning still measures the real check.
	 *
	 * @param array<string,array> $rows    slug => { rating, count, url }.
	 * @param int                 $checked When the totals were checked (a Unix time).
	 */
	public static function set_totals( array $rows, int $checked ): void {
		if ( ! $rows ) {
			return;
		}
		$settings = self::get();
		foreach ( $rows as $slug => $row ) {
			$current                       = is_array( $settings['profiles'][ $slug ] ?? null ) ? $settings['profiles'][ $slug ] : array();
			$merged                        = array_merge( self::profile( $slug ), $current, $row );
			$merged['checked']             = $checked;
			$settings['profiles'][ $slug ] = $merged;
		}
		self::$internal_write = true;
		update_option( self::OPTION, $settings );
		self::$internal_write = false;
		if ( $checked > (int) get_option( self::STAMP, 0 ) ) {
			update_option( self::STAMP, $checked, false );
		}
		Optima_Reviews_Query::flush();
	}

	/**
	 * When one platform's totals were last checked. Every write stamps its own
	 * rows (the form, a sync, the daily Google check, the theme), so a fresh
	 * Google number does not make an old Yelp number look fresh. Rows saved
	 * before per-platform stamps fall back to the last save of the whole form.
	 */
	public static function checked_at( string $slug ): int {
		$row = self::get()['profiles'][ $slug ] ?? array();
		if ( is_array( $row ) && ! empty( $row['checked'] ) ) {
			return (int) $row['checked'];
		}
		return (int) get_option( self::STAMP, 0 );
	}

	public static function sanitize( $input ): array {
		if ( self::$internal_write && is_array( $input ) ) {
			return $input;
		}
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();

		foreach ( Optima_Reviews_Sources::all() as $slug => $info ) {
			// While Google syncs, its row is Google's numbers, not the form's.
			if ( 'google' === $slug && Optima_Reviews_Google::is_ready() ) {
				$current = self::get()['profiles']['google'] ?? null;
				if ( $current ) {
					$out['profiles']['google'] = $current;
				}
				continue;
			}
			$row = $input['profiles'][ $slug ] ?? array();
			if ( ! is_array( $row ) ) {
				continue;
			}
			$rating = round( (float) ( $row['rating'] ?? 0 ), 1 );
			$clean  = array(
				'rating'    => ( $rating >= 1 && $rating <= 5 ) ? $rating : 0,
				'count'     => max( 0, (int) ( $row['count'] ?? 0 ) ),
				'url'       => esc_url_raw( trim( (string) ( $row['url'] ?? '' ) ), array( 'https', 'http' ) ),
				'write_url' => esc_url_raw( trim( (string) ( $row['write_url'] ?? '' ) ), array( 'https', 'http' ) ),
				'checked'   => time(), // Saving the form is a check of every row (see checked_at()).
			);
			if ( $clean['rating'] || $clean['count'] || $clean['url'] || $clean['write_url'] ) {
				$out['profiles'][ $slug ] = $clean;
			}
		}

		$prev                      = self::get();
		$out['disclaimer']         = sanitize_textarea_field( (string) ( $input['disclaimer'] ?? '' ) );
		$out['load_styles']        = ! empty( $input['load_styles'] );
		$out['purge_on_uninstall'] = ! empty( $input['purge_on_uninstall'] );

		$state        = sanitize_key( (string) ( $input['state'] ?? '' ) );
		$out['state'] = isset( Optima_Reviews_Law::states()[ $state ] ) ? $state : '';

		// Law sites hide the auto-publish box and ignore it; keep what was saved.
		Optima_Reviews_Law::reset();
		$law                  = '' !== $out['state'] || Optima_Reviews_Law::is_law();
		$out['auto_add_five'] = $law ? ! empty( $prev['auto_add_five'] ) : ! empty( $input['auto_add_five'] );

		// A named person saving this exact state and wording approves it.
		$approver = sanitize_text_field( (string) ( $input['disclaimer_approver'] ?? '' ) );
		$results  = get_option( 'optima_results', array() );
		$theirs   = is_array( $results ) ? (string) ( $results['state'] ?? '' ) : '';
		$state_on = '' !== $out['state'] ? $out['state'] : ( isset( Optima_Reviews_Law::states()[ $theirs ] ) ? $theirs : '' );
		$wording  = '' !== trim( $out['disclaimer'] ) ? trim( $out['disclaimer'] ) : ( $law ? Optima_Reviews_Law::placeholder() : '' );
		$hash     = ( '' !== $approver && '' !== $wording ) ? Optima_Reviews_Law::approval_hash( $state_on, $wording ) : '';
		$out['disclaimer_approver']     = $approver;
		$out['disclaimer_approved_for'] = $hash;
		$out['disclaimer_approved_on']  = '' === $hash ? '' : ( ( $hash === $prev['disclaimer_approved_for'] && $approver === $prev['disclaimer_approver'] && '' !== $prev['disclaimer_approved_on'] ) ? $prev['disclaimer_approved_on'] : current_time( 'Y-m-d' ) );
		Optima_Reviews_Law::reset();

		// Topics and practice pages: only a slug that differs from the topic's own is kept.
		$out['practice_map'] = array();
		foreach ( (array) ( $input['practice_map'] ?? array() ) as $topic => $practice ) {
			$topic    = sanitize_title( (string) $topic );
			$practice = self::clean_practice( (string) $practice );
			if ( '' !== $topic && '' !== $practice && $practice !== $topic ) {
				$out['practice_map'][ $topic ] = $practice;
			}
		}

		// Saving the form means someone looked at the totals, so note when.
		update_option( self::STAMP, time(), false );
		Optima_Reviews_Query::flush();
		return $out;
	}

	/** The reviews themselves, first on the one Reviews tab: counts, the newest five, and the way to all of them. */
	private static function list_box(): void {
		$type   = Optima_Reviews_Post_Type::TYPE;
		$counts = wp_count_posts( $type );
		$live   = (int) ( $counts->publish ?? 0 );
		$wait   = Optima_Reviews_Inbox::counts()['all'];
		$latest = get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => 5 ) );
		echo '<section class="sh-box" id="reviews-list"><h2>' . esc_html__( 'Reviews', 'optima-reviews' ) . '</h2>';
		/* translators: 1: reviews on the site, 2: waiting in New reviews */
		echo '<p>' . esc_html( sprintf( __( '%1$d on the site. %2$d waiting in New reviews.', 'optima-reviews' ), $live, $wait ) ) . '</p>';
		$auto = Optima_Reviews_Law::auto_added_count();
		if ( $auto ) {
			/* translators: %d: number of reviews */
			echo '<p class="sh-check is-warn" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap"><span class="sh-dot" aria-hidden="true"></span>' . esc_html( sprintf( _n( '%d review was added automatically, without a person approving it. On a law site it stays hidden until someone opens it and presses Update.', '%d reviews were added automatically, without a person approving them. On a law site they stay hidden until someone opens each one and presses Update.', $auto, 'optima-reviews' ), $auto ) ) . '</p>';
		}
		if ( $latest ) {
			echo '<ul class="sh-waiting">';
			foreach ( $latest as $post ) {
				$src = (string) get_post_meta( $post->ID, '_optima_review_source', true );
				echo '<li><a href="' . esc_url( (string) get_edit_post_link( $post->ID ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a><span class="sh-note">' . esc_html( Optima_Reviews_Sources::label( $src ) ) . '</span></li>';
			}
			echo '</ul>';
		}
		echo '<p class="sh-actions" style="margin-top:12px"><a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=' . $type ) ) . '">' . esc_html__( 'All reviews', 'optima-reviews' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( admin_url( 'post-new.php?post_type=' . $type ) ) . '">' . esc_html__( 'Add a review', 'optima-reviews' ) . '</a> ';
		echo '<a class="button' . ( $wait ? ' button-primary' : '' ) . '" href="' . esc_url( Optima_Reviews_Inbox::url() ) . '">' . esc_html__( 'New reviews', 'optima-reviews' ) . '</a></p></section>';
	}

	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::get();
		$name     = self::OPTION;
		$law      = Optima_Reviews_Law::is_law();
		?>
		<?php Optima_Admin_UI::open( '' !== Optima_Reviews_Menu::build() ? __( 'Reviews settings', 'optima-reviews' ) : __( 'Reviews', 'optima-reviews' ), __( 'The reviews on the site, the business\'s profile on each platform, asking clients for reviews, and how reviews look.', 'optima-reviews' ) ); ?>
			<p class="sh-note"><?php esc_html_e( 'On this screen:', 'optima-reviews' ); ?> <a href="#reviews-list"><?php esc_html_e( 'Reviews', 'optima-reviews' ); ?></a> · <a href="#reviews-platforms"><?php esc_html_e( 'Platforms', 'optima-reviews' ); ?></a> · <a href="#reviews-ask"><?php esc_html_e( 'Ask for reviews', 'optima-reviews' ); ?></a> · <a href="#reviews-display"><?php esc_html_e( 'Display', 'optima-reviews' ); ?></a></p>

			<?php self::list_box(); ?>

			<?php do_action( 'optima_reviews_settings_top' ); ?>

			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>

				<section class="sh-box" id="reviews-platforms">
				<h2><?php esc_html_e( 'Platforms', 'optima-reviews' ); ?></h2>
				<p class="description" style="max-width:720px;">
					<?php esc_html_e( 'Copy the overall rating and total review count exactly as each platform shows them. The rating summary on the site uses these numbers, so visitors see your real totals, not just the reviews you picked. Leave a row empty to skip that platform.', 'optima-reviews' ); ?>
				</p>

				<div class="sh-scroll"><table class="widefat striped" style="margin-top:12px;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Platform', 'optima-reviews' ); ?></th>
							<th><?php esc_html_e( 'Overall rating', 'optima-reviews' ); ?></th>
							<th><?php esc_html_e( 'Total reviews', 'optima-reviews' ); ?></th>
							<th><?php esc_html_e( 'Profile link (read all reviews)', 'optima-reviews' ); ?></th>
							<th><?php esc_html_e( 'Leave a review link', 'optima-reviews' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						$listed = Optima_Reviews_Sources::for_site();
						foreach ( Optima_Reviews_Sources::all() as $slug => $info ) :
							if ( 'direct' === $slug || ! in_array( $slug, $listed, true ) ) {
								continue; // Direct testimonials have no platform profile; other kinds of business use other platforms.
							}
							$p      = self::profile( $slug );
							$base   = $name . '[profiles][' . $slug . ']';
							$synced = 'google' === $slug && Optima_Reviews_Google::is_ready();
							$lock   = $synced ? ' readonly' : '';
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( $info['label'] ); ?></strong>
									<?php if ( $synced ) : ?>
										<br /><span class="description"><?php esc_html_e( 'Synced', 'optima-reviews' ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( $info['stars'] ) : ?>
										<input type="number" step="0.1" min="1" max="5" style="width:80px;" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: platform */ __( '%s overall rating', 'optima-reviews' ), $info['label'] ) ); ?>"<?php echo $lock; // phpcs:ignore WordPress.Security.EscapeOutput ?> name="<?php echo esc_attr( $base . '[rating]' ); ?>" value="<?php echo $p['rating'] ? esc_attr( (string) $p['rating'] ) : ''; ?>" />
									<?php else : ?>
										<span class="description"><?php esc_html_e( 'No stars', 'optima-reviews' ); ?></span>
									<?php endif; ?>
								</td>
								<td><input type="number" min="0" step="1" style="width:90px;" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: platform */ __( '%s total reviews', 'optima-reviews' ), $info['label'] ) ); ?>"<?php echo $lock; // phpcs:ignore WordPress.Security.EscapeOutput ?> name="<?php echo esc_attr( $base . '[count]' ); ?>" value="<?php echo $p['count'] ? esc_attr( (string) $p['count'] ) : ''; ?>" /></td>
								<td><input type="url" class="regular-text" placeholder="https://" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: platform */ __( '%s profile link', 'optima-reviews' ), $info['label'] ) ); ?>"<?php echo $lock; // phpcs:ignore WordPress.Security.EscapeOutput ?> name="<?php echo esc_attr( $base . '[url]' ); ?>" value="<?php echo esc_attr( $p['url'] ); ?>" /></td>
								<td><input type="url" class="regular-text" placeholder="https://" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: platform */ __( '%s leave a review link', 'optima-reviews' ), $info['label'] ) ); ?>"<?php echo $lock; // phpcs:ignore WordPress.Security.EscapeOutput ?> name="<?php echo esc_attr( $base . '[write_url]' ); ?>" value="<?php echo esc_attr( $p['write_url'] ); ?>" /></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table></div>
				<p class="description">
					<?php esc_html_e( 'Google\'s "leave a review" link is in your Business Profile under "Ask for reviews." It takes clients straight to the review box.', 'optima-reviews' ); ?>
				</p>
				</section>

				<section class="sh-box" id="reviews-ask">
					<h2><?php esc_html_e( 'Ask for reviews', 'optima-reviews' ); ?></h2>
					<p><?php esc_html_e( 'One review link, ready-made messages and printed cards with a QR code, so every client is asked the same way.', 'optima-reviews' ); ?></p>
					<p><a class="button" href="<?php echo esc_url( Optima_Reviews_Menu::url( Optima_Reviews_Requests::PAGE ) ); ?>"><?php esc_html_e( 'Open Ask for reviews', 'optima-reviews' ); ?></a></p>
				</section>

				<section class="sh-box" id="reviews-display">
				<h2><?php esc_html_e( 'Display', 'optima-reviews' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="optima-reviews-state"><?php esc_html_e( 'Law firm rule set', 'optima-reviews' ); ?></label></th>
						<td>
							<select id="optima-reviews-state" name="<?php echo esc_attr( $name . '[state]' ); ?>">
								<option value="" <?php selected( $settings['state'], '' ); ?>><?php esc_html_e( 'Same as Case results, or not a law firm', 'optima-reviews' ); ?></option>
								<?php foreach ( Optima_Reviews_Law::states() as $code => $label ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $settings['state'], $code ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description">
								<?php
								if ( $law ) {
									$state_label = Optima_Reviews_Law::states()[ Optima_Reviews_Law::state() ] ?? '';
									echo esc_html(
										'' !== $state_label
											/* translators: %s: state */
											? sprintf( __( 'This is a law site (%s). Every review needs a person\'s approval, no star filter hides lower ratings, and the testimonial disclaimer prints before the reviews.', 'optima-reviews' ), $state_label )
											: __( 'This is a law site. Every review needs a person\'s approval, no star filter hides lower ratings, and the testimonial disclaimer prints before the reviews. Pick the state for its rules.', 'optima-reviews' )
									);
									if ( Optima_Reviews_Law::is_nc() ) {
										echo ' ' . esc_html__( 'North Carolina: a review that mentions a dollar amount or a settlement, verdict or award figure cannot be approved, and the disclaimer also prints before and after any quote about an outcome.', 'optima-reviews' );
									}
								} else {
									esc_html_e( 'Law firms only. Picking a state turns on the law-site rules for reviews.', 'optima-reviews' );
								}
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="optima-reviews-disclaimer"><?php echo esc_html( $law ? __( 'Testimonial disclaimer (required)', 'optima-reviews' ) : __( 'Disclaimer (optional)', 'optima-reviews' ) ); ?></label></th>
						<td>
							<?php if ( $law && ! Optima_Reviews_Law::disclaimer_approved() ) : ?>
								<p class="sh-check is-warn" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap"><span class="sh-dot" aria-hidden="true"></span><strong><?php esc_html_e( 'Not approved', 'optima-reviews' ); ?></strong> <?php esc_html_e( 'Until counsel\'s wording is saved with an approver\'s name, the site prints the placeholder marked [VERIFY: counsel].', 'optima-reviews' ); ?></p>
							<?php endif; ?>
							<textarea id="optima-reviews-disclaimer" class="large-text" rows="3" name="<?php echo esc_attr( $name . '[disclaimer]' ); ?>"<?php echo $law ? ' placeholder="' . esc_attr( Optima_Reviews_Law::placeholder() ) . '"' : ''; ?>><?php echo esc_textarea( $settings['disclaimer'] ); ?></textarea>
							<p class="description"><?php echo esc_html( $law ? __( 'Printed before every reviews section. Use the wording the firm\'s counsel gives you; left empty, the placeholder in gray prints instead.', 'optima-reviews' ) : __( 'Shown under every reviews section. Law firms: your state bar may require one with testimonials. Check your state\'s rules.', 'optima-reviews' ) ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="optima-reviews-disclaimer-approver"><?php esc_html_e( 'Wording approved by', 'optima-reviews' ); ?></label></th>
						<td>
							<input type="text" id="optima-reviews-disclaimer-approver" class="regular-text" autocomplete="name" name="<?php echo esc_attr( $name . '[disclaimer_approver]' ); ?>" value="<?php echo esc_attr( $settings['disclaimer_approver'] ); ?>" />
							<p class="description">
								<?php
								if ( Optima_Reviews_Law::disclaimer_approved() ) {
									/* translators: 1: approver name, 2: date */
									echo esc_html( sprintf( __( 'Approved by %1$s on %2$s for this state and wording. Changing either one needs a new save with the approver\'s name.', 'optima-reviews' ), $settings['disclaimer_approver'], $settings['disclaimer_approved_on'] ) );
								} else {
									esc_html_e( 'The person at the firm who approved this exact wording. Wording still marked [VERIFY: counsel] never counts as approved.', 'optima-reviews' );
								}
								?>
							</p>
						</td>
					</tr>
					<?php if ( $law ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'New 5-star reviews', 'optima-reviews' ); ?></th>
						<td><p class="description"><?php esc_html_e( 'On a law site every new review waits in New reviews for a person to approve it, whatever its stars.', 'optima-reviews' ); ?></p></td>
					</tr>
					<?php else : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'New 5-star reviews', 'optima-reviews' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name . '[auto_add_five]' ); ?>" value="1" <?php checked( ! empty( $settings['auto_add_five'] ) ); ?> /> <?php esc_html_e( 'Add new 5-star Google reviews to the site automatically, on the pages they match. Everything else still waits in New reviews.', 'optima-reviews' ); ?></label>
							<p class="description"><?php esc_html_e( 'Never used on a law site: there a person approves each review.', 'optima-reviews' ); ?></p>
						</td>
					</tr>
					<?php endif; ?>
					<?php $optima_topics = Optima_Reviews_Topics::all(); ?>
					<?php if ( $optima_topics ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Topics and practice pages', 'optima-reviews' ); ?></th>
						<td>
							<p class="description"><?php esc_html_e( 'Which practice page each topic\'s reviews show on, by the practice page\'s address (for example truck-accidents). Left blank, a topic shows on the practice page with its own address. Each review there links to that practice page.', 'optima-reviews' ); ?></p>
							<div class="sh-scroll"><table class="widefat striped" style="margin-top:8px">
								<thead><tr><th scope="col"><?php esc_html_e( 'Topic', 'optima-reviews' ); ?></th><th scope="col"><?php esc_html_e( 'Practice page address', 'optima-reviews' ); ?></th></tr></thead>
								<tbody>
								<?php foreach ( $optima_topics as $optima_term ) : ?>
									<tr>
										<td><label for="optima-reviews-map-<?php echo esc_attr( $optima_term->slug ); ?>"><?php echo esc_html( $optima_term->name ); ?></label></td>
										<td><input type="text" class="regular-text code" id="optima-reviews-map-<?php echo esc_attr( $optima_term->slug ); ?>" name="<?php echo esc_attr( $name . '[practice_map][' . $optima_term->slug . ']' ); ?>" value="<?php echo esc_attr( (string) ( $settings['practice_map'][ $optima_term->slug ] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $optima_term->slug ); ?>" /></td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table></div>
						</td>
					</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Built-in design', 'optima-reviews' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name . '[load_styles]' ); ?>" value="1" <?php checked( $settings['load_styles'] ); ?> /> <?php esc_html_e( 'Load the Optima Reviews stylesheet. Turn off only if your theme styles the reviews itself.', 'optima-reviews' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'On delete', 'optima-reviews' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name . '[purge_on_uninstall]' ); ?>" value="1" <?php checked( $settings['purge_on_uninstall'] ); ?> /> <?php esc_html_e( 'Remove all reviews and settings when the plugin is deleted. Leave off unless you mean it.', 'optima-reviews' ); ?></label>
						</td>
					</tr>
				</table>
				</section>

				<?php submit_button( __( 'Save', 'optima-reviews' ) ); ?>
			</form>

			<?php Optima_Admin_UI::dev_open(); ?>
			<h2><?php esc_html_e( 'Putting reviews on a page', 'optima-reviews' ); ?></h2>
			<p><?php esc_html_e( 'In the block editor, add the "Optima Reviews" block. Anywhere else, use a shortcode:', 'optima-reviews' ); ?></p>
			<ul style="list-style:disc;padding-left:20px;">
				<li><code>[optima_reviews]</code> <?php esc_html_e( 'shows the rating summary and every published review.', 'optima-reviews' ); ?></li>
				<li><code>[optima_reviews featured="1" count="3"]</code> <?php esc_html_e( 'shows three featured reviews, good for the home page.', 'optima-reviews' ); ?></li>
				<li><code>[optima_reviews source="google" layout="row"]</code> <?php esc_html_e( 'shows only Google reviews in a sideways-scrolling row.', 'optima-reviews' ); ?></li>
				<li><code>[optima_reviews summary="0"]</code> <?php esc_html_e( 'hides the rating summary.', 'optima-reviews' ); ?></li>
				<li><code>[optima_reviews topic="law-firms" count="3"]</code> <?php esc_html_e( 'shows reviews tagged with one topic, or featured reviews until that topic has some.', 'optima-reviews' ); ?></li>
				<li><code>[optima_reviews layout="quote" count="1"]</code> <?php esc_html_e( 'shows one large quote at a time.', 'optima-reviews' ); ?></li>
				<li><code>optima_slot( 'practice-reviews', array( 'practice' =&gt; 'truck-accidents' ) )</code> <?php esc_html_e( 'in a theme template: the reviews whose topic maps to that practice page (Display, Topics and practice pages), each with a link to the practice page. Variants grid, list and quote.', 'optima-reviews' ); ?></li>
				<li><code>[optima_review_summary]</code> <?php esc_html_e( 'shows only the rating summary.', 'optima-reviews' ); ?></li>
			</ul>
			<p><?php esc_html_e( 'Theme developers: call optima_reviews_slot() in a template to show the reviews for that page automatically. See the plugin README.', 'optima-reviews' ); ?></p>
			<?php do_action( 'optima_reviews_settings_dev' ); ?>
			<?php Optima_Admin_UI::dev_close(); ?>
		<?php Optima_Admin_UI::close(); ?>
		<?php
	}
}
