<?php
/**
 * Helpers the round-2 missed-steps tests share (missed-lines-test.php,
 * missed-alert-test.php): the fake store with the answers dated on its
 * clock, groups, moves and rows on 14 Day CM's days, and the reads every
 * screen makes. They set and read the tests' own $settings, $protocols,
 * $fk and $base.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

// Helper, not a test: the CI job runs every tests/*.php with php, so exit
// cleanly when executed directly instead of as a require.
if ( ! empty( $_SERVER['SCRIPT_FILENAME'] ) && realpath( $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) {
	exit( 0 );
}

/**
 * The fake store, with an answer's own rows and events dated on the fake
 * clock (the real Store dates them "now"; the fake would use the machine's
 * clock).
 */
class Lines_Store extends Fake_Store {
	/** An event written "now" (a QT start an answer moves, an undo) happens on the fake clock, never the machine's. */
	public function event_now() {
		return null !== $this->clock ? (string) $this->clock : parent::event_now();
	}
	public function log_tank( $tank_id, array $log ) {
		if ( '' === (string) ( $log['logged_at'] ?? '' ) && null !== $this->clock ) {
			$log['logged_at'] = $this->clock;
		}
		return parent::log_tank( $tank_id, $log );
	}
	public function log_building( $building_id, array $log ) {
		if ( '' === (string) ( $log['logged_at'] ?? '' ) && null !== $this->clock ) {
			$log['logged_at'] = $this->clock;
		}
		return parent::log_building( $building_id, $log );
	}
}

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );
$GLOBALS['fh_user_caps'][ Clean_Room::CAPABILITY ] = array( 8 );
$GLOBALS['fh_current_user']                       = 8;

$settings  = Settings::get();
$protocols = Settings::protocols();
$fk        = Courses::fluke_key();
$fname     = Protocol::medication_label( $fk );
$base      = array( 'actor_id' => 8, 'source' => 'manual' );

function d( $day ) {
	return Replay::add_days( '2026-12-01', (int) $day - 1 );
}

function fresh( array $option = array( 'since' => '2026-11-01' ) ) {
	update_option( Missed::OPTION, $option );
	$store        = new Lines_Store();
	$store->clock = '2026-11-20 18:00:00';
	return $store;
}

function opt( array $option ) {
	update_option( Missed::OPTION, $option );
}

function tank_id( Fake_Store $store, $number ) {
	return (int) $store->tank_by_number( $number )['id'];
}

function group( Fake_Store $store, $tank, $species, $qty, $date ) {
	global $settings;
	$id = $store->create_stay( array( 'species' => $species, 'checkin_date' => $date, 'tank_id' => tank_id( $store, $tank ) ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => tank_id( $store, $tank ), 'event_at' => Store::site_noon_utc( $date ) ), $date, $settings );
	return $id;
}

function move( Fake_Store $store, $id, $from, $to, $date ) {
	global $settings;
	$store->record_event( $id, array( 'type' => 'move', 'from_tank_id' => tank_id( $store, $from ), 'to_tank_id' => tank_id( $store, $to ), 'event_at' => Store::site_noon_utc( $date ) ), $date, $settings );
}

function log_on( Fake_Store $store, $building_id, $date, $kind, $note, $value = null ) {
	return $store->log_building( $building_id, array( 'kind' => $kind, 'value' => $value, 'note' => $note, 'logged_at' => Store::site_noon_utc( $date ) ) );
}

function metro( Fake_Store $store, $bid, $date ) {
	return log_on( $store, $bid, $date, 'dose', Protocol::dose_text( 'metro', 5.1, 'g' ), 5.1 );
}

function fluke( Fake_Store $store, $bid, $date ) {
	global $fk;
	return log_on( $store, $bid, $date, 'dose', Protocol::dose_text( $fk, 2, 'g' ), 2 );
}

function cu_dose( Fake_Store $store, $bid, $date ) {
	return log_on( $store, $bid, $date, 'dose', Protocol::dose_text( 'copper', 34, 'ml' ), 34 );
}

function cu_read( Fake_Store $store, $bid, $date, $value = 2.4 ) {
	return log_on( $store, $bid, $date, 'copper', '', $value );
}

/**
 * Everything 14 Day CM asks of a group started on $start, from $from to
 * $through (inclusive), on Building $bid — but what $skip names
 * ("metro@<date>", "fluke@…", "cudose@…", "cu@…"). Metro and the fluke
 * treatment on the plan's days only when $runs.
 */
function perfect( Fake_Store $store, $bid, $start, $from, $through, array $skip = array(), $runs = true ) {
	for ( $date = $from; strcmp( $date, $through ) <= 0; $date = Replay::add_days( $date, 1 ) ) {
		$day = Replay::day_number( $start, $date );
		$do  = static function ( $what ) use ( $skip, $date ) {
			return ! in_array( $what . '@' . $date, $skip, true );
		};
		if ( ( 1 === $day || 2 === $day ) && $do( 'cudose' ) ) {
			cu_dose( $store, $bid, $date );
		}
		if ( $day >= 2 && $day <= 15 && $do( 'cu' ) ) {
			cu_read( $store, $bid, $date );
		}
		if ( $runs && $day >= 2 && $day <= 12 && 0 === $day % 2 && $do( 'metro' ) ) {
			metro( $store, $bid, $date );
		}
		if ( $runs && ( 8 === $day || 14 === $day ) && $do( 'fluke' ) ) {
			fluke( $store, $bid, $date );
		}
	}
}

/** What every screen reads (the store's own reads, the stored option). */
function m( Fake_Store $store, $today ) {
	global $settings, $protocols;
	return Missed::for_request( $store, $today, $settings, $protocols );
}

function texts( array $m ) {
	return array_column( $m['items'], 'text' );
}

function walk( array $m, $water, $med, $stay ) {
	return $m['waters'][ $water ]['courses'][ $med ]['per_group'][ $stay ] ?? null;
}

/** "02 04a 08" — the counted days of a walk, an assumed one marked a. */
function counted( $walk ) {
	return implode( ' ', array_map( static function ( $c ) {
		return substr( (string) $c['date'], 5 ) . ( 'assumed' === $c['how'] ? 'a' : '' );
	}, (array) ( $walk['counted'] ?? array() ) ) );
}

/** The note of a group's step of one medication on today's list ('' none; null when no such step). */
function line_of( array $m, $stay, $med ) {
	foreach ( (array) ( $m['todo_steps'][ $stay ] ?? array() ) as $step ) {
		if ( 'dose' === (string) ( $step['kind'] ?? '' ) && $med === Protocol::medication_key( (string) $step['label'] ) && ! \FisHotel\Misc\Sections\Clean_Room\Todo::combo( (string) $step['label'] ) ) {
			return (string) ( $step['note'] ?? '' );
		}
	}
	return null;
}

/** Whether a group's line of a medication starts with these words (the schedule's own note follows them). */
function says( array $m, $stay, $med, $words ) {
	$line = line_of( $m, $stay, $med );
	return null !== $line && 0 === strpos( $line, $words );
}

function item_of( array $m, $kind, $water = '' ) {
	foreach ( $m['items'] as $item ) {
		if ( $kind === $item['kind'] && ( '' === $water || $water === $item['water'] ) ) {
			return $item;
		}
	}
	return null;
}

function verbs( array $item, $today ) {
	global $settings;
	return array_column( Missed::offers( $item, $today, $settings ), 'verb' );
}

function answer( Fake_Store $store, $today, array $item, $verb, array $more = array() ) {
	global $base, $settings, $protocols;
	$store->clock = $today . ' 15:00:00';
	return Missed::answer( $store, array_merge( array( 'verb' => $verb, 'id' => $item['id'], 'sig' => Missed::sig( $item ) ), $more ), $base, $today, $settings, $protocols );
}

/** The walk, the shift and the finish of every group: what no fence may change. */
function plan_facts( array $m ) {
	$out = array();
	foreach ( $m['waters'] as $key => $water ) {
		foreach ( $water['courses'] as $med => $run ) {
			foreach ( $run['per_group'] as $stay => $w ) {
				$out[ $key . '|' . $med . '|' . $stay ] = array( $w['state'], $w['n'], $w['run_no'], $w['next_due'], $w['shift'], $w['projected_last'], counted( $w ) );
			}
		}
	}
	$out['shift'] = $m['shift'];
	$out['held']  = $m['held'];
	$out['steps'] = $m['todo_steps'];
	return $out;
}

/** The Not checked list (round 6): group id => its words. */
function not_checked_of( array $m ) {
	$out = array();
	foreach ( (array) ( $m['not_checked'] ?? array() ) as $entry ) {
		$out[ (int) $entry['id'] ] = (string) $entry['text'];
	}
	ksort( $out );
	return $out;
}

/** Where a read judges a group ('' = nowhere): a shift, To do steps, a finish, a hold, a line naming it. */
function judged_in( array $m, $g ) {
	foreach ( array( 'shift', 'shift_why', 'finished', 'todo_steps', 'moves' ) as $part ) {
		if ( isset( $m[ $part ][ $g ] ) ) {
			return $part;
		}
	}
	if ( in_array( (int) $g, array_map( 'intval', (array) $m['held'] ), true ) ) {
		return 'held';
	}
	foreach ( $m['items'] as $item ) {
		$members = array_map( 'strval', 'copper_start' === $item['kind'] ? (array) ( $item['members'] ?? array() ) : array_keys( (array) ( $item['members'] ?? array() ) ) );
		if ( in_array( (int) $g, array_map( 'intval', (array) ( $item['groups'] ?? array() ) ), true ) || in_array( (string) $g, $members, true ) ) {
			return 'a line';
		}
	}
	return '';
}

/** A group's card and its tank's To do lines as the room shows them ($off: the missed-steps code switched off = 0.46.38). */
function share_of( Fake_Store $s, $day, $g, $off = false ) {
	global $settings, $protocols;
	$was           = $s->missed_off;
	$s->missed_off = $off;
	$room          = $s->room( $day, $settings, $protocols );
	$s->missed_off = $was;
	foreach ( (array) $room['tanks'] as $tank ) {
		foreach ( (array) ( $tank['occupants'] ?? array() ) as $occ ) {
			if ( (int) $occ['id'] === (int) $g ) {
				$todo = array_values( array_filter( (array) ( $tank['todo'] ?? array() ), static function ( $item ) use ( $g ) {
					return (int) ( $item['stay_id'] ?? 0 ) === (int) $g;
				} ) );
				return array( $occ, $todo );
			}
		}
	}
	return null;
}

/** Whether a group reads as on 0.46.38 on a day: its card and its To do lines (round 6, D4). */
function reads_as_before( Fake_Store $s, $day, $g ) {
	$keep = get_option( Missed::OPTION );
	$on   = share_of( $s, $day, $g );
	$off  = share_of( $s, $day, $g, true );
	update_option( Missed::OPTION, $keep );
	return null !== $on && $on === $off;
}

/**
 * Round 6: a group moved between Spa buildings, or come into a running quarantine, is not judged — on each of the
 * days: no line, shift, hold, finish or To do steps of the missed-steps code; on the Not checked list ($words, or
 * not listed when null); its card and its To do lines as on 0.46.38. '' when so, else what differs.
 */
function apart_on( Fake_Store $s, $g, array $days, $words ) {
	foreach ( $days as $day ) {
		$m = m( $s, $day );
		if ( '' !== judged_in( $m, $g ) ) {
			return "$day: judged (" . judged_in( $m, $g ) . ')';
		}
		$listed = not_checked_of( $m )[ (int) $g ] ?? null;
		if ( $listed !== $words ) {
			return "$day: listed " . json_encode( $listed );
		}
		if ( ! reads_as_before( $s, $day, $g ) ) {
			return "$day: reads otherwise than 0.46.38";
		}
	}
	return '';
}

