<?php
/**
 * The core fixes after the reviews of the merged build:
 *   - a press from a page that showed an older contest is refused: every
 *     button posts what its page showed (`seen`); Pick another from a
 *     second tab never sets aside the winner it did not show; a press
 *     without `seen` is refused; the site's own acts are not checked
 *   - a stale contest Save or event Save does not put back older words
 *     (refused, and the typed form is not kept)
 *   - an event with a drawing started or a result stays on the Giveaways
 *     page: the screen says so and points to "End the event"
 *   - "Next step" names a button only when it is there
 *   - the entries help printed once on the drawing's screen
 *   - "It closes at 9:00 PM", not 21:00
 *   - a kind's owner_note() and a field's maxlength
 *   - names on the public pages: no right-to-left override, no entity
 *     for a control character turned into that character
 *   - /giveaways/<x>/<y>/ with <x> no event is left to WordPress's pages
 *   - a theme's art.js is loaded before its theme.js
 *
 * Run from the plugin root:  php includes/sections/events/tests/core-fixes-test.php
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
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Event_Admin;
use FisHotel\Misc\Sections\Events\Core\Event_Pages;
use FisHotel\Misc\Sections\Events\Core\Kind_Base;
use FisHotel\Misc\Sections\Events\Core\Registry;

fh_core_fixtures();
fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );
Clock::freeze( new DateTimeImmutable( '2031-01-04 10:00', new DateTimeZone( 'America/Chicago' ) ) );

function fh_slash( $v ) {
	return is_array( $v ) ? array_map( 'fh_slash', $v ) : addslashes( (string) $v );
}
/** Post one form as it is (no `seen` added): [ text, ok ]. */
function fh_post( array $fields ) {
	$_POST    = fh_slash( array_merge( array( 'action' => 'fishotel_events_contest' ), $fields ) );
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
		'form' => is_array( $m ) ? $m['form'] : null,
	);
}
/** The owner's screen. */
function fh_screen( array $get ) {
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	$_GET               = array_merge( array( 'page' => 'fishotel-misc-events', 'tab' => 'events' ), $get );
	ob_start();
	Admin::render_page();
	return fh_keep_screen( (string) ob_get_clean(), $_GET );
}
/** The hidden fields of one form on a screen: the form with data-fhe-do="$do", or the form of class $class. */
function fh_form( $html, $do, $class = '' ) {
	$re = '' !== $class ? '#<form[^>]*class="' . preg_quote( $class, '#' ) . '"[^>]*>(.*?)</form>#s' : '#<form[^>]*data-fhe-do="' . preg_quote( $do, '#' ) . '"[^>]*>(.*?)</form>#s';
	if ( ! preg_match( $re, $html, $m ) ) {
		return array();
	}
	preg_match_all( '#<input type="hidden" name="([a-z_]+)" value="([^"]*)"#', $m[1], $mm, PREG_SET_ORDER );
	$out = array();
	foreach ( $mm as $x ) {
		$out[ $x[1] ] = html_entity_decode( $x[2], ENT_QUOTES, 'UTF-8' );
	}
	return $out;
}
/** What a person reads. */
function fh_words( $html ) {
	return html_entity_decode( strip_tags( (string) preg_replace( '#<(script|textarea)\b.*?</\1>#s', ' ', $html ) ), ENT_QUOTES, 'UTF-8' );
}

$c1  = fh_add_contest( array( 'title' => 'Photo', 'short' => 'photo', 'from' => '2031-01-01', 'to' => '2031-01-03', 'closes_at' => '2031-01-03 21:00', 'announce_on' => '2031-01-04' ), array( 'public' => false ) );
$eid = Contest_Store::contest( $c1 )['event'];
$get = array( 'event' => $eid, 'contest' => $c1 );

echo "1. A press from a page that showed an older contest\n";
$tab_a = fh_form( fh_screen( $get ), 'save_entries' );
$tab_b = fh_form( fh_screen( $get ), 'save_entries' );
check( 'every button posts what its page showed (seen)', isset( $tab_a['seen'] ) && preg_match( '/^0-[0-9a-f]{12}$/', $tab_a['seen'] ), json_encode( $tab_a ) );
$r = fh_post( array_merge( $tab_a, array( 'entries' => "Ann\nBob\nCy\nDee" ) ) );
check( 'tab A saves the list', $r['ok'], $r['text'] );
$r = fh_post( array_merge( $tab_b, array( 'entries' => "Old list" ) ) );
check( 'tab B (opened before) is refused: nothing done, "look again"', ! $r['ok'] && false !== strpos( $r['text'], 'changed since this page was opened' ) && "Ann\nBob\nCy\nDee" === Contest_Store::state( $c1, Clock::now() )['input']['entries_text'], $r['text'] );
$r = fh_post( array( 'todo' => 'act', 'event' => $eid, 'contest' => $c1, 'do' => 'record', 'payload' => '' ) );
check( 'a press without seen is refused ("Reload the page")', ! $r['ok'] && false !== strpos( $r['text'], 'Reload the page' ) && null === Contest_Store::state( $c1, Clock::now() )['record'], $r['text'] );
$r = fh_post( array_merge( fh_form( fh_screen( $get ), 'record' ), array() ) );
check( 'the same press from a fresh page records the winner', $r['ok'] && 'Ann' === Contest_Store::state( $c1, Clock::now() )['record']['lines'][0]['name'], $r['text'] );
$tab_a = fh_form( fh_screen( $get ), 'pick_another' );
$tab_b = fh_form( fh_screen( $get ), 'pick_another' );
check( '… the Pick another form says one line is on the record', 0 === strpos( (string) ( $tab_a['seen'] ?? '' ), '1-' ), json_encode( $tab_a ) );
$r = fh_post( array_merge( $tab_a, array( 'reason' => 'Ann did not claim' ) ) );
check( 'tab A: Pick another sets Ann aside, Bob wins', $r['ok'] && 2 === count( Contest_Store::state( $c1, Clock::now() )['record']['lines'] ), $r['text'] );
$r     = fh_post( array_merge( $tab_b, array( 'reason' => 'Ann did not claim' ) ) );
$lines = Contest_Store::state( $c1, Clock::now() )['record']['lines'];
check( 'tab B, still showing Ann: refused with "The winner changed … look again", Bob still stands', ! $r['ok'] && false !== strpos( $r['text'], 'The winner changed since this page was opened' ) && 2 === count( $lines ) && 'Bob' === $lines[1]['name'] && '' === $lines[1]['reason'], $r['text'] . ' ' . json_encode( $lines ) );
$r = fh_post( array_merge( fh_form( fh_screen( $get ), 'pick_another' ), array( 'reason' => 'Bob did not claim' ) ) );
$lines = Contest_Store::state( $c1, Clock::now() )['record']['lines'];
check( 'after looking again, Pick another sets Bob aside with his own reason', $r['ok'] && 3 === count( $lines ) && 'Bob did not claim' === $lines[1]['reason'] && 'Cy' === $lines[2]['name'], $r['text'] );
$r = Contest_Store::run_act( $c1, 'pick_another', array( 'reason' => 'by the site' ), new Ctx( Clock::now(), 'Site', 'random_int', 'core' ) );
check( 'the site\'s own acts (no page) are not checked', '' === $r['error'], $r['error'] );
check( 'seen is a name core keeps for itself (the contract refuses it as a kind\'s field name)', false !== strpos( (string) file_get_contents( __DIR__ . '/contract-test.php' ), "'payload', 'seen'" ) );

echo "2. A stale Save does not put back older words\n";
$c2    = fh_add_contest( array( 'title' => 'Weigh', 'short' => 'weigh', 'from' => '2031-01-05', 'to' => '2031-01-07', 'closes_at' => '2031-01-07 21:00', 'announce_on' => '2031-01-08' ) );
$get2  = array( 'event' => $eid, 'contest' => $c2 );
$tab_a = fh_form( fh_screen( $get2 ), '', 'fhe-form-contest' );
$tab_b = fh_form( fh_screen( $get2 ), '', 'fhe-form-contest' );
check( 'the contest\'s Save form posts seen', isset( $tab_a['seen'] ) && '' !== $tab_a['seen'] );
$r = fh_post( array_merge( $tab_a, array( 'title' => 'Weigh-in', 'prize' => 'The new prize' ) ) );
check( 'tab A saves a new title and prize', $r['ok'] && 'Weigh-in' === Contest_Store::contest( $c2 )['title'], $r['text'] );
$r = fh_post( array_merge( $tab_b, array( 'title' => 'Weigh', 'prize' => 'A test prize' ) ) );
check( 'tab B (opened before) is refused; the newer words stay', ! $r['ok'] && false !== strpos( $r['text'], 'changed since this page was opened' ) && 'Weigh-in' === Contest_Store::contest( $c2 )['title'] && 'The new prize' === Contest_Store::contest( $c2 )['prize'], $r['text'] );
check( '… and the older words are not kept for the form (the page shows what is stored)', array() === $r['form'], json_encode( $r['form'] ) );
$r = fh_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c2, 'title' => 'Weigh-in 2' ) );
check( 'a Save with no seen (an older page) still saves', $r['ok'] && 'Weigh-in 2' === Contest_Store::contest( $c2 )['title'], $r['text'] );
$ev_a = fh_form( fh_screen( array( 'event' => $eid ) ), '', 'fhe-form-event' );
$ev_b = $ev_a;
$base = array( 'title' => 'Winter Fun', 'short' => 'winter-fun', 'theme' => 'fixture', 'first_day' => '2031-01-01', 'last_day' => '2031-01-12', 'closes' => '21:00' );
$r    = fh_post( array_merge( $ev_a, $base, array( 'tagline' => 'Newer words' ) ) );
check( 'the event\'s Save form posts seen; tab A saves', isset( $ev_a['seen'] ) && $r['ok'] && 'Newer words' === Contest_Store::event( $eid )['tagline'], $r['text'] );
$r = fh_post( array_merge( $ev_b, $base, array( 'tagline' => 'Older words' ) ) );
check( 'tab B is refused; the newer words stay', ! $r['ok'] && 'Newer words' === Contest_Store::event( $eid )['tagline'], $r['text'] );
fh_add_contest( array( 'title' => 'Later', 'short' => 'later', 'from' => '2031-01-08', 'to' => '2031-01-09', 'closes_at' => '2031-01-09 21:00', 'announce_on' => '2031-01-10' ) );
$ev_c = fh_form( fh_screen( array( 'event' => $eid ) ), '', 'fhe-form-event' );
$r    = fh_post( array_merge( $ev_c, $base, array( 'tagline' => 'After adding' ) ) );
check( 'a contest added meanwhile does not make the event\'s Save stale', $r['ok'], $r['text'] );

echo "3. An event with a result stays on the Giveaways page\n";
$r    = fh_post( array( 'todo' => 'event_new', 'title' => 'Other Fun', 'short' => 'other-fun', 'theme' => 'fixture', 'first_day' => '2031-01-01', 'last_day' => '2031-01-06', 'closes' => '21:00', 'tagline' => 'x', 'split_n' => '1', 'split_d' => '6' ) );
$e3   = Contest_Store::event_by_short( 'other-fun' )['id'];
$c3   = (string) array_values( Contest_Store::event( $e3 )['contests'] )[0];
Contest_Store::change_defs(
	function ( array $defs ) use ( $c3 ) {
		$defs['contests'][ $c3 ]['kind'] = 'fixture';
		return $defs;
	}
);
$r    = fh_post( array( 'todo' => 'event_save', 'event' => $eid, 'public_only' => '1', 'public' => '1' ) );
check( 'an event with a result can be put on the page', $r['ok'] && true === Contest_Store::event( $eid )['public'], $r['text'] );
$s = fh_screen( array( 'event' => $eid ) );
check( 'its screen says it stays, points to "End the event", and offers no "Take it off" button', false !== strpos( fh_words( $s ), 'This event stays on the Giveaways page' ) && false !== strpos( fh_words( $s ), 'End the event' ) && false === strpos( $s, 'Take it off the Giveaways page' ) );
$r = fh_post( array( 'todo' => 'event_save', 'event' => $eid, 'public_only' => '1', 'public' => '0' ) );
check( 'taking it off is refused (a page opened before the result)', ! $r['ok'] && true === Contest_Store::event( $eid )['public'] && false !== strpos( $r['text'], 'End the event' ), $r['text'] );
fh_post( array( 'todo' => 'event_save', 'event' => $e3, 'public_only' => '1', 'public' => '1' ) );
$r = fh_post( array( 'todo' => 'event_save', 'event' => $e3, 'public_only' => '1', 'public' => '0' ) );
check( 'an event with nothing on record can still be taken off', $r['ok'] && false === Contest_Store::event( $e3 )['public'], $r['text'] );
Contest_Store::run_act( $c3, 'save_entries', array( 'entries' => 'Ann' ), Ctx::live() );
Contest_Store::run_act( $c3, 'start', array(), Ctx::live() );
fh_post( array( 'todo' => 'event_save', 'event' => $e3, 'public_only' => '1', 'public' => '1' ) );
$r = fh_post( array( 'todo' => 'event_save', 'event' => $e3, 'public_only' => '1', 'public' => '0' ) );
check( '… but not once a drawing has started (no result yet)', ! $r['ok'] && true === Contest_Store::event( $e3 )['public'], $r['text'] );

echo "4. Next step names a button only when it is there\n";
$c4   = fh_add_contest( array( 'title' => 'Draw', 'short' => 'draw', 'kind' => 'drawing', 'from' => '2031-01-10', 'to' => '2031-01-11', 'closes_at' => '2031-01-11 21:00', 'announce_on' => '2031-01-12', 'settings' => array( 'seed_from' => 'site' ) ) );
$get4 = array( 'event' => $eid, 'contest' => $c4 );
Clock::freeze( new DateTimeImmutable( '2031-01-12 10:00', new DateTimeZone( 'America/Chicago' ) ) );
$s = fh_words( fh_screen( $get4 ) );
check( 'a closed drawing with no list: "save the list … The button to pick the winner appears after that"', false !== strpos( $s, 'Next step: save the list of entries' ) && false === strpos( $s, 'pick the winner with the button' ), substr( $s, 0, 400 ) );
$s = fh_words( fh_screen( $get2 ) );
check( 'closed with its button: "pick the winner with the button"', false !== strpos( $s, 'Next step: pick the winner with the button' ) );
$m = new ReflectionMethod( Event_Admin::class, 'next_step_contest' );
$m->setAccessible( true );
$w = $m->invoke( null, 'closed', true, array() );
check( 'closed with nothing offered (a game nobody played in): says what is missing and the way out', false !== strpos( $w, 'No winner can be picked here' ) && false !== strpos( $w, 'End the event' ) && false === strpos( $w, 'with the button' ), $w );

echo "5. The drawing's screen: the entries help once\n";
Clock::freeze( new DateTimeImmutable( '2031-01-04 10:00', new DateTimeZone( 'America/Chicago' ) ) );
$help = Registry::kinds()['drawing']->entries_help();
$s    = fh_screen( array( 'event' => $eid, 'contest' => $c4 ) );
check( 'the help is on the screen once', 1 === substr_count( $s, esc_html( $help ) ), (string) substr_count( $s, esc_html( $help ) ) );

echo "6. Words and fields\n";
$s = fh_words( fh_screen( array( 'event' => $eid ) ) );
check( '"Add a contest": it closes at 9:00 PM, not 21:00', false !== strpos( $s, 'It closes at 9:00 PM shop time' ) && false === strpos( $s, 'at 21:00' ) );
$f = new ReflectionMethod( Event_Admin::class, 'kind_field' );
$f->setAccessible( true );
check( 'a text field with maxlength prints it', false !== strpos( $f->invoke( null, 'winner', array( 'label' => 'Winner', 'type' => 'text', 'maxlength' => 60 ), '' ), 'maxlength="60"' ) );
check( '… a url field too; a field without it prints none', false !== strpos( $f->invoke( null, 'u', array( 'label' => 'U', 'type' => 'url', 'maxlength' => 9 ), '' ), 'type="url"' ) && false === strpos( $f->invoke( null, 'w', array( 'label' => 'W', 'type' => 'text' ), '' ), 'maxlength' ) );
$src = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/events/core/class-event-admin.php' );
check( 'a kind\'s owner_note(): asked inside a catch, printed with esc_html (kinds/game\'s own test checks its sentences)', false !== strpos( $src, "method_exists( \$k, 'owner_note' )" ) && false !== strpos( $src, "'<p class=\"notice notice-info inline fhe-kind-note\">' . esc_html( \$note )" ) );

echo "7. Names on the public pages\n";
check( 'a right-to-left override is left out', 'Evilgnp.exe' === Event_Pages::h( "Evil\u{202E}gnp.exe" ) && 'AB' === Event_Pages::h( "A\u{2067}B" ) );
check( 'an entity for a line break or an override is shown as typed', 'Tom&amp;#10;Fake' === Event_Pages::h( 'Tom&#10;Fake' ) && 'A&amp;#x202E;B' === Event_Pages::h( 'A&#x202E;B' ) && '&amp;NewLine;' === Event_Pages::h( '&NewLine;' ) );
check( '… other text escaped once, as before', 'Tang &lt; Tamer &amp; &#233; &lt;b&gt;' === Event_Pages::h( 'Tang &lt; Tamer &amp; &#233; <b>' ) );
$k = new class() extends Kind_Base {
	public function id() { return 'x'; }
	public function label() { return 'x'; }
	public function shows() { return 'names'; }
	public function fields() { return array(); }
	public function clean( array $posted, array $old, $locked ) { return array(); }
	public function actions( array $c, array $state, \FisHotel\Misc\Sections\Events\Core\Ctx $ctx ) { return array(); }
	public function act( $do, array $c, array $state, array $input, \FisHotel\Misc\Sections\Events\Core\Ctx $ctx ) { return array(); }
	public function label_for( array $record ) { return ''; }
};
$html = $k->record_html( array(), array( 'result' => array( 'winners' => array( "Eve\u{202E}x" ), 'lines' => array( array( 'name' => 'Tom&#10;Fake', 'reason' => '', 'at' => '' ) ) ) ) );
check( 'the default record_html() does the same', false !== strpos( $html, 'Evex' ) && false !== strpos( $html, 'Tom&amp;#10;Fake' ), $html );

echo "8. /giveaways/<x>/<y>/ when <x> is no event\n";
$fh_req = is_callable( array( Pages::class, 'request' ) );
check( 'an event\'s contest stays ours', $fh_req && array( 'fhe_giveaways' => 'winter-fun', 'fhe_contest' => 'photo' ) === Pages::request( array( 'fhe_giveaways' => 'winter-fun', 'fhe_contest' => 'photo' ) ) );
check( 'a page two levels under a "giveaways" page is left to WordPress', $fh_req && array( 'pagename' => 'giveaways/rules/prizes' ) === Pages::request( array( 'fhe_giveaways' => 'rules', 'fhe_contest' => 'prizes' ) ) );
check( 'one-part addresses and other requests untouched', $fh_req && array( 'fhe_giveaways' => 'rules' ) === Pages::request( array( 'fhe_giveaways' => 'rules' ) ) && array( 'p' => '3' ) === Pages::request( array( 'p' => '3' ) ) );
check( 'the filter is added by Pages::init()', false !== strpos( (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/events/class-pages.php' ), "add_filter( 'request', array( self::class, 'request' ) )" ) );

echo "9. A theme's art.js\n";
// Inside the plugin (a theme outside it has no web address, so nothing of it is loaded); removed at the end.
$tmp = __DIR__ . '/tmp-art-' . getmypid() . '/';
register_shutdown_function(
	function () use ( $tmp ) {
		foreach ( array( 'theme.json', 'theme.css', 'theme.js', 'art.js' ) as $fn ) {
			@unlink( $tmp . 'themes/arty/' . $fn ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		@rmdir( $tmp . 'themes/arty' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		@rmdir( $tmp . 'themes' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		@rmdir( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
);
@mkdir( $tmp . 'themes/arty', 0777, true );
file_put_contents( $tmp . 'themes/arty/theme.json', '{"id":"arty","label":"Arty","places":{"head":"x"},"pairs":[["--fhe-text","--fhe-bg"]]}' );
file_put_contents( $tmp . 'themes/arty/theme.css', '.fhe-theme-arty { --fhe-text: #000; }' );
file_put_contents( $tmp . 'themes/arty/theme.js', '// x' );
file_put_contents( $tmp . 'themes/arty/art.js', '// x' );
add_filter(
	'fishotel_events_module_dirs',
	function ( $d ) use ( $tmp ) {
		$d[] = $tmp;
		return $d;
	}
);
Registry::reset();
$a = Event_Pages::assets( array( 'theme' => 'arty' ), null );
$h = array_column( $a, 'handle' );
$i = array_search( 'fhe-theme-arty-art', $h, true );
$theme_js = array_values( array_filter( $a, function ( $x ) { return 'js' === $x['type'] && 'fhe-theme-arty' === $x['handle']; } ) );
check( 'art.js is loaded, and theme.js waits for it', false !== $i && $theme_js && array( 'fhe-theme-arty-art' ) === $theme_js[0]['deps'], json_encode( $a ) );
fh_finish();
