<?php
// Optima Build: Overview's Do this next card, setup checklist and status sentence,
// and the admin kit's "Find a setting" list and group hints (Joy, 2026-12-09).
// Runs without WordPress:
//   php tools/tests/build-overview-glance.php
$fail = 0;
function ok( $cond, $msg ) { global $fail; echo ( $cond ? 'PASS ' : 'FAIL ' ) . $msg . "\n"; if ( ! $cond ) { $fail++; } }
define( 'ABSPATH', __DIR__ . '/' );
function __( $s, $d = '' ) { return $s; }
function _n( $one, $many, $n, $d = '' ) { return 1 === (int) $n ? $one : $many; }
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function apply_filters( $tag, $value, ...$a ) { return $value; }
$root = dirname( __DIR__, 2 );
require $root . '/optima-build/includes/class-optima-hub-glance.php';
require $root . '/tools/admin-kit/class-optima-admin-ui.php';
$G  = 'Optima_Hub_Glance';
$UI = 'Optima_Admin_UI';

// Setup checklist: missing or null keys are features this site does not have.
$list = $G::checklist(
	array( 'details' => true, 'dashboards' => false, 'theme_key' => null, 'email' => true, 'lock' => false ),
	array( 'dashboards' => 'U#fill', 'lock' => 'L' )
);
ok( 4 === count( $list ), 'checklist skips a feature the site does not have' );
ok( 'Link the dashboards' === $list[1]['label'] && 'U#fill' === $list[1]['url'], 'checklist rows carry label and link' );
ok( ! $G::complete( $list ), 'checklist with open items is not complete' );
ok( $G::complete( $G::checklist( array( 'details' => true, 'email' => true ) ) ), 'all done hides the checklist' );

// Do this next: Updates first, then the Inbox, then setup, then all good.
$warn = array( 'state' => 'warn', 'head' => '2 plugin updates are ready.', 'detail' => 'Update them.', 'button' => 'Update 2 plugins', 'url' => 'U#sh-up-plugins' );
$good = array( 'state' => 'good', 'head' => 'Everything is up to date.', 'detail' => 'Checked 5 minutes ago.' );
$n    = $G::do_next( $warn, 3, $list, 'I' );
ok( 'Update 2 plugins' === $n['button'] && 'U#sh-up-plugins' === $n['url'], 'an update waiting comes first' );
$n = $G::do_next( array( 'state' => 'bad', 'head' => 'Site health needs a fix.' ), 0, array() );
ok( 'bad' === $n['state'] && 'Open Updates' === $n['button'], 'a red step stays red, with a default button' );
$n = $G::do_next( $good, 3, $list, 'I' );
ok( '3 things wait in the Inbox.' === $n['head'] && 'I' === $n['url'], 'then the Inbox' );
ok( '1 thing waits in the Inbox.' === $G::do_next( $good, 1, array() )['head'], 'Inbox wording for one item' );
$n = $G::do_next( $good, 0, $list );
ok( 'Link the dashboards.' === $n['head'] && 'Do it now' === $n['button'] && 'U#fill' === $n['url'], 'then the first open setup item' );
$n = $G::do_next( $good, 0, $G::checklist( array( 'details' => true ) ) );
ok( 'All good, nothing to do.' === $n['head'] && 'good' === $n['state'] && '' === $n['button'], 'else all good, no button' );

// One status sentence.
ok( 'The site is working. Nothing is waiting.' === $G::sentence( 'good', 'x', 0, 0 ), 'sentence when all is well' );
ok( 'The site is working. 2 updates and 1 Inbox item waiting.' === $G::sentence( 'good', 'x', 2, 1 ), 'sentence lists what waits' );
ok( 'Two checks need a fix. 1 update waiting.' === $G::sentence( 'bad', 'Two checks need a fix.', 1, 0 ), 'sentence leads with health when not good' );
ok( '3 dashboards not linked.' === $G::unlinked( 3 ) && '' === $G::unlinked( 0 ), 'unlinked dashboards line' );

// Group hints: one line for each of the eight groups.
foreach ( $UI::GROUPS as $g => $label ) {
	ok( '' !== $UI::hint( $g ), "hint for $label" );
}
ok( 8 === count( $UI::GROUPS ), 'eight groups, unchanged' );

// Find a setting: every screen under its group, in group order, with the hint.
$dir = $UI::sort_screens(
	array(
		array( 'slug' => 'optima-events-settings', 'label' => 'Event settings', 'url' => 'e' ),
		array( 'slug' => 'optima-overview', 'label' => 'Overview', 'url' => 'o' ),
		array( 'slug' => 'site-build-features&tab=updates', 'label' => 'Updates', 'url' => 'u' ),
		array( 'slug' => 'site-build-features&tab=updates', 'label' => 'Updates', 'url' => 'u' ),
		array( 'slug' => 'optima&tab=protect', 'label' => 'Spam protection', 'url' => 'p' ),
		array( 'slug' => 'optima-members', 'label' => 'Members', 'url' => 'm' ),
	)
);
$groups = array_keys( $dir );
ok( array( 'people', 'content', 'health', 'build' ) === $groups, 'groups in sidebar order, empty ones dropped, Overview left out' );
ok( 'Members' === $dir['people']['screens'][0]['label'], 'Members sits under People' );
ok( 'Event settings' === $dir['content']['screens'][0]['label'], 'Events sit under Content' );
ok( 'Spam protection' === $dir['health']['screens'][0]['label'], 'Spam protection sits under Site health' );
ok( 1 === count( $dir['build']['screens'] ), 'a screen listed twice shows once' );
ok( '' !== $dir['content']['hint'], 'each group in the list carries its hint' );

// Moves and renames (rule 44: the title is the tab).
ok( 'inbox' === $UI::listed( 'optima&tab=changes' ) && 'inbox' === $UI::listed( 'optima-law-approvals' ), 'Change log and approvals sit in the Inbox' );
ok( 'content' === $UI::listed( 'optima&tab=policies' ), 'Privacy and terms sit under Content' );
ok( 'health' === $UI::listed( 'optima-accessibility' ) && 'health' === $UI::listed( 'optima-forms-guard' ), 'Accessibility and Spam protection sit under Site health' );
ok( 'people' === $UI::listed( 'optima-partners' ) && 'content' === $UI::listed( 'optima-events' ), 'Partners under People, Events under Content' );
ok( 'site-build-features&tab=updates' === $UI::SCREENS['build'][0], 'Updates is the first Optima tools screen' );

// No em dash in any word the screens show.
$words = implode( ' ', array_merge( array_values( $UI::HINTS ), array_values( $G::setup() ) ) );
ok( false === strpos( $words, "\u{2014}" ), 'no em dash in hints or checklist' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
