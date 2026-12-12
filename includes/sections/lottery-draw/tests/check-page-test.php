<?php
/**
 * The draw checker's PHP side: the shortcode, where its scripts load, the
 * page it prints, and the admin screen's list reader held to the same
 * fixture as the checker's (entry-lists.json).
 *
 * Run from the plugin root:
 *   php includes/sections/lottery-draw/tests/check-page-test.php
 *
 * @package FisHotel\Misc\Sections\Lottery_Draw
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Lottery_Draw\Frontend;
use FisHotel\Misc\Sections\Lottery_Draw\Store;

$GLOBALS['fh_test_shortcodes'] = array();
$GLOBALS['fh_test_scripts']    = array();
$GLOBALS['fh_test_styles']     = array();
$GLOBALS['fh_test_post']       = null;
$GLOBALS['fh_test_singular']   = false;

function add_shortcode( $tag, $callback ) {
	$GLOBALS['fh_test_shortcodes'][ $tag ] = $callback;
}

function add_filter( ...$args ) {
}

function add_action( ...$args ) {
}

function is_singular( $type = '' ) {
	return '' === $type ? $GLOBALS['fh_test_singular'] : false;
}

function get_post() {
	return $GLOBALS['fh_test_post'];
}

function has_shortcode( $content, $tag ) {
	return 1 === preg_match( '/\\[' . preg_quote( $tag, '/' ) . '[\\s\\]\\/]/', $content );
}

function wp_enqueue_style( $handle, ...$args ) {
	$GLOBALS['fh_test_styles'][] = $handle;
}

function wp_enqueue_script( $handle, ...$args ) {
	$GLOBALS['fh_test_scripts'][] = $handle;
}

function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_html_e( $text, $domain = null ) {
	echo esc_html( $text );
}

function esc_attr_e( $text, $domain = null ) {
	echo esc_attr( $text );
}

require_once FISHOTEL_MISC_PATH . 'includes/sections/lottery-draw/class-frontend.php';

$failures = 0;
$checks   = 0;

function check( $label, $condition, $detail = '' ) {
	global $failures, $checks;
	$checks++;

	if ( $condition ) {
		echo "  ok   $label\n";
		return;
	}

	$failures++;
	echo "  FAIL $label" . ( '' !== $detail ? "\n       $detail" : '' ) . "\n";
}

$fixture = json_decode( file_get_contents( __DIR__ . '/entry-lists.json' ), true );

// --- The admin screen reads the shared lists as the fixture says -------------

foreach ( $fixture['sanitize'] as $case ) {
	check( 'the test copy of sanitize_text_field matches WordPress for ' . json_encode( $case['in'], JSON_UNESCAPED_UNICODE ), sanitize_text_field( $case['in'] ) === $case['out'],
		json_encode( sanitize_text_field( $case['in'] ), JSON_UNESCAPED_UNICODE ) );
}

foreach ( $fixture['cases'] as $case ) {
	$got = Store::parse_entrants( $case['text'] );
	check( 'admin screen reads "' . $case['label'] . '" as the fixture says', $got === $case['admin'],
		json_encode( $got, JSON_UNESCAPED_UNICODE ) );
}

// --- The shortcode is registered by the section ------------------------------

$frontend = new Frontend();
$frontend->init();
check( '[fishotel_draw_check] is registered when the section starts', isset( $GLOBALS['fh_test_shortcodes']['fishotel_draw_check'] ) );
check( '[fishotel_draw] is still registered', isset( $GLOBALS['fh_test_shortcodes']['fishotel_draw'] ) );

// --- Its scripts load only where it is used -----------------------------------

$GLOBALS['fh_test_singular'] = true;
$GLOBALS['fh_test_post']     = (object) array( 'post_content' => 'An ordinary page about tangs.' );
$frontend->maybe_enqueue_early();
check( 'an ordinary page loads none of the checker\'s files', array() === $GLOBALS['fh_test_scripts'] && array() === $GLOBALS['fh_test_styles'] );

$GLOBALS['fh_test_singular'] = false;
$GLOBALS['fh_test_post']     = (object) array( 'post_content' => '[fishotel_draw_check]' );
$frontend->maybe_enqueue_early();
check( 'a list of posts (not one page) loads none of the checker\'s files', array() === $GLOBALS['fh_test_scripts'] );

$GLOBALS['fh_test_singular'] = true;
$frontend->maybe_enqueue_early();
check( 'the checker page loads draw.js and draw-check.js',
	in_array( 'fishotel-draw-core', $GLOBALS['fh_test_scripts'], true ) && in_array( 'fishotel-draw-check', $GLOBALS['fh_test_scripts'], true ) );
check( 'the checker page does not load the published-draw verifier', ! in_array( 'fishotel-lottery-public', $GLOBALS['fh_test_scripts'], true ) );

// --- The page it prints -------------------------------------------------------

$html = $frontend->render_check();
check( 'the page has every box the script looks for', 9 === preg_match_all( '/data-fh-role="(form|seed|new-seed|name|winners|once|entries|result|live)"/', $html ) );
check( 'the form has no action and its boxes no name, so nothing can be sent', false === strpos( $html, 'action=' ) && false === strpos( $html, ' name=' ) && false === stripos( $html, 'method=' ) );
check( 'only the short spoken line is a live region, not the whole result', 1 === substr_count( $html, 'aria-live' ) && 1 === preg_match( '/data-fh-role="live"[^>]*aria-live|aria-live[^>]*data-fh-role="live"/', $html ) );
check( 'the page says what a fair seed is', false !== strpos( $html, 'nobody can know until entries close' ) );
check( 'the page no longer says a seed posted early makes a draw fair', false === strpos( $html, 'cannot have been picked to favour anyone' ) );
check( 'the page says a check link stays in the browser', false !== strpos( $html, 'after the # sign' ) );
check( 'the page explains "x2" the admin screen\'s way', false !== strpos( $html, 'x2' ) && false === strpos( $html, 'Numbers, bullets and @ at the start of a line are ignored' ) );
$second = $frontend->render_check();
check( 'two checkers on one page get different ids', 1 === preg_match( '/id="([^"]+)"/', $html, $a ) && 1 === preg_match( '/id="([^"]+)"/', $second, $b ) && $a[1] !== $b[1] );

$view = file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/lottery-draw/views/check.php' );
preg_match_all( '/<\?php\s+echo\s+([^;]+);/', $view, $echoes );
$unescaped = array_filter(
	$echoes[1],
	function ( $expr ) {
		return 0 !== strpos( trim( $expr ), 'esc_attr(' ) && 0 !== strpos( trim( $expr ), 'esc_html(' );
	}
);
check( 'views/check.php prints nothing without escaping it', array() === array_values( $unescaped ), implode( ' | ', $unescaped ) );
check( 'views/check.php reads nothing from the request', ! preg_match( '/\$_(GET|POST|REQUEST|SERVER|COOKIE)/', $view ) );

echo "\n";
if ( $failures ) {
	echo "$failures of $checks checks FAILED\n";
	exit( 1 );
}
echo "All $checks checks passed\n";
