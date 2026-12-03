<?php
/**
 * Remove the settings, the sample firm and the hourly job on delete.
 *
 * Each real firm's records stay: its people, posts, requests and above all
 * its approval record (who said yes to which exact version, and when). That
 * record is the firm's advertising record, and bar rules ask firms to keep
 * those. Remove a firm on the Social screen (after downloading its record)
 * when the firm no longer needs it; that also removes its files.
 *
 * @package Optima_Social
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'optima_social' );
delete_option( 'optima_social_flush' );
wp_clear_scheduled_hook( 'optima_social_hourly' );

// The sample firm is made-up data: it goes, with everything under it.
$optima_social_firms = get_posts(
	array(
		'post_type'   => 'optima_social_firm',
		'post_status' => 'any',
		'numberposts' => -1,
		'fields'      => 'ids',
	)
);
foreach ( $optima_social_firms as $optima_social_firm ) {
	$optima_social_meta = get_post_meta( $optima_social_firm, '_os', true );
	if ( ! is_array( $optima_social_meta ) || empty( $optima_social_meta['sample'] ) ) {
		continue;
	}
	$optima_social_rows = get_posts(
		array(
			'post_type'   => array( 'optima_social_person', 'optima_social_post', 'optima_social_req' ),
			'post_status' => 'any',
			'post_parent' => $optima_social_firm,
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);
	foreach ( $optima_social_rows as $optima_social_row ) {
		wp_delete_post( $optima_social_row, true );
	}
	wp_delete_post( $optima_social_firm, true );
}
