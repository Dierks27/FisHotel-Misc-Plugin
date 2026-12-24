<?php
/**
 * On the shelf, the look ahead — PURE (0.46.40): what the quarantines
 * running now still need, "6 more tests", "25.5 g more".
 *
 * It is not a rate and not an estimate. It draws tomorrow's To do, and the
 * day after's, with the plugin's own code — Missed::room() (how the
 * medication runs stand, moved or started over, planned extras, the steps
 * each group runs that day), then Todo::build() (each step once per water)
 * — with everything that is asked taken as done on its day, until nothing
 * is asked any more. What those lists ask is what is needed; so it agrees
 * with what To do will show, day by day, because it IS what To do shows.
 *
 * Counted: every open copper test (one reading per water and day, however
 * many batches ask for it) and, per open dose line, each medication's
 * suggested amount for that water (Dose::step_dose(), the line's own sum).
 * Today's lines count while they are open. Fish that wait for a later QT
 * start count (their days are known); a group held because no copper went
 * in on its QT start day does not (nobody knows when it starts — To do
 * asks nothing of it either).
 *
 * Left out (null) rather than guessed: a medication dosed to a level (the
 * amount depends on the reading of the day), typed or without a rate, a
 * water whose gallons are not known, two different amounts of it asked in
 * one water on one day, a step that repeats with no last day, and the
 * medications of a step that only says "the combo" (Shelf::redosed())
 * while one is still to come. The part that is known is handed on beside it
 * ('least'): it decides whether there is enough, never what is said.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Shelf_Need
 */
class Shelf_Need {

	/**
	 * The most days looked ahead (a schedule has at most 120 days, a QT
	 * start lies at most a few weeks ahead). A room that still asks for
	 * something then is not told.
	 */
	const DAYS = 240;

	/**
	 * What is still needed from today on.
	 *
	 * @param array    $seen      What the room was read from (Store::room_seen()): tanks, buildings, stays, rows (today's
	 *                            log rows), history (missed_history()).
	 * @param string   $today     Site date.
	 * @param array    $settings  Settings.
	 * @param array    $protocols Settings::protocols().
	 * @param bool     $tests     Whether the copper tests are asked for.
	 * @param string[] $wanted    The medications asked for (keys).
	 * @param array    $meds      key => medication.
	 * @param bool     $each      Every group on its own (the tests' check of alike()); false = one of each kind.
	 * @return array{copper_tests: int|null, meds: array<string, float|null>, least: array<string, float>, days: array<string, array>}
	 *         meds and least in each medication's own unit; days: date => [ water => [ 'copper_tests' => 1, key => amount ] ] (what each day's list asks).
	 */
	public static function look( array $seen, $today, array $settings, array $protocols, $tests, array $wanted, array $meds, $each = false ) {
		$wanted = array_values( array_unique( array_map( 'strval', $wanted ) ) );
		$none   = array(
			'copper_tests' => null,
			'meds'  => array_fill_keys( $wanted, null ),
			'least' => array(),
			'days'  => array(),
		);
		if ( ! Replay::is_date( $today ) || ! isset( $protocols['templates'] ) ) {
			return $none;
		}
		$tanks     = (array) ( $seen['tanks'] ?? array() );
		$buildings = (array) ( $seen['buildings'] ?? array() );
		$history   = (array) ( $seen['history'] ?? array() );
		$by_id     = array();
		foreach ( $tanks as $tank ) {
			$by_id[ (int) $tank['id'] ] = $tank;
		}
		$by_building = array();
		foreach ( $buildings as $building ) {
			$by_building[ (int) $building['id'] ] = $building;
		}

		list( $stays, $others ) = $each ? array( (array) ( $seen['stays'] ?? array() ), array() ) : self::alike( (array) ( $seen['stays'] ?? array() ), (array) ( $history['events'] ?? array() ), $by_id );
		$others                 = array_merge( (array) ( $history['others'] ?? array() ), $others );
		$early                  = (array) ( $history['early'] ?? array() ); // Fish not checked in yet whose QT runs (0.46.42): they need theirs too.

		$unknown = array(); // 'copper_tests' or a medication key => true: cannot be told exactly.
		$last    = array(); // Stay id => its schedule's last day number.
		$reach   = '';      // The last day anything is asked, as far as is known.
		foreach ( $early ? array_merge( $stays, $early ) : $stays as $stay ) {
			$tank = $by_id[ (int) ( $stay['tank_id'] ?? 0 ) ] ?? null;
			if ( ! $tank || (int) ( $stay['qty_live'] ?? 0 ) <= 0 || Layout::is_slot( $tank ) ) {
				continue;
			}
			$steps                     = Protocol::resolve( Protocol::steps_for( $by_building[ (int) $tank['building_id'] ] ?? array(), $protocols ), self::start_of( $stay ) ); // On this group's own days.
			$last[ (int) $stay['id'] ] = self::last_day( $steps, (string) ( $tank['building']['area'] ?? '' ), $meds, $unknown );
			$reach                     = self::later( $reach, self::day_at( self::start_of( $stay ), $last[ (int) $stay['id'] ] ) );
		}
		foreach ( $tanks as $tank ) {
			if ( Layout::is_slot( $tank ) && ! empty( $tank['setup'] ) ) {
				$end   = self::last_day( Protocol::resolve( (array) ( $tank['setup']['steps'] ?? array() ), (string) ( $tank['setup']['start_date'] ?? '' ) ), '', $meds, $unknown );
				$reach = self::later( $reach, self::day_at( (string) ( $tank['setup']['start_date'] ?? '' ), $end ) );
			}
		}

		// Past the plan's last day today is drawn all the same: a run that moved or started over still asks then, and only
		// its day's read (reach_of(), in the loop) says how far it goes.
		$reach = '' !== $reach ? self::later( $reach, (string) $today ) : '';

		$rows   = (array) ( $seen['rows'] ?? array() );
		$logs   = (array) ( $history['logs'] ?? array() );
		$target = isset( $settings['copper_target'] ) && is_numeric( $settings['copper_target'] ) ? (float) $settings['copper_target'] : 2.5;
		$total  = array( 'copper_tests' => 0 ) + array_fill_keys( $wanted, 0.0 );
		$days   = array();
		$id     = 0;
		$date   = (string) $today;
		for ( $n = 0; '' !== $reach && strcmp( $date, $reach ) <= 0; $n++ ) {
			if ( $n >= self::DAYS ) {
				return $none;
			}
			$list   = self::list_of( $date, $tanks, $buildings, $stays, $others, $history, $logs, $rows, $settings, $protocols );
			$reach  = self::later( $reach, self::reach_of( (array) $list['missed'], $early ? array_merge( $stays, $early ) : $stays, $last ) );
			$asked  = array();
			$new    = array();
			foreach ( (array) $list['todo']['blocks'] as $block ) {
				$temp  = 'temp' === (string) $block['type'];
				$water = $temp ? 's' . (int) $block['setup_id'] : 'b' . (int) $block['building_id'];
				$place = array(
					'tank_id'     => $temp ? (int) $block['tank_id'] : 0,
					'building_id' => $temp ? null : (int) $block['building_id'],
					'setup_id'    => $temp ? (int) $block['setup_id'] : null,
				);
				$steps = $temp ? (array) ( $by_id[ $place['tank_id'] ]['setup']['steps'] ?? array() ) : Protocol::steps_for( $by_building[ $place['building_id'] ] ?? array(), $protocols );
				foreach ( (array) $block['items'] as $item ) {
					if ( ! empty( $item['done'] ) || 'feed' === (string) $item['kind'] ) {
						continue;
					}
					$test = Protocol::is_copper_test( $item );
					foreach ( $test ? array() : Shelf::redosed( (string) $item['label'], (string) $item['kind'], $steps, $meds ) as $med ) {
						$unknown[ $med ] = true; // "… then the combo": it goes in, and nothing says how much.
					}
					if ( $test ) {
						$asked[ $water ]['copper_tests'] = 1; // One reading a day in one water, whichever batch asks.
					} elseif ( 'dose' === (string) $item['kind'] ) {
						$mine = $temp ? Todo::setup_rows( $rows, $place['tank_id'], $place['setup_id'] ) : self::building_rows( $rows, $place['building_id'], $by_id );
						foreach ( Shelf::step_meds( (string) $item['label'], $meds ) as $med => $part ) {
							$med = (string) $med;
							if ( ! in_array( $med, $wanted, true ) || ( Todo::combo( (string) $item['label'] ) && Todo::part_dosed( $part, $mine ) ) ) {
								continue;
							}
							$step   = Dose::step_dose( $part, (float) $block['gallons'], $meds );
							$plan   = is_array( $step['plan'] ) ? $step['plan'] : array( 'state' => '' );
							$amount = 'ok' === (string) $plan['state'] ? Dose::convert( (float) $plan['amount'], (string) $plan['unit'], (string) $meds[ $med ]['unit'] ) : null;
							if ( null === $amount || ( isset( $asked[ $water ][ $med ] ) && abs( $asked[ $water ][ $med ] - $amount ) > 1e-6 ) ) {
								$unknown[ $med ] = true;
								continue;
							}
							$asked[ $water ][ $med ] = $amount;
						}
					}
					// Done on its day: a reading at the target, else the tick To do writes.
					$new[] = $place + array(
						'id'         => 1000000000 + ( ++$id ),
						'kind'       => $test ? 'copper' : (string) $item['kind'],
						'value'      => $test ? $target : null,
						'note'       => $test ? '' : Protocol::tick_key( (string) $item['label'] ),
						'logged_at'  => Store::site_noon_utc( $date ),
						'created_at' => Store::site_noon_utc( $date ),
					);
				}
			}
			foreach ( $asked as $water ) {
				foreach ( $water as $what => $amount ) {
					$total[ $what ] += $amount;
				}
			}
			if ( $asked ) {
				$days[ $date ] = $asked;
			}
			$logs = array_merge( $logs, $new );
			$rows = array(); // Tomorrow's log is empty.
			$date = Replay::add_days( $date, 1 );
		}

		$out = array(
			'copper_tests' => $tests && empty( $unknown['copper_tests'] ) ? (int) $total['copper_tests'] : null,
			'meds'  => array(),
			'least' => array(),
			'days'  => $days,
		);
		foreach ( $wanted as $med ) {
			$to_level            = 'per_gallon' !== (string) ( $meds[ $med ]['mode'] ?? '' ); // To a level, or typed: no amount can be told ahead.
			$out['meds'][ $med ] = $to_level || ! empty( $unknown[ $med ] ) ? null : round( $total[ $med ], 4 );
			$out['least'][ $med ] = round( $total[ $med ], 4 );
		}
		return $out;
	}

	/**
	 * One day's list, as Store::assemble_room() builds it, without what the
	 * need does not ask (the feeding, the last readings, the reservations).
	 *
	 * @param string  $date      The day.
	 * @param array[] $tanks     Tanks.
	 * @param array[] $buildings Buildings.
	 * @param array[] $stays     The groups looked at.
	 * @param array[] $others    Every other group (Missed::room() 'others').
	 * @param array   $history   missed_history() (empty = nothing in quarantine water).
	 * @param array[] $logs      The log, with what was taken as done.
	 * @param array[] $rows      That day's rows.
	 * @param array   $settings  Settings.
	 * @param array   $protocols Settings::protocols().
	 * @return array{todo: array, missed: array}
	 */
	private static function list_of( $date, array $tanks, array $buildings, array $stays, array $others, array $history, array $logs, array $rows, array $settings, array $protocols ) {
		$by_tank = array();
		foreach ( $stays as $stay ) {
			$by_tank[ (int) ( $stay['tank_id'] ?? 0 ) ][] = Store::stay_on( $stay, $date, $settings );
		}
		$early = array();
		foreach ( (array) ( $history['early'] ?? array() ) as $one ) {
			$early[] = Early_Qt::on( $one, $date );
		}
		foreach ( $tanks as $at => $tank ) {
			$tanks[ $at ]['occupants'] = $by_tank[ (int) $tank['id'] ] ?? array();
			$tanks[ $at ]['copper']    = null;
			$tanks[ $at ]['todo']      = array();
		}
		$missed = null;
		if ( $history ) {
			$missed = Missed::room(
				array(
					'buildings' => $buildings,
					'tanks'     => $tanks,
					'protocols' => $protocols,
					'settings'  => $settings,
					'option'    => (array) ( $history['option'] ?? array() ),
					'logs'      => $logs,
					'events'    => (array) ( $history['events'] ?? array() ),
					'others'    => $others,
					'early'     => $early,
					'today'     => (string) $date,
				)
			);
		}
		foreach ( $tanks as $at => $tank ) {
			if ( Layout::is_slot( $tank ) && ! empty( $tank['setup'] ) ) {
				$tanks[ $at ]['todo'] = Todo::temp_todo( (array) $tank['setup'], $tank['occupants'], $date, Todo::setup_rows( $rows, (int) $tank['id'], (int) ( $tank['setup']['id'] ?? 0 ) ), null !== $missed && isset( $missed['water_steps'][ 's' . (int) ( $tank['setup']['id'] ?? 0 ) ] ) ? $missed['water_steps'][ 's' . (int) $tank['setup']['id'] ] : null );
			}
		}
		return array(
			'todo'   => Todo::build( $buildings, $tanks, $protocols, $rows, $date, $settings, array(), $missed, $early ),
			'missed' => null !== $missed ? $missed : array(),
		);
	}

	/**
	 * One group of each kind, and the rest: a bag of forty groups that
	 * arrived together runs one schedule, so one of them is looked at and the
	 * others only stand beside it (whether a group came into a running
	 * quarantine reads where every other group stood). Alike = the same
	 * water, the same days and the same history day by day. Fish lost, sold
	 * or counted again are no difference while fish were left (steady()).
	 *
	 * @param array[] $stays  Open groups.
	 * @param array[] $events Store::clock_events().
	 * @param array   $by_id  Tanks by id.
	 * @return array{0: array[], 1: array[]}
	 */
	private static function alike( array $stays, array $events, array $by_id ) {
		$water = static function ( $tank_id, $setup_id = 0 ) use ( $by_id ) {
			return (int) $tank_id > 0 && isset( $by_id[ (int) $tank_id ] ) ? Missed::water_key( $by_id[ (int) $tank_id ], (int) $setup_id ) . ( Layout::is_slot( $by_id[ (int) $tank_id ] ) ? 't' . (int) $tank_id : '' ) : '';
		};
		$of    = array();
		$lives = array();
		foreach ( $events as $event ) {
			$of[ (int) $event['stay_id'] ][] = $event;
		}
		foreach ( $of as $id => $own ) {
			$lives[ $id ] = array( substr( (string) min( array_column( $own, 'created_at' ) ), 0, 13 ) ); // First known (Missed::first_known()).
			foreach ( self::steady( $own ) as $event ) {
				$lives[ $id ][] = array(
					$event['type'],
					(int) $event['qty'] > 0,
					$water( $event['from_tank_id'], $event['from_setup_id'] ),
					$water( $event['to_tank_id'], $event['to_setup_id'] ),
					$event['note'],
					substr( (string) $event['event_at'], 0, 13 ),
					substr( (string) $event['created_at'], 0, 13 ),
				);
			}
		}
		$seen  = array();
		$kept  = array();
		$other = array();
		foreach ( $stays as $stay ) {
			if ( (int) ( $stay['qty_live'] ?? 0 ) <= 0 ) {
				$other[] = $stay;
				continue;
			}
			$tank = $by_id[ (int) ( $stay['tank_id'] ?? 0 ) ] ?? null;
			$sign = md5(
				serialize(
					array(
						$water( $stay['tank_id'] ?? 0, $tank && ! empty( $tank['setup']['id'] ) ? $tank['setup']['id'] : 0 ),
						$tank ? (string) ( $tank['status'] ?? '' ) : '',
						$stay['stored_status'] ?? '',
						$stay['status'] ?? '',
						$stay['checkin_date'] ?? '',
						$stay['qt_start_date'] ?? '',
						$stay['qt_start_override'] ?? '',
						$stay['cleared_date'] ?? '',
						$stay['batch_order_ref'] ?? '',
						$lives[ (int) $stay['id'] ] ?? array(),
					)
				)
			);
			if ( isset( $seen[ $sign ] ) ) {
				$other[] = $stay;
				continue;
			}
			$seen[ $sign ] = true;
			$kept[]        = $stay;
		}
		return array( $kept, $other );
	}

	/**
	 * A group's events without the ones that move no step of it: fish lost,
	 * sold or counted again while at least one was left all along. How many
	 * there are decides nothing here; whether there were any does, and so
	 * does the number a split is taken from — a group that was ever empty,
	 * or was split, keeps every event.
	 *
	 * @param array[] $events One group's events.
	 * @return array[]
	 */
	private static function steady( array $events ) {
		$live = 0;
		$in   = false; // Whether it has arrived.
		$kept = array();
		foreach ( Replay::sort_events( $events ) as $event ) {
			$qty = null === $event['qty'] ? null : (int) $event['qty'];
			switch ( (string) $event['type'] ) {
				case 'arrival':
					$live += (int) $qty;
					$in    = $in || $qty > 0;
					break;
				case 'loss':
				case 'sold':
					$live -= null === $qty ? 1 : $qty;
					break;
				case 'count':
					$live = null !== $qty && $qty >= 0 ? $qty : $live;
					break;
				case 'move':
					if ( $qty ) {
						return $events;
					}
			}
			if ( $in ? $live <= 0 : $live > 0 ) {
				return $events; // Empty for a while — or fish in it before it arrived.
			}
			if ( ! in_array( (string) $event['type'], array( 'loss', 'sold', 'count' ), true ) || ! empty( $event['to_tank_id'] ) ) {
				$kept[] = $event;
			}
		}
		return $kept;
	}

	/**
	 * The rows of one building's water on a day.
	 *
	 * @param array[] $rows     Rows.
	 * @param int     $building Building id.
	 * @param array   $by_id    Tanks by id.
	 * @return array[]
	 */
	private static function building_rows( array $rows, $building, array $by_id ) {
		$out = array();
		foreach ( $rows as $row ) {
			if ( 'b' . (int) $building === Missed::row_water( $row, $by_id ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * The last day number a schedule asks a dose, a test or a water change
	 * on (0 = none). A dose or a copper test that repeats with no last day
	 * cannot be told: its medications, or the tests, are marked unknown.
	 *
	 * @param array[] $steps   Steps.
	 * @param string  $area    Area ('' = every step applies).
	 * @param array   $meds    key => medication.
	 * @param array   $unknown Marked here.
	 * @return int
	 */
	private static function last_day( array $steps, $area, array $meds, array &$unknown ) {
		$last = 0;
		foreach ( $steps as $step ) {
			if ( 'feed' === (string) ( $step['kind'] ?? '' ) || ! Protocol::applies( $step, (string) $area ) ) {
				continue;
			}
			$day   = (int) ( $step['day'] ?? 1 );
			$every = (int) ( $step['every'] ?? 0 );
			$until = isset( $step['until'] ) && null !== $step['until'] ? (int) $step['until'] : null;
			if ( $every > 0 && null === $until ) {
				foreach ( Shelf::redosed( (string) $step['label'], (string) $step['kind'], $steps, $meds ) as $med ) {
					$unknown[ $med ] = true;
				}
				if ( Protocol::is_copper_test( $step ) ) {
					$unknown['copper_tests'] = true;
				} elseif ( 'dose' === (string) $step['kind'] ) {
					foreach ( array_keys( Shelf::step_meds( (string) $step['label'], $meds ) ) as $med ) {
						$unknown[ (string) $med ] = true;
					}
				}
			}
			$last = max( $last, $day, $every > 0 && null !== $until ? $until : $day );
		}
		return $last;
	}

	/**
	 * The last day the runs and the moved finish days reach, as a day's read
	 * has them.
	 *
	 * @param array   $missed Missed::room().
	 * @param array[] $stays  The groups looked at.
	 * @param array   $last   Stay id => its schedule's last day number.
	 * @return string Y-m-d ('' = nothing).
	 */
	private static function reach_of( array $missed, array $stays, array $last ) {
		$reach = '';
		foreach ( $stays as $stay ) {
			$shift = (int) ( $missed['shift'][ (int) $stay['id'] ] ?? 0 );
			if ( $shift > 0 && isset( $last[ (int) $stay['id'] ] ) ) {
				$reach = self::later( $reach, self::day_at( self::start_of( $stay ), $last[ (int) $stay['id'] ] + $shift ) );
			}
		}
		foreach ( (array) ( $missed['waters'] ?? array() ) as $water ) {
			foreach ( (array) ( $water['courses'] ?? array() ) as $run ) {
				if ( ! empty( $run['kept'] ) ) {
					continue; // A run of water it stood in before: nothing is asked of it here.
				}
				foreach ( (array) ( $run['per_group'] ?? array() ) as $walk ) {
					$reach = self::later( $reach, (string) ( $walk['projected_last'] ?? '' ) );
					foreach ( (array) ( $walk['extras'] ?? array() ) as $extra ) {
						$reach = self::later( $reach, (string) ( $extra['date'] ?? '' ) );
					}
				}
			}
		}
		return $reach;
	}

	/**
	 * A group's day 1: its QT start, else the day it was received.
	 *
	 * @param array $stay Group.
	 * @return string
	 */
	private static function start_of( array $stay ) {
		return Replay::is_date( $stay['qt_start_date'] ?? '' ) ? (string) $stay['qt_start_date'] : (string) ( $stay['checkin_date'] ?? '' );
	}

	/**
	 * The date of a day number ('' when there is none).
	 *
	 * @param string $start Day 1.
	 * @param int    $day   Day number.
	 * @return string
	 */
	private static function day_at( $start, $day ) {
		return Replay::is_date( $start ) && (int) $day > 0 ? (string) Replay::add_days( (string) $start, (int) $day - 1 ) : '';
	}

	/**
	 * The later of two days ('' = none).
	 *
	 * @param string $a Y-m-d.
	 * @param string $b Y-m-d.
	 * @return string
	 */
	private static function later( $a, $b ) {
		return strcmp( (string) $b, (string) $a ) > 0 ? (string) $b : (string) $a;
	}
}
