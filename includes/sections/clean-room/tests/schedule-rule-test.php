<?php
/**
 * A step's day given by a rule (0.46.41, Protocol): "the first Wednesday
 * after QT start", "6 days after <a step above it>" — the one function
 * that turns a schedule and a QT start into day numbers, the stored
 * shape, the words, the rows of the editor, and what an older version
 * reads. The rule against a model of its own (PHP's calendar) over every
 * day of six years: a year end, a leap day, both clock changes.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/schedule-rule-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Line_Dates;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Settings;

$fluke = Protocol::medication_label( Courses::fluke_key() );
$one   = $fluke . ' 1';
$two   = $fluke . ' 2';

/** A step with a rule, as the schedule keeps it. */
function ruled( $label, $rule, array $more = array() ) {
	return array_merge( array( 'label' => $label, 'kind' => 'dose', 'day' => 1 ), $more, array( 'rule' => $rule ) );
}

/** 14 Day CM with the owner's two rules on its fluke doses. */
function owners( $weekday = 3, $days = 6 ) {
	global $one, $two;
	$steps = Protocol::seed();
	foreach ( $steps as $at => $step ) {
		if ( $one === $step['label'] ) {
			$steps[ $at ]['rule'] = array( 'type' => 'weekday', 'weekday' => $weekday );
		} elseif ( $two === $step['label'] ) {
			$steps[ $at ]['rule'] = array( 'type' => 'after', 'days' => $days, 'step' => $one );
		}
	}
	return Protocol::normalize( $steps );
}

/** label => day of a list of steps. */
function days_of( array $steps ) {
	return array_combine( array_column( $steps, 'label' ), array_column( $steps, 'day' ) );
}

echo "1. The resolver: seven QT start days\n";
$rule = owners();
$want = array( '2026-12-07' => 3, '2026-12-08' => 2, '2026-12-09' => 8, '2026-12-10' => 7, '2026-12-11' => 6, '2026-12-12' => 5, '2026-12-13' => 4 );
$bad  = array();
foreach ( $want as $start => $day ) {
	$got = days_of( Protocol::resolve( $rule, $start ) );
	if ( $day !== $got[ $one ] || $day + 6 !== $got[ $two ] ) {
		$bad[] = $start . ': ' . $got[ $one ] . ', ' . $got[ $two ];
	}
}
check( 'Mon day 3, Tue 2, Wed 8, Thu 7, Fri 6, Sat 5, Sun 4 — and the second 6 days later', array() === $bad, implode( ' | ', $bad ) );
check( 'AFTER means after: a QT that starts on a Wednesday has it on day 8, never day 1', 8 === days_of( Protocol::resolve( $rule, '2026-12-09' ) )[ $one ] );
check( '…and then the steps are 14 Day CM\'s own, key for key', Protocol::seed() === Protocol::resolve( $rule, '2026-12-09' ) );
$resolved = Protocol::resolve( $rule, '2026-12-07' );
check( 'the other steps are untouched and no rule is left in what comes out', ! Protocol::has_rules( $resolved ) && array_values( array_diff_key( $resolved, array( 5 => 1, 6 => 1 ) ) ) === array_values( array_diff_key( Protocol::seed(), array( 5 => 1, 6 => 1 ) ) ) );
check( 'resolving again changes nothing', $resolved === Protocol::resolve( $resolved, '2027-05-05' ) );
check( 'a schedule without a rule comes back as it is, whatever the date', Protocol::seed() === Protocol::resolve( Protocol::seed(), '2026-12-07' ) && Protocol::seed() === Protocol::resolve( Protocol::seed(), '' ) );
$none = Protocol::resolve( $rule, '' );
check( 'no QT start: the two steps have no day at all (left out), the others stay', 6 === count( $none ) && ! isset( days_of( $none )[ $one ] ) && ! isset( days_of( $none )[ $two ] ) );

echo "2. Against the calendar, every day of six years (a leap day, year ends, both clock changes, every weekday)\n";
$zone = date_default_timezone_get();
$bad  = array();
$n    = 0;
foreach ( array( 'UTC', 'America/Chicago', 'Pacific/Auckland' ) as $tz ) {
	date_default_timezone_set( $tz );
	for ( $weekday = 1; $weekday <= 7; $weekday++ ) {
		$steps = owners( $weekday );
		$name  = Protocol::weekday_name( $weekday );
		$from  = new DateTimeImmutable( '2023-06-01', new DateTimeZone( 'UTC' ) );
		for ( $i = 0; $i < 2200; $i++ ) {
			$start = $from->modify( "+$i days" );
			$first = $start->modify( 'next ' . strtolower( $name ) );
			$got   = days_of( Protocol::resolve( $steps, $start->format( 'Y-m-d' ) ) );
			$n++;
			if ( (int) $start->diff( $first )->days + 1 !== $got[ $one ] || $got[ $one ] < 2 || $got[ $one ] > 8 || $got[ $two ] !== $got[ $one ] + 6 ) {
				$bad[] = "$tz $name " . $start->format( 'Y-m-d' ) . ': day ' . $got[ $one ];
			}
		}
	}
}
date_default_timezone_set( $zone );
check( "$n QT starts: the day is the calendar's next such weekday, day 2 to 8", array() === $bad, implode( ' | ', array_slice( $bad, 0, 5 ) ) );
$at = static function ( $start ) use ( $rule, $one, $two ) {
	$got = days_of( Protocol::resolve( $rule, $start ) );
	return gmdate( 'D Y-m-d', strtotime( $start . ' UTC' ) + 86400 * ( $got[ $one ] - 1 ) ) . ' ' . gmdate( 'D Y-m-d', strtotime( $start . ' UTC' ) + 86400 * ( $got[ $two ] - 1 ) );
};
check( 'over a year end: 12-28-26', 'Wed 2026-12-30 Tue 2027-01-05' === $at( '2026-12-28' ), $at( '2026-12-28' ) );
check( 'over a leap day: 02-25-28', 'Wed 2028-03-01 Tue 2028-03-07' === $at( '2028-02-25' ), $at( '2028-02-25' ) );
check( 'over the clock change in spring: 03-12-27', 'Wed 2027-03-17 Tue 2027-03-23' === $at( '2027-03-12' ), $at( '2027-03-12' ) );

echo "3. Chains: of chains, of a day number, of a repeating step\n";
$chain = Protocol::normalize(
	array(
		Protocol::step( 'Bath', 'other', 5, 2, 9 ),
		ruled( 'A', array( 'type' => 'weekday', 'weekday' => 1 ) ),
		ruled( 'B', array( 'type' => 'after', 'days' => 3, 'step' => 'A' ) ),
		ruled( 'C', array( 'type' => 'after', 'days' => 1, 'step' => ' b ' ) ),
		ruled( 'D', array( 'type' => 'after', 'days' => 4, 'step' => 'Bath' ), array( 'every' => 2 ) ),
		ruled( 'E', array( 'type' => 'after', 'days' => 2, 'step' => 'C', 'for' => 5 ), array( 'every' => 2 ) ),
	)
);
$got   = Protocol::resolve( $chain, '2026-12-11' ); // A Friday: Monday is day 4.
check( 'A day 4, B 7, C 8 (a chain of a chain), D 9 (from the first day of a repeating step), E 10', array( 'Bath' => 5, 'A' => 4, 'B' => 7, 'C' => 8, 'D' => 9, 'E' => 10 ) === days_of( $got ), json_encode( days_of( $got ) ) );
check( 'a repeat goes on from the day the step falls on: E every 2 days for 5 days = days 10, 12, 14; D has no last day', 14 === $got[5]['until'] && null === $got[4]['until'] && Protocol::is_due( $got[5], 12 ) && Protocol::is_due( $got[5], 14 ) && ! Protocol::is_due( $got[5], 16 ) && Protocol::is_due( $got[4], 41 ) );
check( 'the name is kept as the followed step writes it', 'B' === $chain[3]['rule']['step'] );

echo "4. The stored shape, and what 0.46.40 reads of it\n";
check( 'normalising twice changes nothing (and through JSON, as a temporary tank keeps it)', $rule === Protocol::normalize( $rule ) && $chain === Protocol::normalize( $chain ) && $chain === Protocol::normalize( json_decode( json_encode( $chain ), true ) ) );
check( 'the rule sits beside the ordinary keys', array( 'type' => 'weekday', 'weekday' => 3, 'for' => null ) === $rule[5]['rule'] && array( 'type' => 'after', 'days' => 6, 'step' => $one, 'for' => null ) === $rule[6]['rule'] );
$strip = static function ( array $steps ) {
	return array_map( static function ( $step ) {
		unset( $step['rule'] );
		return $step;
	}, $steps );
};
check( 'without the rule the steps have the latest days it can give, day 8 and day 14: 14 Day CM as it is', Protocol::seed() === $strip( $rule ) );
check( 'no group\'s day is ever later than the stored one', array() === array_filter( Protocol::week_starts(), static function ( $start ) use ( $chain ) {
	foreach ( Protocol::resolve( $chain, $start ) as $at => $step ) {
		if ( $step['day'] > $chain[ $at ]['day'] || ( null !== $step['until'] && $step['until'] > $chain[ $at ]['until'] ) ) {
			return true;
		}
	}
	return false;
} ) );
check( 'a step with no rule gets no new key', array( 'label', 'kind', 'day', 'every', 'until', 'where', 'note' ) === array_keys( $rule[0] ) );
$raw = array(
	'a rule that is no array'    => 'x',
	'no such weekday'            => array( 'type' => 'weekday', 'weekday' => 9 ),
	'no such kind of rule'       => array( 'type' => 'moon', 'weekday' => 3 ),
	'a step that is not there'   => array( 'type' => 'after', 'days' => 6, 'step' => 'Nobody' ),
	'the step itself'            => array( 'type' => 'after', 'days' => 6, 'step' => 'Me' ),
	'no days'                    => array( 'type' => 'after', 'days' => 0, 'step' => 'Up' ),
	'past the last day'          => array( 'type' => 'after', 'days' => 119, 'step' => 'Up' ),
	'an array where a name goes' => array( 'type' => 'after', 'days' => 6, 'step' => array( 'Up' ) ),
);
foreach ( $raw as $what => $one_rule ) {
	$steps = Protocol::normalize( array( Protocol::step( 'Up', 'other', 2 ), ruled( 'Me', $one_rule, array( 'day' => 11 ) ) ) );
	check( "stored damage, $what: the step keeps the day number it has", 11 === $steps[1]['day'] && ! isset( $steps[1]['rule'] ) );
}
$option = Protocol::normalize_option( array( 'default' => 'Mine', 'templates' => array( 'Mine' => $rule ) ) );
check( 'the option carries it through', $rule === $option['templates']['Mine'] );
check( 'an option of an older version reads as before', Protocol::templates() === Protocol::normalize_option( array( 'default' => '14 Day CM', 'templates' => Protocol::templates() ) )['templates'] && Protocol::seed() === Protocol::normalize_option( Protocol::seed() )['templates']['14 Day CM'] );
check( 'no seed has a rule', array() === array_filter( Protocol::templates(), array( Protocol::class, 'has_rules' ) ) );

echo "5. The words\n";
check( 'describe(): the rule, never a code', $one . ' · dose · first Wednesday after QT start · anywhere' === Protocol::describe( $rule[5] ) && $two . ' · dose · 6 days after ' . $one . ' · anywhere' === Protocol::describe( $rule[6] ), Protocol::describe( $rule[6] ) );
check( 'repeats: "…, then every 2 days", "…, every 2 days for 5 days"', '4 days after Bath, then every 2 days' === Protocol::rule_text( $chain[4] ) && '2 days after C, every 2 days for 5 days' === Protocol::rule_text( $chain[5] ) && '1 day after B' === Protocol::rule_text( $chain[3] ), Protocol::rule_text( $chain[5] ) );
$line = "$one, $two — QT start Mon: day 3 and day 9 (Wed, Tue) · Tue: day 2 and day 8 · Wed: day 8 and day 14 · Thu: day 7 and day 13 · Fri: day 6 and day 12 · Sat: day 5 and day 11 · Sun: day 4 and day 10";
check( 'the line of a real week', $line === Protocol::week_line( $rule ), Protocol::week_line( $rule ) );
$mixed = Protocol::normalize( array( Protocol::step( 'Up', 'other', 2 ), ruled( 'Me', array( 'type' => 'after', 'days' => 5, 'step' => 'Up' ) ) ) );
check( 'a chain of a day number falls on another weekday each time: they are all said', 'Me — QT start Mon: day 7 (Sun) · Tue: day 7 (Mon) · Wed: day 7 (Tue) · Thu: day 7 (Wed) · Fri: day 7 (Thu) · Sat: day 7 (Fri) · Sun: day 7 (Sat)' === Protocol::week_line( $mixed ), Protocol::week_line( $mixed ) );
check( 'no rule, no line', '' === Protocol::week_line( Protocol::seed() ) );

echo "6. The day's list: each group on its own QT start\n";
$stays = array(
	array( 'id' => 1, 'species' => 'Test Goby', 'qty_live' => 2, 'checkin_date' => '2026-12-07' ),  // Monday: Wed 12-09 is day 3.
	array( 'id' => 2, 'species' => 'Test Blenny', 'qty_live' => 2, 'checkin_date' => '2026-12-09' ), // Wednesday: Wed 12-16 is day 8.
);
$asked = array();
for ( $i = 0; $i < 20; $i++ ) {
	$date = gmdate( 'Y-m-d', strtotime( '2026-12-07 UTC' ) + 86400 * $i );
	foreach ( Protocol::todo( $rule, $stays, $date, 'spa' ) as $item ) {
		if ( 0 === strpos( $item['label'], $fluke ) ) {
			$asked[] = $item['stay_id'] . ' ' . substr( $item['label'], -1 ) . ' ' . $date . ' day ' . $item['day'];
		}
	}
}
check( 'two groups in one water, two QT starts: each its own Wednesday and Tuesday', array( '1 1 2026-12-09 day 3', '1 2 2026-12-15 day 9', '2 1 2026-12-16 day 8', '2 2 2026-12-22 day 14' ) === $asked, implode( ' | ', $asked ) );
check( 'fish waiting for a QT start to come have nothing due', array( 'Feed' ) === array_column( Protocol::todo( $rule, array( array( 'id' => 3, 'species' => 'X', 'qty_live' => 1, 'day' => -4 ) ), '2026-12-09', 'spa' ), 'label' ) );

echo "7. The bath and move day by a rule\n";
$move = Protocol::normalize( array( Protocol::feed_step(), ruled( 'Move to the Clean Room', array( 'type' => 'weekday', 'weekday' => 1 ) ) ) );
check( 'the planned Clean Room day is each group\'s own', '2026-12-14' === Line_Dates::finished_plan( '2026-12-07', array( 'steps' => $move ) ) && '2026-12-14' === Line_Dates::finished_plan( '2026-12-10', array( 'steps' => $move ) ) );
check( 'a temporary tank\'s own day 1 is what counts there', '2026-12-14' === Line_Dates::finished_plan( '2026-12-07', array( 'steps' => $move, 'start' => '2026-12-08' ) ) );

echo "8. The rows of the editor\n";
$form = static function ( array $change = array(), array $drop = array() ) {
	global $one, $two;
	$rows = array();
	foreach ( Protocol::seed() as $i => $step ) {
		$rows[ $i ] = array(
			'label' => $step['label'],
			'kind'  => $step['kind'],
			'when'  => $one === $step['label'] ? 'weekday' : ( $two === $step['label'] ? 'after' : 'day' ),
			'day'   => (string) $step['day'],
			'weekday'    => '3',
			'after_days' => '6',
			'after'      => $two === $step['label'] ? '5' : '',
			'every' => (string) $step['every'],
			'until' => null === $step['until'] ? '' : (string) $step['until'],
			'where' => $step['where'],
			'note'  => $step['note'],
		);
	}
	foreach ( $change as $i => $fields ) {
		$rows[ $i ] = array_merge( $rows[ $i ], $fields );
	}
	foreach ( $drop as $i ) {
		unset( $rows[ $i ] );
	}
	return Protocol::from_form( $rows );
};
$read = $form();
check( 'the owner\'s two rules, as posted', array() === $read['errors'] && $rule === $read['steps'], json_encode( $read['errors'] ) );
$plain = array_map( static function ( $step ) {
	return array_map( 'strval', $step );
}, Protocol::seed() );
check( 'rows as an older page posts them (no "when") read as before', array( 'steps' => Protocol::normalize( $plain ), 'errors' => array() ) === Protocol::from_form( $plain ) );
check( 'every row on "day number": the schedule as before, byte for byte', serialize( Protocol::seed() ) === serialize( $form( array( 5 => array( 'when' => 'day' ), 6 => array( 'when' => 'day' ) ) )['steps'] ) );
$renamed = $form( array( 5 => array( 'label' => 'First treatment' ) ) );
check( 'the followed step renamed in the same save: the chain goes with it', array() === $renamed['errors'] && 'First treatment' === $renamed['steps'][6]['rule']['step'] );
$gone = $form( array(), array( 5 ) );
check( 'the followed step removed: refused, in words', array( "\"$two\" follows a step that is not in the list any more. Choose the step it follows, or give it a day number." ) === $gone['errors'], json_encode( $gone['errors'] ) );
check( '…its name emptied: the same', $gone['errors'] === $form( array( 5 => array( 'label' => ' ' ) ) )['errors'] );
$below = "\"$one\" can only follow a step above it in the list.";
check( 'a chain to a step below, or to itself: refused', array( $below ) === $form( array( 5 => array( 'when' => 'after', 'after' => '7' ) ) )['errors'] && array( $below ) === $form( array( 5 => array( 'when' => 'after', 'after' => '5' ) ) )['errors'] );
check( '…so a loop cannot be typed', array( $below ) === $form( array( 5 => array( 'when' => 'after', 'after' => '6' ) ) )['errors'] );
$twice = $form( array( 4 => array( 'label' => strtoupper( $one ) ) ) );
check( 'two steps above with the followed name: refused', 1 === count( $twice['errors'] ) && false !== strpos( $twice['errors'][0], 'two steps above it have that name' ), json_encode( $twice['errors'] ) );
foreach ( array( '', '0', '-2', '6.5', 'six' ) as $typed ) {
	check( 'days after "' . $typed . '": refused', array( "\"$two\": type how many days after \"$one\", a whole number from 1 up." ) === $form( array( 6 => array( 'after_days' => $typed ) ) )['errors'] );
}
check( 'no weekday: refused', array( "\"$one\": choose the weekday." ) === $form( array( 5 => array( 'weekday' => '' ) ) )['errors'] && array() !== $form( array( 5 => array( 'weekday' => '8' ) ) )['errors'] );
check( 'day 120 is the last day: 112 after it goes, 113 is refused', array() === $form( array( 6 => array( 'after_days' => '112' ) ) )['errors'] && array( "\"$two\" could fall after day 120. A step falls on day 1 to 120." ) === $form( array( 6 => array( 'after_days' => '113' ) ) )['errors'] );
$until = $form( array( 5 => array( 'every' => '1', 'until' => '3' ) ) );
check( 'Every 1, Until 3 on a rule: three days from the day it falls on', array() === $until['errors'] && 3 === $until['steps'][5]['rule']['for'] && 10 === $until['steps'][5]['until'] && 5 === Protocol::resolve( $until['steps'], '2026-12-07' )[5]['until'] );
check( '…a last day that is no number, or past day 120: refused', array() !== $form( array( 5 => array( 'every' => '1', 'until' => 'x' ) ) )['errors'] && array() !== $form( array( 5 => array( 'every' => '1', 'until' => '115' ) ) )['errors'] );
$both = $form( array( 6 => array( 'after_days' => 'x' ) ), array() );
check( 'every sentence comes at once', 2 === count( $form( array( 5 => array( 'weekday' => '' ), 6 => array( 'after_days' => 'x' ) ) )['errors'] ) );
check( 'nothing, or rubbish: no steps, no error', array( 'steps' => array(), 'errors' => array() ) === Protocol::from_form( null ) && array( 'steps' => array(), 'errors' => array() ) === Protocol::from_form( array( 'x', 7 ) ) );

fh_finish();
