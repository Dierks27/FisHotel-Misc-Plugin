<?php
/**
 * QT start (0.46.36) changes NOTHING for a group without a "qt_start:"
 * note: a corpus of invented groups (arrivals known and unknown, Received
 * corrections, losses, recounts, splits and their undo, moves into the
 * Clean Room, Finished QT by hand and unknown, own and batch Ready to ship
 * days, closed groups) is read by every pure reader the feature touches —
 * Replay::state() and effective(), the day text of the screens, the
 * customer-facing days (Line_Dates::group(), Public_Facts::judge()), the
 * planned Clean Room move (Line_Dates_Shop::plan_for()), the suggested
 * Ready to ship day of an order, the Board's lines, To do — on many days,
 * and the answers are compared with tests/fixtures/qt-start-golden.json,
 * which was WRITTEN BY THE 0.46.35 CODE (this same file run inside a copy
 * of 0.46.35 with FH_GOLDEN_WRITE=<path>; the schedules are the seeded
 * ones with an invented medication for the flukes treatment). Only the keys 0.46.35 returned
 * are compared: the new qt_* keys are the only difference allowed.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/qt-start-golden-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Replay;

$chicago = new DateTimeZone( 'America/Chicago' );
$areas   = array( 10 => 'spa', 11 => 'spa', 20 => 'clean', 21 => 'clean' );
$opts    = array(
	'sale_ready_days' => 28,
	'tz'              => $chicago,
	'tank_areas'      => $areas,
);

/**
 * The corpus: every group as its events (invented; ids ascending).
 *
 * @return array<string, array{stay: array, events: array[]}>
 */
function fh_golden_corpus() {
	$id  = 0;
	$ev  = static function ( $type, $at, $qty = null, $to = null, $from = null, $note = '' ) use ( &$id ) {
		$id++;
		return array(
			'id'           => $id,
			'type'         => $type,
			'qty'          => $qty,
			'from_tank_id' => $from,
			'to_tank_id'   => $to,
			'note'         => $note,
			'event_at'     => $at,
		);
	};
	$out = array();

	$out['plain'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ) ) );
	$out['plain-doa'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ), $ev( 'loss', '2026-11-27 18:00:00', 2, null, null, 'doa' ) ) );
	$out['checkin-moved'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-30 18:00:00', 4, 11 ), $ev( 'note', '2026-11-30 19:00:00', null, null, null, 'checkin:2026-11-27' ) ) );
	$out['checkin-back'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-30 18:00:00', 4, 11 ), $ev( 'note', '2026-11-30 19:00:00', null, null, null, 'checkin:2026-11-27' ), $ev( 'note', '2026-12-01 19:00:00', null, null, null, 'checkin:' ) ) );
	$out['unknown'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-12-01 18:00:00', 3, 10, null, 'arrived:unknown' ) ) );
	$out['unknown-set'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-12-01 18:00:00', 3, 10, null, 'arrived:unknown' ), $ev( 'note', '2026-12-02 18:00:00', null, null, null, 'checkin:2026-11-20' ) ) );
	$out['cleared-move'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-02 18:00:00', 5, 10 ), $ev( 'move', '2026-11-25 18:00:00', null, 20, 10 ) ) );
	$out['cleared-hand'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-02 18:00:00', 5, 10 ), $ev( 'clear', '2026-11-26 18:00:00', null, null, null, 'cleared:2026-11-24' ) ) );
	$out['cleared-unknown'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-02 18:00:00', 5, 10 ), $ev( 'clear', '2026-11-26 18:00:00', null, null, null, 'cleared:unknown' ) ) );
	$out['unclear'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-02 18:00:00', 5, 10 ), $ev( 'move', '2026-11-25 18:00:00', null, 20, 10 ), $ev( 'clear', '2026-11-26 18:00:00', -1 ) ) );
	$out['sale-own'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ), $ev( 'note', '2026-11-28 18:00:00', null, null, null, 'sale_ready:2026-12-20' ) ) );
	$out['sale-own-cleared'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ), $ev( 'note', '2026-11-28 18:00:00', null, null, null, 'sale_ready:2026-12-20' ), $ev( 'note', '2026-11-29 18:00:00', null, null, null, 'sale_ready:' ) ) );
	$out['sale-batch'] = array( 'stay' => array( 'batch_sale_date' => '2026-12-26' ), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ) ) );
	$out['split'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ), $ev( 'move', '2026-11-28 18:00:00', 2, 11, 10, 'split to #99' ) ) );
	$out['split-undone'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ), $ev( 'move', '2026-11-28 18:00:00', 2, 11, 10, 'split to #99' ), $ev( 'move', '2026-11-28 19:00:00', -2, 10, 11, 'undo of #2' ) ) );
	$out['closed'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 2, 10 ), $ev( 'loss', '2026-11-29 18:00:00', 2 ) ) );
	$out['closed-reopened'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 2, 10 ), $ev( 'loss', '2026-11-29 18:00:00', 2 ), $ev( 'loss', '2026-11-29 19:00:00', -1, null, null, 'undo of #2' ) ) );
	$out['sold-count'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ), $ev( 'sold', '2026-12-28 18:00:00', 1 ), $ev( 'count', '2026-12-29 18:00:00', 4 ) ) );
	$out['plain-note'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 6, 10 ), $ev( 'note', '2026-11-28 18:00:00', null, null, null, 'looks thin' ) ) );
	$out['two-arrivals'] = array( 'stay' => array(), 'events' => array( $ev( 'arrival', '2026-11-27 18:00:00', 3, 10 ), $ev( 'arrival', '2026-11-28 18:00:00', 2, 11 ) ) );
	$out['row-only'] = array( 'stay' => array( 'checkin_date' => '2026-11-20', 'tank_id' => 10 ), 'events' => array() );

	return $out;
}

/** The days every group is read on. */
function fh_golden_days() {
	return array( '2026-11-20', '2026-11-28', '2026-12-10', '2026-12-25', '2027-01-15' );
}

/**
 * The 0.46.35 keys only (a key the old code did not return is not compared).
 *
 * @param array $now  Now.
 * @param array $then Then.
 * @return array
 */
function fh_golden_keys( array $now, array $then ) {
	return array_intersect_key( $now, $then );
}

$got = array();
foreach ( fh_golden_corpus() as $name => $group ) {
	foreach ( fh_golden_days() as $day ) {
		$state = Replay::state( $group['stay'], $group['events'], $day, $opts );
		$row   = array(
			'status'          => $state['stored_status'],
			'checkin_date'    => $state['checkin_date'],
			'cleared_date'    => $state['cleared_date'],
			'sale_ready_date' => $state['sale_ready_override'],
			'batch_sale_date' => $group['stay']['batch_sale_date'] ?? null,
		);
		$got[ $name . '@' . $day ] = array(
			'state'     => $state,
			'effective' => Replay::effective( $row, $day, array( 'sale_ready_days' => 28 ) ),
		);
	}
}


/* ------------------------------------------------------------------ */
/* The readers: the same groups in the in-memory Store, read on every day. */

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Board_Lines;
use FisHotel\Misc\Sections\Clean_Room\Line_Dates;
use FisHotel\Misc\Sections\Clean_Room\Line_Dates_Shop;
use FisHotel\Misc\Sections\Clean_Room\Past_Due;
use FisHotel\Misc\Sections\Clean_Room\Public_Facts;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

$fh_store = new Fake_Store( array( 31 => 'Blonde Test Tang' ) );
// This corpus logs no copper and no dose at all: under 0.46.39 every quarantine group would be held (copper
// starts the QT) and every medication run broken. The readers compared here are the QT start's; the missed
// rules have their own goldens (todo-missed-golden-test.php, missed-agree-test.php).
$fh_store->missed_off = true;
$fh_map   = array(
	10 => (int) $fh_store->tank_by_number( 511 )['id'],
	11 => (int) $fh_store->tank_by_number( 512 )['id'],
	20 => (int) $fh_store->tank_by_number( 121 )['id'],
	21 => (int) $fh_store->tank_by_number( 122 )['id'],
);
$fh_ids   = array();
foreach ( fh_golden_corpus() as $name => $group ) {
	$sid = $fh_store->create_stay(
		array(
			'species'      => 'Test fish ' . $name,
			'product_id'   => 0 === count( $fh_ids ) % 3 ? 31 : 0,
			'checkin_date' => $group['stay']['checkin_date'] ?? null,
			'tank_id'      => isset( $group['stay']['tank_id'] ) ? $fh_map[ (int) $group['stay']['tank_id'] ] : null,
			'source'       => 'manual',
			'supplier'     => 'Reef Supply Co',
		)
	);
	foreach ( $group['events'] as $event ) {
		foreach ( array( 'from_tank_id', 'to_tank_id' ) as $k ) {
			if ( ! empty( $event[ $k ] ) ) {
				$event[ $k ] = $fh_map[ (int) $event[ $k ] ];
			}
		}
		unset( $event['id'] );
		$fh_store->append_only( $sid, $event );
	}
	$fh_ids[ $name ] = $sid;
}
// The corpus runs on the seeded schedules with an invented medication in place of the flukes
// treatment (every dose given in any tank): the readers only need a schedule's days and kinds.
$fh_templates = array();
foreach ( \FisHotel\Misc\Sections\Clean_Room\Protocol::templates() as $fh_name => $fh_steps ) {
	foreach ( $fh_steps as $fh_i => $fh_step ) {
		if ( 'dose' === $fh_step['kind'] && 'any' === $fh_step['where'] ) {
			$fh_steps[ $fh_i ]['label'] = 'Test Wormer ' . preg_replace( '/^.*?(\d*)$/', '$1', $fh_step['label'] );
			$fh_steps[ $fh_i ]['note']  = 'flukes';
		}
	}
	$fh_templates[ $fh_name ] = $fh_steps;
}
update_option( \FisHotel\Misc\Sections\Clean_Room\Protocol::OPTION_KEY, array( 'default' => \FisHotel\Misc\Sections\Clean_Room\Protocol::DEFAULT_TEMPLATE, 'templates' => $fh_templates ) );
$fh_settings  = Settings::get();
$fh_protocols = Settings::protocols();
$fh_readers   = array();
foreach ( fh_golden_days() as $day ) {
	foreach ( $fh_ids as $sid ) {
		$fh_store->replay( $sid, $day, $fh_settings );
	}
	$room  = $fh_store->room( $day, $fh_settings, $fh_protocols );
	$open  = $fh_store->open_stays( array(), $day, $fh_settings );
	$all   = array_merge( $open, $fh_store->closed_stays( $day, $fh_settings ) );
	$cards = array();
	$meta  = array();
	foreach ( (array) $room['tanks'] as $tank ) {
		if ( ! empty( $tank['occupants'] ) ) {
			$card = Board_Lines::card( $tank['occupants'] );
			$days = array();
			foreach ( $card['lines'] as $line ) {
				$days[] = Board_Lines::day_text( $line ) . ' | ' . Board_Lines::day_text( $line, true );
			}
			$cards[ (int) $tank['number'] ] = $days;
		}
	}
	foreach ( $fh_store->buildings() as $building ) {
		$mine = array();
		foreach ( (array) $room['tanks'] as $tank ) {
			if ( (int) $tank['building_id'] === (int) $building['id'] ) {
				$mine[] = $tank;
			}
		}
		$meta[ (int) $building['number'] ] = Admin::system_meta( $building, $mine, $fh_protocols );
	}
	$csv = fopen( 'php://memory', 'w+' );
	Admin::write_csv( $csv, $all );
	rewind( $csv );
	$per   = array();
	$ctx   = Line_Dates_Shop::plan_ctx( $fh_protocols, $fh_store->tanks(), $fh_store->buildings() );
	foreach ( $all as $stay ) {
		$clean = 'clean' === (string) ( $stay['area'] ?? '' );
		$per[ (int) $stay['id'] ] = array(
			'day_text'  => Admin::day_text( $stay ) . ' | ' . Admin::day_text( $stay, true ),
			'reasons'   => Past_Due::reasons( $stay, $day, Line_Dates_Shop::plan_for( $ctx, $stay, (int) ( $stay['tank_id'] ?? 0 ) ) ),
			'notes'     => Past_Due::notes( $stay, $day ),
			'plan'      => Line_Dates_Shop::plan_for( $ctx, $stay, (int) ( $stay['tank_id'] ?? 0 ) ),
			'group'     => Line_Dates::group( $stay, array( 'today' => $day, 'days' => 28, 'clean' => $clean, 'stayed' => $clean ) ),
			'judge'     => Public_Facts::judge(
				array(
					'status'          => (string) $stay['status'],
					'checkin_date'    => $stay['checkin_date'],
					'cleared_date'    => (string) ( $stay['cleared_date'] ?? '' ),
					'sale_ready_date' => $stay['sale_ready_date'] ?? null,
					'clean'           => $clean,
					'stayed'          => $clean,
					'relaid'          => false,
					'named'           => false,
				) + array_intersect_key( $stay, array( 'qt_start_date' => 1, 'qt_start_late' => 1 ) ),
				array( 'today' => $day, 'days' => 28, 'cs' => false, 'moment_day' => '', 'window_end' => Replay::add_days( $day, 14 ) )
			),
		);
	}
	$events = array();
	foreach ( $fh_ids as $sid ) {
		foreach ( $fh_store->events( $sid ) as $event ) {
			$events[] = Admin::event_tag( $event ) . ' | ' . Admin::event_text( $event );
		}
	}
	$fh_readers[ $day ] = array(
		'todo'      => $room['todo'],
		'cards'     => $cards,
		'meta'      => $meta,
		'csv'       => stream_get_contents( $csv ),
		'xlsx'      => Admin_Workbook::stays_rows( $all ),
		'facts'     => Store::facts_from_stays( $open ),
		'per'       => $per,
		'suggested' => Admin_Workbook::suggested_batch_date( array( 'received_date' => '2026-11-27' ), $open, $fh_settings ),
		'history'   => $events,
	);
}
/** Drop the write times (the clock of the run), at every depth. */
function fh_golden_untimed( $value ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	$out = array();
	foreach ( $value as $k => $v ) {
		if ( in_array( (string) $k, array( 'created_at', 'updated_at' ), true ) ) {
			continue;
		}
		$out[ $k ] = fh_golden_untimed( $v );
	}
	return $out;
}
$got['readers'] = fh_golden_untimed( json_decode( json_encode( $fh_readers ), true ) );

/**
 * Old ⊆ new, at every depth: every key the old reading had, with the same
 * value; a new key only where its name is one of the new ones.
 *
 * @param mixed  $old  Old.
 * @param mixed  $new  New.
 * @param string $path Where.
 * @param array  $bad  Differences (path).
 */
function fh_golden_same( $old, $new, $path, array &$bad ) {
	if ( is_array( $old ) && is_array( $new ) ) {
		foreach ( $old as $k => $v ) {
			if ( ! array_key_exists( $k, $new ) ) {
				$bad[] = $path . '.' . $k . ' (gone)';
				continue;
			}
			fh_golden_same( $v, $new[ $k ], $path . '.' . $k, $bad );
		}
		foreach ( array_diff_key( $new, $old ) as $k => $v ) {
			if ( 'missed' === (string) $k && '.todo' === substr( $path, -5 ) && is_array( $v ) && isset( $v['count'] ) ) {
				// 0.46.39: what was missed in quarantine — a new place beside the list (this corpus logs no copper
				// and no dose at all, so it holds items); everything else on the list is compared as before.
				continue;
			}
			if ( ! in_array( (string) $k, array( 'qt_start_override', 'qt_start_date', 'qt_start_late', 'qt_waiting', 'qt_start_ignored', 'waiting' ), true ) ) {
				$bad[] = $path . '.' . $k . ' (new key)';
			}
		}
		return;
	}
	if ( $old !== $new ) {
		$bad[] = $path . ' (' . json_encode( $old ) . ' → ' . json_encode( $new ) . ')';
	}
}

$file  = __DIR__ . '/fixtures/qt-start-golden.json';
$write = getenv( 'FH_GOLDEN_WRITE' );
if ( is_string( $write ) && '' !== $write ) {
	file_put_contents( $write, json_encode( $got, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
	echo 'Golden written: ' . count( $got ) . " readings.\n";
	exit( 0 );
}

$then = json_decode( (string) file_get_contents( $file ), true );
check( 'the golden file (written by 0.46.35) is there', is_array( $then ) && count( $then ) === count( $got ) && isset( $then['readers'] ), count( $got ) . ' readings now' );

$bad = array();
fh_golden_same( $then['readers'] ?? null, $got['readers'], 'readers', $bad );
check( 'every reader — To do, the Board\'s lines and building headers, the day texts, the stays CSV and spreadsheet, the product facts, ACTION NEEDED and its notes, the planned Clean Room day, the customers\' days, the suggested Ready to ship day, History — reads every group without a QT start exactly as 0.46.35, on every day', ! $bad, implode( "\n       ", array_slice( $bad, 0, 8 ) ) );
unset( $got['readers'], $then['readers'] );

$diff = array();
foreach ( $got as $key => $reading ) {
	foreach ( array( 'state', 'effective' ) as $part ) {
		$old = $then[ $key ][ $part ] ?? null;
		$new = json_decode( json_encode( $reading[ $part ] ), true );
		if ( ! is_array( $old ) || fh_golden_keys( $new, $old ) !== $old ) {
			$diff[] = $key . ' ' . $part;
		}
	}
}
check( 'Replay::state() and effective(): every reading of every group without a QT start is 0.46.35\'s, key by key', ! $diff, implode( ', ', array_slice( $diff, 0, 6 ) ) );

$extra = array();
foreach ( $got as $key => $reading ) {
	foreach ( array_keys( array_diff_key( $reading['state'], (array) $then[ $key ]['state'] ) ) as $k ) {
		$extra[ $k ] = true;
	}
}
ksort( $extra );
check( 'the only keys added are the five qt_* keys', array( 'qt_start_date', 'qt_start_ignored', 'qt_start_late', 'qt_start_override', 'qt_waiting' ) === array_keys( $extra ), implode( ', ', array_keys( $extra ) ) );
foreach ( $got as $key => $reading ) {
	if ( '' !== $reading['state']['qt_start_ignored'] || $reading['state']['qt_start_late'] || null !== $reading['state']['qt_start_override'] || $reading['state']['qt_start_date'] !== $reading['state']['checkin_date'] ) {
		$extra['bad:' . $key] = true;
	}
}
check( 'without a note every group\'s QT start is its Received day, nothing flagged', ! array_filter( array_keys( $extra ), static function ( $k ) { return 0 === strpos( $k, 'bad:' ); } ) );

fh_finish();
