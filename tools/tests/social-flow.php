<?php
// Optima Social Center: the steps a post takes, private links and the device
// code. The rules that must never slip: an approval belongs to one exact
// version, nothing approves itself, and every answer carries a name.
// Runs without WordPress:
//   php tools/tests/social-flow.php
$fail = 0;
function ok( $cond, $msg ) { global $fail; echo ( $cond ? 'ok    ' : 'FAIL  ' ) . $msg . "\n"; if ( ! $cond ) { $fail++; } }
define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
require __DIR__ . '/../../optima-social/includes/class-optima-social-flow.php';
require __DIR__ . '/../../optima-social/includes/class-optima-social-access.php';
$F = 'Optima_Social_Flow';
$A = 'Optima_Social_Access';

$now   = 1700000000;
$hours = array( 1 => 48, 2 => 24 );
$one   = array( 1 );
$two   = array( 1, 2 );
$dana  = array( 'id' => 11, 'name' => 'Dana', 'email' => 'dana@example.test', 'step' => 1 );
$dev   = array( 'id' => 12, 'name' => 'Dev', 'email' => 'dev@example.test', 'step' => 1 );
$pat   = array( 'id' => 21, 'name' => 'Pat', 'email' => 'pat@example.test', 'step' => 2 );
$h1    = $F::hash( "Slow down on bridges.\n", array( 'aaa' ) );

// The checksum covers the words and the art, and nothing else.
ok( $h1 === $F::hash( "  Slow down on bridges.\r\n", array( 'aaa' ) ), 'outer spaces and line endings are not a change' );
ok( $h1 !== $F::hash( 'Slow down on bridges!', array( 'aaa' ) ), 'one changed character is a change' );
ok( $h1 !== $F::hash( 'Slow down on bridges.', array( 'bbb' ) ), 'new art is a change' );
ok( $h1 !== $F::hash( 'Slow down on bridges.', array( 'aaa', 'bbb' ) ), 'an added picture is a change' );
ok( $F::hash( 'a', array( 'x', 'y' ) ) !== $F::hash( 'a', array( 'y', 'x' ) ), 'picture order counts' );

// The approval order.
ok( array( 1, 2 ) === $F::order( array( 2, 1, 1, 2 ) ), 'two steps, lowest first' );
ok( array( 2 ) === $F::order( array( 2 ) ) && array() === $F::order( array() ) && array( 1 ) === $F::order( array( 1, 7, 0 ) ), 'only steps 1 and 2 with someone in them count' );

// A post arrives.
list( $p, $log, $ev ) = $F::incoming( null, $h1, false, false, $now, $one, $hours );
ok( 'writing' === $p['state'] && 'new' === $ev && 1 === $p['version'], 'a post that is not ready stays with us' );
list( $p, $log, $ev ) = $F::incoming( $p, $h1, true, false, $now, $one, $hours );
ok( 'waiting' === $p['state'] && 1 === $p['step'] && $now + 48 * 3600 === $p['due'] && 'ready' === $ev, 'ready: it waits at step 1 with its look-by time' );
list( $q ) = $F::incoming( null, $h1, true, false, $now, array(), $hours );
ok( 'writing' === $q['state'], 'with nobody to answer, a ready post stays with us' );
list( $q, $lines ) = $F::reorder( $q, true, $now, $one, $hours );
ok( 'waiting' === $q['state'] && 1 === $q['step'], 'and is asked once someone can answer' );
list( $same, $log, $ev ) = $F::incoming( $p, $h1, true, false, $now + 60, $one, $hours );
ok( $same === $p && '' === $ev && array() === $log, 'the same post arriving again changes nothing' );

// One step: yes approves, with the name and the version on the record.
list( $y, $log ) = $F::answer( $p, $dana, 'yes', '', $now + 100, $one, $hours );
ok( 'approved' === $y['state'] && 0 === $y['due'], 'one step: yes approves' );
ok( 1 === count( $log ) && 'yes' === $log[0]['kind'] && 'Dana' === $log[0]['name'] && 'dana@example.test' === $log[0]['email'] && 1 === $log[0]['version'] && $h1 === $log[0]['hash'] && $now + 100 === $log[0]['at'], 'the record line has who, when, which version and its checksum' );
ok( 'not_waiting' === $F::answer( $y, $dana, 'yes', '', $now, $one, $hours ), 'an approved post cannot be answered again' );
ok( 'kind' === $F::answer( $p, $dana, 'approve', '', $now, $one, $hours ), 'only yes, change, dont and undo are answers' );
ok( 'not_yours' === $F::answer( $p, $pat, 'yes', '', $now, $one, $hours ), 'a person at a step the firm does not use cannot answer' );

// A change needs a note; don't post does not.
ok( 'note' === $F::answer( $p, $dana, 'change', '   ', $now, $one, $hours ), 'a change needs a note' );
list( $c, $log ) = $F::answer( $p, $dana, 'change', ' Use the other photo. ', $now, $one, $hours );
ok( 'changes' === $c['state'] && 'Use the other photo.' === $c['note'] && 'Use the other photo.' === $log[0]['note'], 'a change stops the post and keeps the note' );
list( $d, $log ) = $F::answer( $p, $dana, 'dont', '', $now, $one, $hours );
ok( 'declined' === $d['state'] && 'dont' === $log[0]['kind'], 'do not post stops it, with or without a reason' );

// Undo.
list( $u, $log ) = $F::answer( $y, $dana, 'undo', '', $now + 200, $one, $hours );
ok( 'waiting' === $u['state'] && 1 === $u['step'] && array() === $u['answers'] && 'undo' === $log[0]['kind'] && 'yes' === $log[0]['note'], 'undo puts it back in front of the person, and the record says what was undone' );
list( $u2 ) = $F::answer( $c, $dana, 'undo', '', $now, $one, $hours );
ok( 'waiting' === $u2['state'] && '' === $u2['note'], 'a change can be undone too' );
ok( 'nothing' === $F::answer( $p, $dana, 'undo', '', $now, $one, $hours ), 'nothing to undo on a post not yet answered' );
ok( 'not_yours' === $F::answer( $y, $dev, 'undo', '', $now, $one, $hours ), 'nobody undoes a colleague\'s answer' );
ok( $F::can_undo( $y, 1, 11 ) && ! $F::can_undo( $y, 1, 12 ) && ! $F::can_undo( $p, 1, 11 ), 'can_undo agrees' );

// Two steps.
list( $s1, $log ) = $F::answer( $p, $dana, 'yes', '', $now, $two, $hours );
ok( 'waiting' === $s1['state'] && 2 === $s1['step'] && $now + 24 * 3600 === $s1['due'], 'two steps: a yes at step 1 moves it to step 2 with that step\'s time' );
ok( 'next' === $F::seen_as( $s1, 1 ) && 'waiting' === $F::seen_as( $s1, 2 ) && 'first' === $F::seen_as( $p, 2 ) && 'waiting' === $F::seen_as( $p, 1 ), 'each person sees whose turn it is' );
ok( 'not_yours' === $F::answer( $p, $pat, 'yes', '', $now, $two, $hours ), 'step 2 cannot answer before step 1' );
ok( 'not_yours' === $F::answer( $s1, $dana, 'yes', '', $now, $two, $hours ), 'step 1 cannot answer twice' );
list( $s2, $log ) = $F::answer( $s1, $pat, 'yes', '', $now, $two, $hours );
ok( 'approved' === $s2['state'] && 2 === count( $s2['answers'] ), 'a yes at the last step approves' );
ok( 'later' === $F::answer( $s2, $dana, 'undo', '', $now, $two, $hours ) && ! $F::can_undo( $s2, 1, 11 ), 'step 1 cannot undo once step 2 has answered' );
list( $back ) = $F::answer( $s2, $pat, 'undo', '', $now, $two, $hours );
ok( 'waiting' === $back['state'] && 2 === $back['step'] && isset( $back['answers'][1] ), 'step 2 can undo; step 1\'s yes stands' );
list( $no ) = $F::answer( $s1, $pat, 'change', 'Soften the headline', $now, $two, $hours );
ok( 'changes' === $no['state'], 'step 2 can ask for a change' );

// An approval belongs to one exact version.
$h2 = $F::hash( 'Slow down on bridges and overpasses.', array( 'aaa' ) );
list( $v2, $log, $ev ) = $F::incoming( $s2, $h2, true, false, $now + 500, $two, $hours );
ok( 'version' === $ev && 2 === $v2['version'] && 'waiting' === $v2['state'] && 1 === $v2['step'] && array() === $v2['answers'], 'new words: a new version, every answer cleared, asked again from step 1' );
$kinds = array_column( $log, 'kind' );
ok( array( 'void', 'void', 'version' ) === $kinds && 1 === $log[0]['version'] && 2 === $log[2]['version'], 'the record says both earlier yeses no longer count' );
list( $v3, $log, $ev ) = $F::incoming( $c, $h2, false, false, $now, $one, $hours );
ok( 'writing' === $v3['state'] && 2 === $v3['version'] && '' === $v3['note'] && array( 'version' ) === array_column( $log, 'kind' ), 'a fixed post that is not ready yet goes back to us as a new version' );
list( $v4 ) = $F::incoming( $v3, $h2, true, false, $now, $one, $hours );
ok( 'waiting' === $v4['state'] && 2 === $v4['version'], 'and is shown again when ready' );

// Going out.
list( $out, $log, $ev ) = $F::incoming( $y, $h1, true, true, $now, $one, $hours );
ok( 'posted' === $out['state'] && 'posted' === $ev && 'posted' === $log[0]['kind'], 'an approved post that goes out is posted' );
ok( 'posted' === $F::answer( $out, $dana, 'undo', '', $now, $one, $hours ) && 'posted' === $F::answer( $out, $dana, 'yes', '', $now, $one, $hours ), 'nothing can be answered or undone once it is out' );
list( $still, $log, $ev ) = $F::incoming( $out, $h2, true, false, $now, $one, $hours );
ok( 'posted' === $still['state'] && '' === $ev && 1 === $still['version'], 'a posted post never goes back' );
foreach ( array( 'waiting' => $p, 'changes' => $c, 'declined' => $d ) as $name => $post ) {
	list( $bad, $log, $ev ) = $F::incoming( $post, $h1, true, true, $now, $one, $hours );
	ok( 'posted_without_yes' === $ev && 'posted_without_yes' === $log[0]['kind'], 'a ' . $name . ' post that goes out raises the alarm' );
}
list( $bad, $log, $ev ) = $F::incoming( $y, $h2, true, true, $now, $one, $hours );
ok( 'posted_without_yes' === $ev, 'so does an approved post that goes out with different words' );
list( $seen, $log, $ev ) = $F::incoming( null, $h1, true, true, $now, $one, $hours );
ok( 'posted' === $seen['state'] && 'posted_unseen' === $log[0]['kind'], 'a post already out when first seen is kept for the record, not called approved' );

// Time never approves.
$late = $p;
ok( 'waiting' === $F::seen_as( $late, 1 ) && $late['due'] < $now + 90 * 86400, 'a post long past its look-by time is still waiting' );
list( $again, $log, $ev ) = $F::incoming( $late, $h1, true, false, $now + 90 * 86400, $one, $hours );
ok( 'waiting' === $again['state'] && '' === $ev, 'and nothing that arrives later approves it' );

// The firm's people change.
list( $r, $lines ) = $F::reorder( $s1, true, $now, $one, $hours );
ok( 'waiting' === $r['state'] && 1 === $r['step'] && array() === $r['answers'] && 'reset' === $lines[0]['kind'], 'step 2 removed while a post waits there: asked again from step 1, never approved by the change' );
list( $r, $lines ) = $F::reorder( $p, true, $now, array(), $hours );
ok( 'writing' === $r['state'], 'everyone removed: the post comes back to us' );
list( $r, $lines ) = $F::reorder( $p, true, $now, $two, $hours );
ok( $r['step'] === $p['step'] && array() === $lines, 'adding a step leaves a post at step 1 alone' );
list( $r ) = $F::reorder( $y, true, $now, $two, $hours );
ok( 'approved' === $r['state'], 'an approved post stays approved' );

// A second look on some posts only.
ok( array( 1 ) === $F::order_for( $two, true, false ) && $two === $F::order_for( $two, true, true ) && $two === $F::order_for( $two, false, false ), 'step 2 on marked posts only: an unmarked post takes step 1 alone' );
ok( array( 2 ) === $F::order_for( array( 2 ), true, false ) && array() === $F::order_for( array(), true, true ), 'nobody on step 1: the rule changes nothing, so a post is never left with nobody to ask' );
list( $m ) = $F::incoming( null, $h1, true, false, $now, $F::order_for( $two, true, false ), $hours );
list( $m ) = $F::answer( $m, $dana, 'yes', '', $now, $F::order_for( $two, true, false ), $hours );
ok( 'approved' === $m['state'], 'an unmarked post is ready after step 1 says yes' );
ok( 'not_yours' === $F::answer( $m, $pat, 'yes', '', $now, $F::order_for( $two, true, false ), $hours ), 'and step 2 cannot answer a post that is not theirs' );
list( $on, $lines ) = $F::second( $m, true, $now + 60, $two, $hours );
ok( 'waiting' === $on['state'] && 2 === $on['step'] && $now + 60 + 24 * 3600 === $on['due'] && 'yes' === $on['answers'][1]['kind'] && 'second_on' === $lines[0]['kind'], 'marked after the yes: it waits at step 2 and the first yes stands' );
list( $done ) = $F::answer( $on, $pat, 'yes', '', $now + 120, $two, $hours );
ok( 'approved' === $done['state'] && 2 === count( $done['answers'] ), 'step 2 says yes: ready, with both names on it' );
list( $same, $lines ) = $F::second( $done, true, $now + 180, $two, $hours );
ok( 'approved' === $same['state'] && 'second_on' === $lines[0]['kind'], 'marking a post step 2 already answered asks nobody twice' );
list( $off, $lines ) = $F::second( $on, false, $now + 180, $two, $hours );
ok( 'approved' === $off['state'] && 0 === $off['due'] && 'second_off' === $lines[0]['kind'], 'the mark comes off while step 2 has it: step 1 said yes to this version, so it is ready' );
list( $early ) = $F::incoming( null, $h1, true, false, $now, $two, $hours );
list( $kept )  = $F::second( $early, false, $now, $two, $hours );
ok( 'waiting' === $kept['state'] && 1 === $kept['step'], 'the mark comes off before step 1 answers: still waiting at step 1, nothing approves itself' );
list( $solo ) = $F::second( $m, true, $now, $one, $hours );
ok( 'approved' === $solo['state'], 'a mark with nobody on step 2 holds nothing up' );

// Results under the firm's line.
ok( array( 250000 ) === $F::amounts( 'We won $250,000 for a client' ), '$250,000' );
ok( array( 1200000 ) === $F::amounts( 'a $1.2 million verdict' ) && array( 750000 ) === $F::amounts( 'settled for $750k' ) && array( 2000000 ) === $F::amounts( 'a 2 million dollar result' ), 'million, k and dollars' );
ok( array() === $F::amounts( 'Closed December 24 and 25, back at 8:30. Call 555 0100.' ), 'dates, times and phone numbers are not money' );
ok( $F::below( 'Post about the $250,000 settlement', 1000000 ) && ! $F::below( 'Post about the $2.5 million verdict', 1000000 ), 'under the line is flagged, over it is not' );
ok( ! $F::below( 'Post about the $250,000 settlement', 0 ) && ! $F::below( 'We hired someone new', 1000000 ), 'no line, or no amount: no flag' );
ok( ! $F::below( 'a $900,000 and a $1.1 million result', 1000000 ), 'the largest amount decides' );

// Private links.
$salt = 'test-salt';
$link = $A::link( 'abcdefgh2345', 1, $salt );
ok( 44 === strlen( $link ) && 0 === strpos( $link, 'abcdefgh2345' ) && 1 === preg_match( '/^[A-Za-z0-9_-]+$/', $link ), 'a link is 44 address-safe characters starting with the public id' );
ok( $A::check( $link, 'abcdefgh2345', 1, $salt ), 'the right link opens' );
ok( ! $A::check( $link, 'abcdefgh2345', 2, $salt ), 'a new link (version 2) ends the old one' );
ok( ! $A::check( $link, 'abcdefgh2346', 1, $salt ) && ! $A::check( $link, 'abcdefgh2345', 1, 'other-salt' ), 'it belongs to one person on one site' );
$forged = substr( $link, 0, -1 ) . ( 'A' === substr( $link, -1 ) ? 'B' : 'A' );
ok( ! $A::check( $forged, 'abcdefgh2345', 1, $salt ), 'one changed character does not open' );
ok( null === $A::parse( 'short' ) && null === $A::parse( str_repeat( '!', 44 ) ) && null === $A::parse( $link . 'x' ), 'anything not shaped like a link is refused before any lookup' );

// The code for a new device.
$rec = $A::code_record( '123456', $now, $salt );
ok( false === strpos( json_encode( $rec ), '123456' ), 'the code is never kept as typed' );
list( $res, $after ) = $A::code_check( $rec, '123 456', $now + 60, $salt );
ok( 'ok' === $res && array() === $after, 'the right code passes (spaces ignored) and is used up' );
list( $res ) = $A::code_check( $rec, '123456', $now + 901, $salt );
ok( 'expired' === $res, 'it stops working after 15 minutes' );
list( $res ) = $A::code_check( array(), '123456', $now, $salt );
ok( 'expired' === $res, 'no code sent: nothing passes' );
$r = $rec;
for ( $i = 1; $i <= 4; $i++ ) {
	list( $res, $r ) = $A::code_check( $r, '000000', $now, $salt );
}
ok( 'wrong' === $res && 4 === $r['tries'], 'four wrong tries: still open' );
list( $res, $r ) = $A::code_check( $r, '000000', $now, $salt );
ok( 'locked' === $res && array() === $r, 'the fifth wrong try uses the code up' );
list( $res ) = $A::code_check( $r, '123456', $now, $salt );
ok( 'ok' !== $res, 'and the right code no longer works after that' );

echo $fail ? "\n$fail FAILED\n" : "\nPASS\n";
exit( $fail ? 1 : 0 );
