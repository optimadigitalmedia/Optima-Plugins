<?php
// Optima Build: Optima tools, Updates. The update report copied for the chat, the six
// steps in a few words each and the status line on top (ported from the upstream Build
// 0.13.0 and 0.14.0 test). Runs without WordPress:
//   php tools/tests/build-update-report.php
$fail = 0;
function ok( $cond, $msg ) { global $fail; echo ( $cond ? 'PASS ' : 'FAIL ' ) . $msg . "\n"; if ( ! $cond ) { $fail++; } }
define( 'ABSPATH', __DIR__ . '/' );
function __( $s, $d = '' ) { return $s; }
function _n( $one, $many, $n, $d = '' ) { return 1 === (int) $n ? $one : $many; }
require dirname( __DIR__, 2 ) . '/optima-build/includes/class-optima-hub-update-report.php';
$R = 'Optima_Hub_Update_Report';

// Fixture: a client site with three updates waiting, Optima Core listed last on purpose.
$plugins = array(
	array( 'slug' => 'optima-hours', 'name' => 'Hours', 'installed' => '0.1.16.0', 'available' => '', 'on' => true, 'status' => 'up to date' ),
	array( 'slug' => 'optima-build', 'name' => 'Optima Build', 'installed' => '0.7.11.9', 'available' => '0.7.11.10', 'on' => true, 'status' => 'test release ready' ),
	array( 'slug' => 'optima-aeo', 'name' => 'AI search', 'installed' => '0.2.14.0', 'available' => '', 'on' => false, 'status' => 'up to date' ),
	array( 'slug' => 'optima-analytics', 'name' => 'Analytics', 'installed' => '0.1.24.0', 'available' => '0.1.24.1', 'on' => true, 'status' => 'update ready. Questions to owner@example.com' ),
	array( 'slug' => 'optima-core', 'name' => 'Business info and SEO', 'installed' => '1.15.0.4', 'available' => '1.15.0.5', 'on' => true, 'status' => 'update ready' ),
);
$health = "Optima Build site health: Example Firm (https://example.test/)\nChecked 2026-12-02 14:10, plan: build\n\nBASICS\n[ok]   WordPress: 6.9. Up to date.\n[fix]  Secure connection (HTTPS): Off. The site address is not HTTPS.";
$rows   = array(
	array( 'label' => 'WordPress', 'state' => 'good' ),
	array( 'label' => 'PHP', 'state' => 'warn' ),
	array( 'label' => 'Secure connection (HTTPS)', 'state' => 'bad' ),
	array( 'label' => 'Answers on pages', 'state' => 'good' ),
);
$data = array(
	'site'    => 'Example Firm',
	'url'     => 'https://example.test/',
	'time'    => '2026-12-02 14:10',
	'wp'      => '6.9',
	'php'     => '8.4.3',
	'build'   => '0.7.11.9',
	'channel' => 'Stable',
	'theme'   => array( 'name' => 'Example', 'version' => '2.1.0', 'state' => '2.1.1 ready', 'repo' => 'optimadigitalmedia/Example', 'key' => 'saved', 'token' => 'github_pat_11ABCDEFG0123456789_abcdefghijklmnopqrstuvwxyz' ),
	'checked' => '5 minutes ago',
	'offline' => false,
	'plugins' => $plugins,
	'copy'    => '2 waiting to apply.',
	'changes' => '3 edited in WordPress. Edited by editor@example.com',
	'checks'  => $R::counts( $rows ),
	'health'  => $health,
);
$text = $R::text( $data );

// Each part, in the order the screen shows them.
$parts = array(
	'Update report: Example Firm (https://example.test/)',
	'Made 2026-12-02 14:10',
	'WordPress 6.9, PHP 8.4.3, theme Example 2.1.0',
	'Optima Build 0.7.11.9, release channel Stable',
	'1. CHECK FOR NEW VERSIONS',
	'Last checked 5 minutes ago.',
	'2. PLUGINS (3 waiting)',
	'3. THEME',
	'Example 2.1.0: 2.1.1 ready',
	'Repo: optimadigitalmedia/Example',
	'Theme key: saved',
	'4. PAGE COPY',
	'2 waiting to apply.',
	'5. SAVE SITE EDITS TO THE REPO',
	'3 edited in WordPress.',
	'6. CHECK THE SITE',
	'2 ok, 1 look, 1 fix. Fix: Secure connection (HTTPS).',
	'SITE HEALTH',
	'Optima Build site health: Example Firm',
);
$at    = -1;
$order = true;
foreach ( $parts as $part ) {
	$pos = strpos( $text, $part );
	if ( false === $pos || $pos < $at ) {
		$order = false;
		echo "  missing or out of order: $part\n";
	}
	$at = false === $pos ? $at : $pos;
}
ok( $order, 'the report has every part, in screen order: header, steps 1 to 6, then Site health' );
ok( false !== strpos( $text, "SITE HEALTH\n" . $health ), 'the Site health part is the Site health copy, word for word' );

// Plugins: waiting ones on top, Optima Core first among them, then the rest by name.
$sorted = array_column( $R::sort( $plugins ), 'slug' );
ok( array( 'optima-core', 'optima-analytics', 'optima-build', 'optima-aeo', 'optima-hours' ) === $sorted, 'waiting plugins come first, Optima Core first among them: ' . implode( ', ', $sorted ) );
$lines = array_values( array_filter( explode( "\n", $text ), static fn( $l ) => 0 === strpos( $l, '- ' ) ) );
ok( 0 === strpos( $lines[0] ?? '', '- Business info and SEO [optima-core] 1.15.0.4, new 1.15.0.5: update ready' ), 'the first plugin line is Optima Core with its folder name, installed and new version and its state' );
ok( false !== strpos( $text, "2. PLUGINS (3 waiting)\nUpdate Optima Core first." ), 'the plugins part says to update Optima Core first' );
ok( false !== strpos( $text, '- Optima Build [optima-build] 0.7.11.9, new 0.7.11.10: test release ready' ), 'the four-part version scheme and a test release read as they are' );
ok( false !== strpos( $text, '- AI search [optima-aeo] (off) 0.2.14.0: up to date' ), 'a plugin that is off says so, with its version' );
$no_core                 = $plugins;
$no_core[4]['available'] = '';
ok( false === strpos( $R::text( array( 'plugins' => $no_core ) + $data ), 'Update Optima Core first.' ), 'no Optima Core line when Optima Core has nothing waiting' );

// Nothing private leaves the site: no email address, no key, anywhere in the report.
ok( ! preg_match( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text ), 'no email addresses in the report' );
ok( false === strpos( $text, 'github_pat_' ), 'the theme key never appears' );
$keyed = $R::text( array( 'health' => $health . "\nNote: " . 'ghp' . '_' . str_repeat( 'A', 36 ) ) + $data );
ok( false === strpos( $keyed, 'ghp_' ) && false !== strpos( $keyed, '[key hidden]' ), 'a key shaped string is hidden even inside the Site health part' );
ok( false !== strpos( $text, 'Questions to [email hidden]' ), 'an address in a note is replaced, the rest of the note stays' );

// The theme key in words, including a key the site can no longer read (its security keys changed).
ok( 'saved' === $R::key_word( 'saved' ) && 'not set' === $R::key_word( 'none' ) && 'set in wp-config.php' === $R::key_word( 'config' ), 'the key states read: saved, not set, set in wp-config.php' );
ok( "can't be read (paste it again)" === $R::key_word( 'unreadable' ), 'a key that can\'t be read says so, with what to do' );
$lost = $R::text( array( 'theme' => array( 'name' => 'Example', 'version' => '2.1.0', 'state' => "The saved key can't be read anymore. Paste it again.", 'key' => $R::key_word( 'unreadable' ) ) ) + $data );
ok( false !== strpos( $lost, "3. THEME\nExample 2.1.0: The saved key can't be read anymore. Paste it again.\nTheme key: can't be read (paste it again)" ), 'the theme part says the key can\'t be read and to paste it again' );
ok( '' === $R::key_word( 'something else' ), 'an unknown state prints nothing' );

// Counts the way Site health marks them.
$c = $R::counts( array( array( 'label' => 'A', 'state' => 'good' ), array( 'label' => 'B', 'state' => 'warn' ), array( 'label' => 'C', 'state' => 'bad' ), array( 'label' => 'D', 'state' => 'bad' ) ) );
ok( 1 === $c['ok'] && 1 === $c['look'] && 2 === $c['fix'] && array( 'C', 'D' ) === $c['fix_names'], 'counts are ok, look and fix, with the fix rows named' );

// A site that has never checked, and one that could not reach GitHub.
$fresh = $R::text( array( 'checked' => '', 'offline' => true, 'plugins' => array() ) + $data );
ok( false !== strpos( $fresh, "Could not reach GitHub on the last check.\nNot checked yet." ), 'an unchecked, offline site says both plainly' );
ok( false !== strpos( $fresh, '2. PLUGINS (0 waiting)' ), 'no plugins means 0 waiting' );
ok( false === strpos( $text, 'Claude' ), 'the report never names Claude' );

// The six steps and the status line on a calm site: nothing needs doing.
$current = array_map( static fn( $p ) => array( 'available' => '' ) + $p, $plugins );
$calm    = array(
	'ago'     => '3 hours',
	'offline' => false,
	'plugins' => $current,
	'theme'   => array( 'name' => 'Example', 'version' => '2.1.0', 'self' => true, 'key' => 'saved', 'ready' => '', 'problem' => '' ),
	'copy'    => array( 'used' => true, 'waiting' => 0, 'problems' => 0 ),
	'changes' => 0,
	'checks'  => array( 'ok' => 27, 'look' => 7, 'fix' => 0, 'fix_names' => array() ),
);
$steps = $R::steps( $calm );
ok( array( 1, 2, 3, 4, 5, 6 ) === array_keys( $steps ), 'six steps, numbered 1 to 6' );
ok( array( 'Check for new versions', 'Plugins', 'Theme', 'Page copy', 'Save site edits to the repo', 'Check the site' ) === array_column( $steps, 'title' ), 'the steps read plainly (Joy, 2026-12-09): Check for new versions, Plugins, Theme, Page copy, Save site edits to the repo, Check the site' );
$want = array(
	1 => 'checked 3 hours ago',
	2 => '5 up to date',
	3 => 'Example 2.1.0, key saved',
	4 => 'in sync',
	5 => 'nothing waiting',
	6 => '27 ok, 7 to look at',
);
foreach ( $want as $n => $line ) {
	ok( $line === $steps[ $n ]['line'] && ! $steps[ $n ]['needs'] && 'good' === $steps[ $n ]['mark'], "step $n reads \"{$steps[ $n ]['title']}: $line\" with a check mark and needs nobody" );
}
$next = $R::next( $calm );
ok( 'good' === $next['state'] && 'All up to date' === $next['head'] && 'Checked 3 hours ago.' === $next['detail'] && 'check' === $next['go'], 'the status line on a calm site: "All up to date", checked 3 hours ago, with Check again' );
ok( "Example 2.1.0, key in the site's config file" === $R::steps( array( 'theme' => array( 'key' => 'config' ) + $calm['theme'] ) + $calm )[3]['line'], 'a key set in the config file says so in plain words, never "saved"' );
ok( array( 'Checked', 'Up to date', 'Up to date', 'Done', 'Done', 'Done' ) === array_values( array_column( $steps, 'word' ) ), 'a step that needs nobody shows one word: Checked, Up to date or Done (Joy, 2026-12-15)' );

// Each thing that needs someone, in the order the status line names them.
$waiting = $R::next( array( 'plugins' => $plugins ) + $calm );
ok( '3 plugins waiting.' === $waiting['head'] && 'Update Optima Core first.' === $waiting['detail'] && 'update:optima-core' === $waiting['go'], 'plugins waiting come first, and the button updates Optima Core first' );
$s2 = $R::steps( array( 'plugins' => $plugins ) + $calm )[2];
ok( '3 waiting' === $s2['line'] && $s2['needs'] && 'warn' === $s2['mark'], 'step 2 reads "3 waiting" and opens on top' );
$theme_ready = $R::next( array( 'theme' => array( 'ready' => '2.1.1' ) + $calm['theme'] ) + $calm );
ok( 'The theme has an update.' === $theme_ready['head'] && '2.1.1 is ready.' === $theme_ready['detail'] && 'theme' === $theme_ready['go'], 'a theme release waiting points to the theme' );
$unread = $R::next( array( 'theme' => array( 'key' => 'unreadable', 'problem' => "The saved key can't be read anymore. Paste it again." ) + $calm['theme'] ) + $calm );
ok( 'bad' === $unread['state'] && 'theme' === $unread['go'], 'a theme key that can\'t be read is red and points to the theme' );
$s3 = $R::steps( array( 'theme' => array( 'key' => 'unreadable', 'problem' => "The saved key can't be read anymore. Paste it again." ) + $calm['theme'] ) + $calm )[3];
ok( "Example 2.1.0, the saved key can't be read anymore. Paste it again" === $s3['line'] && 'bad' === $s3['mark'] && $s3['needs'], 'step 3 names the theme and says to paste the key again' );
$no_repo = $R::steps( array( 'theme' => array( 'self' => false ) + $calm['theme'] ) + $calm )[3];
ok( 'Example 2.1.0, not connected to its repo yet' === $no_repo['line'] && $no_repo['needs'], 'a theme with no Update URI says it is not connected yet' );
$copy = $R::next( array( 'copy' => array( 'used' => true, 'waiting' => 4, 'problems' => 0 ) ) + $calm );
ok( 'Page copy: 4 waiting to apply.' === $copy['head'] && 'copy' === $copy['go'], 'approved copy waiting points to page copy' );
ok( '4 waiting to apply' === $R::steps( array( 'copy' => array( 'used' => true, 'waiting' => 4, 'problems' => 0 ) ) + $calm )[4]['line'], 'step 4 reads "4 waiting to apply"' );
$back = $R::next( array( 'changes' => 2 ) + $calm );
ok( '2 pages edited in WordPress.' === $back['head'] && 'changes' === $back['go'], 'pages edited in WordPress point to step 5' );
$fix = $R::next( array( 'checks' => array( 'ok' => 20, 'look' => 2, 'fix' => 1, 'fix_names' => array( 'Secure connection (HTTPS)' ) ) ) + $calm );
ok( 'bad' === $fix['state'] && 'Fix 1 thing: Secure connection (HTTPS)' === $fix['head'] && '' === $fix['detail'] && 'health' === $fix['go'], 'a check to fix is red and names it in one plain line: "Fix 1 thing: Secure connection (HTTPS)"' );
$s6 = $R::steps( array( 'checks' => array( 'ok' => 20, 'look' => 2, 'fix' => 1, 'fix_names' => array( 'X' ) ) ) + $calm )[6];
ok( '20 ok, 2 to look at, 1 to fix' === $s6['line'] && $s6['needs'] && '' === $s6['word'], 'step 6 adds the fix count, and only a fix opens it (no one-word state when open)' );
$other = $R::next( array( 'other' => array( 'Email' ) ) + $calm );
ok( 'One thing left: Email' === $other['head'] && '' === $other['detail'] && 'other' === $other['go'], 'an Other tool that needs someone is named in one line: "One thing left: Email"' );
$never = $R::next( array( 'ago' => '' ) + $calm );
ok( 'Not checked yet.' === $never['head'] && 'check' === $never['go'] && $R::steps( array( 'ago' => '' ) + $calm )[1]['needs'], 'a site never checked says so and offers the check' );
$offline = $R::next( array( 'offline' => true ) + $calm );
ok( 'Could not reach GitHub.' === $offline['head'] && 'warn' === $offline['state'], 'GitHub out of reach is said plainly, never "up to date"' );

// A site with no approved copy: steps 4 and 5 are off, never a warning.
$unused = $R::steps( array( 'copy' => array( 'used' => false, 'note' => 'no approved copy in this theme yet' ) ) + $calm );
ok( 'no approved copy in this theme yet' === $unused[4]['line'] && 'off' === $unused[4]['mark'] && ! $unused[4]['needs'], 'step 4 says why it is not used, marked off' );
ok( 'not used here' === $unused[5]['line'] && 'off' === $unused[5]['mark'] && ! $unused[5]['needs'], 'step 5 reads "not used here", marked off' );
ok( 'Not used' === $unused[4]['word'] && 'Not used' === $unused[5]['word'], 'a step not used here shows "Not used" when closed' );

// Fix, look or ok (Joy, 2026-12-15): what a staging copy expects, and a row with nothing to do, are ok.
$hidden = array( 'id' => 'search-hidden', 'label' => 'Search engines', 'value' => 'Hidden', 'state' => 'warn', 'note' => 'Right for staging, wrong for a live site.' );
$ai     = array( 'id' => 'ai-hidden', 'label' => 'AI crawlers', 'value' => 'Hidden', 'state' => 'warn', 'note' => 'Right for staging only.' );
ok( 'ok' === $R::grade( $hidden, true ) && 'ok' === $R::grade( $ai, true ), 'on a staging copy, search engines and AI crawlers hidden are ok' );
ok( 'look' === $R::grade( $hidden, false ) && 'look' === $R::grade( $ai, false ), 'on a live site, search engines and AI crawlers hidden are still to look at' );
ok( 'fix' === $R::grade( array( 'id' => 'search-hidden', 'state' => 'bad' ), true ), 'a red row stays a fix, staging or not' );
$host_only = array( 'label' => 'WordPress checks', 'value' => 'All clear', 'state' => 'warn', 'note' => 'For the host, nothing to do here: Page cache; Object cache. Checked 3 hours ago.' );
ok( 'ok' === $R::grade( $host_only ), 'a row whose only words are "For the host, nothing to do here" is ok' );
$mixed = array( 'label' => 'WordPress checks', 'value' => '1 to look at', 'state' => 'warn', 'note' => 'Inactive plugins. Delete them. For the host, nothing to do here: Page cache. Checked 3 hours ago.' );
ok( 'look' === $R::grade( $mixed ), 'a row with something to do besides the host line is still to look at' );
ok( 'ok' === $R::grade( array( 'state' => 'warn', 'host' => true ) ), 'a row marked for the host only is ok' );
$set = array( array( 'label' => 'HTTPS', 'state' => 'bad' ), $hidden, $ai, $host_only, $mixed, array( 'label' => 'PHP', 'state' => 'good' ) );
$on_staging = $R::counts( $set, true );
ok( 1 === $on_staging['fix'] && 1 === $on_staging['look'] && 4 === $on_staging['ok'] && array( 'HTTPS' ) === $on_staging['fix_names'], 'staging counts: 1 to fix, 1 to look at, 4 ok' );
$on_live = $R::counts( $set, false );
ok( 1 === $on_live['fix'] && 3 === $on_live['look'] && 2 === $on_live['ok'], 'live counts: the hidden rows are to look at again (1 fix, 3 look, 2 ok)' );
$g = $R::groups( $set, true );
ok( array( 'HTTPS' ) === array_column( $g['fix'], 'label' ) && array( 'WordPress checks' ) === array_column( $g['look'], 'label' ) && 4 === count( $g['ok'] ), 'groups() sorts the rows into fix, look and ok, in their own order' );

// Optima words only.
$all = $text . implode( ' ', array_column( $steps, 'line' ) ) . implode( ' ', $next );
ok( false === strpos( $all, "\u{2014}" ), 'no em dash anywhere in what the screen or report says' );

echo $fail ? "\n$fail FAILED\n" : "\nAll update report checks passed\n";
exit( $fail ? 1 : 0 );
