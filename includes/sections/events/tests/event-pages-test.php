<?php
/**
 * The public pages of events as modules (Track P): the event page
 * /giveaways/<event>/, the contest page /giveaways/<event>/<contest>/
 * (pretty and plain), the REST view, the event cards on the Giveaways
 * list and `replaces`, places, no-cache, the body class, what is enqueued,
 * not public = 404 for a visitor and a banner for the owner, names
 * escaped once, and the stand-down.
 *
 * The invented event "Winter Fun" (2031) with four contests of the fixture
 * kind: Photo (decided), Weigh-in (closed), Frenzy week (open), Thank-you
 * draw (upcoming). Now = 2031-01-06 12:00 in America/Chicago (day 6 of 12).
 *
 * Run from the plugin root:  php includes/sections/events/tests/event-pages-test.php
 */

require_once __DIR__ . '/core-fixtures.php';

// What the pages call that wp-stubs.php does not give (recorded, so the test can look).
$GLOBALS['fh_scripts'] = array();
if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script( $h, $src = '', $deps = array(), $ver = false, $foot = false ) {
		$GLOBALS['fh_scripts'][ $h ] = array( $src, $deps );
	}
}
if ( ! function_exists( 'wp_add_inline_script' ) ) {
	function wp_add_inline_script( $h, $code, $where = 'after' ) {
		$GLOBALS['fh_inline'][ $h ] = $code;
	}
}

use FisHotel\Misc\Sections\Events\Api;
use FisHotel\Misc\Sections\Events\Catalog;
use FisHotel\Misc\Sections\Events\Events;
use FisHotel\Misc\Sections\Events\Giveaways;
use FisHotel\Misc\Sections\Events\Pages;
use FisHotel\Misc\Sections\Events\Store;
use FisHotel\Misc\Sections\Events\Wheel;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Event_Pages;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Core\View;

fh_core_fixtures();
fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );
global $wpdb;
$wpdb->create_scores_table();
Clock::freeze( new DateTimeImmutable( '2031-01-06 12:00', new DateTimeZone( 'America/Chicago' ) ) );

/** A page's place: printed, and empty. */
function fh_place_empty( $html, $place ) {
	return 1 === preg_match( '#<div class="fhe-place" data-ht-place="' . preg_quote( $place, '#' ) . '"(?: data-ht-n="\d+")?></div>#', $html );
}
/** The JSON in the stage's data-fhe-view, decoded. */
function fh_stage_view( $html ) {
	if ( ! preg_match( '#<section class="fhe-stage[^"]*" id="watch" data-fhe-view="([^"]*)"#', $html, $m ) ) {
		return null;
	}
	return json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true );
}
function fh_act( $cid, $do, array $input = array() ) {
	$r = Contest_Store::run_act( $cid, $do, $input, new Ctx( Clock::now(), 'Shop Owner', 'random_int' ) );
	if ( '' !== $r['error'] ) {
		echo "  act $do on $cid: {$r['error']}\n";
	}
	return $r;
}

$fh_ev = array( 'theme' => 'fishotel', 'tagline' => 'Four small contests' );
$c1    = fh_add_contest( array( 'title' => 'Photo', 'short' => 'photo', 'from' => '2031-01-01', 'to' => '2031-01-03', 'closes_at' => '2031-01-03 21:00', 'announce_on' => '2031-01-04' ), $fh_ev );
$c2    = fh_add_contest( array( 'title' => 'Weigh-in', 'short' => 'weigh-in', 'from' => '2031-01-04', 'to' => '2031-01-05', 'closes_at' => '2031-01-05 21:00', 'announce_on' => '2031-01-06', 'how_to_enter' => 'Post one guess in mg, for example 1234 mg.' ) );
$c3    = fh_add_contest( array( 'title' => 'Frenzy week', 'short' => 'frenzy-week', 'from' => '2031-01-06', 'to' => '2031-01-08', 'closes_at' => '2031-01-08 21:00', 'announce_on' => '2031-01-09', 'style' => 'fixture' ) );
$c4    = fh_add_contest( array( 'title' => 'Thank-you draw', 'short' => 'thank-you', 'from' => '2031-01-09', 'to' => '2031-01-12', 'closes_at' => '2031-01-12 21:00', 'announce_on' => '2031-01-13' ) );
fh_act( $c1, 'save_entries', array( 'entries' => "<b>BoldBo</b>\nTang &lt; Tamer\nGobyGal" ) );
fh_act( $c1, 'record' );

echo "1. The addresses\n";
Pages::init();
do_action( 'init' );
$fh_rk    = array_keys( $GLOBALS['fh_rules'] );
$fh_two   = array_search( '^giveaways/([a-z0-9-]+)/([a-z0-9-]+)/?$', $fh_rk, true );
$fh_one   = array_search( '^giveaways/([a-z0-9-]+)/?$', $fh_rk, true );
check( 'the contest rule is added', false !== $fh_two && 'index.php?fhe_giveaways=$matches[1]&fhe_contest=$matches[2]' === $GLOBALS['fh_rules']['^giveaways/([a-z0-9-]+)/([a-z0-9-]+)/?$'] );
check( '… before the one-part rule', false !== $fh_two && false !== $fh_one && $fh_two < $fh_one );
check( 'the query var fhe_contest', in_array( 'fhe_contest', apply_filters( 'query_vars', array() ), true ) );
check( 'Pages::event_url() pretty', 'https://shop.test/giveaways/winter-fun/' === Pages::event_url( 'winter-fun' ) );
check( 'Pages::contest_url() pretty', 'https://shop.test/giveaways/winter-fun/photo/' === Pages::contest_url( 'winter-fun', 'photo' ) );
check( 'the view uses them', 'https://shop.test/giveaways/winter-fun/photo/' === View::build( Contest_Store::contest( $c1 ), Contest_Store::event_by_short( 'winter-fun' ), Contest_Store::state( $c1, Clock::now() ), Clock::now() )['contest']['url'] );
update_option( 'permalink_structure', '' );
check( 'Pages::event_url() plain', 'https://shop.test/?fhe_giveaways=winter-fun' === Pages::event_url( 'winter-fun' ) );
check( 'Pages::contest_url() plain', 'https://shop.test/?fhe_giveaways=winter-fun&fhe_contest=photo' === Pages::contest_url( 'winter-fun', 'photo' ) );
$fh_plain = Pages::page_for( 'winter-fun', 'photo' );
check( 'the plain address answers the same page (its links plain too)', is_array( $fh_plain ) && false !== strpos( $fh_plain['html'], 'href="https://shop.test/?fhe_giveaways=winter-fun"' ) );
update_option( 'permalink_structure', '/%postname%/' );

echo "2. The event page\n";
$fh_e = Pages::page_for( 'winter-fun', '' );
check( 'it answers, titled and themed', is_array( $fh_e ) && 'Winter Fun' === $fh_e['title'] && 'fishotel' === $fh_e['theme'] );
$fh_h = is_array( $fh_e ) ? (string) $fh_e['html'] : '';
check( 'the title and tagline', false !== strpos( $fh_h, '<h1 class="fhe-ev-title">Winter Fun</h1>' ) && false !== strpos( $fh_h, 'Four small contests' ) );
check( 'the facts: 12 days, 4 contests, the dates as MM-DD-YY', false !== strpos( $fh_h, '12 days' ) && false !== strpos( $fh_h, '4 contests' ) && false !== strpos( $fh_h, '01-01-31 to 01-12-31' ) );
check( 'the days strip: one day each, today marked once', 1 === preg_match( '#<ol class="fhe-days" style="--fhe-days:12"#', $fh_h ) && 12 === preg_match_all( '#<li class="fhe-days__day is-(past|today|future)#', $fh_h ) && 1 === substr_count( $fh_h, 'fhe-days__day is-today' ) && 5 === substr_count( $fh_h, 'fhe-days__day is-past' ) );
check( '… the contests laid along their days', false !== strpos( $fh_h, 'style="--fhe-from:1;--fhe-to:4"' ) && false !== strpos( $fh_h, 'style="--fhe-from:9;--fhe-to:13"' ) );
check( 'the places head, aside and foot, empty', fh_place_empty( $fh_h, 'head' ) && fh_place_empty( $fh_h, 'aside' ) && fh_place_empty( $fh_h, 'foot' ) );
check( 'the days place with the day count, the contests place with the contest count, empty', false !== strpos( $fh_h, '<div class="fhe-place" data-ht-place="days" data-ht-n="12"></div>' ) && false !== strpos( $fh_h, '<div class="fhe-place" data-ht-place="contests" data-ht-n="4"></div>' ) );
check( 'one card per contest, in order', 4 === substr_count( $fh_h, '<li class="fhe-ev-cardc ' ) && strpos( $fh_h, 'Photo' ) < strpos( $fh_h, 'Weigh-in' ) && strpos( $fh_h, 'Weigh-in' ) < strpos( $fh_h, 'Thank-you draw' ) );
check( 'the states in plain words', false !== strpos( $fh_h, 'Closed — winner to be announced' ) && false !== strpos( $fh_h, 'Open — closes 01-08-31 9:00 PM CST' ) && false !== strpos( $fh_h, 'Starts 01-09-31' ) );
check( 'the decided one shows its winner, with "Watch the reveal again"', false !== strpos( $fh_h, '&lt;b&gt;BoldBo&lt;/b&gt;' ) && false !== strpos( $fh_h, 'href="https://shop.test/giveaways/winter-fun/photo/#watch"' ) && false !== strpos( $fh_h, 'Watch the reveal again' ) );
check( 'the contest on now has its own panel', false !== strpos( $fh_h, 'On now · contest 3 of 4' ) );
check( 'no "phase", "commit", "kind" or "seed" on the page', 0 === preg_match( '/\b(phase|commit|seed|kind)\b/i', strip_tags( $fh_h ) ) );
check( 'no banner while public', false === strpos( $fh_h, 'Not public yet' ) );
check( 'a public page for the theme: the event as data (names only)', false !== strpos( $fh_h, 'data-fhe-event="' ) && false === strpos( $fh_h, 'Shop Owner' ) );

echo "3. The contest page\n";
$fh_p = Pages::page_for( 'winter-fun', 'photo' );
check( 'it answers', is_array( $fh_p ) && 'Photo' === $fh_p['title'] );
$fh_h = is_array( $fh_p ) ? (string) $fh_p['html'] : '';
$fh_v = fh_stage_view( $fh_h );
check( 'the stage carries the public view, exactly View::build()', is_array( $fh_v ) && View::build( Contest_Store::contest( $c1 ), Contest_Store::event_by_short( 'winter-fun' ), Contest_Store::state( $c1, Clock::now() ), Clock::now() ) === $fh_v );
check( '… and its poll address', false !== strpos( $fh_h, 'data-fhe-poll="https://shop.test/wp-json/fishotel-events/v1/contest/' . $c1 . '/view"' ) );
check( 'the stage markup: the show inside the winner card, the bar', 1 === preg_match( '#<div class="fhe-stage__card" data-ht-keepout>.*<div class="fhe-stage__show fhe-style-plain"#s', $fh_h ) && 1 === preg_match( '#<div class="fhe-stage__bar" data-ht-keepout>#', $fh_h ) );
check( 'the places stage-frame and card-corner (inside the winner card), empty', fh_place_empty( $fh_h, 'stage-frame' ) && 1 === preg_match( '#<div class="fhe-stage__card" data-ht-keepout><div class="fhe-place" data-ht-place="card-corner"></div>#', $fh_h ) );
check( 'the places head, aside and foot, empty', fh_place_empty( $fh_h, 'head' ) && fh_place_empty( $fh_h, 'aside' ) && fh_place_empty( $fh_h, 'foot' ) );
check( 'where it sits: "Contest 1 of 4 · Days 1 to 3"', false !== strpos( $fh_h, 'Contest 1 of 4 · Days 1 to 3' ) );
check( '… with links to the event and the next contest', false !== strpos( $fh_h, 'href="https://shop.test/giveaways/winter-fun/"' ) && false !== strpos( $fh_h, 'href="https://shop.test/giveaways/winter-fun/weigh-in/"' ) );
check( 'the Watch button', false !== strpos( $fh_h, 'data-fhe-act="watch"' ) && false !== strpos( $fh_h, 'Watch the reveal again' ) );
check( 'the winner shown without script too', 1 === preg_match( '#fhe-stage__show[^>]*>.*&lt;b&gt;BoldBo&lt;/b&gt;#s', $fh_h ) );
check( 'the kind\'s record under the stage', false !== strpos( $fh_h, 'class="fhe-record"' ) );
check( 'How the winner is picked, in words', false !== strpos( $fh_h, 'How the winner is picked:' ) );
check( 'no forum text for a visitor', false === strpos( $fh_h, '<textarea' ) );
$GLOBALS['fh_caps'] = array( 'manage_options' );
$fh_o               = Pages::page_for( 'winter-fun', 'photo' );
$GLOBALS['fh_caps'] = array();
check( 'the owner gets the forum text, read-only, with Copy', is_array( $fh_o ) && 2 === substr_count( $fh_o['html'], '<textarea readonly' ) && false !== strpos( $fh_o['html'], 'data-fhe-copy' ) && false !== strpos( $fh_o['html'], 'https://shop.test/giveaways/winter-fun/photo/' ) );
check( '… and a nonce for the poll (the REST cookie check)', false !== strpos( $fh_o['html'], 'data-fhe-nonce="nonce-wp_rest"' ) && false === strpos( $fh_h, 'data-fhe-nonce' ) );
$fh_w = Pages::page_for( 'winter-fun', 'weigh-in' );
check( 'a closed contest: waiting words with the day it is announced', is_array( $fh_w ) && false !== strpos( $fh_w['html'], 'Closed — winner to be announced Monday, January 6. Keep this page open to watch it live.' ) );
check( '… its stage has no result', is_array( $fh_w ) && null === fh_stage_view( $fh_w['html'] )['result'] );
check( '… a link to the contest before and after', is_array( $fh_w ) && false !== strpos( $fh_w['html'], 'href="https://shop.test/giveaways/winter-fun/photo/"' ) && false !== strpos( $fh_w['html'], 'href="https://shop.test/giveaways/winter-fun/frenzy-week/"' ) );
check( 'an unknown contest of the event is a 404', null === Pages::page_for( 'winter-fun', 'nope' ) );
check( 'a contest word under a drawing that is not an event is a 404', null === Pages::page_for( 'finale', 'photo' ) );

echo "4. Escaped once\n";
fh_act( $c1, 'pick_another', array( 'reason' => 'Did not answer' ) );
$fh_h = (string) Pages::page_for( 'winter-fun', 'photo' )['html'];
// Core's own parts (the kind's record is the kind's: it uses esc_html(), which in WordPress does not encode twice either).
$fh_text = preg_replace( array( '#data-fhe-(view|event)="[^"]*"#', '#<section class="fhe-ev-panel fhe-ev-record".*?</section>#s' ), '', $fh_h );
check( 'a stray &lt; is shown as < (escaped once, never twice)', false !== strpos( $fh_text, 'Tang &lt; Tamer' ) && false === strpos( $fh_text, '&amp;lt;' ) );
check( '<b>BoldBo</b> as text, never markup', false === strpos( $fh_h, '<b>BoldBo' ) && false !== strpos( $fh_h, '&lt;b&gt;BoldBo&lt;/b&gt;' ) );
$fh_v = fh_stage_view( $fh_h );
check( 'the stage view keeps the names exactly (JSON in the attribute)', is_array( $fh_v ) && array( 'Tang &lt; Tamer' ) === $fh_v['result']['winners'] && '<b>BoldBo</b>' === $fh_v['result']['ranked'][0]['name'] );
check( 'no raw < inside the attribute', 1 === preg_match( '#data-fhe-view="[^"<]*"#', $fh_h ) );

echo "5. The REST view\n";
Api::register();
$fh_route = 'fishotel-events/v1/contest/(?P<id>c\d+)/view';
check( 'the route, public, GET', isset( $GLOBALS['fh_routes'][ $fh_route ] ) && 'GET' === $GLOBALS['fh_routes'][ $fh_route ]['methods'] && '__return_true' === $GLOBALS['fh_routes'][ $fh_route ]['permission_callback'] );
$fh_r = Api::contest_view( new WP_REST_Request( array( 'id' => $c2 ) ) );
check( 'never cached', 200 === fh_status( $fh_r ) && 'no-store, max-age=0' === $fh_r->headers['Cache-Control'] );
check( 'result null before the record', null === $fh_r->get_data()['result'] && 'closed' === $fh_r->get_data()['phase'] );
check( 'the same view the page carries', View::build( Contest_Store::contest( $c2 ), Contest_Store::event_by_short( 'winter-fun' ), Contest_Store::state( $c2, Clock::now() ), Clock::now() ) === $fh_r->get_data() );
fh_act( $c2, 'start' );
$fh_r = Api::contest_view( new WP_REST_Request( array( 'id' => $c2 ) ) );
check( 'started: no seed and no list', 'started' === $fh_r->get_data()['phase'] && null === $fh_r->get_data()['result'] && false === strpos( json_encode( $fh_r->get_data() ), 'FIXTURE-SEED' ) && false === strpos( json_encode( $fh_r->get_data() ), 'entries_text' ) );
$fh_r = Api::contest_view( new WP_REST_Request( array( 'id' => $c1 ) ) );
check( 'decided: the winner standing', array( 'Tang &lt; Tamer' ) === $fh_r->get_data()['result']['winners'] && false === strpos( json_encode( $fh_r->get_data() ), 'Shop Owner' ) );
check( 'an unknown contest: 404', 404 === fh_status( Api::contest_view( new WP_REST_Request( array( 'id' => 'c999' ) ) ) ) );
$GLOBALS['fh_transients'] = array();
$fh_was = Clock::now();
Clock::freeze( new DateTimeImmutable( '2031-01-06 12:00:00', new DateTimeZone( 'America/Chicago' ) ) );
for ( $fh_i = 0; $fh_i < 1800; $fh_i++ ) {
	Api::contest_view( new WP_REST_Request( array( 'id' => $c1 ) ) );
}
check( '1,800 in a clock hour per visitor, then 429', 429 === fh_status( Api::contest_view( new WP_REST_Request( array( 'id' => $c1 ) ) ) ) );
Clock::freeze( new DateTimeImmutable( '2031-01-06 13:00:00', new DateTimeZone( 'America/Chicago' ) ) );
check( '… and on the next hour the count starts again', 200 === fh_status( Api::contest_view( new WP_REST_Request( array( 'id' => $c1 ) ) ) ) );
Clock::freeze( $fh_was );
$GLOBALS['fh_transients'] = array();

echo "6. No-cache, body class, what is loaded\n";
$GLOBALS['fh_nocache'] = 0;
$fh_s                  = Event_Pages::serve( 'winter-fun', 'frenzy-week' );
check( 'serve() answers the page', is_array( $fh_s ) && 'Frenzy week' === $fh_s['title'] );
check( 'no-cache headers', $GLOBALS['fh_nocache'] > 0 );
$fh_bc = apply_filters( 'body_class', array( 'home' ) );
check( 'body class fhe-theme-fishotel fhe-ev-page', in_array( 'fhe-theme-fishotel', $fh_bc, true ) && in_array( 'fhe-ev-page', $fh_bc, true ) && in_array( 'home', $fh_bc, true ) );
check( 'the stage script and the style\'s, after it', isset( $GLOBALS['fh_scripts']['fhe-stage'], $GLOBALS['fh_scripts']['fhe-style-fixture'] ) && array( 'fhe-stage' ) === $GLOBALS['fh_scripts']['fhe-style-fixture'][1] && false !== strpos( $GLOBALS['fh_scripts']['fhe-stage'][0], 'includes/sections/events/core/js/stage.js' ) );
$fh_a  = Event_Pages::assets( Contest_Store::event_by_short( 'winter-fun' ), Contest_Store::contest( $c3 ) );
$fh_hs = array_map(
	function ( $a ) {
		return $a['type'] . ':' . $a['handle'];
	},
	$fh_a
);
check( 'css: fhe-event, fhe-stage, the theme, the style', array() === array_diff( array( 'css:fhe-event', 'css:fhe-stage', 'css:fhe-theme-fishotel', 'js:fhe-stage', 'js:fhe-style-fixture' ), $fh_hs ), implode( ' ', $fh_hs ) );
check( 'no theme script for fishotel (CSS only)', ! in_array( 'js:fhe-theme-fishotel', $fh_hs, true ) );
$fh_a = Event_Pages::assets( Contest_Store::event_by_short( 'winter-fun' ), null );
check( 'the event page: no stage script', ! in_array( 'js:fhe-stage', array_map( function ( $a ) { return $a['type'] . ':' . $a['handle']; }, $fh_a ), true ) );
check( 'window.FHETheme with places as an object, never []', 0 === strpos( Event_Pages::theme_boot_js( 'fishotel', array() ), 'window.FHETheme = {"id":"fishotel","places":{},"reduced":' ) );
/** A kind with a public script, to see its handle and deps. */
class Fh_Kind_With_Script extends \FisHotel\Misc\Sections\Events\Core\Kind_Base {
	public function id() { return 'withjs'; }
	public function label() { return 'With a script'; }
	public function shows() { return 'names'; }
	public function fields() { return array(); }
	public function clean( array $p, array $o, $l ) { return array( 'settings' => array(), 'errors' => array() ); }
	public function actions( array $c, array $s, Ctx $x ) { return array(); }
	public function act( $do, array $c, array $s, array $i, Ctx $x ) { return array(); }
	public function label_for( array $r ) { return ''; }
	public function assets() { return array( 'public' => array( 'js/public.js' ), 'admin' => array( 'js/admin.js' ), 'deps' => array( 'fishotel-draw-check' ) ); }
}
$fh_ka = Event_Pages::kind_assets( 'withjs', new Fh_Kind_With_Script(), 'https://shop.test/k/' );
check( 'a kind\'s public files: fhe-kind-<id>-public, from its folder, with its deps (never its admin file)', 1 === count( $fh_ka ) && 'fhe-kind-withjs-public' === $fh_ka[0]['handle'] && 'https://shop.test/k/js/public.js' === $fh_ka[0]['src'] && in_array( 'fishotel-draw-check', $fh_ka[0]['deps'], true ) );

echo "7. The Giveaways list\n";
$fh_l = Pages::list_html();
check( 'an event card for the public event', 1 === substr_count( $fh_l, '<article class="fhe-ev-card fhe-theme-fishotel">' ) );
check( '… first in Open now (a contest is open)', 1 === preg_match( '#<section class="fhe-gw-group fhe-gw-open"><h2>Open now</h2><div class="fhe-gw-cards"><article class="fhe-ev-card#', $fh_l ) );
check( '… one line per contest, with the winner standing', 4 === substr_count( $fh_l, '<li class="fhe-ev-card__c ' ) && false !== strpos( $fh_l, 'Tang &lt; Tamer' ) );
check( '… a days strip (CSS only)', false !== strpos( $fh_l, '<ol class="fhe-days fhe-days--mini"' ) );
check( 'the old cards still follow', false !== strpos( $fh_l, '<article class="fhe-gw-card">' ) || false !== strpos( $fh_l, 'fhe-gw-none' ) );

echo "8. replaces\n";
update_option( 'fhe_wheel_finale', array( 'entries' => Wheel::parse_entries( "SumpThing\nCoralCathy" ), 'result' => null ), false );
$fh_d = Wheel::draw( Store::wheel( 'finale' ), function () { return 0; }, '2031-01-05 21:02:00', 'Shop Owner' );
Store::save_wheel( 'finale', $fh_d['wheel'] );
$fh_keys = function () {
	return array_map(
		function ( $c ) {
			return $c['key'];
		},
		Giveaways::cards()
	);
};
check( 'before: the finale card is listed', in_array( 'finale', $fh_keys(), true ) );
Contest_Store::change_defs(
	function ( $d ) use ( $c4 ) {
		$d['contests'][ $c4 ]['replaces'] = 'finale';
		return $d;
	}
);
check( 'a contest that replaces it: the finale card is left out', ! in_array( 'finale', $fh_keys(), true ) && in_array( 'frenzy', $fh_keys(), true ) );
check( '… and /giveaways/finale/ still answers', is_array( Pages::page_for( 'finale', '' ) ) && false !== strpos( Pages::page_for( 'finale', '' )['html'], 'SumpThing' ) );
check( '… /play/finale/ is still its page', null !== Catalog::get( 'finale' ) );

echo "9. Not public\n";
Contest_Store::change_defs(
	function ( $d ) {
		foreach ( $d['events'] as $id => $e ) {
			$d['events'][ $id ]['public'] = false;
		}
		return $d;
	}
);
check( 'a visitor: the event page is a 404', null === Pages::page_for( 'winter-fun', '' ) );
check( '… the contest page is a 404', null === Pages::page_for( 'winter-fun', 'photo' ) );
check( '… the REST view is a 404', 404 === fh_status( Api::contest_view( new WP_REST_Request( array( 'id' => $c1 ) ) ) ) );
check( '… no card on the list', false === strpos( Pages::list_html(), 'fhe-ev-card' ) );
check( '… and the card it would replace comes back', in_array( 'finale', $fh_keys(), true ) );
$GLOBALS['fh_caps'] = array( 'manage_options' );
$fh_o               = Pages::page_for( 'winter-fun', '' );
check( 'the owner: the page, with the banner', is_array( $fh_o ) && false !== strpos( $fh_o['html'], 'Not public yet — only you can see this' ) );
check( '… on the contest page too', false !== strpos( (string) Pages::page_for( 'winter-fun', 'photo' )['html'], 'Not public yet — only you can see this' ) );
check( '… the REST view answers the owner', 200 === fh_status( Api::contest_view( new WP_REST_Request( array( 'id' => $c1 ) ) ) ) );
check( '… still no card on the public list', false === strpos( Pages::list_html(), 'fhe-ev-card' ) );
$GLOBALS['fh_caps'] = array();
Contest_Store::change_defs(
	function ( $d ) {
		foreach ( $d['events'] as $id => $e ) {
			$d['events'][ $id ]['public'] = true;
			$d['events'][ $id ]['ended']  = true;
		}
		return $d;
	}
);
check( 'ended: the card moves to Past', 1 === preg_match( '#<section class="fhe-gw-group fhe-gw-past"><h2>Past</h2><div class="fhe-gw-cards"><article class="fhe-ev-card#', Pages::list_html() ) );

echo "10. Reserved words and the rules\n";
check( 'list and contest are reserved', in_array( 'list', Catalog::RESERVED, true ) && in_array( 'contest', Catalog::RESERVED, true ) );
check( 'a drawing may not take an event\'s word', '' !== Catalog::add_drawing( 'Test drawing', 'A test prize', 'winter-fun' )['error'] );
check( '/giveaways/ is still the list (list is no event)', null === Event_Pages::serve( 'list', '' ) );
check( 'the rules version is events-2', 'events-2' === Events::RULES_VERSION );
update_option( Events::RULES_OPTION, 'events-1' );
$GLOBALS['fh_flushes'] = 0;
Events::admin_init();
Events::admin_init();
check( 'the rules are flushed once', 1 === $GLOBALS['fh_flushes'] && 'events-2' === get_option( Events::RULES_OPTION ) );

echo "11. 6 and 3,000 entrants\n";
$fh_big = fh_add_contest( array( 'title' => 'Big list', 'short' => 'big', 'from' => '2031-01-01', 'to' => '2031-01-02', 'closes_at' => '2031-01-02 21:00' ) );
$fh_txt = array();
for ( $fh_i = 1; $fh_i <= 3000; $fh_i++ ) {
	$fh_txt[] = 'Entrant' . $fh_i;
}
fh_act( $fh_big, 'save_entries', array( 'entries' => implode( "\n", $fh_txt ) ) );
fh_act( $fh_big, 'record' );
$fh_bp = Pages::page_for( 'winter-fun', 'big' );
check( '3,000: the page is drawn, the winner first', is_array( $fh_bp ) && false !== strpos( $fh_bp['html'], 'Entrant1' ) );
check( '… the page itself prints the winner, not the list (the list is the style\'s to window)', is_array( $fh_bp ) && substr_count( strip_tags( preg_replace( '#data-fhe-view="[^"]*"#', '', $fh_bp['html'] ) ), 'Entrant' ) < 10 );
$fh_sm = fh_add_contest( array( 'title' => 'Small list', 'short' => 'small', 'from' => '2031-01-01', 'to' => '2031-01-02', 'closes_at' => '2031-01-02 21:00' ) );
fh_act( $fh_sm, 'save_entries', array( 'entries' => "A1\nB2\nC3\nD4\nE5\nF6" ) );
fh_act( $fh_sm, 'record' );
check( '6: the page is drawn', is_array( Pages::page_for( 'winter-fun', 'small' ) ) && 6 === fh_stage_view( Pages::page_for( 'winter-fun', 'small' )['html'] )['result']['counts']['people'] );

echo "12. Stand-down: nothing new while the old plugin runs\n";
$fh_child = 'require ' . var_export( __DIR__ . '/wp-stubs.php', true ) . '; function fhe_events() { return array(); } require_once FISHOTEL_MISC_PATH . "includes/sections/events/class-events.php"; \FisHotel\Misc\Sections\Events\Events::boot(); do_action( "init" ); do_action( "rest_api_init" ); echo json_encode( array( count( $GLOBALS["fh_routes"] ), count( $GLOBALS["fh_rules"] ), apply_filters( "query_vars", array() ), has_hook_named( "body_class" ), has_hook_named( "template_redirect" ) ) );';
$fh_out   = shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $fh_child ) . ' 2>&1' );
check( 'no route, no rule, no query var, no body class, no page', '[0,0,[],false,false]' === trim( (string) $fh_out ), (string) $fh_out );

fh_finish();
