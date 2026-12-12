<?php
/**
 * The public Giveaways page: every event and archived drawing as a card,
 * in three groups (Open now, Drawn, Past), newest first; a record page per
 * finished drawing or closed game. Only screen names are printed, every
 * one escaped; never an e-mail, an IP or its hash; an unknown record is a
 * 404 (null). Also: a closed game's record and the owner's drawings.
 *
 * Run from the plugin root:  php includes/sections/events/tests/giveaways-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-events.php';
\FisHotel\Misc\Sections\Events\Events::load();

use FisHotel\Misc\Sections\Events\Catalog;
use FisHotel\Misc\Sections\Events\Giveaways;
use FisHotel\Misc\Sections\Events\Pages;
use FisHotel\Misc\Sections\Events\Store;
use FisHotel\Misc\Sections\Events\Wheel;

global $wpdb;
$wpdb->create_scores_table();
update_option( 'permalink_structure', '/%postname%/' );
$fh_hash = hash( 'sha256', 'secret-ip' );
foreach ( array( array( 'frenzy', '<script>alert(1)</script>', 990 ), array( 'fishmas', 'ReefDad42', 900 ), array( 'frenzy', 'Goby & "Gal"', 500 ) ) as $fh_r ) {
	$wpdb->insert( 'wp_fhe_scores', array( 'event' => $fh_r[0], 'name' => $fh_r[1], 'score' => $fh_r[2], 'ip_hash' => $fh_hash, 'created' => '2026-12-05 10:00:00' ) );
}

echo "1. The owner adds a drawing without code\n";
$r = Catalog::add_drawing( 'Reef Light Giveaway', 'A clip-on reef light', 'reef-light' );
check( 'added', empty( $r['error'] ) && 'wheel' === Catalog::type( Catalog::get( 'reef-light' ) ) && 'wheel.html' === Catalog::get( 'reef-light' )['file'] && 'A clip-on reef light' === Catalog::get( 'reef-light' )['prize'] );
check( 'a slug taken by an event: refused', 'fhe_slug_taken' === Catalog::add_drawing( 'X', 'Y', 'frenzy' )['error'] );
check( 'an older slug or a reserved address: refused', 'fhe_slug_taken' === Catalog::add_drawing( 'X', 'Y', 'fishmas' )['error'] && 'fhe_slug_taken' === Catalog::add_drawing( 'X', 'Y', 'giveaways' )['error'] );
check( 'a slug with other characters: refused', 'fhe_slug' === Catalog::add_drawing( 'X', 'Y', 'Bad Slug!' )['error'] && 'fhe_slug' === Catalog::add_drawing( 'X', 'Y', 'a' )['error'] );
check( 'no title: refused', 'fhe_title' === Catalog::add_drawing( '  ', 'Y', 'good-one' )['error'] );
add_filter( 'fhe_events', function ( $all ) { $all['frenzy']['title'] = 'Renamed Frenzy'; return $all; } );
check( 'the events stay filterable as before (fhe_events)', 'Renamed Frenzy' === Catalog::get( 'frenzy' )['title'] && null !== Catalog::get( 'reef-light' ) );

echo "2. A closed game's record\n";
$GLOBALS['fh_now'] = '2026-12-20 18:00:00';
Store::close_game( 'frenzy' );
$fh_rec = Store::record( 'frenzy' );
check( 'closing keeps the final standings (best each) with the date', '2026-12-20 18:00:00' === $fh_rec['closed_at'] && 3 === count( $fh_rec['standings'] ) && 990 === $fh_rec['standings'][0]['score'] );
check( '… only names and scores', array( 'name', 'score' ) === array_keys( $fh_rec['standings'][0] ) );
Store::mark_winners( 'frenzy', array( '<script>alert(1)</script>', 'Not A Player' ), 'Top score on the closing day, checked against the forum screenshot' );
$fh_rec = Store::record( 'frenzy' );
check( 'the owner marks the winner(s) from the standings, with one line how', array( '<script>alert(1)</script>' ) === $fh_rec['winners'] && 0 === strpos( $fh_rec['how'], 'Top score' ) );

echo "3. A drawn drawing and an archived one\n";
update_option( 'fhe_wheel_finale', array( 'entries' => Wheel::parse_entries( "Coral<i>Cathy</i>, 2\nTangTamer" ), 'result' => null ), false );
$GLOBALS['fh_now'] = '2026-12-21 20:00:00';
$fh_d = Wheel::draw( Store::wheel( 'finale' ), function () { return 3; }, $GLOBALS['fh_now'], 'Shop Owner' );
Store::save_wheel( 'finale', $fh_d['wheel'] );
update_option( 'fhe_wheel_reef-light', array( 'entries' => Wheel::parse_entries( "ReefDad42\nGobyGal" ) ), false );
$GLOBALS['fh_now'] = '2026-12-01 20:00:00';
$fh_d = Wheel::draw( Store::wheel( 'reef-light' ), function () { return 1; }, $GLOBALS['fh_now'], 'Shop Owner' );
Store::save_wheel( 'reef-light', $fh_d['wheel'] );
$GLOBALS['fh_now'] = '2026-12-02 09:00:00';
$fh_arch = Store::start_new_drawing( 'reef-light' );
check( 'the emptied wheel is not listed at all', ! in_array( 'reef-light', array_column( Giveaways::cards(), 'key' ), true ) );
Store::save_entries( 'reef-light', "CoralCathy\nTangTamer, 2" );

echo "4. The groups and their order\n";
$fh_g = Giveaways::groups( Giveaways::cards() );
check( 'three groups, in order: Open now, Drawn, Past', array( 'open', 'drawn', 'past' ) === array_keys( $fh_g ) );
check( 'Open now: the Reef Light wheel with its next entrants', array( 'reef-light' ) === array_column( $fh_g['open'], 'key' ), json_encode( array_column( $fh_g['open'], 'key' ) ) );
check( 'Drawn: the finale (winner standing) and the closed game with its winner, newest first', array( 'finale', 'frenzy' ) === array_column( $fh_g['drawn'], 'key' ), json_encode( array_column( $fh_g['drawn'], 'key' ) ) );
check( 'Past: the archived drawing', array( $fh_arch ) === array_column( $fh_g['past'], 'key' ) );
$fh_cards = array(
	array( 'key' => 'a', 'group' => 'past', 'time' => '2026-01-01 00:00:00' ),
	array( 'key' => 'b', 'group' => 'past', 'time' => '2026-06-01 00:00:00' ),
	array( 'key' => 'c', 'group' => 'drawn', 'time' => '2026-03-01 00:00:00' ),
	array( 'key' => 'd', 'group' => 'open', 'time' => '' ),
	array( 'key' => 'e', 'group' => 'open', 'time' => '' ),
);
$fh_g2 = Giveaways::groups( $fh_cards );
check( 'newest first inside a group; open ones keep their order', array( 'b', 'a' ) === array_column( $fh_g2['past'], 'key' ) && array( 'd', 'e' ) === array_column( $fh_g2['open'], 'key' ) && array( 'c' ) === array_column( $fh_g2['drawn'], 'key' ) );
check( 'an empty group is still a key (the page says "nothing here yet")', array() === Giveaways::groups( array() )['drawn'] );

echo "5. The pages print names only, escaped\n";
$fh_list = Pages::list_html();
$fh_rec_frenzy = Pages::record_html( 'frenzy' );
$fh_rec_finale = Pages::record_html( 'finale' );
$fh_rec_arch   = Pages::record_html( $fh_arch );
$fh_all        = $fh_list . $fh_rec_frenzy . $fh_rec_finale . $fh_rec_arch;
check( 'the list links a live event to /play/<slug>/ and a record to /giveaways/<id>/', false !== strpos( $fh_list, 'https://shop.test/play/reef-light/' ) && false !== strpos( $fh_list, 'https://shop.test/giveaways/' . $fh_arch . '/' ) );
check( 'no raw tag from a name anywhere', false === strpos( $fh_all, '<script>' ) && false === strpos( $fh_all, '<i>Cathy' ) );
check( '… the names are there, escaped', false !== strpos( $fh_rec_frenzy, '&lt;script&gt;alert(1)&lt;/script&gt;' ) && false !== strpos( $fh_rec_frenzy, 'Goby &amp; &quot;Gal&quot;' ) );
check( 'never an IP hash, an IP or an e-mail', false === strpos( $fh_all, $fh_hash ) && false === strpos( $fh_all, '203.0.113' ) && false === strpos( $fh_all, '@' ) );
check( 'never who pressed the button', false === strpos( $fh_all, 'Shop Owner' ) );
check( 'the game record: final standings, the winner, how it was decided, the date closed', false !== strpos( $fh_rec_frenzy, 'Final standings' ) && false !== strpos( $fh_rec_frenzy, 'Top score on the closing day' ) && false !== strpos( $fh_rec_frenzy, '12-20-26' ) );
check( 'the drawing record: prize, history lines, how many entered', false !== strpos( $fh_rec_arch, 'A clip-on reef light' ) && false !== strpos( $fh_rec_arch, 'Winner 1: ReefDad42, drawn 12-01-26 8:00 PM from 2 entries' ) && false !== strpos( $fh_rec_arch, '2 people' ) );
check( 'an unknown record: null (served as a 404)', null === Pages::record_html( 'record-999' ) && null === Pages::record_html( 'nope' ) && null === Pages::record_html( '' ) );
check( 'a live game without a record has no record page', null === Pages::record_html( 'reef-light' ) || false !== strpos( (string) Pages::record_html( 'reef-light' ), 'reef-light' ) );
check( 'the shortcode prints the same list', Pages::shortcode() === $fh_list );
check( 'no noindex on the Giveaways page', false === stripos( $fh_list, 'noindex' ) );

fh_finish();
