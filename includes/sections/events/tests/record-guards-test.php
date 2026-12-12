<?php
/**
 * The record stays true and every guard is proven:
 *   - "Clear all scores" after a reopen keeps the scores played since then
 *   - Remove after closing also takes the name off the record and winners
 *   - every write of a drawing holds the drawing's lock (spin, Save
 *     entrants, Pick another winner, Start a new drawing)
 *   - a round's token is claimed by its delete (two posts racing: one wins)
 *   - the admin buttons need the capability and the nonce
 *   - a winner the history never got (the old plugin spun) is added to the
 *     record, and "Pick another winner" never rewrites an earlier reason
 *   - a drawing added on the screen shows its own words, not the built-in
 *     drawing's holiday words
 *   - a new drawing cannot take a short name stored data already uses
 *   - the same name in other capitals is one person on the wheel
 *   - an empty wheel is not listed as open
 *   - the Giveaways page and a page with the shortcode are not cached
 *   - names are cut to 24 characters; titles are escaped on the game page
 *   - switched off, the section's rules are flushed away once; while the
 *     old plugin runs again, its rules are flushed in without ours
 *
 * Run from the plugin root:  php includes/sections/events/tests/record-guards-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-events.php';
\FisHotel\Misc\Sections\Events\Events::load();
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-admin.php';

use FisHotel\Misc\Sections\Events\Admin;
use FisHotel\Misc\Sections\Events\Api;
use FisHotel\Misc\Sections\Events\Catalog;
use FisHotel\Misc\Sections\Events\Events;
use FisHotel\Misc\Sections\Events\Giveaways;
use FisHotel\Misc\Sections\Events\Pages;
use FisHotel\Misc\Sections\Events\Store;
use FisHotel\Misc\Sections\Events\Wheel;

global $wpdb;
$wpdb->create_scores_table();
$fh_add = function ( $slug, $name, $score ) use ( $wpdb ) {
	$wpdb->insert( 'wp_fhe_scores', array( 'event' => $slug, 'name' => $name, 'score' => $score, 'ip_hash' => str_repeat( 'b', 64 ), 'created' => '2026-12-10 10:00:00' ) );
};
$fh_names = function ( array $rows ) {
	return array_column( $rows, 'name' );
};

echo "1. Clear all scores after close, reopen and more play\n";
$fh_add( 'frenzy', 'ReefDad42', 900 );
Store::close_game( 'frenzy' );
Store::reopen_game( 'frenzy' );
$fh_add( 'frenzy', 'LateLionfish', 1200 );
$fh_id   = Store::start_over_game( 'frenzy' );
$fh_item = Store::archive_item( (string) $fh_id );
check( 'the archive keeps the standings as they were at the reset (rounds after the reopen included)', $fh_item && array( 'LateLionfish', 'ReefDad42' ) === $fh_names( $fh_item['standings'] ), $fh_item ? json_encode( $fh_item['standings'] ) : 'no archive' );
check( '… and counts both players', $fh_item && 2 === (int) $fh_item['people'] );
$fh_add( 'frenzy', 'GobyGal', 400 );
Store::close_game( 'frenzy' );
$fh_id   = Store::start_over_game( 'frenzy' );
$fh_item = Store::archive_item( (string) $fh_id );
check( 'while closed, the archive is the closed record', $fh_item && array( 'GobyGal' ) === $fh_names( $fh_item['standings'] ) && '' !== $fh_item['closed_at'] );

echo "2. Remove after closing\n";
$fh_add( 'frenzy', 'Cheater', 9999 );
$fh_add( 'frenzy', 'Honest', 800 );
Store::close_game( 'frenzy' );
Store::mark_winners( 'frenzy', array( 'Cheater' ), 'Top score' );
Store::delete_name( 'frenzy', 'Cheater' );
$fh_rec = Store::record( 'frenzy' );
check( 'the removed name leaves the final standings', array( 'Honest' ) === $fh_names( $fh_rec['standings'] ), json_encode( $fh_rec['standings'] ) );
check( '… and the winners', array() === $fh_rec['winners'] );
check( '… the player count follows', 1 === (int) $fh_rec['players'] );
check( '… the date closed and the how-line stay', '' !== $fh_rec['closed_at'] && 'Top score' === $fh_rec['how'] );
check( 'the public record page no longer lists it', false === strpos( (string) Pages::record_html( 'frenzy' ), 'Cheater' ) );
Store::start_over_game( 'frenzy' );
Store::reopen_game( 'frenzy' );

echo "3. Every write of a drawing holds the drawing's lock\n";
$GLOBALS['fh_wheel_writes'] = array();
Store::save_entries( 'finale', "ReefDad42, 2\nGobyGal" );
Store::spin( 'finale' );
Store::pick_another( 'finale', 'did not claim' );
Store::start_new_drawing( 'finale' );
check( 'four writes, each made while the lock was held', array( true, true, true, true ) === $GLOBALS['fh_wheel_writes'], json_encode( $GLOBALS['fh_wheel_writes'] ) );
check( '… and the lock is given back', empty( $GLOBALS['fh_lock_held'] ) );

echo "4. A round's token, two posts racing\n";
$GLOBALS['fh_transients']['fhe_tok_racer'] = array( 'e' => 'frenzy', 't' => microtime( true ) - 60 );
$GLOBALS['fh_transient_race']['fhe_tok_racer'] = true; // The other post deleted it first.
check( 'the post whose delete removed nothing loses', false === Api::claim_token( 'racer', 'frenzy' ) );
$r = Api::submit( fh_req( 'frenzy', array( 'token' => 'racer', 'name' => 'RaceTwin', 'score' => 10 ) ) );
check( '… and its score is not saved', 'fhe_token' === ( is_wp_error( $r ) ? $r->get_error_code() : '' ) && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_fhe_scores WHERE name = 'RaceTwin'" ) );
unset( $GLOBALS['fh_transient_race']['fhe_tok_racer'] );

echo "5. Names: 24 characters\n";
check( 'a long name is cut to 24 characters', 24 === strlen( Wheel::clean_name( str_repeat( 'ab', 30 ) ) ) );
$GLOBALS['fh_transients']['fhe_tok_long'] = array( 'e' => 'frenzy', 't' => microtime( true ) - 60 );
Api::submit( fh_req( 'frenzy', array( 'token' => 'long', 'name' => str_repeat( 'Z', 40 ), 'score' => 5 ) ) );
check( '… also when a round is saved', str_repeat( 'Z', 24 ) === (string) $wpdb->get_var( "SELECT name FROM wp_fhe_scores WHERE score = 5" ) );

echo "6. The admin buttons: capability and nonce\n";
$fh_post = function ( array $p, $nonce ) {
	$_POST    = $p;
	$_REQUEST = $p + ( null === $nonce ? array() : array( '_wpnonce' => $nonce ) );
	try {
		Admin::handle();
	} catch ( Fh_Stop $e ) {
		return $e->getMessage();
	}
	return 'no stop';
};
update_option( 'fhe_wheel_finale', array( 'entries' => array( array( 'name' => 'KeepMe', 'entries' => 1 ) ), 'result' => null, 'history' => array() ) );
$GLOBALS['fh_caps'] = array();
$fh_out = $fh_post( array( 'event' => 'finale', 'do' => 'wheel_save', 'entries' => 'Intruder' ), 'nonce-' . Admin::ACTION );
check( 'without manage_options: refused, nothing changed', 0 === strpos( $fh_out, 'die:' ) && 'KeepMe' === Store::wheel( 'finale' )['entries'][0]['name'], $fh_out );
$GLOBALS['fh_caps'] = array( 'manage_options' );
$fh_out = $fh_post( array( 'event' => 'finale', 'do' => 'wheel_save', 'entries' => 'Intruder' ), 'forged' );
check( 'with a wrong nonce: refused, nothing changed', 'die: bad nonce' === $fh_out && 'KeepMe' === Store::wheel( 'finale' )['entries'][0]['name'], $fh_out );
$fh_out = $fh_post( array( 'event' => 'finale', 'do' => 'wheel_save', 'entries' => 'Intruder' ), null );
check( 'with no nonce: refused', 'die: bad nonce' === $fh_out );
$fh_out = $fh_post( array( 'event' => 'finale', 'do' => 'wheel_save', 'entries' => 'CoralCathy' ), 'nonce-' . Admin::ACTION );
check( 'the owner with the nonce: saved', 0 === strpos( $fh_out, 'redirect:' ) && 'CoralCathy' === Store::wheel( 'finale' )['entries'][0]['name'], $fh_out );

echo "7. A winner the history never got (the old plugin spun)\n";
$fh_w = Wheel::normalize(
	array(
		'entries' => array( array( 'name' => 'Ann', 'entries' => 1 ), array( 'name' => 'Bob', 'entries' => 1 ), array( 'name' => 'Cy', 'entries' => 1 ) ),
		'result'  => array( 'winner' => 'Bob', 'total' => 3, 'time' => '2026-12-20 19:00:00' ),
		'history' => array( array( 'winner' => 'Ann', 'total' => 3, 'time' => '2026-12-16 20:34:00', 'reason' => 'did not claim' ) ),
	)
);
check( 'it is added to the record as the next line', 2 === count( $fh_w['history'] ) && 'Bob' === $fh_w['history'][1]['winner'] && '2026-12-20 19:00:00' === $fh_w['history'][1]['time'] );
check( '… the earlier reason untouched', 'did not claim' === $fh_w['history'][0]['reason'] );
check( '… so the standing winner is not drawn again', array( 'Cy' ) === array_column( Wheel::eligible( $fh_w ), 'name' ) );
$fh_r = Wheel::set_aside( $fh_w, 'second no-show', '2026-12-22 10:00:00', 'Shop Owner' );
check( 'Pick another winner marks the standing winner, not the earlier line', '' === $fh_r['error'] && 'did not claim' === $fh_r['wheel']['history'][0]['reason'] && 'second no-show' === $fh_r['wheel']['history'][1]['reason'] );
$fh_w2 = Wheel::normalize(
	array(
		'entries' => array( array( 'name' => 'Ann', 'entries' => 1 ), array( 'name' => 'Bob', 'entries' => 1 ) ),
		'result'  => array( 'winner' => 'Ann', 'total' => 2, 'time' => '2026-12-21 19:00:00' ),
		'history' => array( array( 'winner' => 'Ann', 'total' => 2, 'time' => '2026-12-16 20:34:00', 'reason' => 'did not claim' ) ),
	)
);
check( 'the same person drawn again by the old plugin is a new line too', 2 === count( $fh_w2['history'] ) && '' === $fh_w2['history'][1]['reason'] );
$fh_w3 = Wheel::normalize(
	array(
		'entries' => array( array( 'name' => 'Ann', 'entries' => 1 ) ),
		'result'  => array( 'winner' => 'Ann', 'total' => 1, 'time' => '2026-12-16 20:34:00' ),
		'history' => array( array( 'winner' => 'Ann', 'total' => 1, 'time' => '2026-12-16 20:34:00' ) ),
	)
);
check( 'a winner already on record is not added twice', 1 === count( $fh_w3['history'] ) );
$fh_bad = array( 'entries' => $fh_w3['entries'], 'result' => $fh_w3['result'], 'history' => array( array( 'winner' => 'Ann', 'total' => 1, 'time' => 'x', 'reason' => 'gone' ) ) );
$fh_r   = Wheel::set_aside( $fh_bad, 'again', 'now', 'Shop Owner' );
check( 'a line that already has a reason is never rewritten', 'fhe_no_winner' === $fh_r['error'] || 'gone' === $fh_r['wheel']['history'][0]['reason'] );

echo "8. A drawing added on the screen shows its own words\n";
// The series' last words, as the old plugin's built-in pages print them (read from the catalog, not repeated here).
$fh_series = trim( (string) strstr( Catalog::series(), ' ' ) );
$fh_wheel = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/events/games/wheel.html' );
Catalog::add_drawing( 'Spring Coral Drawing', 'Frag pack', 'spring-coral' );
$GLOBALS['fh_caps'] = array();
$fh_page = Pages::fill( $fh_wheel, 'spring-coral', Catalog::get( 'spring-coral' ) );
check( 'its title is on the page', false !== strpos( $fh_page, 'FisHotel<small>Spring Coral Drawing</small>' ) );
check( 'no holiday words, no Dec 22, no Grand Finale', false === strpos( $fh_page, 'Grand Finale' ) && false === strpos( $fh_page, 'Dec 22' ) && false === strpos( $fh_page, 'Happy holidays' ) && false === strpos( $fh_page, $fh_series ) && false !== strpos( $fh_page, 'Congratulations!' ) );
check( 'every placeholder filled', false === strpos( $fh_page, '__FHE_' ) );
$fh_fin = Pages::fill( $fh_wheel, 'finale', Catalog::get( 'finale' ) );
check( 'the built-in drawing keeps its words', false !== strpos( $fh_fin, $fh_series . ' · Grand Finale' ) && false !== strpos( $fh_fin, 'The wheel spins live on Dec 22.' ) && false !== strpos( $fh_fin, 'Happy holidays!' ) && false !== strpos( $fh_fin, $fh_series . ' winner' ) );
add_filter(
	'fhe_events',
	function ( $all ) {
		$all['evil'] = array( 'title' => '<script>x()</script>', 'type' => 'wheel', 'file' => 'wheel.html', 'prize' => '<b>p</b>' );
		return $all;
	}
);
$fh_evil = Pages::fill( $fh_wheel, 'evil', Catalog::get( 'evil' ) ) . Pages::fill( (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/events/games/frenzy.html' ), 'evil', Catalog::get( 'evil' ) );
check( 'a title and prize are escaped on both game pages', false === strpos( $fh_evil, '<script>x()' ) && false === strpos( $fh_evil, '<b>p</b>' ) && false !== strpos( $fh_evil, '&lt;script&gt;' ) );

echo "9. A new drawing cannot take a short name stored data uses\n";
$fh_add( 'xmas-2025', 'OldTimer', 1200 );
update_option( 'fhe_wheel_summer-2025', array( 'entries' => array( array( 'name' => 'Old', 'entries' => 1 ) ), 'result' => null ) );
check( 'a slug in the scores table: refused', 'fhe_slug_taken' === Catalog::add_drawing( 'Xmas', '', 'xmas-2025' )['error'] );
check( 'a slug with a stored wheel: refused', 'fhe_slug_taken' === Catalog::add_drawing( 'Summer', '', 'summer-2025' )['error'] );
check( '… so both stay on the "no event uses" lists', array( 'xmas-2025' ) === array_column( Store::unclaimed_slugs(), 'event' ) && array( 'summer-2025' ) === array_keys( Store::unclaimed_wheels() ) );

echo "10. The same name in other capitals is one person\n";
$fh_e = Wheel::parse_entries( "ReefDad42, 3\nreefdad42, 9\nGobyGal" );
check( 'added up under the first spelling, still at most 10', array( array( 'name' => 'ReefDad42', 'entries' => 10 ), array( 'name' => 'GobyGal', 'entries' => 1 ) ) === $fh_e, json_encode( $fh_e ) );

echo "11. An empty wheel is not listed as open\n";
update_option( 'fhe_wheel_finale', array( 'entries' => array(), 'result' => null, 'history' => array() ) );
$fh_open = array_column( Giveaways::groups( Giveaways::cards() )['open'], 'key' );
check( 'the emptied finale is not under Open now', ! in_array( 'finale', $fh_open, true ), json_encode( $fh_open ) );
update_option( 'fhe_wheel_finale', array( 'entries' => array( array( 'name' => 'Ann', 'entries' => 1 ) ), 'result' => null, 'history' => array() ) );
check( '… with entrants it is', in_array( 'finale', array_column( Giveaways::groups( Giveaways::cards() )['open'], 'key' ), true ) );
$fh_add( 'frenzy', 'ReefDad42', 700 );
$fh_add( 'frenzy', 'GobyGal', 600 );
Store::close_game( 'frenzy' );
$fh_list = Pages::list_html();
check( 'a game card counts players', 1 === preg_match( '/\d+ players/', $fh_list ) && 0 === preg_match( '/Game<\/p>(?:(?!<\/article>).)*people entered/s', $fh_list ) );

echo "12. Not cached\n";
$GLOBALS['fh_nocache'] = 0;
$GLOBALS['wp_query']   = new class() {
	public $is_404 = false;
	public $is_home = false;
	public function set_404() {
		$this->is_404 = true;
	}
};
$GLOBALS['fh_qv'] = array( 'fhe_giveaways' => 'list' );
function get_header() {
	throw new Fh_Stop( 'header' );
}
function get_bloginfo( $k = '' ) {
	return 'The FisHotel';
}
try {
	Pages::serve();
} catch ( Fh_Stop $e ) {
	unset( $e );
}
check( '/giveaways/ sends no-cache headers', $GLOBALS['fh_nocache'] > 0 );
$GLOBALS['fh_qv']      = array();
$GLOBALS['fh_nocache'] = 0;
$GLOBALS['fh_post']    = (object) array( 'post_content' => 'Our winners: [fishotel_giveaways]' );
Pages::serve();
check( 'a page holding [fishotel_giveaways] sends them too', $GLOBALS['fh_nocache'] > 0 );
$GLOBALS['fh_nocache'] = 0;
$GLOBALS['fh_post']    = (object) array( 'post_content' => 'An ordinary page' );
Pages::serve();
check( '… an ordinary page does not', 0 === $GLOBALS['fh_nocache'] );
unset( $GLOBALS['fh_post'] );

echo "13. The rewrite rules when the section is switched off, or the old plugin returns\n";
update_option( Events::RULES_OPTION, Events::RULES_VERSION );
$GLOBALS['fh_hooks']   = array();
$GLOBALS['fh_flushes'] = 0;
$GLOBALS['fh_is_admin'] = true;
Events::boot_disabled();
do_action( 'admin_init' );
check( 'switched off: the rules are flushed once and the marker removed', 1 === $GLOBALS['fh_flushes'] && false === get_option( Events::RULES_OPTION ) );
$GLOBALS['fh_hooks'] = array();
Events::boot_disabled();
do_action( 'admin_init' );
check( '… not again on the next load', 1 === $GLOBALS['fh_flushes'] );
update_option( Events::RULES_OPTION, Events::RULES_VERSION );
$GLOBALS['fh_hooks'] = array();
Events::forget_rules();
check( 'the old plugin back: its rules are flushed in once without ours', 2 === $GLOBALS['fh_flushes'] && 'old' === get_option( Events::RULES_OPTION ) );
Events::forget_rules();
check( '… not again', 2 === $GLOBALS['fh_flushes'] );
$GLOBALS['fh_hooks'] = array();
$wpdb->queries       = array();
update_option( Events::RULES_OPTION, Events::RULES_VERSION );
Events::admin_init();
check( 'an ordinary admin load asks the database nothing about the table', 0 === count( preg_grep( '/^SHOW TABLES/', $wpdb->queries ) ) );

echo "14. The Events screen in words\n";
update_option( 'fhe_wheel_finale', array( 'entries' => array( array( 'name' => 'SoloSam', 'entries' => 1 ) ), 'result' => array( 'winner' => 'SoloSam', 'total' => 1, 'time' => '2026-12-16 20:34:00' ) ) );
$GLOBALS['fh_caps'] = array( 'manage_options' );
$_GET               = array( 'tab' => 'games' ); // The wheel cards are on the Games and drawings tab (the Events tab is the default since the owner's Events screen).
ob_start();
Admin::render_page();
$fh_screen = ob_get_clean();
check( 'one entry is "1 entry", not "1 entries"', false !== strpos( $fh_screen, 'from 1 entry)' ) && false === strpos( $fh_screen, '1 entries' ) );

fh_finish();
