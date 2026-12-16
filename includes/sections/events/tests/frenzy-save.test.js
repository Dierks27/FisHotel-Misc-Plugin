/**
 * The Feeding Frenzy page (games/frenzy.html, the real file) and the
 * rounds limit (0.46.36.1): the page is read into dom-stub.js's fake page
 * with a fake fetch, a round is played to its end, and the end card is
 * read.
 *   - a refused start keeps the server's words: "This round was not
 *     saved: " + the words; "Check your connection" stays for a request
 *     that failed or an answer with no message
 *   - after a saved round whose start said "left" 5 or fewer, one line
 *     under the rank: "3 rounds left this hour." / "1 round left this
 *     hour." / at 0 "That was the last round this hour. Scores save again
 *     in N minutes." (the start's "wait" less the minutes since, at least 1)
 *   - an answer without "left" (the 0.46.36 server): no line, no error
 *   - the server's words go in as text, never through innerHTML
 *
 * Run from the plugin root:  node includes/sections/events/tests/frenzy-save.test.js
 */
'use strict';

var fs   = require( 'fs' );
var path = require( 'path' );
var dom  = require( './dom-stub.js' );

var PAGE = fs.readFileSync( path.join( __dirname, '..', 'games', 'frenzy.html' ), 'utf8' );
var JS   = /<script>([\s\S]*?)<\/script>/.exec( PAGE )[ 1 ];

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

var SLOW = '60 rounds have been played from your internet connection this hour. Scores save again in 23 minutes.';
var NET  = 'This round could not be saved. Check your connection and play again.';

/**
 * A page whose server answers /start with `start` (an object: the JSON of a
 * good answer; { status, body } for a refusal; 'network' for a failed
 * request) and /submit with `submit` (likewise).
 */
function page( start, submit, opts ) {
	opts = opts || {};
	var d     = dom.makeDom();
	var calls = [];
	var now   = 1800000000000;
	d.html( PAGE );
	function answer( a ) {
		if ( 'network' === a ) {
			return Promise.reject( new TypeError( 'Failed to fetch' ) );
		}
		var status = a && a.status ? a.status : 200;
		var body   = a && a.status ? a.body : a;
		return Promise.resolve( {
			ok: status >= 200 && status < 300,
			status: status,
			json: function () {
				return undefined === body ? Promise.reject( new SyntaxError( 'not JSON' ) ) : Promise.resolve( body );
			}
		} );
	}
	d.window.fetch = function ( url, init ) {
		calls.push( url );
		if ( /\/board$/.test( url ) ) {
			return answer( { open: true, players: 1, top: [ { name: 'GobyGal', score: 900 } ] } );
		}
		if ( /\/start$/.test( url ) ) {
			return answer( typeof start === 'function' ? start() : start );
		}
		if ( opts.later ) {
			now += opts.later; // The minutes the round and its card took.
		}
		return answer( typeof submit === 'function' ? submit() : submit );
	};
	d.window.ResizeObserver = function () { return { observe: function () {}, disconnect: function () {} }; };
	var store = {};
	d.window.localStorage = { getItem: function ( k ) { return k in store ? store[ k ] : null; }, setItem: function ( k, v ) { store[ k ] = String( v ); } };
	d.eval( 'Date.now = function () { return ' + 'globalThis.__now(); };' );
	d.window.__now = function () { return now; };
	d.eval( JS );
	return {
		d: d,
		calls: calls,
		round: async function () {
			var f = d.document.getElementById( 'sf' );
			if ( d.document.getElementById( 'start' ).hidden ) {
				d.document.getElementById( 'again' ).onclick(); // The page sets onclick; the stub's click() calls listeners only.
			} else {
				d.document.getElementById( 'name' ).value = 'TangFan';
				f.dispatchEvent( new d.window.Event( 'submit', { cancelable: true } ) );
			}
			await d.run( 25000 ); // 3 s count down, 20 s round, the end card.
		},
		rank: function () { return d.document.getElementById( 'rank' ).textContent; },
		line: function () {
			var el = d.document.getElementById( 'roundsLeft' );
			return el && ! el.hidden ? el.textContent : '';
		}
	};
}

var SUB = { saved: true, best: 0, rank: 2, board: { open: true, players: 2, top: [ { name: 'GobyGal', score: 900 }, { name: 'TangFan', score: 0 } ] } };

async function main() {
	console.log( '1. A saved round and the rounds left' );
	var p = page( { token: 'Tok3', left: 3, wait: 23 }, SUB );
	await p.round();
	ok( 'the round ended and was posted', 1 === p.calls.filter( function ( u ) { return /\/submit$/.test( u ); } ).length && ! p.d.document.getElementById( 'end' ).hidden );
	ok( 'the rank as before', '#2 on the leaderboard' === p.rank(), p.rank() );
	ok( 'left 3: "3 rounds left this hour."', '3 rounds left this hour.' === p.line(), p.line() );
	var el = p.d.document.getElementById( 'roundsLeft' );
	ok( '… the line sits right under the rank', !! el && el.parentNode === p.d.document.getElementById( 'rank' ).parentNode && el.parentNode.childNodes.filter( function ( c ) { return c.nodeType === 1; } ).indexOf( el ) === el.parentNode.childNodes.filter( function ( c ) { return c.nodeType === 1; } ).indexOf( p.d.document.getElementById( 'rank' ) ) + 1 );

	p = page( { token: 'Tok1', left: 1, wait: 23 }, SUB );
	await p.round();
	ok( 'left 1: "1 round left this hour."', '1 round left this hour.' === p.line(), p.line() );

	p = page( { token: 'Tok5', left: 5, wait: 23 }, SUB );
	await p.round();
	ok( 'left 5: "5 rounds left this hour."', '5 rounds left this hour.' === p.line(), p.line() );

	p = page( { token: 'Tok6', left: 6, wait: 23 }, SUB );
	await p.round();
	ok( 'left 6: no line', '' === p.line() && '#2 on the leaderboard' === p.rank(), p.line() );

	p = page( { token: 'Tok0', left: 0, wait: 23 }, SUB, { later: 5 * 60000 + 20000 } );
	await p.round();
	ok( 'left 0: the last round, the minutes less the 5 that passed', 'That was the last round this hour. Scores save again in 18 minutes.' === p.line(), p.line() );

	p = page( { token: 'Tok0', left: 0, wait: 3 }, SUB, { later: 9 * 60000 } );
	await p.round();
	ok( 'left 0, more minutes passed than were left: "in 1 minute"', 'That was the last round this hour. Scores save again in 1 minute.' === p.line(), p.line() );

	p = page( { token: 'Tok0', left: 0, wait: 1 }, SUB );
	await p.round();
	ok( 'left 0, wait 1: "in 1 minute"', 'That was the last round this hour. Scores save again in 1 minute.' === p.line(), p.line() );

	console.log( '2. The 0.46.36 server (no "left")' );
	p = page( { token: 'TokOld' }, SUB );
	await p.round();
	ok( 'no line, the rank as before', '' === p.line() && '#2 on the leaderboard' === p.rank(), p.line() + ' | ' + p.rank() );

	console.log( '3. A refused start' );
	p = page( { status: 429, body: { code: 'fhe_slow', message: SLOW, data: { status: 429 } } }, SUB );
	await p.round();
	ok( 'the server\'s words on the end card', 'This round was not saved: ' + SLOW === p.rank(), p.rank() );
	ok( '… nothing posted, no extra line', 0 === p.calls.filter( function ( u ) { return /\/submit$/.test( u ); } ).length && '' === p.line() );

	p = page( { status: 429, body: { code: 'fhe_slow', message: '<b>Slow</b> down & <img src=x onerror=alert(1)>' } }, SUB );
	await p.round();
	ok( 'the words go in as text', 'This round was not saved: <b>Slow</b> down & <img src=x onerror=alert(1)>' === p.rank() && 0 === p.d.innerHTMLWrites.filter( function ( w ) { return /Slow|onerror/.test( w ); } ).length, p.rank() );

	p = page( 'network', SUB );
	await p.round();
	ok( 'the request failed: "Check your connection"', NET === p.rank(), p.rank() );

	p = page( { status: 502, body: undefined }, SUB );
	await p.round();
	ok( 'an answer with no message: "Check your connection"', NET === p.rank(), p.rank() );

	p = page( { status: 500, body: { code: 'oops' } }, SUB );
	await p.round();
	ok( 'an answer with a code and no message: "Check your connection"', NET === p.rank(), p.rank() );

	console.log( '4. A refused save and the next round' );
	p = page( { token: 'Tok2', left: 2, wait: 23 }, { status: 403, body: { code: 'fhe_closed', message: 'Scores are closed for this event.' } } );
	await p.round();
	ok( 'a refused save: as before, no line', 'Could not save this round: Scores are closed for this event.' === p.rank() && '' === p.line(), p.rank() );

	var n = 0;
	p = page( function () { n++; return 1 === n ? { token: 'TokA', left: 4, wait: 23 } : { token: 'TokB', left: 30, wait: 20 }; }, SUB );
	await p.round();
	ok( 'round one: "4 rounds left this hour."', '4 rounds left this hour.' === p.line(), p.line() );
	await p.round();
	ok( 'round two (left 30): the line is gone', 2 === n && '' === p.line() && '#2 on the leaderboard' === p.rank(), n + ' ' + p.line() );

	console.log( '\n' + checks + ' checks, ' + failures + ' failed' );
	process.exit( failures ? 1 : 0 );
}

main().catch( function ( e ) {
	console.log( 'FAIL ' + ( e && e.stack ? e.stack : e ) );
	process.exit( 1 );
} );
