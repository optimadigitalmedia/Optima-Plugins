<?php
/**
 * A sample firm, so the whole page can be clicked through before any real
 * firm is set up: posts waiting for an answer, one sent back for a change,
 * one approved, some already out, three requests and last month's numbers.
 *
 * The sample firm can never be turned on, never shows in the routine's calls
 * or on the Inbox, and its emails only ever go to Optima's own address. Its
 * page opens only for a signed-in operator, and there every button works.
 *
 * Dates are set from today each time it is made, so it always looks current.
 *
 * @package Optima_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Social_Sample {

	const NAME = 'Sample Injury Law';

	public static function find(): ?array {
		foreach ( Optima_Social_Store::firms() as $firm ) {
			if ( $firm['sample'] ) {
				return $firm;
			}
		}
		return null;
	}

	public static function remove(): void {
		while ( $firm = self::find() ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition, WordPress.CodeAnalysis.AssignmentInCondition -- removes every sample firm.
			Optima_Social_Store::firm_delete( $firm['id'] );
		}
	}

	/** Make the sample firm fresh. Returns its id. */
	public static function make(): int {
		self::remove();
		$id = Optima_Social_Store::firm_save( 0, array( 'name' => self::NAME, 'sample' => 1, 'on' => 0 ) );
		if ( ! $id ) {
			return 0;
		}
		$person_id = Optima_Social_Store::person_add( $id, 'Dana Sample', Optima_Social::notice(), 1 );
		$firm      = Optima_Social_Store::firm( $id );
		$person    = Optima_Social_Store::person( $person_id );
		if ( ! $firm || ! $person ) {
			return $id;
		}
		$day  = static fn( int $offset ) => wp_date( 'Y-m-d', time() + $offset * DAY_IN_SECONDS );
		$last = static function ( int $dom ): string {
			$first = strtotime( gmdate( 'Y-m-01', strtotime( Optima_Social::today() . ' 12:00:00' ) ) . ' -1 month' );
			return gmdate( 'Y-m-', $first ) . str_pad( (string) min( $dom, (int) gmdate( 't', $first ) ), 2, '0', STR_PAD_LEFT );
		};

		$r_hours = Optima_Social_Store::request_add( $firm, $person, array( 'what' => 'Announce the new office hours', 'when' => 'soon' ) );
		$r_blog  = Optima_Social_Store::request_add( $firm, $person, array( 'what' => 'Blog post on winter driving', 'when' => 'pick' ) );
		$r_coat  = Optima_Social_Store::request_add( $firm, $person, array( 'what' => 'Post about the coat drive', 'when' => 'soon' ) );
		Optima_Social_Store::request_set( $r_hours, array( 'state' => 'working' ) );

		// ext, title, picture words, the words people read, places, goes out, look by, what happens to it, request, numbers.
		$posts = array(
			array( 'ice', 'Black ice on bridges', 'Bridges freeze first.', "Black ice is hardest to see at dawn and dusk.\n\nSlow down on bridges and overpasses first. They freeze before the road does.", array( 'facebook', 'instagram' ), $day( 5 ), $day( 1 ), 'waiting', 0, array() ),
			array( 'hours', 'Holiday office hours', 'Holiday hours', 'Our office is closed December 24 and 25. We reopen Monday, December 28 at 8:30 AM.', array( 'google' ), $day( 7 ), $day( 4 ), 'waiting', 0, array() ),
			array( 'food', 'Food drive thank you', 'Thank you for filling the boxes.', 'Thank you to everyone who filled a box for the holiday food drive. The team delivered them on Saturday.', array( 'facebook', 'instagram', 'linkedin' ), $day( 8 ), $day( 5 ), 'waiting', 0, array() ),
			array( 'first24', 'The first 24 hours after a car accident', 'The first 24 hours after a car accident', 'A plain checklist for the first day: get medical care, report the crash, photograph the scene, and write down what you remember while it is fresh.', array( 'blog' ), $day( 12 ), $day( 9 ), 'change', $r_blog, array() ),
			array( 'kit', 'Winter car kit', 'Three things to keep in the car.', 'Keep a blanket, a flashlight and a phone charger in the car from now until March.', array( 'facebook', 'instagram' ), $day( 14 ), $day( 11 ), 'yes', 0, array() ),
			array( 'tires', 'Tire pressure check', 'Check your tire pressure.', 'Tire pressure drops as the temperature does. It takes ten minutes to check and top up.', array( 'facebook', 'instagram' ), $day( -2 ), '', 'out', 0, array() ),
			array( 'coats', 'Coat drive', 'Coat drive this month', 'The firm is collecting coats for the county shelter this month. Drop-off is at the front desk.', array( 'linkedin' ), $day( 0 ), '', 'out', $r_coat, array() ),
			array( 'photo', 'What to photograph after a crash', 'What to photograph after a crash', 'Four photos to take if you can: every car, the road, the other driver\'s plate, and anything that shows the weather.', array( 'facebook' ), $last( 4 ), '', 'out', 0, array( array( 'channel' => 'facebook', 'n' => 1840, 'unit' => 'people' ) ) ),
			array( 'vets', 'Veterans Day thank you', 'Thank you, veterans.', 'Thank you to everyone who served, and to the veterans on our own team.', array( 'instagram' ), $last( 11 ), '', 'out', 0, array( array( 'channel' => 'instagram', 'n' => 1620, 'unit' => 'people' ) ) ),
			array( 'deer', 'Deer season driving', 'Deer move at dusk.', 'Most deer crashes happen at dusk. Slow down on two-lane roads and use your high beams when you can.', array( 'facebook' ), $last( 14 ), '', 'out', 0, array( array( 'channel' => 'facebook', 'n' => 1310, 'unit' => 'people' ) ) ),
			array( 'kickoff', 'Food drive kickoff', 'The food drive starts today.', 'The holiday food drive starts today. Boxes are in the lobby through the end of the month.', array( 'linkedin' ), $last( 18 ), '', 'out', 0, array( array( 'channel' => 'linkedin', 'n' => 940, 'unit' => 'people' ) ) ),
			array( 'school', 'School zone speeds', 'Slow down near schools.', 'School zone limits apply even when you do not see children. Watch for the flashing lights.', array( 'instagram' ), $last( 21 ), '', 'out', 0, array( array( 'channel' => 'instagram', 'n' => 880, 'unit' => 'people' ) ) ),
			array( 'closed', 'Thanksgiving office hours', 'Holiday hours', 'Our office is closed Thursday and Friday for the holiday. We reopen Monday at 8:30 AM.', array( 'google' ), $last( 24 ), '', 'out', 0, array() ),
		);
		foreach ( $posts as $p ) {
			$in = array(
				'ext'       => 'sample-' . $p[0],
				'title'     => $p[1],
				'art'       => $p[2],
				'caption'   => $p[3],
				'channels'  => $p[4],
				'when'      => $p[5],
				'review_by' => $p[6],
				'ready'     => true,
				'request'   => $p[8],
				'metrics'   => $p[9],
			);
			$made = Optima_Social_Store::incoming( $firm, $in );
			if ( empty( $made['id'] ) ) {
				continue;
			}
			if ( 'change' === $p[7] ) {
				Optima_Social_Store::answer( $made['id'], $person, 'change', 'Please add the line about calling your own insurer.' );
			} elseif ( 'yes' === $p[7] || 'out' === $p[7] ) {
				Optima_Social_Store::answer( $made['id'], $person, 'yes', '' );
			}
			if ( 'out' === $p[7] ) {
				Optima_Social_Store::incoming( $firm, array_merge( $in, array( 'posted' => true, 'posted_on' => $p[5] ) ) );
			}
		}
		return $id;
	}
}
