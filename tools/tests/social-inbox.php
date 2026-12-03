<?php
// Optima Social Center: the rows it hands to Optima's Inbox, in the shape
// Optima_Hub_Inbox::kinds() uses. Runs without WordPress:
//   php tools/tests/social-inbox.php
$fail = 0;
function ok( $cond, $msg ) { global $fail; echo ( $cond ? 'ok    ' : 'FAIL  ' ) . $msg . "\n"; if ( ! $cond ) { $fail++; } }
define( 'ABSPATH', __DIR__ . '/' );
function __( $s ) { return $s; }
$GLOBALS['firms'] = array();
$GLOBALS['posts'] = array();
$GLOBALS['reqs']  = array();
final class Optima_Social_Store {
	public static function firms(): array { return $GLOBALS['firms']; }
	public static function posts( int $firm ): array { return $GLOBALS['posts'][ $firm ] ?? array(); }
	public static function requests( int $firm ): array { return $GLOBALS['reqs'][ $firm ] ?? array(); }
}
final class Optima_Social_Admin {
	public static function url( array $args = array() ): string { return 'https://example.test/wp-admin/admin.php?page=optima-social' . ( $args ? '&' . http_build_query( $args ) : '' ); }
}
require __DIR__ . '/../../optima-social/includes/class-optima-social-inbox.php';
$I    = 'Optima_Social_Inbox';
$keys = array( 'label', 'who', 'count', 'url', 'link', 'cap', 'rows' );
$post = static fn( int $id, string $state, array $more = array() ) => array_merge( array( 'id' => $id, 'title' => 'Post ' . $id, 'state' => $state, 'note' => '', 'handled' => false, 'alarm' => false ), $more );
$req  = static fn( int $id, string $state, array $more = array() ) => array_merge( array( 'id' => $id, 'title' => 'Request ' . $id, 'state' => $state, 'name' => 'Dana', 'below' => false, 'shows' => '', 'asks' => array() ), $more );

ok( array() === $I::kinds(), 'no firms: nothing on the Inbox' );

$GLOBALS['firms'] = array( array( 'id' => 1, 'name' => 'Firm A', 'sample' => false ), array( 'id' => 2, 'name' => 'Sample', 'sample' => true ) );
$GLOBALS['posts'][1] = array( $post( 10, 'waiting' ), $post( 11, 'approved' ), $post( 12, 'posted' ), $post( 13, 'writing' ) );
$GLOBALS['reqs'][1]  = array( $req( 20, 'working' ), $req( 21, 'closed' ) );
ok( array() === $I::kinds(), 'posts waiting on the firm, approved or out, and requests in hand, are not on our Inbox' );

$GLOBALS['posts'][2] = array( $post( 90, 'changes', array( 'note' => 'x' ) ) );
$GLOBALS['reqs'][2]  = array( $req( 91, 'new' ) );
ok( array() === $I::kinds(), 'the sample firm never reaches the Inbox' );

$GLOBALS['posts'][1][] = $post( 14, 'changes', array( 'note' => 'Use the other photo.' ) );
$GLOBALS['posts'][1][] = $post( 15, 'declined' );
$GLOBALS['posts'][1][] = $post( 16, 'changes', array( 'handled' => true ) );
$GLOBALS['posts'][1][] = $post( 17, 'posted', array( 'alarm' => true ) );
$GLOBALS['reqs'][1][]  = $req( 22, 'new', array( 'below' => true ) );
$GLOBALS['reqs'][1][]  = $req( 23, 'new', array( 'shows' => 'unsure' ) );
$GLOBALS['reqs'][1][]  = $req( 24, 'working', array( 'asks' => array( array( 'name' => 'Dana', 'text' => 'When?', 'answered' => 1 ), array( 'name' => 'Dana', 'text' => 'Any news?', 'answered' => 0 ), array( 'name' => 'Dana', 'text' => 'Hello?', 'answered' => 0 ) ) ) );
$rows = $I::waiting();
ok( 6 === count( $rows ), 'a change, a do-not-post, an alarm, two new requests and one open question: six rows (a handled change and an answered question are not)' );
ok( 'alarm' === $rows[0]['kind'] && 17 === $rows[0]['id'], 'a post that went out without a yes is first' );
ok( array( 'change', 'dont' ) === array_slice( array_column( $rows, 'kind' ), -2 ), 'requests and questions come before changes' );
$by = array_column( $rows, null, 'id' );
ok( false !== strpos( $by[22]['note'], 'Do not draft' ), 'a request under the firm\'s line says not to draft it' );
ok( false !== strpos( $by[23]['note'], 'Hold the files' ), 'a request that may show a client says to hold the files' );
ok( 'Dana: Any news?' === $by[24]['note'], 'one row per request with a question, showing the first open one' );
ok( 'Use the other photo.' === $by[14]['note'] && 'No note.' === $by[15]['note'], 'the firm\'s note rides along' );

$k = $I::kinds();
ok( array( 'social' ) === array_keys( $k ), 'one kind: social' );
ok( $keys === array_keys( $k['social'] ), 'it has the keys the Inbox reads, in its order' );
ok( 6 === $k['social']['count'] && $I::SHOW === count( $k['social']['rows'] ), 'the count covers every item; the rows stop at five' );
ok( array( 'title', 'note', 'url' ) === array_keys( $k['social']['rows'][0] ), 'each row has a title, a note and a link' );
ok( 0 === strpos( $k['social']['rows'][0]['title'], 'Firm A: ' ), 'each row names its firm' );
ok( 'optima' === $k['social']['who'] && 'manage_options' === $k['social']['cap'], 'it waits on Optima, and only operators see it' );
ok( false !== strpos( $k['social']['url'], 'page=optima-social' ) && false !== strpos( $k['social']['rows'][0]['url'], 'firm=1' ), 'the kind opens Social; a row opens its firm' );

echo $fail ? "\n$fail FAILED\n" : "\nPASS\n";
exit( $fail ? 1 : 0 );
