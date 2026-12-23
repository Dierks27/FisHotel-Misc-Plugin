<?php
/**
 * On the shelf (0.46.40), the look ahead (Shelf_Need, pure): "The
 * quarantines running now need 6 more tests." / "… 25.5 g more."
 *
 * It must be exactly what To do will show, day by day. So beside the
 * numbers worked out by hand on the owner's schedule (Copper test Day 2,
 * Every 4, Until 15; Metronidazole every other day from day 2, six doses),
 * every room here — and 15 random ones — is WALKED: each morning the real
 * room is read, every open copper test and dose is counted and then really
 * logged, until nothing is asked any more. The need is told again on EVERY
 * one of those mornings, also past the schedule's last day (a run that
 * moved still asks then), and must each time be the sum of what is still
 * asked from there on.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/shelf-need-test.php
 * FH_NEED_ROOMS=<n> walks more random rooms; FH_NEED_MISSED=all goes
 * through every way of missing the first eight doses (256).
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Dose;
use FisHotel\Misc\Sections\Clean_Room\Medications;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Shelf_Need;
use FisHotel\Misc\Sections\Clean_Room\Todo;

// The owner's schedule, and a second one with a daily medication and a line of three.
$owner = array(
	Protocol::feed_step(),
	Protocol::step( 'Copper Power to 2.0', 'dose', 1, 0, null, 'spa', '' ),
	Protocol::step( 'Copper test', 'test', 2, 4, 15, 'spa', '' ),
	Protocol::step( 'Metronidazole', 'dose', 2, 2, 12, 'spa', '' ),
	Protocol::step( $fname . ' 1', 'dose', 8, 0, null, 'any', '' ),
	Protocol::step( $fname . ' 2', 'dose', 14, 0, null, 'any', '' ),
	Protocol::step( 'Bath, then move to the Clean Room', 'water_change', 16, 0, null, 'spa', '' ),
);
$other = array(
	Protocol::feed_step(),
	Protocol::step( 'Copper Power to 2.0', 'dose', 1, 0, null, 'spa', '' ),
	Protocol::step( 'Copper test', 'test', 2, 1, 15, 'spa', '' ),
	Protocol::step( 'Formalin', 'dose', 5, 1, 14, 'spa', '' ),
	Protocol::step( 'Move to the Clean Room', 'other', 15, 0, null, 'spa', '' ),
);
$three = array(
	Protocol::feed_step(),
	Protocol::step( 'Metronidazole + Kanamycin + Furan-2', 'dose', 1, 0, null, 'any', '' ),
	Protocol::step( 'Metronidazole 40 mg/gal', 'dose', 3, 2, 7, 'any', '' ),
);
Settings::save_protocols( array( 'default' => 'Owner', 'templates' => array( 'Owner' => $owner, 'Other' => $other, 'Three' => $three ) ) );
$protocols = Settings::protocols();
$meds      = Medications::from_settings( $settings );
$wanted    = array( 'metro', $fk, 'formalin', 'copper' );
$b5        = 5; // Building 500 (205 gal) and 600 (100 gal) of the seeded layout.
$b6        = 6;

/** The need told on a morning. */
function need( Lines_Store $s, $today, $each = false ) {
	global $settings, $protocols, $wanted, $meds;
	$s->room( $today, $settings, $protocols );
	return Shelf_Need::look( $s->room_seen(), $today, $settings, $protocols, true, $wanted, $meds, $each );
}

/**
 * What the real To do asks from $today on, everything logged on its day:
 * the same shape as look()'s days. $told: the need told each morning,
 * date => look(). $miss: the doses not given, by their place among the
 * Metronidazole lines asked (0, 1, …).
 */
function walked( Lines_Store $s, $today, &$told = array(), array $miss = array(), $through = 60 ) {
	global $settings, $protocols, $wanted, $meds;
	$s    = clone $s;
	$opt  = get_option( Missed::OPTION );
	$days = array();
	$told = array();
	$nth  = 0;
	$idle = 0; // Mornings in a row with nothing asked: a fortnight of them is the end.
	for ( $n = 0; $n < $through && $idle < 14; $n++ ) {
		$date     = Replay::add_days( $today, $n );
		$idle++;
		$s->clock = $date . ' 18:00:00';
		$room     = $s->room( $date, $settings, $protocols );
		$told[ $date ] = Shelf_Need::look( $s->room_seen(), $date, $settings, $protocols, true, $wanted, $meds );
		foreach ( $room['todo']['blocks'] as $block ) {
			$temp  = 'temp' === $block['type'];
			$water = $temp ? 's' . $block['setup_id'] : 'b' . $block['building_id'];
			$write = static function ( array $log ) use ( $s, $temp, $block ) {
				$temp ? $s->log_tank( (int) $block['tank_id'], $log ) : $s->log_building( (int) $block['building_id'], $log );
			};
			foreach ( $block['items'] as $item ) {
				if ( ! empty( $item['done'] ) || 'feed' === $item['kind'] ) {
					continue;
				}
				$idle = 0;
				if ( Protocol::is_copper_test( $item ) ) {
					$days[ $date ][ $water ]['copper_tests'] = 1;
					$write( array( 'kind' => 'copper', 'value' => 2.4 ) );
					continue;
				}
				if ( $miss && 'Metronidazole' === $item['label'] && in_array( $nth++, $miss, true ) ) {
					$told = array(); // What was not given is asked again later: compared from the next morning on.
					$days = array();
					continue;
				}
				if ( 'dose' === $item['kind'] ) {
					// The amount as the line itself writes it: "suggested 5.1 g for 205 gal", "Metronidazole: 40 mg/gal = 8.2 g for 205 gal; …".
					foreach ( explode( '; ', (string) $item['dose'] ) as $text ) {
						$words = explode( ' ', (string) substr( $text, 0, (int) strrpos( $text, ' for ' ) ) );
						$unit  = array_pop( $words );
						$med   = Medications::key_for( Todo::combo( $item['label'] ) ? explode( ':', $text )[0] : $item['label'], $meds );
						if ( null !== $med && in_array( $med, $wanted, true ) && in_array( $unit, Medications::UNITS, true ) ) {
							$days[ $date ][ $water ][ $med ] = Dose::convert( (float) array_pop( $words ), $unit, $meds[ $med ]['unit'] );
						}
					}
				}
				$write( array( 'kind' => $item['kind'], 'note' => Protocol::tick_key( $item['label'] ), 'value' => null ) );
			}
		}
	}
	update_option( Missed::OPTION, $opt );
	return $days;
}

/** Every morning's need against what To do asks from that morning on: '' — else what differs. */
function mornings( array $told, array $days ) {
	global $wanted;
	foreach ( $told as $date => $need ) {
		$sum = array( 'copper_tests' => 0 ) + array_fill_keys( $wanted, 0.0 );
		foreach ( $days as $day => $waters ) {
			foreach ( strcmp( $day, $date ) >= 0 ? $waters : array() as $what ) {
				foreach ( $what as $key => $amount ) {
					$sum[ $key ] += $amount;
				}
			}
		}
		foreach ( $sum as $key => $amount ) {
			$is = 'copper_tests' === $key ? $need['copper_tests'] : $need['meds'][ $key ];
			if ( 'copper' !== $key && ( null === $is || abs( $is - $amount ) > 0.01 ) ) {
				return "on $date $key: told " . json_encode( $is ) . ", To do still asks $amount";
			}
		}
	}
	return '';
}

/** The need and the walk say the same, day by day, in sum, and on every morning to the end: '' — else what differs. */
function agrees( Lines_Store $s, $today ) {
	global $wanted;
	$need = need( $s, $today );
	$told = array();
	$real = walked( $s, $today, $told );
	$late = mornings( $told, $real );
	if ( '' !== $late ) {
		return $late;
	}
	$flat = static function ( array $days ) {
		$out = array();
		foreach ( $days as $date => $waters ) {
			foreach ( $waters as $water => $what ) {
				foreach ( $what as $key => $amount ) {
					$out[ "$date $water $key" ] = round( (float) $amount, 3 );
				}
			}
		}
		ksort( $out );
		return $out;
	};
	$a = $flat( $need['days'] );
	$b = $flat( $real );
	if ( $a !== $b ) {
		return 'need only ' . json_encode( array_diff_assoc( $a, $b ) ) . ', To do only ' . json_encode( array_diff_assoc( $b, $a ) );
	}
	$sum = array( 'copper_tests' => 0 ) + array_fill_keys( $wanted, 0.0 );
	foreach ( $b as $key => $amount ) {
		$sum[ explode( ' ', $key )[2] ] += $amount;
	}
	if ( $sum['copper_tests'] !== $need['copper_tests'] && (int) $sum['copper_tests'] !== $need['copper_tests'] ) {
		return 'tests ' . $sum['copper_tests'] . ' / ' . json_encode( $need['copper_tests'] );
	}
	foreach ( $wanted as $med ) {
		if ( 'copper' !== $med && ( null === $need['meds'][ $med ] || abs( $need['meds'][ $med ] - $sum[ $med ] ) > 0.01 ) ) {
			return $med . ' ' . $sum[ $med ] . ' / ' . json_encode( $need['meds'][ $med ] );
		}
	}
	$each = need( $s, $today, true );
	return $each === $need ? '' : 'one group of each kind reads otherwise than every group';
}

/** A group in a tank from day 1 = 12-01, everything of the schedule logged up to (not with) day $day, but the days in $skip. */
function on_day( $day, array $skip = array(), $tank = 521, $s = null ) {
	global $settings, $protocols;
	$s = null === $s ? fresh() : $s;
	group( $s, $tank, 'Test Goby', 2, d( 1 ) );
	$building = (int) $s->tank_by_number( $tank )['building_id'];
	for ( $n = 1; $n < $day; $n++ ) {
		$s->clock = d( $n ) . ' 18:00:00';
		if ( 1 === $n ) {
			cu_dose( $s, $building, d( 1 ) );
		}
		if ( in_array( $n, array( 2, 6, 10, 14 ), true ) && ! in_array( "test$n", $skip, true ) ) {
			cu_read( $s, $building, d( $n ) );
		}
		if ( $n >= 2 && $n <= 12 && 0 === $n % 2 && ! in_array( "metro$n", $skip, true ) ) {
			metro( $s, $building, d( $n ) );
		}
		if ( 8 === $n || 14 === $n ) {
			fluke( $s, $building, d( $n ) );
		}
	}
	$s->clock = d( $day ) . ' 15:00:00';
	return $s;
}
function grams( $need, $med ) {
	return null === $need['meds'][ $med ] ? null : round( $need['meds'][ $med ] / 1000, 4 );
}

/* ------------------------------------------------------------------ */
echo "1. Copper tests on Day 2, Every 4, Until 15 (days 2, 6, 10, 14)\n";

foreach ( array( 1 => 4, 2 => 4, 3 => 3, 6 => 3, 7 => 2, 14 => 1, 15 => 0 ) as $day => $n ) {
	$s = on_day( $day );
	check_same( "one water on day $day, today's not read yet: $n more", $n, need( $s, d( $day ) )['copper_tests'] );
	check_same( '…as To do shows it, day by day', '', agrees( $s, d( $day ) ) );
}
$s = on_day( 6 );
cu_read( $s, $b5, d( 6 ) );
check_same( 'day 6, today\'s reading logged: 2 more', 2, need( $s, d( 6 ) )['copper_tests'] );
$s = on_day( 6, array(), 611, on_day( 6 ) );
check_same( 'two waters on day 6: 6 more', 6, need( $s, d( 6 ) )['copper_tests'] );
check_same( '…as To do shows it', '', agrees( $s, d( 6 ) ) );
$s = on_day( 3 );
group( $s, 511, 'Late Goby', 2, d( 3 ) );
check_same( 'two batches in one water, days 3 and 1: each day either asks for one, one reading (12-04, 06, 08, 10, 12, 14, 16)', 7, need( $s, d( 3 ) )['copper_tests'] );
check_same( '…as To do shows it', '', agrees( $s, d( 3 ) ) );
$s = on_day( 3 );
group( $s, 511, 'Same Goby', 2, d( 1 ) );
check_same( 'two groups that started together: one reading a day', 3, need( $s, d( 3 ) )['copper_tests'] );
$s = fresh();
check_same( 'no fish in quarantine: 0', 0, need( $s, d( 3 ) )['copper_tests'] );

echo "2. A medication every other day, six doses\n";

$s = on_day( 3 );
check_same( 'day 3, one dose given: five to come at 5.1 g', 25.5, grams( need( $s, d( 3 ) ), 'metro' ) );
check_same( '…the two fluke doses at 1.9 g', 3.8, grams( need( $s, d( 3 ) ), $fk ) );
check_same( '…as To do shows it', '', agrees( $s, d( 3 ) ) );
check_same( 'day 4, today\'s dose still open: it counts', 25.5, grams( need( on_day( 4 ), d( 4 ) ), 'metro' ) );
$s = on_day( 4 );
metro( $s, $b5, d( 4 ) );
check_same( '…given: four to come', 20.4, grams( need( $s, d( 4 ) ), 'metro' ) );
$s = on_day( 4 );
$s->log_building( $b5, array( 'kind' => 'dose', 'note' => 'metronidazole' ) );
check_same( '…ticked: four to come', 20.4, grams( need( $s, d( 4 ) ), 'metro' ) );
$s = on_day( 7, array( 'metro6' ) );
$n = need( $s, d( 7 ) );
check( 'day 6 missed: the run moved, and the need is what the moved run asks', grams( $n, 'metro' ) >= 20.4 && '' === agrees( $s, d( 7 ) ), json_encode( array( grams( $n, 'metro' ), agrees( $s, d( 7 ) ) ) ) );
$last = array_keys( array_filter( $n['days'], static function ( $w ) { return isset( $w['b5']['metro'] ); } ) );
check( '…its last dose comes after the plan\'s last day (12-12)', strcmp( (string) end( $last ), d( 12 ) ) > 0, json_encode( $last ) );
$s = on_day( 9, array( 'metro6', 'metro8' ) );
check_same( 'two in a row missed, the run starts over: as To do shows it', '', agrees( $s, d( 9 ) ) );
$s = on_day( 3, array(), 611, on_day( 3 ) );
check_same( 'two waters of 205 and 100 gallons: 5 × 5.1 + 5 × 2.5', 38.0, grams( need( $s, d( 3 ) ), 'metro' ) );
check_same( '…as To do shows it', '', agrees( $s, d( 3 ) ) );

echo "3. A planned extra treatment, a temporary tank, a line of three\n";

$s = on_day( 3 );
$extra = $owner;
$extra[3] = Protocol::step( 'Metronidazole', 'dose', 2, 2, 14, 'spa', '' );
Settings::save_protocols( array( 'default' => 'Owner', 'templates' => array( 'Owner' => $extra, 'Other' => $other, 'Three' => $three ) ) );
$protocols = Settings::protocols();
check_same( 'seven doses in the schedule (one more than the run): the extra is needed too', 30.6, grams( need( $s, d( 3 ) ), 'metro' ) );
check_same( '…as To do shows it', '', agrees( $s, d( 3 ) ) );
Settings::save_protocols( array( 'default' => 'Owner', 'templates' => array( 'Owner' => $owner, 'Other' => $other, 'Three' => $three ) ) );
$protocols = Settings::protocols();

/** A temporary tank set up on a schedule. */
function temp_tank( Lines_Store $s, $template, $gallons, $start ) {
	global $protocols;
	return $s->insert_setup( array( 'tank_id' => tank_id( $s, 901 ), 'name' => 'Hospital', 'kind' => 'bucket', 'purpose' => 'test', 'gallons' => $gallons, 'template' => $template, 'steps' => $protocols['templates'][ $template ], 'start_date' => $start, 'opened_at' => $start . ' 12:00:00', 'actor_id' => 8 ) );
}
$s        = fresh();
$s->clock = d( 1 ) . ' 15:00:00';
temp_tank( $s, 'Three', 10, d( 1 ) );
$n = need( $s, d( 1 ) );
check_same( 'a 10-gallon tank: 0.25 g on the line of three, 0.4 g on days 3, 5 and 7', 1.45, grams( $n, 'metro' ) );
check_same( '…as To do shows it', '', agrees( $s, d( 1 ) ) );
$s->log_dose( (int) $s->tank_by_number( 901 )['building_id'], tank_id( $s, 901 ), 'metro', 0.25, 'g', '', 8 );
check_same( '…that one of the three logged already: not needed again', 1.2, grams( need( $s, d( 1 ) ), 'metro' ) );

echo "4. What cannot be told exactly is not told\n";

$s = on_day( 3 );
check( 'a medication dosed to a level (the amount depends on the reading): null', null === need( $s, d( 3 ) )['meds']['copper'] );
$s = fresh();
$s->clock = d( 1 ) . ' 15:00:00';
temp_tank( $s, 'Three', 0, d( 1 ) );
check( 'a water whose gallons are not known: null for what it is dosed with, the rest is told', null === need( $s, d( 1 ) )['meds']['metro'] && 0.0 === need( $s, d( 1 ) )['meds'][ $fk ], json_encode( need( $s, d( 1 ) )['meds'] ) );
// Trifecta: from day 3 on "25 % water change, then the combo" — the step says neither which medications nor how much.
$with = static function ( array $extra ) use ( $owner, $other, $three ) {
	global $protocols;
	Settings::save_protocols( array( 'default' => 'Owner', 'templates' => array( 'Owner' => $owner, 'Other' => $other, 'Three' => $three ) + $extra ) );
	$protocols = Settings::protocols();
};
$with( array( 'Trifecta' => Protocol::templates()['Trifecta'] ) );
foreach ( array( 1 => null, 2 => null, 14 => null, 15 => null, 16 => 0.0 ) as $day => $is ) {
	$s        = fresh();
	$s->clock = d( $day ) . ' 15:00:00';
	temp_tank( $s, 'Trifecta', 30, d( 1 ) );
	$n = need( $s, d( $day ) );
	check( "Trifecta, day $day: " . ( null === $is ? 'the combo still to come cannot be told, so nothing is said' : 'over, nothing to come: 0' ), $is === $n['meds']['metro'] && 0.0 === $n['meds'][ $fk ] && 0 === $n['copper_tests'], json_encode( $n['meds'] ) );
}
$s = on_day( 3 );
temp_tank( $s, 'Trifecta', 30, d( 3 ) );
$n = need( $s, d( 3 ) );
check( '…beside a building on the owner\'s schedule: not told for that medication, the others and the tests as before', null === $n['meds']['metro'] && 3.8 === grams( $n, $fk ) && 3 === $n['copper_tests'], json_encode( $n['meds'] ) );
$s->clock = d( 4 ) . ' 15:00:00';
$tri      = Protocol::templates()['Trifecta'];
$tri[3]   = Protocol::step( '25 % water change, then the combo', 'water_change', 3, 0, null, 'any', '' );
$with( array( 'Trifecta' => $tri ) );
$s        = fresh();
$s->clock = d( 3 ) . ' 15:00:00';
temp_tank( $s, 'Trifecta', 30, d( 1 ) );
check( 'the last such step open today: not told', null === need( $s, d( 3 ) )['meds']['metro'] );
$s->log_tank( tank_id( $s, 901 ), array( 'kind' => 'water_change', 'note' => '25 % water change, then the combo #0' ) );
check( '…ticked: told again', 0.0 === need( $s, d( 3 ) )['meds']['metro'] );
$tri[3] = Protocol::step( 'Water change, then the combo', 'water_change', 3, 2, null, 'any', '' );
$with( array( 'Trifecta' => $tri ) );
$s        = fresh();
$s->clock = d( 1 ) . ' 15:00:00';
temp_tank( $s, 'Trifecta', 30, d( 1 ) );
check( 'one that repeats with no last day: not told', null === need( $s, d( 1 ) )['meds']['metro'] );
$s->clock = d( 16 ) . ' 15:00:00';
check( '…nor on a day between two of them, after everything else has ended (day 16)', null === need( $s, d( 16 ) )['meds']['metro'] );
$with( array() );
$open = $owner;
$open[2] = Protocol::step( 'Copper test', 'test', 2, 4, null, 'spa', '' );
Settings::save_protocols( array( 'default' => 'Owner', 'templates' => array( 'Owner' => $open, 'Other' => $other, 'Three' => $three ) ) );
$protocols = Settings::protocols();
$s = on_day( 3 );
check( 'a copper test that repeats with no last day: null', null === need( $s, d( 3 ) )['copper_tests'] && 25.5 === grams( need( $s, d( 3 ) ), 'metro' ) );
Settings::save_protocols( array( 'default' => 'Owner', 'templates' => array( 'Owner' => $owner, 'Other' => $other, 'Three' => $three ) ) );
$protocols = Settings::protocols();
check( 'no date, no schedules: nothing told', null === Shelf_Need::look( array(), '', $settings, $protocols, true, array( 'metro' ), $meds )['copper_tests'] );

echo "5. Past the schedule's last day, while a moved run still asks\n";

// QT start 12-01-26, the doses asked on 12-06 and 12-07 not given: the run starts over and ends after day 16.
$s    = on_day( 6 );
$told = array();
$days = walked( $s, d( 6 ), $told, array( 0, 1 ) );
check_same( 'two doses missed: the last ones are asked after the plan\'s last day (12-16)', true, strcmp( (string) max( array_keys( $days ) ), d( 16 ) ) > 0 );
foreach ( $told as $date => $n ) {
	if ( strcmp( $date, d( 15 ) ) > 0 && strcmp( $date, d( 19 ) ) < 0 ) {
		$left = array_filter( array_keys( $days ), static function ( $day ) use ( $date ) { return strcmp( $day, $date ) >= 0; } );
		check( "on $date what is still asked is still needed", ( $n['meds']['metro'] > 0 ) === (bool) array_filter( $left, static function ( $day ) use ( $days ) { return isset( $days[ $day ]['b5']['metro'] ); } ), json_encode( $n['meds']['metro'] ) );
	}
}
check_same( '…and every morning the need is what To do asks from there on', '', mornings( $told, $days ) );
$bad  = array();
$sets = 'all' === getenv( 'FH_NEED_MISSED' ) ? range( 0, 255 ) : array( 3, 6, 24, 85, 192, 255 );
foreach ( $sets as $mask ) {
	$s    = on_day( 1 );
	$told = array();
	$miss = array_values( array_filter( range( 0, 7 ), static function ( $k ) use ( $mask ) { return ( $mask >> $k ) & 1; } ) );
	$days = walked( $s, d( 1 ), $told, $miss );
	$say  = mornings( $told, $days );
	if ( '' !== $say ) {
		$bad[] = 'doses ' . implode( ', ', $miss ) . " not given: $say";
	}
}
check( count( $sets ) . ' ways of missing the first eight doses: every morning after the last one missed', ! $bad, count( $bad ) . ' differ: ' . implode( "\n       ", array_slice( $bad, 0, 5 ) ) );

echo "6. Groups that run alike are looked at once\n";

/** How many of the open groups the look ahead draws for. */
function looked_at( Lines_Store $s, $today ) {
	global $settings, $protocols;
	$s->room( $today, $settings, $protocols );
	$seen  = $s->room_seen();
	$by_id = array();
	foreach ( $seen['tanks'] as $tank ) {
		$by_id[ (int) $tank['id'] ] = $tank;
	}
	$alike = new ReflectionMethod( Shelf_Need::class, 'alike' );
	$alike->setAccessible( true );
	return count( $alike->invoke( null, $seen['stays'], $seen['history']['events'], $by_id )[0] );
}
/** One event of a group at an hour of a day. */
function happened( Lines_Store $s, $id, $type, $qty, $day, $hour, $note = '', $to = null ) {
	global $settings;
	return $s->record_event( $id, array( 'type' => $type, 'qty' => $qty, 'to_tank_id' => $to, 'event_at' => d( $day ) . sprintf( ' %02d:00:00', $hour ), 'note' => $note ), d( $day ), $settings );
}
$s   = on_day( 4 );
$ids = array();
for ( $n = 0; $n < 8; $n++ ) {
	$ids[] = group( $s, 521, 'Test Goby ' . $n, 5, d( 1 ) );
}
check_same( 'eight groups typed in together, beside one typed in earlier: two are drawn', 2, looked_at( $s, d( 4 ) ) );
happened( $s, $ids[0], 'loss', 1, 2, 13, 'jumped' );
happened( $s, $ids[1], 'loss', 2, 3, 17 );
happened( $s, $ids[2], 'count', 4, 3, 18 );
happened( $s, $ids[3], 'sold', 1, 2, 19 );
$lost = happened( $s, $ids[4], 'loss', 3, 2, 20 );
happened( $s, $ids[4], 'loss', -3, 3, 14, 'undo of #' . $lost['event_id'] );
check_same( '…losses, a sale, a recount and a loss taken back, with fish left all along: still two', 2, looked_at( $s, d( 4 ) ) );
check_same( '…and the need is as To do shows it, and as every group on its own gives it', '', agrees( $s, d( 4 ) ) );
happened( $s, $ids[5], 'loss', 5, 2, 13 );
happened( $s, $ids[5], 'arrival', 2, 3, 13, '', tank_id( $s, 521 ) );
check_same( 'a group that was empty for a day stands on its own', 3, looked_at( $s, d( 4 ) ) );
happened( $s, $ids[6], 'loss', 5, 2, 14 );
happened( $s, $ids[6], 'count', 2, 3, 14 );
check_same( '…also when only a recount put fish back in it', 4, looked_at( $s, d( 4 ) ) );
check_same( '…as To do shows it', '', agrees( $s, d( 4 ) ) );

echo "7. Random rooms, each walked to its end\n";

$rooms = max( 1, (int) ( getenv( 'FH_NEED_ROOMS' ) ?: 15 ) );
$bad   = array();
mt_srand( 4640 );
for ( $r = 0; $r < $rooms; $r++ ) {
	$s     = fresh();
	$today = d( mt_rand( 2, 24 ) );
	$text  = array();
	foreach ( array( 5, 6 ) as $b ) {
		$s->buildings[ $b ]['schedule'] = 0 === mt_rand( 0, 2 ) ? 'Other' : '';
		$groups = mt_rand( 0, 3 );
		for ( $g = 0; $g < $groups; $g++ ) {
			$start = d( mt_rand( 1, 20 ) );
			if ( strcmp( $start, $today ) > 0 ) {
				continue;
			}
			$tanks = $s->tanks_in_building( $b );
			$id = group( $s, $tanks[ mt_rand( 0, count( $tanks ) - 1 ) ]['number'], 'Test Goby ' . $g, mt_rand( 1, 4 ), $start );
			// Fish lost, counted again, put back: some of it empties the group for a while.
			for ( $e = mt_rand( 0, 2 ); $e > 0; $e-- ) {
				$what = array( 'loss', 'count', 'loss', 'arrival' )[ mt_rand( 0, 3 ) ];
				$at   = min( (int) substr( $start, 8 ) + mt_rand( 0, 3 ), (int) substr( $today, 8 ) );
				happened( $s, $id, $what, mt_rand( 1, 2 ), $at, mt_rand( 18, 22 ), '', 'arrival' === $what ? tank_id( $s, $tanks[0]['number'] ) : null );
			}
			$text[] = "b$b $start";
		}
	}
	if ( 0 === mt_rand( 0, 3 ) ) {
		temp_tank( $s, 0 === mt_rand( 0, 1 ) ? 'Three' : 'Owner', mt_rand( 5, 40 ), $today );
	}
	// The days before, as they were really worked: most steps done, some missed, some dosed on another day.
	for ( $date = d( 1 ); strcmp( $date, $today ) < 0; $date = Replay::add_days( $date, 1 ) ) {
		$s->clock = $date . ' 18:00:00';
		foreach ( $s->room( $date, $settings, $protocols )['todo']['blocks'] as $block ) {
			if ( 'temp' === $block['type'] ) {
				continue;
			}
			foreach ( $block['items'] as $item ) {
				if ( ! empty( $item['done'] ) || 'feed' === $item['kind'] || 0 === mt_rand( 0, 7 ) ) {
					continue;
				}
				$s->log_building( (int) $block['building_id'], Protocol::is_copper_test( $item ) ? array( 'kind' => 'copper', 'value' => 2.4 ) : array( 'kind' => $item['kind'], 'note' => Protocol::tick_key( $item['label'] ), 'value' => null ) );
			}
		}
	}
	$s->clock = $today . ' 15:00:00';
	$say      = agrees( $s, $today );
	if ( '' !== $say ) {
		$bad[] = "room $r on $today (" . implode( ', ', $text ) . "): $say";
	}
}
check( "$rooms rooms: the need told on every morning is what To do asks, day by day, to the end", ! $bad, count( $bad ) . ' differ: ' . implode( "\n       ", array_slice( $bad, 0, 5 ) ) );

fh_finish();
