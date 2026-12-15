<?php
/**
 * Optima Build -> Hours: weekly hours, the confirmation switch, holiday
 * closures, the notice bar, and the reminder to update Google.
 *
 * Every change posts to admin-post.php with its own nonce and a
 * manage_options check, then returns to the screen.
 *
 * @package Optima_Hours
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Hours_Admin {

	const SLUG = 'optima-hours';

	/** Days before a closure that the Google reminder appears. */
	const REMIND_DAYS = 7;

	public static function boot(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'reminders' ) );
		add_action( 'admin_post_optima_hours_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_optima_hours_old_seen', array( __CLASS__, 'old_seen' ) );
		add_action( 'admin_post_optima_hours_add', array( __CLASS__, 'add' ) );
		add_action( 'admin_post_optima_hours_delete', array( __CLASS__, 'delete' ) );
		add_action( 'admin_post_optima_hours_dismiss', array( __CLASS__, 'dismiss' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( OPTIMA_HOURS_FILE ), array( __CLASS__, 'action_link' ) );
	}

	/** Nest under the site's Build section; fall back to Settings. */
	public static function parent(): string {
		global $admin_page_hooks;
		foreach ( array( 'optima-build', 'recon-build', 'site-build', 'optima' ) as $slug ) {
			if ( isset( $admin_page_hooks[ $slug ] ) ) {
				return $slug;
			}
		}
		return 'options-general.php';
	}

	public static function url( array $args = array() ): string {
		$base = 'options-general.php' === self::parent() ? admin_url( 'options-general.php?page=' . self::SLUG ) : admin_url( 'admin.php?page=' . self::SLUG );
		return $args ? add_query_arg( $args, $base ) : $base;
	}

	public static function menu(): void {
		add_submenu_page( self::parent(), __( 'Hours', 'optima-hours' ), __( 'Hours', 'optima-hours' ), 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function assets( string $hook ): void {
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		Optima_Admin_UI::enqueue( OPTIMA_HOURS_URL . 'assets/optima-admin.css' );
		wp_enqueue_style( 'optima-hours-admin', OPTIMA_HOURS_URL . 'assets/hours-admin.css', array( 'optima-admin-kit' ), OPTIMA_HOURS_VERSION );
		wp_enqueue_script( 'optima-hours-admin', OPTIMA_HOURS_URL . 'assets/hours-admin.js', array(), OPTIMA_HOURS_VERSION, true );
	}

	public static function action_link( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'optima-hours' ) . '</a>' );
		return $links;
	}

	/* ---- Saving ------------------------------------------------------- */

	private static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change the hours.', 'optima-hours' ), 403 );
		}
		check_admin_referer( $action );
	}

	/** Back to the screen the form came from (the menu is not built on admin-post.php). */
	private static function back( string $msg ): void {
		$ref = wp_get_referer();
		$url = ( $ref && false !== strpos( $ref, 'page=' . self::SLUG ) ) ? remove_query_arg( 'optima-hours', $ref ) : self::url();
		wp_safe_redirect( add_query_arg( 'optima-hours', $msg, $url ) );
		exit;
	}

	public static function save(): void {
		self::guard( 'optima_hours_save' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
		$in   = isset( $_POST['optima_hours'] ) ? wp_unslash( (array) $_POST['optima_hours'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is cleaned below.
		$days = array();
		foreach ( array_keys( Optima_Hours::days() ) as $key ) {
			$d      = (array) ( $in['days'][ $key ] ?? array() );
			$ranges = array( array( (string) ( $d['open1'] ?? '' ), (string) ( $d['close1'] ?? '' ) ) );
			if ( ! empty( $d['split'] ) ) {
				$ranges[] = array( (string) ( $d['open2'] ?? '' ), (string) ( $d['close2'] ?? '' ) );
			}
			$days[ $key ] = array(
				'open'   => ! empty( $d['open'] ) ? 1 : 0,
				'ranges' => Optima_Hours::clean_ranges( $ranges ),
			);
		}
		$bar = (string) ( $in['bar'] ?? 'off' );
		// Phones answered: its own seven days, the same fields as the office hours.
		$phone_days = array();
		foreach ( array_keys( Optima_Hours::days() ) as $key ) {
			$d      = (array) ( $in['phones']['days'][ $key ] ?? array() );
			$ranges = array( array( (string) ( $d['open1'] ?? '' ), (string) ( $d['close1'] ?? '' ) ) );
			if ( ! empty( $d['split'] ) ) {
				$ranges[] = array( (string) ( $d['open2'] ?? '' ), (string) ( $d['close2'] ?? '' ) );
			}
			$phone_days[ $key ] = array(
				'open'   => ! empty( $d['open'] ) ? 1 : 0,
				'ranges' => Optima_Hours::clean_ranges( $ranges ),
			);
		}
		$phones = Optima_Hours::clean_phones(
			array(
				'mode' => (string) ( $in['phones']['mode'] ?? 'off' ),
				'days' => $phone_days,
			)
		);
		$zone = Optima_Hours::clean_zone( (string) ( $in['timezone'] ?? '' ) );
		// phpcs:enable
		update_option(
			Optima_Hours::OPTION,
			array(
				'confirmed' => ! empty( $in['confirmed'] ) ? 1 : 0,
				'bar'       => in_array( $bar, array( 'off', 'day', 'week' ), true ) ? $bar : 'off',
				'days'      => $days,
				'timezone'  => $zone,
				'phones'    => $phones,
			)
		);
		$asked = isset( $in['phones']['mode'] ) && 'hours' === $in['phones']['mode'];
		self::back( $asked && 'off' === $phones['mode'] ? 'nophones' : 'saved' );
	}

	public static function add(): void {
		self::guard( 'optima_hours_add' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in guard(); cleaned by clean_closure().
		$in = isset( $_POST['closure'] ) ? wp_unslash( (array) $_POST['closure'] ) : array();
		$c  = Optima_Hours::clean_closure(
			array(
				'id'     => strtolower( wp_generate_password( 10, false ) ),
				'name'   => (string) ( $in['name'] ?? '' ),
				'start'  => (string) ( $in['start'] ?? '' ),
				'end'    => (string) ( $in['end'] ?? '' ),
				'type'   => (string) ( $in['type'] ?? 'closed' ),
				'ranges' => array( array( (string) ( $in['open'] ?? '' ), (string) ( $in['close'] ?? '' ) ) ),
				'note'   => (string) ( $in['note'] ?? '' ),
			)
		);
		if ( ! $c ) {
			self::back( 'nodate' );
		}
		if ( 'special' === ( $in['type'] ?? '' ) && 'closed' === $c['type'] ) {
			self::back( 'notimes' );
		}
		// Keep the list tidy: drop closures that ended more than a month ago.
		$cutoff = Optima_Hours::now()->modify( '-31 days' )->format( 'Y-m-d' );
		$list   = array_filter(
			Optima_Hours::closures(),
			static function ( $x ) use ( $cutoff ) {
				return $x['end'] >= $cutoff;
			}
		);
		$list[] = $c;
		update_option( Optima_Hours::CLOSURES, array_values( $list ) );
		self::back( 'added' );
	}

	public static function delete(): void {
		self::guard( 'optima_hours_delete' );
		$id   = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$list = array_filter(
			Optima_Hours::closures(),
			static function ( $x ) use ( $id ) {
				return $x['id'] !== $id;
			}
		);
		update_option( Optima_Hours::CLOSURES, array_values( $list ) );
		$dismissed = array_diff( (array) get_option( Optima_Hours::DISMISSED, array() ), array( $id ) );
		update_option( Optima_Hours::DISMISSED, array_values( $dismissed ), false );
		self::back( 'removed' );
	}

	public static function dismiss(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change the hours.', 'optima-hours' ), 403 );
		}
		check_admin_referer( 'optima_hours_dismiss' );
		$id        = isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : '';
		$dismissed = (array) get_option( Optima_Hours::DISMISSED, array() );
		if ( '' !== $id && ! in_array( $id, $dismissed, true ) ) {
			$dismissed[] = $id;
		}
		// Forget ids of closures that no longer exist.
		$ids = wp_list_pluck( Optima_Hours::closures(), 'id' );
		update_option( Optima_Hours::DISMISSED, array_values( array_intersect( $dismissed, $ids ) ), false );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}

	/* ---- Reminder to update Google ----------------------------------- */

	/** Closures starting within REMIND_DAYS that still need the reminder. */
	public static function due_reminders(): array {
		if ( ! Optima_Hours::is_public() ) {
			return array();
		}
		$today     = Optima_Hours::now()->format( 'Y-m-d' );
		$limit     = Optima_Hours::now()->modify( '+' . self::REMIND_DAYS . ' days' )->format( 'Y-m-d' );
		$dismissed = (array) get_option( Optima_Hours::DISMISSED, array() );
		return array_values(
			array_filter(
				Optima_Hours::closures(),
				static function ( $c ) use ( $today, $limit, $dismissed ) {
					return $c['start'] >= $today && $c['start'] <= $limit && ! in_array( $c['id'], $dismissed, true );
				}
			)
		);
	}

	public static function reminders(): void {
		$screen = get_current_screen();
		if ( ! current_user_can( 'manage_options' ) || ! $screen || ( 'dashboard' !== $screen->id && false === strpos( $screen->id, self::SLUG ) ) ) {
			return;
		}
		foreach ( self::due_reminders() as $c ) {
			$name    = '' !== $c['name'] ? $c['name'] : __( 'A closure', 'optima-hours' );
			$what    = 'closed' === $c['type']
				? __( 'closed', 'optima-hours' )
				/* translators: %s: hours, e.g. "10:00 AM to 2:00 PM". */
				: sprintf( __( 'open %s', 'optima-hours' ), Optima_Hours::ranges_label( $c['ranges'] ) );
			$dismiss = wp_nonce_url(
				admin_url( 'admin-post.php?action=optima_hours_dismiss&id=' . rawurlencode( $c['id'] ) ),
				'optima_hours_dismiss'
			);
			?>
			<div class="notice notice-warning">
				<p>
					<strong><?php esc_html_e( 'Reminder to update Google', 'optima-hours' ); ?></strong><br>
					<?php
					printf(
						/* translators: 1: holiday name, 2: date or dates, 3: "closed" or "open 10:00 AM to 2:00 PM". */
						esc_html__( '%1$s is coming up on %2$s. Your site will show you as %3$s. Add the same special hours to your Google Business Profile so Google Search and Maps match.', 'optima-hours' ),
						esc_html( $name ),
						esc_html( Optima_Hours::closure_dates_label( $c ) ),
						esc_html( $what )
					);
					?>
				</p>
				<p>
					<a class="button button-primary" href="https://business.google.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Google Business Profile', 'optima-hours' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'optima-hours' ); ?></span></a>
					<a class="button" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Done, hide this reminder', 'optima-hours' ); ?></a>
				</p>
			</div>
			<?php
		}
	}

	/* ---- Screen ------------------------------------------------------- */

	private static function message(): void {
		$msg   = isset( $_GET['optima-hours'] ) ? sanitize_key( wp_unslash( $_GET['optima-hours'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$texts = array(
			'saved'   => array( 'success', __( 'Hours saved.', 'optima-hours' ) ),
			'added'   => array( 'success', __( 'Closure added.', 'optima-hours' ) ),
			'removed' => array( 'success', __( 'Closure removed.', 'optima-hours' ) ),
			'nodate'  => array( 'error', __( 'Pick the date of the closure, then add it again.', 'optima-hours' ) ),
			'notimes' => array( 'error', __( 'Special hours need an opening and a closing time.', 'optima-hours' ) ),
		);
		$texts['nophones'] = array( 'error', __( 'Phones answered was set to these hours with no day open, so it is not set. Tick at least one day.', 'optima-hours' ) );
		if ( isset( $texts[ $msg ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $texts[ $msg ][0] ), esc_html( $texts[ $msg ][1] ) );
		}
	}

	/** The old hours text from Details has been checked: stop showing it (the text itself stays). */
	public static function old_seen(): void {
		check_admin_referer( 'optima_hours_old_seen' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'optima-hours' ), 403 );
		}
		update_option( 'optima_hours_old_text_seen', time(), false );
		wp_safe_redirect( admin_url( 'admin.php?page=optima-hours' ) );
		exit;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s         = Optima_Hours::settings();
		$confirmed = $s['confirmed'];
		$closures  = Optima_Hours::upcoming_closures();
		$route     = Optima_Hours_Schema::route();

		Optima_Admin_UI::open(
			__( 'Hours', 'optima-hours' ),
			__( 'When you’re open: weekly hours and holiday closures, typed once here. The site shows them, keeps the "Open now" line current, and adds them to the schema Google reads.', 'optima-hours' ),
			__( 'Hours', 'optima-hours' )
		);
		self::message();
		// Hours typed in the old box on Details before release 3: shown once for checking (rule 45).
		$old = (string) ( Optima_Admin_UI::business()['hours'] ?? '' );
		if ( '' !== trim( $old ) && ! get_option( 'optima_hours_old_text_seen' ) ) {
			echo '<section class="sh-box"><h2 class="sh-title">' . esc_html__( 'Hours from the old box on Details', 'optima-hours' ) . '</h2>';
			echo '<p class="sh-note">' . esc_html__( 'Hours are typed only here now. This is what the old box on Details held; check the weekly hours below match it. It is kept, not deleted.', 'optima-hours' ) . '</p>';
			echo '<pre style="white-space:pre-wrap;margin:8px 0 0;font:inherit">' . esc_html( $old ) . '</pre>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:10px"><input type="hidden" name="action" value="optima_hours_old_seen">';
			wp_nonce_field( 'optima_hours_old_seen' );
			echo '<button type="submit" class="button">' . esc_html__( 'Checked, hide this', 'optima-hours' ) . '</button></form></section>';
		}
		?>
		<div class="shh-layout">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="shh-main">
				<input type="hidden" name="action" value="optima_hours_save">
				<?php wp_nonce_field( 'optima_hours_save' ); ?>

				<section class="sh-box shh-confirm <?php echo $confirmed ? 'is-confirmed' : 'is-pending'; ?>">
					<div class="shh-confirm-head">
						<span class="sh-pill <?php echo $confirmed ? 'is-on' : 'is-received'; ?>"><?php echo esc_html( $confirmed ? __( 'Hours confirmed', 'optima-hours' ) : __( 'Hours not confirmed yet', 'optima-hours' ) ); ?></span>
					</div>
					<p class="shh-confirm-text">
						<?php
						echo esc_html(
							$confirmed
								? __( 'The hours show on the site and in schema. Untick the box to take them down while you check something.', 'optima-hours' )
								: __( 'The hours stay off the site and out of schema until the owner confirms them. People who edit the site see a short note where the hours will go.', 'optima-hours' )
						);
						?>
					</p>
					<label class="shh-check-row" for="shh-confirmed">
						<input type="checkbox" id="shh-confirmed" name="optima_hours[confirmed]" value="1" <?php checked( $confirmed ); ?>>
						<span><?php esc_html_e( 'The owner has confirmed these hours. Show them on the site.', 'optima-hours' ); ?></span>
					</label>
				</section>

				<section class="sh-box">
					<div class="shh-box-head">
						<h2 class="sh-title"><?php esc_html_e( 'Weekly hours', 'optima-hours' ); ?></h2>
						<button type="button" class="button sh-quiet shh-copy" hidden aria-live="polite" data-done="<?php esc_attr_e( 'Copied. Save to keep it.', 'optima-hours' ); ?>"><?php esc_html_e( 'Copy Monday to weekdays', 'optima-hours' ); ?></button>
					</div>
					<p class="description"><?php esc_html_e( 'Tick a day to open it. Add a second range for a day with a break, like lunch. A closing time after midnight runs into the next morning.', 'optima-hours' ); ?></p>
					<div class="shh-days">
						<?php
						foreach ( Optima_Hours::ordered_days() as $key ) {
							self::day_row( $key, $s['days'][ $key ] );
						}
						?>
					</div>
					<p class="shh-field">
						<label for="shh-timezone"><strong><?php esc_html_e( 'Time zone', 'optima-hours' ); ?></strong></label><br>
						<select id="shh-timezone" name="optima_hours[timezone]">
							<option value=""><?php echo esc_html( sprintf( /* translators: %s: WordPress time zone. */ __( 'Same as WordPress (%s)', 'optima-hours' ), wp_timezone_string() ) ); ?></option>
							<?php foreach ( timezone_identifiers_list() as $zone ) : ?>
								<option value="<?php echo esc_attr( $zone ); ?>" <?php selected( $s['timezone'], $zone ); ?>><?php echo esc_html( $zone ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p class="description">
						<?php
						/* translators: %s: short time zone name, e.g. ET. */
						echo esc_html( sprintf( __( 'Every hours line on the site ends with it, for example 8:30 am to 5:30 pm %s. The "Open now" line follows it too.', 'optima-hours' ), Optima_Hours::zone_label() ) );
						?>
					</p>
				</section>

				<?php
				// The rest stays out of sight until someone needs it (Joy, 2026-12-09: three to five fields in view).
				Optima_Admin_UI::dev_open( __( 'More settings: phones answered, notice bar', 'optima-hours' ) );
				?>
				<section class="sh-box">
					<h2 class="sh-title"><?php esc_html_e( 'Phones answered', 'optima-hours' ); ?></h2>
					<p class="description"><?php esc_html_e( 'When someone answers the phone, if that differs from the office hours. It shows under the hours table and tells search engines when to call (the intake contact in the schema). It never changes the office hours.', 'optima-hours' ); ?></p>
					<fieldset class="shh-radios">
						<legend class="screen-reader-text"><?php esc_html_e( 'When the phones are answered', 'optima-hours' ); ?></legend>
						<label><input type="radio" name="optima_hours[phones][mode]" value="off" <?php checked( 'off', $s['phones']['mode'] ); ?>> <?php esc_html_e( 'Not set', 'optima-hours' ); ?></label>
						<label><input type="radio" name="optima_hours[phones][mode]" value="always" <?php checked( 'always', $s['phones']['mode'] ); ?>> <?php esc_html_e( 'Around the clock, every day (24/7)', 'optima-hours' ); ?></label>
						<label><input type="radio" name="optima_hours[phones][mode]" value="hours" <?php checked( 'hours', $s['phones']['mode'] ); ?>> <?php esc_html_e( 'These hours', 'optima-hours' ); ?></label>
					</fieldset>
					<div class="shh-days shh-phone-days">
						<?php
						foreach ( Optima_Hours::ordered_days() as $key ) {
							self::day_row( $key, $s['phones']['days'][ $key ], 'optima_hours[phones][days]', 'shp-' );
						}
						?>
					</div>
				</section>

				<section class="sh-box">
					<h2 class="sh-title"><?php esc_html_e( 'Notice bar', 'optima-hours' ); ?></h2>
					<p><?php esc_html_e( 'A thin bar across the top of every page about a closure, with its note. Visitors can hide it.', 'optima-hours' ); ?></p>
					<fieldset class="shh-radios">
						<legend class="screen-reader-text"><?php esc_html_e( 'When to show the notice bar', 'optima-hours' ); ?></legend>
						<label><input type="radio" name="optima_hours[bar]" value="off" <?php checked( 'off', $s['bar'] ); ?>> <?php esc_html_e( 'Off', 'optima-hours' ); ?></label>
						<label><input type="radio" name="optima_hours[bar]" value="day" <?php checked( 'day', $s['bar'] ); ?>> <?php esc_html_e( 'On closure days', 'optima-hours' ); ?></label>
						<label><input type="radio" name="optima_hours[bar]" value="week" <?php checked( 'week', $s['bar'] ); ?>> <?php esc_html_e( 'From a week before through the closure', 'optima-hours' ); ?></label>
					</fieldset>
				</section>
				<?php Optima_Admin_UI::dev_close(); ?>

				<p class="shh-save"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'optima-hours' ); ?></button></p>
			</form>

			<div class="shh-side">
				<section class="sh-box">
					<h2 class="sh-title"><?php esc_html_e( 'Holiday closures', 'optima-hours' ); ?></h2>
					<p><?php esc_html_e( 'Days you are closed or keep different hours. Each one is listed under the hours table for the month before, and past dates drop off by themselves.', 'optima-hours' ); ?></p>
					<?php if ( $closures ) : ?>
						<ul class="shh-closures">
							<?php foreach ( $closures as $c ) : ?>
								<li>
									<div class="shh-closure-main">
										<p class="shh-closure-name"><?php echo esc_html( '' !== $c['name'] ? $c['name'] : __( 'Closure', 'optima-hours' ) ); ?></p>
										<p class="shh-closure-when"><?php echo esc_html( Optima_Hours::closure_dates_label( $c ) ); ?> · <?php echo esc_html( 'closed' === $c['type'] ? __( 'Closed', 'optima-hours' ) : Optima_Hours::ranges_label( $c['ranges'] ) ); ?></p>
										<?php if ( '' !== $c['note'] ) : ?>
											<p class="shh-closure-note"><?php echo esc_html( $c['note'] ); ?></p>
										<?php endif; ?>
									</div>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="optima_hours_delete">
										<input type="hidden" name="id" value="<?php echo esc_attr( $c['id'] ); ?>">
										<?php wp_nonce_field( 'optima_hours_delete' ); ?>
										<button type="submit" class="button sh-quiet shh-remove">
											<?php esc_html_e( 'Remove', 'optima-hours' ); ?><span class="screen-reader-text"> <?php echo esc_html( $c['name'] ); ?></span>
										</button>
									</form>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<p class="shh-empty"><?php esc_html_e( 'No closures coming up.', 'optima-hours' ); ?></p>
					<?php endif; ?>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="shh-add">
						<input type="hidden" name="action" value="optima_hours_add">
						<?php wp_nonce_field( 'optima_hours_add' ); ?>
						<h3 class="shh-add-title"><?php esc_html_e( 'Add a closure', 'optima-hours' ); ?></h3>
						<div class="shh-field shh-field-wide">
							<label for="shh-c-name"><?php esc_html_e( 'Name', 'optima-hours' ); ?></label>
							<input type="text" id="shh-c-name" name="closure[name]" placeholder="<?php esc_attr_e( 'For example, Independence Day', 'optima-hours' ); ?>">
						</div>
						<div class="shh-field">
							<label for="shh-c-start"><?php esc_html_e( 'First day', 'optima-hours' ); ?></label>
							<input type="date" id="shh-c-start" name="closure[start]" required min="<?php echo esc_attr( Optima_Hours::now()->format( 'Y-m-d' ) ); ?>">
						</div>
						<div class="shh-field">
							<label for="shh-c-end"><?php esc_html_e( 'Last day (if more than one)', 'optima-hours' ); ?></label>
							<input type="date" id="shh-c-end" name="closure[end]" min="<?php echo esc_attr( Optima_Hours::now()->format( 'Y-m-d' ) ); ?>">
						</div>
						<fieldset class="shh-field shh-field-wide shh-radios">
							<legend><?php esc_html_e( 'That day', 'optima-hours' ); ?></legend>
							<label><input type="radio" name="closure[type]" value="closed" checked> <?php esc_html_e( 'Closed all day', 'optima-hours' ); ?></label>
							<label><input type="radio" name="closure[type]" value="special"> <?php esc_html_e( 'Open with special hours', 'optima-hours' ); ?></label>
						</fieldset>
						<div class="shh-field shh-special">
							<label for="shh-c-open"><?php esc_html_e( 'Opens', 'optima-hours' ); ?></label>
							<input type="time" id="shh-c-open" name="closure[open]">
						</div>
						<div class="shh-field shh-special">
							<label for="shh-c-close"><?php esc_html_e( 'Closes', 'optima-hours' ); ?></label>
							<input type="time" id="shh-c-close" name="closure[close]">
						</div>
						<div class="shh-field shh-field-wide">
							<label for="shh-c-note"><?php esc_html_e( 'Note for visitors (optional)', 'optima-hours' ); ?></label>
							<input type="text" id="shh-c-note" name="closure[note]" placeholder="<?php esc_attr_e( 'For example, Messages left that day are answered the next morning.', 'optima-hours' ); ?>">
						</div>
						<p class="shh-field-wide"><button type="submit" class="button"><?php esc_html_e( 'Add closure', 'optima-hours' ); ?></button></p>
					</form>
				</section>

				<section class="sh-box shh-where <?php echo $confirmed ? '' : 'is-pending'; ?>">
					<h2 class="sh-title"><?php esc_html_e( 'Where it updates', 'optima-hours' ); ?></h2>
					<?php if ( ! $confirmed ) : ?>
						<p><?php esc_html_e( 'Nothing goes out until the hours are confirmed.', 'optima-hours' ); ?></p>
					<?php endif; ?>
					<ul class="shh-where-list">
						<?php
						$rows = array(
							array(
								true,
								__( 'Hours table and "Open now" line', 'optima-hours' ),
								__( 'Wherever [optima_hours] is placed, usually the footer and the contact page. The line follows the site’s timezone.', 'optima-hours' ),
							),
							array(
								'none' !== $route,
								__( 'Schema', 'optima-hours' ),
								'core' === $route
									? __( 'Opening hours and holiday hours are added to the business details from Optima Core.', 'optima-hours' )
									: ( 'standalone' === $route
										? __( 'Opening hours and holiday hours go out in a small business entry of their own.', 'optima-hours' )
										: __( 'This theme writes its own business schema, so the hours are left for the theme to add.', 'optima-hours' ) ),
							),
							array(
								'off' !== $s['bar'],
								__( 'Notice bar', 'optima-hours' ),
								'off' === $s['bar'] ? __( 'Off. Turn it on under Notice bar.', 'optima-hours' ) : ( 'week' === $s['bar'] ? __( 'From a week before each closure.', 'optima-hours' ) : __( 'On closure days.', 'optima-hours' ) ),
							),
							array(
								true,
								__( 'Reminder to update Google', 'optima-hours' ),
								__( 'A dashboard reminder a week before each closure to set the same special hours on your Google Business Profile.', 'optima-hours' ),
							),
						);
						foreach ( $rows as $row ) :
							$state = ! $confirmed ? 'is-pending' : ( $row[0] ? 'is-on' : 'is-off' );
							?>
							<li class="<?php echo esc_attr( $state ); ?>">
								<?php // Until the hours are confirmed nothing goes out: a neutral dot, never a tick. ?>
								<span class="<?php echo 'is-on' === $state ? 'shh-tick' : 'sh-dot is-off'; ?>" aria-hidden="true"></span>
								<div>
									<p class="shh-where-name"><?php echo esc_html( $row[1] ); ?></p>
									<p class="sh-note"><?php echo esc_html( $row[2] ); ?></p>
								</div>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>

				<?php Optima_Admin_UI::dev_open(); ?>
				<section class="sh-box">
					<h2 class="sh-title"><?php esc_html_e( 'Showing the hours', 'optima-hours' ); ?></h2>
					<table class="sh-table">
						<tr><td>[optima_hours]</td><td><?php esc_html_e( 'The "Open now" line and the hours table.', 'optima-hours' ); ?></td></tr>
						<tr><td>[optima_hours show="status"]</td><td><?php esc_html_e( 'Only the "Open now" line, for a header or footer.', 'optima-hours' ); ?></td></tr>
						<tr><td>[optima_hours show="table"]</td><td><?php esc_html_e( 'Only the hours table.', 'optima-hours' ); ?></td></tr>
						<tr><td>optima_hours_html()</td><td><?php esc_html_e( 'The same from a theme template, with the same options.', 'optima-hours' ); ?></td></tr>
					</table>
				</section>
				<?php Optima_Admin_UI::dev_close(); ?>
			</div>
		</div>
		<?php
		Optima_Admin_UI::close();
	}

	/** One day: open box, first range, optional second range. */
	private static function day_row( string $key, array $day, string $base = 'optima_hours[days]', string $prefix = 'shh-' ): void {
		$label  = Optima_Hours::day_label( $key );
		$name   = $base . '[' . $key . ']';
		$r1     = $day['ranges'][0] ?? array( '09:00', '17:00' );
		$r2     = $day['ranges'][1] ?? array( '', '' );
		$split  = isset( $day['ranges'][1] );
		$id     = $prefix . $key;
		?>
		<fieldset class="shh-day <?php echo $day['open'] ? 'is-open' : 'is-closed'; ?>" data-day="<?php echo esc_attr( $key ); ?>">
			<legend class="screen-reader-text"><?php echo esc_html( $label ); ?></legend>
			<label class="shh-day-name" for="<?php echo esc_attr( $id ); ?>-open">
				<input type="checkbox" id="<?php echo esc_attr( $id ); ?>-open" class="shh-open" name="<?php echo esc_attr( $name ); ?>[open]" value="1" <?php checked( $day['open'] ); ?>>
				<span><?php echo esc_html( $label ); ?></span>
			</label>
			<p class="shh-closed-label"><?php esc_html_e( 'Closed', 'optima-hours' ); ?></p>
			<div class="shh-times">
				<div class="shh-range">
					<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-o1">
						<?php
						/* translators: %s: day name. */
						printf( esc_html__( '%s opens at', 'optima-hours' ), esc_html( $label ) );
						?>
					</label>
					<input type="time" id="<?php echo esc_attr( $id ); ?>-o1" name="<?php echo esc_attr( $name ); ?>[open1]" value="<?php echo esc_attr( $r1[0] ); ?>">
					<span class="shh-to" aria-hidden="true"><?php esc_html_e( 'to', 'optima-hours' ); ?></span>
					<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-c1">
						<?php
						/* translators: %s: day name. */
						printf( esc_html__( '%s closes at', 'optima-hours' ), esc_html( $label ) );
						?>
					</label>
					<input type="time" id="<?php echo esc_attr( $id ); ?>-c1" name="<?php echo esc_attr( $name ); ?>[close1]" value="<?php echo esc_attr( $r1[1] ); ?>">
				</div>
				<div class="shh-range shh-range-2">
					<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-o2">
						<?php
						/* translators: %s: day name. */
						printf( esc_html__( '%s opens again at', 'optima-hours' ), esc_html( $label ) );
						?>
					</label>
					<input type="time" id="<?php echo esc_attr( $id ); ?>-o2" name="<?php echo esc_attr( $name ); ?>[open2]" value="<?php echo esc_attr( $r2[0] ); ?>">
					<span class="shh-to" aria-hidden="true"><?php esc_html_e( 'to', 'optima-hours' ); ?></span>
					<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-c2">
						<?php
						/* translators: %s: day name. */
						printf( esc_html__( '%s closes again at', 'optima-hours' ), esc_html( $label ) );
						?>
					</label>
					<input type="time" id="<?php echo esc_attr( $id ); ?>-c2" name="<?php echo esc_attr( $name ); ?>[close2]" value="<?php echo esc_attr( $r2[1] ); ?>">
				</div>
				<label class="shh-split" for="<?php echo esc_attr( $id ); ?>-split">
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>-split" class="shh-split-box" name="<?php echo esc_attr( $name ); ?>[split]" value="1" <?php checked( $split ); ?>>
					<?php esc_html_e( 'Second range', 'optima-hours' ); ?>
				</label>
			</div>
		</fieldset>
		<?php
	}
}
