<?php
/**
 * The 1.9 fence over "qt_start:" notes typed by hand before 0.46.36 is a
 * decision taken ONCE per site, ever. The first 1.9 step writes its
 * answer, also when it is 0 (no such note), and a later run of the step
 * never changes it. A later run happens when a site is swapped back to
 * 0.46.35 (which stores 1.8 again) and then forward: the step must not
 * then fence off the real QT starts written in between. The readers take
 * 0 ("0" once read back from the database) as no fence.
 *
 * Runs the step against a small stand-in $wpdb that answers its two
 * queries from an in-memory list of notes and groups.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/qt-start-fence-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;

/** Just the two queries of the fence step, answered from $notes and $starts. */
class Fh_Fence_Wpdb {
	public $prefix     = 'wp_';
	public $last_error = '';
	public $notes      = array(); // id => note text (type note).
	public $starts     = array(); // stay id => qt_start_date or null.
	public $fail       = false;
	public $queries    = 0;

	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}

	public function prepare( $sql, ...$args ) {
		return str_replace( '%s', "'" . (string) $args[0] . "'", $sql );
	}

	public function get_var( $sql ) {
		$this->queries++;
		if ( $this->fail ) {
			$this->last_error = 'Table is gone';
			return null;
		}
		if ( false !== strpos( $sql, 'qt_start_date IS NOT NULL' ) ) {
			return (string) count( array_filter( $this->starts ) );
		}
		if ( false !== strpos( $sql, 'MAX(id)' ) ) {
			$max = null;
			foreach ( $this->notes as $id => $note ) {
				if ( 0 === strpos( $note, Replay::NOTE_QT_START ) ) {
					$max = max( (int) $max, (int) $id );
				}
			}
			return null === $max ? null : (string) $max;
		}
		return null;
	}
}

/**
 * One run of the 1.9 step's fence part, as install() runs it with the
 * version stored before it. (On code from before this fix: the old path.)
 */
function fence_step( $installed ) {
	if ( method_exists( Store::class, 'settle_qt_start_fence' ) ) {
		Store::settle_qt_start_fence( $installed );
		return;
	}
	if ( Store::needs_qt_start_fence( $installed ) ) {
		$m = new ReflectionMethod( Store::class, 'write_qt_start_fence' );
		$m->setAccessible( true );
		$m->invoke( null );
	}
}

/** The fence as a reader on a later page load sees it (options come back as strings). */
function fence_value() {
	return get_option( Store::QT_START_FENCE_OPTION, null );
}

function fence_reset() {
	delete_option( Store::QT_START_FENCE_OPTION );
	$GLOBALS['wpdb'] = new Fh_Fence_Wpdb();
	return $GLOBALS['wpdb'];
}

/** A group that arrived 12-10 with a QT start note (id) for 12-13: what day it is on 12-15. */
function fence_day( $note_id ) {
	$events = array(
		array( 'id' => 1, 'type' => 'arrival', 'qty' => 2, 'to_tank_id' => 5, 'note' => '', 'event_at' => '2026-12-10 18:00:00' ),
		array( 'id' => $note_id, 'type' => 'note', 'qty' => null, 'note' => 'qt_start:2026-12-13', 'event_at' => '2026-12-13 18:00:00' ),
		array( 'id' => $note_id + 1, 'type' => 'note', 'qty' => null, 'note' => 'Looks well', 'event_at' => '2026-12-14 18:00:00' ),
	);
	$opts   = array( 'qt_start_fence' => (int) get_option( Store::QT_START_FENCE_OPTION, 0 ) );
	return Replay::state( array( 'checkin_date' => '2026-12-10' ), $events, '2026-12-15', $opts );
}

echo "1. A site on 0.46.35 with no hand-typed note, swapped back and forward\n";
$db = fence_reset();
fence_step( '1.8' );
check( 'the first 1.9 step records its answer, 0, so the option exists', null !== fence_value() && 0 === (int) fence_value(), var_export( fence_value(), true ) );
// 0.46.36 writes real QT starts.
$db->notes  = array( 40 => 'qt_start:2026-12-13', 41 => 'qt_start:2026-12-13', 42 => 'Looks well' );
$db->starts = array( 7 => '2026-12-13', 8 => '2026-12-13', 9 => null );
update_option( Store::QT_START_FENCE_OPTION, (string) get_option( Store::QT_START_FENCE_OPTION ) ); // Read back from the database: a string.
// Swapped back to 0.46.35 (stores 1.8), then forward: the step runs again.
fence_step( '1.8' );
check( 'the second run changes nothing: still 0', '0' === (string) fence_value(), var_export( fence_value(), true ) );
$s = fence_day( 41 );
check( 'the real QT start still counts: day 3 from 12-13, not day 6 from Received', '2026-12-13' === $s['qt_start_override'] && 3 === $s['day'], json_encode( array( $s['qt_start_override'], $s['day'] ) ) );
fence_step( '1.2' );
fence_step( '1.9' );
fence_step( false );
check( 'no later run of the step, whatever version it saw, changes the answer', '0' === (string) fence_value() );

echo "2. A note typed by hand before the first 0.46.36 install still reads as a plain note\n";
$db        = fence_reset();
$db->notes = array( 7 => 'qt_start:2026-12-01 (typed by hand)', 8 => 'Fed well' );
fence_step( '1.8' );
check( 'the first step fences it: 7', 7 === (int) fence_value() );
$s = fence_day( 7 );
check( 'that note is a plain note: the group counts from Received (day 6)', null === $s['qt_start_override'] && 6 === $s['day'], json_encode( array( $s['qt_start_override'], $s['day'] ) ) );
$db->notes[20] = 'qt_start:2026-12-13';
$db->starts    = array( 3 => '2026-12-13' );
fence_step( '1.8' );
check( 'swapped back and forward: the fence stays 7, never moves to the real note 20', 7 === (int) fence_value() );
$s = fence_day( 20 );
check( 'the real note 20 still counts', '2026-12-13' === $s['qt_start_override'] && 3 === $s['day'] );

echo "3. A new site, and a site already at 1.9\n";
$db        = fence_reset();
$db->notes = array( 5 => 'qt_start:2026-12-13' );
fence_step( false );
check( 'a new site records 0 (it has no hand-typed notes)', '0' === (string) (int) fence_value() && null !== fence_value() );
fence_step( '1.8' );
check( 'swapped back and forward: still 0, the real note is not fenced', 0 === (int) fence_value() );
$db = fence_reset();
fence_step( '1.9' );
check( 'a forced run on a 1.9 site with no answer yet records 0 and asks nothing', null !== fence_value() && 0 === (int) fence_value() && 0 === $db->queries );

echo "4. A site that ran the earlier 0.46.36 build (no option written) and was swapped back\n";
$db         = fence_reset();
$db->notes  = array( 30 => 'qt_start:2026-12-13' );
$db->starts = array( 4 => '2026-12-13' );
fence_step( '1.8' );
check( 'its groups already carry a QT start of their own: 0, nothing fenced', null !== fence_value() && 0 === (int) fence_value() );
check( 'the step is pure in its decision', method_exists( Store::class, 'qt_start_fence_step' ) && 'keep' === Store::qt_start_fence_step( '1.8', true, 0 ) && 'none' === Store::qt_start_fence_step( '1.8', false, 2 ) && 'look' === Store::qt_start_fence_step( '1.8', false, 0 ) && 'none' === Store::qt_start_fence_step( false, false, 0 ) && 'none' === Store::qt_start_fence_step( '1.9', false, 0 ) );

echo "5. The option exists, the groups have no qt_start_date at all\n";
$db = fence_reset();
update_option( Store::QT_START_FENCE_OPTION, '0' );
fence_step( '1.8' );
check( 'kept as it is, nothing asked', '0' === fence_value() && 0 === $db->queries );
$s = fence_day( 50 );
check( 'a QT start written later still counts', '2026-12-13' === $s['qt_start_override'] && 3 === $s['day'] );

echo "6. A query that fails writes nothing\n";
$db       = fence_reset();
$db->fail = true;
$said     = method_exists( Store::class, 'settle_qt_start_fence' ) ? Store::settle_qt_start_fence( '1.8' ) : null;
check( 'no answer on a guess: the option is still missing, the next run decides', null === fence_value() );
check( '…and the step says it failed (false), so the version is not written and the next page load runs it again', false === $said, var_export( $said, true ) );
$src = (string) file_get_contents( dirname( __DIR__ ) . '/class-store.php' );
check( 'install() writes the database version only when the fence is decided', 1 === preg_match( '/&& self::settle_qt_start_fence\( \$installed \) \) \{\s*update_option\( self::DB_VERSION_OPTION, self::DB_VERSION, true \);/', $src ) );
$db->fail       = false;
$db->last_error = '';
check( 'the next run, its query working: decided (true), and 0 written', true === Store::settle_qt_start_fence( '1.8' ) && '0' === (string) (int) fence_value() && null !== fence_value() );
check( 'a run with the fence already decided: true, nothing asked', true === Store::settle_qt_start_fence( '1.8' ) );

echo "7. Every reader takes 0 as no fence\n";
update_option( Store::QT_START_FENCE_OPTION, '0' );
$opts = Settings::replay_opts( Settings::get() );
check( 'Settings::replay_opts(): 0', 0 === $opts['qt_start_fence'] );
check( 'Admin::is_qt_start_note(): a note with any id is a QT start', class_exists( Admin::class ) && Admin::is_qt_start_note( array( 'id' => 3, 'type' => 'note', 'note' => 'qt_start:2026-12-13' ) ) );
update_option( Store::QT_START_FENCE_OPTION, '7' );
check( '…and with a fence of 7, note 7 is plain and note 8 is read', ! Admin::is_qt_start_note( array( 'id' => 7, 'type' => 'note', 'note' => 'qt_start:2026-12-13' ) ) && Admin::is_qt_start_note( array( 'id' => 8, 'type' => 'note', 'note' => 'qt_start:2026-12-13' ) ) );
check( 'Replay::state(): a fence of 0 reads every note', '2026-12-13' === Replay::state( array( 'checkin_date' => '2026-12-10' ), array( array( 'id' => 1, 'type' => 'note', 'note' => 'qt_start:2026-12-13', 'event_at' => '2026-12-13 18:00:00' ) ), '2026-12-15', array( 'qt_start_fence' => 0 ) )['qt_start_override'] );
delete_option( Store::QT_START_FENCE_OPTION );
unset( $GLOBALS['wpdb'] );

fh_finish();
