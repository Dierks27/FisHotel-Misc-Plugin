<?php
/**
 * On the shelf, the book (0.46.40): the one place the count is read and
 * written. The rules are Shelf's, the look ahead is Shelf_Need's; here are
 * the option, the query for the rows since the count, the amount a tick
 * stands for, the panel's presses and the Today line. A screen that shows
 * the count makes two small queries for it: the option and those rows —
 * the tanks and the buildings are the ones its room was just read from
 * (Store::room_seen()).
 *
 * Never shop stock: no product, price or stock of the shop is read or
 * changed here.
 *
 * Until something is counted for the first time nothing is read but the
 * option itself, nothing is written, and no screen says anything but the
 * quiet line at the foot of To do. Deleting the option puts all of it back
 * to "not counted yet".
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Shelf_Book
 */
class Shelf_Book {

	/**
	 * The option (Shelf::normalize()), not autoloaded: only the screens that
	 * show the count read it.
	 *
	 * @var string
	 */
	const OPTION = 'fishotel_cleanroom_shelf';

	/**
	 * The database lock a change holds, and how many tenths of a second a
	 * second change waits for it.
	 */
	const LOCK  = 'shelf';
	const TRIES = 20;

	/**
	 * The id of the panel at the foot of To do.
	 */
	const ANCHOR = 'fh-shelf';

	/**
	 * The key of the line on the Today page.
	 */
	const TODAY_KEY = 'clean-room-shelf';

	/* ============================================================== */
	/*  Reading                                                        */
	/* ============================================================== */

	/**
	 * The stored option, in its shape.
	 *
	 * @return array Shelf::normalize().
	 */
	public static function option() {
		return Shelf::normalize( get_option( self::OPTION, null ) );
	}

	/**
	 * How everything counted stands now — null while nothing is counted (one
	 * option read, no query). The rows since the count are one query; the
	 * look ahead uses what the room was just read from (room_seen()) and
	 * reads nothing.
	 *
	 * @param object     $store     Store (or stand-in).
	 * @param string     $today     Site date.
	 * @param array      $settings  Settings.
	 * @param array|null $protocols Settings::protocols() (null = read).
	 * @return array[]|null Shelf::status().
	 */
	public static function status( $store, $today, array $settings, $protocols = null ) {
		$option = self::option();
		if ( ! $option['items'] ) {
			return null;
		}
		$meds  = Medications::from_settings( $settings );
		$needs = array();
		$seen  = method_exists( $store, 'room_seen' ) ? $store->room_seen() : null;
		if ( is_array( $seen ) && (string) $seen['today'] === (string) $today ) {
			try {
				$needs = Shelf_Need::look( $seen, $today, $settings, is_array( $protocols ) ? $protocols : Settings::protocols(), isset( $option['items'][ Shelf::TESTS ] ), self::counted( $option, $meds ), $meds );
			} catch ( \Throwable $e ) {
				$needs = array(); // Not told rather than guessed; the count itself still shows.
			}
		}
		return Shelf::status( $option, self::rows( $store, $option ), self::by_id( $store ), $meds, $needs, Clean_Room::timezone() );
	}

	/**
	 * The medications counted, on the list and not retired.
	 *
	 * @param array $option Option.
	 * @param array $meds   key => medication.
	 * @return string[]
	 */
	public static function counted( array $option, array $meds ) {
		$out = array();
		foreach ( array_keys( $option['items'] ) as $key ) {
			$med = Shelf::med_of( $key );
			if ( '' !== $med && isset( $meds[ $med ] ) && empty( $meds[ $med ]['retired'] ) ) {
				$out[] = $med;
			}
		}
		return $out;
	}

	/**
	 * The log rows from the start of the day of the earliest count on (that
	 * whole day: a dose ticked before the count may get its amount after),
	 * and the ten minutes before it: a reading typed again just after
	 * midnight is the test of just before it.
	 *
	 * @param object $store  Store.
	 * @param array  $option Option.
	 * @return array[]
	 */
	private static function rows( $store, array $option ) {
		$from = '';
		foreach ( $option['items'] as $item ) {
			$from = '' === $from || strcmp( $item['at'], $from ) < 0 ? $item['at'] : $from;
		}
		$day = Replay::event_date( $from, Clean_Room::timezone() );
		$ids = array(); // Ticks of a step that is no dose line but puts medications in (Shelf::redosed()): rows of another kind.
		foreach ( $option['ticks'] as $id => $amounts ) {
			foreach ( $amounts as $amount ) {
				if ( null === $amount[0] ) {
					$ids[ (int) $id ] = (int) $id;
				}
			}
		}
		if ( '' === $day || ! method_exists( $store, 'shelf_rows' ) ) {
			return array();
		}
		return (array) $store->shelf_rows( gmdate( 'Y-m-d H:i:s', (int) strtotime( Store::site_day_bounds( $day )[0] . ' UTC' ) - Shelf::SAME_SECONDS ), array_values( $ids ) );
	}

	/**
	 * The tanks or the buildings as the room of this request was read from
	 * them; read here only when no room was (a press on the panel).
	 *
	 * @param object $store Store.
	 * @param string $what  tanks | buildings.
	 * @return array[]
	 */
	private static function layout( $store, $what ) {
		$seen = method_exists( $store, 'room_seen' ) ? $store->room_seen() : null;
		return ! empty( $seen[ $what ] ) ? (array) $seen[ $what ] : (array) $store->$what();
	}

	/**
	 * Tanks by id.
	 *
	 * @param object $store Store.
	 * @return array
	 */
	private static function by_id( $store ) {
		$out = array();
		foreach ( self::layout( $store, 'tanks' ) as $tank ) {
			$out[ (int) $tank['id'] ] = $tank;
		}
		return $out;
	}

	/* ============================================================== */
	/*  Writing                                                        */
	/* ============================================================== */

	/**
	 * Change the option: read fresh, changed, written, one at a time (two
	 * screens at once never lose one another's press).
	 *
	 * @param object   $store  Store: lock(), unlock().
	 * @param callable $change function( array $option ): array|null — the option to write (null = nothing to write).
	 */
	private static function change( $store, $change ) {
		$held = false;
		for ( $n = 0; $n < self::TRIES; $n++ ) {
			$got = method_exists( $store, 'lock' ) ? $store->lock( self::LOCK ) : null;
			if ( false !== $got ) {
				$held = true === $got;
				break;
			}
			usleep( 100000 );
		}
		try {
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( self::OPTION, 'options' ); // What another request wrote while this one ran.
				wp_cache_delete( 'notoptions', 'options' );
			}
			$new = call_user_func( $change, self::option() );
			if ( is_array( $new ) ) {
				update_option( self::OPTION, $new, false );
			}
		} finally {
			if ( $held ) {
				$store->unlock( self::LOCK );
			}
		}
	}

	/**
	 * A dose line was ticked Done: keep the amount it suggested, by the log
	 * row's id, for each medication it names that is counted. The log row is
	 * not touched, so nothing else of the plugin reads the tick as a logged
	 * dose. A step that puts medications in without saying how much ("25 %
	 * water change, then the combo", Shelf::redosed()) is kept as a dose with
	 * no amount. Nothing is written while none of its medications is counted.
	 * Never stops the tick.
	 *
	 * @param object   $store Store.
	 * @param int      $id    The tick's log row.
	 * @param string   $kind  Its kind.
	 * @param string   $key   The step's tick key (with " #<stay>" from a tank's own screen).
	 * @param int      $building_id The building (the whole system) …
	 * @param int      $tank_id     … or the tank it was ticked on.
	 * @param string[] $shown What the page's line showed, medication key => "5.1 g" (the desk posts it; anything that is
	 *                        no amount is ignored and the amount is worked out here).
	 */
	public static function ticked( $store, $id, $kind, $key, $building_id, $tank_id, array $shown = array() ) {
		if ( ! in_array( (string) $kind, array( 'dose', 'water_change', 'other' ), true ) || (int) $id <= 0 ) {
			return; // The feeding and a test put nothing in.
		}
		try {
			$option = self::option();
			if ( ! $option['items'] ) {
				return;
			}
			$settings = Settings::get();
			$meds     = Medications::from_settings( $settings );
			$counted  = self::counted( $option, $meds );
			$parts    = 'dose' === (string) $kind ? array_intersect_key( Shelf::step_meds( $key, $meds ), array_flip( $counted ) ) : array();
			if ( ! $counted ) {
				return;
			}
			$tank = null;
			foreach ( (array) $store->tanks() as $one ) {
				if ( (int) $tank_id > 0 ? (int) $one['id'] === (int) $tank_id : ( (int) ( $one['building_id'] ?? 0 ) === (int) $building_id && ! Layout::is_slot( $one ) ) ) {
					$tank = $one;
					break;
				}
			}
			if ( ! $tank ) {
				return;
			}
			$slot    = Layout::is_slot( $tank );
			$kept    = array();
			foreach ( Shelf::redosed( $key, $kind, $slot ? (array) ( $tank['setup']['steps'] ?? array() ) : Protocol::steps_for( (array) $store->building( (int) $tank['building_id'] ) ), $meds ) as $med ) {
				if ( in_array( $med, $counted, true ) ) {
					$kept[ $med ] = array( null, '' );
				}
			}
			$gallons = ! $parts ? 0.0 : ( $slot ? (float) ( $tank['setup']['gallons'] ?? 0 ) : (float) Layout::system_gallons( (array) $store->building( (int) $tank['building_id'] ), (array) $store->tanks() ) );
			foreach ( $parts as $med => $part ) {
				$amount = self::shown_amount( $shown[ $med ] ?? '' );
				if ( null === $amount && 'to_level' === (string) $meds[ $med ]['mode'] ) {
					// Dosed to a level: what its line says — "add 34 ml", or nothing to add; with no reading it is not known.
					$waters         = Dose::waters( $store, $tank, Clean_Room::today(), $settings );
					$water          = $waters[ $slot ? 'tank' : 'system' ];
					$water['doses'] = array(); // The tick is in the log by now: it is not a dose that went in after the reading.
					$line           = Dose::level_line( $meds[ $med ], $water, Dose::step_level( $part ), $settings, $meds );
					$plan           = is_array( $line['plan'] ) && null !== $line['now'] ? $line['plan'] : null;
					$amount         = null === $plan ? null : ( 'ok' === $plan['state'] ? array( (float) $plan['amount'], (string) $plan['unit'] ) : ( 'nothing' === $plan['state'] ? array( 0.0, (string) $meds[ $med ]['unit'] ) : null ) );
				} elseif ( null === $amount ) {
					$step   = Dose::step_dose( $part, $gallons, $meds );
					$amount = is_array( $step['plan'] ) && 'ok' === (string) $step['plan']['state'] ? array( (float) $step['plan']['amount'], (string) $step['plan']['unit'] ) : null;
				}
				if ( null !== $amount ) {
					$kept[ (string) $med ] = $amount;
				}
			}
			if ( ! $kept ) {
				return;
			}
			self::change(
				$store,
				static function ( array $option ) use ( $id, $kept ) {
					$option['ticks'][ (int) $id ] = $kept;
					return Shelf::prune( $option );
				}
			);
		} catch ( \Throwable $e ) {
			unset( $e ); // The tick stands; the panel says "1 dose with no amount".
		}
	}

	/**
	 * The day's ticks of a step that puts a medication in without naming it
	 * or saying how much (Shelf::redosed()), so far. A count made after one
	 * remembers it: when its amount is logged later that day, or the step is
	 * ticked again, it is known for a dose from before the count. A tick that
	 * names its medication needs no remembering.
	 *
	 * @param object $store Store.
	 * @param string $day   Site date.
	 * @param string $med   Medication key.
	 * @param array  $meds  key => medication.
	 * @return int[] Log row ids.
	 */
	private static function blind_ticks( $store, $day, $med, array $meds ) {
		$by_id = self::by_id( $store );
		$out   = array();
		foreach ( (array) $store->day_logs( $day ) as $row ) {
			if ( isset( $row['value'] ) || ! in_array( (string) $row['kind'], array( 'dose', 'water_change', 'other' ), true ) ) {
				continue;
			}
			$tank = $by_id[ (int) ( $row['tank_id'] ?? 0 ) ] ?? null;
			if ( $tank && Layout::is_slot( $tank ) ) {
				$steps = (int) ( $tank['setup']['id'] ?? 0 ) === (int) ( $row['setup_id'] ?? 0 ) ? (array) ( $tank['setup']['steps'] ?? array() ) : array();
			} else {
				$steps = Protocol::steps_for( (array) $store->building( (int) ( $tank ? $tank['building_id'] : ( $row['building_id'] ?? 0 ) ) ) );
			}
			if ( in_array( (string) $med, Shelf::redosed( Import::strip_marker( (string) ( $row['note'] ?? '' ) ), (string) $row['kind'], $steps, $meds ), true ) ) {
				$out[] = (int) $row['id'];
			}
		}
		return $out;
	}

	/**
	 * "5.1 g" as a page posted it → 5.1, "g"; null for anything else.
	 *
	 * @param mixed $text Posted.
	 * @return array{0: float, 1: string}|null
	 */
	private static function shown_amount( $text ) {
		$bits = explode( ' ', is_scalar( $text ) ? trim( (string) $text ) : '' );
		if ( 2 !== count( $bits ) || ! is_numeric( $bits[0] ) || ! in_array( $bits[1], Medications::UNITS, true ) || (float) $bits[0] <= 0 || (float) $bits[0] > Front_Desk::MAX_DOSE ) {
			return null;
		}
		return array( round( (float) $bits[0], 4 ), $bits[1] );
	}

	/**
	 * One press on the panel (the desk's act todo_shelf). The capability and
	 * the nonce were checked by Admin_Temp::request().
	 *
	 * @param array $ctx store, settings, today, base (actor_id).
	 * @param array $raw verb, item, qty, unit, boxes, box, rev, noted.
	 * @return array message — or error (reload).
	 */
	public static function press( array $ctx, array $raw ) {
		$store    = $ctx['store'];
		$settings = (array) $ctx['settings'];
		$today    = (string) $ctx['today'];
		$meds     = Medications::from_settings( $settings );
		$result   = array( 'error' => __( 'It could not be saved. Try again.', 'fishotel-misc-plugin' ) );
		$by       = (int) ( $ctx['base']['actor_id'] ?? 0 );
		$user     = $by > 0 && function_exists( 'get_userdata' ) ? get_userdata( $by ) : null; // Who presses is in memory; whoever looks at it later would cost a query.
		$who      = is_object( $user ) ? (string) ( $user->display_name ?? '' ) : '';
		self::change(
			$store,
			static function ( array $option ) use ( $store, $settings, $today, $meds, $by, $who, $raw, &$result ) {
				$key  = isset( $raw['item'] ) && is_scalar( $raw['item'] ) ? (string) $raw['item'] : '';
				$verb = isset( $raw['verb'] ) && is_scalar( $raw['verb'] ) ? (string) $raw['verb'] : '';
				$row  = null;
				$med  = Shelf::med_of( $key );
				$now  = (string) $store->stamp();
				if ( isset( $option['items'][ $key ] ) ) {
					$needs = array();
					if ( 'count' === $verb && '' !== $med && isset( $meds[ $med ] ) && '' !== $option['items'][ $key ]['ordered'] && method_exists( $store, 'room_seen' ) ) {
						// Whether the order is still waited for depends on what the quarantines need.
						$protocols = Settings::protocols();
						$store->room( $today, $settings, $protocols );
						$needs = Shelf_Need::look( (array) $store->room_seen(), $today, $settings, $protocols, false, array( $med ), $meds );
					}
					$only          = $option;
					$only['items'] = array( $key => $option['items'][ $key ] );
					foreach ( Shelf::status( $only, self::rows( $store, $only ), self::by_id( $store ), $meds, $needs, Clean_Room::timezone() ) as $one ) {
						$row = $one;
					}
				}
				$result = Shelf::press(
					$option,
					$raw,
					array(
						'now'     => $now,
						'today'   => $today,
						'by'      => $by,
						'who'     => $who,
						'last_id' => (int) $store->last_log_id(),
						'meds'    => $meds,
						'row'     => $row,
						'gone'    => 'count' === $verb && isset( $meds[ $med ] ) ? self::blind_ticks( $store, Replay::event_date( $now, Clean_Room::timezone() ), $med, $meds ) : array(),
					)
				);
				return $result['option'] ?? null;
			}
		);
		unset( $result['option'] );
		return $result;
	}

	/* ============================================================== */
	/*  Showing                                                        */
	/* ============================================================== */

	/**
	 * What the phone shows of it: the reminder line, one line per item, and
	 * the small line of the Copper screen. Changing a number is the desk's.
	 *
	 * @param array[] $status status().
	 * @return array{title: string, red: string, quiet: string, items: array[], copper_tests: array|null}
	 */
	public static function screen( array $status ) {
		$line  = Shelf::line( $status );
		$items = array();
		foreach ( $status as $row ) {
			$items[] = array(
				'text' => $row['name'] . ': ' . Shelf::left_text( $row ),
				'red'  => (bool) $row['red'],
			);
		}
		return array(
			'title' => __( 'On the shelf', 'fishotel-misc-plugin' ),
			'red'   => null !== $line ? $line['red'] : '',
			'quiet' => null !== $line ? $line['quiet'] : '',
			'items' => $items,
			'copper_tests' => Shelf::beside_reading( $status ),
		);
	}

	/**
	 * The one line of the Today page (Fish room), or null when nothing is
	 * low.
	 *
	 * @param array[] $status status().
	 * @param string  $url    The To do tab.
	 * @return array{key: string, group: string, text: string, detail: string, url: string, count: int, tone: string}|null
	 */
	public static function today_line( array $status, $url ) {
		$line = Shelf::line( $status );
		if ( null === $line ) {
			return null;
		}
		return array(
			'key'    => self::TODAY_KEY,
			'group'  => 'fish-room',
			'text'   => '' !== $line['red'] ? $line['red'] : $line['quiet'],
			'detail' => '' !== $line['red'] ? $line['quiet'] : '',
			'url'    => (string) $url . '#' . self::ANCHOR,
			'count'  => (int) $line['count'],
			'tone'   => '' !== $line['red'] ? 'bad' : 'todo',
		);
	}

	/**
	 * What the panel at the foot of To do prints: one entry per item (the
	 * copper tests always, counted or not), and the medications that can
	 * still be counted.
	 *
	 * @param array[]|null $status   status().
	 * @param array        $settings Settings.
	 * @param object       $store    Store (tanks(), buildings(): the waters' names).
	 * @return array{box: int, items: array[], more: array[]}
	 */
	public static function panel( $status, array $settings, $store ) {
		$option = self::option();
		$meds   = Medications::from_settings( $settings );
		$rows   = array();
		$names  = array();
		foreach ( (array) $status as $row ) {
			$row['changes'] = array();
			foreach ( $row['item']['log'] as $entry ) {
				$row['changes'][] = self::change_text( $entry, $row );
			}
			$names       = $row['uses'] && ! $names ? self::water_names( $store ) : $names;
			$row['used'] = array();
			foreach ( array_reverse( $row['uses'] ) as $use ) {
				$row['used'][] = self::use_text( $use, $row, $names );
			}
			$rows[] = $row;
		}
		$more = array();
		foreach ( Medications::active( $meds ) as $key => $medication ) {
			if ( ! isset( $option['items'][ Shelf::MED . $key ] ) ) {
				$more[] = array(
					'item'  => Shelf::MED . $key,
					'name'  => (string) $medication['label'],
					'units' => self::units( (string) $medication['unit'] ),
				);
			}
		}
		return array(
			'box'    => (int) $option['box'],
			'copper_tests'  => isset( $option['items'][ Shelf::TESTS ] ),
			'items'  => $rows,
			'more'   => $more,
		);
	}

	/**
	 * The units an amount of a medication may be typed in, the usual one
	 * first: g and mg for a weight, else its own.
	 *
	 * @param string $unit Its unit.
	 * @return string[]
	 */
	public static function units( $unit ) {
		return isset( Dose::MASS[ (string) $unit ] ) ? array( 'g', 'mg' ) : array( (string) $unit );
	}

	/**
	 * What the "Remind me at" box starts with: the tests' level, a
	 * medication's amount in the first of its units, or nothing.
	 *
	 * @param array $row status() row.
	 * @return string
	 */
	public static function remind_value( array $row ) {
		$level = $row['remind'];
		if ( '' === $row['med'] ) {
			return (string) (int) ( null !== $level ? $level : Shelf::REMIND );
		}
		if ( null === $level || $level <= 0 || $row['type_in'] !== $row['unit'] ) {
			return '';
		}
		return Dose::num( (float) Dose::convert( $level, (string) $row['unit'], self::units( (string) $row['unit'] )[0] ), 4 );
	}

	/**
	 * Each water's name: 'b5' => "Building 500", 's12' => "TEMP 1".
	 *
	 * @param object $store Store.
	 * @return array<string, string>
	 */
	private static function water_names( $store ) {
		$out = array();
		foreach ( self::layout( $store, 'buildings' ) as $building ) {
			$out[ 'b' . (int) $building['id'] ] = Layout::building_label( $building );
		}
		foreach ( self::layout( $store, 'tanks' ) as $tank ) {
			if ( Layout::is_slot( $tank ) && ! empty( $tank['setup']['id'] ) ) {
				$out[ 's' . (int) $tank['setup']['id'] ] = Layout::tank_label( $tank );
			}
		}
		return $out;
	}

	/**
	 * "12-18-26 09:05" on the site's clock.
	 *
	 * @param string $utc UTC 'Y-m-d H:i:s'.
	 * @return string
	 */
	private static function when( $utc ) {
		return \FisHotel\Misc\Dates::us( Replay::event_date( (string) $utc, Clean_Room::timezone() ) ) . ' ' . Dose::site_clock( (string) $utc );
	}

	/**
	 * One change in words: "12-18-26 09:05 · counted: 2 · Pat".
	 *
	 * @param array $entry what, qty, left, at, by, who.
	 * @param array $row   status() row.
	 * @return string
	 */
	public static function change_text( array $entry, array $row ) {
		$qty = null !== $entry['qty'] ? Shelf::qty( $entry['qty'], $row['unit'] ) : '';
		switch ( $entry['what'] ) {
			case 'count':
				/* translators: %s: how much */
				$what = sprintf( __( 'counted: %s', 'fishotel-misc-plugin' ), $qty );
				break;
			case 'add':
				/* translators: %s: how much */
				$what = sprintf( __( 'added: %s', 'fishotel-misc-plugin' ), $qty );
				break;
			case 'used':
				/* translators: %s: how much */
				$what = sprintf( __( 'used, not logged: %s', 'fishotel-misc-plugin' ), $qty );
				break;
			case 'ordered':
				$what = __( 'ordered more', 'fishotel-misc-plugin' );
				break;
			case 'box':
				/* translators: %s: tests in a box */
				$what = sprintf( __( 'a box holds: %s', 'fishotel-misc-plugin' ), $qty );
				break;
			default:
				/* translators: %s: how much */
				$what = $entry['qty'] > 0 ? sprintf( __( 'remind me at: %s', 'fishotel-misc-plugin' ), $qty ) : __( 'remind me at: not set', 'fishotel-misc-plugin' );
		}
		$bits = array( self::when( $entry['at'] ), $what );
		if ( null !== $entry['left'] && 'count' !== $entry['what'] ) {
			/* translators: %s: how much */
			$bits[] = sprintf( __( 'then %s left', 'fishotel-misc-plugin' ), Shelf::qty( $entry['left'], $row['unit'] ) );
		}
		if ( '' !== (string) ( $entry['who'] ?? '' ) ) {
			$bits[] = (string) $entry['who'];
		}
		return implode( ' · ', $bits );
	}

	/**
	 * One reading or dose since the count in words: "12-19-26 08:31 ·
	 * Building 500 · copper 2.4 · 1 test".
	 *
	 * @param array $use   Shelf's use.
	 * @param array $row   status() row.
	 * @param array $names water_names().
	 * @return string
	 */
	public static function use_text( array $use, array $row, array $names ) {
		$bits = array( self::when( $use['at'] ) );
		if ( isset( $names[ $use['water'] ] ) ) {
			$bits[] = $names[ $use['water'] ];
		}
		if ( '' === $row['med'] ) {
			/* translators: %s: reading */
			$bits[] = sprintf( __( 'copper %s', 'fishotel-misc-plugin' ), Dose::num( $use['value'], 3 ) );
			$bits[] = 'same' === $use['why'] ? __( 'the same test typed again', 'fishotel-misc-plugin' ) : __( '1 test', 'fishotel-misc-plugin' );
			return implode( ' · ', $bits );
		}
		if ( null !== $use['amount'] ) {
			$bits[] = Dose::amount_text( (float) $use['amount'], (string) $use['unit'] );
		}
		if ( 'tick' === $use['why'] ) {
			$bits[] = __( 'ticked Done: the suggested amount', 'fishotel-misc-plugin' );
		} elseif ( 'none' === $use['why'] ) {
			$bits[] = __( 'ticked Done, no amount known: not counted', 'fishotel-misc-plugin' );
		} elseif ( 'hand' === $use['why'] ) {
			$bits[] = __( 'ticked Done, no amount known: taken off by hand', 'fishotel-misc-plugin' );
		} elseif ( 'unit' === $use['why'] ) {
			/* translators: %s: unit */
			$bits[] = sprintf( __( 'not counted: this unit does not convert to %s', 'fishotel-misc-plugin' ), (string) $row['unit'] );
		}
		return implode( ' · ', $bits );
	}
}
