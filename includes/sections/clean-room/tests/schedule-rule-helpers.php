<?php
/**
 * What the tests of a step's day by a rule share (0.46.41): random rooms —
 * two Spa buildings, a temporary tank, batches on several QT starts, doses
 * given, late, forgotten and typed in later, answers, moves, a schedule
 * changed on the way — lived day by day, and everything a person reads on
 * a day as one text. Only what 0.46.40 has too is called here, so the same
 * rooms can be lived on that version and compared. Needs wp-stubs.php and
 * missed-helpers.php first.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

use FisHotel\Misc\Sections\Clean_Room\Dose;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Medications;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Shelf_Need;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;

// Helper, not a test: the CI job runs every tests/*.php with php.
if ( ! empty( $_SERVER['SCRIPT_FILENAME'] ) && realpath( $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) {
	exit( 0 );
}

/** The two fluke steps of 14 Day CM by the owner's rule: the first given weekday after QT start, and so many days later. */
function rr_owner_steps( $weekday = 3, $days = 6 ) {
	global $fname;
	$steps = Protocol::seed();
	foreach ( $steps as $at => $step ) {
		if ( $fname . ' 1' === $step['label'] ) {
			$steps[ $at ]['rule'] = array( 'type' => 'weekday', 'weekday' => $weekday );
		} elseif ( $fname . ' 2' === $step['label'] ) {
			$steps[ $at ]['rule'] = array( 'type' => 'after', 'days' => $days, 'step' => $fname . ' 1' );
		}
	}
	return Protocol::normalize( $steps );
}

/** The fluke lines a building's To do has open on a day: "<label>". */
function asked_on( Lines_Store $s, $building, $today ) {
	global $settings, $protocols, $fname;
	$out = array();
	foreach ( $s->room( $today, $settings, $protocols )['todo']['blocks'] as $block ) {
		foreach ( 'system' === $block['type'] && (int) $building === (int) $block['building_id'] ? $block['items'] : array() as $item ) {
			if ( 0 === strpos( $item['label'], $fname ) && empty( $item['done'] ) ) {
				$out[] = $item['label'];
			}
		}
	}
	return $out;
}

/** Everything but the fluke treatment done for a building from a day through a day: copper, tests, metro on the plan's days of $start. */
function others_done( Lines_Store $s, $bid, $start, $from, $through ) {
	for ( $date = $from; strcmp( $date, $through ) <= 0; $date = Replay::add_days( $date, 1 ) ) {
		perfect( $s, $bid, $start, $date, $date, array( 'fluke@' . $date ) );
	}
}

/** Save the schedules as Settings does (the plan log before and after), on a day. */
function rr_save( Lines_Store $s, array $option, $today ) {
	global $protocols;
	Missed::note_plans( $s, $today );
	$protocols = Settings::save_protocols( $option );
	Missed::note_plans( $s, $today, $protocols );
}

/**
 * A phone screen without what 0.46.44 adds beside what was there ("Done on another day?", today's entries; Log_Edit::dress()
 * and tank_place()): the recorded comparisons were written by code that has none of it.
 */
function rr_as_before_0_46_44( array $phone ) {
	unset( $phone['tank']['late'], $phone['todoList']['late_meds'] );
	foreach ( (array) ( $phone['todoList']['blocks'] ?? array() ) as $b => $block ) {
		unset( $phone['todoList']['blocks'][ $b ]['late'], $phone['todoList']['blocks'][ $b ]['logged'] );
		foreach ( array_keys( (array) $block['items'] ) as $i ) {
			unset( $phone['todoList']['blocks'][ $b ]['items'][ $i ]['another'], $phone['todoList']['blocks'][ $b ]['items'][ $i ]['entry'] );
		}
	}
	return $phone;
}

/**
 * Everything a person reads on a day, as one text: the Board, To do, the red box, the Dose sheet, the phone, the shelf's
 * need. $sheet false: without what the "Set up a temporary tank" sheet says of each schedule (it says the rule itself).
 */
function rr_day( Lines_Store $s, $today, $need = false, $sheet = true ) {
	global $settings, $protocols, $fk;
	$room = $s->room( $today, $settings, $protocols );
	$out  = array( $room, Front_Desk::todo_screen( $room['todo'], $settings ), m( $s, $today ) );
	foreach ( array( 511, 611, 901 ) as $number ) {
		$tank  = $s->tank_by_number( $number );
		$out[] = Dose::waters( $s, $tank, $today, $settings, $protocols );
		$phone = rr_as_before_0_46_44( Front_Desk::screen_from( $s, $number, $settings, $today ) );
		if ( ! $sheet ) {
			unset( $phone['temp']['templates'] );
		}
		$out[] = $phone;
	}
	foreach ( $s->setups as $id => $row ) {
		$setup = $s->setup( $id );
		$out[] = Temp_Tanks::history( $s, $setup );
	}
	if ( $need ) {
		$s->room( $today, $settings, $protocols );
		$out[] = Shelf_Need::look( $s->room_seen(), $today, $settings, $protocols, true, array( 'metro', $fk, 'formalin', 'copper' ), Medications::from_settings( $settings ) );
	}
	return json_encode( $out );
}

/**
 * Live one random room and hand every day's text to $see( $day, $text, $store ).
 *
 * @param int      $seed  The room (the same seed is the same room).
 * @param callable $see   See above.
 * @param array    $how   days (30), first (2026-12-01), starts (offsets a QT start may have, null = any 0–12),
 *                        plans (the templates a building may run), temp (bool), change (bool: a schedule changes on the way),
 *                        on (day offset => function ( $store, $today ) run in the morning), need (every how many days the shelf's need is read, 0 = never), sheet (rr_day()).
 * @return Lines_Store
 */
function rr_live( $seed, $see, array $how = array() ) {
	global $settings, $protocols, $fk;
	$how  += array( 'days' => 30, 'first' => '2026-12-01', 'starts' => null, 'plans' => Protocol::TEMPLATE_NAMES, 'temp' => true, 'change' => true, 'on' => array(), 'need' => 0, 'sheet' => true );
	$first = (string) $how['first'];
	$at    = static function ( $n ) use ( $first ) {
		return Replay::add_days( $first, (int) $n );
	};
	mt_srand( (int) $seed );
	update_option( Missed::OPTION, array( 'since' => mt_rand( 0, 3 ) ? $at( -30 ) : $at( mt_rand( 0, 10 ) ) ) );
	$s        = new Lines_Store();
	$s->clock = $at( -11 ) . ' 18:00:00';
	$plans    = $how['plans'];
	$s->buildings[5]['schedule'] = mt_rand( 0, 2 ) ? '' : $plans[ mt_rand( 0, count( $plans ) - 1 ) ];
	$s->buildings[6]['schedule'] = mt_rand( 0, 1 ) ? '' : $plans[ mt_rand( 0, count( $plans ) - 1 ) ];
	$offset   = static function () use ( $how ) {
		return null === $how['starts'] ? mt_rand( 0, 12 ) : $how['starts'][ mt_rand( 0, count( $how['starts'] ) - 1 ) ];
	};
	$arrive = array(); // Day offset => groups that come in.
	foreach ( array( 511, 512, 521, 611, 621 ) as $tank ) {
		if ( mt_rand( 0, 3 ) ) {
			$arrive[ mt_rand( 0, 1 ) && $arrive ? array_keys( $arrive )[0] : $offset() ][] = $tank;
		}
	}
	$setup = $how['temp'] && mt_rand( 0, 1 ) ? $offset() : -1;
	$swap  = $how['change'] && ! mt_rand( 0, 2 ) ? mt_rand( 3, 20 ) : -1;
	$give  = mt_rand( 60, 100 );
	$ids   = array();
	for ( $n = 0; $n < $how['days']; $n++ ) {
		$today    = $at( $n );
		$s->clock = $today . ' 15:00:00';
		foreach ( $arrive[ $n ] ?? array() as $tank ) {
			$ids[] = group( $s, $tank, 'Test Goby', 3, $today );
			if ( ! mt_rand( 0, 4 ) ) {
				$late = $offset(); // Start QT late.
				if ( $late > $n ) {
					$s->record_event( end( $ids ), array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . $at( $late ), 'event_at' => Store::site_noon_utc( $today ) ), $today, $settings );
				}
			}
		}
		if ( $n === $setup ) {
			$name = $plans[ mt_rand( 0, count( $plans ) - 1 ) ];
			$s->insert_setup( array( 'tank_id' => tank_id( $s, 901 ), 'slot' => 1, 'name' => 'Hospital', 'kind' => 'quarantine', 'purpose' => 'test', 'gallons' => 30, 'template' => $name, 'steps' => Temp_Tanks::copy_steps( $name, $protocols ), 'start_date' => $today ) );
			if ( $ids && mt_rand( 0, 1 ) ) {
				$from = (int) $s->stays[ $ids[0] ]['tank_id'];
				$s->record_event( $ids[0], array( 'type' => 'move', 'from_tank_id' => $from, 'to_tank_id' => tank_id( $s, 901 ), 'event_at' => Store::site_noon_utc( $today ) ), $today, $settings );
			}
		}
		if ( $n === $swap ) {
			$b                            = mt_rand( 5, 6 );
			Missed::note_plans( $s, $today, $protocols );
			$s->buildings[ $b ]['schedule'] = $plans[ mt_rand( 0, count( $plans ) - 1 ) ];
			Missed::note_plans( $s, $today, $protocols );
		}
		if ( isset( $how['on'][ $n ] ) ) {
			call_user_func( $how['on'][ $n ], $s, $today );
		}
		$see( $today, rr_day( $s, $today, $how['need'] > 0 && 0 === $n % $how['need'], $how['sheet'] ), $s );
		// The day's work: most of what is asked is done, some of it typed in a day late, a red line answered now and then.
		$room = $s->room( $today, $settings, $protocols );
		foreach ( $room['todo']['blocks'] as $block ) {
			$temp = 'temp' === $block['type'];
			foreach ( $block['items'] as $item ) {
				$dice = mt_rand( 1, 100 );
				if ( ! empty( $item['done'] ) || 'feed' === $item['kind'] || $dice > $give ) {
					continue;
				}
				$med = 'dose' === $item['kind'] ? Protocol::medication_key( $item['label'] ) : null;
				$log = Protocol::is_copper_test( $item ) ? array( 'kind' => 'copper', 'value' => 2.4, 'note' => '' ) : array( 'kind' => $item['kind'], 'value' => null, 'note' => Protocol::tick_key( $item['label'] ) );
				if ( null !== $med && $dice % 2 ) {
					$log = array( 'kind' => 'dose', 'value' => 5, 'note' => Protocol::dose_text( $med, 5, 'g' ) );
				}
				$log['logged_at'] = Store::site_noon_utc( 0 === $dice % 17 ? Replay::add_days( $today, -1 ) : $today );
				$temp ? $s->log_tank( (int) $block['tank_id'], $log ) : $s->log_building( (int) $block['building_id'], $log );
			}
		}
		if ( ! mt_rand( 0, 14 ) ) {
			fluke( $s, mt_rand( 5, 6 ), $today ); // A dose the list did not ask.
		}
		$m = m( $s, $today );
		if ( $m['items'] && ! mt_rand( 0, 3 ) ) {
			$item   = $m['items'][ mt_rand( 0, count( $m['items'] ) - 1 ) ];
			$offers = Missed::offers( $item, $today, $settings );
			if ( $offers ) {
				$offer = $offers[ mt_rand( 0, count( $offers ) - 1 ) ];
				answer( $s, $today, $item, $offer['verb'], array( 'amount' => '5', 'unit' => 'g', 'value' => '2.4', 'date' => $today, 'reason' => 'test' ) );
			}
		}
		if ( $ids && ! mt_rand( 0, 19 ) ) {
			$id   = $ids[ mt_rand( 0, count( $ids ) - 1 ) ];
			$from = (int) ( $s->stays[ $id ]['tank_id'] ?? 0 );
			$to   = tank_id( $s, array( 512, 521, 621, 111 )[ mt_rand( 0, 3 ) ] );
			if ( $from > 0 && $from !== $to ) {
				$s->record_event( $id, array( 'type' => 'move', 'from_tank_id' => $from, 'to_tank_id' => $to, 'event_at' => Store::site_noon_utc( $today ) ), $today, $settings );
			}
		}
	}
	return $s;
}
