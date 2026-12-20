/**
 * Missed steps (0.46.39), the desk's answers — the pure helper of
 * js/temp-tanks-admin.js behind the red box's small forms:
 *   - missedFields(): what an answer posts — the act todo_missed, the
 *     answer (verb), the line (id) and how the page showed it (sig), and
 *     only the fields its form has (a day, an amount and its unit, a
 *     reading, a reason); an empty field is not posted.
 * And that the page uses it, and posts "Take back" with the answer's row.
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/missed-desk.test.js
 */
'use strict';

var path  = require( 'path' );
var fs    = require( 'fs' );
var board = require( path.join( __dirname, '..', 'js', 'temp-tanks-admin.js' ) );

var checks   = 0;
var failures = 0;
function check( label, ok, detail ) {
	checks++;
	if ( ok ) {
		console.log( '  ok   ' + label );
	} else {
		failures++;
		console.log( '  FAIL ' + label + ( undefined !== detail ? '\n       ' + JSON.stringify( detail ) : '' ) );
	}
}

console.log( '1. What an answer posts' );
check( 'missedFields() is there', 'function' === typeof board.missedFields );
var attrs  = { 'data-verb': 'late', 'data-id': 'b5|copper test|2026-12-05', 'data-sig': '0123456789ab' };
var fields = { date: '2026-12-06', amount: '', reason: '' };
var got    = board.missedFields( function ( name ) { return attrs[ name ]; }, function ( name ) { return undefined === fields[ name ] ? '' : fields[ name ]; } );
check( '"Done late": the act, the answer, the line, its fingerprint and the day — nothing else', JSON.stringify( { act: 'todo_missed', verb: 'late', id: 'b5|copper test|2026-12-05', sig: '0123456789ab', date: '2026-12-06' } ) === JSON.stringify( got ), got );
fields = { amount: '5.1', unit: 'g' };
attrs['data-verb'] = 'done';
got = board.missedFields( function ( name ) { return attrs[ name ]; }, function ( name ) { return undefined === fields[ name ] ? '' : fields[ name ]; } );
check( '"It was done on … — log it now" with an amount: the amount and its unit', '5.1' === got.amount && 'g' === got.unit && undefined === got.date && undefined === got.reason, got );
got = board.missedFields( function () { return undefined; }, function () { return ''; } );
check( 'a form with nothing on it: empty strings, never "undefined"', '' === got.verb && '' === got.id && '' === got.sig && 'todo_missed' === got.act, got );

// Round 3: a line id is unique on the screen — a copper start names its first group — and is posted as it is.
attrs  = { 'data-verb': 'qt_today', 'data-id': 'b5|copper start|2026-12-01|42', 'data-sig': '0123456789ab' };
fields = {};
got    = board.missedFields( function ( name ) { return attrs[ name ]; }, function ( name ) { return undefined === fields[ name ] ? '' : fields[ name ]; } );
check( 'a copper-start line of round 3 (its id names its first group): the id posted as it is', 'b5|copper start|2026-12-01|42' === got.id && 'qt_today' === got.verb, got );

console.log( '2. The page uses it' );
var src = fs.readFileSync( path.join( __dirname, '..', 'js', 'temp-tanks-admin.js' ), 'utf8' );
check( 'a red-box form posts missedFields() of its own attributes and fields', -1 !== src.indexOf( "$(document).on('submit', '.fh-cr-missed__form'" ) && -1 !== src.indexOf( 'post(missedFields(function (name) { return $form.attr(name); }' ) );
check( '"Take back" posts the answer\'s row', -1 !== src.indexOf( "post({ act: 'todo_missed', verb: 'off', row: String($button.attr('data-row') || '') }" ) );

console.log( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' );
process.exit( failures ? 1 : 0 );
