<?php
/**
 * The settle round after the release proof on real test sites:
 *   1. "I already know the winner": the Record form asks the how line and
 *      the forum link (filled with what is saved), so pressing Record
 *      first never loses them; the record and the page show what was
 *      typed there; a link that is not a web address is refused, nothing
 *      is recorded and the typing comes back; a form from an older page
 *      (no how / link posted) records the saved ones
 *   2. a game contest's page: "Play here" is a link to the game (any web
 *      address in a fact line is a link; the text stays escaped once)
 *   3. fact_html() itself
 *   4. small points: after a result the screen points to "Pick another
 *      winner" instead of "Nothing more to press"; an empty list box that
 *      was refused comes back with the saved list; a closed contest whose
 *      announce day has passed says "to be announced soon"; a contest word
 *      "contest-N" of a public event never follows the title (a link given
 *      out keeps working)
 *
 * Run from the plugin root:  php includes/sections/events/tests/settle-fixes-test.php
 */

require_once __DIR__ . '/core-fixtures.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-admin.php';

if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script( $h, $src = '', $deps = array(), $ver = false, $foot = false ) {
	}
}
if ( ! function_exists( 'wp_add_inline_script' ) ) {
	function wp_add_inline_script( $h, $code, $where = 'after' ) {
	}
}

use FisHotel\Misc\Sections\Events\Admin;
use FisHotel\Misc\Sections\Events\Pages;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Event_Admin;
use FisHotel\Misc\Sections\Events\Core\Event_Pages;

fh_core_fixtures();
fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );
global $wpdb;
$wpdb->create_scores_table();
Clock::freeze( new DateTimeImmutable( '2031-01-08 10:00', new DateTimeZone( 'America/Chicago' ) ) );

function fh_sf_slash( $v ) {
	return is_array( $v ) ? array_map( 'fh_sf_slash', $v ) : addslashes( (string) $v );
}
/** Post one form as the browser does. */
function fh_sf_post( array $fields ) {
	$_POST    = fh_sf_slash( array_merge( array( 'action' => 'fishotel_events_contest' ), $fields ) );
	$_REQUEST = $_POST + array( '_wpnonce' => 'nonce-fishotel_events_contest' );
	unset( $GLOBALS['fh_transients']['fhe_msg_1'] );
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	try {
		Event_Admin::handle();
	} catch ( Fh_Stop $e ) {
		unset( $e );
	}
	$m = $GLOBALS['fh_transients']['fhe_msg_1'] ?? null;
	return array(
		'text' => is_array( $m ) ? (string) $m['text'] : '',
		'ok'   => is_array( $m ) && 'success' === $m['type'],
	);
}
/** The owner's screen. */
function fh_sf_screen( array $get ) {
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	$_GET               = array_merge( array( 'page' => 'fishotel-misc-events', 'tab' => 'events' ), $get );
	ob_start();
	Admin::render_page();
	return (string) ob_get_clean();
}
/** One form of a screen, by its data-fhe-do. */
function fh_sf_formhtml( $html, $do ) {
	return preg_match( '#<form[^>]*data-fhe-do="' . preg_quote( $do, '#' ) . '"[^>]*>(.*?)</form>#s', $html, $m ) ? $m[1] : '';
}
/** The hidden fields one form posts. */
function fh_sf_hidden( $html, $do ) {
	preg_match_all( '#<input type="hidden" name="([a-z_]+)" value="([^"]*)"#', fh_sf_formhtml( $html, $do ), $mm, PREG_SET_ORDER );
	$out = array();
	foreach ( $mm as $x ) {
		$out[ $x[1] ] = html_entity_decode( $x[2], ENT_QUOTES, 'UTF-8' );
	}
	return $out;
}
/** What a box shows inside one form (null when there is no such box). */
function fh_sf_box( $html, $name, $do ) {
	$f = fh_sf_formhtml( $html, $do );
	if ( preg_match( '#<input type="(?:text|url)" name="' . preg_quote( $name, '#' ) . '"[^>]*? value="([^"]*)"#', $f, $m ) ) {
		return html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
	}
	return null;
}
/** Whether a box in a form is greyed. */
function fh_sf_greyed( $html, $name, $do ) {
	return 1 === preg_match( '#<input [^>]*name="' . preg_quote( $name, '#' ) . '"[^>]* disabled#', fh_sf_formhtml( $html, $do ) );
}

echo "1. By hand: the Record form asks the how line and the forum link\n";
$c_bare = fh_add_contest( array( 'title' => 'Frag box', 'short' => 'frag-box', 'kind' => 'byhand', 'from' => '2031-01-05', 'to' => '2031-01-07', 'closes_at' => '2031-01-07 21:00', 'settings' => array() ) );
$eid    = Contest_Store::contest( $c_bare )['event'];
$g_bare = array( 'event' => $eid, 'contest' => $c_bare );
$screen = fh_sf_screen( $g_bare );
check( 'the Record form has a how-line box and a forum-link box (empty: nothing saved yet), not greyed', '' === fh_sf_box( $screen, 'how', 'record' ) && '' === fh_sf_box( $screen, 'link', 'record' ) && ! fh_sf_greyed( $screen, 'how', 'record' ) && ! fh_sf_greyed( $screen, 'link', 'record' ), substr( fh_sf_formhtml( $screen, 'record' ), 0, 400 ) );
check( '… under the same words as Contest details', false !== strpos( fh_sf_formhtml( $screen, 'record' ), 'How the winner was picked' ) && false !== strpos( fh_sf_formhtml( $screen, 'record' ), 'Link to the forum post (optional)' ) );

$r = fh_sf_post( array_merge( fh_sf_hidden( $screen, 'record' ), array( 'winner' => 'GobyGal', 'how' => 'Members voted in the thread', 'link' => 'ftp://forum.test/t/9' ) ) );
check( 'a link that is not a web address: refused, nothing recorded', ! $r['ok'] && false !== strpos( $r['text'], 'must be a web address' ) && false !== strpos( $r['text'], 'Nothing was recorded.' ) && null === Contest_Store::state( $c_bare, Clock::now() )['record'], $r['text'] );
$back = fh_sf_screen( array_merge( $g_bare, array( 'fhe_msg' => 'ev' ) ) );
check( '… the name, the how line and the link come back typed', 'GobyGal' === fh_sf_box( $back, 'winner', 'record' ) && 'Members voted in the thread' === fh_sf_box( $back, 'how', 'record' ) && 'ftp://forum.test/t/9' === fh_sf_box( $back, 'link', 'record' ) );

$r = fh_sf_post( array_merge( fh_sf_hidden( fh_sf_screen( $g_bare ), 'record' ), array( 'winner' => 'GobyGal', 'how' => 'Members voted in the thread', 'link' => 'https://forum.test/t/9' ) ) );
check( 'Record with the how line and the link typed in its own form: recorded', $r['ok'], $r['text'] );
$rec = Contest_Store::read( Contest_Store::RECORD . $c_bare );
check( '… the record keeps them', is_array( $rec ) && array( 'method' => 'by-hand', 'how' => 'Members voted in the thread', 'link' => 'https://forum.test/t/9' ) === $rec['proof'], json_encode( $rec['proof'] ?? null ) );
$page = Pages::page_for( 'winter-fun', 'frag-box' );
$html = is_array( $page ) ? (string) $page['html'] : '';
check( '… the contest page shows the how line and the forum link', false !== strpos( $html, 'How the winner was picked: Members voted in the thread' ) && false !== strpos( $html, 'href="https://forum.test/t/9"' ) );
$after = fh_sf_screen( $g_bare );
check( 'after the result there is no Record form any more (Pick another winner instead)', '' === fh_sf_formhtml( $after, 'record' ) && '' !== fh_sf_formhtml( $after, 'pick_another' ) );

$c_saved = fh_add_contest( array( 'title' => 'Reef scape', 'short' => 'reef-scape', 'kind' => 'byhand', 'from' => '2031-01-05', 'to' => '2031-01-07', 'closes_at' => '2031-01-07 21:00', 'settings' => array( 'how' => 'Random pick among the posts', 'link' => 'https://forum.test/t/4' ) ) );
$g_saved = array( 'event' => $eid, 'contest' => $c_saved );
$screen  = fh_sf_screen( $g_saved );
check( 'saved before: the Record form shows the saved how line and link', 'Random pick among the posts' === fh_sf_box( $screen, 'how', 'record' ) && 'https://forum.test/t/4' === fh_sf_box( $screen, 'link', 'record' ) );
$r   = fh_sf_post( array_merge( fh_sf_hidden( $screen, 'record' ), array( 'winner' => 'TangTamer' ) ) );
$rec = Contest_Store::read( Contest_Store::RECORD . $c_saved );
check( 'a press that does not post them (a page opened before this build): the saved ones are recorded', $r['ok'] && is_array( $rec ) && 'Random pick among the posts' === $rec['proof']['how'] && 'https://forum.test/t/4' === $rec['proof']['link'], $r['text'] . ' ' . json_encode( $rec['proof'] ?? null ) );

echo "2. A game contest's page: Play here is a link\n";
$c_game = fh_add_contest( array( 'title' => 'Feeding', 'short' => 'feeding', 'kind' => 'game', 'from' => '2031-01-06', 'to' => '2031-01-09', 'closes_at' => '2031-01-09 21:00', 'announce_on' => '2031-01-10', 'how_to_enter' => 'Play <b>any</b> round', 'settings' => array( 'game' => 'frenzy', 'how' => '' ) ) );
$page   = Pages::page_for( 'winter-fun', 'feeding' );
$html   = is_array( $page ) ? (string) $page['html'] : '';
preg_match( '#<ul class="fhe-ev-facts">(.*?)</ul>#s', $html, $fm );
$facts = $fm[1] ?? '';
check( 'the facts say Play here', false !== strpos( $facts, 'Play here:' ), $facts );
check( '… and the game\'s address is a link to it (shown short since the clean-links change, the whole address its title)', 1 === preg_match( '#Play here: <a class="fhe-short" href="https://shop\.test/play/frenzy/" title="https://shop\.test/play/frenzy/">shop\.test/play/frenzy/</a>#', $facts ), $facts );
check( '… other lines stay text, escaped once', false !== strpos( $facts, 'Play &lt;b&gt;any&lt;/b&gt; round' ) && false === strpos( $facts, '<b>' ) );
check( 'the public view keeps the plain text', false !== strpos( implode( ' ', \FisHotel\Misc\Sections\Events\Core\View::build( Contest_Store::contest( $c_game ), Contest_Store::event_by_short( 'winter-fun' ), Contest_Store::state( $c_game, Clock::now() ), Clock::now() )['facts'] ), 'Play here: https://shop.test/play/frenzy/' ) );

echo "3. fact_html()\n";
check( 'a sentence ending in an address: the full stop stays text', 'See <a class="fhe-short" href="https://shop.test/x/" title="https://shop.test/x/">shop.test/x/</a>.' === Event_Pages::fact_html( 'See https://shop.test/x/.' ), Event_Pages::fact_html( 'See https://shop.test/x/.' ) );
check( 'another site\'s address is marked nofollow', 'Rules: <a class="fhe-short" href="https://forum.test/t/1" rel="nofollow noopener" title="https://forum.test/t/1">forum.test/t/1</a>' === Event_Pages::fact_html( 'Rules: https://forum.test/t/1' ), Event_Pages::fact_html( 'Rules: https://forum.test/t/1' ) );
check( 'no address: escaped text', 'A &lt;b&gt; &amp; c' === Event_Pages::fact_html( 'A <b> & c' ) );
check( 'markup after an address is never part of it', false === strpos( Event_Pages::fact_html( 'https://shop.test/"><script>x</script>' ), '<script>' ) );

echo "4. Small points\n";
check( 'a decided contest with Pick another winner: the screen points to it, not "Nothing more to press"', false === strpos( $after, 'Nothing more to press' ) && false !== strpos( $after, 'If the winner does not claim the prize, use &quot;Pick another winner&quot; below.' ) );

$c_guess = fh_add_contest( array( 'title' => 'Weigh', 'short' => 'weigh', 'kind' => 'closest', 'from' => '2031-01-05', 'to' => '2031-01-09', 'closes_at' => '2031-01-09 21:00', 'settings' => array() ) );
$g_guess = array( 'event' => $eid, 'contest' => $c_guess );
$guesses = "ReefDad42 1250\nGobyGal 1300";
$r       = fh_sf_post( array_merge( fh_sf_hidden( fh_sf_screen( $g_guess ), 'save_entries' ), array( 'entries' => $guesses ) ) );
check( 'guesses saved', $r['ok'], $r['text'] );
$r = fh_sf_post( array_merge( fh_sf_hidden( fh_sf_screen( $g_guess ), 'save_entries' ), array( 'entries' => "  \n " ) ) );
check( 'an empty box: refused, the saved guesses kept', ! $r['ok'] && false !== strpos( $r['text'], 'The box was empty' ), $r['text'] );
$back = fh_sf_screen( array_merge( $g_guess, array( 'fhe_msg' => 'ev' ) ) );
check( '… and the box comes back with the saved guesses, not empty', 1 === preg_match( '#<textarea name="entries"[^>]*>' . preg_quote( esc_html( $guesses ), '#' ) . '</textarea>#', fh_sf_formhtml( $back, 'save_entries' ) ), substr( fh_sf_formhtml( $back, 'save_entries' ), 0, 600 ) );
check( '… with the refusal above it', false !== strpos( $back, 'The box was empty' ) );

fh_add_contest( array( 'title' => 'Late', 'short' => 'late', 'from' => '2031-01-02', 'to' => '2031-01-04', 'closes_at' => '2031-01-04 21:00', 'announce_on' => '2031-01-06' ) );
fh_add_contest( array( 'title' => 'Today', 'short' => 'today', 'from' => '2031-01-02', 'to' => '2031-01-04', 'closes_at' => '2031-01-04 21:00', 'announce_on' => '2031-01-08' ) );
$late  = (string) Pages::page_for( 'winter-fun', 'late' )['html'];
$today = (string) Pages::page_for( 'winter-fun', 'today' )['html'];
check( 'closed, its announce day gone by with no winner: "to be announced soon"', false !== strpos( $late, 'Closed — winner to be announced soon.' ) && false === strpos( $late, 'Monday, January 6' ), substr( strip_tags( $late ), 0, 400 ) );
check( '… on the announce day itself the day is still named', false !== strpos( $today, 'Closed — winner to be announced Wednesday, January 8.' ) );

$c_pub = fh_add_contest( array( 'title' => 'Contest 9', 'short' => 'contest-9' ) );
$pub   = fh_sf_screen( array( 'event' => $eid, 'contest' => $c_pub ) );
check( 'a public event\'s "contest-9": the word box does not follow the title', 1 === preg_match( '#<input type="text" name="short"[^>]*value="contest-9"#', $pub ) && false === strpos( $pub, 'data-fhe-word-default' ) );

fh_finish();
