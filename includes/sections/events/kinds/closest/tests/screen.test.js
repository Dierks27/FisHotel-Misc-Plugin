/**
 * kinds/closest/js/admin.js on the owner's REAL contest screen (printed by
 * core with the test stubs: tests/screen.php open-saved; read into the
 * dom-stub page by tests/html.js): under the guesses box, a table says how
 * each saved line was read — the name as it will be shown, the guess in
 * mg, counted or why not, and a word like "about" left out of the name —
 * before the true weight is entered. Written as text, never as HTML.
 *
 * Run from the plugin root:  node includes/sections/events/kinds/closest/tests/screen.test.js
 */
'use strict';

var path    = require( 'path' );
var DIR     = path.join( __dirname, '..' );
var EVENTS  = path.join( DIR, '..', '..' );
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

( async function () {
	var dom = makeDom( {} );
	html.build( dom.document, dom.document.body, html.screen( 'open-saved' ) );
	dom.load( path.join( DIR, 'js', 'admin.js' ) );
	var table = dom.document.querySelector( '.fhe-closest-readback__table' );
	ok( 'a read-back table under the guesses box', !! table );
	var rows = table ? table.querySelectorAll( 'tr' ).slice( 1 ).map( function ( tr ) {
		return tr.querySelectorAll( 'td' ).map( function ( td ) { return td.textContent; } );
	} ) : [];
	ok( 'one row per pasted line (11)', 11 === rows.length, JSON.stringify( rows ) );
	ok( 'line 5 "ClownCarl about 1.3g": the name ClownCarl, 1,300 mg, counted, "about" left out of the name', rows[ 4 ] && 'ClownCarl' === rows[ 4 ][ 1 ] && '1,300 mg' === rows[ 4 ][ 2 ] && /^Yes \("about" before the number is not part of the name\)$/.test( rows[ 4 ][ 3 ] ), JSON.stringify( rows[ 4 ] ) );
	ok( 'line 6 "DamselDee ~1400mg": DamselDee, 1,400 mg', rows[ 5 ] && 'DamselDee' === rows[ 5 ][ 1 ] && '1,400 mg' === rows[ 5 ][ 2 ] && /"~"/.test( rows[ 5 ][ 3 ] ), JSON.stringify( rows[ 5 ] ) );
	ok( 'line 8, the second guess of ReefDad42: not counted, and why', rows[ 7 ] && 'ReefDad42' === rows[ 7 ][ 1 ] && 'No: not counted (second guess; line 1 counts)' === rows[ 7 ][ 3 ], JSON.stringify( rows[ 7 ] ) );
	ok( 'line 9 "Pat 1e3": not read, and why', rows[ 8 ] && '—' === rows[ 8 ][ 2 ] && /^No: a letter touches the guess/.test( rows[ 8 ][ 3 ] ), JSON.stringify( rows[ 8 ] ) );
	ok( 'no name or guess reached the page as HTML', 0 === dom.innerHTMLWrites.length );
	var area = dom.document.querySelectorAll( 'textarea' ).filter( function ( t ) { return 'entries' === t.getAttribute( 'name' ); } )[ 0 ];
	area.value += '\nNewGuy 999';
	area.dispatchEvent( new dom.window.Event( 'input', { bubbles: true } ) );
	ok( 'the box changed: the table says it shows the saved lines until Save', dom.textNodesWith( dom.document.body, 'this table shows the saved lines until you press Save the guesses' ) > 0 );

	console.log( '\n' + ( fails ? fails + ' of ' + runs + ' checks FAILED' : 'All ' + runs + ' checks passed' ) );
	process.exit( fails ? 1 : 0 );
}() ).catch( function ( e ) {
	console.log( '  FAIL ' + ( e && e.stack ) );
	process.exit( 1 );
} );
