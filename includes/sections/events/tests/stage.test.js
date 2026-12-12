/**
 * The page behaviour of core/js/stage.js (Track P), in the fake page of
 * dom-stub.js: the stage reads data-fhe-view; a result is shown still by
 * default and played on "Watch the reveal", on #watch, or when the poll
 * turns it up; reduced motion only ever shows it still; the poll runs
 * every 10 s while the contest is closed / the drawing started and the
 * tab is visible, and stops once a result is in; a style that does not
 * register within 3 s falls back to plain; Skip lands at once; core sends
 * the start / done / clear moments; 3,000 names never make more than 200
 * name elements; names are text; Copy copies the forum text.
 *
 * Run from the plugin root:  node includes/sections/events/tests/stage.test.js
 */
'use strict';

var path  = require( 'path' );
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

function view( phase, n, winners, opts ) {
	opts = opts || {};
	var ranked = [];
	for ( var i = 1; i <= n; i++ ) {
		ranked.push( { name: opts.first && i === 1 ? opts.first : 'Entrant' + i, note: '' } );
	}
	return {
		v: 1,
		contest: { id: 'c2', n: 2, title: 'Weigh-in', prize: 'A test prize', url: 'https://shop.test/giveaways/winter-fun/weigh-in/', closes: '01-05-31 9:00 PM CST', announce: 'Monday, January 6', how_to_enter: '', kind_label: 'Test' },
		event: { title: 'Winter Fun', url: 'https://shop.test/giveaways/winter-fun/', theme: 'fishotel' },
		phase: phase,
		style: opts.style || 'plain',
		shows: 'names',
		facts: [],
		result: 'decided' === phase ? {
			decided: '01-06-31 9:02 AM CST',
			winners: winners || [ ranked[ 0 ].name ],
			lines: [ { n: 1, name: ranked[ 0 ].name, at: '01-06-31 9:02 AM CST', reason: '' } ],
			ranked: ranked,
			counts: { people: n, entries: n },
			label: 'Picked by the test.',
			proof: { method: 'fixture' }
		} : null
	};
}

/** A page with the stage markup the PHP prints, stage.js loaded. */
function page( v, o ) {
	o = o || {};
	var p   = dom.makeDom( { reduced: !! o.reduced, hash: o.hash || '', visibility: o.visibility } );
	var d   = p.document;
	var sec = d.createElement( 'section' );
	sec.setAttribute( 'class', 'fhe-stage' );
	sec.setAttribute( 'id', 'watch' );
	sec.setAttribute( 'data-fhe-view', JSON.stringify( v ) );
	sec.setAttribute( 'data-fhe-poll', 'https://shop.test/wp-json/fishotel-events/v1/contest/c2/view' );
	if ( o.nonce ) {
		sec.setAttribute( 'data-fhe-nonce', o.nonce );
	}
	var card = d.createElement( 'div' );
	card.setAttribute( 'class', 'fhe-stage__card' );
	card.setAttribute( 'data-ht-keepout', '' );
	var show = d.createElement( 'div' );
	show.setAttribute( 'class', 'fhe-stage__show fhe-style-plain' );
	show.textContent = 'Server text';
	card.appendChild( show );
	sec.appendChild( card );
	var status = d.createElement( 'p' );
	status.setAttribute( 'class', 'fhe-stage__status' );
	sec.appendChild( status );
	var bar = d.createElement( 'div' );
	bar.setAttribute( 'class', 'fhe-stage__bar' );
	bar.setAttribute( 'data-ht-keepout', '' );
	[ 'watch', 'skip' ].forEach( function ( a ) {
		var b = d.createElement( 'button' );
		b.setAttribute( 'type', 'button' );
		b.setAttribute( 'data-fhe-act', a );
		if ( a === 'skip' || ! v.result ) {
			b.setAttribute( 'hidden', '' );
		}
		bar.appendChild( b );
	} );
	sec.appendChild( bar );
	d.body.appendChild( sec );
	p.calls   = [];
	p.answers = [];
	p.window.fetch = function ( url, init ) {
		p.calls.push( { url: url, init: init } );
		var next = p.answers.length > 1 ? p.answers.shift() : p.answers[ 0 ];
		return Promise.resolve( { ok: true, status: 200, json: function () { return Promise.resolve( JSON.parse( JSON.stringify( next ) ) ); } } );
	};
	if ( o.before ) {
		o.before( p );
	}
	p.load( STAGE );
	p.sec    = sec;
	p.show   = show;
	p.status = status;
	p.btn    = function ( a ) { return bar.querySelector( '[data-fhe-act="' + a + '"]' ); };
	p.landed = function () { return show.querySelectorAll( '[data-fhe-landed]' ).map( function ( e ) { return e.textContent; } ); };
	p.kinds  = function () { return p.moments.map( function ( m ) { return m.kind; } ); };
	return p;
}

async function main() {
	console.log( '1. A decided contest: still by default, play on Watch' );
	var a = page( view( 'decided', 6 ) );
	await a.run( 50 );
	ok( 'still(): the winner shown at once, no start moment', JSON.stringify( a.landed() ) === '["Entrant1"]' && a.kinds().indexOf( 'start' ) < 0 );
	ok( 'the server text is replaced', a.show.textContent.indexOf( 'Server text' ) < 0 );
	ok( 'Watch is shown', ! a.btn( 'watch' ).hasAttribute( 'hidden' ) );
	ok( 'no poll once there is a result', a.calls.length === 0 );
	a.btn( 'watch' ).click();
	await a.run( 50 );
	ok( 'Watch: core sends start, the roll runs, Skip appears', a.kinds()[ 0 ] === 'start' && a.landed().length === 0 && ! a.btn( 'skip' ).hasAttribute( 'hidden' ) );
	await a.run( 6000 );
	ok( 'it lands on the winner', JSON.stringify( a.landed() ) === '["Entrant1"]' );
	ok( 'moments: start → winner → done', JSON.stringify( a.kinds() ) === '["start","winner","done"]', a.kinds().join( ',' ) );
	ok( 'Skip hides again when it is done', a.btn( 'skip' ).hasAttribute( 'hidden' ) );
	a.btn( 'watch' ).click();
	await a.run( 50 );
	a.btn( 'watch' ).click();
	await a.run( 50 );
	var k = a.kinds().slice( 3 );
	ok( 'Watch again while playing: clear before the second start', JSON.stringify( k ) === '["start","clear","start"]', k.join( ',' ) );

	console.log( '2. Skip at once' );
	var s = page( view( 'decided', 40 ) );
	await s.run( 10 );
	s.btn( 'watch' ).click();
	await s.run( 200 );
	ok( 'mid-roll: nothing landed yet', s.landed().length === 0 );
	s.btn( 'skip' ).click();
	await s.run( 0 );
	ok( 'Skip: landed at once, without page time passing', JSON.stringify( s.landed() ) === '["Entrant1"]' );
	ok( '… clear sent, then done', s.kinds().indexOf( 'clear' ) > 0 && s.kinds()[ s.kinds().length - 1 ] === 'done' );
	ok( '… no timer left running', s.pending() === 0, String( s.pending() ) );

	console.log( '3. #watch' );
	var w = page( view( 'decided', 6 ), { hash: '#watch' } );
	await w.run( 50 );
	ok( '#watch plays on load', w.kinds()[ 0 ] === 'start' );
	await w.run( 6000 );
	ok( '… and lands', JSON.stringify( w.landed() ) === '["Entrant1"]' );

	console.log( '4. Reduced motion: still only' );
	var r = page( view( 'decided', 6 ), { hash: '#watch', reduced: true } );
	await r.run( 50 );
	ok( '#watch with reduced motion: still, no start moment', JSON.stringify( r.landed() ) === '["Entrant1"]' && r.kinds().indexOf( 'start' ) < 0 );
	r.btn( 'watch' ).click();
	await r.run( 50 );
	ok( 'Watch with reduced motion: still again, no roll', JSON.stringify( r.landed() ) === '["Entrant1"]' && r.kinds().indexOf( 'start' ) < 0 && r.show.querySelectorAll( '.fhe-plain__spin' ).length === 0 );

	console.log( '5. The poll' );
	var p = page( view( 'closed', 6 ), { nonce: 'abc' } );
	p.answers = [ view( 'closed', 6 ) ];
	await p.run( 50 );
	ok( 'closed: the waiting words', p.status.textContent === 'Closed — winner to be announced Monday, January 6. Keep this page open to watch it live.', p.status.textContent );
	ok( 'Watch stays hidden without a result', p.btn( 'watch' ).hasAttribute( 'hidden' ) );
	await p.run( 25000 );
	ok( 'every 10 s while closed and visible', p.calls.length === 2, String( p.calls.length ) );
	ok( '… the poll address, never cached, with the owner\'s nonce', p.calls[ 0 ].url === 'https://shop.test/wp-json/fishotel-events/v1/contest/c2/view' && p.calls[ 0 ].init.cache === 'no-store' && p.calls[ 0 ].init.headers[ 'X-WP-Nonce' ] === 'abc' );
	p.document.visibilityState = 'hidden';
	p.document.hidden          = true;
	await p.run( 60000 );
	ok( 'hidden tab: no poll', p.calls.length === 2, String( p.calls.length ) );
	p.answers = [ view( 'started', 6 ) ];
	p.document.visibilityState = 'visible';
	p.document.hidden          = false;
	p.document.dispatchEvent( new p.window.Event( 'visibilitychange' ) );
	await p.run( 50 );
	ok( 'visible again: asks at once', p.calls.length === 3, String( p.calls.length ) );
	ok( 'started: the words change', p.status.textContent.indexOf( 'Drawing started' ) === 0, p.status.textContent );
	p.answers = [ view( 'decided', 6, [ 'Entrant3' ] ) ];
	await p.run( 10000 );
	ok( 'a result turns up: it plays', p.kinds()[ 0 ] === 'start' );
	await p.run( 6000 );
	ok( '… lands on the recorded winner', JSON.stringify( p.landed() ) === '["Entrant3"]' );
	ok( '… the words say so, Watch appears', p.status.textContent.indexOf( 'Winner picked' ) === 0 && ! p.btn( 'watch' ).hasAttribute( 'hidden' ), p.status.textContent );
	var n = p.calls.length;
	await p.run( 60000 );
	ok( 'the poll stops once a result is in', p.calls.length === n );
	var op = page( view( 'open', 6 ) );
	await op.run( 60000 );
	ok( 'open: no poll', op.calls.length === 0 );
	var hr = page( view( 'closed', 6 ), { reduced: true } );
	hr.answers = [ view( 'decided', 6 ) ];
	await hr.run( 10100 );
	ok( 'a result turns up with reduced motion: still', JSON.stringify( hr.landed() ) === '["Entrant1"]' && hr.kinds().indexOf( 'start' ) < 0 );
	var bad = page( view( 'closed', 6 ) );
	bad.window.fetch = function () { bad.calls.push( 1 ); return Promise.reject( new Error( 'offline' ) ); };
	await bad.run( 25000 );
	ok( 'a failed poll does not stop the page (tries again)', bad.calls.length === 2 && bad.status.textContent.indexOf( 'Closed' ) === 0 );

	console.log( '6. A style that does not register falls back to plain within 3 s' );
	var f = page( view( 'decided', 6, null, { style: 'lobby-test' } ), { hash: '#watch' } );
	await f.run( 2900 );
	ok( 'waits for it (nothing played yet)', f.kinds().length === 0, f.kinds().join( ',' ) );
	await f.run( 200 );
	ok( 'then plain', f.kinds()[ 0 ] === 'start' && f.show.classList.contains( 'fhe-style-plain' ) );
	var g = page( view( 'decided', 6, null, { style: 'late-one' } ), { hash: '#watch' } );
	await g.run( 1000 );
	g.eval( 'FHEStage.register( "late-one", { play: function ( root, v ) { root.textContent = "LATE"; var c = document.createElement( "p" ); c.setAttribute( "data-fhe-landed", "" ); c.textContent = v.result.winners[ 0 ]; root.appendChild( c ); return { done: Promise.resolve(), skip: function () {}, destroy: function () {} }; }, still: function () {} } );' );
	await g.run( 500 );
	ok( 'a style that registers in time is used, with its class on the show', g.show.textContent.indexOf( 'LATE' ) === 0 && g.show.classList.contains( 'fhe-style-late-one' ) && ! g.show.classList.contains( 'fhe-style-plain' ) );

	console.log( '7. 3,000 names, names as text' );
	var big = page( view( 'decided', 3000 ) );
	await big.run( 10 );
	big.btn( 'watch' ).click();
	var most = 0;
	for ( var i = 0; i < 60; i++ ) {
		await big.run( 50 );
		var cnt = 0;
		big.show.querySelectorAll( '*' ).forEach( function ( e ) { if ( /Entrant\d+/.test( e.textContent ) && e.children.length === 0 ) { cnt++; } } );
		most = Math.max( most, cnt );
	}
	ok( 'at most 200 name elements while it plays', most > 0 && most <= 200, String( most ) );
	var b = page( view( 'decided', 6, [ '<b>BoldBo</b>' ], { first: '<b>BoldBo</b>' } ) );
	await b.run( 50 );
	ok( '<b>BoldBo</b> shown as text', JSON.stringify( b.landed() ) === '["<b>BoldBo</b>"]' && b.elementsByTag( b.show, 'b' ).length === 0 && b.innerHTMLWrites.every( function ( x ) { return x.indexOf( 'BoldBo' ) < 0; } ) );

	console.log( '8. Copy for the forum' );
	var c = page( view( 'decided', 6 ), {
		before: function ( pg ) {
			var ta = pg.document.createElement( 'textarea' );
			ta.setAttribute( 'id', 'fhe-forum-result' );
			ta.value = 'Photo — A test prize';
			var btn = pg.document.createElement( 'button' );
			btn.setAttribute( 'data-fhe-copy', 'fhe-forum-result' );
			pg.document.body.appendChild( ta );
			pg.document.body.appendChild( btn );
			pg.copied = [];
			pg.window.navigator.clipboard = { writeText: function ( t ) { pg.copied.push( t ); return Promise.resolve(); } };
		}
	} );
	await c.run( 10 );
	c.document.querySelector( '[data-fhe-copy]' ).click();
	await c.run( 10 );
	ok( 'Copy puts the textarea\'s text on the clipboard and says so', c.copied[ 0 ] === 'Photo — A test prize' && c.document.querySelector( '[data-fhe-copy]' ).textContent === 'Copied' );

	console.log( '10. Watch the reveal again brings the winner card into view first' );
	function scrolls( p2, rect ) {
		var card = p2.sec.querySelector( '.fhe-stage__card' );
		card.getBoundingClientRect = function () {
			return { x: 0, y: rect.top, top: rect.top, left: 0, right: 600, bottom: rect.top + 220, width: 600, height: 220 };
		};
		p2.scrolled = [];
		p2.sec.scrollIntoView = function ( o ) {
			p2.scrolled.push( { opts: o, momentsBefore: p2.kinds().length } );
		};
		return p2;
	}
	var w1 = scrolls( page( view( 'decided', 60 ) ), { top: -520 } );
	await w1.run( 50 );
	w1.btn( 'watch' ).click();
	await w1.run( 50 );
	ok( 'the card above the screen (a long board, the button below it): the stage is scrolled into view', w1.scrolled.length === 1 && w1.scrolled[ 0 ].opts && w1.scrolled[ 0 ].opts.block === 'start' && w1.scrolled[ 0 ].opts.behavior === 'smooth', JSON.stringify( w1.scrolled ) );
	ok( '… before the reveal starts', w1.scrolled.length === 1 && w1.scrolled[ 0 ].momentsBefore === 0 && w1.kinds()[ 0 ] === 'start', JSON.stringify( w1.scrolled ) + ' ' + w1.kinds().join( ',' ) );
	await w1.run( 8000 );
	ok( '… and it still lands on the winner', JSON.stringify( w1.landed() ) === '["Entrant1"]' );
	var w2 = scrolls( page( view( 'decided', 60 ) ), { top: 1200 } );
	await w2.run( 50 );
	w2.btn( 'watch' ).click();
	await w2.run( 50 );
	ok( 'the card below the screen: scrolled too', w2.scrolled.length === 1 );
	var w3 = scrolls( page( view( 'decided', 6 ) ), { top: 200 } );
	await w3.run( 50 );
	w3.btn( 'watch' ).click();
	await w3.run( 50 );
	ok( 'the card already in view (a short board): the page does not move', w3.scrolled.length === 0 && w3.kinds()[ 0 ] === 'start' );
	var w4 = scrolls( page( view( 'decided', 60 ), { reduced: true } ), { top: -520 } );
	await w4.run( 50 );
	w4.btn( 'watch' ).click();
	await w4.run( 50 );
	ok( 'reduced motion: brought into view without a smooth scroll, the winner shown still', w4.scrolled.length === 1 && w4.scrolled[ 0 ].opts.behavior === 'auto' && w4.kinds().indexOf( 'start' ) < 0 && JSON.stringify( w4.landed() ) === '["Entrant1"]', JSON.stringify( w4.scrolled ) );
	var w5 = scrolls( page( view( 'decided', 60 ), { hash: '#watch' } ), { top: -520 } );
	await w5.run( 50 );
	ok( 'arriving with #watch: the browser takes the page there; the script does not scroll', w5.scrolled.length === 0 );

	console.log( '9. The pinned API is still all there' );
	var x = page( view( 'open', 6 ) );
	var api = x.window.FHEStage;
	ok( 'register / get / moment / reduced / places / shows', [ 'register', 'get', 'moment', 'reduced' ].every( function ( f2 ) { return typeof api[ f2 ] === 'function'; } ) && api.places.length === 7 && api.shows.length === 3 );

	console.log( '\n' + ( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' ) );
	process.exit( failures ? 1 : 0 );
}

main().catch( function ( e ) {
	console.log( '  FAIL the test itself threw: ' + ( e && e.stack ? e.stack : e ) );
	process.exit( 1 );
} );
