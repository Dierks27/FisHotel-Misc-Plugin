<?php
/**
 * The tank log put right (0.46.44), in random quarantines lived twice: once
 * with every dose, reading and tick logged on its day, once with some of
 * them logged late ("Done on another day?"), some pressed on the wrong day
 * and moved in History, some typed by mistake and removed, some removed and
 * put back. On the day of the last press and for a week after, both read
 * the same: red lines, runs, bath day, holds, finished groups, To do with
 * every word, copper chip and flag — and what is left on the shelf. And
 * whatever was pressed, the log reads as if only its last state had ever
 * been written: nothing remembers the way there.
 *
 * The owner's 14 Day CM, 14 Day CF, and a temporary tank on a schedule of
 * its own. Left out of the first comparison by rule, as the red box's own
 * "log it now" is: copper of the QT start day entered two or more days
 * later (the days between are then judged for nothing), and a press made
 * on or after the bath day.
 *
 * FH_LE_WORLDS=<n> lives more worlds, FH_LE_SEED=<n> others.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/log-edit-random-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/log-edit-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Log_Edit;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Shelf_Book;
use FisHotel\Misc\Sections\Clean_Room\Store;

mt_srand( (int) ( getenv( 'FH_LE_SEED' ) ?: 44 ) );
$worlds = max( 1, (int) ( getenv( 'FH_LE_WORLDS' ) ?: 60 ) );

/** A row as "Log dose", "Log reading" or Done writes it on a day. */
function lr_row( $s, $water, array $what, $day ) {
	$s->clock = Store::site_noon_utc( $day );
	$log      = array( 'kind' => $what['kind'], 'value' => $what['value'], 'note' => $what['note'], 'logged_at' => $s->clock );
	return 'b' === $water[0] ? $s->log_building( (int) substr( $water, 1 ), $log ) : $s->log_tank( tank_id( $s, 901 ), $log );
}

/** A press, and the same press again when it asks. */
function lr_press( $s, $today, $act, $id, array $more, $water ) {
	$s->clock = Store::site_noon_utc( $today );
	for ( $n = 0; $n < 2; $n++ ) {
		$r = 'log_late' === $act ? le_late( $s, $today, $water, $more['what'], $more['day'], $more ) : le_change( $s, $today, $act, $id, $more );
		if ( $r['ok'] || empty( $r['ask'] ) ) {
			break;
		}
		$more['sure'] = $r['ask'];
	}
	if ( ! $r['ok'] ) {
		check( "a press that was refused: $act on $today: " . $r['message'], false, json_encode( $more ) );
	}
	return $r;
}

/** A room: a group (or a temporary tank) that starts on a day. */
function lr_room( $schedule, $qt ) {
	global $settings;
	$s        = new Shelf_Store();
	$s->clock = Store::site_noon_utc( $qt );
	if ( 'Drops' === $schedule ) {
		$setup                             = shelf_temp( $s, 'Trifecta', 10, $qt );
		$s->setups[ $setup ]['created_at'] = Store::site_noon_utc( $qt );
		return array( $s, 's' . $setup );
	}
	le_schedule( $s, 5, $schedule );
	group( $s, 521, 'Test Goby', 4, $qt );
	return array( $s, 'b5' );
}

/** Everything the schedule asks, a few steps forgotten: [ day, what ]. */
function lr_plan( $schedule, $qt ) {
	global $protocols, $settings;
	$meds  = \FisHotel\Misc\Sections\Clean_Room\Medications::current();
	$steps = $protocols['templates'][ 'Drops' === $schedule ? 'Trifecta' : $schedule ];
	$out   = array();
	foreach ( range( 1, 14 ) as $n ) {
		$day = Replay::add_days( $qt, $n - 1 );
		foreach ( Protocol::due( \FisHotel\Misc\Sections\Clean_Room\Temp_Tanks::steps_on( $steps, $qt ), $n, 'Drops' === $schedule ? '' : 'spa' ) as $step ) {
			if ( 'feed' === $step['kind'] || ( mt_rand( 0, 11 ) === 0 && $n > 1 ) ) {
				continue;
			}
			$med = 'dose' === $step['kind'] ? \FisHotel\Misc\Sections\Clean_Room\Medications::key_for( $step['label'], $meds ) : null;
			if ( Protocol::is_copper_test( $step ) ) {
				$out[] = array( $day, array( 'kind' => 'copper', 'value' => 2.4, 'note' => '', 'med' => '' ) );
			} elseif ( null !== $med && ! \FisHotel\Misc\Sections\Clean_Room\Todo::combo( $step['label'] ) ) {
				$out[] = array( $day, array( 'kind' => 'dose', 'value' => 2, 'note' => Protocol::dose_text( $med, 2, 'copper' === $med ? 'ml' : 'g' ), 'med' => $med ) );
			} else {
				$out[] = array( $day, array( 'kind' => $step['kind'], 'value' => null, 'note' => Protocol::tick_key( $step['label'] ), 'med' => null ) );
			}
		}
	}
	return $out;
}

$count = array( 'first' => 0, 'left out' => 0, 'state' => 0, 'shelf' => 0, 'late' => 0, 'moved' => 0, 'removed' => 0, 'back' => 0 );
$wrong = array();
for ( $world = 1; $world <= $worlds; $world++ ) {
	update_option( Missed::OPTION, array( 'since' => '2026-11-01' ) );
	delete_option( Shelf_Book::OPTION );
	$schedule         = array( '14 Day CM', '14 Day CM', '14 Day CF', 'Drops' )[ $world % 4 ];
	$qt               = Replay::add_days( '2026-12-07', mt_rand( 0, 6 ) );
	list( $a, $w )    = lr_room( $schedule, $qt );
	list( $b )        = lr_room( $schedule, $qt );
	$count_shelf      = 0 === $world % 2;
	if ( $count_shelf ) {
		$b->clock = Store::site_noon_utc( Replay::add_days( $qt, -1 ) );
		press_shelf( $b, Replay::add_days( $qt, -1 ), 'count', 'tests', array( 'qty' => '25' ) );
		press_shelf( $b, Replay::add_days( $qt, -1 ), 'count', 'med:metro', array( 'qty' => '400', 'unit' => 'g' ) );
	}
	$ops   = array();
	$fair  = true;
	$last  = $qt;
	$ids   = array();
	$story = array();
	$do    = static function ( $day, $press ) use ( &$ops, &$last ) {
		$ops[] = array( $day, count( $ops ), $press );
		$last  = strcmp( $day, $last ) > 0 ? $day : $last;
	};
	$bath  = Replay::add_days( $qt, 14 );
	$tame  = 0 !== $world % 5;
	foreach ( lr_plan( $schedule, $qt ) as $at => $row ) {
		list( $day, $what ) = $row;
		$do( $day, static function () use ( $a, $w, $what, $day ) {
			lr_row( $a, $w, $what, $day );
		} );
		$dice  = mt_rand( 0, 9 );
		$late  = Replay::add_days( $day, mt_rand( 1, 4 ) );
		$fix   = Replay::add_days( $late, mt_rand( 0, 3 ) );
		$start = $day === $qt && 'copper' === $what['med'];
		if ( $tame ) {
			// Most worlds keep within the rule: put right before the bath day, copper of the first day by the day after.
			$end  = Replay::add_days( $start ? $qt : $bath, $start ? 1 : -1 );
			$late = strcmp( $late, $end ) > 0 ? $end : $late;
			$fix  = strcmp( $fix, $end ) > 0 ? $end : $fix;
			$dice = strcmp( $late, $day ) <= 0 ? 0 : $dice;
		}
		if ( $dice >= 6 && $start && strcmp( $fix, Replay::add_days( $qt, 2 ) ) >= 0 ) {
			$fair = false;
		}
		if ( $dice < 5 ) {
			$do( $day, static function () use ( $b, $w, $what, $day ) {
				lr_row( $b, $w, $what, $day );
			} );
		} elseif ( $dice < 6 ) {
			// Logged right, removed by mistake, put back.
			$do( $day, static function () use ( $b, $w, $what, $day, &$ids, $at ) {
				$ids[ $at ] = lr_row( $b, $w, $what, $day );
			} );
			$do( $late, static function () use ( $b, $w, $late, &$ids, $at ) {
				lr_press( $b, $late, 'log_remove', $ids[ $at ], array(), $w );
			} );
			$do( $fix, static function () use ( $b, $w, $fix, &$ids, $at ) {
				lr_press( $b, $fix, 'log_back', $ids[ $at ], array(), $w );
			} );
			$count['back']++;
			$fair = $fair && strcmp( $fix, $bath ) < 0;
		} elseif ( $dice < 8 && null !== $what['med'] ) {
			$do( $late, static function () use ( $b, $w, $what, $day, $late ) {
				lr_press( $b, $late, 'log_late', 0, array( 'day' => $day ) + ( 'copper' === $what['kind'] ? array( 'what' => 'reading', 'value' => '2.4' ) : array( 'what' => 'med:' . $what['med'], 'amount' => '2', 'unit' => 'copper' === $what['med'] ? 'ml' : 'g' ) ), $w );
			} );
			$count['late']++;
			$fair = $fair && strcmp( $late, $bath ) < 0;
		} else {
			// Pressed days later as today's, then moved to its day.
			$do( $late, static function () use ( $b, $w, $what, $late, &$ids, $at ) {
				$ids[ $at ] = lr_row( $b, $w, $what, $late );
			} );
			$do( $fix, static function () use ( $b, $w, $fix, $day, &$ids, $at ) {
				lr_press( $b, $fix, 'log_edit', $ids[ $at ], array( 'day' => $day ), $w );
			} );
			$count['moved']++;
			$fair = $fair && strcmp( $fix, $bath ) < 0;
		}
		$story[] = "$day {$what['note']} $dice $late $fix";
	}
	foreach ( range( 1, 2 ) as $extra ) {
		// Never happened: typed by mistake, removed.
		$day  = Replay::add_days( $qt, mt_rand( 1, 13 ) );
		$gone = Replay::add_days( $day, $tame ? 0 : mt_rand( 0, 2 ) );
		$med  = array( 'metro', $fk, '' )[ mt_rand( 0, 2 ) ];
		$do( $day, static function () use ( $b, $w, $day, $med, &$ids, $extra ) {
			$ids[ 'x' . $extra ] = lr_row( $b, $w, '' === $med ? array( 'kind' => 'copper', 'value' => 1.1, 'note' => '' ) : array( 'kind' => 'dose', 'value' => 3, 'note' => Protocol::dose_text( $med, 3, 'g' ) ), $day );
		} );
		$do( $gone, static function () use ( $b, $w, $gone, &$ids, $extra ) {
			lr_press( $b, $gone, 'log_remove', $ids[ 'x' . $extra ], array(), $w );
		} );
		$count['removed']++;
		$fair = $fair && strcmp( $gone, $bath ) < 0;
	}
	usort( $ops, static function ( $x, $y ) {
		return strcmp( $x[0], $y[0] ) ?: $x[1] - $y[1];
	} );
	foreach ( $ops as $op ) {
		call_user_func( $op[2] );
	}
	// The same room, written once with the rows as they are now.
	list( $c ) = lr_room( $schedule, $qt );
	foreach ( $b->logs as $id => $row ) {
		if ( ! Log_Edit::is_removed( $row ) && null === Log_Edit::parse_trace( $row['note'] ) ) {
			$c->logs[ $id ] = $row;
		}
	}
	foreach ( array( 0, 1, 3, 7 ) as $on ) {
		$today = Replay::add_days( $last, $on );
		$is    = le_state( $b, $today, $w );
		$count['state']++;
		if ( $is !== le_state( $c, $today, $w ) ) {
			$wrong[] = "world $world on $today: not as its last state alone";
		}
		if ( ! $fair ) {
			$count['left out']++;
			continue;
		}
		$count['first']++;
		$right = le_state( $a, $today, $w );
		if ( $is !== $right ) {
			$wrong[] = "world $world ($schedule from $qt) on $today: not as logged right the first time\n" . json_encode( $right ) . "\n" . json_encode( $is ) . "\n" . implode( "\n", $story );
		}
	}
	if ( $count_shelf ) {
		$left = array();
		foreach ( array( $a, $b ) as $s ) {
			foreach ( Shelf_Book::status( $s, $last, $settings ) as $item ) {
				$left[] = $item['key'] . ' ' . $item['left'] . ' ' . $item['unknown'];
			}
		}
		$count['shelf']++;
		if ( array_slice( $left, 0, count( $left ) / 2 ) !== array_slice( $left, count( $left ) / 2 ) ) {
			$wrong[] = "world $world: the shelf: " . json_encode( $left );
		}
	}
}
check( "$worlds worlds: {$count['late']} logged late, {$count['moved']} moved, {$count['removed']} removed, {$count['back']} put back; {$count['first']} days read as logged right the first time ({$count['left out']} left out by rule), {$count['state']} as their last state alone, {$count['shelf']} shelves", ! $wrong, count( $wrong ) . "\n" . implode( "\n", array_slice( $wrong, 0, 3 ) ) );
check( 'every kind of press was in it', min( $count['late'], $count['moved'], $count['removed'], $count['back'], $count['first'] ) > 5, json_encode( $count ) );
fh_finish();
