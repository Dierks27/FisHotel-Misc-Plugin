<?php
/**
 * The core fixes after the owner's and the visitors' walks on real test
 * sites (second fix round):
 *   1. a refused button gives back what was typed or pasted: the screen
 *      comes back with the posted values in their boxes (a pasted drawing
 *      list, a by-hand winner, a closest guess's true weight, the contest
 *      and event forms) for every kind, without the kind doing anything;
 *      once, for this owner only, escaped; never after a refusal because
 *      the contest changed meanwhile (the page shows what is stored)
 *   2. a kind that keeps its saved list elsewhere gets it back in its box
 *      (the field's own default), not an empty box
 *   3. "Split into contests" leaves how the winner is picked unchosen: the
 *      screen says choose it first, offers no button, and no winner can be
 *      recorded until it is chosen; the event's next step follows what is
 *      really missing
 *   4. a logged-in customer posting an owner action gets 403, not 500
 *   5. the kind folder source check is remembered per folder by each
 *      file's size, times and inode (one autoloaded option), never serves
 *      an older answer for a changed file, and is not remembered while a
 *      file has just changed
 *   6. a closed contest whose kind says what is missing (no game chosen)
 *      says "do what the note below says", not "nothing to pick from"
 *   7. the opening post gives the day the winner is announced; a set-aside
 *      reason does not run into the time
 *   8. the Giveaways list: "No winners drawn yet" is not said beside event
 *      cards with winners; practice rounds a contest's Start fresh
 *      clears are kept but not listed; while a contest uses a game, the
 *      Games tab offers no second "Save the winner"; the Games tab says "Web address word"
 *
 * Run from the plugin root:  php includes/sections/events/tests/walk-fixes-test.php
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
use FisHotel\Misc\Sections\Events\Giveaways;
use FisHotel\Misc\Sections\Events\Pages;
use FisHotel\Misc\Sections\Events\Store;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Event_Admin;
use FisHotel\Misc\Sections\Events\Core\Kind_Base;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Core\View;

fh_core_fixtures();
fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );
global $wpdb;
$wpdb->create_scores_table();
$fh_zone = new DateTimeZone( 'America/Chicago' );
Clock::freeze( new DateTimeImmutable( '2031-01-08 10:00', $fh_zone ) );

function fh_slash( $v ) {
	return is_array( $v ) ? array_map( 'fh_slash', $v ) : addslashes( (string) $v );
}
/** Post one form as the browser does: [ text, ok, form ]. */
function fh_post( array $fields, array $caps = array( 'manage_options' ) ) {
	$_POST    = fh_slash( array_merge( array( 'action' => 'fishotel_events_contest' ), $fields ) );
	$_REQUEST = $_POST + array( '_wpnonce' => 'nonce-fishotel_events_contest' );
	unset( $GLOBALS['fh_transients']['fhe_msg_1'] );
	$GLOBALS['fh_caps']     = $caps;
	$GLOBALS['fh_die_code'] = null;
	$stop                   = '';
	try {
		Event_Admin::handle();
	} catch ( Fh_Stop $e ) {
		$stop = $e->getMessage();
	}
	$m = $GLOBALS['fh_transients']['fhe_msg_1'] ?? null;
	return array(
		'text' => is_array( $m ) ? (string) $m['text'] : '',
		'ok'   => is_array( $m ) && 'success' === $m['type'],
		'form' => is_array( $m ) ? $m['form'] : null,
		'stop' => $stop,
	);
}
/** The owner's screen. */
function fh_screen( array $get ) {
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	$_GET               = array_merge( array( 'page' => 'fishotel-misc-events', 'tab' => 'events' ), $get );
	ob_start();
	Admin::render_page();
	return (string) ob_get_clean();
}
/** The screen the answer redirects to (it carries fhe_msg, so the kept message and form are shown). */
function fh_back( array $get ) {
	return fh_screen( array_merge( $get, array( 'fhe_msg' => 'ev' ) ) );
}
/** The fields one form of a screen posts (hidden and filled), as a browser would: by data-fhe-do or by class. */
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
/** What a box named $name shows on a screen (a textarea's text or an input's value), decoded; null when absent. */
function fh_box( $html, $name, $do = '' ) {
	if ( '' !== $do ) {
		if ( ! preg_match( '#<form[^>]*data-fhe-do="' . preg_quote( $do, '#' ) . '"[^>]*>(.*?)</form>#s', $html, $f ) ) {
			return null;
		}
		$html = $f[1];
	}
	$q = preg_quote( $name, '#' );
	if ( preg_match( '#<textarea name="' . $q . '"[^>]*>(.*?)</textarea>#s', $html, $m ) ) {
		return html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
	}
	if ( preg_match( '#<input type="(?:text|url|number|date)" name="' . $q . '"[^>]*? value="([^"]*)"#', $html, $m ) ) {
		return html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
	}
	return null;
}
/** What a person reads. */
function fh_words( $html ) {
	return html_entity_decode( strip_tags( (string) preg_replace( '#<(script|textarea|option)\b.*?</\1>#s', ' ', $html ) ), ENT_QUOTES, 'UTF-8' );
}
function fh_state( $cid ) {
	return Contest_Store::state( $cid, Clock::now() );
}

echo "1. A refused button gives back what was typed\n";
// A closed drawing, most tickets per person 2 (as the owner's Finale and contest 1).
$c_draw = fh_add_contest( array( 'title' => 'Snapshot', 'short' => 'snapshot', 'kind' => 'drawing', 'from' => '2031-01-01', 'to' => '2031-01-03', 'closes_at' => '2031-01-03 21:00', 'announce_on' => '2031-01-04', 'settings' => array( 'max_tickets' => 2, 'seed_from' => 'site' ) ) );
$eid    = Contest_Store::contest( $c_draw )['event'];
$g_draw = array( 'event' => $eid, 'contest' => $c_draw );
$names  = array();
for ( $i = 1; $i <= 36; $i++ ) {
	$names[] = 'Reefer' . $i;
}
$names[]  = 'TangTamer, 2';
$names[]  = 'ClownCarl x3';
$names[]  = 'Odd </textarea><script>alert(1)</script> Name';
$pasted   = implode( "\n", $names );
$screen   = fh_screen( $g_draw );
check( 'the drawing offers "Save the list" with an empty box', '' === fh_box( $screen, 'entries', 'save_entries' ), (string) fh_box( $screen, 'entries', 'save_entries' ) );
$r = fh_post( array_merge( fh_form( $screen, 'save_entries' ), array( 'entries' => $pasted ) ) );
check( 'Save refuses the ", 2" and the three-ticket lines', ! $r['ok'] && false !== strpos( $r['text'], 'TangTamer' ) && false !== strpos( $r['text'], 'ClownCarl' ) && empty( fh_state( $c_draw )['input'] ), $r['text'] );
$back = fh_back( $g_draw );
check( 'the screen comes back with the 39 pasted lines in the box, exactly', $pasted === fh_box( $back, 'entries', 'save_entries' ), substr( (string) fh_box( $back, 'entries', 'save_entries' ), 0, 80 ) );
check( '… escaped: the line with markup is text in the box, no script on the page', false === strpos( $back, '<script>alert(1)' ) && false !== strpos( $back, '&lt;/textarea&gt;&lt;script&gt;' ) );
check( '… and the refusal is shown above it', false !== strpos( fh_words( $back ), 'TangTamer' ) );
check( 'shown once: the next visit shows what is stored (an empty box)', '' === fh_box( fh_screen( $g_draw ), 'entries', 'save_entries' ) );
check( 'kept for this owner only, under his own key, for one minute', in_array( get_transient( 'fhe_msg_2' ), array( null, false ), true ) && Event_Admin::MSG_TTL <= 60 );

$fixed = str_replace( array( 'TangTamer, 2', 'ClownCarl x3', 'Odd </textarea><script>alert(1)</script> Name' ), array( 'TangTamer x2', 'ClownCarl x2', 'OddName' ), $pasted );
$r     = fh_post( array_merge( fh_form( fh_screen( $g_draw ), 'save_entries' ), array( 'entries' => $fixed ) ) );
check( 'fixed and saved', $r['ok'] && $fixed === (string) fh_state( $c_draw )['input']['entries_text'], $r['text'] );
$tab_a = fh_form( fh_screen( $g_draw ), 'save_entries' );
$tab_b = fh_form( fh_screen( $g_draw ), 'save_entries' );
$r     = fh_post( array_merge( $tab_a, array( 'entries' => "Ann\nBob" ) ) );
$r     = fh_post( array_merge( $tab_b, array( 'entries' => "Old\nList" ) ) );
check( 'a press from a page opened before another change: refused, and the box shows what is stored (not the older typing)', ! $r['ok'] && "Ann\nBob" === fh_box( fh_back( $g_draw ), 'entries', 'save_entries' ) && array() === $r['form'], json_encode( $r['form'] ) );

// I already know the winner: a name that is too long.
$c_hand = fh_add_contest( array( 'title' => 'Tank', 'short' => 'tank', 'kind' => 'byhand', 'from' => '2031-01-01', 'to' => '2031-01-03', 'closes_at' => '2031-01-03 21:00', 'settings' => array() ) );
$g_hand = array( 'event' => $eid, 'contest' => $c_hand );
$long   = str_repeat( 'O\'Reefer', 9 );
$r      = fh_post( array_merge( fh_form( fh_screen( $g_hand ), 'record' ), array( 'winner' => $long ) ) );
check( 'a by-hand winner refused (too long): nothing recorded', ! $r['ok'] && null === fh_state( $c_hand )['record'], $r['text'] );
check( '… the typed name is back in its box', $long === fh_box( fh_back( $g_hand ), 'winner', 'record' ) );

// Closest guess: a true weight that cannot be read; and the saved guesses in their box.
$c_close = fh_add_contest( array( 'title' => 'Weigh', 'short' => 'weigh', 'kind' => 'closest', 'from' => '2031-01-01', 'to' => '2031-01-03', 'closes_at' => '2031-01-03 21:00', 'settings' => array() ) );
$g_close = array( 'event' => $eid, 'contest' => $c_close );
$guesses = "ReefDad42 1250\nGobyGal 1.3 g\nKelpBo 1,240 mg";
$r       = fh_post( array_merge( fh_form( fh_screen( $g_close ), 'save_entries' ), array( 'entries' => $guesses ) ) );
check( 'the guesses are saved', $r['ok'], $r['text'] );
check( 'the saved guesses come back in their box (the kind keeps them elsewhere; its default is used)', $guesses === fh_box( fh_screen( $g_close ), 'entries', 'save_entries' ), (string) fh_box( fh_screen( $g_close ), 'entries', 'save_entries' ) );
$r = fh_post( array_merge( fh_form( fh_screen( $g_close ), 'decide' ), array( 'truth' => 'about a gram' ) ) );
check( 'a true weight that cannot be read is refused', ! $r['ok'] && null === fh_state( $c_close )['record'], $r['text'] );
check( '… and stays typed in its box', 'about a gram' === fh_box( fh_back( $g_close ), 'truth', 'decide' ) );

// The contest form (a kind's settings) and the event form.
$sv = fh_form( fh_screen( $g_draw ), '', 'fhe-form-contest' );
$r  = fh_post( array_merge( $sv, array( 'title' => 'Snapshot Week', 'kind' => 'drawing', 'k' => array( 'max_tickets' => '2', 'seed_from' => 'pieces', 'pieces' => "GobyGal K7Q2\nReefDad42 | blue42" ) ) ) );
check( 'a contest Save the kind refuses (a seed piece without "|")', ! $r['ok'] && 'Snapshot' === Contest_Store::contest( $c_draw )['title'], $r['text'] );
$back = fh_back( $g_draw );
check( '… comes back with the typed title and the typed pieces, their box opened', 'Snapshot Week' === fh_box( $back, 'title' ) && "GobyGal K7Q2\nReefDad42 | blue42" === fh_box( $back, 'k[pieces]' ) && 1 === preg_match( '#data-fhe-open="1">(?:(?!</div>).)*name="k\[pieces\]"#s', $back ), var_export( fh_box( $back, 'title' ), true ) . ' ' . var_export( preg_match( '#data-fhe-open="1">(?:(?!</div>).)*name="k\[pieces\]"#s', $back ), true ) );
$r = fh_post( array( 'todo' => 'event_new', 'title' => 'Spring Fun', 'short' => 'Not A Word', 'theme' => 'fixture', 'first_day' => '2031-03-01', 'last_day' => '2031-03-05', 'closes' => '21:00' ) );
$back = fh_back( array( 'view' => 'new' ) );
check( 'a refused new event comes back with its title and word typed', ! $r['ok'] && 'Spring Fun' === fh_box( $back, 'title' ) && 'Not A Word' === fh_box( $back, 'short' ), $r['text'] . ' ' . var_export( fh_box( $back, 'title' ), true ) );

echo "2. Split into contests: how the winner is picked is chosen, never assumed\n";
$r   = fh_post( array( 'todo' => 'event_new', 'title' => 'Holiday Fun', 'short' => 'holiday-fun', 'theme' => 'fixture', 'first_day' => '2031-01-01', 'last_day' => '2031-01-12', 'closes' => '21:00', 'split_n' => '4', 'split_d' => '3' ) );
$hev = Contest_Store::event_by_short( 'holiday-fun' );
$hcs = array();
foreach ( Contest_Store::defs()['contests'] as $c ) {
	if ( $hev && $hev['id'] === $c['event'] ) {
		$hcs[ (int) $c['n'] ] = $c;
	}
}
ksort( $hcs );
check( 'four contests, none with a way of picking chosen', $r['ok'] && 4 === count( $hcs ) && array( '', '', '', '' ) === array_values( array_map( 'strval', array_column( $hcs, 'kind' ) ) ), json_encode( array_column( $hcs, 'kind' ) ) );
$c1  = (string) $hcs[1]['id'];
$g1  = array( 'event' => $hev['id'], 'contest' => $c1 );
$s1  = fh_screen( $g1 );
check( 'contest 1 (closed) says: choose how the winner is picked first', false !== strpos( fh_words( $s1 ), 'Next step: choose how the winner is picked' ), substr( fh_words( $s1 ), 0, 600 ) );
check( '… it offers no button and no "Winner\'s name" box', false === strpos( $s1, 'name="todo" value="act"' ) && false === strpos( $s1, 'name="winner"' ) && false === strpos( fh_words( $s1 ), 'Record the winner' ) );
check( '… and never says it is "not installed"', false === strpos( fh_words( $s1 ), 'not installed' ) );
check( '… its "How the winner is picked" list starts on "Choose…"', 1 === preg_match( '#<select name="kind"><option value="" selected>Choose…</option>#', $s1 ) );
$r = fh_post( array( 'todo' => 'act', 'event' => $hev['id'], 'contest' => $c1, 'do' => 'record', 'winner' => 'GobyGal', 'seen' => Contest_Store::seen( $c1 ) ) );
check( 'a forged "Record the winner" is refused: choose first, nothing recorded', ! $r['ok'] && false !== strpos( $r['text'], 'Choose how the winner is picked first' ) && null === fh_state( $c1 )['record'], $r['text'] );
$r = Contest_Store::run_act( $c1, 'record', array( 'winner' => 'GobyGal' ), new Ctx( Clock::now(), 'Owner', 'random_int', 'screen' ) );
check( '… and refused by the store itself', '' !== $r['error'] && null === fh_state( $c1 )['record'], $r['error'] );
$ev_words = fh_words( fh_screen( array( 'event' => $hev['id'] ) ) );
check( 'the event screen: Contest 1 has closed — choose how its winner is picked', false !== strpos( $ev_words, 'Next step: Contest 1 has closed — open it, choose how its winner is picked' ), $ev_words );
check( '… and lists each as "not chosen yet", never "not installed"', 4 === substr_count( $ev_words, 'How the winner is picked: not chosen yet' ) && false === strpos( $ev_words, 'not installed' ) );
$GLOBALS['fh_caps'] = array();
$pub                = \FisHotel\Misc\Sections\Events\Core\Event_Pages::contest_html( Contest_Store::event( $hev['id'] ), Contest_Store::contest( $c1 ) );
check( 'its public page still shows (closed, the winner to be announced), with no "How the winner is picked" line', false !== strpos( fh_words( $pub ), 'Closed — winner to be announced' ) && false === strpos( fh_words( $pub ), 'How the winner is picked' ) && ( $GLOBALS['fh_caps'] = array( 'manage_options' ) ) && null !== \FisHotel\Misc\Sections\Events\Core\Event_Pages::rest_view( $c1 ), substr( fh_words( $pub ), 0, 900 ) );
$sv = fh_form( $s1, '', 'fhe-form-contest' );
$r  = fh_post( array_merge( $sv, array( 'kind' => 'drawing', 'prize' => 'A prize' ) ) );
check( 'choosing Random drawing and Save: saved', $r['ok'] && 'drawing' === Contest_Store::contest( $c1 )['kind'], $r['text'] );
$s1 = fh_screen( $g1 );
check( '… now the drawing\'s next step and its "Save the list" button', false !== strpos( fh_words( $s1 ), 'Next step: save the list of entries' ) && null !== fh_box( $s1, 'entries', 'save_entries' ) && false !== strpos( $s1, 'data-fhe-do="save_entries"' ) );
$r = fh_post( array_merge( fh_form( $s1, '', 'fhe-form-contest' ), array( 'kind' => '' ) ) );
check( 'a chosen way cannot be un-chosen', ! $r['ok'] && 'drawing' === Contest_Store::contest( $c1 )['kind'], $r['text'] );
$ev_words = fh_words( fh_screen( array( 'event' => $hev['id'] ) ) );
check( 'the event\'s next step moves on to the first contest still missing it', false !== strpos( $ev_words, 'Next step: open Contest 2 to choose how its winner is picked.' ) || false !== strpos( $ev_words, 'has closed' ), $ev_words );
foreach ( array( 2, 3, 4 ) as $n ) {
	$sv = fh_form( fh_screen( array( 'event' => $hev['id'], 'contest' => $hcs[ $n ]['id'] ) ), '', 'fhe-form-contest' );
	fh_post( array_merge( $sv, array( 'kind' => 'byhand', 'prize' => 'A prize' ) ) );
}
Clock::freeze( new DateTimeImmutable( '2030-12-30 10:00', $fh_zone ) );
$ev_words = fh_words( fh_screen( array( 'event' => $hev['id'] ) ) );
check( 'every contest has its way and prize: the next step no longer asks for them', false === strpos( $ev_words, 'to choose how its winner is picked' ) && false === strpos( $ev_words, 'fill in its prize' ) && false !== strpos( $ev_words, 'Show it on the Giveaways page' ), $ev_words );
Clock::freeze( new DateTimeImmutable( '2031-01-08 10:00', $fh_zone ) );
$add = fh_screen( array( 'event' => $hev['id'] ) );
check( 'Add a contest: the list starts on "Choose…" (required)', 1 === preg_match( '#<select name="kind" required><option value="" selected>Choose…</option>#', $add ) );
$r = fh_post( array( 'todo' => 'contest_new', 'event' => $hev['id'], 'title' => 'Extra', 'kind' => '', 'from' => '2031-01-10', 'to' => '2031-01-12' ) );
check( '… and refused without a choice', ! $r['ok'] && false !== strpos( $r['text'], 'Choose how the winner is picked' ), $r['text'] );

echo "3. A logged-in customer gets 403, not 500\n";
$r = fh_post( array( 'todo' => 'event_new', 'title' => 'X' ), array( 'read' ) );
check( 'Events tab action: refused with 403', 0 === strpos( $r['stop'], 'die:' ) && 403 === $GLOBALS['fh_die_code'], $r['stop'] . ' ' . var_export( $GLOBALS['fh_die_code'], true ) );
$_POST                  = array( 'action' => 'fishotel_events', 'event' => 'frenzy', 'do' => 'close' );
$_REQUEST               = $_POST;
$GLOBALS['fh_caps']     = array( 'read' );
$GLOBALS['fh_die_code'] = null;
try {
	Admin::handle();
} catch ( Fh_Stop $e ) {
	unset( $e );
}
check( 'Games tab action: refused with 403', 403 === $GLOBALS['fh_die_code'], var_export( $GLOBALS['fh_die_code'], true ) );

echo "4. The kind folder source check is remembered by what the files are\n";
$tmp  = sys_get_temp_dir() . '/fhe-src-memo-' . getmypid() . '/';
$kdir = $tmp . 'kinds/memo-kind/';
@mkdir( $kdir . 'tests', 0777, true );
$good = "<?php\nnamespace FisHotel\\Misc\\Sections\\Events\\Kinds\\Memo_Kind;\nuse FisHotel\\Misc\\Sections\\Events\\Core;\nclass Kind extends Core\\Kind_Base {\n\tpublic function id() { return 'memo-kind'; }\n\tpublic function label() { return 'Memo'; }\n\tpublic function shows() { return 'names'; }\n\tpublic function actions( array \$c, array \$state, Core\\Ctx \$ctx ) { return array(); }\n\tpublic function act( \$do, array \$c, array \$state, array \$input, Core\\Ctx \$ctx ) { return array(); }\n\tpublic function label_for( array \$record ) { return ''; }\n\tpublic function fields() { return array(); }\n\tpublic function clean( array \$posted, array \$old, \$locked ) { return array( 'settings' => array(), 'errors' => array() ); }\n}\nreturn new Kind();\n";
file_put_contents( $kdir . 'kind.php', $good );
register_shutdown_function(
	function () use ( $tmp, $kdir ) {
		foreach ( glob( $kdir . '*.php' ) as $f ) {
			@unlink( $f );
		}
		@rmdir( $kdir . 'tests' );
		@rmdir( $kdir );
		@rmdir( $tmp . 'kinds' );
		@rmdir( $tmp );
	}
);
$opt = Registry::SRC_OPTION;
$why = Registry::source_problem( $kdir, 'memo-kind' );
check( 'a good folder reads fine', '' === $why, $why );
$all = get_option( $opt, array() );
check( 'files changed seconds ago: the answer is not remembered yet', ! isset( $all[ md5( $kdir ) ] ) );
sleep( 3 );
check( 'settled: read once more, fine', '' === Registry::source_problem( $kdir, 'memo-kind' ) );
$all = get_option( $opt, array() );
check( 'now remembered in one autoloaded option, keyed by the folder', isset( $all[ md5( $kdir ) ] ) && '' === $all[ md5( $kdir ) ]['why'] && 'yes' === $wpdb->get_var( "SELECT autoload FROM wp_options WHERE option_name = '" . $opt . "'" ) );
// Prove the next call reads no file: put a marker in the remembered answer and see it come back.
$all[ md5( $kdir ) ]['why'] = 'MARKER';
update_option( $opt, $all, true );
wp_cache_delete( $opt, 'options' );
check( 'unchanged files: the remembered answer is used (no file read), with or without an object cache', 'MARKER' === Registry::source_problem( $kdir, 'memo-kind' ) );
// The same size, the modified time put back: only the changed time and the content differ.
$st  = stat( $kdir . 'kind.php' );
$bad = str_replace( 'Kinds\\Memo_Kind;', 'Kinds\\Memo_Kin2;', $good );
check( '(the broken copy has the same size)', strlen( $bad ) === strlen( $good ) );
file_put_contents( $kdir . 'kind.php', $bad );
touch( $kdir . 'kind.php', $st['mtime'], $st['atime'] );
clearstatcache();
$why = Registry::source_problem( $kdir, 'memo-kind' );
check( 'a same-size edit with its modified time put back is read again: the problem, never the older "fine"', false !== strpos( $why, 'must use the namespace' ), $why );
file_put_contents( $kdir . 'kind.php', $good );
sleep( 3 );
Registry::source_problem( $kdir, 'memo-kind' );
$all = get_option( $opt, array() );
$all[ md5( $kdir ) ]['why'] = 'MARKER';
update_option( $opt, $all, true );
file_put_contents( $kdir . 'helper.php', "<?php\nnamespace FisHotel\\Misc\\Sections\\Events\\Kinds\\Other;\nfunction x() {}\n" );
$why = Registry::source_problem( $kdir, 'memo-kind' );
check( 'an added file is read again (here: a helper with another folder\'s namespace)', false !== strpos( $why, 'helper.php' ), $why );
@unlink( $kdir . 'helper.php' );
check( 'the file removed: the same files as remembered, so the remembered answer again', 'MARKER' === Registry::source_problem( $kdir, 'memo-kind' ) );

echo "5. A closed contest whose kind says what is missing\n";
$c_game = fh_add_contest( array( 'title' => 'Top score', 'short' => 'top-score', 'kind' => 'game', 'from' => '2031-01-01', 'to' => '2031-01-03', 'closes_at' => '2031-01-03 21:00', 'settings' => array( 'game' => '' ) ) );
$sg     = fh_words( fh_screen( array( 'event' => $eid, 'contest' => $c_game ) ) );
$note   = preg_match( '#<p class="notice notice-info inline fhe-kind-note">#', fh_screen( array( 'event' => $eid, 'contest' => $c_game ) ) );
check( 'the kind\'s note is shown', 1 === $note, $sg );
check( 'the next step points to it, not to "nothing to pick from"', false !== strpos( $sg, 'Next step: do what the note below says' ) && false === strpos( $sg, 'No winner can be picked here' ), $sg );

echo "6. The forum text and the record\n";
$c_ann  = fh_add_contest( array( 'title' => 'Photo', 'short' => 'photo-ann', 'kind' => 'byhand', 'from' => '2031-01-09', 'to' => '2031-01-11', 'closes_at' => '2031-01-11 21:00', 'announce_on' => '2031-01-13', 'settings' => array() ) );
$k      = Registry::kinds()['byhand'];
$cc     = Contest_Store::contest( $c_ann );
$v      = View::build( $cc, Contest_Store::event( $eid ), fh_state( $c_ann ), Clock::now() );
$open   = $k->forum_text( $cc, $v, array( 'contest' => 'https://shop.test/x/' ), 'opening' );
check( 'the opening post says when the winner is announced', false !== strpos( $open, 'The winner is announced Monday, January 13.' ), $open );
$cc['announce_on'] = '';
$v                 = View::build( $cc, Contest_Store::event( $eid ), fh_state( $c_ann ), Clock::now() );
check( '… and nothing when no day is set', false === strpos( $k->forum_text( $cc, $v, array(), 'opening' ), 'announced' ) );
check( 'Kind_Base::announce_line() for the kinds that write their own opening post', 'The winner is announced Monday, January 13.' === Kind_Base::announce_line( array( 'contest' => array( 'announce' => 'Monday, January 13' ) ) ) && '' === Kind_Base::announce_line( array() ) );
$rec_html = ( new class() extends Kind_Base {
	public function id() { return 'x'; }
	public function label() { return 'X'; }
	public function shows() { return 'names'; }
	public function actions( array $c, array $state, Ctx $ctx ) { return array(); }
	public function act( $do, array $c, array $state, array $input, Ctx $ctx ) { return array(); }
	public function label_for( array $record ) { return ''; }
	public function fields() { return array(); }
	public function clean( array $posted, array $old, $locked ) { return array( 'settings' => array(), 'errors' => array() ); }
} )->record_html(
	array(),
	array(
		'result' => array(
			'winners' => array( 'TangTina' ),
			'label'   => '',
			'lines'   => array(
				array( 'n' => 1, 'name' => 'TangTamer', 'at' => '01-08-31 9:02 PM CST', 'reason' => 'did not claim by 01-10-31' ),
				array( 'n' => 2, 'name' => 'TangTina', 'at' => '01-11-31 10:00 AM CST', 'reason' => '' ),
			),
		),
	)
);
$rec_words = fh_words( $rec_html );
check( 'the set-aside reason does not run into the time: "Name (winner from time) — set aside: reason", as the drawing writes it', false !== strpos( $rec_words, 'TangTamer (winner from 01-08-31 9:02 PM CST) — set aside: did not claim by 01-10-31' ) && false !== strpos( $rec_words, 'TangTina (winner from 01-11-31 10:00 AM CST)' ) && 1 === preg_match( '#<span class="fhe-record__reason">set aside: did not claim by 01-10-31</span>#', $rec_html ), $rec_words );

echo "7. The Giveaways list and the Games tab\n";
$GLOBALS['fh_caps'] = array();
$list = Pages::list_html();
check( 'beside event cards, the empty "Drawn" line does not say no winners were drawn', false === strpos( $list, 'No winners drawn yet.' ) && false !== strpos( $list, 'Each event&#039;s winners are on its card.' ), substr( fh_words( $list ), 0, 400 ) );
$wpdb->insert( 'wp_fhe_scores', array( 'event' => 'frenzy', 'name' => 'PracticePam', 'score' => 10, 'ip_hash' => 'x', 'created' => '2031-01-08 15:00:00' ) );
$pid = Store::start_over_game( 'frenzy', array( 'practice' => true, 'practice_for' => 'c9' ) );
check( 'a contest\'s Start fresh (practice rounds): archived and marked, its page kept', null !== $pid && ! empty( Store::archive_item( (string) $pid )['practice'] ) && 'c9' === Store::archive_item( (string) $pid )['practice_for'] && null !== Pages::record_html( (string) $pid ) );
check( '… but not listed under Past', ! in_array( (string) $pid, array_column( Giveaways::cards(), 'key' ), true ) );
$wpdb->insert( 'wp_fhe_scores', array( 'event' => 'frenzy', 'name' => 'RealRita', 'score' => 30, 'ip_hash' => 'x', 'created' => '2031-01-08 15:20:00' ) );
$oid = Store::start_over_game( 'frenzy' );
check( 'scores cleared on the Games tab: listed under Past, as before (its message says so)', null !== $oid && empty( Store::archive_item( (string) $oid )['practice'] ) && in_array( (string) $oid, array_column( Giveaways::cards(), 'key' ), true ) );
$wpdb->insert( 'wp_fhe_scores', array( 'event' => 'frenzy', 'name' => 'RealRita', 'score' => 40, 'ip_hash' => 'x', 'created' => '2031-01-08 15:30:00' ) );
Store::close_game( 'frenzy' );
$fh_games = fh_screen( array( 'tab' => 'games' ) );
check( 'a closed game no contest uses: the Games tab offers "Save the winner" as before', false !== strpos( $fh_games, 'Save the winner' ) );
add_filter(
	'fishotel_events_game_note',
	function ( $note, $slug ) {
		return 'frenzy' === $slug ? 'Used by Winter Fun, contest 4 (Top score).' : $note;
	},
	10,
	2
);
$fh_games = fh_screen( array( 'tab' => 'games' ) );
check( 'while a contest uses the game: no second "Save the winner", a sentence instead', false === strpos( $fh_games, 'Save the winner' ) && false !== strpos( fh_words( $fh_games ), 'The winner is recorded on the contest\'s own screen (Events tab)' ) );
$_POST                  = array( 'action' => 'fishotel_events_action', 'event' => 'frenzy', 'do' => 'winners', 'winners' => array( 'RealRita' ), 'how' => 'x' );
$_REQUEST               = $_POST + array( '_wpnonce' => 'nonce-fishotel_events_action' );
$GLOBALS['fh_caps']     = array( 'manage_options' );
$fh_stop                = '';
try {
	Admin::handle();
} catch ( Fh_Stop $e ) {
	$fh_stop = $e->getMessage();
}
check( '… and a forged one is refused, nothing marked', false !== strpos( $fh_stop, 'fhe_msg=fhe_game_owned' ) && array() === (array) Store::record( 'frenzy' )['winners'], $fh_stop );
$GLOBALS['fh_caps'] = array();
$fh_games = fh_screen( array( 'tab' => 'games' ) );
check( 'the Games tab says "Web address word", as the Events tab does', false !== strpos( $fh_games, 'Web address word (small letters, numbers, dashes)' ) && false === strpos( $fh_games, 'Short name for the address' ) );

fh_finish();
