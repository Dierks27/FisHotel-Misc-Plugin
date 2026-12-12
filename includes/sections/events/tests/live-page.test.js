/**
 * A visitor's open contest page lives through the closing time and the
 * result, on the REAL markup the PHP prints (tests/fixtures/live-page.php,
 * read into dom-stub.js's fake page) with the real core/js/stage.js:
 *   - a page opened before the closing time sets one timer for it (no
 *     request before), then asks and polls as a closed page does
 *   - when the poll brings a new phase, the page is made true without a
 *     reload: the stage's words and class, this contest's band in the days
 *     strip (the same words the server prints), and with a result a link
 *     to reload for the record, which a fresh page has
 *   - "Watch the reveal again" is printed hidden (it does nothing without
 *     script) and shown by the script when there is a result
 *   - the owner's Copy buttons say "Copied" for a moment, then "Copy"
 *
 * Run from the plugin root:  node includes/sections/events/tests/live-page.test.js
 */
'use strict';

var path  = require( 'path' );
var child = require( 'child_process' );
var dom   = require( './dom-stub.js' );
var STAGE = path.join( __dirname, '..', 'core', 'js', 'stage.js' );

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

var made = child.spawnSync( 'php', [ path.join( __dirname, 'fixtures', 'live-page.php' ) ], { encoding: 'utf8', maxBuffer: 32 << 20 } );
if ( made.status !== 0 ) {
	console.log( 'FAIL the page could not be made: ' + made.stderr + made.stdout );
	process.exit( 1 );
}
var F = JSON.parse( made.stdout );

/** A fake page holding the PHP's markup, its poll answered with `answers` in turn. */
function page( html, answers, o ) {
	o = o || {};
	var p = dom.makeDom( { reduced: !! o.reduced } );
	p.html( html );
	p.calls   = [];
	p.answers = answers || [];
	p.window.fetch = function ( url, init ) {
		p.calls.push( { url: url, init: init, at: p.now() } );
		var next = p.answers.length > 1 ? p.answers.shift() : p.answers[ 0 ];
		return Promise.resolve( { ok: true, status: 200, json: function () { return Promise.resolve( JSON.parse( JSON.stringify( next ) ) ); } } );
	};
	if ( o.before ) {
		o.before( p );
	}
	p.load( STAGE );
	var d   = p.document;
	p.sec    = function () { return d.querySelector( 'section.fhe-stage' ); };
	p.status = function () { return d.querySelector( '.fhe-stage__status' ).textContent; };
	p.band   = function () { return d.querySelector( '.fhe-bands__band.is-here' ); };
	p.sub    = function () { return p.band().querySelector( '.fhe-bands__sub' ).textContent; };
	p.watch  = function () { return d.querySelector( '[data-fhe-act="watch"]' ); };
	p.landed = function () { return d.querySelectorAll( '[data-fhe-landed]' ).map( function ( e ) { return e.textContent; } ); };
	return p;
}

/** What a fresh page (the server's markup) says, read the same way. */
function fresh( html ) {
	var p = dom.makeDom( {} );
	p.html( html );
	var d = p.document;
	return {
		status: d.querySelector( '.fhe-stage__status' ).textContent,
		sub: d.querySelector( '.fhe-bands__band.is-here .fhe-bands__sub' ).textContent,
		band: d.querySelector( '.fhe-bands__band.is-here' ).getAttribute( 'class' ),
		record: !! d.querySelector( '.fhe-ev-record' ),
		watchHidden: d.querySelector( '[data-fhe-act="watch"]' ).hasAttribute( 'hidden' )
	};
}

async function main() {
	var closedPage  = fresh( F.closed_html );
	var decidedPage = fresh( F.decided_html );

	console.log( '1. A page opened before the closing time' );
	var o = page( F.open_html, [ F.closed_view, F.closed_view, F.decided_view ] );
	ok( 'the server tells the page how long until the closing time (30 s)', '30' === o.sec().getAttribute( 'data-fhe-closes-in' ), o.sec().getAttribute( 'data-fhe-closes-in' ) );
	await o.run( 31000 );
	ok( 'nothing is asked while it is open', o.calls.length === 0, String( o.calls.length ) );
	await o.run( 2000 );
	ok( 'just after the closing time it asks once (one timer)', o.calls.length === 1, String( o.calls.length ) );
	ok( 'the status words are the closed ones the server prints', o.status() === closedPage.status, o.status() + ' | ' + closedPage.status );
	ok( 'the band in the days strip says closed, as the server prints it', o.sub() === closedPage.sub && /\bis-closed\b/.test( o.band().getAttribute( 'class' ) ), o.sub() + ' | ' + o.band().getAttribute( 'class' ) );
	ok( 'the stage\'s class follows (fhe-stage--closed)', /\bfhe-stage--closed\b/.test( o.sec().getAttribute( 'class' ) ) && ! /fhe-stage--open/.test( o.sec().getAttribute( 'class' ) ), o.sec().getAttribute( 'class' ) );
	await o.run( 10500 );
	ok( 'then every 10 s, as a closed page', o.calls.length === 2, String( o.calls.length ) );
	await o.run( 10500 );
	ok( 'the result comes in: the reveal plays and lands on the winner', o.calls.length === 3 && ( await o.run( 20000 ), JSON.stringify( o.landed() ) === JSON.stringify( F.decided_view.result.winners ) ), JSON.stringify( o.landed() ) );

	console.log( '2. The page is made true when the result comes in' );
	ok( 'the status words: as a fresh page', o.status() === decidedPage.status, o.status() + ' | ' + decidedPage.status );
	ok( 'the band: "Winner: …" as a fresh page prints it', o.sub() === decidedPage.sub && /\bis-decided\b/.test( o.band().getAttribute( 'class' ) ) && ! /\bis-closed\b/.test( o.band().getAttribute( 'class' ) ), o.sub() + ' | ' + decidedPage.sub );
	var link = o.document.querySelector( '.fhe-stage__reload a' );
	ok( 'the record (made by the server) is offered with a reload link to this contest', !! link && link.getAttribute( 'href' ) === F.decided_view.contest.url && /Reload this page to see how the winner was picked/.test( link.textContent ), link ? link.getAttribute( 'href' ) + ' ' + link.textContent : 'none' );
	ok( '… placed right after the stage', !! link && o.sec().nextSibling === link.parentNode );
	ok( '… and a fresh page has the record itself', decidedPage.record );
	ok( 'Watch the reveal again is shown', ! o.watch().hasAttribute( 'hidden' ) );
	var n = o.calls.length;
	await o.run( 60000 );
	ok( 'no more requests once the result is in', o.calls.length === n );

	console.log( '3. A closed page that gets the result (the walk\'s case)' );
	var c = page( F.closed_html, [ F.decided_view ] );
	ok( 'no closing timer on a closed page', ! c.sec().hasAttribute( 'data-fhe-closes-in' ) );
	await c.run( 10500 );
	await c.run( 20000 );
	ok( 'landed, band and words made true, reload link once', JSON.stringify( c.landed() ) === JSON.stringify( F.decided_view.result.winners ) && c.sub() === decidedPage.sub && c.status() === decidedPage.status && c.document.querySelectorAll( '.fhe-stage__reload' ).length === 1 );
	var h = page( F.closed_html, [ F.closed_view ], { before: function ( p ) { p.document.visibilityState = 'hidden'; p.document.hidden = true; } } );
	await h.run( 60000 );
	ok( 'a hidden tab still asks nothing', h.calls.length === 0 );

	console.log( '4. Without script, and with it' );
	ok( 'the server prints Watch the reveal again hidden (it would do nothing without script)', decidedPage.watchHidden );
	var w = page( F.decided_html, [] );
	await w.run( 50 );
	ok( 'the script shows it when there is a result', ! w.watch().hasAttribute( 'hidden' ) );
	ok( 'a fresh decided page adds no reload link (its record is there)', 0 === w.document.querySelectorAll( '.fhe-stage__reload' ).length );
	var u = page( F.open_html, [] );
	await u.run( 50 );
	ok( 'no result: it stays hidden', u.watch().hasAttribute( 'hidden' ) );

	console.log( '5. The owner\'s Copy buttons say "Copied" for a moment' );
	var copied = [];
	var ow = page( F.owner_html, [], { before: function ( p ) { p.window.navigator.clipboard = { writeText: function ( t ) { copied.push( t ); return Promise.resolve(); } }; } } );
	await ow.run( 50 );
	var btn = ow.document.querySelectorAll( '[data-fhe-copy]' ).filter( function ( b ) { return /result/.test( b.getAttribute( 'data-fhe-copy' ) ); } )[ 0 ];
	ok( 'the result post has a Copy button', !! btn && 'Copy' === btn.textContent );
	btn.click();
	await ow.run( 100 );
	ok( 'pressed: the text is copied and the button says Copied', 1 === copied.length && /Winner/.test( copied[ 0 ] ) && 'Copied' === btn.textContent, btn.textContent + ' ' + JSON.stringify( copied ) );
	await ow.run( 2500 );
	ok( 'two seconds later it says Copy again', 'Copy' === btn.textContent, btn.textContent );

	console.log( '\n' + checks + ' checks, ' + failures + ' failed' );
	process.exit( failures ? 1 : 0 );
}

main().catch( function ( e ) {
	console.log( 'FAIL ' + ( e && e.stack ? e.stack : e ) );
	process.exit( 1 );
} );
