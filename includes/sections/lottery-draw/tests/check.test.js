/**
 * Tests for the public draw checker (js/draw-check.js).
 *
 * Run from the plugin root:  node includes/sections/lottery-draw/tests/check.test.js
 *
 * The checker must never be a second draw: these tests hold it to the
 * admin draw (draw.js drawFish) for the same seed, draw name, winners and
 * entries, and pin one result so any change to either file shows up.
 */
'use strict';

var draw  = require( '../js/draw.js' );
var check = require( '../js/draw-check.js' );

var failures = 0;
var checks   = 0;

function ok( label, condition, detail ) {
	checks++;
	if ( condition ) {
		console.log( '  ok   ' + label );
		return;
	}
	failures++;
	console.log( '  FAIL ' + label + ( detail ? '\n       ' + detail : '' ) );
}

function eq( a, b ) {
	return JSON.stringify( a ) === JSON.stringify( b );
}

// Fifteen made-up handles: no real forum entries are used in tests.
var NAMES = [
	'reefer_one', 'TangGang', 'coral.cat', 'BlueHippo', 'wrasse4life',
	'Anthias_Annie', 'gobyguy', 'NemoNinja', 'saltydog', 'clownloach',
	'Pistol_Pete', 'kelpie', 'LionLady', 'FrogfishFan', 'mandarin_mo'
].join( '\n' );

var BASE = { seed: 'FH-2026-12-11-TEST7', drawName: 'Holiday photo test', winners: 1, entries: NAMES, onePerPerson: false };

function withInput( over ) {
	var out = {};
	Object.keys( BASE ).forEach( function ( k ) { out[ k ] = BASE[ k ]; } );
	Object.keys( over || {} ).forEach( function ( k ) { out[ k ] = over[ k ]; } );
	return out;
}

// --- Same in, same out ----------------------------------------------------

var first = check.run( BASE );
var same  = true;
for ( var i = 0; i < 200; i++ ) {
	if ( ! eq( check.run( BASE ), first ) ) {
		same = false;
	}
}
ok( 'same seed, name and entries give the same result 200 times', same );
ok( '15 people, 15 entries, 1 winner, 14 on the waitlist',
	15 === first.people && 15 === first.tickets && 1 === first.winners.length && 14 === first.waitlist.length );

// Pinned result. If this changes, every posted draw changes with it.
var PINNED = 'coral.cat,TangGang,kelpie,mandarin_mo,saltydog,BlueHippo,clownloach,gobyguy,wrasse4life,LionLady,reefer_one,Pistol_Pete,NemoNinja,FrogfishFan,Anthias_Annie';
ok( 'the pinned order for the test seed has not moved', check.run( BASE ).order.join( ',' ) === PINNED, check.run( BASE ).order.join( ',' ) );

// --- One character changes it ---------------------------------------------

var seeds = [ 'FH-2026-12-11-TEST8', 'fH-2026-12-11-TEST7', 'FH-2026-12-11-TEST7 ', 'FH-2026-12-11-TEST' ];
seeds.forEach( function ( s ) {
	var other = check.run( withInput( { seed: s } ) );
	ok( 'seed "' + s + '" gives a different order', other.order.join( ',' ) !== PINNED );
} );
ok( 'a different draw name gives a different order',
	check.run( withInput( { drawName: 'Holiday photo test 2' } ) ).order.join( ',' ) !== PINNED );
ok( 'the draw name ignores capitals and outer spaces (as the admin draw does)',
	check.run( withInput( { drawName: '  HOLIDAY Photo Test ' } ) ).order.join( ',' ) === PINNED );
ok( 'reordering the entries changes the order',
	check.run( withInput( { entries: NAMES.split( '\n' ).reverse().join( '\n' ) } ) ).order.join( ',' ) !== PINNED );

// --- Same as the admin draw -----------------------------------------------

var matches = true;
for ( var w = 1; w <= 16; w++ ) {
	var mine  = check.run( withInput( { winners: w } ) );
	var admin = draw.drawFish( BASE.seed, {
		name: BASE.drawName,
		stock: w,
		groupSize: 1,
		entrants: NAMES.split( '\n' ).map( function ( n ) { return { name: n, want: 1 }; } )
	} );
	if ( ! eq( mine.winners, admin.winners ) || ! eq( mine.waitlist, admin.waitlist ) ) {
		matches = false;
	}
}
ok( 'for 1 to 16 winners, identical to the admin draw for one fish', matches );

var doubleText  = 'alpha\nbeta (2)\ngamma\nALPHA';
var doubleMine  = check.run( withInput( { entries: doubleText, winners: 2 } ) );
var doubleAdmin = draw.drawFish( BASE.seed, {
	name: BASE.drawName, stock: 2, groupSize: 1,
	entrants: [ { name: 'alpha', want: 2 }, { name: 'beta', want: 2 }, { name: 'gamma', want: 1 } ]
} );
ok( 'doubles ("(2)" and a repeated name) match the admin draw',
	eq( doubleMine.winners, doubleAdmin.winners ) && eq( doubleMine.waitlist, doubleAdmin.waitlist ) && 5 === doubleMine.tickets );

// --- Reading the pasted list ----------------------------------------------

ok( 'blank lines, numbers, bullets and @ are dropped',
	eq( check.parseEntries( '\n1. alpha\n - beta\n* gamma\n• delta\n@epsilon\n2) zeta\n\n' ).map( function ( e ) { return e.name; } ),
		[ 'alpha', 'beta', 'gamma', 'delta', 'epsilon', 'zeta' ] ) );
ok( '"Name (3)" is three entries', eq( check.parseEntries( 'Reef Guy (3)' ), [ { name: 'Reef Guy', want: 3 } ] ) );
ok( 'a repeated name merges at its first place, any capitals',
	eq( check.parseEntries( 'Bob\nann\nbob\nBOB' ), [ { name: 'Bob', want: 3 }, { name: 'ann', want: 1 } ] ) );
ok( 'a handle that is only digits stays a handle', eq( check.parseEntries( '1234' ), [ { name: '1234', want: 1 } ] ) );
ok( 'Windows line ends read the same', eq( check.parseEntries( 'a\r\nb\r\n' ), check.parseEntries( 'a\nb\n' ) ) );
ok( 'posting the list back in gives the same draw',
	eq( check.run( withInput( { entries: check.entriesText( doubleMine.entrants ), winners: 2 } ) ).winners, doubleMine.winners ) );
ok( 'winners below 1 or not a number become 1', 1 === check.cleanWinners( 0 ) && 1 === check.cleanWinners( 'x' ) && 3 === check.cleanWinners( '3.9' ) );
ok( 'a handle of "__proto__" is an ordinary name',
	eq( check.parseEntries( '__proto__\nconstructor' ).map( function ( e ) { return e.name; } ), [ '__proto__', 'constructor' ] ) );

// --- One win per person ----------------------------------------------------

var heavy = 'alpha (5)\nbeta\ngamma\ndelta';
var once  = check.run( withInput( { entries: heavy, winners: 3, onePerPerson: true } ) );
var names = once.winners.concat( once.waitlist ).map( function ( n ) { return n.toLowerCase(); } );
ok( 'one win per person: nobody twice among winners or waitlist', names.length === new Set( names ).size && 4 === names.length );
ok( 'one win per person: winners come from the same shuffle, first appearances in order',
	eq( once.winners, once.order.filter( function ( n, idx, arr ) {
		return arr.findIndex( function ( m ) { return m.toLowerCase() === n.toLowerCase(); } ) === idx;
	} ).slice( 0, 3 ) ) );

// --- Fairness, roughly ------------------------------------------------------

var wins = { a: 0, b: 0, c: 0 };
for ( var k = 0; k < 30000; k++ ) {
	var r = check.run( { seed: 'fair-' + k, drawName: '', winners: 1, entries: 'a\nb\nc' } );
	wins[ r.winners[ 0 ] ]++;
}
var spread = Math.max( wins.a, wins.b, wins.c ) - Math.min( wins.a, wins.b, wins.c );
ok( 'over 30,000 seeds each of three names wins about a third (' + wins.a + ' / ' + wins.b + ' / ' + wins.c + ')', spread < 600 );

var twice = { a: 0, b: 0 };
for ( var m = 0; m < 30000; m++ ) {
	twice[ check.run( { seed: 'two-' + m, drawName: '', winners: 1, entries: 'a (2)\nb' } ).winners[ 0 ] ]++;
}
ok( 'two entries win about twice as often as one (' + twice.a + ' / ' + twice.b + ')', Math.abs( twice.a / 30000 - 2 / 3 ) < 0.015 );

// --- Check link and forum text ----------------------------------------------

var link = check.checkLink( 'https://example.com/draw-check/', withInput( { onePerPerson: true, winners: 2 } ), first.entrants );
var u    = new URL( link );
ok( 'the check link carries everything needed to re-run it',
	u.searchParams.get( 'seed' ) === BASE.seed && u.searchParams.get( 'draw' ) === BASE.drawName &&
	'2' === u.searchParams.get( 'n' ) && '1' === u.searchParams.get( 'once' ) && u.searchParams.get( 'e' ) === NAMES );
var fromLink = check.run( {
	seed: u.searchParams.get( 'seed' ), drawName: u.searchParams.get( 'draw' ), winners: u.searchParams.get( 'n' ),
	onePerPerson: '1' === u.searchParams.get( 'once' ), entries: u.searchParams.get( 'e' )
} );
ok( 'opening the check link gives the same winners', eq( fromLink, check.run( withInput( { onePerPerson: true, winners: 2 } ) ) ) );

var post = check.forumText( BASE, first, link );
ok( 'forum text names the seed, every entry, the winner and the link',
	-1 !== post.indexOf( 'Seed: ' + BASE.seed ) && -1 !== post.indexOf( 'Winner:\n1. ' + first.winners[ 0 ] ) &&
	NAMES.split( '\n' ).every( function ( n ) { return -1 !== post.indexOf( n ); } ) && -1 !== post.indexOf( link ) );

var fakeCrypto = { getRandomValues: function ( a ) { for ( var x = 0; x < a.length; x++ ) { a[ x ] = x * 7; } return a; } };
ok( 'a new seed looks like FH-2026-12-11-XXXXX', /^FH-2026-12-11-[A-HJ-NP-Z2-9]{5}$/.test( check.newSeed( fakeCrypto, new Date( 2026, 11, 11 ) ) ) );

console.log( '' );
if ( failures ) {
	console.log( failures + ' of ' + checks + ' checks FAILED' );
	process.exit( 1 );
}
console.log( 'All ' + checks + ' checks passed' );
