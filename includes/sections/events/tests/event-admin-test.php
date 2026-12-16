<?php
/**
 * The owner's Events screen (Core\Event_Admin) and the Games tab beside it:
 *   - one admin-post action (fishotel_events_contest): capability and nonce
 *   - New event, with "Split into N contests of D days" (dates, closing
 *     times, announce days, kind, style) and the UTC tick
 *   - event / contest words refused in whole sentences: days the wrong way
 *     round, days outside the event, a style that does not fit, a taken
 *     web address word (drawings, reserved words, another event)
 *   - locked fields (a started drawing, a result) shown read-only and
 *     refused when posted changed; the rest still saves
 *   - Remove refused while anything is held; End the event
 *   - act: only the buttons the kind offers now, the fields it lists plus
 *     core's one payload field, unslashed and whole (3,000 tickets)
 *   - Pick another needs a reason; messages kept for the redirect, escaped
 *   - the screens: events list, an event, a contest (the hook rows the kind
 *     scripts find, hidden fields, "Use my own seed" links, confirm
 *     sentences, Copy for the forum, the record), skipped folders, the
 *     Draw Check page setting (never autoloaded)
 *   - the Games tab: today's page byte for byte but the tab bar and the
 *     two added lines (sha256 of the base commit's render); the game note
 *     printed escaped; a wheel a contest replaces is warned about
 *
 * Run from the plugin root:  php includes/sections/events/tests/event-admin-test.php
 */

require_once __DIR__ . '/core-fixtures.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-admin.php';

use FisHotel\Misc\Sections\Events\Admin;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Event_Admin;
use FisHotel\Misc\Sections\Events\Core\Registry;

/* ---- scripts the screen enqueues (the stubs have none) ----------------- */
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

/* ---- a kind of this test's own, and a bad folder (in a temp folder) ---- */
$fh_tmp = sys_get_temp_dir() . '/fhe-admin-test-' . getmypid() . '/';
@mkdir( $fh_tmp . 'kinds/parrot', 0777, true );
@mkdir( $fh_tmp . 'kinds/Bad_Folder', 0777, true );
file_put_contents(
	$fh_tmp . 'kinds/parrot/kind.php',
	<<<'PHP'
<?php
namespace FisHotel\Misc\Sections\Events\Kinds\Parrot;
use FisHotel\Misc\Sections\Events\Core;
defined( 'ABSPATH' ) || exit;
class Kind extends Core\Kind_Base {
	public function id() { return 'parrot'; }
	public function label() { return 'Repeats what it is given (test)'; }
	public function shows() { return 'scores'; }
	public function fields() {
		return array(
			'words'  => array( 'label' => 'Words', 'type' => 'text', 'default' => 'hello' ),
			'pieces' => array( 'label' => 'Pieces', 'type' => 'textarea', 'hidden_until' => 'Use my own pieces' ),
			'secret' => array( 'label' => 'Filled by the page', 'type' => 'hidden' ),
		);
	}
	public function clean( array $posted, array $old, $locked ) {
		$errors = array();
		$words  = isset( $posted['words'] ) ? (string) $posted['words'] : (string) ( $old['words'] ?? '' );
		if ( 'bad' === $words ) {
			$errors[] = 'Words may not be <bad>.';
		}
		return array( 'settings' => array( 'words' => $words, 'pieces' => (string) ( $posted['pieces'] ?? ( $old['pieces'] ?? '' ) ) ), 'errors' => $errors );
	}
	public function assets() {
		return array( 'admin' => array( 'admin.js' ), 'deps' => array( 'fhe-test-dep' ) );
	}
	public function actions( array $c, array $state, Core\Ctx $ctx ) {
		return array(
			array( 'do' => 'take', 'label' => 'Take it', 'confirm' => 'Take it? <Sure>', 'primary' => true, 'fields' => array( 'tickets' => array( 'label' => 'Tickets', 'type' => 'hidden' ), 'name' => array( 'label' => 'A name', 'type' => 'text' ) ) ),
			array( 'do' => 'fail', 'label' => 'Fail' ),
		);
	}
	public function act( $do, array $c, array $state, array $input, Core\Ctx $ctx ) {
		$GLOBALS['fhe_parrot'][] = array( $do, $input, $ctx->source );
		if ( 'fail' === $do ) {
			return array( 'error' => 'No <b>way</b> & "never".' );
		}
		if ( 'take' === $do ) {
			return array( 'input' => array( 'data' => array( 'len' => strlen( (string) ( $input['payload'] ?? '' ) ) ) ), 'notice' => 'Taken.' );
		}
		return array( 'error' => 'Unknown.' );
	}
	public function label_for( array $record ) { return 'Parrot.'; }
}
return new Kind();
PHP
);
file_put_contents( $fh_tmp . 'kinds/parrot/admin.js', '/* test */' );
file_put_contents( $fh_tmp . 'kinds/Bad_Folder/kind.php', "<?php\nreturn null;\n" );
register_shutdown_function(
	function () use ( $fh_tmp ) {
		foreach ( array( 'kinds/parrot/kind.php', 'kinds/parrot/admin.js', 'kinds/Bad_Folder/kind.php' ) as $f ) {
			@unlink( $fh_tmp . $f );
		}
		foreach ( array( 'kinds/parrot', 'kinds/Bad_Folder', 'kinds', '' ) as $d ) {
			@rmdir( $fh_tmp . $d );
		}
	}
);
fh_core_fixtures();
add_filter(
	'fishotel_events_module_dirs',
	function ( $dirs ) use ( $fh_tmp ) {
		$dirs[] = $fh_tmp;
		return $dirs;
	}
);
Registry::reset();
// The Games tab's state, exactly as the base commit's render was taken (section 12 compares).
$wpdb->create_scores_table();
update_option( 'permalink_structure', '/%postname%/' );
foreach ( array( array( 'frenzy', 'Reef<b>Dad</b>', 990 ), array( 'fishmas', 'GobyGal', 900 ) ) as $fh_r ) {
	$wpdb->insert( 'wp_fhe_scores', array( 'event' => $fh_r[0], 'name' => $fh_r[1], 'score' => $fh_r[2], 'ip_hash' => 'x', 'created' => '2031-01-02 10:00:00' ) );
}
update_option( 'fhe_wheel_finale', array( 'entries' => array( array( 'name' => 'SoloSam', 'entries' => 1 ), array( 'name' => 'TangTamer', 'entries' => 2 ) ), 'result' => array( 'winner' => 'SoloSam', 'total' => 3, 'time' => '2031-01-03 20:34:00' ) ) );
\FisHotel\Misc\Sections\Events\Catalog::add_drawing( 'Thank-you draw', 'A test prize', 'thanks-draw' );
fh_zone( 'America/Chicago' );
Clock::freeze( new DateTimeImmutable( '2031-01-06 12:00:00', new DateTimeZone( 'America/Chicago' ) ) );

/* ---- helpers ------------------------------------------------------------ */
/** WordPress adds slashes to what is posted; do the same. */
function fh_slash( $v ) {
	return is_array( $v ) ? array_map( 'fh_slash', $v ) : addslashes( (string) $v );
}
/** Post one form to the handler: [ 'stop' => the redirect or die, 'msg' => the kept message ]. */
function fh_admin_post( array $fields, $nonce = 'nonce-fishotel_events_contest' ) {
	if ( 'act' === ( $fields['todo'] ?? '' ) && ! array_key_exists( 'seen', $fields ) ) {
		// As the browser does: the form says what the contest screen showed (opened just before).
		$fields['seen'] = Contest_Store::seen( (string) ( $fields['contest'] ?? '' ) );
	}
	$_POST    = fh_slash( array_merge( array( 'action' => 'fishotel_events_contest' ), $fields ) );
	$_REQUEST = $_POST + ( null === $nonce ? array() : array( '_wpnonce' => $nonce ) );
	unset( $GLOBALS['fh_transients']['fhe_msg_1'] );
	$stop = 'no stop';
	try {
		Event_Admin::handle();
	} catch ( Fh_Stop $e ) {
		$stop = $e->getMessage();
	}
	$msg = isset( $GLOBALS['fh_transients']['fhe_msg_1'] ) ? $GLOBALS['fh_transients']['fhe_msg_1'] : null;
	return array(
		'stop' => $stop,
		'msg'  => $msg,
		'text' => is_array( $msg ) ? (string) $msg['text'] : '',
		'ok'   => is_array( $msg ) && 'success' === $msg['type'],
	);
}
/** The Events tab as the owner sees it. */
function fh_screen( array $get ) {
	$_GET = $get;
	ob_start();
	Admin::render_page();
	return fh_keep_screen( (string) ob_get_clean(), $_GET );
}
/** What a person reads: the text without tags, attributes and scripts. */
function fh_words( $html ) {
	return html_entity_decode( strip_tags( (string) preg_replace( '#<(script|textarea)\b.*?</\1>#s', ' ', $html ) ), ENT_QUOTES, 'UTF-8' );
}
function fh_event_id( $short ) {
	$e = Contest_Store::event_by_short( $short );
	return $e ? $e['id'] : '';
}
function fh_contests_of( $eid ) {
	$out = array();
	foreach ( Contest_Store::defs()['contests'] as $c ) {
		if ( $eid === $c['event'] ) {
			$out[] = $c;
		}
	}
	usort(
		$out,
		function ( $a, $b ) {
			return $a['n'] - $b['n'];
		}
	);
	return $out;
}
$fh_new = array(
	'todo'      => 'event_new',
	'title'     => 'Winter Fun',
	'short'     => 'winter-fun',
	'theme'     => 'fixture',
	'first_day' => '2031-01-01',
	'last_day'  => '2031-01-12',
	'closes'    => '21:00',
	'tagline'   => 'Four small contests',
	'split_n'   => '4',
	'split_d'   => '3',
);

echo "1. One action, the capability and the nonce\n";
$GLOBALS['fh_caps'] = array();
$r = fh_admin_post( $fh_new );
check( 'without manage_options: refused, nothing written', 0 === strpos( $r['stop'], 'die:' ) && null === Contest_Store::raw( Contest_Store::DEFS ), $r['stop'] );
$GLOBALS['fh_caps'] = array( 'manage_options' );
$r = fh_admin_post( $fh_new, 'forged' );
check( 'a wrong nonce: refused, nothing written', 'die: bad nonce' === $r['stop'] && null === Contest_Store::raw( Contest_Store::DEFS ), $r['stop'] );
$r = fh_admin_post( $fh_new, null );
check( 'no nonce: refused', 'die: bad nonce' === $r['stop'] );
$fh_saved_hooks      = $GLOBALS['fh_hooks'];
$GLOBALS['fh_hooks'] = array();
Admin::init();
check( 'Admin::init() adds admin_post_fishotel_events_contest → Event_Admin::handle', ! empty( $GLOBALS['fh_hooks']['admin_post_fishotel_events_contest'] ) && array( Event_Admin::class, 'handle' ) === $GLOBALS['fh_hooks']['admin_post_fishotel_events_contest'][10][0][0] );
check( '… and the Events tab\'s scripts on admin_enqueue_scripts', in_array( array( array( Event_Admin::class, 'enqueue' ), 1 ), $GLOBALS['fh_hooks']['admin_enqueue_scripts'][10], true ) );
$GLOBALS['fh_hooks'] = $fh_saved_hooks;

echo "2. New event, split into 4 contests of 3 days\n";
$r = fh_admin_post( $fh_new );
$fh_eid = fh_event_id( 'winter-fun' );
check( 'saved, with a plain sentence', $r['ok'] && '' !== $fh_eid, json_encode( $r ) );
check( 'the answer goes back to the Events tab, to the new event', 0 === strpos( $r['stop'], 'redirect: https://shop.test/wp-admin/admin.php?page=fishotel-misc-events&tab=events&event=' . $fh_eid . '&fhe_msg=' ) && false !== strpos( $r['stop'], '#fhe-' . $fh_eid ), $r['stop'] );
$fh_e = Contest_Store::event( $fh_eid );
check( 'the event: words, days, closing time, theme', 'Winter Fun' === $fh_e['title'] && 'Four small contests' === $fh_e['tagline'] && '2031-01-01' === $fh_e['first_day'] && '2031-01-12' === $fh_e['last_day'] && '21:00' === $fh_e['closes'] && 'fixture' === $fh_e['theme'], json_encode( $fh_e ) );
check( 'not on the Giveaways page until ticked', false === $fh_e['public'] && false === $fh_e['ended'] );
$fh_cs = fh_contests_of( $fh_eid );
check( 'four contests, in order', 4 === count( $fh_cs ) && array( 1, 2, 3, 4 ) === array_map( 'intval', array_column( $fh_cs, 'n' ) ) && count( $fh_e['contests'] ) === 4 );
check( 'titles Contest 1 … 4', array( 'Contest 1', 'Contest 2', 'Contest 3', 'Contest 4' ) === array_column( $fh_cs, 'title' ) );
check( 'consecutive days, 3 each', array( '2031-01-01', '2031-01-04', '2031-01-07', '2031-01-10' ) === array_column( $fh_cs, 'from' ) && array( '2031-01-03', '2031-01-06', '2031-01-09', '2031-01-12' ) === array_column( $fh_cs, 'to' ), json_encode( array_column( $fh_cs, 'to' ) ) );
check( 'closes at the last day + the closing time', array( '2031-01-03 21:00', '2031-01-06 21:00', '2031-01-09 21:00', '2031-01-12 21:00' ) === array_column( $fh_cs, 'closes_at' ) );
check( 'winner announced the next day', array( '2031-01-04', '2031-01-07', '2031-01-10', '2031-01-13' ) === array_column( $fh_cs, 'announce_on' ) );
check( 'the plain reveal; web address words contest-1 …', array( 'plain', 'plain', 'plain', 'plain' ) === array_column( $fh_cs, 'style' ) && 'contest-1' === $fh_cs[0]['short'] );
check( 'how the winner is picked: not chosen yet (each contest\'s screen asks for it first)', array( '', '', '', '' ) === array_map( 'strval', array_column( $fh_cs, 'kind' ) ), json_encode( array_column( $fh_cs, 'kind' ) ) );
check( 'every closing time reads back through Clock::at()', 4 === count( array_filter( array_map( array( Clock::class, 'at' ), array_column( $fh_cs, 'closes_at' ) ) ) ) );
check( 'the defs were written through change_defs (never autoloaded)', 'no' === $wpdb->get_var( "SELECT autoload FROM wp_options WHERE option_name = 'fishotel_events_defs'" ) );
$r = fh_admin_post( array_merge( $fh_new, array( 'short' => 'winter-two', 'split_n' => '5', 'split_d' => '3' ) ) );
check( '5 × 3 does not fit 12 days: refused in a sentence', ! $r['ok'] && false !== strpos( $r['text'], '15 days' ) && false !== strpos( $r['text'], '12' ) && '' === fh_event_id( 'winter-two' ), $r['text'] );
$fh_plan = Event_Admin::split_plan( '2031-03-07', 2, 2, '21:00' );
check( 'split_plan() across the change to daylight saving time', '2031-03-08 21:00' === $fh_plan[0]['closes_at'] && '2031-03-10 21:00' === $fh_plan[1]['closes_at'] && '2031-03-11' === $fh_plan[1]['announce_on'], json_encode( $fh_plan ) );

echo "3. The UTC tick\n";
fh_zone( 'UTC' );
$r = fh_admin_post( array_merge( $fh_new, array( 'short' => 'utc-fun', 'split_n' => '', 'split_d' => '' ) ) );
check( 'the shop on UTC: refused until "The shop really is on UTC" is ticked', ! $r['ok'] && false !== strpos( $r['text'], 'really is on UTC' ) && '' === fh_event_id( 'utc-fun' ), $r['text'] );
$fh_s = fh_screen( array( 'tab' => 'events', 'view' => 'new' ) );
check( '… the new event form shows the tick and the shop time', false !== strpos( $fh_s, 'name="utc_ok"' ) && false !== strpos( fh_words( $fh_s ), 'UTC' ), '' );
$r = fh_admin_post( array_merge( $fh_new, array( 'short' => 'utc-fun', 'split_n' => '', 'split_d' => '', 'utc_ok' => '1' ) ) );
check( 'ticked: saved', $r['ok'] && '' !== fh_event_id( 'utc-fun' ), $r['text'] );
fh_zone( 'America/Chicago' );
$fh_s = fh_screen( array( 'tab' => 'events', 'view' => 'new' ) );
check( 'a named zone: no tick, the zone in words', false === strpos( $fh_s, 'name="utc_ok"' ) && false !== strpos( fh_words( $fh_s ), 'CST' ) );

echo "4. Event words refused in whole sentences\n";
$fh_refuse = array(
	'the last day before the first'       => array( array( 'short' => 'back-ward', 'first_day' => '2031-01-12', 'last_day' => '2031-01-01', 'split_n' => '', 'split_d' => '' ), 'last day' ),
	'no title'                            => array( array( 'short' => 'no-title', 'title' => '  ', 'split_n' => '', 'split_d' => '' ), 'title' ),
	'a built-in drawing\'s word (finale)' => array( array( 'short' => 'finale', 'split_n' => '', 'split_d' => '' ), 'already' ),
	'a reserved word (list)'              => array( array( 'short' => 'list', 'split_n' => '', 'split_d' => '' ), 'already' ),
	'a reserved word (contest)'           => array( array( 'short' => 'contest', 'split_n' => '', 'split_d' => '' ), 'already' ),
	'an older game word (fishmas)'        => array( array( 'short' => 'fishmas', 'split_n' => '', 'split_d' => '' ), 'already' ),
	'another event\'s word'               => array( array( 'short' => 'winter-fun', 'split_n' => '', 'split_d' => '' ), 'already' ),
	'capitals and spaces'                 => array( array( 'short' => 'Winter Fun', 'split_n' => '', 'split_d' => '' ), 'small letters' ),
	'a day that is not on the calendar'   => array( array( 'short' => 'feb-thirty', 'first_day' => '2031-02-30', 'split_n' => '', 'split_d' => '' ), 'day' ),
	'a closing time that is not one'      => array( array( 'short' => 'bad-time', 'closes' => '24:00', 'split_n' => '', 'split_d' => '' ), 'closing time' ),
);
$fh_refuse['an owner-added drawing\'s word'] = array( array( 'short' => 'thanks-draw', 'split_n' => '', 'split_d' => '' ), 'already' );
foreach ( $fh_refuse as $fh_label => $fh_case ) {
	$fh_before = Contest_Store::raw( Contest_Store::DEFS );
	$r         = fh_admin_post( array_merge( $fh_new, $fh_case[0] ) );
	check( $fh_label . ': refused, nothing written', ! $r['ok'] && false !== stripos( $r['text'], $fh_case[1] ) && $fh_before === Contest_Store::raw( Contest_Store::DEFS ) && preg_match( '/\.$/', $r['text'] ), $r['text'] );
}
check( 'a drawing can no longer take an event\'s word', 'fhe_slug_taken' === \FisHotel\Misc\Sections\Events\Catalog::add_drawing( 'X', 'Y', 'winter-fun' )['error'] );

echo "5. A contest's words\n";
$fh_c1  = $fh_cs[0]['id'];
$fh_c2  = $fh_cs[1]['id'];
$fh_c4  = $fh_cs[3]['id'];
$fh_ok  = array(
	'todo'         => 'contest_save',
	'event'        => $fh_eid,
	'contest'      => $fh_c1,
	'n'            => '1',
	'title'        => 'Photo',
	'short'        => 'photo',
	'kind'         => 'fixture',
	'style'        => 'fixture',
	'prize'        => 'A test prize',
	'how_to_enter' => 'Post one photo in the thread.',
	'from'         => '2031-01-01',
	'to'           => '2031-01-03',
	'closes_at'    => '2031-01-03T21:00',
	'announce_on'  => '2031-01-04',
	'replaces'     => '',
	'k'            => array( 'how' => 'O\'Brien\'s way', 'pick' => 'first' ),
);
$r      = fh_admin_post( $fh_ok );
$fh_c   = Contest_Store::contest( $fh_c1 );
check( 'saved', $r['ok'] && 'Photo' === $fh_c['title'] && 'photo' === $fh_c['short'] && 'fixture' === $fh_c['kind'] && 'fixture' === $fh_c['style'], $r['text'] );
check( 'the answer goes back to this contest', false !== strpos( $r['stop'], '&event=' . $fh_eid . '&contest=' . $fh_c1 . '&fhe_msg=' ) && '#fhe-' . $fh_c1 === substr( $r['stop'], -strlen( '#fhe-' . $fh_c1 ) ), $r['stop'] );
check( 'closes_at stored as Clock::at() reads it', '2031-01-03 21:00' === $fh_c['closes_at'] && null !== Clock::at( $fh_c['closes_at'] ) );
check( 'the kind\'s settings through its clean(), unslashed', 'O\'Brien\'s way' === $fh_c['settings']['how'] && 'first' === $fh_c['settings']['pick'], json_encode( $fh_c['settings'] ) );
$fh_bad = array(
	'the last day before the first'         => array( array( 'from' => '2031-01-03', 'to' => '2031-01-02' ), 'last day' ),
	'days outside the event'                => array( array( 'from' => '2030-12-30' ), 'event' ),
	'a style that does not fit the kind'    => array( array( 'kind' => 'parrot', 'style' => 'fixture' ), 'reveal' ),
	'a style that is not installed'         => array( array( 'style' => 'nowhere' ), 'reveal' ),
	'a kind that is not installed'          => array( array( 'kind' => 'nowhere' ), 'winner is picked' ),
	'a web address word another contest has' => array( array( 'short' => 'contest-2' ), 'already' ),
	'a closing time that is not one'        => array( array( 'closes_at' => '2031-01-03T24:00' ), 'closing time' ),
	'no closing time'                       => array( array( 'closes_at' => '' ), 'closing time' ),
	'a closing time before the first day'   => array( array( 'closes_at' => '2030-12-31T21:00' ), 'closing time' ),
	'no title'                              => array( array( 'title' => '' ), 'title' ),
	'a number another contest has'          => array( array( 'n' => '2' ), 'number' ),
	'the kind\'s own refusal'               => array( array( 'kind' => 'parrot', 'style' => 'plain', 'k' => array( 'words' => 'bad' ) ), 'may not be' ),
	'a card that is not a built-in one'     => array( array( 'replaces' => 'nowhere' ), 'card' ),
);
foreach ( $fh_bad as $fh_label => $fh_case ) {
	$fh_before = Contest_Store::raw( Contest_Store::DEFS );
	$r         = fh_admin_post( array_merge( $fh_ok, $fh_case[0] ) );
	check( $fh_label . ': refused, nothing written', ! $r['ok'] && false !== stripos( $r['text'], $fh_case[1] ) && $fh_before === Contest_Store::raw( Contest_Store::DEFS ), $r['text'] );
}
$r = fh_admin_post( array_merge( $fh_ok, array( 'replaces' => 'finale' ) ) );
check( 'takes the place of a built-in card (finale)', $r['ok'] && 'finale' === Contest_Store::contest( $fh_c1 )['replaces'], $r['text'] );
$r = fh_admin_post( array_merge( $fh_ok, array( 'contest' => $fh_c2, 'n' => '2', 'short' => 'contest-2', 'from' => '2031-01-04', 'to' => '2031-01-06', 'closes_at' => '2031-01-06T21:00', 'announce_on' => '2031-01-07', 'kind' => 'parrot', 'style' => 'plain', 'k' => array( 'words' => 'hi', 'pieces' => 'A-B' ) ) ) );
check( 'contest 2 takes the test kind (scores, plain)', $r['ok'] && 'parrot' === Contest_Store::contest( $fh_c2 )['kind'], $r['text'] );

echo "6. New contest\n";
$r = fh_admin_post( array( 'todo' => 'contest_new', 'event' => $fh_eid, 'title' => 'Weigh-in', 'kind' => 'fixture', 'from' => '2031-01-10', 'to' => '2031-01-12' ) );
$fh_cs = fh_contests_of( $fh_eid );
$fh_c5 = end( $fh_cs );
check( 'added at the end, numbered on, closing and announce days filled in', $r['ok'] && 5 === (int) $fh_c5['n'] && 'Weigh-in' === $fh_c5['title'] && 'weigh-in' === $fh_c5['short'] && '2031-01-12 21:00' === $fh_c5['closes_at'] && '2031-01-13' === $fh_c5['announce_on'] && 'plain' === $fh_c5['style'], json_encode( $fh_c5 ) . $r['text'] );
check( '… and the answer opens it', false !== strpos( $r['stop'], '&contest=' . $fh_c5['id'] ) );
$r = fh_admin_post( array( 'todo' => 'contest_new', 'event' => $fh_eid, 'title' => 'Late', 'kind' => 'fixture', 'from' => '2031-01-12', 'to' => '2031-01-14' ) );
check( 'outside the event\'s days: refused', ! $r['ok'] && false !== strpos( $r['text'], 'event' ), $r['text'] );
$r = fh_admin_post( array( 'todo' => 'contest_new', 'event' => 'e999', 'title' => 'Lost' ) );
check( 'an event that is not there: refused', ! $r['ok'] && false !== strpos( $r['text'], 'not there' ), $r['text'] );

echo "7. act: the kind's buttons only, its fields plus core's payload\n";
$fh_tickets = array();
for ( $i = 1; $i <= 3000; $i++ ) {
	$fh_tickets[] = 'Name ' . $i . ' "O\'Reef" \\ <x>';
}
$fh_payload = json_encode( array( 'ranked' => $fh_tickets ) );
$GLOBALS['fhe_parrot'] = array();
$r = fh_admin_post( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $fh_c2, 'do' => 'take', 'tickets' => '[1,2]', 'name' => 'Bo\'s', 'payload' => $fh_payload, 'sneaky' => 'x' ) );
$fh_seen = $GLOBALS['fhe_parrot'][0][1] ?? array();
check( 'done, with the kind\'s notice', $r['ok'] && 'Taken.' === $r['text'], json_encode( $r ) );
check( 'payload passed whole and unslashed (3,000 tickets in one field)', $fh_payload === ( $fh_seen['payload'] ?? null ) && 3000 === count( json_decode( $fh_seen['payload'], true )['ranked'] ) );
check( 'the action\'s own fields, unslashed; nothing it did not list', '[1,2]' === $fh_seen['tickets'] && 'Bo\'s' === $fh_seen['name'] && ! isset( $fh_seen['sneaky'] ) && ! isset( $fh_seen['todo'] ), json_encode( array_keys( $fh_seen ) ) );
check( 'run with Ctx::live() (the screen)', 'screen' === $GLOBALS['fhe_parrot'][0][2] );
check( 'the input row written by core', strlen( $fh_payload ) === Contest_Store::read( Contest_Store::IN . $fh_c2 )['data']['len'] );
$GLOBALS['fhe_parrot'] = array();
$r = fh_admin_post( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $fh_c2, 'do' => 'auto_close' ) );
check( 'a button the kind does not offer now: refused, act() never called', ! $r['ok'] && array() === $GLOBALS['fhe_parrot'] && false !== strpos( $r['text'], 'not offered' ), $r['text'] );
$r = fh_admin_post( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $fh_c2, 'do' => 'fail' ) );
check( 'the kind\'s refusal kept for the redirect as it was', ! $r['ok'] && 'No <b>way</b> & "never".' === $r['text'], $r['text'] );
$fh_s = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $fh_c2, 'fhe_msg' => 'ev' ) );
check( '… and shown escaped, once', false !== strpos( $fh_s, 'No &lt;b&gt;way&lt;/b&gt; &amp; &quot;never&quot;.' ) && false === strpos( $fh_s, '<b>way</b>' ) );
check( '… only once (the kept message is gone after it is shown)', ! isset( $GLOBALS['fh_transients']['fhe_msg_1'] ) );
$r = fh_admin_post( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => 'c999', 'do' => 'take' ) );
check( 'a contest that is not there: refused', ! $r['ok'] && false !== strpos( $r['text'], 'not there' ), $r['text'] );

echo "8. The fixture contest: entries, a start, a record, pick another\n";
$r = fh_admin_post( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $fh_c1, 'do' => 'save_entries', 'entries' => "GobyGal\nTangTamer\nO'Brien" ) );
check( 'Save the list (contest 1 is closed by now: 01-06-31 noon)', $r['ok'] && "GobyGal\nTangTamer\nO'Brien" === Contest_Store::read( Contest_Store::IN . $fh_c1 )['entries_text'], $r['text'] );
$r = fh_admin_post( array( 'todo' => 'contest_remove', 'event' => $fh_eid, 'contest' => $fh_c1 ) );
check( 'Remove a contest with a saved list: refused, kept', ! $r['ok'] && false !== strpos( $r['text'], 'kept for good' ) && null !== Contest_Store::contest( $fh_c1 ), $r['text'] );
$r = fh_admin_post( array( 'todo' => 'event_remove', 'event' => $fh_eid ) );
check( 'Remove its event: refused, kept', ! $r['ok'] && false !== strpos( $r['text'], 'kept for good' ) && null !== Contest_Store::event( $fh_eid ), $r['text'] );
Contest_Store::run_act( $fh_c1, 'start', array(), Ctx::live() );
check( '(a drawing started on contest 1)', Contest_Store::exists( Contest_Store::COMMIT . $fh_c1 ) );
$fh_locked = array(
	'the days'                    => array( 'to' => '2031-01-04', 'closes_at' => '2031-01-04T21:00' ),
	'the closing time'            => array( 'closes_at' => '2031-01-03T22:00' ),
	'how the winner is picked'    => array( 'kind' => 'parrot', 'style' => 'plain' ),
	'the number'                  => array( 'n' => '7' ),
	'the kind\'s settings'        => array( 'k' => array( 'how' => 'O\'Brien\'s way', 'pick' => 'typed' ) ),
);
foreach ( $fh_locked as $fh_label => $fh_over ) {
	$fh_before = Contest_Store::raw( Contest_Store::DEFS );
	$r         = fh_admin_post( array_merge( $fh_ok, $fh_over ) );
	check( 'after the start, ' . $fh_label . ': refused in a sentence, nothing written', ! $r['ok'] && false !== strpos( $r['text'], 'drawing has started' ) && $fh_before === Contest_Store::raw( Contest_Store::DEFS ), $r['text'] );
}
$fh_keep = $fh_ok;
unset( $fh_keep['k'], $fh_keep['n'], $fh_keep['from'], $fh_keep['to'], $fh_keep['closes_at'], $fh_keep['kind'] ); // What a read-only (disabled) field leaves out.
$r = fh_admin_post( array_merge( $fh_keep, array( 'title' => 'Photo of the week', 'prize' => 'Another test prize' ) ) );
$fh_c = Contest_Store::contest( $fh_c1 );
check( 'the title and prize can still change', $r['ok'] && 'Photo of the week' === $fh_c['title'] && 'Another test prize' === $fh_c['prize'] && '2031-01-03 21:00' === $fh_c['closes_at'] && 'fixture' === $fh_c['kind'], $r['text'] );
$fh_s = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $fh_c1 ) );
check( 'the locked fields are shown read-only, with the reason', false !== strpos( fh_words( $fh_s ), 'The drawing has started, so this can no longer change.' ) && 1 === preg_match( '/<input[^>]*name="from"[^>]*disabled/', $fh_s ) && 1 === preg_match( '/<select[^>]*name="kind"[^>]*disabled/', $fh_s ) );
$fh_state = Contest_Store::state( $fh_c1, Clock::now() );
check( 'the row the kind\'s script finds: data-fhe-contest, data-fhe-kind, data-fhe-state (phase, the commit for the owner)', 1 === preg_match( '/data-fhe-contest="' . $fh_c1 . '" data-fhe-kind="fixture" data-fhe-state="([^"]*)"/', $fh_s, $fh_m ) && 'started' === json_decode( html_entity_decode( $fh_m[1], ENT_QUOTES ), true )['phase'] && 'FIXTURE-SEED-' . $fh_c1 === json_decode( html_entity_decode( $fh_m[1], ENT_QUOTES ), true )['commit']['seed'] );
check( 'the state words: "Drawing started"', false !== strpos( fh_words( $fh_s ), 'Drawing started' ) );
Contest_Store::run_act( $fh_c1, 'record', array(), Ctx::live() );
$r = fh_admin_post( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $fh_c1, 'do' => 'pick_another', 'reason' => '   ' ) );
check( 'Pick another with no reason: refused, the record unchanged', ! $r['ok'] && false !== strpos( $r['text'], 'reason' ) && array( 'GobyGal' ) === \FisHotel\Misc\Sections\Events\Core\Record::current_winners( Contest_Store::read( Contest_Store::RECORD . $fh_c1 ) ), $r['text'] );
$r = fh_admin_post( array( 'todo' => 'act', 'event' => $fh_eid, 'contest' => $fh_c1, 'do' => 'pick_another', 'reason' => 'did not claim by 01-10-31' ) );
check( 'with a reason: the next winner, the earlier line kept', $r['ok'] && array( 'TangTamer' ) === \FisHotel\Misc\Sections\Events\Core\Record::current_winners( Contest_Store::read( Contest_Store::RECORD . $fh_c1 ) ), $r['text'] );
$r = fh_admin_post( array_merge( $fh_ok, array( 'closes_at' => '2031-01-03T22:00' ) ) );
check( 'after the record, the closing time: refused', ! $r['ok'] && false !== strpos( $r['text'], 'winner is recorded' ), $r['text'] );
$fh_s = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $fh_c1 ) );
$fh_w = fh_words( $fh_s );
check( 'the state words: "Winner: TangTamer"', false !== strpos( $fh_w, 'Winner: TangTamer' ), '' );
check( 'the record (the kind\'s record_html) with the reason', false !== strpos( $fh_s, 'fhe-record__lines' ) && false !== strpos( $fh_w, 'did not claim by 01-10-31' ) );
check( 'Copy for the forum: the opening post and the result', false !== strpos( $fh_s, 'id="fhe-copy-' . $fh_c1 . '-opening"' ) && false !== strpos( $fh_s, 'id="fhe-copy-' . $fh_c1 . '-result"' ) && false !== strpos( $fh_s, 'Winner: TangTamer' ) );
check( 'View public page, in a new tab', 1 === preg_match( '#<a [^>]*href="https://shop.test/giveaways/winter-fun/photo/"[^>]*target="_blank"#', $fh_s ) );
$fh_w2 = str_replace( array( 'Test kind (fixture)', 'Picked by the fixture kind.' ), '', $fh_w ); // The fixture's own words.
check( 'the words "phase", "commit" and "kind" are never shown alone', 0 === preg_match( '/\b(phase|commit|kind)\b/i', $fh_w2, $fh_m ), $fh_m[0] ?? '' );
$r = fh_admin_post( array( 'todo' => 'contest_remove', 'event' => $fh_eid, 'contest' => $fh_c1 ) );
check( 'Remove a contest with a result: refused', ! $r['ok'] && false !== strpos( $r['text'], 'A recorded result is kept for good.' ) && null !== Contest_Store::contest( $fh_c1 ) );
$r = fh_admin_post( array( 'todo' => 'contest_remove', 'event' => $fh_eid, 'contest' => $fh_c4 ) );
check( 'a contest holding nothing: removed', $r['ok'] && null === Contest_Store::contest( $fh_c4 ) && ! in_array( $fh_c4, Contest_Store::event( $fh_eid )['contests'], true ), $r['text'] );

echo "9. The contest screen of a contest still open\n";
Clock::freeze( new DateTimeImmutable( '2031-01-05 12:00:00', new DateTimeZone( 'America/Chicago' ) ) );
$fh_s = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid, 'contest' => $fh_c2 ) );
$fh_w = fh_words( $fh_s );
check( 'Open — closes 01-06-31 9:00 PM CST', false !== strpos( $fh_w, 'Open — closes 01-06-31 9:00 PM CST' ), '' );
check( 'every act form posts core\'s one payload field', preg_match_all( '/<form[^>]*class="fhe-act[^"]*"/', $fh_s ) === preg_match_all( '/<input type="hidden" name="payload" value="">/', $fh_s ) && preg_match_all( '/<form[^>]*class="fhe-act[^"]*"/', $fh_s ) >= 2 );
check( 'a hidden field is an <input type="hidden">', 1 === preg_match( '/<input type="hidden" name="tickets"/', $fh_s ) );
check( 'the confirm sentence on its button, escaped', false !== strpos( $fh_s, 'data-fhe-confirm="Take it? &lt;Sure&gt;"' ) );
check( 'a "hidden until" field sits behind its link', 1 === preg_match( '/class="[^"]*fhe-reveal[^"]*"[^>]*>Use my own pieces</', $fh_s ) && false !== strpos( $fh_s, 'name="k[pieces]"' ) );
check( 'the kind\'s hidden field in the settings form', false !== strpos( $fh_s, '<input type="hidden" name="k[secret]"' ) );
check( 'only the styles that fit (scores: plain only)', false === strpos( $fh_s, 'Test style (fixture)' ) );
$GLOBALS['fh_scripts'] = array();
$_GET                  = array( 'page' => 'fishotel-misc-events', 'tab' => 'events', 'event' => $fh_eid, 'contest' => $fh_c2 );
Event_Admin::enqueue( 'fishotel-tools_page_fishotel-misc-events' );
check( 'a kind folder with no web address (outside the plugin): its script is not enqueued', '' === Registry::kind_url( 'parrot' ) && ! isset( $GLOBALS['fh_scripts']['fhe-kind-parrot-admin'] ), json_encode( $GLOBALS['fh_scripts'] ) );
$fh_ks = Event_Admin::kind_scripts( 'parrot', Registry::kinds()['parrot'], 'https://shop.test/k/parrot/' );
check( 'the kind\'s admin script: handle fhe-kind-<id>-admin, from its folder\'s address, with its deps', array( array( 'fhe-kind-parrot-admin', 'https://shop.test/k/parrot/admin.js', array( 'fhe-test-dep' ) ) ) === $fh_ks, json_encode( $fh_ks ) );
check( '… and the screen\'s own script', isset( $GLOBALS['fh_scripts']['fhe-event-admin'] ) );
$GLOBALS['fh_scripts'] = array();
$_GET                  = array( 'page' => 'fishotel-misc-events', 'tab' => 'games' );
Event_Admin::enqueue( 'fishotel-tools_page_fishotel-misc-events' );
check( 'not on the Games tab', array() === $GLOBALS['fh_scripts'] );
$_GET = array( 'page' => 'something-else' );
Event_Admin::enqueue( 'toplevel_page_something-else' );
check( 'not on another screen', array() === $GLOBALS['fh_scripts'] );

echo "10. The event screen and the list\n";
$r = fh_admin_post( array( 'todo' => 'event_save', 'event' => $fh_eid, 'public_only' => '1', 'public' => '1' ) );
check( 'the public tick', $r['ok'] && true === Contest_Store::event( $fh_eid )['public'], $r['text'] );
$r = fh_admin_post( array( 'todo' => 'event_save', 'event' => $fh_eid, 'title' => 'Winter <b>Fun</b>', 'short' => 'winter-fun', 'theme' => 'fixture', 'first_day' => '2031-01-01', 'last_day' => '2031-01-12', 'closes' => '21:00', 'tagline' => 'Four small contests' ) );
check( 'the event\'s words saved (the tick kept)', $r['ok'] && 'Winter <b>Fun</b>' === Contest_Store::event( $fh_eid )['title'] && true === Contest_Store::event( $fh_eid )['public'], $r['text'] );
$r = fh_admin_post( array( 'todo' => 'event_save', 'event' => $fh_eid, 'title' => 'Winter Fun', 'short' => 'winter-fun', 'theme' => 'fixture', 'first_day' => '2031-01-02', 'last_day' => '2031-01-12', 'closes' => '21:00' ) );
check( 'days that leave a contest outside: refused', ! $r['ok'] && false !== strpos( $r['text'], 'Contest 1' ), $r['text'] );
$r = fh_admin_post( array( 'todo' => 'event_save', 'event' => $fh_eid, 'title' => 'Winter Fun', 'short' => 'winter-new', 'theme' => 'fixture', 'first_day' => '2031-01-01', 'last_day' => '2031-01-12', 'closes' => '21:00' ) );
check( 'the web address word once a result is out: refused', ! $r['ok'] && 'winter-fun' === Contest_Store::event( $fh_eid )['short'], $r['text'] );
$fh_s = fh_screen( array( 'tab' => 'events', 'event' => $fh_eid ) );
$fh_w = fh_words( $fh_s );
check( 'the title escaped once', false !== strpos( $fh_s, 'Winter &lt;b&gt;Fun&lt;/b&gt;' ) && false === strpos( $fh_s, '<b>Fun</b>' ) );
$fh_list = preg_match( '#<ol class="fhe-ev-contests">(.*?)</ol>#s', $fh_s, $fh_m ) ? fh_words( $fh_m[1] ) : '';
check( 'its contests in order, with their state words', '' !== $fh_list && strpos( $fh_list, 'Photo of the week' ) < strpos( $fh_list, 'Contest 2' ) && strpos( $fh_list, 'Contest 2' ) < strpos( $fh_list, 'Contest 3' ) && strpos( $fh_list, 'Contest 3' ) < strpos( $fh_list, 'Weigh-in' ) && false !== strpos( $fh_list, 'Winner: TangTamer' ) && false !== strpos( $fh_list, 'Starts 01-07-31' ), $fh_list );
check( 'Copy the event post: title, tagline, a line per contest with days and link, the closing time in the shop zone', 1 === preg_match( '#<textarea[^>]*id="fhe-copy-event-' . $fh_eid . '"[^>]*>(.*?)</textarea>#s', $fh_s, $fh_m ) && false !== strpos( $fh_m[1], 'Four small contests' ) && false !== strpos( $fh_m[1], '01-01-31 to 01-03-31' ) && false !== strpos( $fh_m[1], 'https://shop.test/giveaways/winter-fun/photo/' ) && false !== strpos( $fh_m[1], 'Closes 9:00 PM CST' ), $fh_m[1] ?? '' );
check( 'the event post text helper says the same', false !== strpos( Event_Admin::event_post( $fh_eid ), 'Closes 9:00 PM CST' ) );
check( 'End the event / Remove offered, Add a contest offered', false !== strpos( $fh_s, 'value="event_end"' ) && false !== strpos( $fh_s, 'value="contest_new"' ) );
$fh_s = fh_screen( array( 'tab' => 'events' ) );
$fh_w = fh_words( $fh_s );
check( 'the list: each event with its days and a way in; New event', false !== strpos( $fh_w, '01-01-31 to 01-12-31' ) && false !== strpos( $fh_s, '&amp;event=' . $fh_eid ) && false !== strpos( $fh_w, 'New event' ) );
check( 'skipped folders named in a notice', false !== strpos( $fh_w, 'kinds/Bad_Folder' ) );
$r = fh_admin_post( array( 'todo' => 'event_end', 'event' => $fh_eid, 'ended' => '1' ) );
check( 'End the event', $r['ok'] && true === Contest_Store::event( $fh_eid )['ended'] );
$fh_s = fh_screen( array( 'tab' => 'events' ) );
check( '… listed under Past events', false !== strpos( fh_words( $fh_s ), 'Past events' ) );
$r = fh_admin_post( array( 'todo' => 'event_remove', 'event' => fh_event_id( 'utc-fun' ) ) );
check( 'an event holding nothing: removed', $r['ok'] && '' === fh_event_id( 'utc-fun' ), $r['text'] );

echo "11. The Draw Check page setting\n";
$r = fh_admin_post( array( 'todo' => 'settings_save', 'check_page' => 'https://shop.test/draw-check/' ) );
check( 'saved', $r['ok'] && 'https://shop.test/draw-check/' === Contest_Store::settings()['check_page'] );
check( '… never autoloaded', 'no' === $wpdb->get_var( "SELECT autoload FROM wp_options WHERE option_name = 'fishotel_events_settings'" ) );
$r = fh_admin_post( array( 'todo' => 'settings_save', 'check_page' => 'not a page' ) );
check( 'not a web address: refused, kept', ! $r['ok'] && 'https://shop.test/draw-check/' === Contest_Store::settings()['check_page'], $r['text'] );
$r = fh_admin_post( array( 'todo' => 'settings_save', 'check_page' => '' ) );
check( 'empty: allowed', $r['ok'] && '' === Contest_Store::settings()['check_page'] );
$r = fh_admin_post( array( 'todo' => 'nonsense' ) );
check( 'an unknown todo: a sentence, nothing done', ! $r['ok'] && '' !== $r['text'] );

echo "12. The Games tab: today's page plus two lines\n";
Contest_Store::change_defs(
	function ( $d ) {
		foreach ( $d['contests'] as $id => $c ) {
			$d['contests'][ $id ]['replaces'] = '';
		}
		return $d;
	}
);
// Same state as the base commit's render (set at the top; no contest replaces a card).
$fh_games = fh_screen( array( 'tab' => 'games' ) );
$fh_hint  = '<p class="description fhe-events-hint">For a drawing anyone can check, add it as a contest on the Events tab.</p>';
check( 'the tab bar: Events first, then Games and drawings', 1 === preg_match( '#<nav class="nav-tab-wrapper fhe-tabs"[^>]*>.*?</nav>#s', $fh_games, $fh_m ) && strpos( $fh_m[0], 'tab=events' ) < strpos( $fh_m[0], 'tab=games' ) && false !== strpos( $fh_m[0], 'Games and drawings' ) && false !== strpos( $fh_m[0], 'nav-tab-active" href="https://shop.test/wp-admin/admin.php?page=fishotel-misc-events&amp;tab=games"' ), $fh_m[0] ?? '' );
check( 'each wheel card has the line about the Events tab', 2 === substr_count( $fh_games, $fh_hint ) );
$fh_base = str_replace( $fh_hint, '', (string) preg_replace( '#<nav class="nav-tab-wrapper fhe-tabs"[^>]*>.*?</nav>#s', '', $fh_games ) );
// One label changed on purpose (the owner's walk): "Web address word", as on the Events tab.
$fh_base = str_replace( 'Web address word (small letters, numbers, dashes)', 'Short name for the address (small letters, numbers, dashes)', $fh_base );
// The page frame changed on purpose (0.46.33): the FisHotel Tools header card and classes in place of a bare <h1>.
check( 'the Games tab in the Tools frame: header card, version badge, header end', 0 === strpos( $fh_games, '<div class="wrap fishotel-misc-wrap fishotel-misc-native fishotel-events fhe-games-tab"><div class="fishotel-misc-header"><h1>Events</h1><span class="version-badge">v' . FISHOTEL_MISC_VERSION . '</span></div><hr class="wp-header-end">' ), substr( $fh_games, 0, 300 ) );
$fh_base = str_replace( \FisHotel\Misc\Sections\Events\Events::page_open( 'fhe-games-tab' ), '<div class="wrap fishotel-events"><h1>Events</h1>', $fh_base );
// One line added on purpose (0.46.36.1): the rounds saved lately, under the game's Status line.
$fh_rounds = '<p class="description fhe-rounds">Rounds saved in the last hour: 0.</p>';
check( 'the game\'s panel has the rounds line (0.46.36.1)', 1 === substr_count( $fh_base, $fh_rounds ) );
$fh_base = str_replace( $fh_rounds, '', $fh_base );
check( 'everything else byte for byte the base commit\'s render (7e9b573)', '8e6eab4ca18f832c999c33926e12649eeaf2bfbf8cd2491ca56db460919bb52c' === hash( 'sha256', $fh_base ), hash( 'sha256', $fh_base ) );
check( 'no tab given: the Events tab', false !== strpos( fh_screen( array() ), 'New event' ) );
add_filter(
	'fishotel_events_game_note',
	function ( $note, $slug ) {
		return 'frenzy' === $slug ? 'Closed by <b>contest 3</b> at 9:00 PM on 01-09-31' : $note;
	},
	10,
	2
);
$fh_games = fh_screen( array( 'tab' => 'games' ) );
check( 'the game note under the game\'s title, escaped', false !== strpos( $fh_games, '<h2>Holiday Feeding Frenzy</h2><p class="description fhe-game-note">Closed by &lt;b&gt;contest 3&lt;/b&gt; at 9:00 PM on 01-09-31</p>' ) );
fh_admin_post( array_merge( $fh_ok, array( 'contest' => $fh_c2, 'n' => '2', 'short' => 'contest-2', 'from' => '2031-01-04', 'to' => '2031-01-06', 'closes_at' => '2031-01-06T21:00', 'announce_on' => '2031-01-07', 'kind' => 'parrot', 'style' => 'plain', 'replaces' => 'finale' ) ) );
$fh_games = fh_screen( array( 'tab' => 'games' ) );
check( 'a wheel a contest replaces: warned before any Spin', 1 === preg_match( '#<div id="fhe-finale"|id="fhe-finale"#', $fh_games ) && false !== strpos( fh_words( $fh_games ), 'takes the place of this card on the Giveaways page' ) );
$GLOBALS['fh_caps'] = array();
check( 'without the capability: nothing shown', '' === fh_screen( array( 'tab' => 'events' ) ) );

echo "13. The screen's script (node, with the DOM stub)\n";
$fh_node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );
if ( '' === $fh_node ) {
	echo "  SKIPPED (no node here)\n";
} else {
	$fh_js = $fh_tmp . 'event-admin-probe.js';
	file_put_contents(
		$fh_js,
		'var dom = require( ' . json_encode( __DIR__ . '/dom-stub.js' ) . ' ).makeDom( {} );
var w = dom.window, d = w.document, out = {}, asked = [], copied = [], answer = false;
function el( tag, attrs ) { var e = d.createElement( tag ); for ( var k in attrs ) { e.setAttribute( k, attrs[ k ] ); } d.body.appendChild( e ); return e; }
var box = el( "div", { "class": "fhe-hidden-until", id: "x1", "data-fhe-open": "0" } ); box.appendChild( d.createElement( "textarea" ) );
var btn = el( "button", { "class": "fhe-reveal", "aria-controls": "x1" } ); btn.hidden = true;
var box2 = el( "div", { "class": "fhe-hidden-until", id: "x2", "data-fhe-open": "1" } );
var btn2 = el( "button", { "class": "fhe-reveal", "aria-controls": "x2" } ); btn2.hidden = true;
var form = el( "form", { "data-fhe-confirm": "Record it? <Sure>" } );
var plain = el( "form", {} );
var ta = el( "textarea", { id: "c1" } ); ta.value = "Winter Fun\nhttps://shop.test/giveaways/winter-fun/";
var cb = el( "button", { "data-fhe-copy": "c1" } ); cb.hidden = true; cb.textContent = "Copy";
w.confirm = function ( m ) { asked.push( m ); return answer; };
w.navigator.clipboard = { writeText: function ( t ) { copied.push( t ); return Promise.resolve(); } };
dom.load( ' . json_encode( FISHOTEL_MISC_PATH . 'includes/sections/events/core/js/event-admin.js' ) . ' );
out.closed = ! btn.hidden && box.hidden && "false" === btn.getAttribute( "aria-expanded" );
out.keptOpen = ! btn2.hidden && ! box2.hidden && "true" === btn2.getAttribute( "aria-expanded" );
btn.click();
out.opens = ! box.hidden && "true" === btn.getAttribute( "aria-expanded" );
btn.click();
out.closesAgain = box.hidden;
var e1 = new w.Event( "submit", { bubbles: true, cancelable: true } ); form.dispatchEvent( e1 );
out.cancel = e1.defaultPrevented && "Record it? <Sure>" === asked[0];
answer = true; var e2 = new w.Event( "submit", { bubbles: true, cancelable: true } ); form.dispatchEvent( e2 );
out.ok = ! e2.defaultPrevented && 2 === asked.length;
var e3 = new w.Event( "submit", { bubbles: true, cancelable: true } ); plain.dispatchEvent( e3 );
out.noAsk = ! e3.defaultPrevented && 2 === asked.length;
out.copyShown = ! cb.hidden;
cb.click();
Promise.resolve().then( function () { return dom.run( 10 ); } ).then( function () {
	out.copied = 1 === copied.length && copied[0] === ta.value && "Copied" === cb.textContent;
	return dom.run( 2500 );
} ).then( function () {
	out.labelBack = "Copy" === cb.textContent;
	out.noHtml = 0 === dom.innerHTMLWrites.length;
	console.log( JSON.stringify( out ) );
} );
'
	);
	$fh_out = json_decode( (string) shell_exec( escapeshellarg( $fh_node ) . ' ' . escapeshellarg( $fh_js ) . ' 2>&1' ), true );
	@unlink( $fh_js );
	$fh_out = is_array( $fh_out ) ? $fh_out : array();
	check( 'a "hidden until" box starts closed behind its link (the link shown)', ! empty( $fh_out['closed'] ), json_encode( $fh_out ) );
	check( '… one with a value of its own starts open', ! empty( $fh_out['keptOpen'] ) );
	check( '… the link opens and closes it', ! empty( $fh_out['opens'] ) && ! empty( $fh_out['closesAgain'] ) );
	check( 'a confirm sentence: No sends nothing', ! empty( $fh_out['cancel'] ) );
	check( '… Yes sends it', ! empty( $fh_out['ok'] ) );
	check( 'a form without one is never asked about', ! empty( $fh_out['noAsk'] ) );
	check( 'Copy: shown, copies the box, says so, then its label comes back', ! empty( $fh_out['copyShown'] ) && ! empty( $fh_out['copied'] ) && ! empty( $fh_out['labelBack'] ) );
	check( 'nothing written as HTML', ! empty( $fh_out['noHtml'] ) );
}

fh_finish();
