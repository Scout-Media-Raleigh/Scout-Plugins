<?php
// Stub harness for Scout Forms Guard beside Recon's forms plugin: the message check leaves
// tracking fields alone, and report_check() answers Recon's recon_gfa_spam_check filter.
// Run: php tools/tests/forms-guard-recon.php
define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
$GLOBALS['t'] = array( 'filters' => array( 'scout_forms_guard_min_seconds' => 0 ), 'blocked' => 0 );
function add_filter( ...$a ) {}
function add_action( ...$a ) {}
function apply_filters( $tag, $value, ...$a ) { return array_key_exists( $tag, $GLOBALS['t']['filters'] ) ? $GLOBALS['t']['filters'][ $tag ] : $value; }
function do_action( ...$a ) { $GLOBALS['t']['blocked']++; }
function home_url() { return 'https://example-law.com/'; }
function wp_parse_url( $u, $c ) { return parse_url( $u, $c ); }
function get_option( $k, $d = false ) { return $d; }
function update_option( ...$a ) {}
function wp_date( $f ) { return gmdate( $f ); }
function wp_salt( $scheme = 'auth' ) { return 'test-salt'; }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function esc_attr( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function plugin_dir_path( $f ) { return dirname( $f ) . '/'; }
function plugin_basename( $f ) { return basename( $f ); }
function register_activation_hook( ...$a ) {}
function is_admin() { return false; }
function rgar( $a, $k, $d = null ) { return ( is_array( $a ) && isset( $a[ $k ] ) ) ? $a[ $k ] : $d; }
require dirname( __DIR__, 2 ) . '/scout-forms-guard/scout-forms-guard.php';
$fail = 0;
function ok( $c, $m ) { global $fail; echo ( $c ? 'PASS ' : 'FAIL ' ) . $m . "\n"; if ( ! $c ) { $fail++; } }
function field( $id, $type ) { $f = new stdClass(); $f->id = $id; $f->type = $type; return $f; }

$real = array( '1' => 'Pat Doe', '2' => 'pat@gmail.com', '3' => 'I was hurt in a crash on I-40. Can you help?' );
$form = array( 'id' => 7, 'fields' => array( field( 1, 'name' ), field( 2, 'email' ), field( 3, 'textarea' ), field( 12, 'hidden' ) ) );
$spam = function ( $extra, $f = null ) use ( $real, $form ) {
	return Scout_Forms_Guard::content_spam( false, null === $f ? $form : $f, $extra + $real );
};

// Recon's fields are numbered 9001 and up and hold where the visitor came from.
ok( false === $spam( array( '9001' => 'chatgpt.com', '9003' => 'AI/LLM Traffic', '9007' => 'https://example-law.com/?utm_source=chatgpt.com' ) ), 'a lead from a ChatGPT link is not spam' );
ok( false === $spam( array( '9001' => 'lawyers.com', '9002' => 'referral' ) ), 'a lead from a directory is not spam' );
ok( false === $spam( array( '9007' => 'https://www.other-domain-of-the-firm.com/contact/' ) ), 'a landing page on another domain is not spam' );
ok( false === $spam( array( '9014' => 'perplexity.ai', '9016' => 'IwAR0abc' ) ), 'first-touch source and a click id are not spam' );
ok( false === $spam( array( '12000' => 'anything.com' ) ), 'every id from 9001 up is left alone' );
ok( false === $spam( array( '12' => 'https://www.google.com/search?q=lawyer' ) ), 'a Hidden field (a referrer kept by the form) is not spam' );
ok( false === $spam( array( '12' => 'utm_source=newsletter.io' ) ), 'a Hidden field with a tagged source is not spam' );
ok( 0 === $GLOBALS['t']['blocked'], 'none of those counted as blocked' );

// What the visitor types is still read.
ok( true === $spam( array( '3' => 'Rank higher, visit cheap-leads.biz' ) ), 'a link in the message is still spam' );
ok( true === $spam( array( '3' => 'Rank higher, visit cheap-leads.biz', '9001' => 'google' ) ), 'a link in the message beside Recon fields is still spam' );
ok( true === $spam( array( '9000' => 'see cheap-leads.biz' ) ), 'field 9000 is not in the range and is read' );
ok( true === $spam( array( '4' => 'see cheap-leads.biz' ) ), 'a field the form does not list is read' );
ok( true === $spam( array( '12' => 'see cheap-leads.biz' ), array( 'id' => 7, 'fields' => array( field( 12, 'text' ) ) ) ), 'the same id as a visible text field is read' );
ok( 5 === $GLOBALS['t']['blocked'], 'each of those counted as blocked' );

// report_check(): the answer to Recon's recon_gfa_spam_check filter.
$submit = function ( $form_id, $honeypot = '' ) {
	$html = Scout_Forms_Guard::inject( '<form></form>', array( 'id' => $form_id ) );
	preg_match( '/name="scout_ts" value="(\d+)"/', $html, $ts );
	preg_match( '/name="scout_sig" value="([0-9a-f]+)"/', $html, $sig );
	$_POST = array( 'scout_hp' => $honeypot, 'scout_ts' => $ts[1], 'scout_sig' => $sig[1] );
	return Scout_Forms_Guard::validate( array( 'is_valid' => true, 'form' => array( 'id' => $form_id, 'fields' => array() ) ) );
};
$pass = array( 'name' => 'Spam protection', 'passed' => true );

ok( null === Scout_Forms_Guard::report_check( null, array(), array( 'id' => 21 ) ), 'no submission this request: no answer' );
ok( true === $submit( 21 )['is_valid'], 'a clean submission passes the checks' );
ok( $pass === Scout_Forms_Guard::report_check( null, array( 'id' => 5 ), array( 'id' => 21 ) ), 'after a pass: reports the check by name, passed true' );
ok( null === Scout_Forms_Guard::report_check( null, array(), array( 'id' => 22 ) ), 'another form in the same request: no answer' );
ok( null === Scout_Forms_Guard::report_check( null, array(), array() ), 'no form id: no answer' );
$other = array( 'name' => 'Another check', 'passed' => false );
ok( $other === Scout_Forms_Guard::report_check( $other, array(), array( 'id' => 22 ) ), 'an earlier answer is passed on when this one has none' );

ok( false === $submit( 23, 'i am a bot' )['is_valid'], 'a filled honeypot fails the checks' );
ok( null === Scout_Forms_Guard::report_check( null, array(), array( 'id' => 23 ) ), 'after a fail: no answer' );

ok( true === $submit( 24 )['is_valid'], 'a pitch that passes the honeypot, token and time trap' );
ok( true === Scout_Forms_Guard::content_spam( false, array( 'id' => 24, 'fields' => array() ), array( '3' => 'Add your site to the search index: domainsubmit.pro' ) ), 'is marked spam by the message check' );
ok( null === Scout_Forms_Guard::report_check( null, array(), array( 'id' => 24 ) ), 'and is not reported as passed' );

$_POST = array();
echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
