/**
 * The contract every reveal style and theme folder keeps (ARCHITECTURE §7),
 * over EVERY folder on disk — events/styles/*, events/themes/* and the
 * fixtures in tests/fixtures/ — plus the built-in plain style, so a new
 * folder is held to it without an edit here:
 *
 *   stage.js   the pinned API: FHEStage.register / get / moment / places
 *   styles     the manifest; no fetch, XMLHttpRequest, outside address,
 *              @import or copy of the draw; CSS scoped under
 *              .fhe-style-<id>; BEHAVIOUR: played three times with
 *              Math.random stubbed three ways, skipped, played to its end
 *              and drawn still, the landed names ([data-fhe-landed], in
 *              page order) are view.result.winners every time; a 'winner'
 *              moment names the last winner; at most 200 text nodes hold
 *              names with 3,000 entrants; a name like <b>BoldBo</b> is shown
 *              as text, never given to innerHTML
 *   themes     the manifest; every mapped place is one of core's seven;
 *              every text / background pair core prints (CORE_PAIRS:
 *              text, text-2 and winner on bg / panel / panel-2, accent-text
 *              on accent and winner, ok and bad on panel / panel-2) and
 *              every pair theme.json lists at least 4.5 : 1, computed from
 *              theme.css over core's defaults; CSS scoped under .fhe-theme-<id>;
 *              no outside address but the SVG namespace; no `piles`
 *   all        no file in the Events section holds a copy of the draw
 *              (only lottery-draw/js/ may); the real event's words, read
 *              from $FHE_FORBIDDEN_WORDS_FILE (kept outside the repository),
 *              appear in no module file — SKIPPED without that file
 *
 * Run from the plugin root:  node includes/sections/events/tests/contract.test.js
 */
'use strict';

var fs   = require( 'fs' );
var path = require( 'path' );
var dom  = require( './dom-stub.js' );

var EVENTS   = path.join( __dirname, '..' );
var STAGE    = path.join( EVENTS, 'core', 'js', 'stage.js' );
var FIXTURES = path.join( __dirname, 'fixtures' );
var SHOWS    = [ 'names', 'guesses', 'scores' ];
var PLACES   = [ 'head', 'foot', 'stage-frame', 'card-corner', 'contests', 'days', 'aside' ];
var DRAW     = [ 'cyrb' + '128', 'mulberry' + '32' ];
// The text / background pairs core's own CSS prints (core/css/*.css): every theme is held to all
// of them, whatever its theme.json lists; a variable a theme leaves out is core's default.
var CORE_PAIRS = [
	[ '--fhe-text', '--fhe-bg' ], [ '--fhe-text', '--fhe-panel' ], [ '--fhe-text', '--fhe-panel-2' ],
	[ '--fhe-text-2', '--fhe-bg' ], [ '--fhe-text-2', '--fhe-panel' ], [ '--fhe-text-2', '--fhe-panel-2' ],
	[ '--fhe-winner', '--fhe-bg' ], [ '--fhe-winner', '--fhe-panel' ], [ '--fhe-winner', '--fhe-panel-2' ],
	[ '--fhe-accent-text', '--fhe-accent' ], [ '--fhe-accent-text', '--fhe-winner' ],
	[ '--fhe-ok', '--fhe-panel' ], [ '--fhe-ok', '--fhe-panel-2' ],
	[ '--fhe-bad', '--fhe-panel' ], [ '--fhe-bad', '--fhe-panel-2' ]
];

var failures = 0;
var checks   = 0;
function ok( label, cond, detail ) {
	checks++;
	if ( cond ) {
		console.log( '  ok   ' + label );
		return;
	}
	failures++;
	console.log( '  FAIL ' + label + ( detail ? '\n       ' + detail : '' ) );
}

function folders( what ) {
	var out = [];
	[ EVENTS, FIXTURES ].forEach( function ( base ) {
		var dir = path.join( base, what );
		if ( ! fs.existsSync( dir ) ) {
			return;
		}
		fs.readdirSync( dir ).sort().forEach( function ( name ) {
			if ( fs.statSync( path.join( dir, name ) ).isDirectory() ) {
				out.push( { id: name, dir: path.join( dir, name ) } );
			}
		} );
	} );
	return out;
}

function filesIn( dir, skipTests ) {
	var out = [];
	fs.readdirSync( dir ).forEach( function ( name ) {
		var p = path.join( dir, name );
		if ( fs.statSync( p ).isDirectory() ) {
			if ( ! ( skipTests && name === 'tests' ) ) {
				out = out.concat( filesIn( p, skipTests ) );
			}
		} else {
			out.push( p );
		}
	} );
	return out;
}

function readJson( file ) {
	try {
		return JSON.parse( fs.readFileSync( file, 'utf8' ) );
	} catch ( e ) {
		return null;
	}
}

/** Every selector of a stylesheet (comments, @keyframes bodies and at-rule heads left out). */
function selectors( css ) {
	css = css.replace( /\/\*[\s\S]*?\*\//g, '' );
	var out   = [];
	var depth = 0;
	var buf   = '';
	var skip  = -1;
	for ( var i = 0; i < css.length; i++ ) {
		var ch = css[ i ];
		if ( ch === '{' ) {
			var head = buf.trim();
			buf      = '';
			if ( skip < 0 ) {
				if ( /^@(keyframes|-webkit-keyframes|font-face)/.test( head ) ) {
					skip = depth;
				} else if ( head.charAt( 0 ) !== '@' && head !== '' ) {
					head.split( ',' ).forEach( function ( s ) { out.push( s.trim() ); } );
				}
			}
			depth++;
		} else if ( ch === '}' ) {
			depth--;
			if ( skip === depth ) {
				skip = -1;
			}
			buf = '';
		} else if ( ch === ';' && skip < 0 ) {
			buf = '';
		} else {
			buf += ch;
		}
	}
	return out;
}

/** --name: value pairs of a stylesheet (the last one written wins). */
function cssVars( css ) {
	var vars = {};
	var re   = /(--[\w-]+)\s*:\s*([^;}]+)/g;
	var m;
	css = css.replace( /\/\*[\s\S]*?\*\//g, '' );
	while ( ( m = re.exec( css ) ) ) {
		vars[ m[ 1 ] ] = m[ 2 ].trim();
	}
	return vars;
}

function colour( value, vars, depth ) {
	depth = depth || 0;
	value = String( value || '' ).trim();
	var v = /^var\(\s*(--[\w-]+)\s*(?:,\s*(.+))?\)$/.exec( value );
	if ( v && depth < 10 ) {
		return vars[ v[ 1 ] ] !== undefined ? colour( vars[ v[ 1 ] ], vars, depth + 1 ) : ( v[ 2 ] ? colour( v[ 2 ], vars, depth + 1 ) : null );
	}
	var h = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec( value );
	if ( h ) {
		var s = h[ 1 ].length === 3 ? h[ 1 ].replace( /./g, '$&$&' ) : h[ 1 ];
		return [ parseInt( s.slice( 0, 2 ), 16 ), parseInt( s.slice( 2, 4 ), 16 ), parseInt( s.slice( 4, 6 ), 16 ) ];
	}
	var r = /^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)\s*(?:[,/]\s*([\d.]+%?))?\s*\)$/i.exec( value );
	if ( r && ( r[ 4 ] === undefined || parseFloat( r[ 4 ] ) >= ( /%$/.test( r[ 4 ] ) ? 100 : 1 ) ) ) {
		return [ +r[ 1 ], +r[ 2 ], +r[ 3 ] ];
	}
	if ( /^white$/i.test( value ) ) {
		return [ 255, 255, 255 ];
	}
	if ( /^black$/i.test( value ) ) {
		return [ 0, 0, 0 ];
	}
	return null; // A see-through or unknown colour cannot be proven readable.
}

/** A theme's variables over core's defaults (the :root block of core/css/event.css). */
function themeVars( css ) {
	var core = fs.readFileSync( path.join( EVENTS, 'core', 'css', 'event.css' ), 'utf8' ).replace( /\/\*[\s\S]*?\*\//g, '' );
	var root = /:root\s*\{([^}]*)\}/.exec( core );
	return Object.assign( {}, cssVars( root ? root[ 1 ] : '' ), cssVars( css ) );
}

/** CORE_PAIRS, then the theme's own pairs that are not among them. */
function pairsToCheck( listed ) {
	var out = CORE_PAIRS.slice();
	( Array.isArray( listed ) ? listed : [] ).forEach( function ( p ) {
		if ( Array.isArray( p ) && ! out.some( function ( q ) { return q[ 0 ] === p[ 0 ] && q[ 1 ] === p[ 1 ]; } ) ) {
			out.push( p );
		}
	} );
	return out;
}

/** The contrast of one pair (0 when a colour cannot be read). */
function pairRatio( p, vars ) {
	var a = colour( vars[ p[ 0 ] ] === undefined ? '' : vars[ p[ 0 ] ], vars );
	var b = colour( vars[ p[ 1 ] ] === undefined ? '' : vars[ p[ 1 ] ], vars );
	return a && b ? contrast( a, b ) : 0;
}

function contrast( a, b ) {
	function lum( c ) {
		var l = c.map( function ( x ) {
			x /= 255;
			return x <= 0.03928 ? x / 12.92 : Math.pow( ( x + 0.055 ) / 1.055, 2.4 );
		} );
		return 0.2126 * l[ 0 ] + 0.7152 * l[ 1 ] + 0.0722 * l[ 2 ];
	}
	var x = lum( a );
	var y = lum( b );
	return ( Math.max( x, y ) + 0.05 ) / ( Math.min( x, y ) + 0.05 );
}

function sampleView( count, winnerName ) {
	var ranked = [];
	for ( var i = 0; i < count; i++ ) {
		ranked.push( { name: i === 0 && winnerName ? winnerName : 'Entrant' + String( i + 1 ).padStart( 4, '0' ), note: '' } );
	}
	return {
		v: 1,
		contest: { id: 'c4', n: 4, title: 'Thank-you draw', prize: 'A test prize', url: 'https://shop.test/giveaways/winter-fun/thank-you/', closes: '01-12-31 9:00 PM CST', announce: 'Tuesday, January 13', how_to_enter: 'Post in the thread.', kind_label: 'A test kind' },
		event: { title: 'Winter Fun', url: 'https://shop.test/giveaways/winter-fun/', theme: 'fishotel' },
		phase: 'decided',
		style: 'plain',
		shows: 'names',
		facts: [],
		result: {
			decided: '01-13-31 9:02 AM CST',
			winners: [ ranked[ 0 ].name ],
			lines: [ { n: 1, name: ranked[ 0 ].name, at: '01-13-31 9:02 AM CST', reason: '' } ],
			ranked: ranked,
			counts: { people: count, entries: count },
			label: 'A test label',
			proof: { method: 'contract' }
		}
	};
}

/** A record where the first winner was set aside (Pick another): the winner is ranked[ 1 ], not ranked[ 0 ]. */
function setAsideView( count ) {
	var v  = sampleView( count );
	var r  = v.result;
	r.winners = [ r.ranked[ 1 ].name ];
	r.lines   = [
		{ n: 1, name: r.ranked[ 0 ].name, at: '01-13-31 9:02 AM CST', reason: 'Did not answer' },
		{ n: 2, name: r.ranked[ 1 ].name, at: '01-14-31 9:00 AM CST', reason: '' }
	];
	return v;
}

function landed( root ) {
	return root.querySelectorAll( '[data-fhe-landed]' ).map( function ( e ) { return e.textContent; } );
}

function makePage( style, reduced ) {
	var page = dom.makeDom( { reduced: !! reduced } );
	page.load( STAGE );
	if ( style.js ) {
		page.load( style.js );
	}
	var root = page.document.createElement( 'div' );
	root.className = 'fhe-stage__show fhe-style-' + style.id;
	page.document.body.appendChild( root );
	return { page: page, root: root };
}

function settlesBefore( promise, page, ms ) {
	var settled = false;
	Promise.resolve( promise ).then( function () { settled = true; } );
	return new Promise( function ( resolve ) {
		setTimeout( function () { resolve( settled ); }, ms );
	} );
}

async function behaviour( style ) {
	var sequences = [
		'Math.random = function () { return 0; };',
		'Math.random = function () { return 0.9999999; };',
		'(function () { var s = 7; Math.random = function () { s = ( s * 16807 ) % 2147483647; return s / 2147483647; }; })();'
	];
	for ( var i = 0; i < sequences.length; i++ ) {
		var p    = makePage( style );
		var view = sampleView( 6 );
		p.page.eval( sequences[ i ] );
		var api = p.page.window.FHEStage.get( style.id );
		var run = api.play( p.root, view, { reduced: false, sound: { on: false } } );
		ok( style.id + ': play() gives { done, skip, destroy } (random #' + ( i + 1 ) + ')', run && run.done && typeof run.done.then === 'function' && typeof run.skip === 'function' && typeof run.destroy === 'function' );
		run.skip();
		ok( style.id + ': after skip() done settles at once', await settlesBefore( run.done, p.page, 30 ) );
		ok( style.id + ': … landed on view.result.winners', JSON.stringify( landed( p.root ) ) === JSON.stringify( view.result.winners ), JSON.stringify( landed( p.root ) ) );
		run.destroy();

		var q     = makePage( style );
		q.page.eval( sequences[ i ] );
		var full  = q.page.window.FHEStage.get( style.id ).play( q.root, view, { reduced: false, sound: { on: false } } );
		var ended = false;
		full.done.then( function () { ended = true; } );
		await q.page.run( 120000 );
		ok( style.id + ': played to its end within two minutes of page time', ended );
		ok( style.id + ': … landed on view.result.winners', JSON.stringify( landed( q.root ) ) === JSON.stringify( view.result.winners ), JSON.stringify( landed( q.root ) ) );
		var wins = q.page.moments.filter( function ( m ) { return m && m.kind === 'winner'; } );
		ok( style.id + ': … a winner moment named the last winner, big, with its card', wins.length > 0 && wins[ wins.length - 1 ].name === view.result.winners[ view.result.winners.length - 1 ] && wins[ wins.length - 1 ].big === true && !! wins[ wins.length - 1 ].card, JSON.stringify( wins.map( function ( w ) { return [ w.name, w.big ]; } ) ) );
		full.destroy();
	}

	var aside = setAsideView( 6 );
	var pa    = makePage( style );
	var ra    = pa.page.window.FHEStage.get( style.id ).play( pa.root, aside, { reduced: false, sound: { on: false } } );
	ra.skip();
	ok( style.id + ': after Pick another, skip() lands on view.result.winners (ranked[ 1 ]), never ranked[ 0 ]', JSON.stringify( landed( pa.root ) ) === JSON.stringify( aside.result.winners ), JSON.stringify( landed( pa.root ) ) );
	var pb2   = makePage( style );
	var rb    = pb2.page.window.FHEStage.get( style.id ).play( pb2.root, aside, { reduced: false, sound: { on: false } } );
	await pb2.page.run( 120000 );
	ok( style.id + ': … and so does a play to its end', JSON.stringify( landed( pb2.root ) ) === JSON.stringify( aside.result.winners ), JSON.stringify( landed( pb2.root ) ) );
	rb.destroy();
	var pc    = makePage( style );
	pc.page.window.FHEStage.get( style.id ).still( pc.root, aside );
	ok( style.id + ': … and so does still()', JSON.stringify( landed( pc.root ) ) === JSON.stringify( aside.result.winners ), JSON.stringify( landed( pc.root ) ) );
	var pr    = makePage( style );
	var rr    = pr.page.window.FHEStage.get( style.id ).play( pr.root, aside, { reduced: true, sound: { on: false } } );
	await pr.page.run( 10 );
	ok( style.id + ': … and so does a play with reduced motion', JSON.stringify( landed( pr.root ) ) === JSON.stringify( aside.result.winners ), JSON.stringify( landed( pr.root ) ) );
	rr.destroy();

	var big  = makePage( style );
	var view3000 = sampleView( 3000 );
	var r3   = big.page.window.FHEStage.get( style.id ).play( big.root, view3000, { reduced: false, sound: { on: false } } );
	var most = 0;
	for ( var t = 0; t < 30; t++ ) {
		await big.page.run( 500 );
		most = Math.max( most, big.page.textNodesWith( big.root, 'Entrant' ) );
	}
	r3.skip();
	await big.page.run( 10 );
	most = Math.max( most, big.page.textNodesWith( big.root, 'Entrant' ) );
	ok( style.id + ': 3,000 entrants: at most 200 text nodes hold names at any time (saw ' + most + ')', most <= 200 );
	ok( style.id + ': … and still lands on the winner', JSON.stringify( landed( big.root ) ) === JSON.stringify( view3000.result.winners ) );

	var s    = makePage( style );
	var bold = sampleView( 6, '<b>BoldBo</b>' );
	s.page.window.FHEStage.get( style.id ).still( s.root, bold );
	ok( style.id + ': still() draws the winner at once, as text', JSON.stringify( landed( s.root ) ) === JSON.stringify( [ '<b>BoldBo</b>' ] ) && s.page.elementsByTag( s.root, 'b' ).length === 0 );
	var pb = s.page.window.FHEStage.get( style.id ).play( s.root, bold, { reduced: false, sound: { on: false } } );
	await s.page.run( 120000 );
	ok( style.id + ': a name is never given to innerHTML', s.page.innerHTMLWrites.every( function ( w ) { return w.indexOf( 'BoldBo' ) < 0; } ) && s.page.elementsByTag( s.root, 'b' ).length === 0 );
	pb.destroy();
}

async function main() {
	console.log( '1. stage.js: the pinned API' );
	var p   = dom.makeDom();
	p.load( STAGE );
	var api = p.window.FHEStage;
	ok( 'window.FHEStage with register, get, moment', api && typeof api.register === 'function' && typeof api.get === 'function' && typeof api.moment === 'function' );
	ok( 'the built-in plain style', api.get( 'plain' ) && typeof api.get( 'plain' ).play === 'function' && typeof api.get( 'plain' ).still === 'function' );
	ok( 'an unknown style: null', api.get( 'nope' ) === null );
	ok( 'core\'s seven places', JSON.stringify( api.places ) === JSON.stringify( PLACES ) );
	ok( 'what a view shows: names, guesses, scores', JSON.stringify( api.shows ) === JSON.stringify( SHOWS ) );
	ok( 'register() refuses a bad id or a style without play / still', api.register( 'Bad Id', { play: function () {}, still: function () {} } ) === false && api.register( 'good-id', { play: function () {} } ) === false && api.get( 'good-id' ) === null );
	ok( 'register() takes a good one', api.register( 'good-id', { play: function () {}, still: function () {} } ) === true && api.get( 'good-id' ) !== null );
	ok( 'plain cannot be replaced', api.register( 'plain', { play: function () {}, still: function () {} } ) === false );
	var card = p.document.createElement( 'div' );
	ok( 'moment() sends fh:moment with { kind, name, card, big }', api.moment( 'winner', { name: 'GobyGal', card: card, big: true } ) === true && p.moments.length === 1 && JSON.stringify( Object.keys( p.moments[ 0 ] ) ) === JSON.stringify( [ 'kind', 'name', 'card', 'big' ] ) && p.moments[ 0 ].card === card && p.moments[ 0 ].name === 'GobyGal' && p.moments[ 0 ].big === true );
	ok( '… start / done / clear with empty name and card', api.moment( 'start' ) && api.moment( 'done' ) && api.moment( 'clear' ) && p.moments[ 1 ].name === '' && p.moments[ 1 ].card === null && p.moments[ 1 ].big === false );
	ok( '… an unknown kind is not sent', api.moment( 'boom' ) === false && p.moments.length === 4 );
	var reduced = dom.makeDom( { reduced: true } );
	reduced.load( STAGE );
	ok( 'reduced() reads prefers-reduced-motion', reduced.window.FHEStage.reduced() === true && api.reduced() === false );

	console.log( '1b. the built-in plain style\'s own promises' );
	var pp   = dom.makeDom();
	pp.load( STAGE );
	pp.eval( 'Math.random = function () { return 0.9999999; };' );
	var box  = pp.document.createElement( 'div' );
	pp.document.body.appendChild( box );
	var v3k  = sampleView( 3000 );
	var seen = {};
	var run  = pp.window.FHEStage.get( 'plain' ).play( box, v3k, { reduced: false, sound: { on: false } } );
	for ( var st = 0; st < 400; st++ ) {
		await pp.run( 20 );
		var spin = box.querySelectorAll( '.fhe-plain__spin' );
		if ( spin.length ) {
			seen[ spin[ 0 ].textContent ] = true;
		}
	}
	var past = Object.keys( seen ).filter( function ( n ) { return /^Entrant\d+$/.test( n ) && parseInt( n.slice( 7 ), 10 ) > 40; } );
	ok( 'plain rolls a sample of at most the first 40 ranked names (Math.random near 1 never shows a later one)', Object.keys( seen ).length > 0 && past.length === 0, past.slice( 0, 3 ).join( ' ' ) );
	run.destroy();
	var pd   = dom.makeDom();
	pd.load( STAGE );
	var box2 = pd.document.createElement( 'div' );
	pd.document.body.appendChild( box2 );
	var rd   = pd.window.FHEStage.get( 'plain' ).play( box2, sampleView( 6 ), { reduced: false, sound: { on: false } } );
	await pd.run( 100 );
	rd.destroy();
	await pd.run( 5000 );
	ok( 'plain: destroy() before landing sends no winner moment and leaves the box empty', pd.moments.filter( function ( m ) { return m && m.kind === 'winner'; } ).length === 0 && box2.childNodes.length === 0 );
	var threw = '';
	try {
		pd.window.FHEStage.get( 'plain' ).still( box2, { result: null } );
	} catch ( e ) {
		threw = String( e );
	}
	ok( 'plain: still() with no result draws nothing and does not throw', threw === '' && box2.childNodes.length === 0, threw );

	console.log( '2. styles (the built-in plain one and every folder)' );
	var styles = [ { id: 'plain', js: null, dir: null } ];
	folders( 'styles' ).forEach( function ( f ) {
		var m = readJson( path.join( f.dir, 'style.json' ) );
		ok( 'styles/' + f.id + ': style.json reads', !! m );
		if ( ! m ) {
			return;
		}
		ok( 'styles/' + f.id + ': id = folder, lower case', m.id === f.id && /^[a-z][a-z0-9-]*$/.test( f.id ) && f.id !== 'plain' );
		ok( 'styles/' + f.id + ': a label', typeof m.label === 'string' && m.label.trim() !== '' );
		ok( 'styles/' + f.id + ': fits within names / guesses / scores', Array.isArray( m.fits ) && m.fits.length > 0 && m.fits.every( function ( x ) { return SHOWS.indexOf( x ) >= 0; } ) );
		ok( 'styles/' + f.id + ': js and css are files in the folder', typeof m.js === 'string' && /^[\w-]+\.js$/.test( m.js ) && fs.existsSync( path.join( f.dir, m.js ) ) && ( ! m.css || ( /^[\w-]+\.css$/.test( m.css ) && fs.existsSync( path.join( f.dir, m.css ) ) ) ) );
		filesIn( f.dir, true ).forEach( function ( file ) {
			if ( /\.md$/.test( file ) ) {
				return;
			}
			var text = fs.readFileSync( file, 'utf8' );
			var bad  = [ 'fetch(', 'XMLHttpRequest', 'http://', 'https://', '@import', 'sendBeacon', 'WebSocket', 'EventSource', 'import(' ].concat( DRAW ).filter( function ( w ) { return text.indexOf( w ) >= 0; } );
			ok( 'styles/' + f.id + '/' + path.basename( file ) + ': no request, no outside address, no copy of the draw', bad.length === 0, bad.join( ', ' ) );
		} );
		if ( m.css ) {
			var sel   = selectors( fs.readFileSync( path.join( f.dir, m.css ), 'utf8' ) );
			var loose = sel.filter( function ( s ) { return s.indexOf( '.fhe-style-' + f.id ) !== 0; } );
			ok( 'styles/' + f.id + ': every CSS rule under .fhe-style-' + f.id, sel.length > 0 && loose.length === 0, loose.join( ' | ' ) );
		}
		styles.push( { id: f.id, js: path.join( f.dir, m.js ), dir: f.dir } );
	} );
	ok( 'the fixture style is among them (so the behaviour test really runs on a folder)', styles.some( function ( s ) { return s.id === 'fixture'; } ) );
	for ( var i = 0; i < styles.length; i++ ) {
		var page = makePage( styles[ i ] );
		ok( 'styles/' + styles[ i ].id + ': registers itself as ' + styles[ i ].id, page.page.window.FHEStage.get( styles[ i ].id ) !== null );
		if ( page.page.window.FHEStage.get( styles[ i ].id ) ) {
			await behaviour( styles[ i ] );
		}
	}

	console.log( '3. themes' );
	( function () {
		// The check itself: a theme that lists only its good pairs is still held to core's.
		var night = themeVars( '.fhe-theme-night { --fhe-bg: #0b1020; --fhe-panel: #141a33; --fhe-text: #f0f0f0; --fhe-text-2: #50575e; --fhe-winner: #ffd76a; }' );
		var bad   = pairsToCheck( [ [ '--fhe-text', '--fhe-bg' ], [ '--fhe-winner', '--fhe-panel' ] ] ).filter( function ( p ) { return pairRatio( p, night ) < 4.5; } );
		ok( 'a theme listing only its good pairs is still held to every pair core prints (--fhe-text-2 #50575e on #0b1020 refused)', bad.some( function ( p ) { return p[ 0 ] === '--fhe-text-2' && p[ 1 ] === '--fhe-bg'; } ), JSON.stringify( bad ) );
		ok( '… a variable it leaves out is core\'s default (core\'s own pairs pass)', pairsToCheck( [] ).every( function ( p ) { return pairRatio( p, themeVars( '' ) ) >= 4.5; } ) );
	}() );
	var themes = folders( 'themes' );
	ok( 'the fixture theme is among them', themes.some( function ( t ) { return t.id === 'fixture'; } ) );
	themes.forEach( function ( f ) {
		var m = readJson( path.join( f.dir, 'theme.json' ) );
		ok( 'themes/' + f.id + ': theme.json reads, id = folder, a label', !! m && m.id === f.id && typeof m.label === 'string' && m.label.trim() !== '' );
		if ( ! m ) {
			return;
		}
		var places = m.places && typeof m.places === 'object' && ! Array.isArray( m.places ) ? m.places : null;
		ok( 'themes/' + f.id + ': every mapped place is one of core\'s seven', !! places && Object.keys( places ).every( function ( k ) { return PLACES.indexOf( k ) >= 0 && typeof places[ k ] === 'string'; } ), JSON.stringify( m.places ) );
		var cssFile = path.join( f.dir, 'theme.css' );
		ok( 'themes/' + f.id + ': theme.css', fs.existsSync( cssFile ) );
		if ( ! fs.existsSync( cssFile ) ) {
			return;
		}
		var css   = fs.readFileSync( cssFile, 'utf8' );
		var vars  = themeVars( css );
		var pairs = Array.isArray( m.pairs ) ? m.pairs : [];
		ok( 'themes/' + f.id + ': pairs name the text and the background of core', pairs.some( function ( p ) { return p[ 0 ] === '--fhe-text' && p[ 1 ] === '--fhe-bg'; } ) );
		pairsToCheck( pairs ).forEach( function ( p ) {
			var r = pairRatio( p, vars );
			ok( 'themes/' + f.id + ': ' + p[ 0 ] + ' on ' + p[ 1 ] + ' at least 4.5 : 1 (' + r.toFixed( 2 ) + ')', r >= 4.5, ( vars[ p[ 0 ] ] || 'unset' ) + ' / ' + ( vars[ p[ 1 ] ] || 'unset' ) );
		} );
		var sel   = selectors( css );
		var scope = '.fhe-theme-' + f.id;
		var loose = sel.filter( function ( s ) {
			var t = s.replace( /^body(?=\.)/, '' ).replace( /^\.fhe-ev-card(?=\.)/, '' );
			return t.indexOf( scope ) !== 0 || /^(:root|html|\*)/.test( s );
		} );
		ok( 'themes/' + f.id + ': every CSS rule under ' + scope + ' (body' + scope + ' and .fhe-ev-card' + scope + ' too)', sel.length > 0 && loose.length === 0, loose.join( ' | ' ) );
		var dressDir = path.join( f.dir, 'dress' );
		if ( fs.existsSync( dressDir ) ) {
			fs.readdirSync( dressDir ).filter( function ( n ) { return /\.css$/.test( n ); } ).forEach( function ( n ) {
				var dsel   = selectors( fs.readFileSync( path.join( dressDir, n ), 'utf8' ) );
				var dloose = dsel.filter( function ( s2 ) { return s2.replace( /^body(?=\.)/, '' ).indexOf( scope ) !== 0; } );
				ok( 'themes/' + f.id + '/dress/' + n + ': every CSS rule under ' + scope, dloose.length === 0, dloose.join( ' | ' ) );
			} );
		}
		filesIn( f.dir, true ).forEach( function ( file ) {
			var text = fs.readFileSync( file, 'utf8' );
			var urls = ( text.match( /https?:\/\/[^\s'")]+/g ) || [] ).filter( function ( u ) { return u !== 'http://www.w3.org/2000/svg'; } );
			ok( 'themes/' + f.id + '/' + path.basename( file ) + ': no outside address but the SVG namespace, no @import, no copy of the draw', urls.length === 0 && text.indexOf( '@import' ) < 0 && ! DRAW.some( function ( w ) { return text.indexOf( w ) >= 0; } ), urls.join( ' ' ) );
			ok( 'themes/' + f.id + '/' + path.basename( file ) + ': no "piles"', ! /piles/i.test( text ) );
		} );
	} );

	console.log( '4. No copy of the draw anywhere in the Events section' );
	var holders = filesIn( EVENTS, false ).filter( function ( file ) {
		var text = fs.readFileSync( file, 'utf8' );
		return DRAW.some( function ( w ) { return text.indexOf( w ) >= 0; } );
	} );
	ok( 'only lottery-draw/js/ holds the draw', holders.length === 0, holders.join( ' ' ) );

	console.log( '5. The real event\'s words' );
	var wordsFile = process.env.FHE_FORBIDDEN_WORDS_FILE || '';
	if ( ! wordsFile || ! fs.existsSync( wordsFile ) ) {
		console.log( '  SKIPPED (set FHE_FORBIDDEN_WORDS_FILE to the words file kept outside the repository)' );
	} else {
		var words = fs.readFileSync( wordsFile, 'utf8' ).split( /\r?\n/ ).map( function ( w ) { return w.trim(); } ).filter( Boolean );
		var scope = [ 'core', 'kinds', 'styles', 'themes', path.join( 'tests', 'fixtures' ) ].map( function ( d ) { return path.join( EVENTS, d ); } ).filter( fs.existsSync );
		var files = [];
		scope.forEach( function ( d ) { files = files.concat( filesIn( d, false ) ); } );
		fs.readdirSync( __dirname ).forEach( function ( name ) {
			if ( /^(record|store-write|phase|registry|view|contract|modules|standdown-core|snapshot)-test\.php$|^(contract|modules)\.test\.js$|^(dom-stub\.js|core-fixtures\.php)$/.test( name ) ) {
				files.push( path.join( __dirname, name ) );
			}
		} );
		var found = [];
		files.forEach( function ( file ) {
			var text = fs.readFileSync( file, 'utf8' ).toLowerCase();
			words.forEach( function ( w ) {
				if ( text.indexOf( w.toLowerCase() ) >= 0 ) {
					found.push( path.relative( EVENTS, file ) + ': ' + w );
				}
			} );
		} );
		ok( 'none in ' + files.length + ' module files', found.length === 0, found.join( '; ' ) );
	}

	console.log( '\n' + ( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' ) );
	process.exit( failures ? 1 : 0 );
}

main().catch( function ( e ) {
	console.log( '  FAIL the contract test itself threw: ' + ( e && e.stack ? e.stack : e ) );
	process.exit( 1 );
} );
