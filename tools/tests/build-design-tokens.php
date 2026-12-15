<?php
// Optima Build: the design tokens print font names CSS can read (0.7.11.12).
// esc_html() turned 'Gotham' into &#039;Gotham&#039; inside <style>, so every
// site fell back to a serif font. No WordPress needed:
//   php tools/tests/build-design-tokens.php
define( 'ABSPATH', __DIR__ . '/' );
function add_action() {}
function add_filter() {}
function apply_filters( $tag, $value, ...$rest ) { return $value; }
function sanitize_hex_color( $c ) { return preg_match( '/^#[0-9a-fA-F]{3,6}$/', $c ) ? $c : ''; }
function absint( $n ) { return abs( (int) $n ); }
function __( $s ) { return $s; }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', $k ) ); }
function trailingslashit( $p ) { return rtrim( $p, '/' ) . '/'; }
function get_transient( $k ) { return false; }
function set_transient( $k, $v, $t ) { return true; }
define( 'DAY_IN_SECONDS', 86400 );
$GLOBALS['t_dir'] = sys_get_temp_dir() . '/optima-design-test-' . getmypid();
@mkdir( $GLOBALS['t_dir'] );
file_put_contents( $GLOBALS['t_dir'] . '/DESIGN.md', "# Design\n\n```json optima-design\n" . '{"color":{"ink":"#14244A"},"font":{"display":"Gotham","body":"Gotham","mono":"Gotham"}}' . "\n```\n" );
function get_stylesheet_directory() { return $GLOBALS['t_dir']; }
function get_template_directory() { return $GLOBALS['t_dir']; }
require dirname( __DIR__, 2 ) . '/optima-build/includes/class-optima-hub-design.php';

$fail = 0;
function ok( $cond, $msg ) {
	global $fail;
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $msg . "\n";
	$fail += $cond ? 0 : 1;
}
ob_start();
Optima_Hub_Design::print_vars();
$out = (string) ob_get_clean();
ok( false === strpos( $out, '&#039;' ) && false === strpos( $out, '&quot;' ), 'no HTML entities inside the style tag' );
ok( 1 === substr_count( $out, '<style' ) && 1 === substr_count( $out, '</style>' ), 'one style tag, nothing can close it early' );
ok( false !== strpos( $out, "--optima-font-body:'Gotham', system-ui, sans-serif;" ), 'the body font is the quoted name with its fallback' );
ok( false !== strpos( $out, '--optima-ink:#14244A;' ), 'colors still print' );
@unlink( $GLOBALS['t_dir'] . '/DESIGN.md' );
@rmdir( $GLOBALS['t_dir'] );
echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
