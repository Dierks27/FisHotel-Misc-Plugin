<?php
/**
 * Missed steps (0.46.39), the reads: the two store readers the runs and
 * the missed steps are worked out from (Store::logs_since(),
 * Store::clock_events() — one query each, their fake twins the same
 * rows) and where a group stood day by day (Missed::timeline()).
 *
 * Fake layout: Spa 500 (id 5; tanks 511 #18, 512 #19, 521 #14), Spa 600
 * (id 6; tanks 611 #22, 621 #21), the Temporary building 900 (own
 * water; slots 901 #23 …). The site is in America/Chicago, so a site
 * day's noon is 18:00 UTC (winter).
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-timeline-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

$settings = Settings::get();

/* ------------------------------------------------------------------ */
echo "1. The real Store's two readers: one query each, on their keys\n";

$GLOBALS['wpdb'] = new class() {
	public $prefix  = 'wp_';
	public $users   = 'wp_users';
	public $queries = array();
	public $rows    = array();
	public function prepare( $query, ...$args ) {
		$args = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
		return vsprintf( str_replace( array( '%d', '%f', '%s' ), array( '%s', '%s', "'%s'" ), $query ), $args );
	}
	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}
	public function get_var( $query ) {
		return 1 === preg_match( "/^SHOW TABLES LIKE '(\S+)'$/", (string) $query, $m ) ? $m[1] : 0;
	}
	public function get_results( $query, $output = null ) {
		$this->queries[] = (string) $query;
		return $this->rows;
	}
};
defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
$flag = new ReflectionProperty( Store::class, 'tables_exist' );
$flag->setAccessible( true );
$flag->setValue( null, null );
$db   = $GLOBALS['wpdb'];
$real = new Store();
check( 'the tables are there (the double answers SHOW TABLES)', Store::tables_exist() );

$db->queries = array();
$real->logs_since( '2026-12-01' );
// 12-01-26 00:00 in America/Chicago (UTC−6) is 06:00 UTC.
check( 'logs_since(): ONE query, from the start of that site day, the feeding left out, oldest first', 1 === count( $db->queries ) && false !== strpos( $db->queries[0], "FROM wp_fh_tank_logs WHERE logged_at >= '2026-12-01 06:00:00' AND kind <> 'feed' ORDER BY logged_at ASC, id ASC" ) && false !== strpos( $db->queries[0], 'SELECT id, tank_id, building_id, setup_id, kind, value, note, logged_at, created_at' ), json_encode( $db->queries ) );
$db->queries = array();
check( '…not a date: no query', array() === $real->logs_since( 'yesterday' ) && array() === $db->queries );

$db->rows = array(
	array( 'id' => '7', 'stay_id' => '3', 'type' => 'move', 'qty' => null, 'from_tank_id' => '18', 'to_tank_id' => '22', 'from_setup_id' => null, 'to_setup_id' => null, 'note' => '', 'event_at' => '2026-12-05 18:00:00', 'created_at' => '2026-12-05 18:01:00' ),
);
$rows = $real->clock_events( array( 3, '3', 4, 0, -2 ) );
check( 'clock_events(): ONE query on the stay ids (integers, each once), no joins, oldest first', 1 === count( $db->queries ) && false !== strpos( $db->queries[0], 'FROM wp_fh_stay_events WHERE stay_id IN (3,4) ORDER BY event_at ASC, id ASC' ) && false === strpos( $db->queries[0], 'JOIN' ), json_encode( $db->queries ) );
check( '…the rows typed: ids as integers, an empty setup as null, created_at kept', array( 'id' => 7, 'stay_id' => 3, 'type' => 'move', 'qty' => null, 'from_tank_id' => 18, 'to_tank_id' => 22, 'from_setup_id' => null, 'to_setup_id' => null, 'note' => '', 'event_at' => '2026-12-05 18:00:00', 'created_at' => '2026-12-05 18:01:00' ) === $rows[0], json_encode( $rows ) );
$db->queries = array();
check( '…no groups: no query', array() === $real->clock_events( array() ) && array() === $db->queries );
$GLOBALS['wpdb'] = null;
$flag->setValue( null, null );

/* ------------------------------------------------------------------ */
echo "2. The fake twins give the same rows\n";

$store        = new Fake_Store();
$store->clock = '2026-12-10 15:00:00';
$b500         = $store->building( 5 );
$store->log_building( (int) $b500['id'], array( 'kind' => 'dose', 'value' => 5.1, 'note' => 'Metronidazole 5.1 g', 'logged_at' => Store::site_noon_utc( '2026-11-30' ) ) );
$store->log_building( (int) $b500['id'], array( 'kind' => 'dose', 'value' => 5.1, 'note' => 'Metronidazole 5.1 g', 'logged_at' => Store::site_noon_utc( '2026-12-02' ) ) );
$store->log_building( (int) $b500['id'], array( 'kind' => 'feed', 'note' => 'feed', 'logged_at' => Store::site_noon_utc( '2026-12-02' ) ) );
$store->log_tank( (int) $store->tank_by_number( 511 )['id'], array( 'kind' => 'copper', 'value' => 2.31, 'logged_at' => Store::site_noon_utc( '2026-12-01' ), 'created_at' => '2026-12-04 15:00:00' ) );
$since = $store->logs_since( '2026-12-01' );
check( 'from 12-01: the reading and the 12-02 dose, oldest first; the feeding and 11-30 left out', array( 'copper', 'dose' ) === array_column( $since, 'kind' ) && array( '2026-12-01 18:00:00', '2026-12-02 18:00:00' ) === array_column( $since, 'logged_at' ), json_encode( $since ) );
check( '…each row with the columns of the real query, created_at as written (a late entry keeps its typing day)', array( 'id', 'tank_id', 'building_id', 'setup_id', 'kind', 'value', 'note', 'logged_at', 'created_at' ) === array_keys( $since[0] ) && '2026-12-04 15:00:00' === $since[0]['created_at'] && '2026-12-10 15:00:00' === $since[1]['created_at'] );
check( '…and the fake counts its calls (the request reads it once)', 1 === $store->reads['logs_since'] );

/* ------------------------------------------------------------------ */
echo "3. Where a group stood, day by day\n";

$tanks = $store->tanks();
$id    = static function ( $number ) use ( $store ) {
	return (int) $store->tank_by_number( $number )['id'];
};
$ev    = static function ( $eid, $type, $date, array $more = array() ) {
	return array_merge(
		array(
			'id'           => $eid,
			'stay_id'      => 3,
			'type'         => $type,
			'qty'          => null,
			'from_tank_id' => null,
			'to_tank_id'   => null,
			'note'         => '',
			'event_at'     => Store::site_noon_utc( $date ),
			'created_at'   => Store::site_noon_utc( $date ),
		),
		$more
	);
};
$stay = array(
	'id'           => 3,
	'checkin_date' => '2026-12-01',
	'tank_id'      => $id( 511 ),
);
$arrive = $ev( 1, 'arrival', '2026-12-01', array( 'qty' => 6, 'to_tank_id' => $id( 511 ) ) );
$line   = Missed::timeline( $stay, array( $arrive ), $tanks );
check_same( 'checked in to 511 on 12-01: Spa 500\'s water from 12-01', array( array( '2026-12-01', 'b5' ) ), $line );

// 511 → 512 on 12-03 (same building: same water), → 611 on 12-05 (Spa 600).
$events = array(
	$arrive,
	$ev( 2, 'move', '2026-12-03', array( 'from_tank_id' => $id( 511 ), 'to_tank_id' => $id( 512 ) ) ),
	$ev( 4, 'move', '2026-12-05', array( 'from_tank_id' => $id( 512 ), 'to_tank_id' => $id( 611 ) ) ),
);
$line = Missed::timeline( $stay, $events, $tanks );
check_same( 'moved inside Spa 500 on 12-03 (no new water), to Spa 600 on 12-05', array( array( '2026-12-01', 'b5' ), array( '2026-12-05', 'b6' ) ), $line );
check( 'at the end of 12-04: Spa 500; at the end of 12-05: Spa 600; before 12-01: nowhere', 'b5' === Missed::water_on( $line, '2026-12-04' ) && 'b6' === Missed::water_on( $line, '2026-12-05' ) && '' === Missed::water_on( $line, '2026-11-30' ) );
check( 'on 12-05 it stood in both; on 12-06 in Spa 600 only; on 12-01 in Spa 500', array( 'b5', 'b6' ) === Missed::waters_on( $line, '2026-12-05' ) && array( 'b6' ) === Missed::waters_on( $line, '2026-12-06' ) && array( 'b5' ) === Missed::waters_on( $line, '2026-12-01' ) );
check( 'the events in any order give the same timeline', $line === Missed::timeline( $stay, array_reverse( $events ), $tanks ) );

// The move to 611 undone on 12-06: it never stood there.
$undone = array_merge( $events, array( $ev( 5, 'move', '2026-12-06', array( 'from_tank_id' => $id( 611 ), 'to_tank_id' => $id( 512 ), 'note' => Replay::NOTE_UNDO . '4' ) ) ) );
check_same( 'a move that was undone, and its undo, are left out', array( array( '2026-12-01', 'b5' ) ), Missed::timeline( $stay, $undone, $tanks ) );

// A split: 2 of 6 go on to 611 in a sister group — this group stays in 512.
$split = array( $arrive, $ev( 6, 'move', '2026-12-04', array( 'qty' => 2, 'from_tank_id' => $id( 511 ), 'to_tank_id' => $id( 611 ) ) ) );
check_same( 'a split (2 of 6 go on): this group stays where it was', array( array( '2026-12-01', 'b5' ) ), Missed::timeline( $stay, $split, $tanks ) );
// Every fish moved with a qty (6 of 6): the group moved.
$all = array( $arrive, $ev( 7, 'move', '2026-12-04', array( 'qty' => 6, 'from_tank_id' => $id( 511 ), 'to_tank_id' => $id( 611 ) ) ) );
check_same( 'all of it moved (6 of 6): the group moved', array( array( '2026-12-01', 'b5' ), array( '2026-12-04', 'b6' ) ), Missed::timeline( $stay, $all, $tanks ) );
// Events of another group in the list are not this group's.
check_same( 'another group\'s event in the list is not this group\'s', array( array( '2026-12-01', 'b5' ) ), Missed::timeline( $stay, array( $arrive, array_merge( $ev( 8, 'move', '2026-12-04', array( 'from_tank_id' => $id( 511 ), 'to_tank_id' => $id( 611 ) ) ), array( 'stay_id' => 99 ) ) ), $tanks ) );
// No event names a tank (an old import): where it is now, since its Received day.
check_same( 'no event says where it went in: its tank now, since Received', array( array( '2026-12-01', 'b5' ) ), Missed::timeline( $stay, array(), $tanks ) );

// A slot: its setup is its water; a new setup in the same slot is new water.
$slot  = array(
	'id'           => 3,
	'checkin_date' => '2026-12-01',
	'tank_id'      => $id( 901 ),
);
$into  = array(
	$ev( 1, 'arrival', '2026-12-01', array( 'qty' => 2, 'to_tank_id' => $id( 901 ), 'to_setup_id' => 41 ) ),
);
check_same( 'into slot 901 while setup #41 stood there: that setup\'s water', array( array( '2026-12-01', 's41' ) ), Missed::timeline( $slot, $into, $tanks ) );
$again = array_merge( $into, array( $ev( 2, 'move', '2026-12-03', array( 'from_tank_id' => $id( 901 ), 'to_tank_id' => $id( 511 ), 'from_setup_id' => 41 ) ), $ev( 3, 'move', '2026-12-08', array( 'from_tank_id' => $id( 511 ), 'to_tank_id' => $id( 901 ), 'to_setup_id' => 47 ) ) ) );
check_same( 'out to Spa 500 and back into 901 under setup #47: three waters', array( array( '2026-12-01', 's41' ), array( '2026-12-03', 'b5' ), array( '2026-12-08', 's47' ) ), Missed::timeline( $slot, $again, $tanks ) );

/* ------------------------------------------------------------------ */
echo "4. Through the fake store: the events as written, read back in one call\n";

$store        = new Fake_Store();
$store->clock = '2026-12-10 15:00:00';
$tanks        = $store->tanks();
$g            = $store->create_stay( array( 'species' => 'Test Goby', 'checkin_date' => '2026-12-01', 'tank_id' => $id( 511 ) ) );
$store->record_event( $g, array( 'type' => 'arrival', 'qty' => 3, 'to_tank_id' => $id( 511 ), 'event_at' => Store::site_noon_utc( '2026-12-01' ) ), '2026-12-10', $settings );
$store->record_event( $g, array( 'type' => 'move', 'from_tank_id' => $id( 511 ), 'to_tank_id' => $id( 621 ), 'event_at' => Store::site_noon_utc( '2026-12-05' ) ), '2026-12-10', $settings );
$h = $store->create_stay( array( 'species' => 'Test Blenny', 'checkin_date' => '2026-12-02', 'tank_id' => $id( 512 ) ) );
$store->record_event( $h, array( 'type' => 'arrival', 'qty' => 1, 'to_tank_id' => $id( 512 ), 'event_at' => Store::site_noon_utc( '2026-12-02' ) ), '2026-12-10', $settings );
$events = $store->clock_events( array( $g, $h ) );
check( 'both groups\' events in one call, oldest first', 1 === $store->reads['clock_events'] && 3 === count( $events ) && array( $g, $h, $g ) === array_column( $events, 'stay_id' ), json_encode( $events ) );
check_same( 'the goby: Spa 500 from 12-01, Spa 600 from 12-05', array( array( '2026-12-01', 'b5' ), array( '2026-12-05', 'b6' ) ), Missed::timeline( $store->stay( $g, '2026-12-10', $settings ), $events, $tanks ) );

/* ------------------------------------------------------------------ */
echo "5. What room() reads for the missed steps: twice at most, once per request\n";

$reader = new class() {
	public $calls = array();
	public function logs_since( $from ) {
		$this->calls[] = 'logs_since ' . $from;
		return array();
	}
	public function clock_events( array $ids ) {
		$this->calls[] = 'clock_events ' . implode( ',', $ids );
		return array();
	}
};
$store = new Fake_Store();
$spa   = $store->tank_by_number( 511 );
$cr    = $store->tank_by_number( 121 );
$stays = array(
	array( 'id' => 7, 'tank_id' => (int) $spa['id'], 'status' => 'in_qt', 'qty_live' => 3, 'checkin_date' => '2026-12-01', 'qt_start_date' => '2026-12-04' ),
	array( 'id' => 8, 'tank_id' => (int) $cr['id'], 'status' => 'in_qt', 'qty_live' => 2, 'checkin_date' => '2026-10-01', 'qt_start_date' => '2026-10-01' ),
	array( 'id' => 9, 'tank_id' => (int) $spa['id'], 'status' => 'in_qt', 'qty_live' => 0, 'checkin_date' => '2026-09-01', 'qt_start_date' => '2026-09-01' ),
);
$GLOBALS['fh_options'] = array();
$h = Store::missed_history( $reader, '2026-12-17', $stays, $store->tanks() );
check_same( 'the log from the earliest day of the groups in quarantine water only (not the Clean Room, not an empty group), three days before; the events of every open group (ROUND-5 B1: where the others stood)', array( 'logs_since 2026-11-28', 'clock_events 7,8,9' ), $reader->calls );
check( '…the groups out of quarantine water are the others', array( 8, 9 ) === array_map( 'intval', array_column( $h['others'], 'id' ) ) );
check( '…and the first day judged is written then, once', '2026-12-17' === $h['option']['since'] && '2026-12-17' === get_option( \FisHotel\Misc\Sections\Clean_Room\Missed::OPTION )['since'] );
$reader->calls = array();
$stays[0]['checkin_date'] = '2026-08-01';
Store::missed_history( $reader, '2026-12-17', $stays, $store->tanks() );
check_same( 'every dose a run needs, however long ago: from three days before the earliest Received day', array( 'logs_since 2026-07-29', 'clock_events 7,8,9' ), $reader->calls );
$reader->calls = array();
$stays[0]['checkin_date'] = '2025-06-01';
Store::missed_history( $reader, '2026-12-17', $stays, $store->tanks() );
check_same( '…but never more than 400 days back', array( 'logs_since 2025-11-12', 'clock_events 7,8,9' ), $reader->calls );
$reader->calls = array();
check( 'no group in quarantine water: nothing is read at all', array() === Store::missed_history( $reader, '2026-12-17', array( $stays[1] ), $store->tanks() ) && array() === $reader->calls );
$src = file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-store.php' );
// Round 2: the two reads are kept by Store::missed_rows() for the whole request (room(), the desk's dose lines, the
// Dose sheet: Missed::request()), keyed on the request's write count — every write of a Store bumps it.
$writes = array();
foreach ( array( 'record_event', 'insert_log', 'create_stay', 'update_stay_fields', 'seam_write', 'save_building', 'save_tank', 'rename_schedule', 'insert_setup', 'update_setup', 'close_setup' ) as $fn ) {
	$at       = strpos( $src, 'function ' . $fn . '(' );
	$next     = false === $at ? false : strpos( $src, "\n\t}\n", $at );
	$writes[] = false !== $at && false !== $next && false !== strpos( substr( $src, $at, $next - $at ), '$this->missed_touched();' );
}
check( 'Store::missed_rows() keeps the reads for the rest of the request; every write a missed read depends on clears them', 1 === substr_count( $src, "\$key = (string) \$from . '|' . implode( ',', array_map( 'intval', \$ids ) ) . '|' . self::\$missed_gen;" ) && false !== strpos( $src, "method_exists( \$reader, 'missed_rows' )" ) && ! in_array( false, $writes, true ), json_encode( $writes ) );
$reader->calls = array();
$memo          = new Fake_Store();
$memo->clock   = '2026-12-10 12:00:00';
$mrow          = $memo->missed_rows( '2026-11-28', array( 7 ) );
$memo->missed_rows( '2026-11-28', array( 7 ) );
check( '…the fake does the same: one read of each until a row changes', 1 === $memo->reads['logs_since'] && 1 === $memo->reads['clock_events'] );
$memo->log_building( 5, array( 'kind' => 'note', 'note' => 'x' ) );
$memo->missed_rows( '2026-11-28', array( 7 ) );
check( '…and read again after a log', 2 === $memo->reads['logs_since'] );

fh_finish();
