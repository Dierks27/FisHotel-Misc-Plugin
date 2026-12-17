<?php
/**
 * Clean Room missed steps (0.46.39). Everything here is worked out fresh,
 * on every request, from what is already stored — the tank log, the
 * groups' events, the schedules and today's date —; nothing is cached and
 * there is no table of its own.
 *
 * This file holds the pure parts: where a group stood on each day (its
 * water timeline), the hidden marker an answer note carries, the option
 * with the fences (the first day judged), the copper start, the past-day
 * judging and the room-wide result every screen reads (room()).
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Missed
 */
class Missed {

	/* ============================================================== */
	/*  Where a group stood                                            */
	/* ============================================================== */

	/**
	 * The water key of a tank: 'b<building id>' for a building whose tanks
	 * share water, 's<setup id>' for a slot of the own-water building (the
	 * setup that stood there — a new setup is new water), '' when unknown.
	 *
	 * @param array $tank     Hydrated tank (building_id, own_water / building).
	 * @param int   $setup_id The slot's setup (0 = none known).
	 * @return string
	 */
	public static function water_key( array $tank, $setup_id = 0 ) {
		if ( Layout::is_slot( $tank ) ) {
			return (int) $setup_id > 0 ? 's' . (int) $setup_id : '';
		}
		$building = (int) ( $tank['building_id'] ?? 0 );
		return $building > 0 ? 'b' . $building : '';
	}

	/**
	 * Where a group stood, day by day: [[from_date, water_key], …], oldest
	 * first — one entry each time it came into other water. A move between
	 * two tanks of one building keeps the same water (no entry). The tank
	 * after each event is what Replay::state() says for the events up to
	 * it (the same code every screen uses, splits included); a move that was
	 * undone, and its undo, are left out (it never stood there).
	 *
	 * @param array                     $stay   The group (checkin_date, qt_start_date, tank_id).
	 * @param array[]                   $events Its events (any order; clock_events()).
	 * @param array[]                   $tanks  Hydrated tanks (id, building_id, own_water, setup).
	 * @param \DateTimeZone|string|null $tz     Site zone (null = Clean_Room::timezone()).
	 * @return array[] [ [ 'Y-m-d', 'b12' ], … ]
	 */
	public static function timeline( array $stay, array $events, array $tanks, $tz = null ) {
		$tz    = null === $tz ? Clean_Room::timezone() : $tz;
		$by_id = array();
		foreach ( $tanks as $tank ) {
			$by_id[ (int) ( $tank['id'] ?? 0 ) ] = $tank;
		}

		$undone = Replay::undone_ids( $events );
		$mine   = array();
		foreach ( Replay::sort_events( $events ) as $event ) {
			if ( isset( $stay['id'] ) && (int) ( $event['stay_id'] ?? $stay['id'] ) !== (int) $stay['id'] ) {
				continue;
			}
			if ( in_array( (int) ( $event['id'] ?? 0 ), $undone, true ) || 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) ) {
				continue;
			}
			$mine[] = $event;
		}

		$base = array( 'checkin_date' => $stay['checkin_date'] ?? null );
		$out  = array();
		$prev = null;
		$seen = array();
		foreach ( $mine as $at => $event ) {
			$seen[] = $event;
			if ( empty( $event['to_tank_id'] ) ) {
				continue;
			}
			$date  = Replay::event_day( $event, $tz );
			$state = Replay::state( $base, $seen, '' !== $date ? $date : (string) ( $stay['checkin_date'] ?? '' ), array( 'tz' => $tz ) );
			$tank  = (int) ( $state['tank_id'] ?? 0 );
			if ( $tank <= 0 || ! isset( $by_id[ $tank ] ) || '' === $date ) {
				continue;
			}
			$key = self::water_key( $by_id[ $tank ], Store::stay_setup( array( 'events' => $seen ), $tank ) );
			if ( '' === $key || $key === $prev ) {
				continue;
			}
			$out[] = array( $date, $key );
			$prev  = $key;
		}

		if ( ! $out ) {
			// No event says where it went in: where it is now, since it was received.
			$tank = (int) ( $stay['tank_id'] ?? 0 );
			$from = Replay::is_date( $stay['checkin_date'] ?? null ) ? (string) $stay['checkin_date'] : (string) ( $stay['qt_start_date'] ?? '' );
			if ( $tank > 0 && isset( $by_id[ $tank ] ) && Replay::is_date( $from ) ) {
				$setup = isset( $by_id[ $tank ]['setup']['id'] ) ? (int) $by_id[ $tank ]['setup']['id'] : 0;
				$key   = self::water_key( $by_id[ $tank ], $setup );
				if ( '' !== $key ) {
					$out[] = array( $from, $key );
				}
			}
		}
		return $out;
	}

	/**
	 * The water a group was in at the end of a day ('' = none yet).
	 *
	 * @param array[] $timeline timeline().
	 * @param string  $date     Y-m-d.
	 * @return string
	 */
	public static function water_on( array $timeline, $date ) {
		$key = '';
		foreach ( $timeline as $entry ) {
			if ( strcmp( (string) $entry[0], (string) $date ) > 0 ) {
				break;
			}
			$key = (string) $entry[1];
		}
		return $key;
	}

	/**
	 * Every water a group stood in during a day (it may have moved that
	 * day): the one it started the day in and each it came into that day.
	 *
	 * @param array[] $timeline timeline().
	 * @param string  $date     Y-m-d.
	 * @return string[]
	 */
	public static function waters_on( array $timeline, $date ) {
		$out   = array();
		$start = '';
		foreach ( $timeline as $entry ) {
			$cmp = strcmp( (string) $entry[0], (string) $date );
			if ( $cmp < 0 ) {
				$start = (string) $entry[1];
			} elseif ( 0 === $cmp ) {
				$out[] = (string) $entry[1];
			}
		}
		if ( '' !== $start ) {
			array_unshift( $out, $start );
		}
		return array_values( array_unique( $out ) );
	}
}
