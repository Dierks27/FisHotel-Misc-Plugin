<?php
/**
 * Pull today on the Today page (0.46.28.1): on a day with a pull list the
 * FIRST block of the page says how many fish come out of how many tanks for
 * how many boxes, how many are still to pull, and has one button that opens
 * the pull list itself. On a day with nothing to pull there is no block at
 * all. The Systems section answers through apply_filters( 'fishotel_today_pull',
 * null ); without it (switched off, or an older plugin) the page is as before.
 *
 * Run from the plugin root:  php includes/sections/today/tests/pull-block-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/today/class-admin.php';

use FisHotel\Misc\Sections\Today\Admin;
use FisHotel\Misc\Sections\Today\Model;

if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = null ) {
		echo esc_html( $text );
	}
}
if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = null ) {
		echo esc_attr( $text );
	}
}
if ( ! function_exists( '_n' ) ) {
	function _n( $single, $plural, $number, $domain = null ) {
		return 1 === (int) $number ? $single : $plural;
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) {
		return true;
	}
}
defined( 'FISHOTEL_MISC_VERSION' ) || define( 'FISHOTEL_MISC_VERSION', 'test' );

$fh_answer = array(
	'fish'         => 8,
	'tanks'        => 3,
	'boxes'        => 3,
	'left'         => 6,
	'unknown'      => 1,
	'text'         => '8 fish from 3 tanks for 3 boxes',
	'left_text'    => '6 not shipped yet',
	'unknown_text' => '1 fish has no known tank',
	'url'          => 'https://example.test/wp-admin/admin.php?page=fishotel-misc-clean-room&tab=todo#fh-pull-today',
);

echo "1. The block's facts (pure)\n";
check( 'Model::pull_block() is there', method_exists( Model::class, 'pull_block' ) );
if ( method_exists( Model::class, 'pull_block' ) ) {
	$block = Model::pull_block( $fh_answer );
	check(
		'a day with a pull list: the count, still to pull, the fish with no known tank, the link to the list',
		is_array( $block ) && '8 fish from 3 tanks for 3 boxes' === $block['text'] && '6 not shipped yet' === $block['left_text'] && '1 fish has no known tank' === $block['unknown_text'] && $fh_answer['url'] === $block['url'] && false === $block['done'],
		json_encode( $block )
	);
	check( 'every fish pulled: marked done', true === Model::pull_block( array_merge( $fh_answer, array( 'left' => 0, 'left_text' => 'All shipped' ) ) )['done'] );
	foreach ( array( 'no answer' => null, 'not a list' => 'x', 'no fish' => array_merge( $fh_answer, array( 'fish' => 0 ) ), 'no words' => array_merge( $fh_answer, array( 'text' => '' ) ), 'no link' => array_merge( $fh_answer, array( 'url' => '' ) ) ) as $why => $raw ) {
		check( 'nothing to show (' . $why . '): no block', null === Model::pull_block( $raw ) );
	}
	$fh_plain = Model::pull_block( array_merge( $fh_answer, array( 'text' => '<b>8</b>' ) ) );
	check( 'the words are taken as plain text', '<b>8</b>' === $fh_plain['text'] );
}

echo "2. As the page renders it\n";
check( 'Model::PULL_FILTER is the agreed hook', defined( Model::class . '::PULL_FILTER' ) && 'fishotel_today_pull' === Model::PULL_FILTER );

function fh_today_page() {
	$settings     = array();
	$tz           = new DateTimeZone( 'America/Chicago' );
	$data         = array(
		'columns'      => array( 'weather' => true, 'invoice' => true, 'tracking' => true ),
		'blocks'       => array(),
		'plan'         => array( 'ships_today' => true, 'delivery' => '2026-04-02' ),
		'generated_at' => time(),
		'cached'       => false,
		'lookahead'    => 21,
		'today'        => '2026-04-01',
		'counts'       => array(),
	);
	$header       = 'Today, Wed Apr 1 — ship day for Thu Apr 2 delivery';
	$weather_on   = false;
	$ship_day_url = '';
	$can_settings = true;
	ob_start();
	include FISHOTEL_MISC_PATH . 'includes/sections/today/views/page.php';
	return (string) ob_get_clean();
}

if ( defined( Model::class . '::PULL_FILTER' ) ) {
	$GLOBALS['fh_test_pull'] = $fh_answer;
	add_filter( Model::PULL_FILTER, static function ( $value ) {
		return null !== $value ? $value : $GLOBALS['fh_test_pull'];
	} );
}
$html    = fh_today_page();
$pull_at = strpos( $html, 'fh-today-pull' );
$hero_at = strpos( $html, 'fh-today-hero' );
$tabs_at = strpos( $html, 'fh-today-tabs' );
check( 'the page has the Pull today block', false !== $pull_at );
check( '… as the first block: under the tabs, above the day\'s headline and everything else', false !== $pull_at && false !== $hero_at && $tabs_at < $pull_at && $pull_at < $hero_at, 'pull ' . var_export( $pull_at, true ) . ', headline ' . var_export( $hero_at, true ) );
check( '… titled Take out today, as the list it opens is headed on the To do tab (0.46.30\'s words)', false !== strpos( $html, '>Take out today<' ) && false === strpos( $html, 'Pull today' ) );
check( '… with the count', false !== strpos( $html, '8 fish from 3 tanks for 3 boxes' ) );
check( '… how many are not shipped yet', false !== strpos( $html, '6 not shipped yet' ) );
check( '… the fish with no known tank', false !== strpos( $html, '1 fish has no known tank' ) );
check( '… and ONE button, straight to the list', 1 === substr_count( $html, 'fh-today-pull__open' ) && false !== strpos( $html, 'href="https://example.test/wp-admin/admin.php?page=fishotel-misc-clean-room&tab=todo#fh-pull-today"' ) );
check( '… that says what it does', false !== strpos( $html, 'Open the list' ) );
check( '… its words name no "pull list", no Clean Room and no "release"', ! preg_match( '/pull list|Clean Room|releas/i', (string) substr( $html, (int) $pull_at, (int) strpos( $html, '</section>', (int) $pull_at ) - (int) $pull_at ) ) );

$GLOBALS['fh_test_pull'] = null;
$html = fh_today_page();
check( 'a day with nothing to pull: no block, no empty box', false === strpos( $html, 'fh-today-pull' ) );

$GLOBALS['fh_test_pull'] = 'not an answer';
$html = fh_today_page();
check( 'an answer the page cannot read: no block', false === strpos( $html, 'fh-today-pull' ) );

$fh_breaks = static function ( $value ) {
	throw new \RuntimeException( 'the Clean Room broke' );
};
add_filter( Model::PULL_FILTER, $fh_breaks );
check( 'the Clean Room breaks while answering: no block, never an error for the Today page', null === Admin::pull_block() );
$GLOBALS['fh_filters'][ Model::PULL_FILTER ] = array_slice( $GLOBALS['fh_filters'][ Model::PULL_FILTER ], 0, -1 );
$html = fh_today_page();
check( 'an answer the page cannot read: no block, and the page still renders', false === strpos( $html, 'fh-today-pull' ) && false !== strpos( $html, 'fh-today-hero' ) );

fh_finish();
