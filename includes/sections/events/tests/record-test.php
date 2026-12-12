<?php
/**
 * Core\Record — the one record shape every kind ends in (pure, no
 * database): make(), current_winners(), next_candidate() by position,
 * set_aside() (a reason needed, nobody left, the by-hand path where the
 * next name is typed) and only_adds(), which refuses every change but a
 * filled reason and appended lines / ranked rows.
 *
 * Run from the plugin root:  php includes/sections/events/tests/record-test.php
 */

require_once __DIR__ . '/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Core\Record;

$fh_at = '2031-01-09T15:02:11Z';
$fh_r  = Record::make( 'c4', 'fixture', array( array( 'name' => 'GobyGal', 'note' => '7 mg off' ), array( 'name' => 'SumpThing' ), 'TangTamer', array( 'name' => 'GobyGal', 'note' => '' ) ), array( 'method' => 'fixture', 'how' => 'x' ), array( 'people' => 3, 'entries' => 4 ), $fh_at, 'Shop Owner' );

echo "1. make()\n";
check( 'the keys, in order', array( 'v', 'contest', 'kind', 'decided_at', 'by', 'ranked', 'lines', 'counts', 'proof' ) === array_keys( $fh_r ), json_encode( array_keys( $fh_r ) ) );
check( 'v 1, the contest, the kind, the time, who', 1 === $fh_r['v'] && 'c4' === $fh_r['contest'] && 'fixture' === $fh_r['kind'] && $fh_at === $fh_r['decided_at'] && 'Shop Owner' === $fh_r['by'] );
check( 'ranked rows are { name, note } strings, in the order given (a bare name too)', array( array( 'name' => 'GobyGal', 'note' => '7 mg off' ), array( 'name' => 'SumpThing', 'note' => '' ), array( 'name' => 'TangTamer', 'note' => '' ), array( 'name' => 'GobyGal', 'note' => '' ) ) === $fh_r['ranked'], json_encode( $fh_r['ranked'] ) );
check(
	'one line, for ranked[0] (rank 0)',
	array(
		array(
			'n'            => 1,
			'name'         => 'GobyGal',
			'rank'         => 0,
			'at'           => $fh_at,
			'by'           => 'Shop Owner',
			'reason'       => '',
			'set_aside_at' => '',
			'set_aside_by' => '',
		),
	) === $fh_r['lines'],
	json_encode( $fh_r['lines'] )
);
check( 'counts are people / entries as whole numbers', array( 'people' => 3, 'entries' => 4 ) === $fh_r['counts'] );
check( 'a valid record', '' === Record::check( $fh_r ) );
$fh_empty = Record::make( 'c4', 'fixture', array(), array( 'method' => 'fixture' ), array(), $fh_at, 'Shop Owner' );
check( 'no ranked row: no line, and check() refuses it in words', array() === $fh_empty['lines'] && '' !== Record::check( $fh_empty ) );
check( 'a blank name is refused by check()', '' !== Record::check( Record::make( 'c4', 'fixture', array( '  ' ), array( 'method' => 'x' ), array(), $fh_at, 'x' ) ) );
check( 'a proof without a method is refused by check()', '' !== Record::check( Record::make( 'c4', 'fixture', array( 'A' ), array(), array(), $fh_at, 'x' ) ) );

echo "2. current_winners() and next_candidate()\n";
check( 'the winner standing', array( 'GobyGal' ) === Record::current_winners( $fh_r ) );
check( 'next is rank 1', 1 === Record::next_candidate( $fh_r ) );

echo "3. set_aside()\n";
$fh_e = Record::set_aside( $fh_r, '  ', '2031-01-10T10:00:00Z', 'Shop Owner' );
check( 'a reason is needed (spaces are not one)', '' !== $fh_e['error'] && $fh_r === $fh_e['record'] );
$fh_1 = Record::set_aside( $fh_r, 'Did not answer', '2031-01-10T10:00:00Z', 'Helper' );
check( 'the standing line gets the reason, the time and who', '' === $fh_1['error'] && 'Did not answer' === $fh_1['record']['lines'][0]['reason'] && '2031-01-10T10:00:00Z' === $fh_1['record']['lines'][0]['set_aside_at'] && 'Helper' === $fh_1['record']['lines'][0]['set_aside_by'] );
check( 'a new line for the next row of ranked, by position', 2 === count( $fh_1['record']['lines'] ) && 'SumpThing' === $fh_1['record']['lines'][1]['name'] && 1 === $fh_1['record']['lines'][1]['rank'] && 2 === $fh_1['record']['lines'][1]['n'] && '' === $fh_1['record']['lines'][1]['reason'] );
check( 'the new winner standing', array( 'SumpThing' ) === Record::current_winners( $fh_1['record'] ) );
check( 'ranked itself is untouched', $fh_r['ranked'] === $fh_1['record']['ranked'] );
check( 'only_adds( before, after ) holds', Record::only_adds( $fh_r, $fh_1['record'] ) );
$fh_2 = Record::set_aside( $fh_1['record'], 'Second reason', '2031-01-10T11:00:00Z', 'Helper' );
$fh_3 = Record::set_aside( $fh_2['record'], 'Third reason', '2031-01-10T12:00:00Z', 'Helper' );
check( 'by position, never by name: the same name further down is a row of its own (rank 3)', 3 === $fh_3['record']['lines'][3]['rank'] && 'GobyGal' === $fh_3['record']['lines'][3]['name'] );
check( 'the earlier reasons are kept as they were', 'Did not answer' === $fh_3['record']['lines'][0]['reason'] && 'Second reason' === $fh_3['record']['lines'][1]['reason'] );
$fh_4 = Record::set_aside( $fh_3['record'], 'Fourth reason', '2031-01-10T13:00:00Z', 'Helper' );
check( 'nobody left: refused in words, the record unchanged', '' !== $fh_4['error'] && $fh_3['record'] === $fh_4['record'] && null === Record::next_candidate( $fh_3['record'] ) );
$fh_none            = $fh_r;
$fh_none['lines'][0]['reason'] = 'Gone';
check( 'no line standing: refused', '' !== Record::set_aside( $fh_none, 'Why', $fh_at, 'x' )['error'] );

echo "4. The by-hand path (ranked grows: the next name is typed)\n";
$fh_h  = Record::make( 'c1', 'byhand', array( 'ReefDad42' ), array( 'method' => 'by-hand' ), array( 'people' => 0, 'entries' => 0 ), $fh_at, 'Shop Owner' );
$fh_h1 = Record::set_aside( $fh_h, 'Not a member', '2031-01-10T10:00:00Z', 'Shop Owner', 'GobyGal' );
check( 'a ranked row and a line are appended for the typed name', '' === $fh_h1['error'] && array( 'name' => 'GobyGal', 'note' => '' ) === $fh_h1['record']['ranked'][1] && 1 === $fh_h1['record']['lines'][1]['rank'] && 'GobyGal' === $fh_h1['record']['lines'][1]['name'] );
check( '… and only adds', Record::only_adds( $fh_h, $fh_h1['record'] ) );
check( 'a typed name that is blank is refused', '' !== Record::set_aside( $fh_h, 'Why', $fh_at, 'x', '   ' )['error'] );
check( 'without a typed name a by-hand record has nobody left', '' !== Record::set_aside( $fh_h, 'Why', $fh_at, 'x' )['error'] );

echo "5. only_adds() refuses every other change\n";
$fh_base = $fh_1['record'];
$fh_bad  = array();
foreach ( array( 'v' => 2, 'contest' => 'c5', 'kind' => 'other', 'decided_at' => '2031-01-09T15:02:12Z', 'by' => 'Someone', 'proof' => array( 'method' => 'fixture', 'how' => 'y' ), 'counts' => array( 'people' => 4, 'entries' => 4 ) ) as $k => $v ) {
	$x       = $fh_base;
	$x[ $k ] = $v;
	$fh_bad[ 'changed ' . $k ] = $x;
}
$x = $fh_base;
$x['ranked'][2]['name'] = 'Other';
$fh_bad['a ranked row changed'] = $x;
$x = $fh_base;
array_pop( $x['ranked'] );
$fh_bad['a ranked row removed'] = $x;
$x = $fh_base;
array_unshift( $x['ranked'], array( 'name' => 'Early', 'note' => '' ) );
$fh_bad['a ranked row put in front'] = $x;
$x = $fh_base;
$x['lines'][0]['name'] = 'Other';
$fh_bad['a line\'s name changed'] = $x;
$x = $fh_base;
$x['lines'][0]['reason'] = 'Another reason';
$fh_bad['a filled reason rewritten'] = $x;
$x = $fh_base;
$x['lines'][0]['reason'] = '';
$fh_bad['a filled reason emptied'] = $x;
$x = $fh_base;
array_pop( $x['lines'] );
$fh_bad['a line removed'] = $x;
$x = $fh_base;
array_splice( $x['lines'], 1, 0, array( $fh_base['lines'][1] ) );
$fh_bad['a line put in the middle'] = $x;
$x = $fh_base;
$x['extra'] = 1;
$fh_bad['a key added'] = $x;
$x = $fh_base;
unset( $x['proof'] );
$fh_bad['a key removed'] = $x;
$x            = $fh_base;
$x['lines'][] = array( 'n' => 3, 'name' => 'Nobody', 'rank' => 9, 'at' => $fh_at, 'by' => 'x', 'reason' => '', 'set_aside_at' => '', 'set_aside_by' => '' );
$fh_bad['an appended line pointing past ranked'] = $x;
$x            = $fh_base;
$x['lines'][] = array( 'n' => 3, 'name' => 'Nobody', 'rank' => 2, 'at' => $fh_at, 'by' => 'x', 'reason' => '', 'set_aside_at' => '', 'set_aside_by' => '' );
$fh_bad['an appended line whose name is not its ranked row\'s'] = $x;
$x = $fh_base;
$x['lines'][1]['set_aside_by'] = 'Someone';
$fh_bad['set aside by without a reason'] = $x;
foreach ( $fh_bad as $label => $new ) {
	check( 'refused: ' . $label, false === Record::only_adds( $fh_base, $new ) );
}
check( 'no change at all is allowed (nothing to refuse)', Record::only_adds( $fh_base, $fh_base ) );
check( 'not an array record: refused', false === Record::only_adds( $fh_base, array() ) );

echo "6. A record_update can never add or remove a winner (exactly one standing, every time)\n";
$fh_line = function ( $n, $name, $rank, $reason = '' ) use ( $fh_at ) {
	return array(
		'n'            => $n,
		'name'         => $name,
		'rank'         => $rank,
		'at'           => $fh_at,
		'by'           => 'x',
		'reason'       => $reason,
		'set_aside_at' => '' === $reason ? '' : $fh_at,
		'set_aside_by' => '' === $reason ? '' : 'x',
	);
};
$x            = $fh_base;
$x['lines'][] = $fh_line( 3, 'TangTamer', 2 );
check( 'refused: a second winner appended while the first still stands', false === Record::only_adds( $fh_base, $x ) );
$x                             = $fh_base;
$x['lines'][1]['reason']       = 'Gone';
$x['lines'][1]['set_aside_at'] = $fh_at;
$x['lines'][1]['set_aside_by'] = 'x';
check( 'refused: the winner set aside with nobody after (no winner left)', false === Record::only_adds( $fh_base, $x ) );
$x                             = $fh_base;
$x['lines'][1]['reason']       = ' ';
$x['lines'][1]['set_aside_at'] = $fh_at;
$x['lines'][1]['set_aside_by'] = 'x';
$x['lines'][]                  = $fh_line( 3, 'TangTamer', 2 );
check( 'refused: a reason of spaces only', false === Record::only_adds( $fh_base, $x ) );
$x                             = $fh_base;
$x['lines'][1]['reason']       = 'Gone';
$x['lines'][1]['set_aside_at'] = $fh_at;
$x['lines'][1]['set_aside_by'] = 'x';
$x['lines'][]                  = $fh_line( 3, 'GobyGal', 0 );
check( 'refused: an appended line re-picks a row already used (rank 0, the one set aside first)', false === Record::only_adds( $fh_base, $x ) );
$x                             = $fh_base;
$x['lines'][1]['reason']       = 'Gone';
$x['lines'][1]['set_aside_at'] = $fh_at;
$x['lines'][1]['set_aside_by'] = 'x';
$x['lines'][]                  = $fh_line( 3, 'TangTamer', 2, 'Also gone' );
$x['lines'][]                  = $fh_line( 4, 'GobyGal', 3 );
check( 'two set asides in one update, each with its next line: allowed', true === Record::only_adds( $fh_base, $x ) && array( 'GobyGal' ) === Record::current_winners( $x ) );
check( 'check() refuses a new record with two winners standing', '' !== Record::check( array_merge( $fh_r, array( 'lines' => array( $fh_r['lines'][0], $fh_line( 2, 'SumpThing', 1 ) ) ) ) ) );
check( 'check() refuses a new record whose line names another row', '' !== Record::check( array_merge( $fh_r, array( 'lines' => array( $fh_line( 1, 'Someone', 0 ) ) ) ) ) );
check( 'check() refuses a new record with nobody standing', '' !== Record::check( array_merge( $fh_r, array( 'lines' => array( $fh_line( 1, 'GobyGal', 0, 'Gone' ) ) ) ) ) );
check( 'current_winners() reads a reason of spaces as no reason', array( 'GobyGal' ) === Record::current_winners( array( 'lines' => array( $fh_line( 1, 'GobyGal', 0, '  ' ) ) ) ) );

fh_finish();
