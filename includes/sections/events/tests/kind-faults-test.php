<?php
/**
 * A kind whose facts(), label_for(), public_proof(), is_locked(),
 * entries_help() or read_entries() throws does not break anything else:
 *   - the event page, its contest page, the OTHER contest pages of the
 *     event and the REST view still answer, with the stand-in core gives
 *     (no facts, no label, the proof's method only)
 *   - the owner's contest screen still draws, and names the folder and
 *     the method above the screen
 *   - is_locked(): the contest's settings are held ("could not be
 *     checked"), so a Save that would change them is refused
 *   - entries_help() / read_entries(): the entries box says so in one line
 *
 * Run from the plugin root:  php includes/sections/events/tests/kind-faults-test.php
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
use FisHotel\Misc\Sections\Events\Api;
use FisHotel\Misc\Sections\Events\Pages;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Registry;

// A kind of this test's own: the fixture kind, throwing in the method named in $GLOBALS['fhe_shaky'].
$fh_tmp = sys_get_temp_dir() . '/fhe-faults-test-' . getmypid() . '/';
@mkdir( $fh_tmp . 'kinds/shaky', 0777, true );
file_put_contents(
	$fh_tmp . 'kinds/shaky/kind.php',
	<<<'PHP'
<?php
namespace FisHotel\Misc\Sections\Events\Kinds\Shaky;
use FisHotel\Misc\Sections\Events\Core;
defined( 'ABSPATH' ) || exit;
class Kind extends \FisHotel\Misc\Sections\Events\Kinds\Fixture\Kind {
	private function boom( $m ) {
		if ( ( $GLOBALS['fhe_shaky'] ?? '' ) === $m ) {
			throw new \RuntimeException( 'shaky ' . $m );
		}
	}
	public function id() { return 'shaky'; }
	public function label() { return 'Shaky'; }
	public function act( $do, array $c, array $state, array $input, Core\Ctx $ctx ) {
		$r = parent::act( $do, $c, $state, $input, $ctx );
		if ( isset( $r['record'] ) && is_array( $r['record'] ) ) {
			$r['record']['kind'] = 'shaky';
		}
		return $r;
	}
	public function facts( array $c, array $state, $phase ) { $this->boom( 'facts' ); return parent::facts( $c, $state, $phase ); }
	public function label_for( array $record ) { $this->boom( 'label_for' ); return parent::label_for( $record ); }
	public function public_proof( array $proof ) { $this->boom( 'public_proof' ); return parent::public_proof( $proof ); }
	public function is_locked( array $state ) { $this->boom( 'is_locked' ); return parent::is_locked( $state ); }
	public function entries_help() { $this->boom( 'entries_help' ); return parent::entries_help(); }
	public function read_entries( $text, array $settings ) { $this->boom( 'read_entries' ); return parent::read_entries( $text, $settings ); }
}
return new Kind();
PHP
);
fh_core_fixtures(); // The fixture kind first: shaky is built on it.
add_filter(
	'fishotel_events_module_dirs',
	function ( $d ) use ( $fh_tmp ) {
		$d[] = $fh_tmp;
		return $d;
	},
	20
);
Registry::reset();
fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );
Clock::freeze( new DateTimeImmutable( '2031-01-06 12:00', new DateTimeZone( 'America/Chicago' ) ) );

$c1 = fh_add_contest( array( 'title' => 'Shaky one', 'short' => 'shaky', 'kind' => 'shaky', 'from' => '2031-01-01', 'to' => '2031-01-03', 'closes_at' => '2031-01-03 21:00', 'announce_on' => '2031-01-04' ), array( 'theme' => 'fishotel' ) );
$c2 = fh_add_contest( array( 'title' => 'Other one', 'short' => 'other', 'from' => '2031-01-01', 'to' => '2031-01-03', 'closes_at' => '2031-01-03 21:00', 'announce_on' => '2031-01-04' ) );
$c3 = fh_add_contest( array( 'title' => 'Shaky later', 'short' => 'later', 'kind' => 'shaky', 'from' => '2031-01-04', 'to' => '2031-01-05', 'closes_at' => '2031-01-05 21:00', 'announce_on' => '2031-01-06' ) );
$fh_ctx = new Ctx( Clock::now(), 'Shop Owner', 'random_int' );
foreach ( array( $c1, $c2 ) as $fh_c ) {
	Contest_Store::run_act( $fh_c, 'save_entries', array( 'entries' => "Ann\nBob" ), $fh_ctx );
	Contest_Store::run_act( $fh_c, 'record', array(), $fh_ctx );
}
Contest_Store::run_act( $c3, 'save_entries', array( 'entries' => "Cy\nDee" ), $fh_ctx );
check( 'set up: the shaky kind is found, two contests decided', isset( Registry::kinds()['shaky'] ) && 'decided' === Contest_Store::state( $c1, Clock::now() )['phase'] && 'decided' === Contest_Store::state( $c2, Clock::now() )['phase'], json_encode( Registry::skipped() ) );

/** Run $fn; 'ok' or the error it stopped with. */
function fh_runs( callable $fn ) {
	try {
		$r = $fn();
		return false === $r ? 'no answer' : 'ok';
	} catch ( \Throwable $t ) {
		return 'stopped: ' . $t->getMessage();
	}
}
/** The owner's contest screen. */
function fh_owner( $eid, $cid ) {
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	$_GET               = array( 'page' => 'fishotel-misc-events', 'tab' => 'events', 'event' => $eid, 'contest' => $cid );
	ob_start();
	try {
		Admin::render_page();
	} catch ( \Throwable $t ) {
		ob_end_clean();
		return 'stopped: ' . $t->getMessage();
	}
	return (string) ob_get_clean();
}
$fh_eid = Contest_Store::contest( $c1 )['event'];

foreach ( array( 'facts', 'label_for', 'public_proof' ) as $fh_m ) {
	echo "$fh_m() throws\n";
	$GLOBALS['fhe_shaky'] = $fh_m;
	$GLOBALS['fh_caps']   = array();
	$GLOBALS['fh_transients'] = array();
	check( 'the event page answers', 'ok' === fh_runs( function () { return is_array( Pages::page_for( 'winter-fun', '' ) ); } ) );
	check( 'the shaky contest\'s page answers, with its winner', 'ok' === fh_runs( function () { $p = Pages::page_for( 'winter-fun', 'shaky' ); return is_array( $p ) && false !== strpos( $p['html'], 'Ann' ); } ) );
	check( 'the other contest\'s page answers', 'ok' === fh_runs( function () { return is_array( Pages::page_for( 'winter-fun', 'other' ) ); } ) );
	$fh_r = null;
	check( 'the REST view answers 200', 'ok' === fh_runs( function () use ( $c1, &$fh_r ) { $fh_r = Api::contest_view( new WP_REST_Request( array( 'id' => $c1 ) ) ); return true; } ) && 200 === fh_status( $fh_r ) );
	$fh_v = $fh_r instanceof WP_REST_Response ? $fh_r->get_data() : array();
	if ( 'facts' === $fh_m ) {
		check( '… with no facts', array() === ( $fh_v['facts'] ?? null ) );
	} elseif ( 'label_for' === $fh_m ) {
		check( '… with no label', '' === ( $fh_v['result']['label'] ?? null ) );
	} else {
		check( '… with the proof\'s method only', array( 'method' => 'fixture' ) === ( $fh_v['result']['proof'] ?? null ), json_encode( $fh_v['result']['proof'] ?? null ) );
	}
	$fh_h = fh_owner( $fh_eid, $c1 );
	check( 'the owner\'s contest screen draws and names the folder and the method', 0 !== strpos( $fh_h, 'stopped' ) && false !== strpos( $fh_h, 'fhe-faults' ) && false !== strpos( $fh_h, 'kinds/shaky — in ' . $fh_m . '()' ), substr( $fh_h, 0, 200 ) );
}

echo "is_locked() throws\n";
$GLOBALS['fhe_shaky'] = 'is_locked';
$fh_h                 = fh_owner( $fh_eid, $c3 );
check( 'the owner\'s screen draws and names it', 0 !== strpos( $fh_h, 'stopped' ) && false !== strpos( $fh_h, 'kinds/shaky — in is_locked()' ), substr( $fh_h, 0, 200 ) );
check( '… and says the settings could not be checked', false !== strpos( $fh_h, 'could not be checked' ) );
check( 'Contest_Store::locked() holds the settings with a sentence', false !== strpos( Contest_Store::locked( Contest_Store::state( $c3, Clock::now() ), Registry::kinds()['shaky'] ), 'could not be checked' ) );
$_POST    = array( 'action' => 'fishotel_events_contest', 'todo' => 'contest_save', 'event' => $fh_eid, 'contest' => $c3, 'k' => array( 'how' => 'Changed' ) );
$_REQUEST = $_POST + array( '_wpnonce' => 'nonce-fishotel_events_contest' );
$fh_stop  = fh_runs( function () { \FisHotel\Misc\Sections\Events\Core\Event_Admin::handle(); } );
check( 'a Save that would change the settings does not stop the request with an error', 0 !== strpos( $fh_stop, 'stopped: shaky' ), $fh_stop );
check( '… and the settings did not change', 'Picked by the fixture' === Contest_Store::contest( $c3 )['settings']['how'], json_encode( Contest_Store::contest( $c3 )['settings'] ) );

foreach ( array( 'entries_help', 'read_entries' ) as $fh_m ) {
	echo "$fh_m() throws\n";
	$GLOBALS['fhe_shaky'] = $fh_m;
	$fh_h                 = fh_owner( $fh_eid, $c3 );
	check( 'the owner\'s screen draws and names it', 0 !== strpos( $fh_h, 'stopped' ) && false !== strpos( $fh_h, 'kinds/shaky — in ' . $fh_m . '()' ), substr( $fh_h, 0, 200 ) );
	check( '… the entries box is still there', false !== strpos( $fh_h, 'fhe-entries-box' ) );
}
check( 'read_entries(): the box says the list could not be read back', false !== strpos( $fh_h, 'could not be read back' ) );

foreach ( array( 'kinds/shaky/kind.php', 'kinds/shaky', 'kinds' ) as $fh_rm ) {
	is_dir( $fh_tmp . $fh_rm ) ? rmdir( $fh_tmp . $fh_rm ) : unlink( $fh_tmp . $fh_rm );
}
rmdir( $fh_tmp );
fh_finish();
