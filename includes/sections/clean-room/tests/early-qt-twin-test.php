<?php
/**
 * The QT runs before the count (0.46.42): the hand-over, as twin worlds.
 *
 * One random fish room lives twice, day by day, with the same schedules,
 * the same older groups, the same fish orders and the same rows in the
 * tank log. In world A every fish of an order is checked in the moment its
 * QT start is saved. In world B only the QT start is saved — the QT runs
 * from the order's record (Early_Qt) —, and the fish are counted and
 * checked in days later, all at once or line by line. EVERY MORNING, and
 * again right after each check-in, everything the screens say of each
 * water must be the same but for the names "(not checked in yet)": To do's
 * lines with their dose numbers, ticks, days and "for the day N group", the
 * grey line of a moved bath, the open copper box, every missed line (id,
 * words, water, day, answers, whether it can be logged now), every run of
 * every order's fish (state, dose N of M, run number, doses counted, next
 * due day, shift, last day), the finish, the holds, the Not checked
 * reasons, the doses the Dose sheet has due — and the shelf's look ahead.
 * Every answer pressed under Missed is pressed in both worlds: it is taken
 * in both or refused in both. The check-in writes no tank-log row and
 * changes none.
 *
 * What differs from room to room: the schedule of each Spa building
 * (seeded ones, and 14 Day CM with its fluke treatment on the first
 * weekday after QT start and N days after it, 0.46.41); one, two or no
 * older batches in the same water; one or two fish orders with one to four
 * lines; the Spa building ticked, both, a Tank on a line, one line on auto
 * and the others with a tank in the other building, a Split plan over two
 * buildings, a temporary tank; QT start on the Received day or up to
 * five days later, saved on the Received day or days after it; Ordered left
 * blank on some lines; the QT start changed before the count or after it
 * (the QT start card), there also moved back to the day it had; an arrival
 * taken back and counted again up to three days later, also in the
 * temporary tank; a page left open that is refused before each count; copper on time, late, or never logged; doses
 * given, forgotten, typed in late, or given on a day nobody asked; answers;
 * a schedule changed on the way; the check-in 0 to 20 days after the Save.
 *
 * CI lives 60 rooms. FH_EQ_WORLDS=<n> [FH_EQ_FROM=<seed>] lives more,
 * FH_EQ_SEED=<seed> one of them.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/early-qt-twin-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';
require_once __DIR__ . '/schedule-rule-helpers.php';
require_once __DIR__ . '/early-qt-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Early_Qt;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Splits;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;

$fh_settings_opts = $GLOBALS['fh_options'];

/** Run something in one of the two worlds: its store, its own options. */
function tw_in( array &$world, $do ) {
	$GLOBALS['fh_options'] = $world['options'];
	od_hook( $world['store'] );
	$out                   = $do( $world['store'] );
	$world['options']      = $GLOBALS['fh_options'];
	return $out;
}

/**
 * Live one room twice. Returns what differs ('' = nothing) and counts what it met.
 *
 * @param int   $seed The room.
 * @param array $met  Counters, by reference.
 * @return string
 */
function tw_world( $seed, array &$met ) {
	global $settings, $protocols, $fh_settings_opts;
	mt_srand( (int) $seed );
	$at    = static function ( $n ) {
		return Replay::add_days( '2026-12-01', (int) $n );
	};
	$one   = static function ( array $list ) {
		return $list[ mt_rand( 0, count( $list ) - 1 ) ];
	};
	$plans = array( '14 Day CM', '14 Day CM', '14 Day CM', 'Rule', 'Rule', '14 Day CF', 'CQ', 'Trifecta' );
	$run   = array( $one( $plans ), $one( $plans ) );
	$since = $one( array( '2026-11-01', '2026-11-01', $at( mt_rand( 0, 6 ) ) ) );
	$rule  = rr_owner_steps( mt_rand( 1, 7 ), mt_rand( 4, 8 ) );
	$worlds = array();
	foreach ( array( 'A', 'B' ) as $name ) {
		$GLOBALS['fh_options'] = $fh_settings_opts;
		$store                 = fresh( array( 'since' => $since ) );
		Settings::save_protocols( array( 'default' => $protocols['default'], 'templates' => array( 'Rule' => $rule ) + $protocols['templates'] ) );
		$store->buildings[5]['schedule'] = $run[0];
		$store->buildings[6]['schedule'] = $run[1];
		$worlds[ $name ]                 = array(
			'store'   => $store,
			'options' => $GLOBALS['fh_options'],
		);
	}
	$was       = $protocols;
	$protocols = Settings::protocols();

	// The older batches: checked in, the same in both.
	$old = array();
	for ( $i = mt_rand( 0, 2 ); $i > 0; $i-- ) {
		$old[] = array( $one( array( 511, 512, 513, 611 ) ), mt_rand( -6, 4 ), mt_rand( 0, 3 ) ? 0 : mt_rand( 1, 4 ) );
	}
	// The fish orders.
	$orders = array();
	$free   = array( 511, 512, 513, 521, 522, 523, 524, 611, 621 );
	for ( $i = 1, $n = mt_rand( 1, 2 ); $i <= $n; $i++ ) {
		$received = mt_rand( 0, 4 );
		$start    = $received + $one( array( 0, 0, 1, 2, 3, 5 ) );
		$saved    = $received + $one( array( 0, 0, 0, 0, 1, 3 ) );
		$how      = $one( array( 'one', 'one', 'both', 'named', 'mixed', 'split', 'temp' ) );
		$home     = $one( array( 5, 6 ) );
		$lines    = array();
		$ends     = array(); // Per line: the parts it is checked in as, [ qty, tank ].
		foreach ( range( 1, max( in_array( $how, array( 'both', 'mixed' ), true ) ? 2 : 1, mt_rand( 1, 4 ) ) ) as $k ) {
			$bid     = in_array( $how, array( 'both', 'mixed' ), true ) || ( 'named' === $how && mt_rand( 0, 1 ) ) ? ( $k % 2 ? $home : 11 - $home ) : $home;
			$tanks   = array_values( array_filter( $free, static function ( $t ) use ( $bid ) { return (int) floor( $t / 100 ) === $bid; } ) );
			$tank    = $one( $tanks );
			$other   = $one( array_values( array_filter( $free, static function ( $t ) use ( $bid ) { return (int) floor( $t / 100 ) !== $bid; } ) ) );
			$named   = 'named' === $how || ( 'mixed' === $how && 0 === $k % 2 ) || ( 'one' === $how && ! mt_rand( 0, 3 ) );
			$lines[] = array( 'Test Fish ' . $k, ( $seed + $i + $k ) % 3 ? 6 : 0, $named ? $tank : 0 ); // 0: Ordered left blank.
			$ends[]  = 'split' === $how && 1 === $k ? array( array( 4, $tank ), array( 2, $other ) ) : array( array( 6, 'temp' === $how && 1 === $k ? 901 : $tank ) );
		}
		$orders[ $i ] = array( 'received' => $received, 'start' => $start, 'saved' => $saved, 'how' => $how, 'home' => $home, 'lines' => $lines, 'ends' => $ends, 'count' => $saved + $one( array( 0, 1, 2, 4, 6, 8, 11, 15, 20 ) ), 'late' => mt_rand( 0, 2 ) ? 0 : mt_rand( 1, 4 ), 'change' => mt_rand( 0, 3 ) ? -1 : $saved + mt_rand( 1, 4 ), 'to' => $start + mt_rand( 1, 3 ), 'card' => mt_rand( 0, 2 ) ? -1 : mt_rand( 0, 2 ), 'undo' => mt_rand( 0, 2 ) ? -1 : mt_rand( 0, 4 ), 'again' => mt_rand( 0, 3 ) );
	}
	$swap   = mt_rand( 0, 3 ) ? -1 : mt_rand( 3, 18 );
	$to     = $one( $plans );
	$swap_b = mt_rand( 5, 6 );
	$give   = mt_rand( 55, 100 );
	$cu     = mt_rand( 0, 100 ); // How sure the first copper is.
	$all    = array( 'A' => array(), 'B' => array() );
	$left   = array();
	$diff   = '';

	for ( $n = -6; $n <= 27 && '' === $diff; $n++ ) {
		$today = $at( $n );
		foreach ( $worlds as $name => &$world ) {
			tw_in( $world, static function ( $s ) use ( $today, $n, $old, $settings, $swap, $swap_b, $to, $at, $name, &$orders ) {
				global $protocols;
				$s->clock = $today . ' 13:00:00';
				foreach ( $old as $k => $batch ) {
					if ( $batch[1] === $n ) {
						$id = group( $s, $batch[0], 'Test Tang ' . ( $k + 1 ), 3, $today );
						if ( $batch[2] > 0 ) {
							$s->record_event( $id, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . $at( $n + $batch[2] ), 'event_at' => $s->clock ), $today, $settings );
						}
					}
				}
				if ( $n === $swap ) {
					Missed::note_plans( $s, $today, $protocols );
					$s->buildings[ $swap_b ]['schedule'] = $to;
					Missed::note_plans( $s, $today, $protocols );
				}
				foreach ( $orders as $i => $order ) {
					if ( 'temp' === $order['how'] && $n === $order['received'] && ! $s->open_setups() ) {
						$s->insert_setup( array( 'tank_id' => tank_id( $s, 901 ), 'slot' => 1, 'name' => 'Hospital', 'kind' => 'quarantine', 'purpose' => 'test', 'gallons' => 30, 'template' => '14 Day CM', 'steps' => Temp_Tanks::copy_steps( '14 Day CM', $protocols ), 'start_date' => $today ) );
					}
				}
			} );
		}
		unset( $world );
		foreach ( $orders as $i => $order ) {
			$s_day = $at( $order['start'] );
			$where = 'both' === $order['how'] ? array( 5, 6 ) : array( $order['home'] );
			$save  = static function ( $s, array $order ) use ( $i, $at ) {
				$id = $s->order_by_ref( '2027-A' . $i )['id'] ?? 0;
				if ( ! $id ) {
					$id    = eq_order( $s, '2027-A' . $i, $order['lines'], $at( $order['received'] ) );
					$plans = array();
					foreach ( $s->order( $id )['lines'] as $k => $line ) {
						if ( count( $order['ends'][ $k ] ) > 1 || 901 === $order['ends'][ $k ][0][1] ) {
							$plans[ (int) $line['id'] ] = array_map( static function ( $part ) use ( $s ) {
								return array( 'qty' => $part[0], 'tank_id' => tank_id( $s, $part[1] ) );
							}, $order['ends'][ $k ] );
						}
					}
					Splits::keep( $plans );
				}
				return $id;
			};
			if ( $n === $order['saved'] ) {
				// World A: a split line is two lines — its parts stood in their tanks from the first day (checked in at once with a
				// Split plan over two buildings, 0.46.41 reads the second part as moved between them and does not judge it).
				$apart = $order;
				if ( 'split' === $order['how'] ) {
					list( $part, $rest ) = $order['ends'][0];
					$apart['lines'][]    = $order['lines'][0];
					$apart['ends'][0]    = array( $part );
					$apart['ends'][]     = array( $rest );
				}
				$id_a = tw_in( $worlds['A'], static function ( $s ) use ( $save, $apart ) { return $save( $s, $apart ); } );
				$id   = tw_in( $worlds['B'], static function ( $s ) use ( $save, $order ) { return $save( $s, $order ); } );
				$orders[ $i ]['id'] = $id;
				$said               = tw_in( $worlds['B'], static function ( $s ) use ( $id, $today, $s_day, $where ) {
					return eq_save( $s, $id, $today, array( 'qt' => $s_day, 'where' => $where ) );
				} );
				if ( false === strpos( (string) $said['message'], 'QT runs from' ) ) {
					return "$today: the Save did not start it: " . $said['message'];
				}
				$put = tw_in( $worlds['A'], static function ( $s ) use ( $id_a, $apart, $today, $s_day ) {
					$counts = array();
					foreach ( $s->order( $id_a )['lines'] as $k => $line ) {
						$counts[ (int) $line['id'] ] = array( 6, 0, 901 === $apart['ends'][ $k ][0][1] ? 0 : $apart['ends'][ $k ][0][1] );
					}
					return eq_checkin( $s, $id_a, $today, $counts, $s_day );
				} );
				if ( count( $apart['lines'] ) !== (int) ( $put['created'] ?? 0 ) || ! empty( $put['errors'] ) ) {
					return "$today: world A's check-in: " . json_encode( $put );
				}
				$left[ $i ] = array_keys( $order['ends'] );
				$met['orders'] = ( $met['orders'] ?? 0 ) + 1;
				$met[ $order['how'] ] = ( $met[ $order['how'] ] ?? 0 ) + 1;
			}
			// The QT start changed before the count: on the order in B, on its groups in A.
			if ( $n === $order['change'] && $order['to'] !== $order['start'] && $n > $order['saved'] && $n < $order['count'] && strcmp( $at( $order['to'] ), $at( $order['received'] + 14 ) ) <= 0 ) {
				$day  = $at( $order['to'] );
				$id   = $orders[ $i ]['id'];
				$said = tw_in( $worlds['B'], static function ( $s ) use ( $id, $today, $day ) {
					return eq_save( $s, $id, $today, array( 'qt' => $day ) );
				} );
				tw_in( $worlds['A'], static function ( $s ) use ( $id, $today, $day ) {
					global $settings;
					return FisHotel\Misc\Sections\Clean_Room\Qt_Start::set_for_order( $s, $s->order( $id ), $day, array( 'actor_id' => 8 ), $today, $settings );
				} );
				$met['changed'] = ( $met['changed'] ?? 0 ) + 1;
				if ( $day !== tw_in( $worlds['B'], static function ( $s ) use ( $id ) { return Early_Qt::main_day( Early_Qt::of( $s, $id )['set'] ); } ) ) { // (Nothing to change: an answer had moved it there.)
					return "$today: the change was not taken: " . $said['message'];
				}
			}
		}
		// The morning: the same in both.
		$see  = static function ( $need ) use ( &$worlds, $today ) {
			$a = tw_in( $worlds['A'], static function ( $s ) use ( $today, $need ) { return eq_view( $s, $today, array(), $need ); } );
			$b = tw_in( $worlds['B'], static function ( $s ) use ( $today, $need ) { return eq_view( $s, $today, array(), $need ); } );
			return array( $a, eq_diff( $a, $b ) );
		};
		list( $view, $diff ) = $see( 0 === ( $n + $seed ) % 9 );
		if ( '' !== $diff ) {
			return "$today, the morning: $diff";
		}
		$met['mornings'] = ( $met['mornings'] ?? 0 ) + 1;
		$met['lines']    = ( $met['lines'] ?? 0 ) + count( $view['missed'] );
		// The count.
		foreach ( $orders as $i => $order ) {
			foreach ( isset( $left[ $i ] ) ? array( $order['count'], $order['count'] + $order['late'] ) : array() as $turn => $day ) {
				if ( $day !== $n || ! $left[ $i ] ) {
					continue;
				}
				$lines      = 0 === $turn && $order['late'] > 0 ? array_slice( $left[ $i ], 0, max( 1, (int) floor( count( $left[ $i ] ) / 2 ) ) ) : $left[ $i ];
				$left[ $i ] = array_values( array_diff( $left[ $i ], $lines ) );
				$id         = $orders[ $i ]['id'];
				$said       = tw_in( $worlds['B'], static function ( $s ) use ( $id, $order, $lines, $today, $at, &$met ) {
					$counts = array();
					foreach ( $s->order( $id )['lines'] as $k => $line ) {
						if ( in_array( $k, $lines, true ) ) {
							$counts[ (int) $line['id'] ] = array( 6, 0, count( $order['ends'][ $k ] ) > 1 || 901 === $order['ends'][ $k ][0][1] ? 0 : $order['ends'][ $k ][0][1] );
						}
					}
					$logs = $s->logs;
					$gen  = Early_Qt::of( $s, $id )['gen'];
					if ( $gen > 1 ) { // A page left open since the press before the last one: nothing is checked in.
						$was = array( $s->stays, $s->events, Early_Qt::of( $s, $id ) );
						$out = eq_checkin( $s, $id, $today, $counts, $at( $order['start'] ), $gen - 1 );
						if ( empty( $out['reload'] ) || array( $s->stays, $s->events, Early_Qt::of( $s, $id ) ) !== $was ) {
							return array( 'error' => 'a page left open checked them in: ' . json_encode( $out ) );
						}
						$met['stale'] = ( $met['stale'] ?? 0 ) + 1;
					}
					$out  = eq_checkin( $s, $id, $today, $counts );
					return $logs === $s->logs ? $out : array( 'error' => 'the check-in wrote in the tank log' );
				} );
				if ( ! empty( $said['error'] ) || ! empty( $said['errors'] ) || count( $lines ) !== (int) $said['created'] ) {
					return "$today: the check-in: " . json_encode( $said );
				}
				$met['checkins'] = ( $met['checkins'] ?? 0 ) + 1;
				$met['partly']   = ( $met['partly'] ?? 0 ) + ( $left[ $i ] ? 1 : 0 );
				list( $view, $diff ) = $see( true );
				if ( '' !== $diff ) {
					return "$today, after the check-in: $diff";
				}
			}
		}
		$moved = false;
		foreach ( $orders as $i => $order ) {
			if ( ! isset( $left[ $i ] ) ) {
				continue;
			}
			$id  = $order['id'];
			$all = $order['count'] + $order['late']; // The day the last line is counted.
			// The QT start moved on its card after the count — and moved back to the day it had, up to a week later.
			$on   = $order['card'] >= 0 && ! $left[ $i ] ? $n - $all - $order['card'] : -1;
			$days = 0 === $on ? array( $at( $order['to'] + 1 ) ) : array();
			if ( 0 === $on ) {
				$order['had']        = tw_in( $worlds['A'], static function ( $s ) use ( $id, $today ) {
					global $settings;
					return (string) $s->stay( (int) $s->order( $id )['lines'][0]['stay_id'], $today, $settings )['qt_start_date'];
				} );
				$orders[ $i ]['had'] = $order['had'];
			}
			if ( ( $seed + $i ) % 8 === $on ) {
				$days[]           = $order['had'];
				$met['card_back'] = ( $met['card_back'] ?? 0 ) + 1;
			}
			foreach ( $days as $day ) {
				foreach ( $worlds as $name => &$world ) {
					tw_in( $world, static function ( $s ) use ( $id, $today, $day ) {
						global $settings;
						$out = Qt_Start::set_for_order( $s, $s->order( $id ), $day, array( 'actor_id' => 8 ), $today, $settings );
						if ( false !== strpos( (string) $out['error'], 'no fish in tanks yet' ) ) {
							eq_save( $s, $id, $today, array( 'qt' => $day ) ); // Its only group is taken back: the day is on the order again, as the card says.
						}
						return $out;
					} );
				}
				unset( $world );
				$moved       = true;
				$met['card'] = ( $met['card'] ?? 0 ) + 1;
			}
			// World B: the arrival of its last line — the one in the temporary tank, if it has one — taken back, counted again
			// days later. (A Split's arrival cannot be taken back alone.)
			$k    = 'temp' === $order['how'] ? 0 : count( $order['ends'] ) - 1;
			$tank = $order['ends'][ $k ][0][1];
			// World B, the day everything is counted (and before every second Undo): one more bag of that line put in with the phone and
			// taken back. No screen may say then that the order is not checked in yet, and To do stays as it is.
			$bag = static function ( $s ) use ( $id, $k, $tank, $today, $n ) {
				$line = (int) $s->order( $id )['lines'][ $k ]['id'];
				return false !== strpos( od_bag( $s, $id, $line, 2, $today, sprintf( 'bag%04d%03d', $id, $n + 6 ), $tank ), ': 2 in' ) ? $line : 0; // (0: too many days since Received, or the line finished QT.)
			};
			if ( $n === $all && ! $left[ $i ] && 1 === count( $order['ends'][ $k ] ) ) {
				$said = tw_in( $worlds['B'], static function ( $s ) use ( $bag, $id, $today ) {
					$line = $bag( $s );
					return 0 === $line ? null : array( od_undo_last( $s, $id, $line, $today ), Early_Qt::list_notes( $s, $today )[ $id ] ?? '' );
				} );
				if ( null !== $said && array( true, '' ) !== $said ) {
					return "$today, a late bag taken back: " . json_encode( $said );
				}
				$moved           = $moved || null !== $said;
				$met['late_bag'] = ( $met['late_bag'] ?? 0 ) + ( null !== $said ? 1 : 0 );
			}
			if ( $order['undo'] >= 0 && $n === $all + $order['undo'] && ! $left[ $i ] && 1 === count( $order['ends'][ $k ] ) ) {
				if ( ( $seed + $i ) % 2 ) {
					$both = tw_in( $worlds['B'], static function ( $s ) use ( $bag, $id, $today ) {
						$line = $bag( $s );
						return $line > 0 && od_undo_last( $s, $id, $line, $today );
					} );
					$met['both_undone'] = ( $met['both_undone'] ?? 0 ) + ( $both ? 1 : 0 );
				}
				$done = tw_in( $worlds['B'], static function ( $s ) use ( $id, $k, $today ) {
					return od_undo_last( $s, $id, (int) $s->order( $id )['lines'][ $k ]['id'], $today );
				} );
				if ( $done ) {
					$met['blank_undone']  = ( $met['blank_undone'] ?? 0 ) + ( $order['lines'][ $k ][1] ? 0 : 1 );
					$moved                = true;
					$orders[ $i ]['back'] = $n + $order['again'];
					$met['undone']        = ( $met['undone'] ?? 0 ) + 1;
					$met['temp_undone']   = ( $met['temp_undone'] ?? 0 ) + ( 901 === $tank ? 1 : 0 );
				}
			}
			if ( $n === ( $orders[ $i ]['back'] ?? null ) ) {
				list( , $diff ) = $see( false );
				if ( '' !== $diff ) {
					return "$today, taken back: $diff";
				}
				$said = tw_in( $worlds['B'], static function ( $s ) use ( $id, $k, $tank, $today ) {
					return eq_checkin( $s, $id, $today, array( (int) $s->order( $id )['lines'][ $k ]['id'] => array( 6, 0, 901 === $tank ? 0 : $tank ) ) );
				} );
				if ( 1 !== (int) ( $said['created'] ?? 0 ) ) {
					return "$today: counted again: " . json_encode( $said );
				}
				$moved = true;
			}
		}
		if ( $moved ) {
			list( $view, $diff ) = $see( false );
			if ( '' !== $diff ) {
				return "$today, before the work: $diff";
			}
		}
		// The day's work, the same rows in both.
		$rows = array();
		foreach ( $view['todo'] as $water => $block ) {
			foreach ( $block['items'] as $item ) {
				$dice = mt_rand( 1, 100 );
				if ( 'feed' === $item[0] || ! empty( $item[7] ) ) {
					continue;
				}
				$med   = 'dose' === $item[2] ? Protocol::medication_key( $item[1] ) : null;
				$first = 'copper' === $med && in_array( 1, $item[5], true );
				if ( $first ? mt_rand( 0, 100 ) > $cu : $dice > $give ) {
					continue;
				}
				$log = Protocol::is_copper_test( array( 'label' => $item[1], 'kind' => $item[2] ) ) ? array( 'kind' => 'copper', 'value' => 2.4, 'note' => '' ) : array( 'kind' => $item[2], 'value' => null, 'note' => $item[0] );
				if ( null !== $med && $dice % 2 ) {
					$log = array( 'kind' => 'dose', 'value' => 5, 'note' => Protocol::dose_text( $med, 5, 'g' ) );
				}
				$rows[] = array( $water, $log + array( 'logged_at' => Store::site_noon_utc( 0 === $dice % 17 ? Replay::add_days( $today, -1 ) : $today ) ) );
			}
		}
		if ( ! mt_rand( 0, 11 ) ) {
			$rows[] = array( 'b' . mt_rand( 5, 6 ), array( 'kind' => 'dose', 'value' => 2, 'note' => Protocol::dose_text( $one( array( 'metro', $GLOBALS['fk'], 'copper' ) ), 2, 'g' ), 'logged_at' => Store::site_noon_utc( $today ) ) );
		}
		$press = $view['missed'] && ! mt_rand( 0, 2 ) ? $view['missed'][ mt_rand( 0, count( $view['missed'] ) - 1 ) ] : null;
		$verb  = null !== $press && $press[7] ? $press[7][ mt_rand( 0, count( $press[7] ) - 1 ) ] : '';
		$told  = array();
		foreach ( $worlds as $name => &$world ) {
			$told[ $name ] = tw_in( $world, static function ( $s ) use ( $rows, $press, $verb, $today ) {
				foreach ( $rows as $row ) {
					$row[1]['created_at'] = $s->clock;
					's' === $row[0][0] ? $s->log_tank( tank_id( $s, 901 ), $row[1] ) : $s->log_building( (int) substr( $row[0], 1 ), $row[1] );
				}
				if ( null === $press ) {
					return '';
				}
				foreach ( m( $s, $today )['items'] as $item ) {
					if ( eq_item_id( $item ) === $press[0] && eq_plain( $item['text'] ) === $press[1] ) {
						return empty( answer( $s, $today, $item, $verb, array( 'amount' => '5', 'unit' => 'g', 'value' => '2.4', 'date' => $today, 'reason' => 'test' ) )['error'] );
					}
				}
				return 'gone';
			} );
		}
		unset( $world );
		if ( $told['A'] !== $told['B'] ) {
			return "$today: $press[0] answered $verb: " . json_encode( $told );
		}
		$met['answers'] = ( $met['answers'] ?? 0 ) + ( true === $told['A'] ? 1 : 0 );
		$met['holds']   = ( $met['holds'] ?? 0 ) + ( null !== $press && true === $told['A'] && 'copper_start' === $press[2] ? 1 : 0 );
	}
	$protocols = $was;
	return $diff;
}

$one    = (int) getenv( 'FH_EQ_SEED' );
$worlds = max( 1, (int) ( getenv( 'FH_EQ_WORLDS' ) ?: 60 ) );
$from   = (int) getenv( 'FH_EQ_FROM' );
$met    = array();
$bad    = array();
$plain  = $protocols;
foreach ( $one ? array( $one ) : range( $from + 1, $from + $worlds ) as $seed ) {
	$protocols = $plain;
	$diff      = tw_world( $seed, $met );
	if ( '' !== $diff ) {
		$bad[] = "world $seed: $diff";
	}
}
$protocols = $plain;
echo "Twin worlds: the fish checked in at once, and counted days later\n";
check( count( (array) $bad ) . ' of ' . ( $one ? 1 : $worlds ) . ' worlds differ', ! $bad, implode( "\n       ", array_slice( $bad, 0, 6 ) ) );
if ( ! $one ) {
	check( 'the worlds are worth it: ' . json_encode( $met ), ( $met['mornings'] ?? 0 ) > 20 * $worlds && min( $met['checkins'] ?? 0, $met['partly'] ?? 0, $met['changed'] ?? 0, $met['both'] ?? 0, $met['mixed'] ?? 0, $met['card'] ?? 0, $met['undone'] ?? 0, 4 * min( 1, $met['temp_undone'] ?? 0, $met['blank_undone'] ?? 0, $met['card_back'] ?? 0, $met['both_undone'] ?? 0 ), $met['late_bag'] ?? 0, $met['stale'] ?? 0, $met['split'] ?? 0, $met['temp'] ?? 0, $met['named'] ?? 0, $met['holds'] ?? 0 ) >= ( $worlds < 60 ? 0 : 4 ) );
}
fh_finish();
