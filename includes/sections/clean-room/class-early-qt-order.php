<?php
/**
 * The QT runs before the count (0.46.42), the fish order's side: what the
 * order page's Save starts or changes, its row (Stop, Take back, Run the QT
 * now), "Start QT today" for a whole order, the QT start an answer under
 * Missed moves, what Check in received fish takes over and what its Undo
 * gives back. Every one of them writes tank-log notes and the index
 * (Early_Qt) and nothing else, one at a time (locked()).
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

	/**
	 * How often a press asks for the lock, a tenth of a second apart, before
	 * it says that someone else is at it.
	 *
	 * @var int
	 */
	const TRIES = 15;

	/**
	 * Whether this request is inside locked() already.
	 *
	 * @var bool
	 */
	private static $inside = false;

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
	 * @param bool   $out      Every line with no fish in a tank, also one that "did not come": what is typed as Received
	 *                         never says where a line's fish stand.
	 * @return array{tanks: array[], by_id: array, lines: array[], named: array<int, array>, emptied: array}
	 */
	private static function facts( $store, array $order, $today, array $settings, $out = false ) {
		$tanks   = (array) $store->tanks();
		$by_id   = array_column( $tanks, null, 'id' );
		$all     = (array) ( $order['lines'] ?? array() );
		$emptied = array_filter( array_column( $all, 'stay_id' ) ) ? Orders::emptied_lines( $store, $all, $today, $settings ) : array();
		$lines   = $out ? array_filter(
			$all,
			static function ( $line ) use ( $emptied ) {
				return empty( $line['stay_id'] ) || isset( $emptied[ (int) $line['id'] ] );
			}
		) : Early_Qt::waiting_lines( $all, Early_Qt::given_back_lines( $store, $all, $emptied ) );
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
	 * @param int[]  $had      The order's notes until now (a state's ids).
	 * @return bool
	 */
	private static function write( $store, $order_id, array $notes, $marker, array $tanks, array $base, array $had ) {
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
		Early_Qt::keep_index( $order_id, array_merge( $had, $ids ) );
		return true;
	}

	/**
	 * Start or change an order's run: each water of $set where fish of it
	 * wait gets its note, and so does each it leaves. The marker on every
	 * note says the whole of $set.
	 *
	 * @param object     $store Store.
	 * @param array      $order The order with its lines.
	 * @param array      $set   water => { tick, qt, days? } (Early_Qt::marker()).
	 * @param array|null $state Its record now (Early_Qt::record(); null = none).
	 * @param array      $facts facts().
	 * @param array      $base  actor_id, source.
	 * @return bool
	 */
	private static function start( $store, array $order, array $set, $state, array $facts, array $base ) {
		$ref   = (string) $order['ref'];
		$here  = self::standing_lines( $facts, $set );
		$notes = array();
		foreach ( $here as $water => $lines ) {
			/* translators: 1: date, 2: fish order ref, 3: fish */
			$notes[ $water ] = sprintf( __( 'QT runs from %1$s for fish order %2$s — not checked in yet (%3$s)', 'fishotel-misc-plugin' ), Dates::us( $set[ $water ]['qt'] ), $ref, self::names( $lines ) );
		}
		foreach ( null !== $state ? array_diff_key( $state['set'], $set ) : array() as $water => $info ) {
			/* translators: 1: fish order ref, 2: places */
			$notes[ $water ] = sprintf( __( 'Fish order %1$s, not checked in yet, is not here: its QT runs in %2$s', 'fishotel-misc-plugin' ), $ref, self::where( array_keys( $here ), $facts['tanks'] ) );
		}
		$marker = Early_Qt::marker( 'run', (int) $order['id'], ( null !== $state ? $state['gen'] : 0 ) + 1, self::received( $order ), $set );
		return self::write( $store, (int) $order['id'], $notes, $marker, $facts['tanks'], $base, null !== $state ? $state['ids'] : array() );
	}

	/**
	 * The lines not counted yet, by the water of a record they are read in,
	 * as To do reads them (Early_Qt::stand_ins()). A water of it may hold
	 * none: only a line that "did not come", or fish counted since, stood
	 * there.
	 *
	 * @param array $facts facts() of the lines that wait.
	 * @param array $set   water => { tick, ... }.
	 * @return array<string, array[]> water => lines; only waters that have some.
	 */
	private static function standing_lines( array $facts, array $set ) {
		$out = array();
		foreach ( $facts['lines'] as $line ) {
			$own = array_intersect_key( $facts['named'][ (int) $line['id'] ], $set );
			foreach ( $own ? array_keys( $own ) : Early_Qt::ticked( $set ) as $water ) {
				$out[ $water ][] = $line;
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * The record a NEW start goes on from: what the index names, else what
	 * the order's notes say of an earlier run (all its fish were counted, or
	 * the index is gone) — its next press, never press 1 again. The waters
	 * of that earlier run are not "left": its fish are in tanks.
	 *
	 * @param object $store    Store.
	 * @param int    $order_id Order.
	 * @return array|null
	 */
	private static function before_start( $store, $order_id ) {
		$state = Early_Qt::of( $store, $order_id );
		if ( null !== $state ) {
			return $state;
		}
		$state = Early_Qt::record( $store, $order_id );
		return null !== $state ? array_merge( $state, array( 'set' => array() ) ) : null;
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
	 * Run something under the lock every check-in and tie takes, with the
	 * options as they are stored now (Early_Qt::fresh()): two people pressing
	 * at the same moment go one after the other, and the second reads what
	 * the first wrote. Inside itself it just runs.
	 *
	 * @param object   $store  Store.
	 * @param callable $do     Answers an array.
	 * @param bool     $anyway Never refused: with the lock not free in time it runs without it.
	 * @return array Its answer, or { error }.
	 */
	private static function locked( $store, $do, $anyway = false ) {
		if ( self::$inside ) {
			return $do();
		}
		$lock = $store->lock( Tie::LOCK );
		for ( $n = 1; $n < self::TRIES && false === $lock; $n++ ) {
			usleep( 100000 );
			$lock = $store->lock( Tie::LOCK );
		}
		if ( false === $lock && ! $anyway ) {
			return array( 'error' => Tie::busy_text() );
		}
		self::$inside = true;
		try {
			Early_Qt::fresh();
			return $do();
		} finally {
			self::$inside = false;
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
	 * The press of the record a page was drawn with, as it posts it.
	 *
	 * @param array $raw The post (early_gen).
	 * @return int|null null = the page says nothing of it.
	 */
	private static function drawn_gen( array $raw ) {
		return isset( $raw['early_gen'] ) && is_scalar( $raw['early_gen'] ) ? (int) $raw['early_gen'] : null;
	}

	/**
	 * The waters of a record by QT start: Y-m-d => water keys, earliest first.
	 *
	 * @param array $set A state's set.
	 * @return array<string, string[]>
	 */
	private static function by_day( array $set ) {
		$out = array();
		foreach ( $set as $water => $info ) {
			$out[ (string) $info['qt'] ][] = (string) $water;
		}
		ksort( $out );
		return $out;
	}

	/**
	 * "QT runs from Mon 01-04-27 for fish order 2027-A1 in Building 600 —
	 * not checked in yet. …"; with the buildings on different days "QT runs
	 * from Mon 01-04-27 in Building 500 and from Wed 01-06-27 in Building
	 * 600 for fish order 2027-A1 — …".
	 *
	 * @param array   $order Order.
	 * @param array   $set   water => { qt }.
	 * @param array[] $tanks Tanks.
	 * @return string
	 */
	private static function started_text( array $order, array $set, array $tanks ) {
		$days = self::by_day( $set );
		if ( count( $days ) > 1 ) {
			$parts = array();
			foreach ( $days as $day => $waters ) {
				/* translators: 1: "Mon 01-04-27", 2: places */
				$parts[] = sprintf( __( 'from %1$s in %2$s', 'fishotel-misc-plugin' ), Qt_Start::day_words( (string) $day ), self::where( $waters, $tanks ) );
			}
			$last = array_pop( $parts );
			/* translators: 1: "from Mon 01-04-27 in Building 500", 2: the last of them, 3: fish order ref */
			$text = sprintf( __( 'QT runs %1$s and %2$s for fish order %3$s — not checked in yet.', 'fishotel-misc-plugin' ), implode( ', ', $parts ), $last, (string) $order['ref'] );
		} else {
			/* translators: 1: "Mon 01-04-27", 2: fish order ref, 3: places */
			$text = sprintf( __( 'QT runs from %1$s for fish order %2$s in %3$s — not checked in yet.', 'fishotel-misc-plugin' ), Qt_Start::day_words( Early_Qt::main_day( $set ) ), (string) $order['ref'], self::where( array_keys( $set ), $tanks ) );
		}
		return $text . ' ' . __( 'The To do asks for their steps from that day. Shop stock, prices and what customers read do not change until you check them in.', 'fishotel-misc-plugin' );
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
	 * it changed (a day of before this update has its own button); once it
	 * was stopped by hand, only by another day or another building.
	 *
	 * @param object   $store    Store.
	 * @param int      $order_id Order (0 = a new one: nothing).
	 * @param array    $raw      The Save's post: qt_late_*, early_where_save, early_where[], early_gen, then.
	 * @param array    $before   The order with its lines as stored before this Save.
	 * @param string   $today    Site date.
	 * @param callable $exists   Qt_Start::save_pending()'s.
	 * @param int      $actor_id Who.
	 * @return array{state: string, day: string, text: string, early: string} save_pending()'s, and early: '' | 'started' (good news:
	 *         the page reloads on it) | 'note' (a warning beside "saved"); gen: the press the check-in of this page goes on from —
	 *         only when this Save woke the record of an order that slept (its page knew of none).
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
		$moved    = null !== $order && self::settle( $store, (int) $order_id, $today, Settings::get(), false, $actor_id ); // The lines as just saved: none left to count, or one that "did not come" came.
		$state    = null !== $order ? Early_Qt::of( $store, (int) $order_id ) : null;
		$was      = Qt_Start::pending_day( (int) $order_id );
		$posted   = ! empty( $raw['qt_late_save'] ) && is_scalar( $raw['qt_late_save'] );
		if ( $moved ) {
			$text = '';
			if ( null !== $state && $state['run'] && ! $then ) {
				// A line that "did not come" came after all: the tank typed with it is read as in any Save. (Its page knew of no record.)
				$known = array(
					'early_gen'    => (string) $state['gen'],
					'qt_late_tick' => '1',
					'qt_late_day'  => Early_Qt::main_day( $state['set'] ),
				);
				$text  = self::locked_save(
					$store,
					$settled,
					static function () use ( $store, $order, $known, $before, $today, $actor_id, $settled ) {
						return self::save_running( $store, $order, $known, $before, $today, $actor_id, $settled );
					}
				)['text'];
			}
			return $settled( $posted ? 'kept' : '', null !== $state ? Early_Qt::main_day( $state['set'] ) : '', $text, $then ? '' : 'started' ) // The page is drawn again: its QT row came or went.
				+ ( null !== $state && null === self::drawn_gen( $raw ) ? array( 'gen' => $state['gen'] ) : array() );
		}
		if ( $posted && null !== $order && null !== self::drawn_gen( $raw ) && self::drawn_gen( $raw ) !== ( null !== $state ? $state['gen'] : 0 ) ) {
			// A page drawn before another window started or stopped it.
			if ( ! $then ) {
				return $settled( 'changed', '', self::changed_text() );
			}
			if ( null !== $state && 'checkin' === (string) $raw['then'] ) {
				return $settled( 'kept', Early_Qt::main_day( $state['set'] ) ); // Nothing of the QT is written; the check-in behind this Save is refused (behind()).
			}
		}

		if ( null !== $state && $state['run'] ) {
			return ! $posted || $then ? $settled( $posted ? 'kept' : '', Early_Qt::main_day( $state['set'] ) ) : self::locked_save(
				$store,
				$settled,
				static function () use ( $store, $order, $raw, $before, $today, $actor_id, $settled ) {
					return self::save_running( $store, $order, $raw, $before, $today, $actor_id, $settled );
				}
			);
		}

		$keep = static function () use ( $order_id, $raw, $received, $today, $exists ) {
			return Qt_Start::save_pending( (int) $order_id, $raw, '' !== $received ? $received : (string) $today, $today, $exists ) + array( 'early' => '' );
		};
		// A day to keep or to forget: one at a time, so two Saves at once keep both (0.46.42). Neither: nothing to write.
		$write = $posted && null !== $order && ( '' !== $was || '1' === ( isset( $raw['qt_late_tick'] ) && is_scalar( $raw['qt_late_tick'] ) ? (string) $raw['qt_late_tick'] : '' ) );
		$kept  = $write ? self::locked_save( $store, $settled, $keep ) : $keep();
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
		$shown  = '' !== $was ? $was : self::groups_day( $store, $order, $today ); // The day the page was drawn with: posted again, it says nothing new.
		$said   = $shown !== $kept['day'] || ( ! empty( $raw['early_where_save'] ) && $drawn !== $ticked );
		if ( null !== $state && $state['stopped'] && ! $said ) {
			return $kept; // Stopped by hand: only another day or another building starts it again, never a tank or a count typed for the check-in.
		}
		$fresh  = $said || self::received( $before ) !== $received || (int) ( $before['building_id'] ?? 0 ) !== (int) ( $order['building_id'] ?? 0 )
			|| $old !== $places || array_column( (array) ( $before['lines'] ?? array() ), 'tank_id', 'id' ) !== array_column( (array) $order['lines'], 'tank_id', 'id' );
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
				if ( ! self::start( $store, $order, $set, self::before_start( $store, (int) $order['id'] ), $facts, self::base( $actor_id ) ) ) {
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
	 * save() of an order whose QT runs. Nothing about it changed on the page,
	 * and no line names a tank in a water the record does not have (typed for
	 * a check-in that was refused): the record stays as it is, also when
	 * fewer lines wait than when it was written.
	 *
	 * @param object   $store    Store.
	 * @param array    $order    The order as saved.
	 * @param array    $raw      The post.
	 * @param array    $before   The order as stored before this Save.
	 * @param string   $today    Site date.
	 * @param int      $actor_id Who.
	 * @param callable $settled  save()'s.
	 * @return array
	 */
	private static function save_running( $store, array $order, array $raw, array $before, $today, $actor_id, $settled ) {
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
		$facts = self::facts( $store, $order, $today, Settings::get(), true );
		$old   = self::facts( $store, $before, $today, Settings::get(), true );
		$waits = array_map( 'intval', array_column( self::facts( $store, $order, $today, Settings::get() )['lines'], 'id' ) );
		$posted = ! empty( $raw['early_where_save'] );
		$now    = array_map( 'intval', array_map( static function ( $water ) { return substr( $water, 1 ); }, array_keys( array_filter( $state['set'], static function ( $info ) { return $info['tick']; } ) ) ) );
		$ticked = $posted ? self::ticked_of( $store, $raw, $order ) : $now;
		$gone   = ! Early_Qt::standing( $state['set'], $facts['tanks'] );
		$started = ! $gone && strcmp( $main, (string) $today ) <= 0;
		$apart   = array(); // water => fish whose tank stands there.
		foreach ( $facts['lines'] as $line ) {
			// Once it runs, a tank typed on a line never moves it by itself: the buildings are ticked, or the check-in says so.
			// That of a line that waits for nothing never does, and is not worth a word: it "did not come", or is a fish nobody
			// ordered whose bags were taken back.
			$came = in_array( (int) $line['id'], $waits, true );
			foreach ( $started || ! $came ? $facts['named'][ (int) $line['id'] ] : array() as $water => $tanks ) {
				if ( ! isset( $state['set'][ $water ] ) && ! ( 'b' === $water[0] && in_array( (int) substr( $water, 1 ), $ticked, true ) ) ) {
					unset( $facts['named'][ (int) $line['id'] ][ $water ], $old['named'][ (int) $line['id'] ][ $water ] );
					if ( $came ) {
						$apart[ $water ][] = self::fish_in( $line, $facts['by_id'][ $tanks[0] ] );
					}
				}
			}
		}
		$places = self::places( $facts, $ticked );
		if ( $places['none'] > 0 && ( $now || $gone ) ) {
			return $settled( 'not_kept', $main, __( 'The QT of this order runs, and no building is ticked: tick where these fish are, or press Stop on the QT row.', 'fishotel-misc-plugin' ), 'note' );
		}
		// The buildings may be on different days (an answer under Missed moved one): then a day typed here moves those whose
		// QT is still to start, as the row says. All started, or none: every one.
		$gone_by = array_filter(
			$state['set'],
			static function ( $info ) use ( $today ) {
				return strcmp( (string) $info['qt'], (string) $today ) <= 0;
			}
		);
		$keep    = '' !== $day && count( $gone_by ) < count( $state['set'] ) ? $gone_by : array();
		$set     = array();
		foreach ( $places['none'] > 0 ? array_fill_keys( array_keys( $state['set'] ), false ) + $places['set'] : $places['set'] as $water => $tick ) {
			$set[ $water ] = array(
				'tick' => $tick,
				'qt'   => '' !== $day && ! isset( $keep[ $water ] ) ? $day : ( $state['set'][ $water ]['qt'] ?? $main ),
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
		$note = '';
		foreach ( $apart as $water => $fish ) {
			$note = trim( $note . ' ' . self::elsewhere_text( $fish, $water, $state['set'], $facts['tanks'], $today ) . ' ' . __( 'If they stood there all along, tick that building and Save.', 'fishotel-misc-plugin' ) );
		}
		if ( $set === $same || ( '' === $day && ! $gone && ! array_diff_key( $places['set'], $state['set'] ) && $places === self::places( $old, $now ) ) ) {
			return $settled( 'kept', $main, $note, '' !== $note ? 'note' : '' );
		}
		$wait = self::facts( $store, $order, $today, Settings::get() );
		if ( ! self::start( $store, $order, $set, $state, $wait, self::base( $actor_id ) ) ) {
			return $settled( 'not_kept', $main, self::failed_text(), 'note' );
		}
		Qt_Start::keep_pending( (int) $order['id'], Early_Qt::main_day( $set ) );
		$here = array_intersect_key( $set, self::standing_lines( $wait, $set ) ); // Never a building where none of them stands.
		$stay = array_intersect_key( $here, $keep );
		$text = self::started_text( $order, array_diff_key( $here, $stay ) ? array_diff_key( $here, $stay ) : $here, $facts['tanks'] );
		foreach ( self::by_day( $stay ) as $qt => $waters ) {
			/* translators: 1: places, 2: date */
			$text .= ' ' . sprintf( _n( '%1$s stays on %2$s.', '%1$s stay on %2$s.', count( $waters ), 'fishotel-misc-plugin' ), self::where( $waters, $facts['tanks'] ), Dates::us( (string) $qt ) );
		}
		if ( ! $stay && '' !== $day && strcmp( min( $day, $main ), (string) $today ) < 0 ) {
			$text .= ' ' . __( 'The days already gone are judged on the new day.', 'fishotel-misc-plugin' );
		}
		$new = array_keys( array_diff_key( $here, $same ) );
		if ( $new && ( $started || $gone ) ) {
			/* translators: 1: places, 2: date */
			$text .= ' ' . sprintf( __( 'Read as in %1$s since Received %2$s. If they moved today, check them in first and then move them.', 'fishotel-misc-plugin' ), self::where( $new, $facts['tanks'] ), Dates::us( self::received( $order ) ) );
		}
		return $settled( 'kept', Early_Qt::main_day( $set ), trim( $text . ' ' . $note ), 'started' );
	}

	/**
	 * "Test Goby (Tank 702)".
	 *
	 * @param array $line Line.
	 * @param array $tank Its tank.
	 * @return string
	 */
	private static function fish_in( array $line, array $tank ) {
		return (string) $line['species'] . ' (' . Layout::tank_label( $tank ) . ')';
	}

	/**
	 * "Test Goby (Tank 702) is in Building 700, but its QT has run in
	 * Building 600 since 01-04-27." — several in one sentence: "Test Goby
	 * (Tank 702), Test Blenny (Tank 703) and 3 more are in Building 700, but
	 * their QT …".
	 *
	 * @param string[] $fish  fish_in().
	 * @param string   $water The water they are in.
	 * @param array    $set   The record's waters.
	 * @param array[]  $tanks Tanks.
	 * @param string   $today Site date.
	 * @return string
	 */
	private static function elsewhere_text( array $fish, $water, array $set, array $tanks, $today ) {
		$n    = count( $fish );
		$main = Early_Qt::main_day( $set );
		$text = strcmp( $main, (string) $today ) > 0
			/* translators: 1: fish and their tanks, 2: building, 3: places, 4: date */
			? _n( '%1$s is in %2$s, but its QT starts in %3$s on %4$s.', '%1$s are in %2$s, but their QT starts in %3$s on %4$s.', $n, 'fishotel-misc-plugin' )
			/* translators: 1: fish and their tanks, 2: building, 3: places, 4: date */
			: _n( '%1$s is in %2$s, but its QT has run in %3$s since %4$s.', '%1$s are in %2$s, but their QT has run in %3$s since %4$s.', $n, 'fishotel-misc-plugin' );
		return sprintf( $text, Early_Qt::names_text( $fish ), Early_Qt::water_label( $water, $tanks ), self::where( array_keys( $set ), $tanks ), Dates::us( $main ) );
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
				$facts  = self::facts( $store, $order, $today, $settings );
				$places = static function ( array $set ) use ( $facts ) { // History says it where these fish are.
					$here = self::standing_lines( $facts, $set );
					return array_keys( $here ? $here : $set );
				};
				if ( 'early_stop' === $op ) {
					if ( ! $state['run'] ) {
						return array( 'error' => __( 'No QT runs for this order.', 'fishotel-misc-plugin' ) );
					}
					/* translators: %s: fish order ref */
					$text = sprintf( __( 'QT stopped for fish order %s — not checked in yet', 'fishotel-misc-plugin' ), (string) $order['ref'] );
					return self::write( $store, (int) $order['id'], array_fill_keys( $places( $state['set'] ), $text ), Early_Qt::marker( 'stop', (int) $order['id'], $state['gen'] + 1 ), $facts['tanks'], $base, $state['ids'] )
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
				$waters = $state['set'] ? $state['set'] : self::last_set( $store, $state['ids'] );
				/* translators: 1: fish order ref */
				$text   = 'stop' === $state['last']['verb'] ? sprintf( __( 'Stop taken back: the QT of fish order %s runs again — not checked in yet', 'fishotel-misc-plugin' ), (string) $order['ref'] ) : sprintf( __( 'QT start taken back for fish order %s — not checked in yet', 'fishotel-misc-plugin' ), (string) $order['ref'] );
				if ( ! self::write( $store, (int) $order['id'], array_fill_keys( $places( $waters ), $text ), Early_Qt::marker( 'off', (int) $order['id'], $state['gen'] + 1, '', array(), $state['last']['gen'] ), $facts['tanks'], $base, $state['ids'] ) ) {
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
		return self::start( $store, $order, $set, self::before_start( $store, (int) $order['id'] ), $facts, $base ) ? array( 'message' => self::started_text( $order, $set, $facts['tanks'] ) ) : array( 'error' => self::failed_text() );
	}

	/**
	 * The QT start the order page draws "Start QT late" with while no day is
	 * kept for the order: the one its groups have, as Qt_Start::order_panel()
	 * reads it ('' = the tick is off). A Save with nothing typed posts it.
	 *
	 * @param object $store Store.
	 * @param array  $order The order.
	 * @param string $today Site date.
	 * @return string Y-m-d or ''.
	 */
	private static function groups_day( $store, array $order, $today ) {
		$open = array_filter(
			(array) $store->open_stays( array( 'order_id' => (int) $order['id'] ), $today, Settings::get() ),
			static function ( $stay ) {
				return (int) ( $stay['qty_live'] ?? 0 ) > 0;
			}
		);
		return Qt_Start::other_day( $open, (int) $order['id'], $today );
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
	 * @param object $store Store.
	 * @param int[]  $ids   Its notes.
	 * @return array
	 */
	private static function last_set( $store, array $ids ) {
		$set = array();
		foreach ( (array) $store->early_rows( $ids ) as $row ) {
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
		if ( $write && ! self::$inside ) {
			return self::locked(
				$store,
				static function () use ( $store, $order_id, $day, $waters, $base, $today, $settings, $max_late ) {
					return self::set_day( $store, $order_id, $day, $waters, $base, $today, $settings, $max_late );
				}
			) + $out;
		}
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
	 * "Start QT today" for an order not checked in yet (To do, the phone's
	 * list): every building of it whose QT is still to start; one that runs
	 * already stays on its day.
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
				$to_do = array();
				foreach ( null !== $state && $state['run'] ? $state['set'] : array() as $water => $info ) {
					if ( strcmp( (string) $info['qt'], (string) $today ) >= 0 ) {
						$to_do[] = (string) $water;
					}
				}
				if ( ! $to_do ) {
					return array( 'error' => __( 'These fish are not waiting for their QT start any more. Reload the page.', 'fishotel-misc-plugin' ) );
				}
				return self::set_day( $store, $order_id, (string) $today, $to_do, $base, $today, $settings ) + array( 'where' => count( $to_do ) < count( $state['set'] ) ? self::where( $to_do, (array) $store->tanks() ) : '' );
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
				: ( '' !== (string) $out['where']
					/* translators: 1: places, 2: fish order ref, 3: date */
					? sprintf( __( 'QT started today in %1$s for fish order %2$s (not checked in yet). Received stays %3$s.', 'fishotel-misc-plugin' ), $out['where'], $out['ref'], Dates::us( $out['received'] ) )
					/* translators: 1: fish order ref, 2: date */
					: sprintf( __( 'QT started today for fish order %1$s (not checked in yet). Received stays %2$s.', 'fishotel-misc-plugin' ), $out['ref'], Dates::us( $out['received'] ) ) ),
		);
	}

	/* ============================================================== */
	/*  The order page                                                 */
	/* ============================================================== */

	/**
	 * What the order page shows of it: show (the Start QT late control
	 * belongs on the page also while nothing is counted), running, day (the
	 * day it runs from), gen, boxes ("Where these fish are now": id, label,
	 * on), text and sub (the row; '' = none), buttons (op, label, confirm),
	 * again (count_again(): the lines that have their boxes again, and the tank
	 * each one's Tank box shows), temp (the temporary tanks those boxes offer
	 * beside the Spa tanks: temp_of()).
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
		$pending = Qt_Start::pending_day( (int) $order['id'] );
		$quiet   = Early_Qt::asleep( (int) $order['id'] );
		$used    = null !== $quiet || '' !== $pending || isset( Early_Qt::index()[ (int) $order['id'] ] ); // Else nothing more is read for this page.
		$lines   = 'closed' === (string) $order['status'] ? array() : Early_Qt::waiting_lines( (array) $order['lines'], Early_Qt::given_back_lines( $used ? $store : null, (array) $order['lines'], $emptied ) );
		$out   = array(
			'show'    => (bool) $lines,
			'running' => false,
			'day'     => '',
			'gen'     => 0,
			'boxes'   => array(),
			'text'    => '',
			'sub'     => '',
			'buttons' => array(),
			'again'   => array(),
			'temp'    => array(),
		);
		list( $out['again'], $out['temp'] ) = self::count_again( $store, $order, $emptied );
		if ( ! $lines ) {
			return $out;
		}
		$state = Early_Qt::of( $store, (int) $order['id'] );
		if ( null === $state && '' !== $pending && null === $quiet && ! self::counted( $order, $emptied ) ) {
			// The index was lost: its notes say. (Some of its fish counted: the index went with the last one to count, and what waits now came later.)
			$state = self::locked(
				$store,
				static function () use ( $store, $order ) {
					return (array) Early_Qt::find_again( $store, (int) $order['id'] );
				}
			);
			$state = isset( $state['run'] ) ? $state : null;

			list( $out['again'], $out['temp'] ) = self::count_again( $store, $order, $emptied );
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
			$names = self::names( $lines );
			$split = self::split_text( $lines, Splits::plans( array_column( $lines, 'id' ) ), array_column( $tanks, null, 'id' ) );
			$days  = self::by_day( array_intersect_key( $state['set'], array_column( $here, null, 'water' ) ) ); // Of the fish that still wait: those of another building may be in.
			$since = $days ? (string) key( $days ) : $out['day'];
			$lead  = strcmp( $since, (string) $today ) > 0
				/* translators: %s: "Mon 01-04-27" */
				? sprintf( __( 'QT starts %s — not checked in yet.', 'fishotel-misc-plugin' ), Qt_Start::day_words( $since ) )
				/* translators: %s: date */
				: sprintf( __( 'QT running since %s — not checked in yet.', 'fishotel-misc-plugin' ), Dates::us( $since ) );
			if ( count( $days ) > 1 ) {
				// The buildings are on different days: each with its own.
				$parts = array();
				$still = array();
				foreach ( $days as $qt => $waters ) {
					$to_come = strcmp( (string) $qt, (string) $today ) > 0;
					$still   = $to_come ? array_merge( $still, $waters ) : $still;
					$parts[] = $to_come
						/* translators: 1: "Mon 01-04-27", 2: places */
						? sprintf( __( 'QT starts %1$s in %2$s', 'fishotel-misc-plugin' ), Qt_Start::day_words( (string) $qt ), self::where( $waters, $tanks ) )
						/* translators: 1: date, 2: places */
						: sprintf( __( 'QT running since %1$s in %2$s', 'fishotel-misc-plugin' ), Dates::us( (string) $qt ), self::where( $waters, $tanks ) );
				}
				/* translators: 1: "QT running since 01-04-27 in Building 500; QT starts Fri 01-08-27 in Building 600", 2: fish, 3: date */
				$out['text'] = sprintf( __( '%1$s — not checked in yet. %2$s, received %3$s.', 'fishotel-misc-plugin' ), implode( '; ', $parts ), $names, Dates::us( (string) $here[0]['checkin_date'] ) );
				if ( $still && count( $still ) < count( $here ) ) {
					/* translators: %s: places */
					$out['text'] .= ' ' . sprintf( __( 'Another day saved above changes %s only.', 'fishotel-misc-plugin' ), self::where( $still, $tanks ) );
				}
			} elseif ( ! $here ) {
				// The tank they stood in is gone: nothing is asked for them, so the row never says that their QT runs.
				$out['text'] = __( 'Not checked in yet.', 'fishotel-misc-plugin' ) . ' ' . self::stood_text( $order, $state['set'], $tanks, $split );
			} else {
				$day = count( array_unique( array_column( $here, 'day' ) ) ) === 1 && $here[0]['day'] >= 1
					/* translators: %d: day number */
					? ' ' . sprintf( __( '(QT day %d today)', 'fishotel-misc-plugin' ), (int) $here[0]['day'] ) : '';
				/* translators: 1: fish, 2: places, 3: date, 4: "(QT day 3 today)" or nothing */
				$out['text'] = $lead . ' ' . sprintf( __( '%1$s in %2$s since Received %3$s%4$s.', 'fishotel-misc-plugin' ), $names, self::where( array_column( $here, 'water' ), $tanks ), Dates::us( (string) $here[0]['checkin_date'] ), $day );
			}
			$out['text']     .= $here && '' !== $split ? ' ' . $split : '';
			$out['text']     .= $here ? self::gone_text( $lines, $state['set'], $tanks ) : '';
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
	 * @return array|null error ('' = fine), order_id, set (water => { qt, first, known }), own (line id => the tank it names, which stands
	 *         where its QT ran), spa (the tanks a line with none may go in): tanks_for().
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
			'own'      => array(),
			'spa'      => array(),
		);
		if ( '' === self::received( $order ) ) {
			// Emptied on the page: never received on a day nobody typed (the check-in would take today).
			return array_merge( $out, array( 'error' => self::nothing_text() . ' ' . __( 'Type the Received date and Save first.', 'fishotel-misc-plugin' ) ) );
		}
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
		$there   = Early_Qt::standing( $state['set'], $tanks );
		$place   = self::where( array_keys( $there ), $tanks );
		$apart   = array(); // water => fish whose tank stands there.
		$none    = array(); // Fish with no tank, and none can be picked for them.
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
			$waters = Early_Qt::named_waters( $line, $named, $by_id );
			if ( ! $named && ! isset( $listed[ (int) ( $line['tank_id'] ?? 0 ) ] ) ) {
				$waters = array_intersect_key( $waters, $state['set'] ); // A temporary tank is no choice on the line: it counts when its QT ran there (a check-in taken back).
			}
			$own = $by_id[ (int) ( $line['tank_id'] ?? 0 ) ] ?? null;
			if ( Temp_Tanks::takes_arrivals( $own ) && isset( $state['set'][ Missed::tank_water( $own ) ] ) ) {
				$out['own'][ (int) $line['id'] ] = $own;
			}
			foreach ( $waters as $water => $ids ) {
				if ( ! isset( $state['set'][ $water ] ) ) {
					$apart[ $water ][] = self::fish_in( $line, $by_id[ $ids[0] ] );
				}
			}
			if ( ! $waters && ! $out['spa'] ) {
				$none[] = (string) $line['species'];
			}
		}
		// Lines wrong in the same way are one sentence.
		$said = array();
		$n    = 0;
		if ( ! $there && ( $apart || $none ) ) {
			// No tank of it is left to choose: as the page's row says.
			$mine   = array_filter(
				(array) $order['lines'],
				static function ( $line ) use ( $lines ) {
					return in_array( (int) $line['id'], $lines, true );
				}
			);
			$said[] = self::stood_text( $order, $state['set'], $tanks, self::split_text( $mine, $plans, $by_id ) );
			$apart  = array();
			$none   = array();
		}
		foreach ( $apart as $water => $fish ) {
			$n     += count( $fish );
			$said[] = self::elsewhere_text( $fish, $water, $there, $tanks, $today );
		}
		if ( $n > 0 ) {
			/* translators: %s: places */
			$said[] = sprintf( _n( 'Choose a tank in %s, or check it in there and then move it.', 'Choose tanks in %s, or check them in there and then move them.', $n, 'fishotel-misc-plugin' ), $place );
		}
		if ( $none ) {
			/* translators: 1: fish, 2: places */
			$said[] = sprintf( _n( '%1$s: choose its tank in %2$s, where its QT runs.', '%1$s: choose their tanks in %2$s, where their QT runs.', count( $none ), 'fishotel-misc-plugin' ), Early_Qt::names_text( $none ), $place );
		}
		if ( $said ) {
			$out['error'] = self::nothing_text() . ' ' . implode( ' ', $said );
		}
		return $out;
	}

	/**
	 * "The fish of order 2027-A1 stood in a temporary tank that is taken
	 * down: To do asks nothing for them now. Say where they stand and Save.
	 * Their QT start stays 01-04-27."
	 *
	 * @param array   $order Order.
	 * @param array   $set   The record's waters, all of them gone.
	 * @param array[] $tanks Tanks.
	 * @param string  $split split_text().
	 * @return string
	 */
	private static function stood_text( array $order, array $set, array $tanks, $split ) {
		/* translators: 1: fish order ref, 2: places */
		return sprintf( __( 'The fish of order %1$s stood in %2$s: To do asks nothing for them now.', 'fishotel-misc-plugin' ), (string) $order['ref'], self::where( array_keys( $set ), $tanks ) )
			. ( '' !== $split ? ' ' . $split : '' )
			/* translators: %s: date */
			. ' ' . sprintf( __( 'Say where they stand and Save. Their QT start stays %s.', 'fishotel-misc-plugin' ), Dates::us( Early_Qt::main_day( $set ) ) );
	}

	/**
	 * " Test Goby stood in a temporary tank that is taken down: To do reads
	 * them as in Building 600 now. …" — the lines whose check-in, or bag, was
	 * taken back and whose tank is gone since, while another water of the record
	 * stands ('' = none).
	 *
	 * @param array[] $lines Lines not counted yet.
	 * @param array   $set   The record's waters.
	 * @param array[] $tanks Tanks.
	 * @return string
	 */
	private static function gone_text( array $lines, array $set, array $tanks ) {
		$by_id = array_column( $tanks, null, 'id' );
		$there = Early_Qt::standing( $set, $tanks );
		$fish  = array();
		foreach ( $lines as $line ) {
			$own = $by_id[ (int) ( $line['tank_id'] ?? 0 ) ] ?? null;
			if ( ! empty( $line['stay_id'] ) && null !== $own && Layout::is_slot( $own ) && ! isset( $set[ Missed::tank_water( $own ) ] ) ) {
				$fish[] = $line;
			}
		}
		$now = array_values( array_intersect( Early_Qt::ticked( $set ), array_map( 'strval', array_keys( $there ) ) ) );
		/* translators: 1: fish, 2: places */
		return $fish ? ' ' . sprintf( __( '%1$s stood in a temporary tank that is taken down: To do reads them as in %2$s now. If they are somewhere else, tick that building, choose their Tank and Save.', 'fishotel-misc-plugin' ), self::names( $fish ), self::where( $now, $tanks ) ) : '';
	}

	/**
	 * What to do with a Split plan that names a tank that takes no fish any
	 * more ('' = there is none): the order's Save refuses it (Splits::errors()),
	 * so the row says where it is changed.
	 *
	 * @param array[] $lines Lines.
	 * @param array   $plans Splits::plans().
	 * @param array   $by_id Tanks by id.
	 * @return string
	 */
	private static function split_text( array $lines, array $plans, array $by_id ) {
		$out = array();
		foreach ( $lines as $line ) {
			$parts = $plans[ (int) $line['id'] ] ?? null;
			foreach ( is_array( $parts ) ? $parts : array() as $part ) {
				if ( (int) ( $part['tank_id'] ?? 0 ) > 0 && ! Temp_Tanks::takes_arrivals( $by_id[ (int) $part['tank_id'] ] ?? null ) ) {
					$out[ (int) $line['id'] ] = $line;
				}
			}
		}
		/* translators: %s: fish */
		return $out ? sprintf( _n( 'Press Edit split on the line of %s and choose Keep together, or other tanks.', 'Press Edit split on the lines of %s and choose Keep together, or other tanks.', count( $out ), 'fishotel-misc-plugin' ), self::names( $out ) ) : '';
	}

	/**
	 * The fish of some lines, as every text here names them.
	 *
	 * @param array[] $lines Lines.
	 * @return string
	 */
	private static function names( array $lines ) {
		return Early_Qt::names_text( array_values( array_unique( array_filter( array_map( 'strval', array_column( $lines, 'species' ) ), 'strlen' ) ) ) );
	}

	/** What every refused check-in of such an order begins with. */
	private static function nothing_text() {
		return __( 'Nothing was checked in.', 'fishotel-misc-plugin' );
	}

	/**
	 * The tanks one line of such a check-in is given one of (what
	 * Orders::pick_tank() chooses from): the tank it names, a Spa tank or a
	 * temporary one — take_over() has checked that it stands where its QT
	 * ran —, else those of the ticked buildings.
	 *
	 * @param array $over take_over().
	 * @param array $line Line.
	 * @return array[]
	 */
	public static function tanks_for( array $over, array $line ) {
		return isset( $over['own'][ (int) $line['id'] ] ) ? array( $over['own'][ (int) $line['id'] ] ) : $over['spa'];
	}

	/**
	 * Check in received fish pressed on a page drawn before another window
	 * (or the phone, or an answer under Missed) started, stopped or moved the
	 * QT of this order ('' = the page knows it as it is). Such a page posts
	 * the day it was drawn with: taken, it would put the QT start back. A
	 * page that says nothing of the record (drawn before the update, or
	 * before there was one) is behind while the QT runs.
	 *
	 * @param object $store Store.
	 * @param array  $order The order.
	 * @param array  $raw   early_gen; sale (a Ready to ship day typed and not saved: the redraw drops it).
	 * @return string
	 */
	public static function behind( $store, array $order, array $raw ) {
		$state = Early_Qt::of( $store, (int) ( $order['id'] ?? 0 ) );
		$gen   = self::drawn_gen( $raw );
		if ( null === $state || ( null === $gen ? ! $state['run'] : $gen === $state['gen'] ) ) {
			return '';
		}
		return self::nothing_text() . ' ' . self::changed_text() . ' ' . __( 'Look at its QT start, then press Check in received fish again.', 'fishotel-misc-plugin' )
			. ( is_array( $raw['sale'] ?? null ) ? ' ' . __( 'The Ready to ship day you typed was not saved.', 'fishotel-misc-plugin' ) : '' );
	}

	/**
	 * A building ticked (or unticked) under "Where these fish are now" and
	 * not saved, with Check in received fish pressed on it ('' = none): what
	 * was ticked is never dropped without a word. The page posts the boxes
	 * as they are and as they were drawn.
	 *
	 * @param object $store Store.
	 * @param array  $order The order with its lines.
	 * @param array  $raw   early_where_save, early_where[], early_where_drawn.
	 * @return string
	 */
	public static function unsaved_where( $store, array $order, array $raw ) {
		if ( empty( $raw['early_where_save'] ) ) {
			return '';
		}
		$now = self::ids( $raw['early_where'] ?? array() );
		if ( self::ids( $raw['early_where_drawn'] ?? '' ) === $now ) {
			return '';
		}
		$state = Early_Qt::of( $store, (int) ( $order['id'] ?? 0 ) );
		if ( null !== $state && $state['run'] ) {
			/* translators: %s: places */
			return self::nothing_text() . ' ' . sprintf( __( 'The building ticked on this page was changed and not saved: the QT of these fish runs in %s. Press Save first, then Check in received fish.', 'fishotel-misc-plugin' ), self::where( array_keys( $state['set'] ), (array) $store->tanks() ) );
		}
		return array( (int) ( $order['building_id'] ?? 0 ) ) === $now ? '' // Its own Spa building: the check-in goes there by itself.
			: self::nothing_text() . ' ' . __( 'The building ticked on this page is not saved. Press Save first, then Check in received fish.', 'fishotel-misc-plugin' );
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
	 * The index follows the order's lines, after a check-in, a tie, a bag, a
	 * Save or a delete: it forgets an order that has no fish left to count
	 * (its notes stay; an Undo of the check-in finds them again). Fish that
	 * "did not come" (Received 0, or the order closed) can still turn out to
	 * be there, and bags put in with the phone before the QT ran be taken
	 * back: then the order sleeps in it (Early_Qt::asleep()) and, once such a
	 * line waits again, runs on as if nothing had been typed. The lines it
	 * names there have no fish in a tank: the phone sends to the desk for
	 * those (Early_Qt::phone_text()), and takes one more bag of any other.
	 *
	 * @param object $store    Store.
	 * @param int    $order_id Order.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @param bool   $held     The caller holds the lock (and called Early_Qt::fresh()).
	 * @param int    $actor_id Who.
	 * @return bool Whether what the order page shows of it changed.
	 */
	public static function settle( $store, $order_id, $today, array $settings, $held = false, $actor_id = 0 ) {
		$order_id = (int) $order_id;
		if ( ! isset( Early_Qt::index()[ $order_id ] ) && null === Early_Qt::asleep( $order_id ) ) {
			return false;
		}
		$do  = static function () use ( $store, $order_id, $today, $settings, $actor_id ) {
			$quiet = Early_Qt::asleep( $order_id );
			$ids   = null !== $quiet ? $quiet['ids'] : ( Early_Qt::index()[ $order_id ] ?? array() );
			$order = $ids ? $store->order( $order_id ) : null;
			$wait  = array();
			$bags  = array(); // Lines whose group has a bag of the phone.
			$out   = array(); // Lines with no fish in a tank, whatever they say.
			if ( null !== $order ) {
				$facts = self::facts( $store, $order, $today, $settings );
				$wait  = 'closed' !== (string) $order['status'] ? array_map( 'intval', array_column( $facts['lines'], 'id' ) ) : array();
				$bags  = null === $quiet && $wait ? array() : (array) $store->bagged_line_ids( $order_id );
				foreach ( (array) $order['lines'] as $line ) {
					if ( empty( $line['stay_id'] ) || isset( $facts['emptied'][ (int) $line['id'] ] ) ) {
						$out[] = (int) $line['id'];
					}
				}
			}
			if ( null === $quiet ) {
				if ( $ids && ! $wait ) {
					$keep = null !== $order && ( $out || $bags || Early_Qt::of( $store, $order_id )['stopped'] ); // (Groups of a bag, and those counted while it was stopped, know nothing of the record.)
					Early_Qt::keep_index( $order_id, $keep ? $ids : array(), $keep ? $out : null );
				}
				return array( 'changed' => $ids && ! $wait );
			}
			if ( array_intersect( $wait, $quiet['lines'] ) ) {
				Early_Qt::keep_index( $order_id, $ids );
				$back    = array_intersect_key( $facts['emptied'], array_flip( $quiet['lines'] ) );
				$pressed = $back ? (string) Early_Qt::of( $store, $order_id )['last']['at'] : ''; // Read once: following one group is a press too.
				$done    = array(); // Waters that have their day: two groups in one, the first one's.
				foreach ( $back as $stay_id ) {
					// Its check-in was taken back while it slept: from its group's day, unless the record was pressed since.
					$group = self::group_before( $store, $stay_id, $today, $settings );
					if ( null !== $group && ! isset( $done[ $group['note']['water'] ] ) && strcmp( $pressed, $group['at'] ) <= 0 ) {
						self::follow_group( $store, $order, Early_Qt::of( $store, $order_id ), $stay_id, $group, $facts, $today, $settings, $actor_id, $back );
						$done[ $group['note']['water'] ] = true;
					}
				}
				return array( 'changed' => true );
			}
			Early_Qt::keep_index( $order_id, null !== $order ? $ids : array(), null !== $order ? array_intersect( $quiet['lines'], $out ) : null ); // (The others are gone, or tied to a group.)
			return array( 'changed' => false );
		};
		$got = $held ? $do() : self::locked( $store, $do );
		return ! empty( $got['changed'] );
	}

	/**
	 * The Undo of a check-in of such an order gives its fish back to the
	 * record: "not checked in yet" again, on the QT start its group had
	 * (follow_group()). Only when that line has no fish left: a late bag taken
	 * back, or the part of a split in another tank, leaves the line in, and
	 * nothing of the record changes. Of a closed order nothing runs: it sleeps
	 * (Early_Qt::asleep()) until it is opened again.
	 *
	 * @param object $store    Store.
	 * @param int    $stay_id  The group whose arrival was just taken back.
	 * @param string $today    Site date.
	 * @param int    $actor_id Who.
	 */
	public static function given_back( $store, $stay_id, $today, $actor_id = 0 ) {
		$group = self::group_before( $store, (int) $stay_id, $today, Settings::get() );
		if ( null === $group ) {
			return;
		}
		self::locked(
			$store,
			static function () use ( $store, $stay_id, $today, $actor_id, $group ) {
				$settings = Settings::get();
				$id       = $group['note']['order'];
				$order    = $store->order( $id );
				$state    = null !== $order ? Early_Qt::record( $store, $id ) : null;
				if ( null === $state ) {
					return array();
				}
				$facts = self::facts( $store, $order, $today, $settings );
				$line  = (int) array_search( (int) $stay_id, $facts['emptied'], true );
				if ( $line > 0 && '' === Qt_Start::pending_day( $id ) ) {
					Qt_Start::keep_pending( $id, self::group_day( $store, (int) $stay_id, $group, $today, $settings )[0] ); // The check-in used the kept day up: the next one takes it again, also when nothing runs.
				}
				if ( ! $state['run'] && ! $state['stopped'] ) {
					return array();
				}
				if ( $line > 0 && isset( Early_Qt::index()[ $id ] ) && 'closed' !== (string) $order['status'] ) {
					self::follow_group( $store, $order, $state, (int) $stay_id, $group, $facts, $today, $settings, $actor_id );
				} elseif ( $line > 0 && ! isset( Early_Qt::index()[ $id ] ) ) {
					// Nothing of the order was left to count: it sleeps with this line, and settle() wakes it when that waits.
					$quiet = Early_Qt::asleep( $id );
					Early_Qt::keep_index( $id, $state['ids'], array_merge( null !== $quiet ? $quiet['lines'] : array(), array( $line ) ) );
				}
				self::settle( $store, $id, $today, $settings, true, $actor_id );
				return array();
			},
			true
		);
	}

	/**
	 * What the Undo of an arrival left of a group that came from such an
	 * order (null = it did not): note = its hidden note (the last one),
	 * before = its events before that Undo, at = when it was taken back. A
	 * group of the phone's bags has no such note: put in before the QT of the
	 * order ran, it says itself where it stood and since when it was known.
	 *
	 * @param object $store    Store.
	 * @param int    $stay_id  The group.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{note: array, before: array[], at: string}|null
	 */
	private static function group_before( $store, $stay_id, $today, array $settings ) {
		$events = (array) $store->events( $stay_id );
		$note   = null;
		$undone = 0;
		$at     = '';
		foreach ( $events as $event ) {
			$read = Early_Qt::group_note( (string) ( $event['note'] ?? '' ) );
			$note = null !== $read && ( null === $note || $note['id'] < (int) $event['id'] ) ? $read + array( 'id' => (int) $event['id'] ) : $note;
			if ( 'arrival' === (string) $event['type'] && 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) && (int) $event['id'] > $undone ) {
				$undone = (int) $event['id'];
				$at     = (string) ( $event['created_at'] ?? '' );
			}
		}
		$before = array();
		foreach ( $events as $event ) {
			if ( 0 === $undone || (int) $event['id'] < $undone ) {
				$before[] = $event;
			}
		}
		if ( null === $note ) {
			$stay  = Early_Qt::orders() ? $store->stay( $stay_id, $today, $settings ) : null;
			$order = (int) ( $stay['batch_order_id'] ?? 0 );
			$tank  = in_array( $order, Early_Qt::orders(), true ) ? $store->tank( (int) Replay::state( $stay, $before, $today )['tank_id'] ) : null;
			$setup = null !== $tank ? Store::stay_setup( array( 'events' => $before ), (int) $tank['id'] ) : 0; // (A temporary tank may be taken down since.)
			$known = Missed::first_known( $before );
			if ( ( 0 === $setup && ! Temp_Tanks::takes_arrivals( $tank ) ) || ! Replay::is_date( $known ) ) {
				return null;
			}
			$note = array(
				'order' => $order,
				'water' => $setup > 0 ? 's' . $setup : Missed::tank_water( $tank ),
				'first' => $known,
				'known' => $known,
			);
		}
		return array(
			'note'   => $note,
			'before' => $before,
			'at'     => $at,
		);
	}

	/**
	 * The QT start a group had before its arrival was taken back, and the
	 * day that was last changed.
	 *
	 * @param object $store    Store.
	 * @param int    $stay_id  The group.
	 * @param array  $group    group_before().
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return string[] Both Y-m-d.
	 */
	private static function group_day( $store, $stay_id, array $group, $today, array $settings ) {
		$stay  = (array) $store->stay( (int) $stay_id, $today, $settings );
		$tz    = Clean_Room::timezone();
		$fence = (int) get_option( Store::QT_START_FENCE_OPTION, 0 );
		return array(
			(string) Replay::state( $stay, $group['before'], $today, array( 'tz' => $tz, 'qt_start_fence' => $fence ) )['qt_start_date'],
			(string) Missed::day_one_changed( $stay, Early_Qt::known_events( $group['before'] )[0], $today, $tz, $fence ),
		);
	}

	/**
	 * The record goes on from the QT start a group had whose check-in was
	 * taken back — also when that was moved since (the QT start card, an
	 * answer under Missed), which the record did not hear while nothing was
	 * left to count. Then it is one more press, with the group's own days
	 * (Early_Qt::marker()). Other fish of the order still to count in that
	 * water keep their day: one order has one QT start in one water. The
	 * caller holds the lock.
	 *
	 * @param object $store    Store.
	 * @param array  $order    The order with its lines.
	 * @param array  $state    Its record.
	 * @param int    $stay_id  The group.
	 * @param array  $group    group_before().
	 * @param array  $facts    facts().
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @param int    $actor_id Who.
	 * @param int[]  $with     Groups of the order given back in the same moment: their lines are no "other fish".
	 */
	private static function follow_group( $store, array $order, array $state, $stay_id, array $group, array $facts, $today, array $settings, $actor_id, array $with = array() ) {
		if ( ! $state['run'] ) {
			return;
		}
		$note = $group['note'];
		$was  = $state['set'][ $note['water'] ] ?? null;
		list( $qt, $changed ) = self::group_day( $store, (int) $stay_id, $group, $today, $settings );
		if ( ! Replay::is_date( $qt ) ) {
			return;
		}
		$days = array( $note['first'], max( $note['known'], $changed ) );
		if ( null !== $was && $was['qt'] === $qt && array( $was['first'], $was['known'] ) === $days ) {
			return; // The QT start never moved, or it was moved back before anything was judged on another day.
		}
		$with[] = (int) $stay_id;
		$wait   = array_column( $facts['lines'], 'id' );
		$all    = self::facts( $store, $order, $today, $settings, true );
		$others = array(); // Waters another line of the order stands in: their day is its own.
		foreach ( $all['lines'] as $line ) {
			if ( (int) $line['stay_id'] === (int) $stay_id ) {
				continue;
			}
			$own = array_intersect_key( $all['named'][ (int) $line['id'] ], $state['set'] );
			$own = $own ? $own : array_flip( Early_Qt::ticked( $state['set'] ) );
			if ( null !== $was && isset( $own[ $note['water'] ] ) && in_array( $line['id'], $wait, true ) && ! in_array( (int) $line['stay_id'], $with, true ) ) {
				return; // Others wait there: their day stays.
			}
			$others += $own;
		}
		unset( $others[ $note['water'] ] );
		$set = array();
		foreach ( $state['set'] + array( $note['water'] => array( 'tick' => false ) ) as $water => $info ) {
			// A water where no line stands has nobody's day: it takes these fish's too (their temporary tank may be taken down).
			$set[ $water ] = isset( $others[ $water ] ) ? array_intersect_key( $info, array( 'tick' => 1, 'qt' => 1 ) ) : array(
				'tick' => $info['tick'],
				'qt'   => $qt,
				'days' => $days,
			);
		}
		ksort( $set );
		if ( self::start( $store, $order, $set, $state, $facts, self::base( $actor_id ) ) ) {
			Qt_Start::keep_pending( $note['order'], Early_Qt::main_day( $set ) );
		}
	}

	/**
	 * The lines of an order that are counted at the desk again: their
	 * check-in, or their bags, were taken back, and while the order has a
	 * record the phone may send to the desk — so the order page gives them the
	 * boxes a line with no group has (Received, DOA, Tank), also one that says
	 * "did not come" by mistake. None — and nothing read — for an order with
	 * no record: there these stay plain figures, as before.
	 *
	 * Each has the tank its Tank box shows (null = auto): the one stored on the
	 * line, where the check-in puts its fish again. Beside the Spa tanks these
	 * boxes offer the temporary tanks the QT of the order runs in, also when
	 * another tank was typed and saved: the fish can go back.
	 *
	 * @param object $store   Store.
	 * @param array  $order   The order with its lines.
	 * @param array  $emptied Orders::emptied_lines().
	 * @return array{0: array<int, array|null>, 1: array[]} Line id => the tank its box shows; the temporary tanks offered.
	 */
	private static function count_again( $store, array $order, array $emptied ) {
		$out = array();
		if ( ! $emptied || ! self::recorded( $order ) ) {
			return array( $out, array() );
		}
		$quiet = Early_Qt::asleep( (int) $order['id'] );
		$state = null !== $quiet ? ( Early_Qt::states( (array) $store->early_rows( $quiet['ids'] ) )[ (int) $order['id'] ] ?? null ) : Early_Qt::of( $store, (int) $order['id'] );
		$temp  = array_values(
			array_filter(
				(array) $store->tanks(),
				static function ( $tank ) use ( $state ) {
					return Layout::is_slot( $tank ) && Temp_Tanks::takes_arrivals( $tank ) && isset( $state['set'][ Missed::tank_water( $tank ) ] );
				}
			)
		);
		$tanks = array_column( array_merge( Orders::spa_tanks( $store ), $temp ), null, 'id' );
		foreach ( (array) $order['lines'] as $line ) {
			if ( isset( $emptied[ (int) $line['id'] ] ) ) {
				$out[ (int) $line['id'] ] = $tanks[ (int) ( $line['tank_id'] ?? 0 ) ] ?? null;
			}
		}
		return array( $out, $temp );
	}

	/**
	 * Whether the index names an open order: its QT runs, is stopped or sleeps.
	 *
	 * @param array $order The order.
	 * @return bool
	 */
	private static function recorded( array $order ) {
		$id = (int) ( $order['id'] ?? 0 );
		return 'closed' !== (string) $order['status'] && ( isset( Early_Qt::index()[ $id ] ) || null !== Early_Qt::asleep( $id ) );
	}

	/**
	 * What was typed in those boxes (count_again()) on the order page: the
	 * lines' own Save keeps the figures of a line that has a group, so the
	 * Save writes these itself (Admin_Workbook::save_order()). A Tank box left
	 * as it was drawn changes no tank. [] — and nothing read — for an order
	 * with no record.
	 *
	 * @param object  $store    Store.
	 * @param array   $order    The order with its lines as stored before the Save.
	 * @param array[] $lines    The lines of the Save (Orders::normalize_lines()).
	 * @param array[] $raw      The same as posted: a page drawn without the boxes says nothing of them.
	 * @param string  $today    Site date.
	 * @param array   $settings Settings.
	 * @return array<int, array{received: int|null, doa: int, stay_id: int, tank_id: int}> By line id, only those that changed.
	 */
	public static function typed_again( $store, array $order, array $lines, array $raw, $today, array $settings ) {
		$out = array();
		if ( ! self::recorded( $order ) || ! array_filter( array_column( (array) $order['lines'], 'stay_id' ) ) ) {
			return $out;
		}
		$again  = self::count_again( $store, $order, Orders::emptied_lines( $store, (array) $order['lines'], $today, $settings ) )[0];
		$stored = array_column( (array) $order['lines'], null, 'id' );
		$posted = array_column( array_filter( $raw, 'is_array' ), null, 'id' );
		foreach ( $lines as $line ) {
			$id = (int) $line['id'];
			if ( ! array_key_exists( $id, $again ) || ! isset( $posted[ $id ]['qty_received'], $posted[ $id ]['qty_doa'], $posted[ $id ]['tank_id'] ) ) {
				continue;
			}
			$was = $stored[ $id ];
			$now = array(
				'received' => $line['qty_received'],
				'doa'      => (int) $line['qty_doa'],
				'stay_id'  => (int) $was['stay_id'],
				'tank_id'  => (int) $line['tank_id'] === (int) ( $again[ $id ]['id'] ?? 0 ) ? (int) $was['tank_id'] : (int) $line['tank_id'],
			);
			if ( $was['qty_received'] !== $now['received'] || (int) $was['qty_doa'] !== $now['doa'] || (int) $was['tank_id'] !== $now['tank_id'] ) {
				$out[ $id ] = $now;
			}
		}
		return $out;
	}
}
