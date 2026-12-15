<?php
/**
 * Optima -> Inbox: everything waiting on a person, on one screen.
 *
 * Read-only. It lists what the existing screens already keep: change requests
 * that are not done (Request a change), chat questions not yet answered
 * (Unanswered chat questions), new reviews and notes from the review page (New
 * reviews), profiles waiting for an OK (People, Optima Team), firm approvals
 * and attorney sign-offs (Optima Law), and site edits not yet folded into the
 * repo (Change log, Optima Core). Each row links to the screen that handles
 * it; nothing is stored here. The total is one count, everything in the Inbox
 * tabs included (Joy, 2026-12-09), on the Inbox link in the sidebar, Overview
 * and the WordPress Dashboard box.
 *
 * @package Optima_Build
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Hub_Inbox {

	const PAGE = 'optima-inbox';

	/** Rows shown per kind; the count always covers every item. */
	const SHOW = 5;

	/** @var array<string, array>|null Built once per request. */
	private static $kinds = null;

	/** @var array|null Change requests, built once per request. */
	private static $requests = null;

	/**
	 * Change requests that are not done, in the same shape as an Inbox kind.
	 * They are part of the one Inbox count (Joy, 2026-12-09: one count for
	 * everything in the Inbox tabs).
	 *
	 * @return array{label:string, who:string, count:int, url:string, link:string, cap:string, rows:array}
	 */
	public static function requests(): array {
		if ( null !== self::$requests ) {
			return self::$requests;
		}
		// Change requests the team has not marked Done.
		$open = get_posts(
			array(
				'post_type'      => Optima_Hub_Requests::TYPE,
				'post_status'    => 'private',
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'OR',
					array(
						'key'     => Optima_Hub_Requests::META_STATUS,
						'value'   => 'done',
						'compare' => '!=',
					),
					array(
						'key'     => Optima_Hub_Requests::META_STATUS,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		$rows = array();
		foreach ( array_slice( $open, 0, self::SHOW ) as $post ) {
			$status = (string) get_post_meta( $post->ID, Optima_Hub_Requests::META_STATUS, true );
			$status = isset( Optima_Hub_Requests::STATUSES[ $status ] ) ? $status : 'received';
			$rows[] = array(
				'title' => get_the_title( $post ),
				'note'  => get_the_date( 'M j, Y', $post ),
				'url'   => Optima_Hub_Admin::url( 'requests' ),
				'state' => $status,
				'pill'  => Optima_Hub_Requests::STATUSES[ $status ],
			);
		}
		self::$requests = array(
			'label' => __( 'Change requests', 'optima-build' ),
			'who'   => 'optima',
			'count' => count( $open ),
			'url'   => Optima_Hub_Admin::url( 'requests' ),
			'link'  => __( 'Open Request a change', 'optima-build' ),
			'cap'   => Optima_Hub_Lock::VIEW,
			'rows'  => $rows,
		);

		return self::$requests;
	}

	public static function boot(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 16 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'optima_admin_nav_hint', array( __CLASS__, 'nav_hint' ), 10, 2 );
	}

	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	public static function menu(): void {
		$count  = current_user_can( Optima_Hub_Lock::VIEW ) ? self::count() : 0;
		$bubble = $count ? ' <span class="awaiting-mod"><span class="pending-count">' . (int) $count . '</span></span>' : '';
		add_submenu_page( Optima_Hub_Admin::parent(), __( 'Inbox', 'optima-build' ), __( 'Inbox', 'optima-build' ) . $bubble, Optima_Hub_Lock::VIEW, self::PAGE, array( __CLASS__, 'render' ) );
	}

	public static function assets( string $hook ): void {
		if ( false !== strpos( $hook, self::PAGE ) ) {
			Optima_Admin_UI::enqueue( OPTIMA_HUB_URL . 'assets/optima-admin.css' );
		}
	}

	public static function nav_hint( string $hint, string $slug ): string {
		if ( self::PAGE !== $slug ) {
			return $hint;
		}
		$count = self::count();
		/* translators: %d: items waiting */
		return $count ? sprintf( __( '%d waiting', 'optima-build' ), $count ) : '';
	}

	/** Everything waiting, all kinds together, change requests included: the one Inbox count. */
	public static function count(): int {
		$requests = class_exists( 'Optima_Hub_Requests' ) ? (int) self::requests()['count'] : 0;
		return (int) array_sum( array_column( self::kinds(), 'count' ) ) + $requests;
	}

	/**
	 * What is waiting, by kind, from the stores the features already keep.
	 * Each kind: label, who it waits on ("you" or "optima"), count, the screen
	 * that handles it, and up to SHOW rows (title, note, link).
	 *
	 * @return array<string, array{label:string, who:string, count:int, url:string, link:string, cap:string, rows:array}>
	 */
	public static function kinds(): array {
		if ( null !== self::$kinds ) {
			return self::$kinds;
		}
		$kinds = array();

		// Chat questions nobody has answered yet.
		if ( class_exists( 'Optima_Chat' ) && post_type_exists( Optima_Chat::CPT ) ) {
			$questions = get_posts(
				array(
					'post_type'      => Optima_Chat::CPT,
					'post_status'    => 'private',
					'posts_per_page' => -1,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'meta_key'       => '_optima_chat_answered', // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value'     => '0', // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			);
			$rows = array();
			foreach ( array_slice( $questions, 0, self::SHOW ) as $post ) {
				$rows[] = array(
					'title' => wp_trim_words( get_the_title( $post ), 14, '…' ),
					'note'  => get_the_date( 'M j, Y', $post ),
					'url'   => (string) get_edit_post_link( $post->ID, 'raw' ),
				);
			}
			$kinds['chat'] = array(
				'label' => __( 'Unanswered chat questions', 'optima-build' ),
				'who'   => 'you',
				'count' => count( $questions ),
				'url'   => admin_url( 'edit.php?post_type=' . Optima_Chat::CPT ),
				'link'  => __( 'Open Unanswered chat questions', 'optima-build' ),
				'cap'   => 'edit_posts',
				'rows'  => $rows,
			);
		}

		// New reviews and notes from the review page, waiting in the Review inbox.
		if ( class_exists( 'Optima_Reviews_Inbox' ) && class_exists( 'Optima_Reviews_Post_Type' ) && post_type_exists( Optima_Reviews_Post_Type::TYPE ) ) {
			// The same list the Review inbox shows and the Reviews notice counts.
			$waiting = class_exists( 'Optima_Reviews_Inbox' ) ? Optima_Reviews_Inbox::items() : array();
			$inbox = admin_url( 'admin.php?page=' . Optima_Reviews_Inbox::PAGE );
			$split = array( 'reviews' => array(), 'notes' => array() );
			foreach ( $waiting as $post ) {
				$note = class_exists( 'Optima_Reviews_Notes' ) && Optima_Reviews_Notes::from_website( $post->ID );
				$split[ $note ? 'notes' : 'reviews' ][] = $post;
			}
			$labels = array(
				'reviews' => __( 'New reviews', 'optima-build' ),
				'notes'   => __( 'Review request notes', 'optima-build' ),
			);
			foreach ( $split as $key => $posts ) {
				$rows = array();
				foreach ( array_slice( $posts, 0, self::SHOW ) as $post ) {
					$rows[] = array(
						'title' => get_the_title( $post ),
						'note'  => get_the_date( 'M j, Y', $post ),
						'url'   => $inbox,
					);
				}
				$kinds[ $key ] = array(
					'label' => $labels[ $key ],
					'who'   => 'you',
					'count' => count( $posts ),
					'url'   => $inbox,
					'link'  => __( 'Open New reviews', 'optima-build' ),
					'cap'   => 'edit_posts',
					'rows'  => $rows,
				);
			}
		}

		// Pages whose reviewer left the firm: they keep the date and wait for a new name (rule 48).
		if ( class_exists( 'Optima_Team_Reviewed' ) ) {
			$orphans = Optima_Team_Reviewed::orphaned();
			$rows    = array();
			foreach ( array_slice( $orphans, 0, self::SHOW ) as $id ) {
				$rows[] = array(
					'title' => get_the_title( (int) $id ),
					/* translators: %s: date */
					'note'  => sprintf( __( 'Last reviewed %s · needs a new reviewer', 'optima-build' ), (string) get_post_meta( (int) $id, Optima_Team_Reviewed::META_WHEN, true ) ),
					'url'   => (string) get_edit_post_link( (int) $id, 'raw' ),
				);
			}
			$kinds['reviewers'] = array(
				'label' => __( 'Pages waiting for a reviewer', 'optima-build' ),
				'who'   => 'optima',
				'count' => count( $orphans ),
				'url'   => admin_url( 'edit.php?post_type=page&optima_reviewed_by=0' ),
				'link'  => __( 'Open the pages', 'optima-build' ),
				'cap'   => 'edit_pages',
				'rows'  => $rows,
			);
		}

		// People who sent their details through their link and wait for an OK (Optima Team).
		if ( class_exists( 'Optima_Team_Link' ) && method_exists( 'Optima_Team_Link', 'waiting' ) ) {
			$sent = array_values( array_filter( array_map( 'intval', (array) Optima_Team_Link::waiting() ) ) );
			if ( $sent ) {
				$rows = array();
				foreach ( array_slice( $sent, 0, self::SHOW ) as $id ) {
					$pending = method_exists( 'Optima_Team_Link', 'pending' ) ? (array) Optima_Team_Link::pending( $id ) : array();
					$when    = (int) ( $pending['sent'] ?? 0 );
					$rows[]  = array(
						'title' => get_the_title( $id ),
						'note'  => $when
							/* translators: %s: date */
							? sprintf( __( 'Sent %s · waiting for an OK', 'optima-build' ), wp_date( 'M j, Y', $when ) )
							: __( 'Waiting for an OK', 'optima-build' ),
						'url'   => (string) get_edit_post_link( $id, 'raw' ),
					);
				}
				$kinds['team_details'] = array(
					'label' => __( 'Profiles waiting for an OK', 'optima-build' ),
					'who'   => 'optima',
					'count' => count( $sent ),
					'url'   => class_exists( 'Optima_Team_Admin' ) && method_exists( 'Optima_Team_Admin', 'url' ) ? Optima_Team_Admin::url() : admin_url( 'edit.php?post_type=' . ( class_exists( 'Optima_Team' ) ? Optima_Team::POST_TYPE : 'optima_team' ) ),
					'link'  => __( 'Open People', 'optima-build' ),
					'cap'   => 'manage_options',
					'rows'  => $rows,
				);
			}
		}

		if ( class_exists( 'Optima_Law_Inbox' ) ) {
			$kinds = array_merge( $kinds, Optima_Law_Inbox::kinds() );
		}

		// Site edits by someone who is not an operator, not yet folded into the repo (Optima Core's Change log).
		if ( class_exists( 'Optima_Changelog' ) && class_exists( 'Optima_Changelog_Admin' ) && Optima_Changelog::enabled() && Optima_Changelog_Admin::allowed() ) {
			$new = Optima_Changelog::count_new();
			if ( $new ) {
				$kinds['changes'] = array(
					'label' => __( 'Site edits to fold into the repo', 'optima-build' ),
					'who'   => 'optima',
					'count' => $new,
					'url'   => Optima_Changelog_Admin::url(),
					'link'  => __( 'Open Change log', 'optima-build' ),
					'cap'   => 'manage_options',
					'rows'  => array(),
				);
			}
		}

		// Forms the nightly test found not sending, two nights or more in a row.
		if ( class_exists( 'Optima_Hub_Form_Test' ) ) {
			$failing = Optima_Hub_Form_Test::failing();
			if ( $failing ) {
				$rows = array();
				foreach ( array_slice( $failing, 0, self::SHOW, true ) as $id => $f ) {
					$rows[] = array(
						'title' => $f['title'],
						/* translators: 1: nights in a row, 2: the reason */
						'note'  => sprintf( _n( 'Did not send %1$d night in a row: %2$s', 'Did not send %1$d nights in a row: %2$s', $f['nights'], 'optima-build' ), $f['nights'], $f['why'] ),
						'url'   => admin_url( 'admin.php?page=gf_edit_forms&view=settings&subview=notification&id=' . (int) $id ),
					);
				}
				$kinds['form_test'] = array(
					'label' => __( 'Forms not sending', 'optima-build' ),
					'who'   => 'optima',
					'count' => count( $failing ),
					'url'   => Optima_Hub_Admin::url( 'health' ),
					'link'  => __( 'Open Site health', 'optima-build' ),
					'cap'   => 'manage_options',
					'rows'  => $rows,
				);
			}
		}

		self::$kinds = $kinds;
		return $kinds;
	}

	/**
	 * One kind as a box: label, count, its rows, and the screen that handles it.
	 * Someone who cannot open that screen (the site lock) sees the rows as text.
	 */
	public static function box( array $kind, bool $empty_note = true ): void {
		$open = current_user_can( $kind['cap'] );
		?>
		<section class="sh-box">
			<p class="sh-label"><?php echo esc_html( $kind['label'] . ' · ' . $kind['count'] ); ?></p>
			<?php if ( $kind['rows'] ) : ?>
				<ul class="sh-waiting">
					<?php foreach ( $kind['rows'] as $row ) : ?>
						<li>
							<div>
								<?php $title = '' !== $row['title'] ? $row['title'] : __( '(no title)', 'optima-build' ); ?>
								<?php if ( $open ) : ?>
									<a href="<?php echo esc_url( $row['url'] ); ?>"><?php echo esc_html( $title ); ?></a>
								<?php else : ?>
									<strong><?php echo esc_html( $title ); ?></strong>
								<?php endif; ?>
								<p class="sh-note"><?php echo esc_html( $row['note'] ); ?></p>
							</div>
							<?php if ( ! empty( $row['pill'] ) ) : ?>
								<span class="sh-pill is-<?php echo esc_attr( $row['state'] ); ?>"><?php echo esc_html( $row['pill'] ); ?></span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php if ( $kind['count'] > count( $kind['rows'] ) ) : ?>
					<p class="sh-note">
						<?php
						/* translators: %d: more items */
						echo esc_html( sprintf( __( 'And %d more.', 'optima-build' ), $kind['count'] - count( $kind['rows'] ) ) );
						?>
					</p>
				<?php endif; ?>
			<?php elseif ( $empty_note ) : ?>
				<p class="sh-note"><?php esc_html_e( 'Nothing waiting.', 'optima-build' ); ?></p>
			<?php endif; ?>
			<?php if ( $open ) : ?>
				<p class="sh-note"><a href="<?php echo esc_url( $kind['url'] ); ?>"><?php echo esc_html( $kind['link'] ); ?> &rsaquo;</a></p>
			<?php endif; ?>
		</section>
		<?php
	}

	public static function render(): void {
		if ( ! current_user_can( Optima_Hub_Lock::VIEW ) ) {
			return;
		}
		$all   = ( class_exists( 'Optima_Hub_Requests' ) ? array( 'requests' => self::requests() ) : array() ) + self::kinds();
		$kinds = array_filter( $all, static fn( $k ) => $k['count'] > 0 );
		Optima_Admin_UI::open(
			__( 'Inbox', 'optima-build' ),
			__( 'Everything waiting on a person, in one count: change requests, chat questions, new reviews, profiles waiting for an OK, approvals and site edits. Each one opens the screen that handles it.', 'optima-build' )
		);
		if ( ! $kinds ) {
			echo '<section class="sh-box"><p class="sh-value" style="margin:0">' . esc_html__( 'Nothing waiting.', 'optima-build' ) . '</p></section>';
		} else {
			echo '<div class="sh-grid sh-grid-2">';
			foreach ( $kinds as $kind ) {
				self::box( $kind, false );
			}
			echo '</div>';
			if ( count( $kinds ) < count( $all ) ) {
				echo '<p class="sh-note">' . esc_html__( 'Nothing else waiting.', 'optima-build' ) . '</p>';
			}
		}
		Optima_Admin_UI::close();
	}
}
