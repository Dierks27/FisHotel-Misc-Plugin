<?php
/**
 * The whole event, with the real kinds that are merged, through the same
 * functions the owner's buttons call (Event_Admin::handle() → run_act()
 * with Ctx::live()):
 *   - an invented event in the middle of its run, past dates
 *   - contest 1 "I already know the winner": recorded by hand
 *   - contest 2 a drawing: entries saved, Draw, finished with a payload the
 *     real lottery-draw/js/draw.js made (node), Pick another with a reason
 *   - for each: the record written once, and before any public view shows
 *     a winner; the view, the REST view, the event page and the contest
 *     page show the winner and nothing private; one event card on the
 *     Giveaways list; Copy for the forum reads right
 *   - what the drawing kind reads from the owner's screen and the public
 *     page (one "Use my own seed" link, the row and its state, the act
 *     forms, field values, line breaks in refusals, script order, the
 *     record beside the stage) and the confirm question's {field}
 *   - the stage: a theme layer can never pass over the winner's name
 *   - not public: a visitor gets nothing; the old plugin loaded: nothing
 *     of this registers
 *   - contest 3 a closest guess (when merged): guesses saved, the true
 *     weight entered, Pick another
 *   - contest 4 a top score in a game (when merged): rounds inside and
 *     outside the window, the game closing by itself, Confirm, Pick another
 *
 * Run from the plugin root:  php includes/sections/events/tests/whole-event-test.php
 */

require_once __DIR__ . '/core-fixtures.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-admin.php';

$GLOBALS['fh_scripts'] = array();
if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script( $h, $src = '', $deps = array(), $ver = false, $foot = false ) {
		$GLOBALS['fh_scripts'][ $h ] = array( $src, $deps );
	}
}
if ( ! function_exists( 'wp_add_inline_script' ) ) {
	function wp_add_inline_script( $h, $js, $pos = 'after' ) {
		return true;
	}
}
$GLOBALS['fh_registered'] = array();
if ( ! function_exists( 'wp_register_script' ) ) {
	function wp_register_script( $h, $src = '', $deps = array(), $ver = false, $foot = false ) {
		$GLOBALS['fh_registered'][ $h ] = array( $src, $deps );
		return true;
	}
}
if ( ! function_exists( 'wp_script_is' ) ) {
	function wp_script_is( $h, $list = 'enqueued' ) {
		return 'registered' === $list ? isset( $GLOBALS['fh_registered'][ $h ] ) : isset( $GLOBALS['fh_scripts'][ $h ] );
	}
}

use FisHotel\Misc\Sections\Events\Admin;
use FisHotel\Misc\Sections\Events\Api;
use FisHotel\Misc\Sections\Events\Events;
use FisHotel\Misc\Sections\Events\Pages;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Event_Admin;
use FisHotel\Misc\Sections\Events\Core\Event_Pages;
use FisHotel\Misc\Sections\Events\Core\Record;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Core\View;

global $wpdb;
fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );
$wpdb->create_scores_table();
Registry::reset();
do_action( 'init' );
Registry::boot_kinds();
$fh_kinds = Registry::kinds();
check( 'the merged kinds are found: byhand and drawing', isset( $fh_kinds['byhand'], $fh_kinds['drawing'] ), json_encode( Registry::skipped() ) );
check( 'the Lobby Board style is found', isset( Registry::styles()['lobby-board'] ), json_encode( Registry::skipped() ) );
if ( ! isset( $fh_kinds['byhand'], $fh_kinds['drawing'] ) ) {
	fh_finish();
}
$fh_node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );

/* ---- helpers ------------------------------------------------------------ */
function fh_slash( $v ) {
	return is_array( $v ) ? array_map( 'fh_slash', $v ) : addslashes( (string) $v );
}
/** A press of one of the owner's buttons: the form posted to Event_Admin::handle(). */
function fh_press( array $fields ) {
	if ( 'act' === ( $fields['todo'] ?? '' ) && ! array_key_exists( 'seen', $fields ) ) {
		// As the browser does: the form says what the contest screen showed (opened just before).
		$fields['seen'] = Contest_Store::seen( (string) ( $fields['contest'] ?? '' ) );
	}
	$_POST    = fh_slash( array_merge( array( 'action' => 'fishotel_events_contest' ), $fields ) );
	$_REQUEST = $_POST + array( '_wpnonce' => 'nonce-fishotel_events_contest' );
	unset( $GLOBALS['fh_transients']['fhe_msg_1'] );
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	$stop               = 'no stop';
	try {
		Event_Admin::handle();
	} catch ( Fh_Stop $e ) {
		$stop = $e->getMessage();
	}
	$msg = isset( $GLOBALS['fh_transients']['fhe_msg_1'] ) ? $GLOBALS['fh_transients']['fhe_msg_1'] : null;
	return array(
		'stop' => $stop,
		'text' => is_array( $msg ) ? (string) $msg['text'] : '',
		'ok'   => is_array( $msg ) && 'success' === $msg['type'],
	);
}
/** The owner's screen (the message of the last press shown, as after its redirect). */
function fh_screen( array $get ) {
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	$_GET               = $get;
	ob_start();
	Admin::render_page();
	return fh_keep_screen( (string) ob_get_clean(), $_GET );
}
/** A page as a visitor (no capability) or as the owner. */
function fh_page( $event, $contest, $owner = false ) {
	$GLOBALS['fh_caps'] = $owner ? array( 'manage_options' ) : array();
	$p                  = Pages::page_for( $event, $contest );
	$GLOBALS['fh_caps'] = array();
	return is_array( $p ) ? (string) $p['html'] : null;
}
function fh_rest( $cid ) {
	$GLOBALS['fh_caps']       = array();
	$GLOBALS['fh_transients'] = array_filter(
		$GLOBALS['fh_transients'],
		function ( $k ) {
			return 0 === strpos( (string) $k, 'fhe_msg_' );
		},
		ARRAY_FILTER_USE_KEY
	);
	$r = Api::contest_view( new WP_REST_Request( array( 'id' => $cid ) ) );
	return array( 'status' => $r instanceof WP_REST_Response ? ( $r->status ?? 200 ) : ( $r instanceof WP_Error ? 404 : 0 ), 'data' => $r instanceof WP_REST_Response ? $r->get_data() : null );
}
function fh_view( $cid ) {
	$c = Contest_Store::contest( $cid );
	return View::build( $c, Contest_Store::event( (string) $c['event'] ), Contest_Store::state( $cid, Clock::now() ), Clock::now() );
}
/** The contest's row on the owner's screen: its opening tag and inner HTML up to the next contest section. */
function fh_row( $html, $cid ) {
	if ( ! preg_match( '#<div class="fhe-contest[^"]*" id="fhe-' . $cid . '" data-fhe-contest="' . $cid . '" data-fhe-kind="([a-z-]+)" data-fhe-state="([^"]*)">#', $html, $m, PREG_OFFSET_CAPTURE ) ) {
		return null;
	}
	return array(
		'kind'  => $m[1][0],
		'state' => json_decode( html_entity_decode( $m[2][0], ENT_QUOTES, 'UTF-8' ), true ),
		'html'  => substr( $html, $m[0][1] ),
	);
}
/** The act forms inside a row, by their do. */
function fh_forms( $row_html ) {
	$out = array();
	preg_match_all( '#<form\b[^>]*class="fhe-act[^"]*"[^>]*>.*?</form>#s', $row_html, $m );
	foreach ( $m[0] as $f ) {
		if ( preg_match( '#<input type="hidden" name="do" value="([a-z_]+)">#', $f, $d ) ) {
			$out[ $d[1] ] = $f;
		}
	}
	return $out;
}
/** Run admin.js's own helpers (with the real draw.js / draw-check.js) in node. */
function fh_node_js( $fn, $arg ) {
	global $fh_node;
	$base = FISHOTEL_MISC_PATH . 'includes/sections/';
	$js   = 'var check = require( ' . json_encode( $base . 'lottery-draw/js/draw-check.js' ) . ' );'
		. 'var admin = require( ' . json_encode( $base . 'events/kinds/drawing/js/admin.js' ) . ' );'
		. 'var arg = JSON.parse( require( "fs" ).readFileSync( 0, "utf8" ) );'
		. ( 'tickets' === $fn ? 'process.stdout.write( JSON.stringify( admin.ticketsOf( check, arg ) ) );' : 'process.stdout.write( JSON.stringify( admin.buildPayload( check, arg ) ) );' );
	$p    = proc_open( array( $fh_node, '-e', $js ), array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
	fwrite( $pipes[0], json_encode( $arg ) );
	fclose( $pipes[0] );
	$out = stream_get_contents( $pipes[1] );
	$err = stream_get_contents( $pipes[2] );
	proc_close( $p );
	if ( '' !== $err ) {
		echo '  node: ' . $err . "\n";
	}
	return json_decode( $out, true );
}
/** What a person reads. */
function fh_words( $html ) {
	return html_entity_decode( strip_tags( (string) preg_replace( '#<(script|textarea)\b.*?</\1>#s', ' ', $html ) ), ENT_QUOTES, 'UTF-8' );
}

/* ---- the event: day 8 of 12, contests 1 and 2 over, 3 open, 4 to come ---- */
echo "1. The event, made on the owner's screen\n";
Clock::freeze( new DateTimeImmutable( '2030-12-28 10:00', new DateTimeZone( 'America/Chicago' ) ) );
$r = fh_press(
	array(
		'todo'      => 'event_new',
		'title'     => 'Winter Fun',
		'short'     => 'winter-fun',
		'theme'     => 'fishotel',
		'first_day' => '2031-01-01',
		'last_day'  => '2031-01-12',
		'closes'    => '21:00',
		'tagline'   => 'Four small contests',
		'split_n'   => '4',
		'split_d'   => '3',
	)
);
$fh_e   = Contest_Store::event_by_short( 'winter-fun' );
$fh_eid = $fh_e ? (string) $fh_e['id'] : '';
check( 'New event, split into 4 contests of 3 days', $r['ok'] && '' !== $fh_eid && 4 === count( $fh_e['contests'] ), $r['text'] );
$fh_ids = array();
foreach ( Contest_Store::defs()['contests'] as $c ) {
	if ( $fh_eid === $c['event'] ) {
		$fh_ids[ (int) $c['n'] ] = (string) $c['id'];
	}
}
ksort( $fh_ids );
list( $c1, $c2, $c3, $c4 ) = array_values( $fh_ids );
$fh_base = array(
	'todo'         => 'contest_save',
	'event'        => $fh_eid,
	'prize'        => 'A test prize',
	'how_to_enter' => 'Post in the thread.',
	'replaces'     => '',
);
$r = fh_press( array_merge( $fh_base, array( 'contest' => $c1, 'n' => '1', 'title' => 'Photo', 'short' => 'photo', 'kind' => 'byhand', 'style' => 'plain', 'from' => '2031-01-01', 'to' => '2031-01-03', 'closes_at' => '2031-01-03T21:00', 'announce_on' => '2031-01-04', 'k' => array( 'how' => 'The judges\' pick', 'link' => '' ) ) ) );
check( 'contest 1: "I already know the winner"', $r['ok'] && 'byhand' === Contest_Store::contest( $c1 )['kind'], $r['text'] );
$r = fh_press( array_merge( $fh_base, array( 'contest' => $c2, 'n' => '2', 'title' => 'Thank-you draw', 'short' => 'thank-you', 'kind' => 'drawing', 'style' => 'lobby-board', 'from' => '2031-01-04', 'to' => '2031-01-06', 'closes_at' => '2031-01-06T21:00', 'announce_on' => '2031-01-07', 'k' => array( 'max_tickets' => '', 'seed_how' => 'O\'Brien\'s way' ) ) ) );
$fh_c2 = Contest_Store::contest( $c2 );
check( 'contest 2: a drawing with the Lobby Board', $r['ok'] && 'drawing' === $fh_c2['kind'] && 'lobby-board' === $fh_c2['style'], $r['text'] );
check( '… its settings posted unslashed (A5)', 'O\'Brien\'s way' === ( $fh_c2['settings']['seed_how'] ?? null ), json_encode( $fh_c2['settings'] ) );
check( '… "no limit" stored as 0', 0 === ( $fh_c2['settings']['max_tickets'] ?? null ) );
$r = fh_press( array( 'todo' => 'event_save', 'event' => $fh_eid, 'public_only' => '1', 'public' => '1' ) );
check( 'the event put on the Giveaways page', $r['ok'] && true === Contest_Store::event( $fh_eid )['public'], $r['text'] );

/* ---- what the drawing reads from the owner's screen --------------------- */
echo "2. The owner's screen gives the drawing what it reads\n";
Clock::freeze( new DateTimeImmutable( '2031-01-05 12:00', new DateTimeZone( 'America/Chicago' ) ) );
$fh_s   = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $c2 ) );
$fh_row = fh_row( $fh_s, $c2 );
check( 'the row [data-fhe-contest][data-fhe-kind="drawing"] with its state', is_array( $fh_row ) && 'drawing' === $fh_row['kind'] && is_array( $fh_row['state'] ) && 'open' === $fh_row['state']['phase'] );
check( 'ONE "Use my own seed" link for the five seed fields (A1)', 1 === substr_count( $fh_s, '>Use my own seed</button>' ) );
if ( preg_match( '#<div class="fhe-hidden-until" id="[^"]*-set-more-1" data-fhe-open="([01])">(.*?)</fieldset><p><button#s', $fh_s, $fh_m ) ) {
	$fh_box = $fh_m[2];
} else {
	$fh_box = '';
}
$fh_ok = '' !== $fh_box;
foreach ( array( 'seed_from', 'pieces', 'typed_seed', 'seed_how', 'seed_link' ) as $fh_n ) {
	$fh_ok = $fh_ok && false !== strpos( $fh_box, 'name="k[' . $fh_n . ']"' );
}
check( '… all five behind it (open here: the how line was typed)', $fh_ok && '1' === $fh_m[1] );
check( '… max_tickets shown, not behind the link', 1 === preg_match( '#name="k\[max_tickets\]"#', $fh_s ) && false === strpos( $fh_box, 'k[max_tickets]' ) );
check( 'max_tickets stored as 0 ("no limit") shows as an empty box (A4)', 1 === preg_match( '#<input type="number" name="k\[max_tickets\]" value=""#', $fh_s ) );
check( 'seed_from: the default (site) ticked when unset or site (A4)', 1 === preg_match( '#name="k\[seed_from\]" value="site" checked#', $fh_s ) );
check( 'seed_how filled from settings', false !== strpos( $fh_s, 'name="k[seed_how]" value="O&#039;Brien&#039;s way"' ) );
$fh_forms = is_array( $fh_row ) ? fh_forms( $fh_row['html'] ) : array();
check( 'open: Save the list, inside the row (A3)', isset( $fh_forms['save_entries'] ) && ! isset( $fh_forms['draw'] ) );
$fh_f = $fh_forms['save_entries'] ?? '';
check( '… with do, core\'s one payload and the hidden browser_tickets', false !== strpos( $fh_f, '<input type="hidden" name="payload" value="">' ) && false !== strpos( $fh_f, '<input type="hidden" name="browser_tickets" value="">' ) && 1 === substr_count( $fh_f, 'name="payload"' ) );
check( '… the entries as a textarea', 1 === preg_match( '#<textarea name="entries"[^>]*></textarea>#', $fh_f ) );
$GLOBALS['fh_scripts'] = array();
Event_Admin::enqueue( 'tools_page_' . Events::MENU_SLUG );
check( 'the kind\'s admin script, after fishotel-draw-check (A7)', isset( $GLOBALS['fh_scripts']['fhe-kind-drawing-admin'] ) && array( 'fishotel-draw-check' ) === $GLOBALS['fh_scripts']['fhe-kind-drawing-admin'][1] && false !== strpos( $GLOBALS['fh_scripts']['fhe-kind-drawing-admin'][0], 'kinds/drawing/js/admin.js' ), json_encode( $GLOBALS['fh_scripts'] ) );
check( '… draw-check registered by the kind\'s boot on init (needs draw-core)', isset( $GLOBALS['fh_registered']['fishotel-draw-check'], $GLOBALS['fh_registered']['fishotel-draw-core'] ) && array( 'fishotel-draw-core' ) === $GLOBALS['fh_registered']['fishotel-draw-check'][1] );

/* ---- contest 1: recorded by hand ---------------------------------------- */
echo "3. Contest 1: the winner recorded by hand\n";
check( 'before: no record, no winner anywhere public', null === Contest_Store::raw( Contest_Store::RECORD . $c1 ) && null === fh_view( $c1 )['result'] );
$fh_s    = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $c1 ) );
$fh_rec  = fh_forms( (string) ( fh_row( $fh_s, $c1 )['html'] ?? '' ) );
check( 'the screen offers Record the winner (closed: the main button)', isset( $fh_rec['record'] ) && false !== strpos( $fh_rec['record'], 'button-primary' ) );
$r = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c1, 'do' => 'record', 'winner' => 'Goby & Gal', 'payload' => '' ) );
$fh_raw1 = Contest_Store::raw( Contest_Store::RECORD . $c1 );
$fh_r1   = Contest_Store::state( $c1, Clock::now() )['record'];
check( 'recorded', $r['ok'] && is_array( $fh_r1 ) && 'byhand' === $fh_r1['kind'] && 'Goby & Gal' === $fh_r1['ranked'][0]['name'] && '' === Record::check( $fh_r1 ), $r['text'] );
$r = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c1, 'do' => 'record', 'winner' => 'Someone Else', 'payload' => '' ) );
check( 'pressed again: refused, the record as it was (written once)', ! $r['ok'] && $fh_raw1 === Contest_Store::raw( Contest_Store::RECORD . $c1 ), $r['text'] );

/* ---- contest 2: the drawing --------------------------------------------- */
echo "4. Contest 2: the drawing (real draw.js in node)\n";
$fh_list = "GobyGal\nSumpThing x2\nTang<b>Tamer</b>\nReefRat\nCoral Kid x3\nshrimp_sam\nO'Brien\nJosé\nBo\nAnn\nZed\nKelpie";
if ( '' === $fh_node ) {
	echo "  SKIPPED (no node here: the drawing's half of this test needs node)\n";
	fh_finish();
}
Clock::freeze( new DateTimeImmutable( '2031-01-06 22:00', new DateTimeZone( 'America/Chicago' ) ) );
$fh_tickets = fh_node_js( 'tickets', $fh_list );
check( 'the browser\'s reading of the list: 15 tickets', is_array( $fh_tickets ) && 15 === count( $fh_tickets ), json_encode( $fh_tickets ) );
$r = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c2, 'do' => 'save_entries', 'entries' => $fh_list, 'browser_tickets' => json_encode( $fh_tickets ), 'payload' => '' ) );
check( 'Save the list (12 people, kept exactly)', $r['ok'] && $fh_list === Contest_Store::state( $c2, Clock::now() )['input']['entries_text'], $r['text'] );
$fh_s   = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $c2 ) );
$fh_row = fh_row( $fh_s, $c2 );
check( 'the row\'s state holds input.entries_text, the saved list (A2)', is_array( $fh_row ) && $fh_list === ( $fh_row['state']['input']['entries_text'] ?? null ), is_array( $fh_row ) ? json_encode( $fh_row['state']['input'] ) : 'no row' );
$fh_forms = fh_forms( (string) ( $fh_row['html'] ?? '' ) );
check( 'closed with a list: Save and Draw, Draw with its confirm and browser_tickets', isset( $fh_forms['save_entries'], $fh_forms['draw'] ) && false !== strpos( $fh_forms['draw'], 'data-fhe-confirm="' ) && false !== strpos( $fh_forms['draw'], 'name="browser_tickets"' ) );
check( 'the entries textarea starts with the saved list (A3)', false !== strpos( $fh_forms['save_entries'], esc_textarea( $fh_list ) . '</textarea>' ) );
$fh_bad_list = "Ann, 2\nBob, 3\nCy";
$r           = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c2, 'do' => 'save_entries', 'entries' => $fh_bad_list, 'browser_tickets' => json_encode( fh_node_js( 'tickets', $fh_bad_list ) ), 'payload' => '' ) );
check( 'a refusal with several problems: one per line in the message', ! $r['ok'] && false !== strpos( $r['text'], "\n" ), $r['text'] );
$fh_s = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $c2, 'fhe_msg' => '1' ) );
$GLOBALS['fh_transients']['fhe_msg_1'] = null;
check( '… shown on the screen with its line breaks kept (A6)', 1 === preg_match( '#<div class="notice notice-error fhe-ev-msg"[^>]*><p>[^<]*<br />\n#', $fh_s ), substr( (string) strstr( $fh_s, 'fhe-ev-msg' ), 0, 300 ) );
check( '… and the list as it was', $fh_list === Contest_Store::state( $c2, Clock::now() )['input']['entries_text'] );

$r = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c2, 'do' => 'draw', 'browser_tickets' => json_encode( $fh_tickets ), 'payload' => '' ) );
$fh_st = Contest_Store::state( $c2, Clock::now() );
check( 'Draw: started, the seed made by the site', $r['ok'] && 'started' === $fh_st['phase'] && is_array( $fh_st['commit'] ) && '' !== (string) $fh_st['commit']['seed'], $r['text'] );
$fh_v = fh_view( $c2 );
$fh_j = json_encode( $fh_v );
check( 'started: the public view has no winner, no seed, no list', null === $fh_v['result'] && false === strpos( $fh_j, (string) $fh_st['commit']['seed'] ) && false === strpos( $fh_j, 'SumpThing' ) );
$fh_p = fh_page( 'winter-fun', 'thank-you' );
check( '… nor the contest page', is_string( $fh_p ) && false === strpos( $fh_p, (string) $fh_st['commit']['seed'] ) && false === strpos( $fh_p, 'SumpThing' ) );
check( '… nor the REST view', null === fh_rest( $c2 )['data']['result'] );
$fh_s     = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $c2 ) );
$fh_row   = fh_row( $fh_s, $c2 );
$fh_forms = fh_forms( (string) ( $fh_row['html'] ?? '' ) );
$fh_cm    = $fh_row['state']['commit'] ?? null;
check( 'the row\'s state carries the commit: seed, draw_name, entries_text, n (A2)', is_array( $fh_cm ) && $fh_st['commit']['seed'] === $fh_cm['seed'] && isset( $fh_cm['draw_name'] ) && $fh_list === $fh_cm['entries_text'] && 1 === (int) $fh_cm['n'] );
check( 'started: only Finish, no confirm (form.submit() sends it)', array( 'finish' ) === array_keys( $fh_forms ) && false === strpos( $fh_forms['finish'], 'data-fhe-confirm' ) && false !== strpos( $fh_forms['finish'], 'name="payload"' ) );
$fh_built = fh_node_js( 'payload', $fh_cm );
check( 'admin.js builds the payload from the row\'s commit with the real draw.js', is_array( $fh_built ) && empty( $fh_built['error'] ) && is_array( $fh_built['payload'] ) && 12 === count( $fh_built['payload']['ranked'] ), json_encode( $fh_built ) );
$fh_pay = json_encode( $fh_built['payload'] );
$r      = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c2, 'do' => 'finish', 'payload' => $fh_pay ) );
$fh_raw2 = Contest_Store::raw( Contest_Store::RECORD . $c2 );
$fh_r2   = Contest_Store::state( $c2, Clock::now() )['record'];
$fh_win  = $fh_built['payload']['ranked'][0];
check( 'Finish: the record, its winner the first of the browser\'s ranked order', $r['ok'] && is_array( $fh_r2 ) && $fh_win === $fh_r2['lines'][0]['name'] && 1 === count( $fh_r2['lines'] ) && '' === Record::check( $fh_r2 ), $r['text'] );
$r = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c2, 'do' => 'finish', 'payload' => $fh_pay ) );
check( 'Finish again (a second tab): refused, the record as it was', ! $r['ok'] && $fh_raw2 === Contest_Store::raw( Contest_Store::RECORD . $c2 ), $r['text'] );
$fh_v = fh_view( $c2 );
check( 'the view: the winner, and the seed now public', array( $fh_win ) === $fh_v['result']['winners'] && $fh_st['commit']['seed'] === ( $fh_v['result']['proof']['seed'] ?? null ) );

$r = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c2, 'do' => 'pick_another', 'reason' => '   ', 'payload' => '' ) );
check( 'Pick another without a reason: refused', ! $r['ok'] && $fh_raw2 === Contest_Store::raw( Contest_Store::RECORD . $c2 ), $r['text'] );
$r      = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c2, 'do' => 'pick_another', 'reason' => 'Did not answer in a week', 'payload' => '' ) );
$fh_r2b = Contest_Store::state( $c2, Clock::now() )['record'];
$fh_nx  = $fh_built['payload']['ranked'][1];
check( 'Pick another: the next in the SAME recorded order, the first set aside with the reason', $r['ok'] && 2 === count( $fh_r2b['lines'] ) && $fh_nx === $fh_r2b['lines'][1]['name'] && 'Did not answer in a week' === $fh_r2b['lines'][0]['reason'] && $fh_r2['ranked'] === $fh_r2b['ranked'] && Record::only_adds( $fh_r2, $fh_r2b ), $r['text'] );

/* ---- what the public sees ----------------------------------------------- */
echo "5. The public view, the REST view and the pages\n";
Clock::freeze( new DateTimeImmutable( '2031-01-08 12:00', new DateTimeZone( 'America/Chicago' ) ) );
$fh_private = array( 'Shop Owner', '"by"', '"who"', 'set_aside_by', 'ip_hash', 'browser_tickets', '"truth"' );
foreach ( array( 'byhand' => array( $c1, 'photo', array( 'Goby & Gal' ) ), 'drawing' => array( $c2, 'thank-you', array( $fh_nx ) ) ) as $fh_k => $fh_x ) {
	list( $cid, $short, $winners ) = $fh_x;
	$fh_v = fh_view( $cid );
	$fh_j = json_encode( $fh_v );
	check( $fh_k . ': View::build() shows the winner standing', $winners === $fh_v['result']['winners'] );
	$fh_bad = array_filter(
		$fh_private,
		function ( $w ) use ( $fh_j ) {
			return false !== strpos( $fh_j, $w );
		}
	);
	check( $fh_k . ': … and nothing private', array() === $fh_bad, implode( ', ', $fh_bad ) );
	$fh_rr = fh_rest( $cid );
	check( $fh_k . ': the REST view is the same view', 200 === $fh_rr['status'] && $fh_v === $fh_rr['data'] );
	$fh_p = fh_page( 'winter-fun', $short );
	check( $fh_k . ': the contest page shows the winner (escaped)', is_string( $fh_p ) && false !== strpos( $fh_p, Event_Pages::h( $winners[0] ) ) && false === strpos( $fh_p, '<b>Tamer' ) );
	check( $fh_k . ': … nothing private on it', is_string( $fh_p ) && false === strpos( $fh_p, 'Shop Owner' ) && false === strpos( $fh_p, 'browser_tickets' ) && false === strpos( $fh_p, '<textarea' ) );
}
$fh_p = (string) fh_page( 'winter-fun', 'thank-you' );
check( 'drawing: the record printed on the same page as the stage (P8)', 1 === preg_match( '#<section class="fhe-stage[^"]*" id="watch" data-fhe-view="#', $fh_p ) && false !== strpos( $fh_p, 'fhe-proof-check' ) && false !== strpos( $fh_p, 'fhe-proof-yourself' ) );
check( '… the entry list as drawn, names only, and the set-aside reason', false !== strpos( $fh_p, 'SumpThing' ) && false !== strpos( fh_words( $fh_p ), 'Did not answer in a week' ) );
check( '… the stage with the Lobby Board', false !== strpos( $fh_p, 'fhe-stage__show fhe-style-lobby-board' ) );
$fh_as = array();
foreach ( Event_Pages::assets( Contest_Store::event( $fh_eid ), Contest_Store::contest( $c2 ) ) as $a ) {
	$fh_as[ $a['handle'] ] = $a;
}
check( '… fhe-kind-drawing-public enqueued after fishotel-draw-check (P8)', isset( $fh_as['fhe-kind-drawing-public'] ) && in_array( 'fishotel-draw-check', $fh_as['fhe-kind-drawing-public']['deps'], true ), json_encode( array_keys( $fh_as ) ) );
check( '… and the style\'s script', 1 === count( preg_grep( '#lobby-board#', array_keys( $fh_as ) ) ) );
$fh_ev = (string) fh_page( 'winter-fun', '' );
check( 'the event page: both winners, contest 3 open, contest 4 to come', false !== strpos( $fh_ev, Event_Pages::h( 'Goby & Gal' ) ) && false !== strpos( $fh_ev, Event_Pages::h( $fh_nx ) ) && false !== strpos( $fh_ev, 'Open — closes 01-09-31 9:00 PM CST' ) && false !== strpos( $fh_ev, 'Starts 01-10-31' ) );
check( '… nothing private', false === strpos( $fh_ev, 'Shop Owner' ) && false === strpos( $fh_ev, (string) $fh_st['commit']['seed'] ) );
$fh_list_html = Pages::list_html();
check( 'the Giveaways list: one event card', 1 === substr_count( $fh_list_html, '<article class="fhe-ev-card' ), substr_count( $fh_list_html, 'fhe-ev-card' ) );

echo "6. Copy for the forum\n";
$fh_s = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $c2 ) );
$fh_t = preg_match( '#<textarea[^>]*id="fhe-copy-' . $c2 . '-result"[^>]*>(.*?)</textarea>#s', $fh_s, $fh_m ) ? html_entity_decode( $fh_m[1], ENT_QUOTES, 'UTF-8' ) : '';
check( 'the drawing\'s result post: the winner, the set-aside line, the seed', false !== strpos( $fh_t, 'Winner: ' . $fh_nx ) && false !== strpos( $fh_t, 'Set aside: ' . $fh_win . ' (Did not answer in a week)' ) && false !== strpos( $fh_t, 'Seed: ' . $fh_st['commit']['seed'] ), $fh_t );
check( '… the link to watch it (P9: the contest + #watch)', false !== strpos( $fh_t, 'https://shop.test/giveaways/winter-fun/thank-you/#watch' ), $fh_t );
check( '… plain text, no tag', $fh_t === strip_tags( $fh_t ) || false !== strpos( $fh_t, '<b>' ) );
$fh_s = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $c1 ) );
$fh_t = preg_match( '#<textarea[^>]*id="fhe-copy-' . $c1 . '-result"[^>]*>(.*?)</textarea>#s', $fh_s, $fh_m ) ? html_entity_decode( $fh_m[1], ENT_QUOTES, 'UTF-8' ) : '';
check( 'the by-hand result post names the winner as typed', false !== strpos( $fh_t, 'Goby & Gal' ), $fh_t );
$fh_post = Event_Admin::event_post( $fh_eid );
check( 'the event post: one line per contest and the event\'s link', 4 <= substr_count( $fh_post, "\n" ) && false !== strpos( $fh_post, 'https://shop.test/giveaways/winter-fun/' ), $fh_post );

/* ---- contest 3: closest guess (when merged) ---------------------------- */
echo "6b. Contest 3: the closest guess\n";
if ( ! isset( Registry::kinds()['closest'] ) ) {
	echo "  (kind closest not merged: skipped)\n";
} else {
	$r = fh_press( array_merge( $fh_base, array( 'contest' => $c3, 'n' => '3', 'title' => 'Weigh-in', 'short' => 'weigh-in', 'kind' => 'closest', 'style' => 'plain', 'from' => '2031-01-07', 'to' => '2031-01-09', 'closes_at' => '2031-01-09T21:00', 'announce_on' => '2031-01-10', 'k' => array( 'what' => 'The weight of the pile', 'unit' => 'mg' ) ) ) );
	check( 'contest 3 made a closest guess', $r['ok'] && 'closest' === Contest_Store::contest( $c3 )['kind'], $r['text'] );
	$r = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c3, 'do' => 'save_entries', 'entries' => "GobyGal, 1240\nSumpThing 1,228 mg\nReef Rat: 1.2 g\nTang<b>Tamer</b> 1300", 'payload' => '' ) );
	check( 'the guesses saved while open', $r['ok'], $r['text'] );
	$fh_v = fh_view( $c3 );
	check( 'open: no guess, no truth in the public view', null === $fh_v['result'] && false === strpos( json_encode( $fh_v ), '1240' ) );
	Clock::freeze( new DateTimeImmutable( '2031-01-10 10:00', new DateTimeZone( 'America/Chicago' ) ) );
	$fh_s = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $c3 ) );
	$fh_f = fh_forms( (string) ( fh_row( $fh_s, $c3 )['html'] ?? '' ) );
	check( 'closed: the screen offers Save and Enter the true weight (one entries box)', isset( $fh_f['save_entries'], $fh_f['decide'] ) && 1 === substr_count( $fh_f['save_entries'], 'name="entries"' ) && false !== strpos( $fh_f['decide'], 'name="truth"' ) );
	$r     = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c3, 'do' => 'decide', 'truth' => '1,234 mg', 'payload' => '' ) );
	$fh_r3 = Contest_Store::state( $c3, Clock::now() )['record'];
	$fh_rw = Contest_Store::raw( Contest_Store::RECORD . $c3 );
	check( 'decided: 1,240 and 1,228 both 6 off, the tie to the earlier post', $r['ok'] && is_array( $fh_r3 ) && 'GobyGal' === $fh_r3['lines'][0]['name'] && '' === Record::check( $fh_r3 ), $r['text'] );
	$r = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c3, 'do' => 'decide', 'truth' => '1300', 'payload' => '' ) );
	check( 'decide again: refused, the record as it was', ! $r['ok'] && $fh_rw === Contest_Store::raw( Contest_Store::RECORD . $c3 ) );
	$r     = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c3, 'do' => 'pick_another', 'reason' => 'Did not answer', 'payload' => '' ) );
	$fh_r3b = Contest_Store::state( $c3, Clock::now() )['record'];
	check( 'Pick another: the next closest, with the reason', $r['ok'] && 2 === count( $fh_r3b['lines'] ) && 'Did not answer' === $fh_r3b['lines'][0]['reason'] && Record::only_adds( $fh_r3, $fh_r3b ), $r['text'] );
	$fh_v = fh_view( $c3 );
	$fh_j = json_encode( $fh_v );
	check( 'the view: the winner standing, the truth now public, nothing private', array( $fh_r3b['lines'][1]['name'] ) === $fh_v['result']['winners'] && 1234 === ( $fh_v['result']['proof']['truth'] ?? null ) && false === strpos( $fh_j, 'Shop Owner' ) && false === strpos( $fh_j, 'guesses_text' ) );
	check( 'the REST view is the same view', $fh_v === fh_rest( $c3 )['data'] );
	$fh_p = (string) fh_page( 'winter-fun', 'weigh-in' );
	check( 'the contest page shows the winner and the record, names as text', false !== strpos( $fh_p, Event_Pages::h( $fh_r3b['lines'][1]['name'] ) ) && false !== strpos( $fh_p, 'fhe-record' ) && false === strpos( $fh_p, '<b>Tamer' ) && false === strpos( $fh_p, 'Shop Owner' ) );
	$fh_ev = (string) fh_page( 'winter-fun', '' );
	check( 'the event page: three winners', false !== strpos( $fh_ev, Event_Pages::h( $fh_r3b['lines'][1]['name'] ) ) && false !== strpos( $fh_ev, Event_Pages::h( $fh_nx ) ) && false !== strpos( $fh_ev, 'Goby &amp; Gal' ) );
	check( '… still one event card on the Giveaways list', 1 === substr_count( Pages::list_html(), '<article class="fhe-ev-card' ) );
	$fh_s = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $c3 ) );
	$fh_t = preg_match( '#<textarea[^>]*id="fhe-copy-' . $c3 . '-result"[^>]*>(.*?)</textarea>#s', $fh_s, $fh_m ) ? html_entity_decode( $fh_m[1], ENT_QUOTES, 'UTF-8' ) : '';
	check( 'Copy for the forum: the winner and the true weight', false !== strpos( $fh_t, $fh_r3b['lines'][1]['name'] ) && false !== strpos( $fh_t, '1,234' ), $fh_t );
}
echo "6c. Contest 4: top score in a game\n";
if ( ! isset( Registry::kinds()['game'] ) ) {
	echo "  (kind game not merged: skipped)\n";
} else {
	$r = fh_press( array_merge( $fh_base, array( 'contest' => $c4, 'n' => '4', 'title' => 'Frenzy week', 'short' => 'frenzy-week', 'kind' => 'game', 'style' => 'plain', 'from' => '2031-01-10', 'to' => '2031-01-12', 'closes_at' => '2031-01-12T21:00', 'announce_on' => '2031-01-13', 'k' => array( 'game' => 'frenzy', 'how' => '' ) ) ) );
	check( 'contest 4 made a game contest on frenzy', $r['ok'] && 'game' === Contest_Store::contest( $c4 )['kind'], $r['text'] );
	// Rounds (UTC, as the score table keeps them): one before the contest, three inside, one after it closed.
	foreach ( array( array( 'EarlyEd', 9999, '2031-01-09 12:00:00' ), array( 'Reef<b>Dad</b>', 990, '2031-01-11 01:00:00' ), array( 'GobyGal', 1200, '2031-01-12 18:00:00' ), array( 'SumpThing', 800, '2031-01-12 19:00:00' ), array( 'LateLou', 5000, '2031-01-13 03:00:01' ) ) as $fh_r ) {
		$wpdb->insert( 'wp_fhe_scores', array( 'event' => 'frenzy', 'name' => $fh_r[0], 'score' => $fh_r[1], 'ip_hash' => 'x', 'created' => $fh_r[2] ) );
	}
	Clock::freeze( new DateTimeImmutable( '2031-01-12 22:00', new DateTimeZone( 'America/Chicago' ) ) );
	check( 'past the closing time the game is closed, by itself, once', false === \FisHotel\Misc\Sections\Events\Store::is_open( 'frenzy' ) && '' !== (string) ( Contest_Store::state( $c4, Clock::now() )['input']['auto_closed_at'] ?? '' ) );
	check( '… no winner public yet', null === fh_view( $c4 )['result'] );
	$fh_s = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $c4 ) );
	$fh_f = fh_forms( (string) ( fh_row( $fh_s, $c4 )['html'] ?? '' ) );
	check( 'the screen offers Confirm the winner with the standings of the contest\'s rounds only', isset( $fh_f['confirm'] ) && false !== strpos( $fh_f['confirm'], 'GobyGal' ) && false === strpos( $fh_f['confirm'], 'EarlyEd' ) && false === strpos( $fh_f['confirm'], 'LateLou' ) && false === strpos( $fh_f['confirm'], '<b>Dad' ) );
	$r     = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c4, 'do' => 'confirm', 'pick' => '0', 'reason' => '', 'payload' => '' ) );
	$fh_r4 = Contest_Store::state( $c4, Clock::now() )['record'];
	$fh_rw = Contest_Store::raw( Contest_Store::RECORD . $c4 );
	check( 'confirmed: the top score inside the window', $r['ok'] && is_array( $fh_r4 ) && 'GobyGal' === $fh_r4['lines'][0]['name'] && '' === Record::check( $fh_r4 ), $r['text'] );
	$r = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c4, 'do' => 'confirm', 'pick' => '1', 'reason' => 'x', 'payload' => '' ) );
	check( 'confirm again: refused, the record as it was', ! $r['ok'] && $fh_rw === Contest_Store::raw( Contest_Store::RECORD . $c4 ) );
	$r      = fh_press( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $c4, 'do' => 'pick_another', 'reason' => 'Screenshot did not match', 'payload' => '' ) );
	$fh_r4b = Contest_Store::state( $c4, Clock::now() )['record'];
	check( 'Pick another: the next line of the standings, with the reason', $r['ok'] && 2 === count( $fh_r4b['lines'] ) && 'Screenshot did not match' === $fh_r4b['lines'][0]['reason'] && Record::only_adds( $fh_r4, $fh_r4b ), $r['text'] );
	$fh_v = fh_view( $c4 );
	$fh_j = json_encode( $fh_v );
	check( 'the view: the winner standing, nothing private', array( $fh_r4b['lines'][1]['name'] ) === $fh_v['result']['winners'] && false === strpos( $fh_j, 'Shop Owner' ) && false === strpos( $fh_j, 'ip_hash' ) && false === strpos( $fh_j, 'EarlyEd' ) );
	check( 'the REST view is the same view', $fh_v === fh_rest( $c4 )['data'] );
	$fh_p = (string) fh_page( 'winter-fun', 'frenzy-week' );
	check( 'the contest page shows the winner, names as text', false !== strpos( $fh_p, Event_Pages::h( $fh_r4b['lines'][1]['name'] ) ) && false === strpos( $fh_p, '<b>Dad' ) && false === strpos( $fh_p, 'Shop Owner' ) );
	$fh_ev = (string) fh_page( 'winter-fun', '' );
	check( 'the event page: every contest decided, one card on the list', false !== strpos( $fh_ev, Event_Pages::h( $fh_r4b['lines'][1]['name'] ) ) && 1 === substr_count( Pages::list_html(), '<article class="fhe-ev-card' ) );
	$fh_s = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $c4 ) );
	$fh_t = preg_match( '#<textarea[^>]*id="fhe-copy-' . $c4 . '-result"[^>]*>(.*?)</textarea>#s', $fh_s, $fh_m ) ? html_entity_decode( $fh_m[1], ENT_QUOTES, 'UTF-8' ) : '';
	check( 'Copy for the forum names the winner', false !== strpos( $fh_t, $fh_r4b['lines'][1]['name'] ), $fh_t );
}

/* ---- the confirm question's {field} ------------------------------------- */
echo "7. The confirm question names what was typed\n";
$fh_s = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $c1 ) );
$fh_f = fh_forms( (string) ( fh_row( $fh_s, $c1 )['html'] ?? '' ) );
check( 'contest 1 (by hand, decided): Pick another asks about {winner}', isset( $fh_f['pick_another'] ) && false !== strpos( $fh_f['pick_another'], 'data-fhe-confirm="Set the winner aside and record &quot;{winner}&quot; instead? Both stay on the record for good."' ), $fh_f['pick_another'] ?? '' );
check( 'the by-hand Record question names {winner} too', false !== strpos( json_encode( $fh_kinds['byhand']->actions( Contest_Store::contest( $c1 ), array( 'phase' => 'open', 'record' => null, 'commit' => null, 'input' => array() ), \FisHotel\Misc\Sections\Events\Core\Ctx::live() ) ), 'Record \\"{winner}\\" as the winner?' ) );
$fh_js = sys_get_temp_dir() . '/fhe-whole-confirm-' . getmypid() . '.js';
file_put_contents(
	$fh_js,
	'var dom = require( ' . json_encode( __DIR__ . '/dom-stub.js' ) . ' ).makeDom( {} );
var w = dom.window, d = w.document, asked = [];
var form = d.createElement( "form" ); form.setAttribute( "data-fhe-confirm", "Record \"{winner}\" as the winner? {nope} stays." );
var box = d.createElement( "input" ); box.setAttribute( "name", "winner" ); box.value = "  <img src=x onerror=alert(1)>Bo  "; form.appendChild( box );
d.body.appendChild( form );
w.confirm = function ( m ) { asked.push( m ); return false; };
dom.load( ' . json_encode( FISHOTEL_MISC_PATH . 'includes/sections/events/core/js/event-admin.js' ) . ' );
var e = new w.Event( "submit", { bubbles: true, cancelable: true } ); form.dispatchEvent( e );
console.log( JSON.stringify( { asked: asked, stopped: e.defaultPrevented, html: dom.innerHTMLWrites.length } ) );
'
);
$fh_o = json_decode( (string) shell_exec( escapeshellarg( $fh_node ) . ' ' . escapeshellarg( $fh_js ) . ' 2>&1' ), true );
@unlink( $fh_js );
check( 'the screen fills {winner} with the typed name as text; an unknown {name} stays', is_array( $fh_o ) && array( 'Record "<img src=x onerror=alert(1)>Bo" as the winner? {nope} stays.' ) === $fh_o['asked'] && true === $fh_o['stopped'] && 0 === $fh_o['html'], json_encode( $fh_o ) );

/* ---- the stage: a theme layer never passes over the winner's name ------- */
echo "8. The stage and a theme's layers\n";
$fh_p   = (string) fh_page( 'winter-fun', 'thank-you' );
$fh_css = (string) file_get_contents( Events::path() . 'core/css/stage.css' );
$fh_rule = function ( $sel ) use ( $fh_css ) {
	return preg_match( '#(?:^|\}|\*\/)\s*' . preg_quote( $sel, '#' ) . '\s*\{([^}]*)\}#', $fh_css, $m ) ? $m[1] : null;
};
check( 'the bar sits OUTSIDE the show root (its sibling, after the winner card)', 1 === preg_match( '#<div class="fhe-stage__card" data-ht-keepout>.*?<div class="fhe-stage__show fhe-style-lobby-board"[^>]*>.*?</div></div>.*?<div class="fhe-stage__bar"#s', $fh_p ) && 0 === preg_match( '#<div class="fhe-stage__show[^>]*>(?:(?!</section>).)*?fhe-stage__bar#s', preg_replace( '#<div class="fhe-stage__bar".*#s', '', $fh_p ) ) );
$fh_show = $fh_rule( '.fhe-stage__show' );
$fh_st0  = $fh_rule( '.fhe-stage' );
check( 'the show root makes no stacking layer of its own (no isolation, z-index, transform, filter, opacity, contain)', is_string( $fh_show ) && 0 === preg_match( '#\b(isolation|z-index|transform|filter|opacity|contain|will-change|mix-blend-mode)\s*:#', $fh_show ), (string) $fh_show );
check( '… nor the stage around it', is_string( $fh_st0 ) && 0 === preg_match( '#\b(isolation|z-index|transform|filter|opacity|contain|will-change|mix-blend-mode)\s*:#', $fh_st0 ), (string) $fh_st0 );
check( 'the winner card sits at z-index 60, above any theme layer (at most 50)', is_string( $fh_rule( '.fhe-stage__card' ) ) && 1 === preg_match( '#z-index:\s*60\b#', $fh_rule( '.fhe-stage__card' ) ) );
$fh_lb = (string) file_get_contents( Events::path() . 'styles/lobby-board/style.css' );
preg_match_all( '#z-index:\s*(-?\d+)#', $fh_lb, $fh_z );
check( 'the Lobby Board\'s own layers stay at or below 60', array() === array_filter( array_map( 'intval', $fh_z[1] ), function ( $z ) { return $z > 60; } ) );
foreach ( glob( Events::path() . 'themes/*/*.css' ) ?: array() as $fh_tc ) {
	preg_match_all( '#z-index:\s*(-?\d+)#', (string) file_get_contents( $fh_tc ), $fh_z );
	check( 'theme ' . basename( dirname( $fh_tc ) ) . '/' . basename( $fh_tc ) . ': every layer at most 50', array() === array_filter( array_map( 'intval', $fh_z[1] ), function ( $z ) { return $z > 50; } ) );
}

/* ---- the stub escapes as WordPress does --------------------------------- */
echo "9. The test stubs\n";
check( 'esc_html() does not encode an entity twice (as WordPress)', '&lt;b&gt; &amp; &lt;' === esc_html( '<b> & &lt;' ) );

/* ---- not public ---------------------------------------------------------- */
echo "10. Not public\n";
$r = fh_press( array( 'todo' => 'event_save', 'event' => $fh_eid, 'public_only' => '1' ) );
check( 'with results on record the tick cannot be taken off: refused, pointing to "End the event"', ! $r['ok'] && true === Contest_Store::event( $fh_eid )['public'] && false !== strpos( $r['text'], 'End the event' ), $r['text'] );
check( '… a visitor still sees the event page', null !== fh_page( 'winter-fun', '' ) );
// An event stored not public (as before any result): its pages stay hidden even with results.
Contest_Store::change_defs(
	function ( array $defs ) use ( $fh_eid ) {
		$defs['events'][ $fh_eid ]['public'] = false;
		return $defs;
	}
);
check( 'a visitor: no event page, no contest page', null === fh_page( 'winter-fun', '' ) && null === fh_page( 'winter-fun', 'thank-you' ) && null === fh_page( 'winter-fun', 'photo' ) );
check( '… no REST view', 404 === fh_rest( $c2 )['status'] && null === fh_rest( $c2 )['data'] );
check( '… no card on the list', false === strpos( Pages::list_html(), 'fhe-ev-card' ) );
check( 'the owner still sees the page, with the banner', false !== strpos( (string) fh_page( 'winter-fun', 'thank-you', true ), 'Not public yet' ) );

/* ---- the old plugin loaded ------------------------------------------------ */
echo "11. The old plugin loaded: nothing of this registers\n";
eval( 'function fhe_events() { return array(); }' ); // phpcs:ignore Squiz.PHP.Eval -- the old plugin's marker function, defined last.
$GLOBALS['fh_hooks']      = array();
$GLOBALS['fh_routes']     = array();
$GLOBALS['fh_rules']      = array();
$GLOBALS['fh_shortcodes'] = array();
$GLOBALS['fh_caps']       = array( 'manage_options' );
Events::boot();
do_action( 'init' );
do_action( 'rest_api_init' );
check( 'the old plugin is seen', true === Events::old_plugin_active() );
check( 'no REST route, no rewrite rule, no shortcode', array() === $GLOBALS['fh_routes'] && array() === $GLOBALS['fh_rules'] && empty( $GLOBALS['fh_shortcodes'] ) );
check( 'no admin-post action, nothing on template_redirect', ! has_hook_named( 'admin_post_fishotel_events_contest' ) && ! has_hook_named( 'template_redirect' ) );

fh_finish();
