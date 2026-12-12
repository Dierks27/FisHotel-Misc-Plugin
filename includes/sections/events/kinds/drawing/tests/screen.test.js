/**
 * kinds/drawing/js/admin.js on the owner's REAL contest screen: the markup
 * is printed by core with the test stubs (tests/screen.php), read into the
 * dom-stub page (tests/html.js), and the real draw.js, draw-check.js and
 * admin.js run on it.
 *
 *   1. The seed choice follows what is typed in the boxes core names
 *      k[pieces] / k[typed_seed] (radios k[seed_from]): typing seed pieces
 *      ticks "Seed pieces from members", a typed seed ticks "One seed I
 *      type", emptying the box ticks the site's seed again.
 *   2. "Bob, 2" (the old wheel's way): the read-back says it is saved as
 *      "Bob x2", and the browser's reading sent with Save is of the list as
 *      it will be saved (the server compares the two).
 *   3. Most tickets per person (k[max_tickets] on the same page): a person
 *      over it is named in the read-back before Save.
 *
 * Run from the plugin root:  node includes/sections/events/kinds/drawing/tests/screen.test.js
 */
'use strict';

var path    = require( 'path' );
var DIR     = path.join( __dirname, '..' );
var EVENTS  = path.join( DIR, '..', '..' );
var LD      = path.join( EVENTS, '..', 'lottery-draw' );
var makeDom = require( path.join( EVENTS, 'tests', 'dom-stub.js' ) ).makeDom;
var html    = require( path.join( __dirname, 'html.js' ) );

var fails = 0;
var runs  = 0;
function ok( label, cond, detail ) {
	runs++;
	if ( cond ) {
		console.log( '  ok   ' + label );
		return;
	}
	fails++;
	console.log( '  FAIL ' + label + ( detail ? '\n       ' + detail : '' ) );
}

function page( scenario ) {
	var dom = makeDom( {} );
	html.build( dom.document, dom.document.body, html.screen( scenario ) );
	dom.load( path.join( LD, 'js', 'draw.js' ) );
	dom.load( path.join( LD, 'js', 'draw-check.js' ) );
	dom.load( path.join( DIR, 'js', 'admin.js' ) );
	return dom;
}
function named( dom, name ) {
	return dom.document.querySelectorAll( 'input, textarea' ).filter( function ( el ) {
		return name === el.getAttribute( 'name' );
	} );
}
function ticked( dom ) {
	var r = named( dom, 'k[seed_from]' ).filter( function ( el ) { return el.checked; } );
	return r.length ? r[ 0 ].getAttribute( 'value' ) : '(none)';
}
function type( dom, el, text ) {
	el.value = text;
	el.dispatchEvent( new dom.window.Event( 'input', { bubbles: true } ) );
}
function actForm( dom, todo ) {
	return dom.document.querySelectorAll( 'form' ).filter( function ( f ) {
		var d = f.querySelectorAll( 'input' ).filter( function ( i ) { return 'do' === i.getAttribute( 'name' ); } )[ 0 ];
		return d && todo === d.value;
	} )[ 0 ];
}

( async function () {
	console.log( '1. The seed choice on the real screen' );
	var dom    = page( 'seed-site' );
	var pieces = named( dom, 'k[pieces]' )[ 0 ];
	var typed  = named( dom, 'k[typed_seed]' )[ 0 ];
	ok( 'the screen prints the boxes as k[pieces], k[typed_seed] and three k[seed_from] radios', pieces && typed && 3 === named( dom, 'k[seed_from]' ).length );
	ok( 'it starts on "the site makes it"', 'site' === ticked( dom ), ticked( dom ) );
	type( dom, pieces, 'GobyGal | K7Q2\nReefRat | 88' );
	ok( 'typing seed pieces ticks "Seed pieces from members"', 'pieces' === ticked( dom ), ticked( dom ) );
	type( dom, pieces, '' );
	ok( 'emptying the box ticks the site\'s seed again', 'site' === ticked( dom ), ticked( dom ) );
	type( dom, typed, 'Lottery 12 18 22 41 63' );
	ok( 'typing one seed ticks "One seed I type"', 'typed' === ticked( dom ), ticked( dom ) );
	type( dom, pieces, '| K7Q2' );
	ok( 'then seed pieces too: the box typed in last decides', 'pieces' === ticked( dom ), ticked( dom ) );
	type( dom, pieces, '' );
	ok( 'emptying the pieces while a seed is still typed ticks "One seed I type"', 'typed' === ticked( dom ), ticked( dom ) );
	type( dom, typed, '' );
	ok( '… and emptying that too ticks the site\'s seed', 'site' === ticked( dom ), ticked( dom ) );

	console.log( '2. "Bob, 2" on the real screen' );
	var save = actForm( dom, 'save_entries' );
	var area = save && save.querySelectorAll( 'textarea' ).filter( function ( t ) { return 'entries' === t.getAttribute( 'name' ); } )[ 0 ];
	var bt   = save && save.querySelectorAll( 'input' ).filter( function ( t ) { return 'browser_tickets' === t.getAttribute( 'name' ); } )[ 0 ];
	ok( 'the Save form, its list box (prefilled with the saved list) and the hidden reading', area && bt && 'Ann\nBob x2\nCy' === area.value, area && JSON.stringify( area.value ) );
	type( dom, area, 'Ann\nTangTamer, 2\nCy' );
	await dom.run( 1000 );
	ok( 'the read-back says the line is saved as "TangTamer x2"', dom.textNodesWith( save, 'saved as "TangTamer x2"' ) > 0 );
	ok( 'the browser\'s reading is of the list as saved: TangTamer twice', JSON.stringify( [ 'Ann', 'TangTamer', 'TangTamer', 'Cy' ] ) === bt.value, bt.value );
	ok( 'the read-back counts 3 people, 4 tickets', dom.textNodesWith( save, 'Read as 3 people, 4 tickets.' ) > 0 );

	console.log( '3. Most tickets per person on the real screen' );
	var dm   = page( 'max-two' );
	var sv   = actForm( dm, 'save_entries' );
	var ar   = sv.querySelectorAll( 'textarea' ).filter( function ( t ) { return 'entries' === t.getAttribute( 'name' ); } )[ 0 ];
	type( dm, ar, 'Ann\nClownCarl x3\nCy' );
	await dm.run( 1000 );
	ok( 'ClownCarl x3 over "Most tickets per person 2" is named in the read-back', dm.textNodesWith( sv, 'ClownCarl has 3 tickets; most tickets per person is 2' ) > 0 );

	console.log( '\n' + ( fails ? fails + ' of ' + runs + ' checks FAILED' : 'All ' + runs + ' checks passed' ) );
	process.exit( fails ? 1 : 0 );
}() ).catch( function ( e ) {
	console.log( '  FAIL ' + ( e && e.stack ) );
	process.exit( 1 );
} );
