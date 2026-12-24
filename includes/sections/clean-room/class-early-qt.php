<?php
/**
 * The QT runs before the count (0.46.42): a fish order whose QT start day
 * is set and whose fish are not checked in yet. "I want to be able to
 * still start the QT and not have the whole system wait on me to check
 * them in." From that day To do asks for their copper, medications, tests
 * and feeding, and the missed steps are watched, as for fish checked in.
 *
 * NOTHING OF THE FISH IS WRITTEN: no group, no count, no line, no cost,
 * nothing a customer or the shop reads. What is stored is
 * - the record: a tank-log note on each water these fish stand in — a
 *   sentence for History and a hidden marker (marker()) —, one set of
 *   notes ("generation") per press: run (start or change), stop, off
 *   (Take back). The newest one still standing says what runs;
 * - the index (OPTION): fish order => the ids of its notes. It only says
 *   whether to look; without it every screen reads and shows exactly what
 *   it did before. An order whose uncounted lines all say "did not come"
 *   sleeps in it (asleep()): nothing is read for it, and a count corrected
 *   later wakes it as it was;
 * - at the check-in one hidden note per new group (Replay::NOTE_EARLY),
 *   which carries the record's days into the group's own events.
 *
 * Everything else is worked out on every read: one stand-in per order and
 * water (stand_ins()), an array with the fields of a group and an id below
 * 0, handed BESIDE the groups to To do, the missed steps, the dose sums and
 * the shelf's look ahead — never into a tank, never to a reader of stock,
 * prices, costs, Stats or the shop.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

use FisHotel\Misc\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Class Early_Qt
 */
class Early_Qt {

	/**
	 * Option (autoload — so a site that has none asks nothing for it,
	 * index()): fish order id => the tank-log ids of its record. Absent
	 * while no order's QT runs before its count. Lost, it is built again
	 * from the notes (find_again()). An order that sleeps has { ids, lines }
	 * instead of the ids (asleep()).
	 *
	 * @var string
	 */
	const OPTION = 'fishotel_cleanroom_early_qt';

	/**
	 * What starts the hidden part of a record note (as Missed::MARK, its
	 * own word: neither reads the other's).
	 *
	 * @var string
	 */
	const MARK = ' · earlyqt:';

	/**
	 * At most this many fish are named in a line; the rest are counted.
	 *
	 * @var int
	 */
	const MAX_NAMES = 3;

	/* ============================================================== */
	/*  The index                                                      */
	/* ============================================================== */

	/**
	 * The option as stored: order id => { ids, lines } (lines: null = its QT
	 * may run; else it sleeps, see asleep()). Read from the options
	 * WordPress loads with every page: no query of its own when there is
	 * none.
	 *
	 * @return array<int, array{ids: int[], lines: int[]|null}>
	 */
	private static function entries() {
		if ( function_exists( 'wp_load_alloptions' ) ) {
			$loaded = wp_load_alloptions();
			if ( is_array( $loaded ) && ! isset( $loaded[ self::OPTION ] ) ) {
				return array();
			}
		}
		$ints = static function ( $list ) {
			return array_values( array_unique( array_filter( array_map( 'intval', array_filter( (array) $list, 'is_scalar' ) ) ) ) );
		};
		$raw  = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		$out  = array();
		foreach ( is_array( $raw ) ? $raw : array() as $order_id => $entry ) {
			$sleeps = is_array( $entry ) && isset( $entry['ids'], $entry['lines'] );
			$ids    = $ints( $sleeps ? $entry['ids'] : $entry );
			if ( (int) $order_id > 0 && $ids ) {
				$out[ (int) $order_id ] = array(
					'ids'   => $ids,
					'lines' => $sleeps ? $ints( $entry['lines'] ) : null,
				);
			}
		}
		return $out;
	}

	/**
	 * The index: order id => note ids (empty = nothing runs early).
	 *
	 * @return array<int, int[]>
	 */
	public static function index() {
		$out = array();
		foreach ( self::entries() as $order_id => $entry ) {
			if ( null === $entry['lines'] ) {
				$out[ $order_id ] = $entry['ids'];
			}
		}
		return $out;
	}

	/**
	 * The orders the option names, awake or asleep.
	 *
	 * @return int[]
	 */
	public static function orders() {
		return array_keys( self::entries() );
	}

	/**
	 * An order whose QT ran and that has no fish left to count, but a line
	 * that says "did not come" (Received 0): its note ids and those lines —
	 * lines may be empty: only fish of the phone's bags, put in before the QT
	 * ran, keep it here (their group knows nothing of the record). Null for
	 * any other order. No screen reads anything for it; when such a line
	 * waits for its fish again the QT goes on as it was
	 * (Early_Qt_Order::settle()).
	 *
	 * @param int $order_id Order.
	 * @return array{ids: int[], lines: int[]}|null
	 */
	public static function asleep( $order_id ) {
		$entry = self::entries()[ (int) $order_id ] ?? null;
		return null !== $entry && null !== $entry['lines'] ? $entry : null;
	}

	/**
	 * Forget what this request loaded of the options at its start: the next
	 * read says what is stored now. Every press does it once it holds the
	 * lock, so two people pressing at the same moment never lose one
	 * another's (both options are read and written whole).
	 */
	public static function fresh() {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( Qt_Start::PENDING_OPTION, 'options' );
		}
	}

	/**
	 * Keep (or, with none, drop) one order's note ids. No entry left: the
	 * option goes. The caller holds the lock and called fresh().
	 *
	 * @param int        $order_id Order.
	 * @param int[]      $ids      Its notes.
	 * @param int[]|null $lines    Lines that "did not come": it sleeps (asleep()).
	 */
	public static function keep_index( $order_id, array $ids, $lines = null ) {
		$all = array();
		foreach ( self::entries() as $id => $entry ) {
			$all[ $id ] = null === $entry['lines'] ? $entry['ids'] : $entry;
		}
		$was = $all;
		if ( $ids ) {
			$ids                    = array_values( array_unique( array_map( 'intval', $ids ) ) );
			$all[ (int) $order_id ] = null === $lines ? $ids : array(
				'ids'   => $ids,
				'lines' => array_values( array_unique( array_map( 'intval', $lines ) ) ),
			);
		} else {
			unset( $all[ (int) $order_id ] );
		}
		if ( $all === $was ) {
			return;
		}
		ksort( $all );
		if ( $all ) {
			update_option( self::OPTION, $all, true );
		} else {
			delete_option( self::OPTION );
		}
	}

	/**
	 * What the records were read from, as a key for a reader's memo ('' =
	 * nothing runs early).
	 *
	 * @param object $store Store.
	 * @return string
	 */
	public static function stamp( $store ) {
		$index = self::index();
		return $index ? md5( serialize( $index ) ) . '|' . ( is_object( $store ) && method_exists( $store, 'early_generation' ) ? (string) $store->early_generation() : '' ) : '';
	}

	/* ============================================================== */
	/*  The record: the marker and what it says                        */
	/* ============================================================== */

	/**
	 * The hidden part of a record note:
	 * " · earlyqt:run|o41|3|2027-01-02|b12t2027-01-04,b14l2027-01-04" —
	 * the order, the press (1, 2, …), Received, and every water of that
	 * press with the QT start there ("t": a building ticked for the lines
	 * with no tank, "l": only lines that name a tank in it) — and, where a
	 * check-in was taken back, "~<first>~<known>": the two days of states()
	 * as that group had them (Early_Qt_Order::given_back());
	 * " · earlyqt:stop|o41|4"; " · earlyqt:off|o41|5|4" (press 5 takes back
	 * press 4).
	 *
	 * @param string $verb     run|stop|off.
	 * @param int    $order_id Order.
	 * @param int    $gen      The press.
	 * @param string $received Received day (run).
	 * @param array  $set      water => { tick, qt, days? [ first, known ] } (run).
	 * @param int    $of       The press taken back (off).
	 * @return string
	 */
	public static function marker( $verb, $order_id, $gen, $received = '', array $set = array(), $of = 0 ) {
		$parts = array( (string) $verb, 'o' . (int) $order_id, (int) $gen );
		if ( 'run' === $verb ) {
			$waters = array();
			foreach ( $set as $water => $info ) {
				$waters[] = $water . ( ! empty( $info['tick'] ) ? 't' : 'l' ) . $info['qt'] . ( ! empty( $info['days'] ) ? '~' . implode( '~', $info['days'] ) : '' );
			}
			$parts[] = (string) $received;
			$parts[] = implode( ',', $waters );
		} elseif ( 'off' === $verb ) {
			$parts[] = (int) $of;
		}
		return self::MARK . implode( '|', $parts );
	}

	/**
	 * Read a note's marker (pure): null when it carries none, or a broken
	 * one (then it is an ordinary note).
	 *
	 * @param string $note Log note.
	 * @return array{verb: string, order: int, gen: int, received: string, set: array, of: int}|null
	 */
	public static function parse( $note ) {
		$note = (string) $note;
		$at   = strrpos( $note, self::MARK );
		if ( false === $at ) {
			return null;
		}
		$parts = explode( '|', substr( $note, $at + strlen( self::MARK ) ) );
		$sizes = array(
			'run'  => 5,
			'stop' => 3,
			'off'  => 4,
		);
		if ( ( $sizes[ $parts[0] ] ?? 0 ) !== count( $parts ) || 1 !== preg_match( '/^o[1-9][0-9]*$/', $parts[1] ) || ! ctype_digit( $parts[2] ) || (int) $parts[2] < 1 ) {
			return null;
		}
		$out = array(
			'verb'     => $parts[0],
			'order'    => (int) substr( $parts[1], 1 ),
			'gen'      => (int) $parts[2],
			'received' => '',
			'set'      => array(),
			'of'       => 0,
		);
		if ( 'off' === $out['verb'] ) {
			$out['of'] = ctype_digit( $parts[3] ) ? (int) $parts[3] : 0;
			return $out['of'] > 0 ? $out : null;
		}
		if ( 'run' === $out['verb'] ) {
			$out['received'] = $parts[3];
			foreach ( explode( ',', $parts[4] ) as $one ) {
				$day = '[0-9]{4}-[0-9]{2}-[0-9]{2}';
				if ( 1 !== preg_match( "/^([bs][1-9][0-9]*)([tl])($day)(?:~($day)~($day))?$/", $one, $m ) || count( array_filter( array_slice( $m, 3 ), array( Replay::class, 'is_date' ) ) ) !== count( $m ) - 3 ) {
					return null;
				}
				$out['set'][ $m[1] ] = array(
					'tick' => 't' === $m[2],
					'qt'   => $m[3],
				) + ( isset( $m[5] ) ? array( 'days' => array( $m[4], $m[5] ) ) : array() );
			}
			if ( ! Replay::is_date( $out['received'] ) || ! $out['set'] ) {
				return null;
			}
		}
		return $out;
	}

	/**
	 * A note without its marker: the sentence History shows.
	 *
	 * @param string $note Log note.
	 * @return string
	 */
	public static function strip( $note ) {
		return null === self::parse( $note ) ? (string) $note : rtrim( substr( (string) $note, 0, (int) strrpos( (string) $note, self::MARK ) ) );
	}

	/**
	 * What the record notes of some orders say (pure): per order its presses
	 * folded in order. gen = the last press, last = that press (verb, gen,
	 * at: when, UTC), run / stopped = what stands now, received, set = the
	 * waters that run, each with its QT start (qt), whether it is a ticked
	 * building (tick), and two days every reader of the missed steps needs:
	 * first = the day these fish were first known in that water (not
	 * interrupted since by a Stop or another building: a day To do asked
	 * nothing is never a missed one), known = the later of it and the day
	 * their QT start there last changed (as Missed reads a group's own
	 * events: first_known(), day_one_changed()). ids = its notes.
	 *
	 * @param array[] $rows Log rows (id, note, created_at).
	 * @param mixed   $tz   Zone (null = the site's).
	 * @return array<int, array>
	 */
	public static function states( array $rows, $tz = null ) {
		$tz   = null === $tz ? Clean_Room::timezone() : $tz;
		$gens = array();
		$ids  = array();
		usort(
			$rows,
			static function ( $a, $b ) {
				return (int) ( $a['id'] ?? 0 ) - (int) ( $b['id'] ?? 0 );
			}
		);
		foreach ( $rows as $row ) {
			$mark = self::parse( (string) ( $row['note'] ?? '' ) );
			if ( null !== $mark ) {
				$ids[ $mark['order'] ][] = (int) ( $row['id'] ?? 0 );
			}
			if ( null !== $mark && ! isset( $gens[ $mark['order'] ][ $mark['gen'] ] ) ) {
				$gens[ $mark['order'] ][ $mark['gen'] ] = $mark + array(
					'at'  => (string) ( $row['created_at'] ?? '' ),
					'day' => Replay::event_date( (string) ( $row['created_at'] ?? '' ), $tz ),
				);
			}
		}
		$out = array();
		foreach ( $gens as $order_id => $list ) {
			ksort( $list );
			$off   = array();
			$track = array(); // water => { qt ('' = not running), first, changed, gone }
			$done  = array();
			$now   = null;
			foreach ( $list as $gen => $one ) {
				if ( 'off' === $one['verb'] ) {
					$off[ $one['of'] ] = true;
				} else {
					$done[] = $gen;
				}
				$now = null;
				foreach ( $done as $g ) {
					$now = isset( $off[ $g ] ) ? $now : $list[ $g ];
				}
				$set = null !== $now && 'run' === $now['verb'] ? $now['set'] : array();
				$day = (string) $one['day'];
				foreach ( array_unique( array_merge( array_keys( $track ), array_keys( $set ) ) ) as $water ) {
					$was = $track[ $water ] ?? null;
					$qt  = isset( $set[ $water ] ) ? (string) $set[ $water ]['qt'] : '';
					if ( 'run' === $one['verb'] && ! empty( $set[ $water ]['days'] ) ) {
						$track[ $water ] = array(
							'qt'      => $qt,
							'last'    => $qt,
							'first'   => (string) $set[ $water ]['days'][0], // Said by the press itself: fish of a check-in taken back.
							'changed' => (string) $set[ $water ]['days'][1],
							'gone'    => '',
						);
						continue;
					}
					if ( null === $was || ( '' === $was['qt'] && '' !== $qt && $was['gone'] !== $day ) ) {
						$track[ $water ] = array(
							'qt'      => $qt,
							'last'    => $qt,
							'first'   => $day,
							'changed' => $day,
							'gone'    => '',
						);
						continue;
					}
					if ( '' === $qt ) {
						$track[ $water ]['gone'] = '' !== $was['qt'] ? $day : $was['gone'];
					} elseif ( $qt !== $was['last'] ) {
						$track[ $water ]['changed'] = $day;
						$track[ $water ]['last']    = $qt;
					}
					$track[ $water ]['qt'] = $qt;
				}
			}
			$last = end( $list );
			$run  = null !== $now && 'run' === $now['verb'];
			$out[ $order_id ] = array(
				'order'    => (int) $order_id,
				'ids'      => $ids[ $order_id ],
				'gen'      => (int) $last['gen'],
				'last'     => array(
					'verb' => (string) $last['verb'],
					'gen'  => (int) $last['gen'],
					'at'   => (string) $last['at'],
				),
				'run'      => $run,
				'stopped'  => null !== $now && 'stop' === $now['verb'],
				'received' => $run ? (string) $now['received'] : '',
				'set'      => array(),
			);
			foreach ( $run ? $now['set'] : array() as $water => $info ) {
				unset( $info['days'] );
				$out[ $order_id ]['set'][ $water ] = $info + array(
					'first' => (string) $track[ $water ]['first'],
					'known' => max( (string) $track[ $water ]['first'], (string) $track[ $water ]['changed'] ),
				);
			}
		}
		return $out;
	}

	/**
	 * One order's record as it stands (fresh from its notes; null = it has
	 * none). Nothing is read for an order the index does not name.
	 *
	 * @param object $store    Store.
	 * @param int    $order_id Order.
	 * @return array|null states()'s entry.
	 */
	public static function of( $store, $order_id ) {
		$ids = self::index()[ (int) $order_id ] ?? array();
		if ( ! $ids || ! method_exists( $store, 'early_rows' ) ) {
			return null;
		}
		return self::states( (array) $store->early_rows( $ids ) )[ (int) $order_id ] ?? null;
	}

	/**
	 * An order's record also when the index does not name it any more (every
	 * fish was counted, or the index was lost): from its notes. A new start
	 * goes on from there — the next press, and the days these fish were
	 * known since —, it never begins at press 1 again. Reads the log once
	 * for an order the index does not know; never for a screen drawn every
	 * day.
	 *
	 * @param object $store    Store.
	 * @param int    $order_id Order.
	 * @return array|null states()'s entry.
	 */
	public static function record( $store, $order_id ) {
		$state = self::of( $store, $order_id );
		return null !== $state || ! method_exists( $store, 'early_notes' ) ? $state : ( self::states( (array) $store->early_notes( (int) $order_id ) )[ (int) $order_id ] ?? null );
	}

	/**
	 * Whether an order's QT runs and some of its fish are not counted yet.
	 *
	 * @param object $store    Store.
	 * @param int    $order_id Order.
	 * @return bool
	 */
	public static function running( $store, $order_id ) {
		$state = self::of( $store, $order_id );
		return null !== $state && $state['run'];
	}

	/**
	 * The day an order's record starts on: the earliest of its waters.
	 *
	 * @param array $set A state's set.
	 * @return string Y-m-d ('' = none).
	 */
	public static function main_day( array $set ) {
		$days = array_column( $set, 'qt' );
		return $days ? (string) min( $days ) : '';
	}

	/**
	 * Build the index entry of one order again from its notes (a lost index;
	 * an Undo that gives a line back). Reads the log once. The caller holds
	 * the lock and called fresh().
	 *
	 * @param object $store    Store.
	 * @param int    $order_id Order.
	 * @return array|null Its record.
	 */
	public static function find_again( $store, $order_id ) {
		$state = self::record( $store, $order_id );
		if ( null === $state || ( ! $state['run'] && ! $state['stopped'] ) ) {
			return null;
		}
		self::keep_index( $order_id, $state['ids'] );
		return $state;
	}

	/**
	 * After any event of a group is recorded: the Undo of an arrival that
	 * came from such an order gives its line back to the record (the index
	 * is built again). Any other event returns at once, without a query.
	 *
	 * @param int   $stay_id Group.
	 * @param int   $event_id Event.
	 * @param array $data    Event row.
	 * @param array $state   Group's state after it.
	 */
	public static function on_event_recorded( $stay_id = 0, $event_id = 0, $data = array(), $state = array() ) {
		unset( $event_id, $state );
		if ( ! is_array( $data ) || 'arrival' !== (string) ( $data['type'] ?? '' ) || 0 !== strpos( (string) ( $data['note'] ?? '' ), Replay::NOTE_UNDO ) || ! Store::tables_exist() ) {
			return;
		}
		try {
			Early_Qt_Order::given_back( new Store(), (int) $stay_id, Clean_Room::today(), (int) ( $data['actor_id'] ?? 0 ) );
		} catch ( \Throwable $e ) {
			unset( $e ); // Never a broken write for the screen that made it.
		}
	}

	/* ============================================================== */
	/*  The hidden note a group of the check-in carries                */
	/* ============================================================== */

	/**
	 * The member name of an order's fish in one water, in an answer's marker
	 * (Missed::members()): "o41b12".
	 *
	 * @param int    $order_id Order.
	 * @param string $water    Water key.
	 * @return string
	 */
	public static function member( $order_id, $water ) {
		return 'o' . (int) $order_id . (string) $water;
	}

	/**
	 * The note a new group gets at the check-in: "early_qt:o41b12|<first
	 * known>|<known>|<QT start>".
	 *
	 * @param int    $order_id Order.
	 * @param string $water    The water it is checked in to.
	 * @param array  $info     The record's entry of that water (first, known, qt).
	 * @return string
	 */
	public static function note_for( $order_id, $water, array $info ) {
		return Replay::NOTE_EARLY . implode( '|', array( self::member( $order_id, $water ), $info['first'], $info['known'], $info['qt'] ) );
	}

	/**
	 * Read such a note (pure; null = another note).
	 *
	 * @param string $note Event note.
	 * @return array{member: string, order: int, water: string, first: string, known: string, qt: string}|null
	 */
	public static function group_note( $note ) {
		if ( 0 !== strpos( (string) $note, Replay::NOTE_EARLY ) ) {
			return null;
		}
		$parts = explode( '|', substr( (string) $note, strlen( Replay::NOTE_EARLY ) ) );
		if ( 4 !== count( $parts ) || 1 !== preg_match( '/^o([1-9][0-9]*)([bs][1-9][0-9]*)$/', $parts[0], $m ) || ! Replay::is_date( $parts[1] ) || ! Replay::is_date( $parts[2] ) || ! Replay::is_date( $parts[3] ) ) {
			return null;
		}
		return array(
			'member' => $parts[0],
			'order'  => (int) $m[1],
			'water'  => $m[2],
			'first'  => $parts[1],
			'known'  => $parts[2],
			'qt'     => $parts[3],
		);
	}

	/**
	 * The groups' events as the missed steps read them (pure): what a
	 * check-in of an order whose QT ran already wrote — its arrival, its QT
	 * start, its split, up to and with its early_qt: note — was known since
	 * the day the record says, not since the day it was typed. So a group
	 * checked in days later is judged as one checked in on the day it came.
	 * And the part of a Split plan that the check-in moved to another tank
	 * stood in that tank from the start: it never moved between buildings.
	 * No such note: the events as given.
	 *
	 * @param array[] $events Store::clock_events().
	 * @return array{0: array[], 1: array<int, array>} the events, and group id => group_note().
	 */
	public static function known_events( array $events ) {
		$notes = array();
		foreach ( $events as $event ) {
			if ( 'note' === (string) ( $event['type'] ?? '' ) ) {
				$note = self::group_note( (string) ( $event['note'] ?? '' ) );
				$id   = (int) ( $event['stay_id'] ?? 0 );
				if ( null !== $note && ( ! isset( $notes[ $id ] ) || $notes[ $id ]['id'] < (int) $event['id'] ) ) {
					$notes[ $id ] = $note + array( 'id' => (int) $event['id'] );
				}
			}
		}
		if ( ! $notes ) {
			return array( $events, array() );
		}
		$came = array(); // Group => [ its arrival, its split move ] of that check-in.
		foreach ( $events as $at => $event ) {
			$id   = (int) ( $event['stay_id'] ?? 0 );
			$note = $notes[ $id ] ?? null;
			if ( null === $note || (int) $event['id'] > $note['id'] ) {
				continue;
			}
			$events[ $at ]['created_at'] = Store::site_noon_utc( $note['first'] );
			if ( 'arrival' === (string) $event['type'] && (int) $event['qty'] > 0 ) {
				$came[ $id ] = array( $at, null );
			} elseif ( isset( $came[ $id ] ) && 'move' === (string) $event['type'] && null === $event['qty'] ) {
				$came[ $id ][1] = $at;
			}
		}
		foreach ( $came as $pair ) {
			if ( null !== $pair[1] ) {
				foreach ( array( 'to_tank_id', 'to_setup_id' ) as $field ) {
					$events[ $pair[0] ][ $field ] = $events[ $pair[1] ][ $field ];
				}
				unset( $events[ $pair[1] ] );
			}
		}
		return array( array_values( $events ), $notes );
	}

	/* ============================================================== */
	/*  The stand-ins                                                  */
	/* ============================================================== */

	/**
	 * The stand-ins of every order whose QT runs before its count, for a
	 * store ([] at once, without a query, when there is none). Kept for the
	 * request while nothing they are read from was written.
	 *
	 * @param object  $store Store (or the tests' fake).
	 * @param string  $today Site date.
	 * @param array[] $stays Every open group.
	 * @param array[] $tanks Every tank.
	 * @return array[] stand_ins().
	 */
	public static function waiting( $store, $today, array $stays, array $tanks ) {
		$index = self::index();
		if ( ! $index || ! is_object( $store ) || ! method_exists( $store, 'early_rows' ) || ! Replay::is_date( $today ) ) {
			return array();
		}
		$key = spl_object_hash( $store ) . '|' . (string) $today . '|' . self::stamp( $store );
		if ( ! isset( self::$memo[ $key ] ) ) {
			try {
				self::$memo = array( $key => self::read( $store, $index, (string) $today, $stays, $tanks ) );
			} catch ( \Throwable $e ) {
				return array(); // The lists draw without them rather than not at all.
			}
		}
		return self::$memo[ $key ];
	}

	/**
	 * See waiting().
	 *
	 * @var array<string, array>
	 */
	private static $memo = array();

	/**
	 * The reads behind waiting(): the notes, the orders, their lines (and
	 * the Split plans, an option).
	 *
	 * @param object  $store Store.
	 * @param array   $index index().
	 * @param string  $today Site date.
	 * @param array[] $stays Open groups.
	 * @param array[] $tanks Tanks.
	 * @return array[]
	 */
	private static function read( $store, array $index, $today, array $stays, array $tanks ) {
		$states = array_filter(
			array_intersect_key( self::states( (array) $store->early_rows( array_merge( ...array_values( $index ) ) ) ), $index ),
			static function ( $state ) {
				return $state['run'];
			}
		);
		if ( ! $states ) {
			return array();
		}
		$orders = array_column( (array) $store->orders( array( 'ids' => array_keys( $states ) ) ), null, 'id' );
		$lines  = (array) $store->lines_for_orders( array_keys( $states ) );
		$alive  = array();
		foreach ( $stays as $stay ) {
			if ( (int) ( $stay['qty_live'] ?? 0 ) > 0 ) {
				$alive[ (int) $stay['id'] ] = true;
			}
		}
		$ids   = array();
		$asked = array();
		foreach ( $lines as $list ) {
			foreach ( $list as $line ) {
				$ids[] = (int) $line['id'];
				if ( ! empty( $line['stay_id'] ) && ! isset( $alive[ (int) $line['stay_id'] ] ) ) {
					$asked[] = $line; // Its group holds no fish: emptied by an Undo, or gone since.
				}
			}
		}
		$emptied = $asked ? self::given_back_lines( $store, $asked, Orders::emptied_lines( $store, $asked, $today, Settings::get() ) ) : array();
		return self::stand_ins( $states, $orders, $lines, Splits::plans( $ids ), $emptied, $tanks, $today );
	}

	/**
	 * Of the lines whose group an Undo emptied, those whose fish are to be
	 * counted again: all but a fish nobody ordered whose bags were put in, and
	 * taken back, on the phone (Unpack::line_state(): "none"). The same fish
	 * counted at the desk waits again: its line, with Ordered left blank,
	 * waited before the count too, whatever bag came after it. Reads a group's
	 * events only for a line with nothing ordered and nothing typed as
	 * Received.
	 *
	 * @param object|null     $store   Store (null = not asked: such a line does not wait).
	 * @param array[]         $lines   Lines.
	 * @param array<int, int> $emptied Orders::emptied_lines().
	 * @return array<int, int>
	 */
	public static function given_back_lines( $store, array $lines, array $emptied ) {
		foreach ( $emptied ? $lines : array() as $line ) {
			$id = (int) ( $line['id'] ?? 0 );
			if ( isset( $emptied[ $id ] ) && 0 === (int) ( $line['qty_ordered'] ?? 0 ) && ! isset( $line['qty_received'] ) && ( null === $store || self::only_bags( (array) $store->events( $emptied[ $id ] ) ) ) ) {
				unset( $emptied[ $id ] );
			}
		}
		return $emptied;
	}

	/**
	 * Whether every arrival of a group, taken back or not, was a bag of the
	 * phone (pure).
	 *
	 * @param array[] $events The group's events.
	 * @return bool
	 */
	private static function only_bags( array $events ) {
		foreach ( $events as $event ) {
			if ( 'arrival' === (string) $event['type'] && (int) $event['qty'] > 0 && ! Unpack::is_bag_note( (string) ( $event['note'] ?? '' ) ) ) {
				return false;
			}
		}
		return Unpack::has_bag_arrival( $events );
	}

	/**
	 * The lines of an order that are not counted yet: no group (or one an
	 * Undo emptied, whatever was ordered: the check-in takes it again like a
	 * line with no group), and not "did not come".
	 *
	 * @param array[]         $lines   Lines.
	 * @param array<int, int> $emptied given_back_lines().
	 * @return array[]
	 */
	public static function waiting_lines( array $lines, array $emptied ) {
		$out = array();
		foreach ( $lines as $line ) {
			if ( ( empty( $line['stay_id'] ) || isset( $emptied[ (int) ( $line['id'] ?? 0 ) ] ) ) && 'waiting' === Unpack::line_state( array( 'stay_id' => null ) + $line, 0 ) ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * The waters a line names itself: the tanks of its Split plan, else the
	 * tank typed on it ([] = none: "auto").
	 *
	 * @param array $line  Line (id, tank_id).
	 * @param array $plans Splits::plans().
	 * @param array $by_id Tanks by id.
	 * @return array<string, int[]> water => tank ids.
	 */
	public static function named_waters( array $line, array $plans, array $by_id ) {
		$tanks = array();
		$parts = $plans[ (int) ( $line['id'] ?? 0 ) ] ?? null;
		foreach ( is_array( $parts ) ? $parts : array() as $part ) {
			$tanks[] = (int) ( $part['tank_id'] ?? 0 );
		}
		if ( ! array_filter( $tanks ) ) {
			$tanks = array( (int) ( $line['tank_id'] ?? 0 ) );
		}
		$out = array();
		foreach ( array_unique( $tanks ) as $id ) {
			if ( isset( $by_id[ $id ] ) && Temp_Tanks::takes_arrivals( $by_id[ $id ] ) ) {
				$out[ Missed::tank_water( $by_id[ $id ] ) ][] = $id;
			}
		}
		unset( $out[''] );
		return $out;
	}

	/**
	 * The waters of a record a line with no tank may be in (pure): its ticked
	 * buildings, else every one of them.
	 *
	 * @param array $set A state's set.
	 * @return string[]
	 */
	public static function ticked( array $set ) {
		$out = array();
		foreach ( $set as $water => $info ) {
			if ( ! empty( $info['tick'] ) ) {
				$out[] = (string) $water;
			}
		}
		return $out ? $out : array_map( 'strval', array_keys( $set ) );
	}

	/**
	 * How many of a line's ordered fish are in a water it stands in (pure):
	 * all of them — of a Split plan the parts there, and in its first tank
	 * also what the plan leaves over (Splits::apply()).
	 *
	 * @param array  $line  Line (id, qty_ordered).
	 * @param array  $plans Splits::plans().
	 * @param array  $by_id Tanks by id.
	 * @param string $water Water key.
	 * @return int
	 */
	private static function ordered_in( array $line, array $plans, array $by_id, $water ) {
		$total = max( 0, (int) ( $line['qty_ordered'] ?? 0 ) );
		$parts = $plans[ (int) ( $line['id'] ?? 0 ) ] ?? null;
		if ( ! Splits::is_split( $parts ) ) {
			return $total;
		}
		$here  = 0;
		$first = null;
		foreach ( $parts as $part ) {
			$there = Missed::tank_water( (array) ( $by_id[ (int) ( $part['tank_id'] ?? 0 ) ] ?? array() ) ) === $water;
			$first = null === $first ? $there : $first;
			$here += $there ? (int) ( $part['qty'] ?? 0 ) : 0;
		}
		return min( $total, $first ? max( 0, $total - ( Splits::placed( $parts ) - $here ) ) : $here );
	}

	/**
	 * One stand-in per order and water whose fish are not counted (pure): an
	 * array with a group's fields — Received, QT start, day (effective()),
	 * never a number of fish — and what only it has: early, member,
	 * order_id, supplier, names (the fish in this water; [] when lines with no
	 * tank may be in it or in the other ticked building), ordered (how many
	 * of them; 0 then), named (tanks its lines name: id => number), loose
	 * (fish with no tank), first / known (the days of states()), aliases
	 * (groups of it an Undo emptied: their answers are its own).
	 *
	 * A line that names a tank stands in that tank's water; a line with none
	 * — or whose tank is in none of the recorded waters: the record is where
	 * they are — in every ticked building. No line left in a water: no
	 * stand-in there. A water that is gone (a temporary tank taken down):
	 * none.
	 *
	 * @param array   $states  states().
	 * @param array   $orders  Orders by id.
	 * @param array   $lines   order id => lines.
	 * @param array   $plans   Splits::plans().
	 * @param array   $emptied given_back_lines().
	 * @param array[] $tanks   Tanks.
	 * @param string  $today   Site date.
	 * @return array[]
	 */
	public static function stand_ins( array $states, array $orders, array $lines, array $plans, array $emptied, array $tanks, $today ) {
		$by_id  = array();
		$places = array(); // water => its first tank
		foreach ( $tanks as $tank ) {
			$by_id[ (int) $tank['id'] ] = $tank;
			$water                      = Missed::tank_water( $tank );
			if ( '' !== $water && ! isset( $places[ $water ] ) && Temp_Tanks::takes_arrivals( $tank ) ) {
				$places[ $water ] = $tank;
			}
		}
		$out = array();
		foreach ( $states as $order_id => $state ) {
			$order = $orders[ $order_id ] ?? null;
			$list  = null !== $order && 'closed' !== (string) $order['status'] ? self::waiting_lines( (array) ( $lines[ $order_id ] ?? array() ), $emptied ) : array();
			if ( ! $state['run'] || ! $list ) {
				continue;
			}
			$ticked   = self::ticked( $state['set'] );
			$received = Replay::is_date( $order['received_date'] ?? null ) && strcmp( (string) $order['received_date'], self::main_day( $state['set'] ) ) <= 0 ? (string) $order['received_date'] : $state['received'];
			foreach ( $state['set'] as $water => $info ) {
				if ( ! isset( $places[ $water ] ) ) {
					continue;
				}
				$one = array(
					'names'   => array(),
					'ordered' => 0,
					'named'   => array(),
					'loose'   => false,
					'aliases' => array(),
				);
				$any = false;
				foreach ( $list as $line ) {
					$own  = array_intersect_key( self::named_waters( $line, $plans, $by_id ), $state['set'] );
					$here = $own ? isset( $own[ $water ] ) : in_array( $water, $ticked, true );
					if ( ! $here ) {
						continue;
					}
					$any = true;
					if ( $own ) {
						foreach ( $own[ $water ] as $id ) {
							$one['named'][ $id ] = (int) $by_id[ $id ]['number'];
						}
					} else {
						$one['loose'] = true;
					}
					$one['names'][ (string) $line['species'] ] = true;
					$one['ordered']                           += self::ordered_in( $line, $plans, $by_id, (string) $water );
					if ( isset( $emptied[ (int) $line['id'] ] ) ) {
						$one['aliases'][] = (string) (int) $emptied[ (int) $line['id'] ];
					}
				}
				if ( ! $any ) {
					continue;
				}
				if ( $one['loose'] && count( $ticked ) > 1 ) {
					// Fish with no tank may be in this building or in the other: the order is named, never a part of its fish as if it were all.
					$one['names']   = array();
					$one['ordered'] = 0;
				}
				$row = array(
					'id'                => self::stand_in_id( $order_id, $water ),
					'early'             => true,
					'member'            => self::member( $order_id, $water ),
					'order_id'          => (int) $order_id,
					'batch_order_ref'   => (string) $order['ref'],
					'supplier'          => (string) ( $order['supplier'] ?? '' ),
					'species'           => __( 'not checked in yet', 'fishotel-misc-plugin' ),
					'names'             => array_values( array_filter( array_map( 'strval', array_keys( $one['names'] ) ), 'strlen' ) ),
					'ordered'           => $one['ordered'],
					'named'             => $one['named'],
					'loose'             => $one['loose'],
					'aliases'           => array_values( array_unique( $one['aliases'] ) ),
					'water'             => $water,
					'building_id'       => (int) $places[ $water ]['building_id'],
					'tank_id'           => (int) $places[ $water ]['id'], // Any tank of that water: whose schedule it runs — never a place the fish are said to be in.
					'tank_number'       => 0,
					'qty_live'          => 1, // "There are fish" — never shown, never added to a count.
					'checkin_date'      => $received,
					'qt_start_override' => $info['qt'] !== $received ? $info['qt'] : null,
					'first'             => $info['first'],
					'known'             => $info['known'],
				);
				$out[] = self::on( $row, $today );
			}
		}
		return $out;
	}

	/**
	 * A stand-in's id: below 0 (no group has one), the same for one order
	 * and water on every read.
	 *
	 * @param int    $order_id Order.
	 * @param string $water    Water key.
	 * @return int
	 */
	private static function stand_in_id( $order_id, $water ) {
		return -( (int) $order_id * 1000000 + ( 's' === $water[0] ? 500000 : 0 ) + ( (int) substr( $water, 1 ) % 500000 ) );
	}

	/**
	 * A stand-in as it is on a day: its status, day and QT fields, by the
	 * code a group uses (Replay::effective()).
	 *
	 * @param array  $row   Stand-in.
	 * @param string $today Site date.
	 * @return array
	 */
	public static function on( array $row, $today ) {
		unset( $row['status'], $row['cleared_date'], $row['sale_ready_date'], $row['batch_sale_date'] );
		$now = Replay::effective( $row, (string) $today );
		return array_merge( $row, array_intersect_key( $now, array_flip( array( 'status', 'day', 'qt_start_override', 'qt_start_date', 'qt_start_late', 'qt_waiting', 'qt_start_ignored' ) ) ) );
	}

	/**
	 * The stand-ins of one water.
	 *
	 * @param array[] $early stand_ins().
	 * @param string  $water Water key.
	 * @return array[]
	 */
	public static function in_water( array $early, $water ) {
		$out = array();
		foreach ( $early as $one ) {
			if ( (string) $one['water'] === (string) $water ) {
				$out[] = $one;
			}
		}
		return $out;
	}

	/* ============================================================== */
	/*  The words                                                      */
	/* ============================================================== */

	/**
	 * "Test Goby, Test Blenny, Test Wrasse and 3 more" (pure).
	 *
	 * @param string[] $names Fish.
	 * @return string
	 */
	public static function names_text( array $names ) {
		$more = count( $names ) - self::MAX_NAMES;
		$text = implode( ', ', array_slice( $names, 0, self::MAX_NAMES ) );
		/* translators: 1: fish, 2: how many more kinds */
		return $more > 0 ? sprintf( __( '%1$s and %2$d more', 'fishotel-misc-plugin' ), $text, $more ) : $text;
	}

	/**
	 * "fish order 2027-A1 (Reef Supply Co) — Test Goby, Test Blenny".
	 *
	 * @param array $one Stand-in.
	 * @return string
	 */
	private static function who( array $one ) {
		/* translators: %s: fish order ref */
		$text = sprintf( __( 'fish order %s', 'fishotel-misc-plugin' ), (string) $one['batch_order_ref'] );
		$text = '' !== (string) $one['supplier'] ? $text . ' (' . $one['supplier'] . ')' : $text;
		return $one['names'] ? $text . ' — ' . self::names_text( $one['names'] ) : $text;
	}

	/**
	 * "Fish order 2027-A1, not checked in yet" / "fish order 2027-A1 (not
	 * checked in yet)": what an answer or a list of groups calls them.
	 *
	 * @param array $one Stand-in (batch_order_ref).
	 * @return string
	 */
	public static function short_text( array $one ) {
		/* translators: %s: fish order ref */
		return sprintf( __( 'fish order %s (not checked in yet)', 'fishotel-misc-plugin' ), (string) $one['batch_order_ref'] );
	}

	/**
	 * The one grey line of an order in a To do block (never ticked, never
	 * counted), and what its button needs: text, board (the Board's shorter
	 * one), feed (what the Feed line calls them), order_id, ref, start (the
	 * QT start is still to come: "Start QT today"), confirm (its question).
	 *
	 * @param array $one      Stand-in, on the day.
	 * @param bool  $held     No copper on its QT start day.
	 * @param bool  $finished Its schedule reached the bath and move day with every run done.
	 * @return array
	 */
	public static function line( array $one, $held = false, $finished = false ) {
		$who = self::who( $one );
		$day = Dates::us( (string) $one['qt_start_date'] );
		if ( ! empty( $one['qt_waiting'] ) || (int) $one['day'] < 1 ) {
			/* translators: 1: fish order, its supplier and fish, 2: "QT starts Mon 01-04-27" */
			$text  = sprintf( __( 'Not checked in yet: %1$s. %2$s. Fed; nothing is dosed for them yet.', 'fishotel-misc-plugin' ), $who, Qt_Start::starts_words( (string) $one['qt_start_date'] ) );
			$state = Qt_Start::starts_words( (string) $one['qt_start_date'] );
		} elseif ( $held ) {
			/* translators: 1: fish order, its supplier and fish, 2: date */
			$text  = sprintf( __( 'Not checked in yet: %1$s. QT not started (no copper on %2$s): answer it under Missed. Fed; nothing else is due for them.', 'fishotel-misc-plugin' ), $who, $day );
			$state = __( 'QT not started (no copper yet)', 'fishotel-misc-plugin' );
		} else {
			/* translators: %d: day number */
			$state = sprintf( __( 'QT day %d', 'fishotel-misc-plugin' ), (int) $one['day'] );
			/* translators: 1: fish order, its supplier and fish, 2: "QT day 3", 3: date */
			$text = sprintf( __( 'Not checked in yet: %1$s. %2$s, since %3$s.', 'fishotel-misc-plugin' ), $who, $state, $day ) . ' ' . ( $finished
				? __( 'Their schedule is done: count them and check them in.', 'fishotel-misc-plugin' )
				: __( 'Their steps are on this list. Check them in when you have counted them.', 'fishotel-misc-plugin' ) );
		}
		$about = $one['names'] ? self::names_text( $one['names'] ) : '';
		if ( (int) $one['ordered'] > 0 ) {
			/* translators: %d: fish */
			$about .= ( '' !== $about ? ' · ' : '' ) . sprintf( __( '%d ordered, not counted', 'fishotel-misc-plugin' ), (int) $one['ordered'] );
		}
		/* translators: 1: fish order ref, 2: "QT day 3" */
		$board = sprintf( __( 'Fish order %1$s — %2$s, not checked in yet', 'fishotel-misc-plugin' ), (string) $one['batch_order_ref'], $state );
		return array(
			'text'     => $text,
			'board'    => '' !== $about ? $board . ' (' . $about . ')' : $board,
			/* translators: %s: fish order ref */
			'feed'     => sprintf( __( 'fish order %s, not checked in yet', 'fishotel-misc-plugin' ), (string) $one['batch_order_ref'] ),
			'order_id' => (int) $one['order_id'],
			'ref'      => (string) $one['batch_order_ref'],
			'start'    => ! empty( $one['qt_waiting'] ),
			/* translators: 1: fish order ref, 2: date */
			'confirm'  => sprintf( __( 'Start QT today for fish order %1$s (not checked in yet)? Its schedule counts from today; Received stays %2$s.', 'fishotel-misc-plugin' ), (string) $one['batch_order_ref'], Dates::us( (string) $one['checkin_date'] ) ),
		);
	}

	/**
	 * A water in words: "Building 600", "TEMP 3 · 903" — for one that is
	 * gone, "a temporary tank that is taken down".
	 *
	 * @param string  $water Water key.
	 * @param array[] $tanks Tanks.
	 * @return string
	 */
	public static function water_label( $water, array $tanks ) {
		foreach ( $tanks as $tank ) {
			if ( Missed::tank_water( $tank ) === (string) $water ) {
				return Layout::is_slot( $tank ) ? Layout::tank_label( $tank ) : Layout::building_label( (array) $tank['building'] );
			}
		}
		return 's' === ( (string) $water )[0] ? __( 'a temporary tank that is taken down', 'fishotel-misc-plugin' ) : __( 'a building that is gone', 'fishotel-misc-plugin' );
	}

	/**
	 * The waters of a record that are still there: a temporary tank may be
	 * taken down (pure).
	 *
	 * @param array   $set   A state's set.
	 * @param array[] $tanks Tanks.
	 * @return array
	 */
	public static function standing( array $set, array $tanks ) {
		return array_intersect_key( $set, array_flip( array_filter( array_map( array( Missed::class, 'tank_water' ), $tanks ) ) ) );
	}

	/**
	 * What the list of fish orders says beside an order whose QT runs before
	 * its count: order id => "QT since 01-04-27 · not checked in yet" (its
	 * earliest building; "QT start 01-04-27" when the tank they stood in is
	 * gone and To do asks nothing for them). [] at once, without a query, when
	 * there is none.
	 *
	 * @param object $store Store.
	 * @param string $today Site date.
	 * @return array<int, string>
	 */
	public static function list_notes( $store, $today ) {
		$index = self::index();
		$out   = array();
		$tanks = $index ? (array) $store->tanks() : array();
		foreach ( $index ? self::states( (array) $store->early_rows( array_merge( ...array_values( $index ) ) ) ) : array() as $order_id => $state ) {
			if ( isset( $index[ $order_id ] ) && $state['run'] ) {
				$day              = self::main_day( $state['set'] );
				/* translators: %s: date */
				$text             = ! self::standing( $state['set'], $tanks ) ? __( 'QT start %s', 'fishotel-misc-plugin' ) : ( strcmp( $day, (string) $today ) > 0 ? __( 'QT starts %s', 'fishotel-misc-plugin' ) : __( 'QT since %s', 'fishotel-misc-plugin' ) );
				$out[ $order_id ] = sprintf( $text, Dates::us( $day ) ) . ' · ' . __( 'not checked in yet', 'fishotel-misc-plugin' );
			}
		}
		return $out;
	}

	/**
	 * What the phone says of a bag of such an order: it is checked in at the
	 * desk ('' = no such order). Once every fish is in, the phone takes one
	 * more bag of a line that is in, and sends to the desk only for one that
	 * has no fish in a tank (asleep()).
	 *
	 * @param object $store   Store.
	 * @param array  $order   The order with its lines (id, ref).
	 * @param string $today   Site date.
	 * @param int    $line_id The line the phone acts on (one that "did not come" is the desk's too: asleep()).
	 * @return string
	 */
	public static function phone_text( $store, array $order, $today, $line_id = 0 ) {
		$state = self::of( $store, (int) ( $order['id'] ?? 0 ) );
		$quiet = null === $state && (int) $line_id > 0 ? self::asleep( (int) ( $order['id'] ?? 0 ) ) : null;
		if ( null !== $quiet && in_array( (int) $line_id, $quiet['lines'], true ) ) {
			$state = self::states( (array) $store->early_rows( $quiet['ids'] ) )[ (int) $order['id'] ] ?? null;
		}
		if ( null === $state || ! $state['run'] ) {
			return '';
		}
		$day  = self::main_day( $state['set'] );
		$own  = array_filter( array_map( 'intval', array_column( (array) ( $order['lines'] ?? array() ), 'stay_id' ) ) );
		$part = $own && array_filter( array_column( Orders::figures_for( $store, $own ), 'arrived' ) ); // Some of its fish are in.
		if ( strcmp( $day, (string) $today ) > 0 ) {
			/* translators: 1: fish order ref, 2: "Mon 01-04-27" */
			$text = sprintf( __( 'The QT of fish order %1$s is set to start %2$s', 'fishotel-misc-plugin' ), (string) $order['ref'], Qt_Start::day_words( $day ) );
		} else {
			/* translators: 1: fish order ref, 2: date */
			$text = sprintf( __( 'The QT of fish order %1$s has run since %2$s', 'fishotel-misc-plugin' ), (string) $order['ref'], Dates::us( $day ) );
		}
		return $text . ( $part
			? __( ', and some of its fish are not checked in yet. Check those in at the desk first: Systems, Fish orders, this order, Check in received fish. Then the phone takes more bags of the others.', 'fishotel-misc-plugin' )
			: __( ', and its fish are not checked in yet. Check them in at the desk: Systems, Fish orders, this order, Check in received fish.', 'fishotel-misc-plugin' ) );
	}
}
