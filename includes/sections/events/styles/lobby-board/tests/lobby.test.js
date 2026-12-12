/**
 * The Lobby Board style's own test (node, with the section's DOM stub and
 * fake timers). Over and above the contract test (which also plays this
 * folder), it proves what this style promises:
 *
 *   - the manifest exactly as pinned; it registers itself as lobby-board;
 *   - it only SHOWS the record: the landed name is view.result.winners
 *     under three Math.random stubs, played to the end, skipped, drawn
 *     still and with reduced motion — also after Pick another (winners =
 *     ranked[ 1 ]), where ranked[ 0 ] is never landed and its set-aside
 *     line is said in words;
 *   - Skip at once: done settles with no timer left running;
 *   - reduced motion: the finished result at once, no timer, no dimming;
 *   - one 'winner' moment per winner, big for the last, its card holding
 *     the landed name; Skip after it lands sends no second one;
 *   - destroy() before landing: nothing landed, no winner moment, empty;
 *   - the board: every key up to 120 entrants (a scrolling window past
 *     48), a sample of at most 60 keys around the winner with 3,000, and
 *     how many entered is said; at most 200 elements hold names;
 *   - <b>BoldBo</b> is shown as text, never through innerHTML;
 *   - no request of any kind and nothing drawn outside root (so core's
 *     Skip / Sound bar is never dimmed or covered by this style);
 *   - Sound: opts.sound.on is read each time, no sound while it is off;
 *   - the CSS: no fixed layer, every z-index at most 60, the name plate
 *     above the confetti, a prefers-reduced-motion block.
 *
 * Run from the plugin root:  node includes/sections/events/styles/lobby-board/tests/lobby.test.js
 */
'use strict';

var fs   = require( 'fs' );
var path = require( 'path' );
var dom  = require( '../../../tests/dom-stub.js' );

var DIR   = path.join( __dirname, '..' );
var STAGE = path.join( DIR, '..', '..', 'core', 'js', 'stage.js' );
var JS    = path.join( DIR, 'style.js' );
var CSS   = path.join( DIR, 'style.css' );
var ID    = 'lobby-board';

var failures = 0;
var checks   = 0;
function ok( label, cond, detail ) {
	checks++;
	if ( cond ) {
		console.log( '  ok   ' + label );
		return;
	}
	failures++;
	console.log( '  FAIL ' + label + ( detail !== undefined ? '\n       ' + detail : '' ) );
}

function view( count, opts ) {
	opts = opts || {};
	var ranked = [];
	for ( var i = 0; i < count; i++ ) {
		ranked.push( { name: i === 0 && opts.winner ? opts.winner : 'Entrant' + String( i + 1 ).padStart( 4, '0' ), note: '' } );
	}
	return {
		v: 1,
		contest: { id: 'c4', n: 4, title: 'Thank-you draw', prize: 'A test prize', url: 'https://shop.test/giveaways/winter-fun/thank-you/', closes: '01-12-31 9:00 PM CST', announce: 'Tuesday, January 13', how_to_enter: 'Post in the thread.', kind_label: 'A test kind' },
		event: { title: 'Winter Fun', url: 'https://shop.test/giveaways/winter-fun/', theme: 'fishotel' },
		phase: 'decided',
		style: ID,
		shows: 'names',
		facts: [],
		result: {
			decided: '01-13-31 9:02 AM CST',
			winners: [ ranked[ 0 ] ? ranked[ 0 ].name : '' ],
			lines: [ { n: 1, name: ranked[ 0 ] ? ranked[ 0 ].name : '', at: '01-13-31 9:02 AM CST', reason: '' } ],
			ranked: ranked,
			counts: { people: count, entries: opts.entries || count },
			label: 'A test label',
			proof: { method: 'contract' }
		}
	};
}

function asideView( count ) {
	var v = view( count );
	var r = v.result;
	r.winners = [ r.ranked[ 1 ].name ];
	r.lines   = [
		{ n: 1, name: r.ranked[ 0 ].name, at: '01-13-31 9:02 AM CST', reason: 'Did not answer' },
		{ n: 2, name: r.ranked[ 1 ].name, at: '01-14-31 9:00 AM CST', reason: '' }
	];
	return v;
}

/** A page with stage.js and the style, request spies, and a root inside a stage next to core's bar. */
function page( reduced ) {
	var p = dom.makeDom( { reduced: !! reduced } );
	p.requests = [];
	p.audio    = 0;
	p.window.fetch          = function () { p.requests.push( 'fetch' ); return { then: function () {} }; };
	p.window.XMLHttpRequest = function () { p.requests.push( 'xhr' ); };
	p.window.WebSocket      = function () { p.requests.push( 'websocket' ); };
	p.window.EventSource    = function () { p.requests.push( 'eventsource' ); };
	p.window.Image          = function () { p.requests.push( 'image' ); };
	p.window.navigator.sendBeacon = function () { p.requests.push( 'beacon' ); };
	p.window.AudioContext   = function () {
		p.audio++;
		var node = function () { return { connect: function () {}, start: function () {}, stop: function () {}, type: '', frequency: { value: 0, setValueAtTime: function () {} }, gain: { value: 0, setValueAtTime: function () {}, exponentialRampToValueAtTime: function () {}, linearRampToValueAtTime: function () {} } }; };
		return { currentTime: 0, destination: {}, state: 'running', resume: function () {}, createOscillator: node, createGain: node };
	};
	var made = p.document.createElement;
	p.document.createElement = function ( t ) {
		if ( /^(img|script|link|iframe|audio|video|source|object|embed)$/i.test( t ) ) {
			p.requests.push( 'element ' + t );
		}
		return made( t );
	};
	// As on a site: footer scripts run while the page is still loading, so stage.js's page
	// behaviour waits for DOMContentLoaded and leaves no timer of its own behind.
	p.document.readyState = 'loading';
	p.load( STAGE );
	p.load( JS );
	p.document.readyState = 'complete';
	var stage = p.document.createElement( 'div' );
	stage.className = 'fhe-stage';
	var bar = p.document.createElement( 'div' );
	bar.className = 'fhe-stage__bar';
	stage.appendChild( bar );
	var root = p.document.createElement( 'div' );
	root.className = 'fhe-stage__show fhe-style-' + ID;
	stage.appendChild( root );
	p.document.body.appendChild( stage );
	p.root  = root;
	p.stage = stage;
	p.bar   = bar;
	p.api   = p.window.FHEStage.get( ID );
	return p;
}

function landed( root ) {
	return root.querySelectorAll( '[data-fhe-landed]' ).map( function ( e ) { return e.textContent; } );
}
function wins( p ) {
	return p.moments.filter( function ( m ) { return m && m.kind === 'winner'; } );
}
function settled( promise ) {
	var s = false;
	Promise.resolve( promise ).then( function () { s = true; } );
	return new Promise( function ( r ) { setImmediate( function () { setImmediate( function () { r( s ); } ); } ); } );
}
/** Elements under root whose own text (direct text children) holds a name of the view. */
function nameElements( root, names ) {
	var set = {};
	names.forEach( function ( n ) { set[ n ] = true; } );
	var n = 0;
	( function walk( e ) {
		e.childNodes.forEach( function ( c ) {
			if ( c.nodeType === 1 ) {
				var own = c.childNodes.filter( function ( t ) { return t.nodeType === 3; } ).map( function ( t ) { return t.data; } ).join( '' );
				if ( Object.keys( set ).some( function ( k ) { return own.indexOf( k ) >= 0; } ) ) {
					n++;
				}
				walk( c );
			}
		} );
	}( root ) );
	return n;
}

async function main() {
	console.log( '1. The folder' );
	var m = null;
	try {
		m = JSON.parse( fs.readFileSync( path.join( DIR, 'style.json' ), 'utf8' ) );
	} catch ( e ) {
		m = null;
	}
	ok( 'style.json exactly as pinned', !! m && JSON.stringify( m ) === JSON.stringify( { id: 'lobby-board', label: 'Lobby Board', fits: [ 'names' ], js: 'style.js', css: 'style.css' } ), JSON.stringify( m ) );
	ok( 'style.js, style.css and README.md are there', fs.existsSync( JS ) && fs.existsSync( CSS ) && fs.existsSync( path.join( DIR, 'README.md' ) ) );
	if ( ! fs.existsSync( JS ) ) {
		throw new Error( 'style.js is missing' );
	}
	var src = fs.readFileSync( JS, 'utf8' );
	var css = fs.existsSync( CSS ) ? fs.readFileSync( CSS, 'utf8' ) : '';
	ok( 'style.js names no draw code and calls nothing that picks (no run(), no draw function)', ! /FisHotelDraw|drawFish|\.run\(|cyrb|mulberry/.test( src ) );
	ok( 'style.js never writes innerHTML / outerHTML / insertAdjacentHTML / document.write', ! /innerHTML|outerHTML|insertAdjacentHTML|document\.write/.test( src ) );

	console.log( '2. It registers itself' );
	var p0 = page();
	ok( 'FHEStage.get( "lobby-board" ) has play and still', !! p0.api && typeof p0.api.play === 'function' && typeof p0.api.still === 'function' );

	console.log( '3. It lands on view.result.winners, whatever Math.random says' );
	var randoms = [
		'Math.random = function () { return 0; };',
		'Math.random = function () { return 0.9999999; };',
		'(function () { var s = 11; Math.random = function () { s = ( s * 16807 ) % 2147483647; return s / 2147483647; }; })();'
	];
	for ( var i = 0; i < randoms.length; i++ ) {
		var sizes = [ 6, 38, 3000 ];
		for ( var s = 0; s < sizes.length; s++ ) {
			var pa = page();
			pa.eval( randoms[ i ] );
			var v  = view( sizes[ s ] );
			var r  = pa.api.play( pa.root, v, { reduced: false, sound: { on: false } } );
			var ended = false;
			r.done.then( function () { ended = true; } );
			var most = 0;
			var names = v.result.ranked.map( function ( x ) { return x.name; } );
			for ( var t = 0; t < 120; t++ ) {
				await pa.run( 500 );
				most = Math.max( most, nameElements( pa.root, names ) );
				if ( ended ) {
					break;
				}
			}
			ok( 'random #' + ( i + 1 ) + ', ' + sizes[ s ] + ' entrants: played to its end in ' + Math.round( pa.now() / 1000 ) + ' s of page time', ended );
			ok( '… landed on the winner', JSON.stringify( landed( pa.root ) ) === JSON.stringify( v.result.winners ), JSON.stringify( landed( pa.root ) ) );
			ok( '… one winner moment, big, its card holding the landed name', wins( pa ).length === 1 && wins( pa )[ 0 ].big === true && wins( pa )[ 0 ].name === v.result.winners[ 0 ] && !! wins( pa )[ 0 ].card && wins( pa )[ 0 ].card.contains( pa.root.querySelector( '[data-fhe-landed]' ) ), JSON.stringify( wins( pa ).map( function ( w ) { return [ w.name, w.big ]; } ) ) );
			ok( '… at most 200 elements held names at any time (saw ' + most + ')', most <= 200 );
			ok( '… no timer left running at the end (' + pa.pending() + ')', pa.pending() === 0 );
			r.destroy();
		}
	}

	console.log( '4. Skip at once' );
	var ps = page();
	var vs = view( 38 );
	var rs = ps.api.play( ps.root, vs, { reduced: false, sound: { on: false } } );
	await ps.run( 3000 );
	ok( 'mid-show (3 s in): nothing landed yet', landed( ps.root ).length === 0 && wins( ps ).length === 0 );
	rs.skip();
	ok( 'skip(): the winner is landed at once', JSON.stringify( landed( ps.root ) ) === JSON.stringify( vs.result.winners ) );
	ok( '… done settles without page time passing', await settled( rs.done ) );
	ok( '… with no timer left running (' + ps.pending() + ')', ps.pending() === 0 );
	ok( '… one winner moment, big', wins( ps ).length === 1 && wins( ps )[ 0 ].big === true && wins( ps )[ 0 ].name === vs.result.winners[ 0 ] );
	ok( '… the stage is no longer dimmed', ! ps.root.querySelector( '.is-dark' ) && ! ps.root.classList.contains( 'is-dark' ) );
	rs.skip();
	await ps.run( 60000 );
	ok( 'a second skip() and a minute more change nothing (still one moment, one landed name)', wins( ps ).length === 1 && landed( ps.root ).length === 1 );
	var pl = page();
	var vl = view( 12 );
	var rl = pl.api.play( pl.root, vl, { reduced: false, sound: { on: false } } );
	var hit = false;
	for ( var w = 0; w < 200 && ! hit; w++ ) {
		await pl.run( 100 );
		hit = wins( pl ).length > 0;
	}
	rl.skip();
	ok( 'skip() after the name landed sends no second winner moment', hit && wins( pl ).length === 1 && JSON.stringify( landed( pl.root ) ) === JSON.stringify( vl.result.winners ) );
	ok( '… and done settles', await settled( rl.done ) );

	console.log( '5. Reduced motion: the result at once' );
	var pr = page( true );
	var vr = view( 38 );
	var rr = pr.api.play( pr.root, vr, { reduced: true, sound: { on: false } } );
	ok( 'landed with no page time passing', JSON.stringify( landed( pr.root ) ) === JSON.stringify( vr.result.winners ) );
	ok( '… done settles at once', await settled( rr.done ) );
	ok( '… no timer, no dimming, no confetti', pr.pending() === 0 && ! pr.root.querySelector( '.is-dark' ) && ! pr.root.classList.contains( 'is-dark' ) && pr.root.querySelectorAll( 'canvas' ).length === 0 );
	ok( '… a big winner moment', wins( pr ).length === 1 && wins( pr )[ 0 ].big === true );
	var pst = page();
	pst.api.still( pst.root, vr );
	ok( '… shows what still() shows', pst.root.textContent === pr.root.textContent, pr.root.textContent.slice( 0, 120 ) + ' | ' + pst.root.textContent.slice( 0, 120 ) );
	ok( 'still(): no timer, no moment', pst.pending() === 0 && pst.moments.length === 0 );

	console.log( '6. After Pick another (winners = ranked[ 1 ])' );
	var va = asideView( 38 );
	var modes = [ 'skip', 'end', 'still', 'reduced' ];
	for ( var k = 0; k < modes.length; k++ ) {
		var pk = page( modes[ k ] === 'reduced' );
		pk.eval( 'Math.random = function () { return 0; };' );
		if ( modes[ k ] === 'still' ) {
			pk.api.still( pk.root, va );
		} else {
			var rk = pk.api.play( pk.root, va, { reduced: modes[ k ] === 'reduced', sound: { on: false } } );
			if ( modes[ k ] === 'skip' ) {
				await pk.run( 2000 );
				rk.skip();
			} else {
				await pk.run( 120000 );
			}
		}
		ok( modes[ k ] + ': lands on ranked[ 1 ], never ranked[ 0 ]', JSON.stringify( landed( pk.root ) ) === JSON.stringify( va.result.winners ), JSON.stringify( landed( pk.root ) ) );
		ok( '… and says in words who was set aside and why', pk.root.textContent.indexOf( va.result.ranked[ 0 ].name ) >= 0 && pk.root.textContent.indexOf( 'Did not answer' ) >= 0 );
		ok( '… its winner moment names ranked[ 1 ]', modes[ k ] === 'still' ? pk.moments.length === 0 : wins( pk ).every( function ( x ) { return x.name === va.result.winners[ 0 ]; } ) && wins( pk ).length === 1 );
	}

	console.log( '7. destroy() before landing' );
	var pd = page();
	var rd = pd.api.play( pd.root, view( 38 ), { reduced: false, sound: { on: false } } );
	await pd.run( 4000 );
	rd.destroy();
	await pd.run( 60000 );
	ok( 'nothing landed, no winner moment, root empty, no timer', landed( pd.root ).length === 0 && wins( pd ).length === 0 && pd.root.childNodes.length === 0 && pd.pending() === 0 );
	var pn = page();
	var threw = '';
	try {
		pn.api.still( pn.root, { result: null } );
		pn.api.play( pn.root, { result: null }, { reduced: false, sound: { on: false } } ).skip();
	} catch ( e ) {
		threw = String( e );
	}
	ok( 'still() / play() of a view without a result draw nothing and do not throw', threw === '' && pn.root.childNodes.length === 0 && wins( pn ).length === 0, threw );

	console.log( '8. The board' );
	function keys( p ) {
		return p.root.querySelectorAll( '.fhe-lobby__key' );
	}
	var b6 = page();
	b6.api.still( b6.root, view( 6 ) );
	ok( '6 entrants: 6 keys, no scrolling window', keys( b6 ).length === 6 && ! b6.root.querySelector( '.fhe-lobby__frame.is-many' ) );
	ok( '… the count is said: "6 people entered"', b6.root.textContent.indexOf( '6 people entered' ) >= 0 );
	var b1 = page();
	b1.api.still( b1.root, view( 1 ) );
	ok( '1 entrant: 1 key, "1 person entered"', keys( b1 ).length === 1 && b1.root.textContent.indexOf( '1 person entered' ) >= 0 && JSON.stringify( landed( b1.root ) ) === JSON.stringify( [ 'Entrant0001' ] ) );
	var b100 = page();
	b100.api.still( b100.root, view( 100, { entries: 112 } ) );
	ok( '100 entrants: every key, in a scrolling window', keys( b100 ).length === 100 && !! b100.root.querySelector( '.fhe-lobby__frame.is-many' ) );
	ok( '… "100 people entered (112 entries)"', b100.root.textContent.indexOf( '100 people entered (112 entries)' ) >= 0 );
	var b3k = page();
	var v3k = view( 3000, { entries: 3012 } );
	b3k.api.still( b3k.root, v3k );
	var k3  = keys( b3k ).map( function ( e ) { return e.querySelector( '.fhe-lobby__keyname' ).textContent; } );
	ok( '3,000 entrants: a sample of at most 60 keys (' + k3.length + ')', k3.length > 0 && k3.length <= 60 );
	ok( '… the winner\'s key is among them, marked won', k3.indexOf( v3k.result.winners[ 0 ] ) >= 0 && !! b3k.root.querySelector( '.fhe-lobby__key.is-won' ) && b3k.root.querySelector( '.fhe-lobby__key.is-won .fhe-lobby__keyname' ).textContent === v3k.result.winners[ 0 ] );
	ok( '… "3,000 people entered (3,012 entries)" and how many keys are not shown', b3k.root.textContent.indexOf( '3,000 people entered (3,012 entries)' ) >= 0 && b3k.root.textContent.indexOf( 'and ' + ( 3000 - k3.length ).toLocaleString( 'en-US' ) + ' more' ) >= 0, b3k.root.textContent.slice( 0, 300 ) );
	ok( '… at most 200 elements hold names', nameElements( b3k.root, v3k.result.ranked.map( function ( x ) { return x.name; } ) ) <= 200 );
	var places = {};
	var stable = {};
	var wnames = [ 'Entrant1500', 'Entrant0420', 'Entrant1234', 'Entrant2222' ]; // all far from both ends, so a clamp can never move them
	for ( var q = 0; q < wnames.length; q++ ) {
		for ( var qr = 0; qr < randoms.length; qr++ ) {
			var bq = page();
			bq.eval( randoms[ qr ] );
			var vq = view( 3000 );
			vq.result.winners = [ wnames[ q ] ];
			bq.api.still( bq.root, vq );
			var shown = keys( bq ).map( function ( e ) { return e.querySelector( '.fhe-lobby__keyname' ).textContent; } );
			var where = shown.indexOf( wnames[ q ] );
			places[ where ] = true;
			stable[ wnames[ q ] + ' ' + shown.join( ',' ) ] = true;
		}
	}
	ok( '… the winner\'s place in the sample changes from one winner to the next (the middle key gives nothing away)', Object.keys( places ).length > 1 && ! places[ '-1' ], JSON.stringify( Object.keys( places ) ) );
	ok( '… and for one record the sample is always the same (Math.random plays no part in it)', Object.keys( stable ).length === wnames.length );
	var lit = page();
	var vlit = view( 3000 );
	lit.eval( randoms[ 2 ] );
	var rlit = lit.api.play( lit.root, vlit, { reduced: false, sound: { on: false } } );
	var litNames = {};
	for ( var h = 0; h < 80; h++ ) {
		await lit.run( 100 );
		var on = lit.root.querySelector( '.fhe-lobby__key.is-lit .fhe-lobby__keyname' );
		if ( on ) {
			litNames[ on.textContent ] = true;
		}
	}
	ok( 'during the show the light moves over several keys', Object.keys( litNames ).length > 3, Object.keys( litNames ).length );
	ok( '… the board is dimmed while it runs', !! lit.root.querySelector( '.is-dark' ) || lit.root.classList.contains( 'is-dark' ) );
	rlit.destroy();

	console.log( '9. Names are text' );
	var pb = page();
	var vb = view( 6, { winner: '<b>BoldBo</b>' } );
	pb.api.still( pb.root, vb );
	ok( 'still(): the name <b>BoldBo</b> is landed as text', JSON.stringify( landed( pb.root ) ) === JSON.stringify( [ '<b>BoldBo</b>' ] ) && pb.elementsByTag( pb.root, 'b' ).length === 0 );
	var rb = pb.api.play( pb.root, vb, { reduced: false, sound: { on: false } } );
	await pb.run( 120000 );
	ok( 'play(): the same, and innerHTML is never given a name', JSON.stringify( landed( pb.root ) ) === JSON.stringify( [ '<b>BoldBo</b>' ] ) && pb.elementsByTag( pb.root, 'b' ).length === 0 && pb.innerHTMLWrites.every( function ( x ) { return x.indexOf( 'BoldBo' ) < 0; } ) );
	rb.destroy();
	var plong = page();
	var vlong = view( 6, { winner: 'Averyveryverylongforumnamethatgoesonandon_2031' } );
	var rlong = plong.api.play( plong.root, vlong, { reduced: false, sound: { on: false } } );
	await plong.run( 120000 );
	ok( 'a very long name lands whole', JSON.stringify( landed( plong.root ) ) === JSON.stringify( vlong.result.winners ) );
	rlong.destroy();

	console.log( '9b. A person\'s tickets on their key' );
	var pt = page();
	var vt = view( 9, { entries: 12 } );
	vt.result.ranked[ 2 ].note = '2 tickets';
	vt.result.ranked[ 5 ].note = '3 tickets';
	pt.api.still( pt.root, vt );
	var notes = pt.root.querySelectorAll( '.fhe-lobby__key .fhe-lobby__keynote' );
	var keyOf = function ( n ) { return n.parentNode.querySelector( '.fhe-lobby__keyname' ).textContent; };
	ok( 'the keys whose row has a note show it under the name, as text', 2 === notes.length && notes.map( function ( n ) { return keyOf( n ) + ': ' + n.textContent; } ).sort().join( ' | ' ) === [ vt.result.ranked[ 2 ].name + ': 2 tickets', vt.result.ranked[ 5 ].name + ': 3 tickets' ].sort().join( ' | ' ), notes.map( function ( n ) { return n.textContent; } ).join( ',' ) );
	ok( 'a key without a note gets no note line (nothing added to the other 7)', 9 === pt.root.querySelectorAll( '.fhe-lobby__key' ).length && 2 === notes.length );
	var pt2 = page();
	pt2.api.still( pt2.root, view( 9 ) );
	ok( 'no notes in the record: the board is as before', 0 === pt2.root.querySelectorAll( '.fhe-lobby__keynote' ).length );
	ok( 'the note line is small and cut with … when long (CSS)', /\.fhe-lobby__keynote\s*\{[^}]*font-size:\s*1[01]px[^}]*text-overflow:\s*ellipsis/.test( css ) );
	ok( 'the key hole sits above the key number: room above the number (padding-top) is more than the hole\'s bottom edge', ( function () {
		var key  = /\.fhe-lobby__key\s*\{[^}]*padding:\s*(\d+)px/.exec( css );
		var hole = /\.fhe-lobby__hole\s*\{[^}]*top:\s*(\d+)px[^}]*height:\s*(\d+)px/.exec( css );
		var pk   = /\.fhe-style-lobby-board \.fhe-lobby__key \{ padding: (\d+)px/.exec( css );
		var ph   = /\.fhe-style-lobby-board \.fhe-lobby__hole \{ top: (\d+)px; width: \d+px; height: (\d+)px/.exec( css );
		return key && hole && pk && ph && +key[ 1 ] >= +hole[ 1 ] + +hole[ 2 ] + 4 && +pk[ 1 ] >= +ph[ 1 ] + +ph[ 2 ] + 4;
	}() ) );

	console.log( '10. No request, nothing outside root, Sound read each time' );
	var pq = page();
	var before = pq.document.body.childNodes.length;
	var opts = { reduced: false, sound: { on: false } };
	var rq = pq.api.play( pq.root, view( 38 ), opts );
	await pq.run( 4000 );
	ok( 'sound off: no sound made', pq.audio === 0 );
	opts.sound.on = true;
	await pq.run( 3000 );
	ok( 'sound switched on mid-show: the style makes sound from then on (read each time)', pq.audio > 0 );
	opts.sound.on = false;
	await pq.run( 120000 );
	ok( 'no request of any kind (fetch, XHR, socket, beacon, image, script, audio file)', pq.requests.length === 0, pq.requests.join( ', ' ) );
	ok( 'nothing added outside root: the page body and core\'s bar are as they were', pq.document.body.childNodes.length === before && pq.bar.childNodes.length === 0 && pq.stage.childNodes.length === 2 );
	rq.destroy();

	console.log( '11. The CSS' );
	ok( 'no fixed layer (nothing of the style leaves the stage)', ! /position\s*:\s*fixed/.test( css ) );
	var zs = ( css.match( /z-index\s*:\s*(-?\d+)/g ) || [] ).map( function ( x ) { return parseInt( x.replace( /\D+/g, '' ), 10 ); } );
	ok( 'every z-index at most 60 (core\'s bar and the winner card sit at 60)', zs.length > 0 && zs.every( function ( z ) { return z <= 60; } ), zs.join( ' ' ) );
	function zOf( sel ) {
		var re = new RegExp( sel.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) + '\\s*\\{[^}]*z-index\\s*:\\s*(\\d+)' );
		var mm = re.exec( css );
		return mm ? parseInt( mm[ 1 ], 10 ) : null;
	}
	var zPlate = zOf( '.fhe-style-lobby-board .fhe-lobby__plate' );
	var zConf  = zOf( '.fhe-style-lobby-board .fhe-lobby__confetti' );
	ok( 'the winner\'s plate (' + zPlate + ') sits at 60, above the confetti (' + zConf + ')', zPlate === 60 && zConf !== null && zConf < zPlate );
	ok( 'a prefers-reduced-motion block', /@media\s*\(\s*prefers-reduced-motion\s*:\s*reduce\s*\)/.test( css ) );
	ok( 'no :root, html or body anywhere (every rule is under .fhe-style-lobby-board: the contract test checks each selector)', ! /:root|(^|[^-\w])(html|body)([^-\w]|$)/.test( css.replace( /\/\*[\s\S]*?\*\//g, '' ) ) );
	var pc = page();
	pc.eval( 'Math.random = function () { return 0.5; };' );
	var rc = pc.api.play( pc.root, view( 38 ), { reduced: false, sound: { on: false } } );
	var canvas = null;
	for ( var c = 0; c < 200 && ! canvas; c++ ) {
		await pc.run( 100 );
		canvas = pc.root.querySelector( 'canvas' );
	}
	ok( 'the confetti canvas is inside root, marked data-ht-keepclear and aria-hidden', !! canvas && canvas.hasAttribute( 'data-ht-keepclear' ) && canvas.getAttribute( 'aria-hidden' ) === 'true' && canvas.classList.contains( 'fhe-lobby__confetti' ) );
	rc.destroy();

	console.log( '\n' + ( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' ) );
	process.exit( failures ? 1 : 0 );
}

main().catch( function ( e ) {
	console.log( '  FAIL the test itself threw: ' + ( e && e.stack ? e.stack : e ) );
	process.exit( 1 );
} );
