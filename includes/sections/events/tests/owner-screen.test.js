/**
 * The owner's Events screens, as the PHP really prints them
 * (tests/fixtures/owner-screen.php, read into dom-stub.js's fake page),
 * with the real core/js/event-admin.js:
 *   - Copy for the forum: the button copies its text and says "Copied"
 *     for two seconds, then "Copy" again (the walk read the button again
 *     after it no longer said "Copy" and saw the next one)
 *   - New event: the web address word follows the title until the owner
 *     types his own
 *
 * Run from the plugin root:  node includes/sections/events/tests/owner-screen.test.js
 */
'use strict';

var path  = require( 'path' );
var child = require( 'child_process' );
var dom   = require( './dom-stub.js' );
var JS    = path.join( __dirname, '..', 'core', 'js', 'event-admin.js' );

var checks   = 0;
var failures = 0;
function ok( label, cond, detail ) {
	checks++;
	if ( cond ) {
		console.log( '  ok   ' + label );
		return;
	}
	failures++;
	console.log( '  FAIL ' + label + ( detail ? ' — ' + detail : '' ) );
}

var made = child.spawnSync( 'php', [ path.join( __dirname, 'fixtures', 'owner-screen.php' ) ], { encoding: 'utf8', maxBuffer: 32 << 20 } );
if ( made.status !== 0 ) {
	console.log( 'FAIL the screens could not be made: ' + made.stderr + made.stdout );
	process.exit( 1 );
}
var F = JSON.parse( made.stdout );

function screen( html, before ) {
	var p = dom.makeDom( {} );
	p.html( html );
	p.window.document = p.document;
	if ( before ) {
		before( p );
	}
	p.eval( 'var document = window.document;' );
	p.load( JS );
	return p;
}

function type( p, el, text ) {
	el.value = text;
	el.dispatchEvent( new p.window.Event( 'input', { bubbles: true } ) );
}

async function main() {
	console.log( '1. Copy for the forum' );
	var copied = [];
	var s = screen( F.decided, function ( p ) {
		p.window.navigator.clipboard = { writeText: function ( t ) { copied.push( t ); return Promise.resolve(); } };
	} );
	await s.run( 10 );
	var btns = s.document.querySelectorAll( 'button[data-fhe-copy]' );
	ok( 'two Copy buttons (opening and result post), shown by the script', 2 === btns.length && btns.every( function ( b ) { return ! b.hidden && 'Copy' === b.textContent; } ), btns.map( function ( b ) { return b.textContent + ( b.hidden ? ' (hidden)' : '' ); } ).join( ', ' ) );
	var result = btns[ 1 ];
	result.click();
	await s.run( 50 );
	ok( 'the result post is copied, and its button says Copied', 1 === copied.length && /Winner/.test( copied[ 0 ] ) && 'Copied' === result.textContent, result.textContent + ' ' + JSON.stringify( copied ) );
	ok( '… the other button still says Copy (a page search for "Copy" now finds only it)', 'Copy' === btns[ 0 ].textContent );
	await s.run( 2100 );
	ok( 'two seconds later it says Copy again', 'Copy' === result.textContent, result.textContent );

	console.log( '2. New event: the web address word from the title' );
	var n     = screen( F.new );
	await n.run( 10 );
	var title = n.document.querySelector( 'input[name="title"]' );
	var word  = n.document.querySelector( 'input[name="short"]' );
	ok( 'the New event screen has both boxes, the word box empty', !! title && !! word && '' === word.value );
	type( n, title, 'Reef Club\'s Winter Swap!' );
	ok( 'typing the title fills the word', 'reef-clubs-winter-swap' === word.value, word.value );
	type( n, title, 'Café  Winter -- Fun' );
	ok( '… following it while the owner has not typed one (accents dropped, one dash)', 'cafe-winter-fun' === word.value, word.value );
	type( n, word, 'my-word' );
	type( n, title, 'Something else' );
	ok( 'a word the owner typed is kept', 'my-word' === word.value, word.value );
	type( n, word, '' );
	type( n, title, 'Back Again' );
	ok( 'emptied by the owner: it follows the title again', 'back-again' === word.value, word.value );
	var e = screen( F.decided );
	ok( 'the event\'s own Save form is left alone (only New event follows the title)', 0 === e.document.querySelectorAll( 'input[data-fhe-from-title]' ).length );

	console.log( '3. A contest\'s word still "contest-N": it follows a newly typed title' );
	function contestForm( p ) {
		var w = p.document.querySelectorAll( 'input[name="short"]' ).filter( function ( b ) { return b.closest && b.closest( 'form.fhe-form-contest' ); } )[ 0 ];
		return { word: w, title: w ? w.closest( 'form' ).querySelector( 'input[name="title"]' ) : null };
	}
	var sp = screen( F.split );
	await sp.run( 10 );
	var cf = contestForm( sp );
	ok( 'the contest form shows "contest-2" and the title "Contest 2"', !! cf.word && 'contest-2' === cf.word.value && !! cf.title && 'Contest 2' === cf.title.value );
	type( sp, cf.title, 'Reef Photo Week' );
	ok( 'typing the title fills the word', 'reef-photo-week' === cf.word.value, cf.word.value );
	type( sp, cf.word, 'my-photos' );
	type( sp, cf.title, 'Other' );
	ok( 'a word the owner typed is kept', 'my-photos' === cf.word.value, cf.word.value );
	var ty = screen( F.typed );
	await ty.run( 10 );
	var tf = contestForm( ty );
	type( ty, tf.title, 'Something new' );
	ok( 'a contest whose word was typed before: the word stays', 'reef-pics' === tf.word.value, tf.word.value );

	console.log( '\n' + checks + ' checks, ' + failures + ' failed' );
	process.exit( failures ? 1 : 0 );
}

main().catch( function ( e ) {
	console.log( 'FAIL ' + ( e && e.stack ? e.stack : e ) );
	process.exit( 1 );
} );
