<?php
/**
 * The QT runs before the count (0.46.42), the fish order's side: what the
 * order page's Save starts or changes, its row (Stop, Take back, Run the QT
 * now), "Start QT today" for a whole order, the QT start an answer under
 * Missed moves, and what Check in received fish takes over. Every one of
 * them writes tank-log notes and the index (Early_Qt) and nothing else.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

use FisHotel\Misc\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Class Early_Qt_Order
 */
class Early_Qt_Order {

	/* ============================================================== */
	/*  Reading an order                                               */
	/* ============================================================== */

	/**
	 * What starting or changing a run reads of an order: tanks (with their
	 * ids), its lines not counted yet, and the waters each names itself.
	 *
	 * @param object $store    Store.
	 * @param array  $order    The order with its lines.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{tanks: array[], by_id: array, lines: array[], named: array<int, array>, emptied: array}
	 */
	private static function facts( $store, array $order, $today, array $settings ) {
		$tanks   = (array) $store->tanks();
		$by_id   = array_column( $tanks, null, 'id' );
		$all     = (array) ( $order['lines'] ?? array() );
		$emptied = array_filter( array_column( $all, 'stay_id' ) ) ? Orders::emptied_lines( $store, $all, $today, $settings ) : array();
		$lines   = Early_Qt::waiting_lines( $all, $emptied );
		$plans   = Splits::plans( array_column( $lines, 'id' ) );
		$named   = array();
		foreach ( $lines as $line ) {
			$named[ (int) $line['id'] ] = Early_Qt::named_waters( $line, $plans, $by_id );
		}
		return array(
			'tanks'   => $tanks,
			'by_id'   => $by_id,
			'lines'   => $lines,
			'named'   => $named,
			'emptied' => $emptied,
		);
	}

	/**
	 * The waters an order's uncounted fish stand in (pure on facts()): each
	 * water a line names, and the ticked buildings while a line names none.
	 *
	 * @param array $facts  facts().
	 * @param int[] $ticked Building ids.
	 * @return array{set: array<string, bool>, none: int} water => ticked; none: lines with no water at all.
	 */
	private static function places( array $facts, array $ticked ) {
		$set   = array();
		$loose = 0;
		foreach ( $facts['named'] as $waters ) {
			$loose += $waters ? 0 : 1;
			foreach ( array_keys( $waters ) as $water ) {
				$set[ $water ] = false;
			}
		}
		foreach ( $loose > 0 ? $ticked : array() as $building ) {
			$set[ 'b' . (int) $building ] = true;
		}
		ksort( $set );
		return array(
			'set'  => $set,
			'none' => $loose > 0 && ! $ticked ? $loose : 0,
		);
	}

	/**
	 * The active Spa buildings (id => label).
	 *
	 * @param object $store Store.
	 * @return array<int, string>
	 */
	private static function spas( $store ) {
		$out = array();
		foreach ( Layout::sort_buildings( (array) $store->buildings() ) as $building ) {
			if ( 'spa' === (string) $building['area'] && 'offline' !== (string) $building['status'] ) {
				$out[ (int) $building['id'] ] = Layout::building_label( $building );
			}
		}
		return $out;
	}

	/**
	 * The Received day a run needs ('' = none yet).
	 *
	 * @param array $order Order.
	 * @return string
	 */
	private static function received( array $order ) {
		return Replay::is_date( $order['received_date'] ?? null ) ? (string) $order['received_date'] : '';
	}

	/* ============================================================== */
	/*  Writing the record                                             */
	/* ============================================================== */

	/**
	 * One press: a note on each water it is about, all of them or none, and
	 * the index. The caller holds the lock and read $gen under it.
	 *
	 * @param object $store    Store.
	 * @param int    $order_id Order.
	 * @param array  $notes    water => its sentence.
	 * @param string $marker   Early_Qt::marker().
	 * @param array  $tanks    Tanks.
	 * @param array  $base     actor_id, source.
	 * @return bool
	 */
	private static function write( $store, $order_id, array $notes, $marker, array $tanks, array $base ) {
		$rows = array();
		foreach ( $notes as $water => $text ) {
			foreach ( $tanks as $tank ) {
				if ( Missed::tank_water( $tank ) === (string) $water ) {
					$rows[] = array( Layout::is_slot( $tank ) ? (int) $tank['id'] : 0, (int) $tank['building_id'], (string) $text );
					break;
				}
			}
		}
		if ( ! $rows ) {
			// Every water of it is gone (a temporary tank taken down): the press is kept on the first Spa building.
			$spas = self::spas( $store );
			if ( ! $spas ) {
				return false;
			}
			$rows[] = array( 0, (int) key( $spas ), (string) reset( $notes ) );
		}
		$ids = array();
		$all = static function () use ( $store, $rows, $marker, $base, &$ids ) {
			foreach ( $rows as $row ) {
				$log = array_merge(
					array(
						'kind'  => 'note',
						'value' => null,
						'note'  => $row[2] . $marker,
					),
					$base
				);
				$id  = $row[0] > 0 ? $store->log_tank( $row[0], $log ) : $store->log_building( $row[1], $log );
				if ( ! $id ) {
					return false;
				}
				$ids[] = (int) $id;
			}
			return true;
		};
		if ( ! ( method_exists( $store, 'all_or_none' ) ? $store->all_or_none( $all ) : $all() ) ) {
			return false;
		}
		Early_Qt::keep_index( $order_id, array_merge( Early_Qt::index()[ (int) $order_id ] ?? array(), $ids ) );
		return true;
	}

	/**
	 * Start or change an order's run: each water of $set (and each it leaves)
	 * gets its note.
	 *
	 * @param object     $store Store.
	 * @param array      $order The order with its lines.
	 * @param array      $set   water => { tick, qt }.
	 * @param array|null $state Its record now (Early_Qt::of(); null = none).
	 * @param array      $facts facts().
	 * @param array      $base  actor_id, source.
	 * @return bool
	 */
	private static function start( $store, array $order, array $set, $state, array $facts, array $base ) {
		$names = Early_Qt::names_text( array_values( array_unique( array_filter( array_map( 'strval', array_column( $facts['lines'], 'species' ) ), 'strlen' ) ) ) );
		$ref   = (string) $order['ref'];
		$notes = array();
		foreach ( $set as $water => $info ) {
			/* translators: 1: date, 2: fish order ref, 3: fish */
			$notes[ $water ] = sprintf( __( 'QT runs from %1$s for fish order %2$s — not checked in yet (%3$s)', 'fishotel-misc-plugin' ), Dates::us( $info['qt'] ), $ref, $names );
		}
		foreach ( null !== $state ? array_diff_key( $state['set'], $set ) : array() as $water => $info ) {
			/* translators: 1: fish order ref, 2: places */
			$notes[ $water ] = sprintf( __( 'Fish order %1$s, not checked in yet, is not here: its QT runs in %2$s', 'fishotel-misc-plugin' ), $ref, self::where( array_keys( $set ), $facts['tanks'] ) );
		}
		$marker = Early_Qt::marker( 'run', (int) $order['id'], ( null !== $state ? $state['gen'] : 0 ) + 1, self::received( $order ), $set );
		return self::write( $store, (int) $order['id'], $notes, $marker, $facts['tanks'], $base );
	}

	/**
	 * "Building 500 and Building 600".
	 *
	 * @param string[] $waters Water keys.
	 * @param array[]  $tanks  Tanks.
	 * @return string
	 */
	private static function where( array $waters, array $tanks ) {
		$labels = array();
		foreach ( $waters as $water ) {
			$labels[] = Early_Qt::water_label( (string) $water, $tanks );
		}
		$last = array_pop( $labels );
		/* translators: 1: places, 2: the last place */
		return $labels ? sprintf( __( '%1$s and %2$s', 'fishotel-misc-plugin' ), implode( ', ', $labels ), $last ) : (string) $last;
	}

	/**
	 * Run something under the lock every check-in and tie takes.
	 *
	 * @param object   $store Store.
	 * @param callable $do    Answers an array.
	 * @return array Its answer, or { error }.
	 */
	private static function locked( $store, $do ) {
		$lock = $store->lock( Tie::LOCK );
		if ( false === $lock ) {
			return array( 'error' => Tie::busy_text() );
		}
		try {
			return $do();
		} finally {
			if ( true === $lock ) {
				$store->unlock( Tie::LOCK );
			}
		}
	}

	/** What a write that did not go through says. */
	private static function failed_text() {
		return __( 'That could not be saved. Try again.', 'fishotel-misc-plugin' );
	}

	/** What a page drawn before another window changed the record is told. */
	private static function changed_text() {
		return __( 'The QT of this order was changed in another window: this page was reloaded.', 'fishotel-misc-plugin' );
	}

	/**
	 * "QT runs from Mon 01-04-27 for fish order 2027-A1 in Building 600 —
	 * not checked in yet. …"
	 *
	 * @param array   $order Order.
	 * @param array   $set   water => { qt }.
	 * @param array[] $tanks Tanks.
	 * @return string
	 */
	private static function started_text( array $order, array $set, array $tanks ) {
		/* translators: 1: "Mon 01-04-27", 2: fish order ref, 3: places */
		return sprintf( __( 'QT runs from %1$s for fish order %2$s in %3$s — not checked in yet. The To do asks for their steps from that day. Shop stock, prices and what customers read do not change until you check them in.', 'fishotel-misc-plugin' ), Qt_Start::day_words( Early_Qt::main_day( $set ) ), (string) $order['ref'], self::where( array_keys( $set ), $tanks ) );
	}

	/* ============================================================== */
	/*  The order page's Save                                          */
	/* ============================================================== */

	/**
	 * What the order page's Save does with the QT start (0.46.42): the
	 * choice is kept for the check-in exactly as before
	 * (Qt_Start::save_pending()); and a day kept for an order that has fish
	 * not counted yet, a Received day and a water for each of them, starts
	 * their QT from that day. A Save of an order whose QT runs changes its
	 * day or its buildings when those were changed on the page. Never by a
	 * Save that goes first for Check in received fish, Tie or Correct the
	 * fish; never for a day kept before and saved again with nothing about
	 * it changed (a day of before this update has its own button).
	 *
	 * @param object   $store    Store.
	 * @param int      $order_id Order (0 = a new one: nothing).
	 * @param array    $raw      The Save's post: qt_late_*, early_where_save, early_where[], early_gen, then.
	 * @param array    $before   The order with its lines as stored before this Save.
	 * @param string   $today    Site date.
	 * @param callable $exists   Qt_Start::save_pending()'s.
	 * @param int      $actor_id Who.
	 * @return array{state: string, day: string, text: string, early: string} save_pending()'s, and early: '' | 'started' (good news:
	 *         the page reloads on it) | 'note' (a warning beside "saved").
	 */
	public static function save( $store, $order_id, array $raw, array $before, $today, $exists, $actor_id ) {
		$order   = (int) $order_id > 0 ? $store->order( (int) $order_id ) : null;
		$then    = isset( $raw['then'] ) && is_scalar( $raw['then'] ) && in_array( (string) $raw['then'], array( 'checkin', 'tie', 'identify' ), true );
		$settled = static function ( $state, $day = '', $text = '', $early = '' ) {
			return array(
				'state' => $state,
				'day'   => $day,
				'text'  => $text,
				'early' => $early,
			);
		};
		$received = null !== $order ? self::received( $order ) : '';
		$state    = null !== $order ? Early_Qt::of( $store, (int) $order_id ) : null;
		$was      = Qt_Start::pending_day( (int) $order_id );
		$posted   = ! empty( $raw['qt_late_save'] ) && is_scalar( $raw['qt_late_save'] );

		if ( null !== $state && $state['run'] ) {
			return ! $posted || $then ? $settled( $posted ? 'kept' : '', Early_Qt::main_day( $state['set'] ) ) : self::locked_save(
				$store,
				$settled,
				static function () use ( $store, $order, $raw, $today, $actor_id, $settled ) {
					return self::save_running( $store, $order, $raw, $today, $actor_id, $settled );
				}
			);
		}

		$kept = Qt_Start::save_pending( (int) $order_id, $raw, '' !== $received ? $received : (string) $today, $today, $exists ) + array( 'early' => '' );
		if ( 'kept' !== $kept['state'] || $then || null === $order || 'closed' === (string) $order['status'] ) {
			return $kept;
		}
		$settings = Settings::get();
		$facts    = self::facts( $store, $order, $today, $settings );
		if ( ! $facts['lines'] ) {
			return $kept; // Every fish is counted: the check-in, or its card, does the rest.
		}
		$ticked = self::ticked_of( $store, $raw, $order );
		$drawn  = self::ids( $raw['early_where_drawn'] ?? '' );
		$old    = self::places( self::facts( $store, $before, $today, $settings ), $ticked );
		$places = self::places( $facts, $ticked );
		$fresh  = $was !== $kept['day'] || self::received( $before ) !== $received || (int) ( $before['building_id'] ?? 0 ) !== (int) ( $order['building_id'] ?? 0 )
			|| $old !== $places || array_column( (array) ( $before['lines'] ?? array() ), 'tank_id', 'id' ) !== array_column( (array) $order['lines'], 'tank_id', 'id' ) || ( ! empty( $raw['early_where_save'] ) && $drawn !== $ticked );
		if ( '' === $received ) {
			$kept['text'] .= ' ' . __( 'To run the QT before the fish are checked in, type the Received date and Save again.', 'fishotel-misc-plugin' );
			$kept['early'] = 'note'; // It stays on the page: something is still to do.
			return $kept;
		}
		if ( $places['none'] > 0 ) {
			/* translators: %d: order lines */
			$kept['text'] .= ' ' . sprintf( _n( 'To run the QT before the fish are checked in, tick the building they are in (or choose a Tank on each line) and Save again: %d line has no water.', 'To run the QT before the fish are checked in, tick the building they are in (or choose a Tank on each line) and Save again: %d lines have no water.', $places['none'], 'fishotel-misc-plugin' ), $places['none'] );
			$kept['early'] = 'note'; // It stays on the page: something is still to do.
			return $kept;
		}
		if ( ! $fresh ) {
			return $kept;
		}
		return self::locked_save(
			$store,
			$settled,
			static function () use ( $store, $order, $places, $kept, $facts, $actor_id, $settled ) {
				$set = array();
				foreach ( $places['set'] as $water => $tick ) {
					$set[ $water ] = array(
						'tick' => $tick,
						'qt'   => $kept['day'],
					);
				}
				$state = Early_Qt::of( $store, (int) $order['id'] );
				if ( null !== $state && $state['run'] ) {
					return $settled( 'changed', $kept['day'], self::changed_text() ); // Another window started it meanwhile.
				}
				if ( ! self::start( $store, $order, $set, $state, $facts, self::base( $actor_id ) ) ) {
					return array_merge( $kept, array( 'text' => $kept['text'] . ' ' . self::failed_text() ) );
				}
				return $settled( 'kept', $kept['day'], self::started_text( $order, $set, $facts['tanks'] ), 'started' );
			}
		);
	}

	/**
	 * A Save's early part under the lock, its refusal as a Save says one.
	 *
	 * @param object   $store   Store.
	 * @param callable $settled save()'s.
	 * @param callable $do      The work.
	 * @return array
	 */
	private static function locked_save( $store, $settled, $do ) {
		$out = self::locked( $store, $do );
		return isset( $out['error'] ) ? $settled( 'not_kept', '', (string) $out['error'], 'note' ) : $out;
	}

	/**
	 * save() of an order whose QT runs.
	 *
	 * @param object   $store    Store.
	 * @param array    $order    The order as saved.
	 * @param array    $raw      The post.
	 * @param string   $today    Site date.
	 * @param int      $actor_id Who.
	 * @param callable $settled  save()'s.
	 * @return array
	 */
	private static function save_running( $store, array $order, array $raw, $today, $actor_id, $settled ) {
		$state = Early_Qt::of( $store, (int) $order['id'] );
		$gen   = isset( $raw['early_gen'] ) && is_scalar( $raw['early_gen'] ) ? (int) $raw['early_gen'] : 0;
		if ( null === $state || ! $state['run'] || $gen !== $state['gen'] ) {
			return $settled( 'changed', '', self::changed_text() ); // The page did not know of it.
		}
		$main = Early_Qt::main_day( $state['set'] );
		if ( ! isset( $raw['qt_late_tick'] ) || ! is_scalar( $raw['qt_late_tick'] ) || '1' !== (string) $raw['qt_late_tick'] ) {
			return $settled( 'changed', $main, __( 'The QT of this order is running. Press Stop on the QT row to stop it.', 'fishotel-misc-plugin' ) );
		}
		$typed = isset( $raw['qt_late_day'] ) && is_scalar( $raw['qt_late_day'] ) ? Dates::field( sanitize_text_field( (string) $raw['qt_late_day'] ) ) : '';
		$day   = $typed !== $main ? $typed : '';
		if ( $typed !== $main || strcmp( $main, self::received( $order ) ) < 0 ) {
			// The day as typed, or the day it runs on against a Received day changed on this Save.
			$check = Replay::is_date( $typed ) ? Replay::qt_start_check( $typed, null, self::received( $order ), $today, 'in_qt' ) : '';
			if ( ! in_array( $check, array( 'ok', 'same' ), true ) ) {
				/* translators: %s: why */
				return $settled( 'not_kept', $main, sprintf( __( 'The QT start of these fish was not changed: %s', 'fishotel-misc-plugin' ), Qt_Start::refusal( $check, self::received( $order ) ) ), 'note' );
			}
		}
		$facts = self::facts( $store, $order, $today, Settings::get() );
		if ( ! $facts['lines'] ) {
			return $settled( 'kept', $main );
		}
		$posted = ! empty( $raw['early_where_save'] );
		$now    = array_map( 'intval', array_map( static function ( $water ) { return substr( $water, 1 ); }, array_keys( array_filter( $state['set'], static function ( $info ) { return $info['tick']; } ) ) ) );
		$ticked = $posted ? self::ticked_of( $store, $raw, $order ) : $now;
		$gone   = ! array_filter(
			array_keys( $state['set'] ),
			static function ( $water ) use ( $facts ) {
				foreach ( $facts['tanks'] as $tank ) {
					if ( Missed::tank_water( $tank ) === (string) $water ) {
						return true;
					}
				}
				return false;
			}
		);
		$started = ! $gone && strcmp( $main, (string) $today ) <= 0;
		$notes   = array();
		foreach ( $facts['lines'] as $line ) {
			// Once it runs, a tank typed on a line never moves it by itself: the buildings are ticked, or the check-in says so.
			foreach ( $started ? $facts['named'][ (int) $line['id'] ] : array() as $water => $tanks ) {
				if ( ! isset( $state['set'][ $water ] ) && ! ( 'b' === $water[0] && in_array( (int) substr( $water, 1 ), $ticked, true ) ) ) {
					unset( $facts['named'][ (int) $line['id'] ][ $water ] );
					$notes[] = self::elsewhere_text( (string) $line['species'], $facts['by_id'][ $tanks[0] ], $water, $state['set'], $facts['tanks'] ) . ' ' . __( 'If they stood there all along, tick that building and Save.', 'fishotel-misc-plugin' );
				}
			}
		}
		$places = self::places( $facts, $ticked );
		if ( $places['none'] > 0 && ( $now || $gone ) ) {
			return $settled( 'not_kept', $main, __( 'The QT of this order runs, and no building is ticked: tick where these fish are, or press Stop on the QT row.', 'fishotel-misc-plugin' ), 'note' );
		}
		$set = array();
		foreach ( $places['none'] > 0 ? array_fill_keys( array_keys( $state['set'] ), false ) + $places['set'] : $places['set'] as $water => $tick ) {
			$set[ $water ] = array(
				'tick' => $tick,
				'qt'   => '' !== $day ? $day : ( $state['set'][ $water ]['qt'] ?? $main ),
			);
		}
		ksort( $set );
		$same = array_map(
			static function ( $info ) {
				return array(
					'tick' => $info['tick'],
					'qt'   => $info['qt'],
				);
			},
			$state['set']
		);
		ksort( $same );
		$note = implode( ' ', $notes );
		if ( $set === $same ) {
			return $settled( 'kept', $main, $note, '' !== $note ? 'note' : '' );
		}
		if ( ! self::start( $store, $order, $set, $state, $facts, self::base( $actor_id ) ) ) {
			return $settled( 'not_kept', $main, self::failed_text(), 'note' );
		}
		Qt_Start::keep_pending( (int) $order['id'], Early_Qt::main_day( $set ) );
		$text = self::started_text( $order, $set, $facts['tanks'] );
		if ( '' !== $day && strcmp( min( $day, $main ), (string) $today ) < 0 ) {
			$text .= ' ' . __( 'The days already gone are judged on the new day.', 'fishotel-misc-plugin' );
		}
		$new = array_keys( array_diff_key( $set, $same ) );
		if ( $new && ( $started || $gone ) ) {
			/* translators: 1: places, 2: date */
			$text .= ' ' . sprintf( __( 'Read as in %1$s since Received %2$s. If they moved today, check them in first and then move them.', 'fishotel-misc-plugin' ), self::where( $new, $facts['tanks'] ), Dates::us( self::received( $order ) ) );
		}
		return $settled( 'kept', Early_Qt::main_day( $set ), trim( $text . ' ' . $note ), 'started' );
	}

	/**
	 * "Test Goby (Tank 702) is in Building 700, but its QT has run in
	 * Building 600 since 01-04-27."
	 *
	 * @param string  $species Fish.
	 * @param array   $tank    The tank.
	 * @param string  $water   Its water.
	 * @param array   $set     The record's waters.
	 * @param array[] $tanks   Tanks.
	 * @return string
	 */
	private static function elsewhere_text( $species, array $tank, $water, array $set, array $tanks ) {
		/* translators: 1: fish, 2: tank, 3: building, 4: places, 5: date */
		return sprintf( __( '%1$s (%2$s) is in %3$s, but its QT has run in %4$s since %5$s.', 'fishotel-misc-plugin' ), $species, Layout::tank_label( $tank ), Early_Qt::water_label( $water, $tanks ), self::where( array_keys( $set ), $tanks ), Dates::us( Early_Qt::main_day( $set ) ) );
	}

	/**
	 * The buildings ticked under "Where these fish are" — the boxes as
	 * posted, else the order's own Spa building.
	 *
	 * @param object $store Store.
	 * @param array  $raw   The post.
	 * @param array  $order The order as saved.
	 * @return int[] Active Spa buildings, sorted.
	 */
	private static function ticked_of( $store, array $raw, array $order ) {
		$ids = ! empty( $raw['early_where_save'] ) ? self::ids( $raw['early_where'] ?? array() ) : array( (int) ( $order['building_id'] ?? 0 ) );
		$ids = array_values( array_intersect( $ids, array_keys( self::spas( $store ) ) ) );
		sort( $ids );
		return $ids;
	}

	/**
	 * Building ids as posted (an array, or "12,14").
	 *
	 * @param mixed $raw Posted.
	 * @return int[]
	 */
	private static function ids( $raw ) {
		$raw = is_array( $raw ) ? array_filter( $raw, 'is_scalar' ) : ( is_scalar( $raw ) ? explode( ',', (string) $raw ) : array() );
		$out = array_values( array_unique( array_filter( array_map( 'intval', $raw ) ) ) );
		sort( $out );
		return $out;
	}

	/**
	 * Who writes, on a log row.
	 *
	 * @param int $actor_id Who.
	 * @return array{actor_id: int, source: string}
	 */
	private static function base( $actor_id ) {
		return array(
			'actor_id' => (int) $actor_id,
			'source'   => 'order',
		);
	}

	/* ============================================================== */
	/*  The row's buttons, and Start QT today                          */
	/* ============================================================== */

	/**
	 * A press on the order page's QT row (the testable half; the caller has
	 * checked the capability and the nonce): early_run — the day a Save kept
	 * before this update, run now; early_stop; early_back — take the last
	 * press back. A page drawn before another press is refused (early_gen).
	 *
	 * @param object $store    Store.
	 * @param array  $order    The order (read again under the lock).
	 * @param string $op       early_run | early_stop | early_back.
	 * @param array  $raw      early_gen, early_where_save, early_where[].
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @param int    $actor_id Who.
	 * @return array message — or error (reload: the page is out of date).
	 */
	public static function press( $store, array $order, $op, array $raw, $today, array $settings, $actor_id ) {
		return self::locked(
			$store,
			static function () use ( $store, $order, $op, $raw, $today, $settings, $actor_id ) {
				$order = $store->order( (int) $order['id'] );
				$state = null !== $order ? Early_Qt::of( $store, (int) $order['id'] ) : null;
				$gen   = isset( $raw['early_gen'] ) && is_scalar( $raw['early_gen'] ) ? (int) $raw['early_gen'] : 0;
				if ( null === $order || $gen !== ( null !== $state ? $state['gen'] : 0 ) ) {
					return array(
						'error'  => self::changed_text(),
						'reload' => true,
					);
				}
				$base = self::base( $actor_id );
				if ( 'early_run' === $op ) {
					return self::press_run( $store, $order, $state, $raw, $today, $settings, $base );
				}
				if ( null === $state ) {
					return array( 'error' => __( 'No QT runs for this order.', 'fishotel-misc-plugin' ) );
				}
				$facts = self::facts( $store, $order, $today, $settings );
				if ( 'early_stop' === $op ) {
					if ( ! $state['run'] ) {
						return array( 'error' => __( 'No QT runs for this order.', 'fishotel-misc-plugin' ) );
					}
					/* translators: %s: fish order ref */
					$text = sprintf( __( 'QT stopped for fish order %s — not checked in yet', 'fishotel-misc-plugin' ), (string) $order['ref'] );
					return self::write( $store, (int) $order['id'], array_fill_keys( array_keys( $state['set'] ), $text ), Early_Qt::marker( 'stop', (int) $order['id'], $state['gen'] + 1 ), $facts['tanks'], $base )
						/* translators: %s: fish order ref */
						? array( 'message' => sprintf( __( 'QT stopped for fish order %s. To do asks nothing more for these fish until you start it again or check them in. What was logged stays in History.', 'fishotel-misc-plugin' ), (string) $order['ref'] ) )
						: array( 'error' => self::failed_text() );
				}
				if ( 'early_back' !== $op || 'off' === $state['last']['verb'] ) {
					return array( 'error' => __( 'Nothing to take back.', 'fishotel-misc-plugin' ) );
				}
				if ( 'run' === $state['last']['verb'] && self::counted( $order, $facts['emptied'] ) ) {
					return array( 'error' => __( 'Some of these fish were checked in since: change the QT start on the QT start card instead.', 'fishotel-misc-plugin' ) );
				}
				$waters = $state['set'] ? $state['set'] : self::last_set( $store, (int) $order['id'] );
				/* translators: 1: fish order ref */
				$text   = 'stop' === $state['last']['verb'] ? sprintf( __( 'Stop taken back: the QT of fish order %s runs again — not checked in yet', 'fishotel-misc-plugin' ), (string) $order['ref'] ) : sprintf( __( 'QT start taken back for fish order %s — not checked in yet', 'fishotel-misc-plugin' ), (string) $order['ref'] );
				if ( ! self::write( $store, (int) $order['id'], array_fill_keys( array_keys( $waters ), $text ), Early_Qt::marker( 'off', (int) $order['id'], $state['gen'] + 1, '', array(), $state['last']['gen'] ), $facts['tanks'], $base ) ) {
					return array( 'error' => self::failed_text() );
				}
				$now = Early_Qt::of( $store, (int) $order['id'] );
				if ( null !== $now && $now['run'] ) {
					Qt_Start::keep_pending( (int) $order['id'], Early_Qt::main_day( $now['set'] ) );
					return array( 'message' => __( 'Taken back.', 'fishotel-misc-plugin' ) . ' ' . self::started_text( $order, $now['set'], $facts['tanks'] ) );
				}
				return array( 'message' => __( 'Taken back: the QT of these fish does not run before they are checked in.', 'fishotel-misc-plugin' ) );
			}
		);
	}

	/**
	 * "Run the QT from … now": the day a Save kept, started.
	 *
	 * @param object     $store    Store.
	 * @param array      $order    Order.
	 * @param array|null $state    Its record.
	 * @param array      $raw      The post.
	 * @param string     $today    Site date.
	 * @param array      $settings Settings.
	 * @param array      $base     actor_id, source.
	 * @return array
	 */
	private static function press_run( $store, array $order, $state, array $raw, $today, array $settings, array $base ) {
		if ( null !== $state && $state['run'] ) {
			return array(
				'error'  => self::changed_text(),
				'reload' => true,
			);
		}
		$day   = Qt_Start::pending_day( (int) $order['id'] );
		$check = '' !== $day ? Qt_Start::checkin_day( $day, '' !== self::received( $order ) ? self::received( $order ) : (string) $today, $today )['error'] : Qt_Start::refusal( '' );
		if ( '' !== $check ) {
			return array( 'error' => $check );
		}
		if ( '' === self::received( $order ) ) {
			return array( 'error' => __( 'Type the Received date and Save first.', 'fishotel-misc-plugin' ) );
		}
		$facts  = self::facts( $store, $order, $today, $settings );
		$places = self::places( $facts, self::ticked_of( $store, $raw, $order ) );
		if ( ! $facts['lines'] || 'closed' === (string) $order['status'] ) {
			return array( 'error' => __( 'Every fish of this order is checked in.', 'fishotel-misc-plugin' ) );
		}
		if ( $places['none'] > 0 ) {
			return array( 'error' => __( 'Tick the building these fish are in first (or choose a Tank on each line and Save).', 'fishotel-misc-plugin' ) );
		}
		$set = array();
		foreach ( $places['set'] as $water => $tick ) {
			$set[ $water ] = array(
				'tick' => $tick,
				'qt'   => $day,
			);
		}
		return self::start( $store, $order, $set, $state, $facts, $base ) ? array( 'message' => self::started_text( $order, $set, $facts['tanks'] ) ) : array( 'error' => self::failed_text() );
	}

	/**
	 * Whether a fish of an order is checked in (a line whose group an Undo
	 * emptied is not).
	 *
	 * @param array $order   Order with its lines.
	 * @param array $emptied Orders::emptied_lines().
	 * @return bool
	 */
	private static function counted( array $order, array $emptied ) {
		foreach ( (array) $order['lines'] as $line ) {
			if ( ! empty( $line['stay_id'] ) && ! isset( $emptied[ (int) $line['id'] ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The waters of the last run of an order that is stopped.
	 *
	 * @param object $store    Store.
	 * @param int    $order_id Order.
	 * @return array
	 */
	private static function last_set( $store, $order_id ) {
		$set = array();
		foreach ( (array) $store->early_rows( Early_Qt::index()[ (int) $order_id ] ?? array() ) as $row ) {
			$mark = Early_Qt::parse( (string) ( $row['note'] ?? '' ) );
			$set  = null !== $mark && 'run' === $mark['verb'] ? $mark['set'] : $set;
		}
		return $set;
	}

	/**
	 * Move the QT start of an order's uncounted fish — in some of its
	 * waters, or in all: "Start QT today", an answer to "QT not started",
	 * the QT start card of an order partly checked in. A new press of the
	 * record; the choice kept for the check-in follows.
	 *
	 * @param object        $store    Store.
	 * @param int           $order_id Order.
	 * @param string        $day      Y-m-d ('' = its Received day).
	 * @param string[]|null $waters   Water keys (null = all).
	 * @param array         $base     actor_id, source.
	 * @param string        $today    Site date.
	 * @param array         $settings Settings.
	 * @param int|null      $max_late Replay::qt_start_check()'s (null = no limit, an answer).
	 * @param bool          $write    false = only the check.
	 * @return array{error: string, same: bool, received: string, ref: string}
	 */
	public static function set_day( $store, $order_id, $day, $waters, array $base, $today, array $settings, $max_late = Replay::QT_START_MAX_LATE, $write = true ) {
		$out   = array(
			'error'    => '',
			'same'     => true,
			'received' => '',
			'ref'      => '',
		);
		$order = $store->order( (int) $order_id );
		$state = null !== $order ? Early_Qt::of( $store, (int) $order_id ) : null;
		if ( null === $state || ! $state['run'] ) {
			return array_merge( $out, array( 'error' => __( 'That is no longer open — the list was redrawn.', 'fishotel-misc-plugin' ) ) );
		}
		$out['ref']      = (string) $order['ref'];
		$out['received'] = '' !== self::received( $order ) ? self::received( $order ) : $state['received'];
		$day             = '' === (string) $day ? $out['received'] : (string) $day;
		$check           = Replay::qt_start_check( $day, null, $out['received'], $today, 'in_qt', $max_late );
		if ( ! in_array( $check, array( 'ok', 'same' ), true ) ) {
			return array_merge( $out, array( 'error' => Qt_Start::refusal( $check, $out['received'] ) ) );
		}
		$set = array();
		foreach ( $state['set'] as $water => $info ) {
			$mine          = null === $waters || in_array( (string) $water, array_map( 'strval', $waters ), true );
			$set[ $water ] = array(
				'tick' => $info['tick'],
				'qt'   => $mine ? $day : $info['qt'],
			);
			$out['same']   = $out['same'] && $set[ $water ]['qt'] === $info['qt'];
		}
		if ( ! $write || $out['same'] ) {
			return $out;
		}
		if ( ! self::start( $store, $order, $set, $state, self::facts( $store, $order, $today, $settings ), $base ) ) {
			return array_merge( $out, array( 'error' => self::failed_text() ) );
		}
		Qt_Start::keep_pending( (int) $order_id, Early_Qt::main_day( $set ) );
		return $out;
	}

	/**
	 * "Start QT today" for a whole order not checked in yet (To do, the
	 * phone's list).
	 *
	 * @param object $store    Store.
	 * @param int    $order_id Order.
	 * @param array  $base     actor_id, source.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{error: string, message: string}
	 */
	public static function start_today( $store, $order_id, array $base, $today, array $settings ) {
		$out = self::locked(
			$store,
			static function () use ( $store, $order_id, $base, $today, $settings ) {
				$state = Early_Qt::of( $store, (int) $order_id );
				if ( null === $state || ! $state['run'] || strcmp( Early_Qt::main_day( $state['set'] ), (string) $today ) < 0 ) {
					return array( 'error' => __( 'These fish are not waiting for their QT start any more. Reload the page.', 'fishotel-misc-plugin' ) );
				}
				return self::set_day( $store, $order_id, (string) $today, null, $base, $today, $settings );
			}
		);
		if ( '' !== (string) ( $out['error'] ?? '' ) ) {
			return array(
				'error'   => (string) $out['error'],
				'message' => '',
			);
		}
		return array(
			'error'   => '',
			'message' => $out['same']
				/* translators: %s: fish order ref */
				? sprintf( __( 'Nothing changed: the QT of fish order %s starts today already.', 'fishotel-misc-plugin' ), $out['ref'] )
				/* translators: 1: fish order ref, 2: date */
				: sprintf( __( 'QT started today for fish order %1$s (not checked in yet). Received stays %2$s.', 'fishotel-misc-plugin' ), $out['ref'], Dates::us( $out['received'] ) ),
		);
	}

	/* ============================================================== */
	/*  The order page                                                 */
	/* ============================================================== */

	/**
	 * What the order page shows of it: show (the Start QT late control
	 * belongs on the page also while nothing is counted), running, day (the
	 * day it runs from), gen, boxes ("Where these fish are now": id, label,
	 * on), text and sub (the row; '' = none), buttons (op, label, confirm).
	 *
	 * @param object $store    Store.
	 * @param array  $order    The order with its lines.
	 * @param array  $emptied  Orders::emptied_lines().
	 * @param array  $buildings The Spa buildings the page offers.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array
	 */
	public static function panel( $store, array $order, array $emptied, array $buildings, $today, array $settings ) {
		$lines = 'closed' === (string) $order['status'] ? array() : Early_Qt::waiting_lines( (array) $order['lines'], $emptied );
		$out   = array(
			'show'    => (bool) $lines,
			'running' => false,
			'day'     => '',
			'gen'     => 0,
			'boxes'   => array(),
			'text'    => '',
			'sub'     => '',
			'buttons' => array(),
		);
		if ( ! $lines ) {
			return $out;
		}
		$pending = Qt_Start::pending_day( (int) $order['id'] );
		$state   = Early_Qt::of( $store, (int) $order['id'] );
		if ( null === $state && '' !== $pending ) {
			$state = Early_Qt::find_again( $store, (int) $order['id'] ); // The index was lost: its notes say.
		}
		$out['gen'] = null !== $state ? $state['gen'] : 0;
		$ticks      = array();
		foreach ( null !== $state && $state['run'] ? $state['set'] : array() as $water => $info ) {
			if ( $info['tick'] ) {
				$ticks[] = (int) substr( $water, 1 );
			}
		}
		$ticks = null !== $state && $state['run'] ? $ticks : array( (int) ( $order['building_id'] ?? 0 ) );
		foreach ( $buildings as $building ) {
			$out['boxes'][] = array(
				'id'    => (int) $building['id'],
				'label' => Layout::building_label( $building ),
				'on'    => in_array( (int) $building['id'], $ticks, true ),
			);
		}
		if ( null !== $state && $state['run'] ) {
			$tanks          = (array) $store->tanks();
			$out['running'] = true;
			$out['day']     = Early_Qt::main_day( $state['set'] );
			$here           = Early_Qt::waiting( $store, $today, (array) $store->open_stays( array( 'order_id' => (int) $order['id'] ), $today, $settings ), $tanks );
			$here           = array_values(
				array_filter(
					$here,
					static function ( $one ) use ( $order ) {
						return (int) $one['order_id'] === (int) $order['id'];
					}
				)
			);
			$names = Early_Qt::names_text( array_values( array_unique( array_filter( array_map( 'strval', array_column( $lines, 'species' ) ), 'strlen' ) ) ) );
			$lead  = strcmp( $out['day'], (string) $today ) > 0
				/* translators: %s: "Mon 01-04-27" */
				? sprintf( __( 'QT starts %s — not checked in yet.', 'fishotel-misc-plugin' ), Qt_Start::day_words( $out['day'] ) )
				/* translators: %s: date */
				: sprintf( __( 'QT running since %s — not checked in yet.', 'fishotel-misc-plugin' ), Dates::us( $out['day'] ) );
			if ( ! $here ) {
				/* translators: 1: fish order ref, 2: places */
				$out['text'] = $lead . ' ' . sprintf( __( 'The QT of fish order %1$s ran in %2$s. Say where they stand and Save.', 'fishotel-misc-plugin' ), (string) $order['ref'], self::where( array_keys( $state['set'] ), $tanks ) );
			} else {
				$day = count( array_unique( array_column( $here, 'day' ) ) ) === 1 && $here[0]['day'] >= 1
					/* translators: %d: day number */
					? ' ' . sprintf( __( '(QT day %d today)', 'fishotel-misc-plugin' ), (int) $here[0]['day'] ) : '';
				/* translators: 1: fish, 2: places, 3: date, 4: "(QT day 3 today)" or nothing */
				$out['text'] = $lead . ' ' . sprintf( __( '%1$s in %2$s since Received %3$s%4$s.', 'fishotel-misc-plugin' ), $names, self::where( array_column( $here, 'water' ), $tanks ), Dates::us( (string) $here[0]['checkin_date'] ), $day );
			}
			$out['buttons'][] = array(
				'op'      => 'early_stop',
				'label'   => __( 'Stop', 'fishotel-misc-plugin' ),
				'confirm' => __( 'Stop the QT of these fish? To do asks nothing more for them until you start it again or check them in.', 'fishotel-misc-plugin' ),
			);
			if ( 'run' === $state['last']['verb'] && ! self::counted( $order, $emptied ) ) {
				$out['buttons'][] = array(
					'op'      => 'early_back',
					'label'   => __( 'Take back', 'fishotel-misc-plugin' ),
					'confirm' => __( 'Take back the last Save of this QT start?', 'fishotel-misc-plugin' ),
				);
			}
		} elseif ( null !== $state && $state['stopped'] ) {
			$out['text']      = __( 'The QT of these fish is stopped: To do asks nothing for them. They are not checked in yet.', 'fishotel-misc-plugin' );
			$out['buttons'][] = array(
				'op'      => 'early_back',
				'label'   => __( 'Take back the Stop', 'fishotel-misc-plugin' ),
				'confirm' => __( 'Run the QT of these fish again?', 'fishotel-misc-plugin' ),
			);
		} elseif ( '' !== $pending ) {
			/* translators: %s: date */
			$out['text']      = sprintf( __( 'QT start %s kept for the check-in. These fish are not checked in yet, and To do asks nothing for them.', 'fishotel-misc-plugin' ), Dates::us( $pending ) );
			$out['buttons'][] = array(
				'op'      => 'early_run',
				/* translators: %s: date */
				'label'   => sprintf( __( 'Run the QT from %s now', 'fishotel-misc-plugin' ), Dates::us( $pending ) ),
				'confirm' => '',
			);
		}
		if ( null !== $state && ( $state['run'] || $state['stopped'] ) && '' !== $state['last']['at'] ) {
			/* translators: %s: date and time */
			$out['sub'] = sprintf( __( 'Saved %s · in History', 'fishotel-misc-plugin' ), Dates::from_utc( $state['last']['at'] ) );
		}
		return $out;
	}

	/* ============================================================== */
	/*  Check in received fish                                         */
	/* ============================================================== */

	/**
	 * What a check-in takes over from an order whose QT runs (null = none
	 * does: the check-in is as it always was). Everything is checked before
	 * anything is written.
	 *
	 * @param object  $store Store.
	 * @param array   $order The order with its lines.
	 * @param int[]   $lines The lines this check-in would make a group for.
	 * @param string  $date  The Received day it uses.
	 * @param string  $typed The QT start the page posted ('' = none).
	 * @param array   $spa   The active Spa tanks.
	 * @param array   $plans Splits::plans().
	 * @param string  $today Site date.
	 * @return array|null error ('' = fine), order_id, set (water => { qt, first, known }), spa (the tanks a line with none may go in).
	 */
	public static function take_over( $store, array $order, array $lines, $date, $typed, array $spa, array $plans, $today ) {
		$state = Early_Qt::of( $store, (int) ( $order['id'] ?? 0 ) );
		if ( null === $state || ! $state['run'] ) {
			return null;
		}
		$out  = array(
			'error'    => '',
			'order_id' => (int) $order['id'],
			'set'      => $state['set'],
			'spa'      => array(),
		);
		$main = Early_Qt::main_day( $state['set'] );
		if ( '' !== $typed && $typed !== $main ) {
			// Another day on the page: a QT start changed today, as on a group.
			$check = Qt_Start::checkin_day( $typed, $date, $today );
			if ( '' !== $check['error'] ) {
				return array_merge( $out, array( 'error' => $check['error'] ) );
			}
			foreach ( $out['set'] as $water => $info ) {
				$out['set'][ $water ]['qt']    = $typed;
				$out['set'][ $water ]['known'] = $info['qt'] !== $typed ? (string) $today : $info['known'];
			}
		} elseif ( strcmp( $main, (string) $date ) < 0 ) {
			return array_merge( $out, array( 'error' => Qt_Start::refusal( 'before', $date ) ) );
		}
		$tanks   = (array) $store->tanks();
		$by_id   = array_column( $tanks, null, 'id' );
		$ticked  = Early_Qt::ticked( $state['set'] );
		$refused = array();
		foreach ( $spa as $tank ) {
			if ( in_array( Missed::tank_water( $tank ), $ticked, true ) ) {
				$out['spa'][] = $tank;
			}
		}
		$listed = array_column( $spa, 'id', 'id' );
		foreach ( (array) $order['lines'] as $line ) {
			if ( ! in_array( (int) $line['id'], $lines, true ) ) {
				continue;
			}
			$named = is_array( $plans[ (int) $line['id'] ] ?? null ) && $plans[ (int) $line['id'] ] ? $plans : array(); // Its plan, else a Spa tank typed on it (pick_tank()).
			$waters = $named || isset( $listed[ (int) ( $line['tank_id'] ?? 0 ) ] ) ? Early_Qt::named_waters( $line, $named, $by_id ) : array();
			foreach ( $waters as $water => $ids ) {
				if ( ! isset( $state['set'][ $water ] ) ) {
					$place     = self::where( array_keys( $state['set'] ), $tanks );
					/* translators: 1: places the QT ran in */
					$refused[] = self::elsewhere_text( (string) $line['species'], $by_id[ $ids[0] ], $water, $state['set'], $tanks ) . ' ' . sprintf( __( 'Choose a tank in %s, or check it in there and then move it.', 'fishotel-misc-plugin' ), $place );
				}
			}
			if ( ! $waters && ! $out['spa'] ) {
				/* translators: 1: fish, 2: places */
				$refused[] = sprintf( __( '%1$s: choose its tank in %2$s, where its QT has run.', 'fishotel-misc-plugin' ), (string) $line['species'], self::where( array_keys( $state['set'] ), $tanks ) );
			}
		}
		if ( $refused ) {
			$out['error'] = implode( ' ', array_slice( $refused, 0, 5 ) ) . ' ' . __( 'Nothing was checked in.', 'fishotel-misc-plugin' );
		}
		return $out;
	}

	/**
	 * The hidden note a group of such a check-in gets (Early_Qt::note_for()).
	 *
	 * @param object $store    Store.
	 * @param array  $over     take_over().
	 * @param int    $stay_id  The group.
	 * @param int    $tank_id  Its tank.
	 * @param array  $base     actor_id, source.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 */
	public static function note_group( $store, array $over, $stay_id, $tank_id, array $base, $today, array $settings ) {
		$water = Missed::tank_water( (array) $store->tank( (int) $tank_id ) );
		if ( isset( $over['set'][ $water ] ) ) {
			$store->record_event(
				(int) $stay_id,
				array_merge(
					$base,
					array(
						'type' => 'note',
						'note' => Early_Qt::note_for( $over['order_id'], $water, $over['set'][ $water ] ),
					)
				),
				$today,
				$settings
			);
		}
	}

	/**
	 * After a check-in, a Save or a delete: the index forgets an order that
	 * has no fish left to count (its notes stay; an Undo of the check-in
	 * finds them again).
	 *
	 * @param object $store    Store.
	 * @param int    $order_id Order.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 */
	public static function settle( $store, $order_id, $today, array $settings ) {
		if ( ! isset( Early_Qt::index()[ (int) $order_id ] ) ) {
			return;
		}
		$order = $store->order( (int) $order_id );
		if ( null === $order || 'closed' === (string) $order['status'] || ! self::facts( $store, $order, $today, $settings )['lines'] ) {
			Early_Qt::keep_index( (int) $order_id, array() );
		}
	}
}
