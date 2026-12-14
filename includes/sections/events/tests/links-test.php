<?php
/**
 * Clean links on the event pages (the owner: "a linked text instead of
 * posting the whole link"):
 *   1. Links::html(): [the words](https://address) shows only the words, as
 *      a link; a bare address is still a link but shown short (site name
 *      and the start of the path, cut with "…"; the full address stays the
 *      target and the title); only http:// and https:// become links;
 *      escaped once; another site's links nofollow noopener; no other markup
 *   2. Links::plain() for the forum texts: "the words (https://address)"
 *   3. Links::clean_link(): the forum thread link box, what is accepted
 *   4. the owner's screens: a "Forum thread link" box on Contest details and
 *      on the event form (the same classes as the other boxes), the hint under
 *      How to enter and the one line under the title; a bad link refused with
 *      the typing kept and nothing saved; after a result the link can still
 *      be added and corrected while the locked fields stay locked
 *   5. the public pages: one forum button ("Enter on the forum" while open,
 *      "See the forum thread" otherwise), new tab, the theme's button look;
 *      the contest's own link before the event's; the event page's "on now"
 *      panel; the How to enter text and the tagline with clean links; the
 *      view (REST answer and data attributes) stays plain text
 *   6. the forum texts: the words followed by the address, the thread link
 *      not repeated in a post meant for that thread; the event post points
 *      to a contest's own thread when it differs from the event's
 *
 * Run from the plugin root:  php includes/sections/events/tests/links-test.php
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
use FisHotel\Misc\Sections\Events\Core\Links;
use FisHotel\Misc\Sections\Events\Core\View;

fh_core_fixtures();
fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );
global $wpdb;
$wpdb->create_scores_table();
Clock::freeze( new DateTimeImmutable( '2031-01-08 10:00', new DateTimeZone( 'America/Chicago' ) ) );

function fh_lk_slash( $v ) {
	return is_array( $v ) ? array_map( 'fh_lk_slash', $v ) : addslashes( (string) $v );
}
/** Post one form as the browser does. */
function fh_lk_post( array $fields ) {
	$_POST    = fh_lk_slash( array_merge( array( 'action' => 'fishotel_events_contest' ), $fields ) );
	$_REQUEST = $_POST + array( '_wpnonce' => 'nonce-fishotel_events_contest' );
	unset( $GLOBALS['fh_transients']['fhe_msg_1'] );
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	$stop               = 'no stop';
	try {
		Event_Admin::handle();
	} catch ( Fh_Stop $e ) {
		$stop = $e->getMessage();
	}
	$m = $GLOBALS['fh_transients']['fhe_msg_1'] ?? null;
	return array(
		'stop' => $stop,
		'text' => is_array( $m ) ? (string) $m['text'] : '',
		'ok'   => is_array( $m ) && 'success' === $m['type'],
	);
}
/** The owner's screen. */
function fh_lk_screen( array $get ) {
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	$_GET               = array_merge( array( 'page' => 'fishotel-misc-events', 'tab' => 'events' ), $get );
	ob_start();
	Admin::render_page();
	return (string) ob_get_clean();
}
/** A public page as a visitor (or the owner) sees it. */
function fh_lk_page( $event, $contest = '', $owner = false ) {
	$GLOBALS['fh_caps'] = $owner ? array( 'manage_options' ) : array();
	$p                  = Pages::page_for( $event, $contest );
	return is_array( $p ) ? (string) $p['html'] : '';
}
/** The forum button(s) of a page: [ [ class, href, words ], … ]. */
function fh_lk_buttons( $html ) {
	preg_match_all( '#<a class="(fhe-btn[^"]*)" href="([^"]*)" target="_blank" rel="nofollow noopener" data-fhe-forum>(.*?)</a>#s', $html, $mm, PREG_SET_ORDER );
	$out = array();
	foreach ( $mm as $m ) {
		$out[] = array( $m[1], html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ), trim( html_entity_decode( strip_tags( $m[3] ), ENT_QUOTES, 'UTF-8' ) ) );
	}
	return $out;
}

$long = 'https://forum.example/community/threads/winter-fun-giveaway-week-one-photo-contest.123456/post-584731';

echo "1. Links::html()\n";
check( 'plain text: exactly what the page printed before (escaped once)', Event_Pages::h( 'Post one <b>photo</b> & "smile"' ) === Links::html( 'Post one <b>photo</b> & "smile"' ) );
check( 'a text with a line break is unchanged', Event_Pages::h( "One\nTwo" ) === Links::html( "One\nTwo" ) );
$h = Links::html( 'Join in on the fun over on [the Winter Fun thread](' . $long . ')!' );
check( '[the words](address): only the words show, as a link to the address', 'Join in on the fun over on <a href="' . $long . '" rel="nofollow noopener">the Winter Fun thread</a>!' === $h, $h );
check( '… the address is not printed', 1 === substr_count( $h, 'forum.example' ) );
$h = Links::html( 'See [the rules](https://shop.test/rules/).' );
check( 'a link to the shop itself: no nofollow', 'See <a href="https://shop.test/rules/">the rules</a>.' === $h, $h );
$h = Links::html( 'Ask [here](http://forum.example/t/1)' );
check( 'http:// works too', false !== strpos( $h, '<a href="http://forum.example/t/1" rel="nofollow noopener">here</a>' ), $h );
foreach ( array(
	'[click](javascript:alert(1))'            => 'javascript:',
	'[click](JaVaScRiPt:alert(1))'            => 'mixed-case javascript:',
	'[file](ftp://forum.example/x)'           => 'ftp://',
	'[pic](data:text/html;base64,PHNjcmlwdD4=)' => 'data:',
	'[mail](mailto:a@forum.example)'          => 'mailto:',
	'[rel](/threads/1)'                       => 'a relative address',
	'[x](//forum.example/t/1)'                => 'an address without http(s)',
	'[x](https://)'                           => 'an address without a site',
) as $in => $what ) {
	$h = Links::html( $in );
	check( $what . ': stays plain text, escaped', false === strpos( $h, '<a ' ) && Event_Pages::h( $in ) === $h, $h );
}
$h = Links::html( '[<img src=x onerror=alert(1)>](https://forum.example/t/1)' );
check( 'markup in the words: escaped once, still the link words', '<a href="https://forum.example/t/1" rel="nofollow noopener">&lt;img src=x onerror=alert(1)&gt;</a>' === $h, $h );
$h = Links::html( '[the thread](https://forum.example/t/1"onmouseover="x)' );
check( 'a quote cannot leave the address', false === strpos( $h, 'onmouseover="' ) && false === strpos( $h, '"onmouseover' ), $h );
$h = Links::html( '[ ](https://forum.example/t/1)' );
check( 'no words: not a link (an address shows instead, short)', false === strpos( $h, '> </a>' ), $h );
$h = Links::html( '<a href="https://forum.example/t/1">x</a>' );
check( 'other markup typed in the box is never markup', 0 === strpos( $h, '&lt;a href=' ) && 1 === substr_count( $h, '<a ' ), $h );
$h = Links::html( 'Two: [one](https://forum.example/a) and [two](https://forum.example/b).' );
check( 'two links in one line', 2 === substr_count( $h, '<a ' ) && false !== strpos( $h, '>one</a> and <a' ) && false !== strpos( $h, '>two</a>.' ), $h );
$h = Links::html( '[the [nested] words](https://forum.example/a)' );
check( 'brackets inside the words: not a link (kept as typed)', false === strpos( $h, '>the [nested] words</a>' ), $h );

$h = Links::html( 'Join on the forum! ' . $long );
check( 'a bare address is a link to the whole address', false !== strpos( $h, 'href="' . $long . '"' ), $h );
check( '… shown short: the site name and the start of the path, cut with …', false !== strpos( $h, '>forum.example/community/threads…</a>' ), $h );
check( '… with the whole address as its title', false !== strpos( $h, 'title="' . $long . '"' ), $h );
check( '… another site: nofollow noopener', false !== strpos( $h, 'rel="nofollow noopener"' ), $h );
$short = Links::shown( $long );
check( 'the shown text is at most 32 characters', mb_strlen( $short ) <= 32, $short );
check( 'shown: no https://, no www., no lone slash', 'forum.example' === Links::shown( 'https://www.forum.example/' ) && 'shop.test/x/' === Links::shown( 'https://shop.test/x/' ) && 'forum.example/t/1' === Links::shown( 'http://forum.example/t/1' ) );
check( 'a sentence ending in an address: the full stop stays text', 'See <a class="fhe-short" href="https://shop.test/x/" title="https://shop.test/x/">shop.test/x/</a>.' === Links::html( 'See https://shop.test/x/.' ), Links::html( 'See https://shop.test/x/.' ) );
check( 'fact_html() is the same thing', Links::html( 'Rules: ' . $long ) === Event_Pages::fact_html( 'Rules: ' . $long ) && false !== strpos( Event_Pages::fact_html( 'Go [there](https://forum.example/t/1)' ), '>there</a>' ) );
check( 'markup after an address is never part of it', false === strpos( Links::html( 'https://shop.test/"><script>x</script>' ), '<script>' ) );

echo "2. Links::plain() (the forum texts)\n";
check( 'the words, then the address in brackets', 'Join in on the fun over on the Winter Fun thread (' . $long . ')!' === Links::plain( 'Join in on the fun over on [the Winter Fun thread](' . $long . ')!' ) );
check( 'anything that is not a link stays as typed', '[click](javascript:alert(1)) and ' . $long === Links::plain( '[click](javascript:alert(1)) and ' . $long ) );
check( 'plain text unchanged', "Post one photo.\nOne per person." === Links::plain( "Post one photo.\nOne per person." ) );

echo "3. Links::clean_link() (the forum thread link box)\n";
check( 'empty is fine (no link)', '' === Links::clean_link( '  ' ) );
check( 'a whole https:// address is kept', $long === Links::clean_link( ' ' . $long . ' ' ) );
check( 'http:// too', 'http://forum.example/t/1' === Links::clean_link( 'http://forum.example/t/1' ) );
foreach ( array( 'javascript:alert(1)', 'ftp://forum.example/t/1', 'forum.example/t/1', 'https://forum example/t', 'https://localhost/t', '/threads/1', 'https://forum.example/t/1"x' ) as $bad ) {
	check( 'refused: ' . $bad, null === Links::clean_link( $bad ) );
}
check( 'refused: longer than 500 characters', null === Links::clean_link( 'https://forum.example/' . str_repeat( 'a', 500 ) ) );

echo "4. The owner's screens\n";
$c_open = fh_add_contest( array( 'title' => 'Photo', 'short' => 'photo', 'kind' => 'byhand', 'from' => '2031-01-07', 'to' => '2031-01-09', 'closes_at' => '2031-01-09 21:00', 'how_to_enter' => 'Join in on the fun over on [the Winter Fun thread](' . $long . ')!', 'settings' => array() ) );
$eid    = Contest_Store::contest( $c_open )['event'];
$g      = array( 'event' => $eid, 'contest' => $c_open );
$screen = fh_lk_screen( $g );
check( 'Contest details has a Forum thread link box, empty, the same class as the other boxes', 1 === preg_match( '#Forum thread link.{0,200}<input type="text" inputmode="url" name="forum_link" maxlength="500" class="regular-text" value=""#s', $screen ), substr( $screen, (int) strpos( $screen, 'Forum thread link' ), 500 ) );
check( '… with no colour of its own', 1 === preg_match( '#<input type="text" inputmode="url" name="forum_link"[^>]*>#', $screen, $fm ) && false === strpos( $fm[0], 'style=' ) );
// 0.46.34: How to enter is an editor with a link button (rich-test.php); its help line says what the box is for.
check( 'the help under How to enter says what the box is for', 1 === preg_match( '#name="how_to_enter".*?The full instructions for entering, shown on the contest&\#039;s page#s', $screen ) );
$r = fh_lk_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_open, 'forum_link' => 'javascript:alert(1)', 'prize' => 'A new prize' ) );
check( 'a link that is not a web address: refused in a sentence, nothing saved', ! $r['ok'] && false !== strpos( $r['text'], 'The forum thread link must be a whole web address' ) && false !== strpos( $r['text'], 'Nothing was saved.' ) && 'A test prize' === Contest_Store::contest( $c_open )['prize'] && '' === (string) ( Contest_Store::contest( $c_open )['forum_link'] ?? '' ), $r['text'] );
$back = fh_lk_screen( array_merge( $g, array( 'fhe_msg' => 'x' ) ) );
check( '… the typing comes back in the box', false !== strpos( $back, 'name="forum_link" maxlength="500" class="regular-text" value="javascript:alert(1)"' ) );
// The proof of 0.46.33 (F2): the refusal was written at the top of the page while the answer opened the page at
// the contest (#fhe-…), 104–184 px below it, so a refused save looked like a good one.
$r = fh_lk_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_open, 'forum_link' => 'forum.example/threads/photo.77/' ) );
check( 'an address without https://: refused, and the answer opens the page at its top, where the refusal is (no #fhe-…)', ! $r['ok'] && 0 === strpos( $r['stop'], 'redirect: ' ) && false !== strpos( $r['stop'], '&contest=' . $c_open . '&fhe_msg=' ) && false === strpos( $r['stop'], '#' ), $r['stop'] );
$r = fh_lk_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_open, 'forum_link' => 'https://forum.example/threads/photo.77/' ) );
check( '… a good save still opens the page at the contest', $r['ok'] && '#fhe-' . $c_open === substr( $r['stop'], -strlen( '#fhe-' . $c_open ) ), $r['stop'] );
check( 'a web address: saved', $r['ok'] && 'https://forum.example/threads/photo.77/' === Contest_Store::contest( $c_open )['forum_link'], $r['text'] );
$r = fh_lk_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_open, 'prize' => 'A test prize' ) );
check( 'a save without the box (an older page) keeps the link', $r['ok'] && 'https://forum.example/threads/photo.77/' === Contest_Store::contest( $c_open )['forum_link'] );

$ev_post = array(
	'todo'      => 'event_save',
	'event'     => $eid,
	'title'     => 'Winter Fun',
	'short'     => 'winter-fun',
	'theme'     => 'fixture',
	'tagline'   => 'Four small contests — chat about them in [the lounge](https://forum.example/threads/lounge.5/)',
	'first_day' => '2031-01-01',
	'last_day'  => '2031-01-12',
	'closes'    => '21:00',
);
$es = fh_lk_screen( array( 'event' => $eid ) );
check( 'the event form has a Forum thread link box', 1 === preg_match( '#<input type="text" inputmode="url" name="forum_link" maxlength="500" class="regular-text" value=""#', $es ) );
check( '… and the hint under the one line under the title, in plain words with an example', 1 === preg_match( '#name="tagline".*?To make words a link here, put the words in square brackets and the address right after them in round brackets, like \[the Winter Fun thread\]\(https://forum.example/threads/winter-fun.123/\)#s', $es ) );
$r = fh_lk_post( array_merge( $ev_post, array( 'forum_link' => 'ftp://forum.example/x' ) ) );
check( 'the event: a bad link refused, nothing saved', ! $r['ok'] && false !== strpos( $r['text'], 'The forum thread link must be a whole web address' ) && 'Four small contests' === Contest_Store::event( $eid )['tagline'], $r['text'] );
$r = fh_lk_post( array_merge( $ev_post, array( 'forum_link' => 'https://forum.example/threads/winter-fun.123/' ) ) );
check( 'the event: saved with its link and the linked tagline', $r['ok'] && 'https://forum.example/threads/winter-fun.123/' === Contest_Store::event( $eid )['forum_link'] && $ev_post['tagline'] === Contest_Store::event( $eid )['tagline'], $r['text'] );
$r = fh_lk_post( array_merge( $ev_post, array( 'tagline' => 'Chat in [the lounge](https://forum.example/threads/' . str_repeat( 'a', 200 ) . '.5/)' ) ) );
check( 'the one line under the title holds a long link (300 characters)', $r['ok'] && false !== strpos( Contest_Store::event( $eid )['tagline'], '.5/)' ), $r['text'] );
fh_lk_post( $ev_post );

// After a result: the link is not part of it, so it may still be added or corrected.
$c_done = fh_add_contest( array( 'title' => 'Frag box', 'short' => 'frag-box', 'kind' => 'byhand', 'from' => '2031-01-04', 'to' => '2031-01-06', 'closes_at' => '2031-01-06 21:00', 'how_to_enter' => 'Reply in the thread.', 'settings' => array() ) );
$gd     = array( 'event' => $eid, 'contest' => $c_done );
$sd     = fh_lk_screen( $gd );
preg_match_all( '#<form[^>]*data-fhe-do="record"[^>]*>(.*?)</form>#s', $sd, $rf );
preg_match_all( '#<input type="hidden" name="([a-z_]+)" value="([^"]*)"#', $rf[1][0] ?? '', $hh, PREG_SET_ORDER );
$hid = array();
foreach ( $hh as $x ) {
	$hid[ $x[1] ] = html_entity_decode( $x[2], ENT_QUOTES, 'UTF-8' );
}
$r      = fh_lk_post( array_merge( $hid, array( 'winner' => 'GobyGal', 'how' => 'Members voted', 'link' => '' ) ) );
$rec    = Contest_Store::raw( Contest_Store::RECORD . $c_done );
check( 'a result on record', $r['ok'] && null !== $rec, $r['text'] );
$sd = fh_lk_screen( $gd );
check( 'after the result the forum link box is not greyed', 1 === preg_match( '#<input type="text" inputmode="url" name="forum_link"[^>]*>#', $sd, $bm ) && false === strpos( $bm[0], 'disabled' ) );
$r = fh_lk_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_done, 'forum_link' => 'https://forum.example/threads/frag.9/' ) );
check( 'after the result the link can be added', $r['ok'] && 'https://forum.example/threads/frag.9/' === Contest_Store::contest( $c_done )['forum_link'], $r['text'] );
$r = fh_lk_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_done, 'forum_link' => 'https://forum.example/threads/frag.10/' ) );
check( '… and corrected', $r['ok'] && 'https://forum.example/threads/frag.10/' === Contest_Store::contest( $c_done )['forum_link'], $r['text'] );
$r = fh_lk_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_done, 'forum_link' => 'https://forum.example/threads/frag.11/', 'n' => '9' ) );
check( 'the locked fields stay locked (number refused, nothing saved)', ! $r['ok'] && false !== strpos( $r['text'], 'the number' ) && 'https://forum.example/threads/frag.10/' === Contest_Store::contest( $c_done )['forum_link'], $r['text'] );
check( 'the result on record never changed', $rec === Contest_Store::raw( Contest_Store::RECORD . $c_done ) );

echo "5. The public pages\n";
$html = fh_lk_page( 'winter-fun', 'photo' );
$b    = fh_lk_buttons( $html );
check( 'the open contest\'s page: ONE forum button, "Enter on the forum", to the contest\'s own link', 1 === count( $b ) && 'Enter on the forum (opens in a new tab)' === $b[0][2] && 'https://forum.example/threads/photo.77/' === $b[0][1] && 'fhe-btn' === $b[0][0], json_encode( $b ) );
check( '… it says it opens a new tab to screen readers', false !== strpos( $html, '<span class="fhe-sr"> (opens in a new tab)</span>' ) );
preg_match( '#<ul class="fhe-ev-facts">(.*?)</ul>#s', $html, $fm );
$facts = $fm[1] ?? '';
check( 'How to enter: the words are the link, the address is not printed', false !== strpos( $facts, '<a href="' . $long . '" rel="nofollow noopener">the Winter Fun thread</a>!' ) && false === strpos( $facts, '>' . $long ) && false === strpos( $facts, '[the Winter Fun' ), $facts );
preg_match( '#data-fhe-view="([^"]*)"#', $html, $vm );
$vj = html_entity_decode( $vm[1] ?? '', ENT_QUOTES, 'UTF-8' );
check( 'the view in the page stays plain text (no markup)', '' !== $vj && false === strpos( $vj, '<a' ) && false !== strpos( $vj, '[the Winter Fun thread]' ) && false === strpos( $vj, 'forum_link' ), $vj );
$view = View::build( Contest_Store::contest( $c_open ), Contest_Store::event( $eid ), Contest_Store::state( $c_open, Clock::now() ), Clock::now() );
check( 'the REST view: the same plain text, the same keys', false === strpos( wp_json_encode( $view ), '<a' ) && array( 'id', 'n', 'title', 'prize', 'url', 'closes', 'announce', 'how_to_enter', 'kind_label' ) === array_keys( $view['contest'] ) );

$c_up = fh_add_contest( array( 'title' => 'Later', 'short' => 'later', 'from' => '2031-01-10', 'to' => '2031-01-12', 'closes_at' => '2031-01-12 21:00' ) );
$b    = fh_lk_buttons( fh_lk_page( 'winter-fun', 'later' ) );
check( 'a contest with no link of its own: the event\'s link; not open yet: "See the forum thread", the quiet look', 1 === count( $b ) && 'See the forum thread (opens in a new tab)' === $b[0][2] && 'https://forum.example/threads/winter-fun.123/' === $b[0][1] && 'fhe-btn fhe-btn--quiet' === $b[0][0], json_encode( $b ) );
$b = fh_lk_buttons( fh_lk_page( 'winter-fun', 'frag-box' ) );
check( 'a decided contest: "See the forum thread"', 1 === count( $b ) && 0 === strpos( $b[0][2], 'See the forum thread' ) && 'https://forum.example/threads/frag.10/' === $b[0][1], json_encode( $b ) );

$ev = fh_lk_page( 'winter-fun' );
preg_match( '#<section class="fhe-ev-panel fhe-ev-onnow".*?</section>#s', $ev, $om );
$on = $om[0] ?? '';
$b  = fh_lk_buttons( $on );
check( 'the event page\'s "on now" panel: one forum button, "Enter on the forum"', 1 === count( $b ) && 0 === strpos( $b[0][2], 'Enter on the forum' ) && 'fhe-btn' === $b[0][0], $on );
check( '… the contest page button beside it in the quiet look', false !== strpos( $on, '<a class="fhe-btn fhe-btn--quiet" href="https://shop.test/giveaways/winter-fun/photo/">' ), $on );
check( '… its How to enter with the clean link', false !== strpos( $on, '>the Winter Fun thread</a>!' ) && false === strpos( $on, '[the Winter' ), $on );
check( 'the event page: one forum button only (in the panel)', 1 === count( fh_lk_buttons( $ev ) ) );
check( 'the tagline under the title: the words are the link', false !== strpos( $ev, '<p class="fhe-ev-lede">Four small contests — chat about them in <a href="https://forum.example/threads/lounge.5/" rel="nofollow noopener">the lounge</a></p>' ), substr( $ev, (int) strpos( $ev, 'fhe-ev-lede' ), 300 ) );
check( 'the contest card\'s How to enter: the clean link', 1 === preg_match( '#<p class="fhe-ev-cardc__how">Join in on the fun over on <a [^>]*>the Winter Fun thread</a>!</p>#', $ev ) );
$list = (string) Pages::list_html();
check( 'the Giveaways list card\'s tagline: the clean link', false !== strpos( $list, 'chat about them in <a href="https://forum.example/threads/lounge.5/" rel="nofollow noopener">the lounge</a>' ), substr( $list, 0, 0 ) );

// No link anywhere: no button.
fh_lk_post( array_merge( $ev_post, array( 'forum_link' => '' ) ) );
check( 'no link (contest or event): no button', array() === fh_lk_buttons( fh_lk_page( 'winter-fun', 'later' ) ) );
fh_lk_post( array_merge( $ev_post, array( 'forum_link' => 'https://forum.example/threads/winter-fun.123/' ) ) );

foreach ( array( 'fishotel', 'winter-lights' ) as $tid ) {
	$css = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/events/themes/' . $tid . '/theme.css' ) . (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/events/core/css/event.css' );
	check( 'the ' . $tid . ' look dresses the button (.fhe-btn and .fhe-btn--quiet)', false !== strpos( $css, '.fhe-btn' ) && false !== strpos( $css, '.fhe-btn--quiet' ) );
}

echo "6. The forum texts\n";
$owner = fh_lk_page( 'winter-fun', 'photo', true );
preg_match( '#<textarea readonly id="fhe-forum-' . $c_open . '-opening"[^>]*>(.*?)</textarea>#s', $owner, $tm );
$open = html_entity_decode( $tm[1] ?? '', ENT_QUOTES, 'UTF-8' );
check( 'the opening post: the words followed by the address', false !== strpos( $open, 'Join in on the fun over on the Winter Fun thread (' . $long . ')!' ), $open );
check( '… no [ ]( ) left', false === strpos( $open, '](' ) );
check( '… the thread link is not repeated (the post goes in that thread)', false === strpos( $open, 'forum.example/threads/photo.77/' ) && false === strpos( $open, 'Enter on the forum' ), $open );
$os = fh_lk_screen( $g );
check( 'the owner\'s screen gives the same opening post', false !== strpos( html_entity_decode( $os, ENT_QUOTES, 'UTF-8' ), 'Join in on the fun over on the Winter Fun thread (' . $long . ')!' ) );
$post = Event_Admin::event_post( $eid );
check( 'the event post: the tagline with the words followed by the address', false !== strpos( $post, 'chat about them in the lounge (https://forum.example/threads/lounge.5/)' ), $post );
check( '… a contest with a thread of its own: pointed to', false !== strpos( $post, 'Enter on the forum: https://forum.example/threads/photo.77/' ), $post );
check( '… a contest using the event\'s thread: not repeated', false === strpos( $post, 'Enter on the forum: https://forum.example/threads/winter-fun.123/' ) && false === strpos( $post, 'winter-fun.123' ), $post );

echo "7. Review fixes\n";
// A long site name is never cut: the whole site shows, only the path is cut.
$look = 'https://forum.example.com.secure-login-verify.example/threads/x';
check( 'shown: a long site name is kept whole (only the path is cut)', 0 === strpos( Links::shown( $look ), 'forum.example.com.secure-login-verify.example' ) && '…' === mb_substr( Links::shown( $look ), -1 ), Links::shown( $look ) );
check( '… and on the page the whole site name shows', false !== strpos( Links::html( 'Go ' . $look ), '>forum.example.com.secure-login-verify.example/…</a>' ), Links::html( 'Go ' . $look ) );
check( 'shown: a long site name without a path, as it is', 'forum.example.com.secure-login-verify.example' === Links::shown( 'https://forum.example.com.secure-login-verify.example/' ) );
check( 'shown: a short site still shows the start of the path', 'forum.example/community/threads…' === Links::shown( $long ) );
// A name before an @ would hide where the link goes.
check( 'name@ in a bare address: no link', false === strpos( Links::html( 'Go https://forum.example@evil.example/x' ), '<a' ) );
check( 'name@ in [words](address): no link', false === strpos( Links::html( '[the thread](https://forum.example@evil.example/x)' ), '<a' ) );
check( 'name@ in the forum link box: refused', null === Links::clean_link( 'https://forum.example@evil.example/x' ) );
// Look-alike site names (a % or a letter outside plain ASCII): no link.
check( 'a % in the site name: no link', false === strpos( Links::html( 'Go https://forum.example%40evil.example/x' ), '<a' ) && null === Links::clean_link( 'https://forum.example%40evil.example/x' ) );
check( 'a non-ASCII letter in the site name: no link', false === strpos( Links::html( 'Go https://f' . "\xD0\xBE" . 'rum.example/t' ), '<a' ) && null === Links::clean_link( 'https://f' . "\xD0\xBE" . 'rum.example/t' ) );
check( 'a non-ASCII letter in the path is fine', false !== strpos( Links::html( '[t](https://forum.example/caf' . "\xC3\xA9" . ')' ), '>t</a>' ) );
// The 200 limit counts letters, not bytes.
$cyr = str_repeat( "\xD0\x96", 150 );
check( 'link words: 150 Cyrillic letters are a link', false !== strpos( Links::html( '[' . $cyr . '](https://forum.example/t)' ), '>' . $cyr . '</a>' ) );
check( 'link words: 201 letters are not', false === strpos( Links::html( '[' . str_repeat( 'a', 201 ) . '](https://forum.example/t)' ), '<a href="https://forum.example/t" rel="nofollow noopener">a' ) );
check( 'link words: 200 letters are', false !== strpos( Links::html( '[' . str_repeat( 'a', 200 ) . '](https://forum.example/t)' ), '>' . str_repeat( 'a', 200 ) . '</a>' ) );
// No words: the brackets stay, the address is a short link.
check( 'empty words: the brackets stay as typed, the address a short link', '[ ](<a class="fhe-short" href="https://f.example/" rel="nofollow noopener" title="https://f.example/">f.example</a>)' === Links::html( '[ ](https://f.example/)' ), Links::html( '[ ](https://f.example/)' ) );
// Link words that are an address themselves would hide where it goes.
$h = Links::html( '[https://evil.example/](https://forum.example/)' );
check( 'link words that are an address: not used as link words', false === strpos( $h, '>https://evil.example/</a>' ) && false === strpos( $h, 'href="https://forum.example/" rel="nofollow noopener">https' ), $h );
check( '… and plain() leaves them as typed', '[https://evil.example/](https://forum.example/)' === Links::plain( '[https://evil.example/](https://forum.example/)' ) );
// The button checks its address too.
check( 'button(): no button for a javascript: address', '' === Links::button( 'javascript:x', true ) && '' === Links::button( 'ftp://forum.example/t', false ) );
check( 'clean_link(): a quote in the address is refused', null === Links::clean_link( "https://forum.example/t/it's" ) );
// A bare address never breaks over two lines in a narrow card.
check( 'a bare address carries the short-link class', false !== strpos( Links::html( 'Go ' . $long ), '<a class="fhe-short" href=' ) );
$ecss = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/events/core/css/event.css' );
check( '… the class keeps it on one line (layout only, no colour)', 1 === preg_match( '#\.fhe-short\s*\{([^}]*)\}#', $ecss, $sm ) && false !== strpos( $sm[1], 'white-space: nowrap' ) && false !== strpos( $sm[1], 'text-overflow: ellipsis' ) && false !== strpos( $sm[1], 'max-width: 100%' ) && 0 === preg_match( '/color|background|#[0-9a-f]{3}/i', $sm[1] ), $sm[0] ?? '' );
// The owner's screens.
$screen = fh_lk_screen( $g );
// 0.46.34: no length limit on the box itself; the server refuses a text over 5,000 letters with its count (rich-test.php).
check( 'How to enter: the plain box has no maxlength (no silent cut of a link)', 1 === preg_match( '#<textarea id="fhe-how-plain-[a-z0-9_]+" name="how_to_enter" rows="8" class="large-text fhe-how__plain" data-fhe-how-plain>#', $screen ) );
check( 'the forum link box: the plugin\'s own sentence speaks (text box with a web-address keyboard)', 1 === preg_match( '#<input type="text" inputmode="url" name="forum_link" maxlength="500" class="regular-text"#', $screen ) );
$sd = fh_lk_screen( $gd );
check( 'after a result the locked notice says the forum thread link can still change', 1 === preg_match( '#fhe-locked">[^<]*the forum thread link#', $sd ), substr( $sd, (int) strpos( $sd, 'fhe-locked' ), 300 ) );
// The event post: a contest whose own link is the event's (a slash apart) is not pointed to.
fh_lk_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_up, 'forum_link' => 'https://forum.example/threads/winter-fun.123' ) );
$post = Event_Admin::event_post( $eid );
check( 'the event post: a contest\'s own link that is the event\'s thread (no trailing slash) is not repeated', false === strpos( $post, 'winter-fun.123' ) && false !== strpos( $post, 'Enter on the forum: https://forum.example/threads/photo.77/' ), $post );
fh_lk_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_up, 'forum_link' => '' ) );
// A new event keeps its forum link.
$r = fh_lk_post( array( 'todo' => 'event_new', 'title' => 'Spring Fun', 'short' => 'spring-fun', 'theme' => 'fixture', 'first_day' => '2031-03-01', 'last_day' => '2031-03-05', 'closes' => '21:00', 'forum_link' => 'https://forum.example/threads/spring-fun.7/', 'split_n' => '1', 'split_d' => '5' ) );
$new = null;
foreach ( Contest_Store::defs()['events'] as $x ) {
	if ( 'spring-fun' === $x['short'] ) {
		$new = $x;
	}
}
check( 'a new event is made with its forum thread link', $r['ok'] && is_array( $new ) && 'https://forum.example/threads/spring-fun.7/' === $new['forum_link'], $r['text'] );

fh_finish();
