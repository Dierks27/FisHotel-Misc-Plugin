/**
 * The theme "Winter lights" (themes/winter-lights/), on its own:
 *
 *   1. the manifest: the six places of the brief, each one of core's seven;
 *   2. every text / background pair in theme.json at least 4.5 : 1,
 *      computed from theme.css (hex / rgb() only), and the pairs the pages
 *      use are all listed;
 *   3. no address but the SVG namespace, no @import, no copy of the draw,
 *      not the one dropped picture's name; every art piece one file in art/
 *      (SVG, WebP or PNG) at the shape its line in theme.css's art list
 *      says, named once there and in the README; the drawn SVG of every
 *      piece kept in art/drawn/ at its size, with the README's line that
 *      switches it back; no layer of the theme above z-index 50;
 *   4. in a fake browser (tests/dom-stub.js): the places filled from the
 *      page's own data as text (garland, tree of days, mantel with one
 *      stocking per contest, train), nothing written as HTML;
 *   5. reduced motion (and ?rm=1): no snow, no show, no timer left running;
 *   6. the winner show never covers the name card or [data-ht-keepout]:
 *      geometry in the fake browser, and in real Chromium when Playwright
 *      is installed (SKIPPED otherwise); in Chromium too, the Santa hat on
 *      the card's corner sits in front of the Lobby Board while its lights
 *      are down (nothing of the board painted over it, none of it cut off)
 *      and covers no letter, plate or button, at desktop and phone 390;
 *   7. the real event's words, read from $FHE_FORBIDDEN_WORDS_FILE (kept
 *      outside the repository): none in the folder (SKIPPED without it).
 *
 * Run from the plugin root:
 *   node includes/sections/events/themes/winter-lights/tests/theme.test.js
 */
'use strict';

var fs   = require( 'fs' );
var os   = require( 'os' );
var path = require( 'path' );

var DIR    = path.join( __dirname, '..' );
var EVENTS = path.join( DIR, '..', '..' );
var dom    = require( path.join( EVENTS, 'tests', 'dom-stub.js' ) );
var PLACES = [ 'head', 'foot', 'stage-frame', 'card-corner', 'contests', 'days', 'aside' ];
var DROPPED = 'pi' + 'les';
var DRAW   = [ 'cyrb' + '128', 'mulberry' + '32' ];

// The drawn art (art/drawn/): one file per piece, at this size (the README says the same).
var ART = {
	'tree': [ 360, 440 ],
	'fireplace': [ 640, 320 ],
	'stocking-empty': [ 110, 170 ],
	'stocking-full': [ 110, 170 ],
	'snowman': [ 180, 240 ],
	'santa-hat': [ 120, 96 ],
	'fish': [ 200, 160 ],
	'present': [ 140, 110 ],
	'present-lid': [ 140, 64 ],
	'train-engine': [ 220, 130 ],
	'train-car': [ 180, 130 ],
	'train-gifts': [ 180, 130 ],
	'train-caboose': [ 170, 130 ],
	'garland': [ 240, 92 ],
	'icicles': [ 120, 40 ],
	'snowflake': [ 48, 48 ],
	'frost': [ 800, 600 ]
};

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
function read( f ) {
	try {
		return fs.readFileSync( path.join( DIR, f ), 'utf8' );
	} catch ( e ) {
		return '';
	}
}
function filesIn( dir, skipTests ) {
	var out = [];
	if ( ! fs.existsSync( dir ) ) {
		return out;
	}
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

/* ---- colours (the contract's own reading: hex, rgb(), var() chains) ---- */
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
	return null;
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

/* ---- a page in the fake browser ------------------------------------------ */
var EVENT = {
	title: 'Winter Fun',
	days: [],
	contests: [
		{ n: 1, title: 'Photo', url: 'https://shop.test/giveaways/winter-fun/photo/', state: 'decided', from: 1, to: 3, winners: [ '<b>BoldBo</b>' ] },
		{ n: 2, title: 'Weigh-in', url: 'https://shop.test/giveaways/winter-fun/weigh-in/', state: 'open', from: 4, to: 6, winners: [] },
		{ n: 3, title: 'Frenzy week', url: 'javascript:alert(1)', state: 'upcoming', from: 7, to: 9, winners: [] },
		{ n: 4, title: 'Thank-you draw', url: 'https://shop.test/giveaways/winter-fun/thank-you/', state: 'upcoming', from: 10, to: 12, winners: [] }
	]
};
for ( var d = 1; d <= 12; d++ ) {
	EVENT.days.push( { day: '2031-01-' + ( d < 10 ? '0' : '' ) + d, state: d < 5 ? 'past' : ( 5 === d ? 'today' : 'future' ) } );
}
/** The event with k contests (2 to 8), the later ones with long titles. */
function eventWith( k ) {
	var e = JSON.parse( JSON.stringify( EVENT ) );
	e.contests = [];
	for ( var i = 1; i <= k; i++ ) {
		e.contests.push( { n: i, title: i % 2 ? 'Contest ' + i + ' with a long title that keeps going on' : 'Draw ' + i, url: 'https://shop.test/giveaways/winter-fun/c' + i + '/', state: i < 2 ? 'decided' : ( 2 === i ? 'open' : 'upcoming' ), from: i, to: i, winners: i < 2 ? [ 'ReefKeeperFromMinnesota_Alpha' ] : [] } );
	}
	return e;
}
function byClass( root, cls ) {
	var out = [];
	( function walk( e ) {
		e.childNodes.forEach( function ( c ) {
			if ( c.nodeType === 1 ) {
				if ( c.classList.contains( cls ) ) {
					out.push( c );
				}
				walk( c );
			}
		} );
	}( root ) );
	return out;
}
function place( doc, parent, name, n ) {
	var p = doc.createElement( 'div' );
	p.className = 'fhe-place';
	p.setAttribute( 'data-ht-place', name );
	if ( n !== undefined ) {
		p.setAttribute( 'data-ht-n', String( n ) );
	}
	parent.appendChild( p );
	return p;
}
function page( opts ) {
	opts = opts || {};
	var dm  = dom.makeDom( { reduced: !! opts.reduced, width: opts.width || 1280 } );
	var doc = dm.document;
	if ( opts.search ) {
		dm.window.location.search = opts.search;
	}
	doc.body.className = 'fhe-theme-winter-lights fhe-ev-page';
	var ev = doc.createElement( 'div' );
	ev.className = 'fhe-ev fhe-ev--event';
	ev.setAttribute( 'data-fhe-event', JSON.stringify( opts.contests ? eventWith( opts.contests ) : EVENT ) );
	doc.body.appendChild( ev );
	var p = {
		head: place( doc, ev, 'head' ),
		days: place( doc, ev, 'days', 12 ),
		contests: place( doc, ev, 'contests', 4 )
	};
	var stage = doc.createElement( 'section' );
	stage.className = 'fhe-stage';
	ev.appendChild( stage );
	p[ 'stage-frame' ] = place( doc, stage, 'stage-frame' );
	var card = doc.createElement( 'div' );
	card.className = 'fhe-stage__card';
	card.setAttribute( 'data-ht-keepout', '' );
	stage.appendChild( card );
	p[ 'card-corner' ] = place( doc, card, 'card-corner' );
	var name = doc.createElement( 'p' );
	name.className = 'fhe-plain__winner';
	name.setAttribute( 'data-fhe-landed', '' );
	name.textContent = 'KelpBo';
	card.appendChild( name );
	var bar = doc.createElement( 'div' );
	bar.className = 'fhe-stage__bar';
	bar.setAttribute( 'data-ht-keepout', '' );
	stage.appendChild( bar );
	p.aside = place( doc, ev, 'aside' );
	p.foot  = place( doc, ev, 'foot' );
	var m   = JSON.parse( read( 'theme.json' ) || '{}' );
	dm.window.FHETheme = { id: 'winter-lights', places: m.places || {}, reduced: !! opts.reduced };
	return { dom: dm, doc: doc, places: p, card: card, name: name, bar: bar };
}
function count( root, cls ) {
	var n = 0;
	( function walk( e ) {
		e.childNodes.forEach( function ( c ) {
			if ( c.nodeType === 1 ) {
				if ( c.classList.contains( cls ) ) {
					n++;
				}
				walk( c );
			}
		} );
	}( root ) );
	return n;
}
function allText( root ) {
	var s = '';
	( function walk( e ) {
		e.childNodes.forEach( function ( c ) {
			if ( c.nodeType === 3 ) {
				s += c.data + '|';
			} else if ( c.nodeType === 1 ) {
				walk( c );
			}
		} );
	}( root ) );
	return s;
}

async function main() {
	console.log( '1. the manifest' );
	var m = null;
	try {
		m = JSON.parse( read( 'theme.json' ) );
	} catch ( e ) {
		m = null;
	}
	ok( 'theme.json reads, id winter-lights, a label', !! m && 'winter-lights' === m.id && typeof m.label === 'string' && '' !== m.label.trim() );
	m = m || { places: {}, pairs: [] };
	var want = { head: 'garland', foot: 'train', contests: 'mantel', days: 'day-tree', 'stage-frame': 'window', 'card-corner': 'corner-hats' };
	var places = m.places || {};
	ok( 'the six places of the brief', Object.keys( want ).every( function ( k ) { return places[ k ] === want[ k ]; } ), JSON.stringify( places ) );
	ok( 'every mapped place is one of core\'s seven, and aside stays empty', Object.keys( places ).every( function ( k ) { return PLACES.indexOf( k ) >= 0; } ) && ! places.aside );

	console.log( '2. contrast, from theme.css' );
	var css  = read( 'theme.css' );
	var vars = cssVars( css );
	var pairs = Array.isArray( m.pairs ) ? m.pairs : [];
	[
		[ '--fhe-text', '--fhe-bg' ], [ '--fhe-text', '--fhe-panel' ], [ '--fhe-text-2', '--fhe-panel' ], [ '--fhe-text-2', '--fhe-bg' ],
		[ '--fhe-accent-text', '--fhe-accent' ], [ '--fhe-accent-text', '--fhe-winner' ], [ '--fhe-winner', '--fhe-panel' ], [ '--fhe-winner', '--fhe-panel-2' ],
		[ '--fhe-winner', '--fhe-bg' ], [ '--fhe-accent', '--fhe-panel' ], [ '--fhe-accent', '--fhe-panel-2' ], [ '--fhe-open', '--fhe-panel' ],
		[ '--fhe-winner', '--fhe-wl-plate' ], [ '--fhe-accent', '--fhe-wl-plate' ],
		[ '--fhe-wl-bulb-ink', '--fhe-wl-light-1' ], [ '--fhe-wl-bulb-ink', '--fhe-wl-light-2' ], [ '--fhe-wl-bulb-ink', '--fhe-wl-light-3' ],
		[ '--fhe-wl-bulb-ink', '--fhe-wl-light-4' ], [ '--fhe-wl-bulb-ink', '--fhe-wl-light-5' ], [ '--fhe-wl-bulb-ink', '--fhe-wl-light-6' ],
		[ '--fhe-text', '--fhe-wl-glass' ], [ '--fhe-wl-tag-ink', '--fhe-wl-tag' ], [ '--fhe-wl-tag-win', '--fhe-wl-tag' ],
		[ '--fhe-wl-on-ink', '--fhe-wl-on' ], [ '--fhe-wl-sign-ink', '--fhe-wl-sign' ],
		[ '--fhe-ok', '--fhe-panel' ], [ '--fhe-ok', '--fhe-panel-2' ], [ '--fhe-bad', '--fhe-panel' ], [ '--fhe-bad', '--fhe-panel-2' ]
	].forEach( function ( p ) {
		ok( 'pairs list ' + p[ 0 ] + ' on ' + p[ 1 ], pairs.some( function ( q ) { return q[ 0 ] === p[ 0 ] && q[ 1 ] === p[ 1 ]; } ) );
	} );
	pairs.forEach( function ( p ) {
		var a = colour( vars[ p[ 0 ] ], vars );
		var b = colour( vars[ p[ 1 ] ], vars );
		var r = a && b ? contrast( a, b ) : 0;
		ok( p[ 0 ] + ' on ' + p[ 1 ] + ' at least 4.5 : 1 (' + r.toFixed( 2 ) + ')', r >= 4.5, ( vars[ p[ 0 ] ] || 'unset' ) + ' / ' + ( vars[ p[ 1 ] ] || 'unset' ) );
	} );

	// The check line under a drawing ("Checked in your browser …"): core paints it from the
	// classes is-ok / is-bad with --fhe-ok / --fhe-bad; the theme gives the two colours, never a rule of its own.
	ok( 'theme.css sets its own --fhe-ok and --fhe-bad (the check line\'s two colours)', vars[ '--fhe-ok' ] !== undefined && vars[ '--fhe-bad' ] !== undefined );
	var noComments = css.replace( /\/\*[\s\S]*?\*\//g, '' );
	ok( 'the check line keeps core\'s rule: no rule of the theme paints .fhe-proof-check', noComments.indexOf( 'fhe-proof-check' ) < 0 );
	ok( 'no colour forced with !important (core\'s classes win as they are)', ! /(^|[;{\s])color\s*:[^;}]*!important/.test( noComments ) );

	console.log( '3. files, art, layers' );
	var files = filesIn( DIR, true );
	files.forEach( function ( f ) {
		var t    = fs.readFileSync( f, 'utf8' );
		var urls = ( t.match( /https?:\/\/[^\s'")]+/g ) || [] ).filter( function ( u ) { return u !== 'http://www.w3.org/2000/svg'; } );
		var rel  = path.relative( DIR, f );
		ok( rel + ': no address but the SVG namespace, no @import, no copy of the draw', 0 === urls.length && t.indexOf( '@import' ) < 0 && ! DRAW.some( function ( w ) { return t.indexOf( w ) >= 0; } ), urls.join( ' ' ) );
		ok( rel + ': not the dropped picture', t.toLowerCase().indexOf( DROPPED ) < 0 );
	} );
	var readme = read( 'README.md' );
	// art/drawn/: the drawn version of every piece, kept so one line switches a piece back.
	var drawn = fs.existsSync( path.join( DIR, 'art', 'drawn' ) ) ? fs.readdirSync( path.join( DIR, 'art', 'drawn' ) ) : [];
	ok( 'art/drawn/ keeps the ' + Object.keys( ART ).length + ' drawn pieces, one .svg each', drawn.length === Object.keys( ART ).length && Object.keys( ART ).every( function ( k ) { return drawn.indexOf( k + '.svg' ) >= 0; } ), drawn.join( ' ' ) );
	var inArt = fs.existsSync( path.join( DIR, 'art' ) ) ? fs.readdirSync( path.join( DIR, 'art' ) ).filter( function ( n ) { return 'drawn' !== n; } ) : [];
	ok( 'art/ holds exactly one file per piece (' + Object.keys( ART ).length + ') besides drawn/', inArt.length === Object.keys( ART ).length && Object.keys( ART ).every( function ( k ) { return inArt.some( function ( n ) { return new RegExp( '^' + k + '\\.(svg|webp|png)$' ).test( n ); } ); } ), inArt.join( ' ' ) );
	// The size of a WebP (VP8X / VP8 / VP8L) or PNG, and whether a WebP carries EXIF / XMP.
	function rasterInfo( f ) {
		var b = fs.readFileSync( f );
		if ( b.slice( 0, 8 ).toString( 'hex' ) === '89504e470d0a1a0a' ) {
			return { w: b.readUInt32BE( 16 ), h: b.readUInt32BE( 20 ), meta: /tEXt|iTXt|zTXt|eXIf/.test( b.toString( 'latin1' ) ) };
		}
		if ( b.toString( 'ascii', 0, 4 ) !== 'RIFF' || b.toString( 'ascii', 8, 12 ) !== 'WEBP' ) {
			return null;
		}
		var info = { w: 0, h: 0, meta: false, alpha: false };
		for ( var o = 12; o + 8 <= b.length; ) {
			var id = b.toString( 'ascii', o, o + 4 ), n = b.readUInt32LE( o + 4 ), d = o + 8;
			if ( 'VP8X' === id ) {
				info.alpha = !! ( b[ d ] & 0x10 );
				info.w = 1 + b.readUIntLE( d + 4, 3 );
				info.h = 1 + b.readUIntLE( d + 7, 3 );
			} else if ( 'VP8 ' === id && ! info.w ) {
				info.w = b.readUInt16LE( d + 6 ) & 0x3fff;
				info.h = b.readUInt16LE( d + 8 ) & 0x3fff;
			} else if ( 'VP8L' === id && ! info.w ) {
				var v = b.readUInt32LE( d + 1 );
				info.w = 1 + ( v & 0x3fff );
				info.h = 1 + ( ( v >> 14 ) & 0x3fff );
				info.alpha = true;
			} else if ( 'EXIF' === id || 'XMP ' === id ) {
				info.meta = true;
			}
			o = d + n + ( n & 1 );
		}
		return info;
	}
	Object.keys( ART ).forEach( function ( k ) {
		var wh = ART[ k ];
		var s  = read( 'art/drawn/' + k + '.svg' );
		var head = ( /<svg[^>]*>/.exec( s ) || [ '' ] )[ 0 ];
		ok( 'art/drawn/' + k + '.svg is ' + wh[ 0 ] + ' x ' + wh[ 1 ], head.indexOf( 'width="' + wh[ 0 ] + '"' ) >= 0 && head.indexOf( 'height="' + wh[ 1 ] + '"' ) >= 0 && /xmlns="http:\/\/www\.w3\.org\/2000\/svg"/.test( head ) );
		// The line in use: one file of this piece, named once, with its shape.
		var named = css.match( new RegExp( 'url\\(art/(?:drawn/)?' + k + '\\.(?:svg|webp|png)\\)', 'g' ) ) || [];
		var lines = css.split( '\n' ).filter( function ( l ) { return new RegExp( 'url\\(art/(?:drawn/)?' + k + '\\.(?:svg|webp|png)\\)' ).test( l ); } );
		var m     = lines.length ? /url\(art\/((?:drawn\/)?[\w-]+\.(svg|webp|png))\);\s*aspect-ratio:\s*(\d+)\s*\/\s*(\d+);/.exec( lines[ 0 ] ) : null;
		ok( 'theme.css names one file of ' + k + ' once, with its shape', 1 === named.length && 1 === lines.length && !! m && fs.existsSync( path.join( DIR, 'art', m[ 1 ] ) ), lines.join( ' // ' ) );
		if ( ! m ) {
			return;
		}
		var file = m[ 1 ], ar = [ +m[ 3 ], +m[ 4 ] ];
		if ( 'svg' === m[ 2 ] ) {
			var sv = read( 'art/' + file );
			var hd = ( /<svg[^>]*>/.exec( sv ) || [ '' ] )[ 0 ];
			ok( 'art/' + file + ' is the shape its line says (' + ar.join( ' x ' ) + ')', hd.indexOf( 'width="' + ar[ 0 ] + '"' ) >= 0 && hd.indexOf( 'height="' + ar[ 1 ] + '"' ) >= 0 );
		} else {
			var ri = rasterInfo( path.join( DIR, 'art', file ) );
			ok( 'art/' + file + ' (' + ( ri ? ri.w + ' x ' + ri.h : '?' ) + ') has the shape its line says (' + ar.join( ' / ' ) + '), at most twice that size, see-through, no EXIF / XMP', !! ri && Math.abs( ri.w / ri.h - ar[ 0 ] / ar[ 1 ] ) / ( ar[ 0 ] / ar[ 1 ] ) < 0.015 && ri.w <= 2 * ar[ 0 ] && ri.h <= 2 * ar[ 1 ] && false !== ri.alpha && ! ri.meta, JSON.stringify( ri ) );
		}
		ok( 'the README lists art/' + file + ' at ' + ar[ 0 ] + ' × ' + ar[ 1 ], new RegExp( '`art/' + file.replace( /[.]/g, '\\.' ) + '`\\s*\\|\\s*' + ar[ 0 ] + ' × ' + ar[ 1 ] ).test( readme ) );
		// One line switches the piece back to the drawn one: the README gives it.
		ok( 'the README gives the drawn line of ' + k + ' (art/drawn/' + k + '.svg, ' + wh[ 0 ] + ' / ' + wh[ 1 ] + ')', readme.indexOf( 'url(art/drawn/' + k + '.svg); aspect-ratio: ' + wh[ 0 ] + ' / ' + wh[ 1 ] + ';' ) >= 0 );
	} );
	// Where the page writes on a picture comes from the picture's own line (the drawn values otherwise).
	ok( 'the cuff number and the sign board are placed from the art line (var() with the drawn values as fallbacks)', /left:\s*var\(--fhe-wl-cuff-x,\s*35%\)/.test( css ) && /top:\s*var\(--fhe-wl-cuff-y,\s*22%\)/.test( css ) && /left:\s*var\(--fhe-wl-sign-l,\s*13\.5%\)/.test( css ) && /top:\s*var\(--fhe-wl-sign-t,\s*21%\)/.test( css ) );
	var dressCss = filesIn( path.join( DIR, 'dress' ), false ).map( function ( f ) { return fs.readFileSync( f, 'utf8' ); } ).join( '\n' );
	var zs = ( ( css + '\n' + dressCss ).match( /z-index\s*:\s*-?\d+/g ) || [] ).map( function ( z ) { return parseInt( z.replace( /\D+(-?\d+)$/, '$1' ), 10 ); } );
	ok( 'no layer of the theme above z-index 50 (' + zs.join( ', ' ) + ')', zs.length > 0 && zs.every( function ( z ) { return z <= 50; } ) );
	ok( 'the dress for the Lobby Board is in place', fs.existsSync( path.join( DIR, 'dress', 'lobby-board.css' ) ) );
	ok( 'reduced motion in the CSS: a prefers-reduced-motion block and the ?rm=1 class', /@media\s*\(prefers-reduced-motion:\s*reduce\)/.test( css ) && css.indexOf( '.fhe-wl-calm' ) >= 0 );
	var js = read( 'theme.js' );
	ok( 'theme.js never watches the whole page (no observer on body or document)', ! /\.observe\(\s*(document|doc\b|doc\.body|document\.body|doc\.documentElement)/.test( js ) );
	ok( 'theme.js writes no HTML (no innerHTML / insertAdjacentHTML / outerHTML)', js !== '' && ! /innerHTML|insertAdjacentHTML|outerHTML|document\.write/.test( js ) );
	ok( 'theme.js reads no record and makes no request', js !== '' && ! /fetch\(|XMLHttpRequest|sendBeacon|WebSocket|EventSource|import\(/.test( js ) );

	console.log( '4. the places, filled from the page\'s own data, as text' );
	var A = page();
	try {
		A.dom.load( path.join( DIR, 'theme.js' ) );
	} catch ( e ) {
		ok( 'theme.js runs in the fake browser', false, e && e.stack );
	}
	var api = A.dom.window.FHEWinterLights;
	ok( 'theme.js runs and gives its small API', !! api && typeof api.keepAlpha === 'function' );
	ok( 'head: a garland with lights', count( A.places.head, 'fhe-wl-bulb' ) >= 6 );
	ok( 'days: the tree holds one ornament per day (12)', 12 === count( A.places.days, 'fhe-wl-orn' ) && 1 === count( A.places.days, 'fhe-wl-art--tree' ) );
	ok( 'days: today\'s ornament is marked, the past lit, the future glass', 1 === count( A.places.days, 'is-today' ) && 4 === count( A.places.days, 'is-past' ) && 7 === count( A.places.days, 'is-future' ) );
	ok( 'contests: the mantel holds one stocking per contest (4)', 4 === count( A.places.contests, 'fhe-wl-sock' ) && 1 === count( A.places.contests, 'fhe-wl-art--fireplace' ) );
	var ct = allText( A.places.contests );
	ok( 'contests: the tags name each contest and the winner, as text', [ 'Photo', 'Weigh-in', 'Frenzy week', 'Thank-you draw', '<b>BoldBo</b>' ].every( function ( s ) { return ct.indexOf( s ) >= 0; } ), ct );
	var links = A.dom.elementsByTag( A.places.contests, 'a' );
	ok( 'contests: a tag links to its contest, never to a script address', links.length === 3 && links.every( function ( a ) { return /^https:\/\/shop\.test\//.test( a.getAttribute( 'href' ) ); } ), links.map( function ( a ) { return a.getAttribute( 'href' ); } ).join( ' ' ) );
	ok( 'contests: the full one is the finished contest, the one on now glows', 1 === count( A.places.contests, 'is-decided' ) && 1 === count( A.places.contests, 'is-open' ) );
	var socks = byClass( A.places.contests, 'fhe-wl-socks' )[ 0 ];
	var tagsL = byClass( A.places.contests, 'fhe-wl-tags' )[ 0 ];
	ok( 'contests: the tags are a list of their own under the fireplace, none hangs from a stocking (so none sits over the fire)', !! tagsL && !! socks && 0 === count( socks, 'fhe-wl-sock__tag' ) && 4 === count( tagsL, 'fhe-wl-sock__tag' ) );
	ok( 'contests: each stocking shows its contest\'s number, the same as its tag', !! socks && '1|2|3|4|' === byClass( socks, 'fhe-wl-sock__n' ).map( function ( e ) { return e.textContent; } ).join( '|' ) + '|' && !! tagsL && '1|2|3|4|' === byClass( tagsL, 'fhe-wl-sock__n' ).map( function ( e ) { return e.textContent; } ).join( '|' ) + '|' );
	ok( 'contests: every tag carries its full title as its title text', A.dom.elementsByTag( A.places.contests, 'a' ).concat( byClass( A.places.contests, 'fhe-wl-sock__tag' ).filter( function ( t ) { return 'SPAN' === String( t.tagName ).toUpperCase(); } ) ).every( function ( t ) { return 0 === String( t.getAttribute( 'title' ) || '' ).indexOf( EVENT.contests[ parseInt( byClass( t, 'fhe-wl-sock__n' )[ 0 ].textContent, 10 ) - 1 ].title ); } ) );
	[ 2, 3, 5, 6, 7, 8 ].forEach( function ( k ) {
		var M = page( { contests: k } );
		M.dom.load( path.join( DIR, 'theme.js' ) );
		var so = byClass( M.places.contests, 'fhe-wl-socks' )[ 0 ];
		ok( 'contests: with ' + k + ' contests, ' + k + ' stockings in one row and ' + k + ' tags', !! so && k === count( so, 'fhe-wl-sock' ) && String( k ) === so.style.getPropertyValue( '--fhe-wl-cols' ) && k === count( M.places.contests, 'fhe-wl-sock__tag' ) );
	} );
	ok( 'foot: a toy train', count( A.places.foot, 'fhe-wl-art--train-engine' ) === 1 );
	ok( 'stage-frame: the window (frost and icicles)', count( A.places[ 'stage-frame' ], 'fhe-wl-art--frost' ) >= 1 && count( A.places[ 'stage-frame' ], 'fhe-wl-art--icicles' ) === 1 );
	ok( 'card-corner: a Santa hat', 1 === count( A.places[ 'card-corner' ], 'fhe-wl-art--santa-hat' ) );
	ok( 'aside stays empty', 0 === A.places.aside.childNodes.length );
	ok( 'nothing written as HTML', 0 === A.dom.innerHTMLWrites.length, A.dom.innerHTMLWrites.join( ' | ' ) );
	ok( 'the snow is falling (a canvas, a frame queued)', 1 === count( A.doc.body, 'fhe-wl-snow' ) && A.dom.pending() > 0 );
	ok( 'the snow sits under the page (z-index below 0 in theme.css)', /\.fhe-wl-snow\s*\{[^}]*z-index:\s*-1/.test( css ) );

	console.log( '5. reduced motion and ?rm=1: nothing moves' );
	[ { reduced: true, label: 'prefers-reduced-motion' }, { search: '?rm=1', label: '?rm=1' } ].forEach( function ( o ) {
		var R = page( o );
		R.dom.load( path.join( DIR, 'theme.js' ) );
		ok( o.label + ': the page is marked calm', R.doc.body.classList.contains( 'fhe-wl-calm' ) );
		ok( o.label + ': no snow', 0 === count( R.doc.body, 'fhe-wl-snow' ) );
		ok( o.label + ': the places are still dressed', 12 === count( R.places.days, 'fhe-wl-orn' ) && 4 === count( R.places.contests, 'fhe-wl-sock' ) );
		R.dom.window.FHEStage = undefined;
		R.doc.dispatchEvent( new R.dom.window.CustomEvent( 'fh:moment', { detail: { kind: 'winner', name: 'KelpBo', card: R.name, big: true } } ) );
		ok( o.label + ': a winner moment plays no show', 0 === count( R.doc.body, 'fhe-wl-show' ) );
		ok( o.label + ': no timer or frame left running', 0 === R.dom.pending(), 'pending ' + R.dom.pending() );
	} );

	console.log( '6. the winner show keeps out of the name card and the controls' );
	var G = page( { width: 1280 } );
	G.dom.load( path.join( DIR, 'theme.js' ) );
	var win = G.dom.window;
	win.innerWidth  = 1280;
	win.innerHeight = 800;
	var R1 = { left: 340, top: 200, right: 940, bottom: 520, width: 600, height: 320, x: 340, y: 200 };
	var R2 = { left: 500, top: 540, right: 780, bottom: 590, width: 280, height: 50, x: 500, y: 540 };
	G.card.getBoundingClientRect = function () { return R1; };
	G.name.getBoundingClientRect = function () { return { left: 400, top: 320, right: 880, bottom: 380, width: 480, height: 60, x: 400, y: 320 }; };
	G.bar.getBoundingClientRect  = function () { return R2; };
	var before = G.name.textContent;
	G.doc.dispatchEvent( new win.CustomEvent( 'fh:moment', { detail: { kind: 'winner', name: 'KelpBo', card: G.name, big: true } } ) );
	var layer = null;
	G.doc.body.children.forEach( function ( c ) {
		if ( c.classList.contains( 'fhe-wl-show' ) ) {
			layer = c;
		}
	} );
	ok( 'a winner moment plays the show on one layer', !! layer );
	ok( 'the show copies the name as text only', allText( layer || G.doc.body ).indexOf( 'KelpBo' ) >= 0 && 0 === G.dom.innerHTMLWrites.length );
	var gapi   = win.FHEWinterLights;
	var guards = gapi ? gapi.guarded( G.name ) : [];
	ok( 'the guarded places: the whole card around the name and the bar', guards.length === 2 );
	var inside = 0;
	var tried  = 0;
	for ( var i = 0; i < 400; i++ ) {
		var gr = guards[ i % Math.max( 1, guards.length ) ] || R1;
		var x  = gr.left + ( ( i * 37 ) % 100 ) / 100 * gr.width;
		var y  = gr.top + ( ( i * 53 ) % 100 ) / 100 * gr.height;
		tried++;
		if ( gapi && gapi.keepAlpha( x, y, guards, 10 ) > 0 ) {
			inside++;
		}
	}
	ok( 'a spark is never drawn on a guarded place (' + tried + ' points inside: ' + inside + ' would draw)', !! gapi && 0 === inside );
	ok( 'nor so close that its own size reaches one (a 10 px flake 9 px away is not drawn)', !! gapi && 0 === gapi.keepAlpha( R1.left - 9, R1.top + 50, guards, 10 ) );
	ok( 'a spark well away from them is drawn', !! gapi && gapi.keepAlpha( 40, 40, guards, 10 ) > 0 );
	// Every piece of the show over a guarded place is hidden; one clear of them is not.
	var pieces = [];
	( function walk( e ) {
		e.children.forEach( function ( c ) {
			if ( /fhe-wl-(toss|cheer)\b/.test( c.className ) ) {
				pieces.push( c );
			}
			walk( c );
		} );
	}( layer || G.doc.body ) );
	ok( 'the show has hats, the snowman, the present and the train', pieces.length >= 7, pieces.length + ' pieces' );
	pieces.forEach( function ( p, k ) {
		var over = 0 === k % 2;
		p.getBoundingClientRect = over ? function () { return { left: 600, top: 400, right: 700, bottom: 480, width: 100, height: 80 }; } : function () { return { left: 10, top: 700, right: 110, bottom: 790, width: 100, height: 90 }; };
	} );
	await G.dom.run( 200 );
	var wrong = pieces.filter( function ( p, k ) { return ( 0 === k % 2 ) !== p.classList.contains( 'is-hidden' ); } );
	ok( 'each piece over the card or the bar fades out, each clear one stays', 0 === wrong.length && pieces.length > 0, wrong.length + ' wrong' );
	ok( 'the name card is untouched', G.name.textContent === before && 1 === G.dom.moments.length );
	await G.dom.run( 6000 );
	ok( 'the show ends by itself', 0 === count( G.doc.body, 'fhe-wl-show' ) );
	G.doc.dispatchEvent( new win.CustomEvent( 'fh:moment', { detail: { kind: 'winner', name: 'KelpBo', card: G.name, big: false } } ) );
	G.doc.dispatchEvent( new win.CustomEvent( 'fh:moment', { detail: { kind: 'clear' } } ) );
	ok( 'clear stops a show at once', 0 === count( G.doc.body, 'fhe-wl-show' ) );

	await chromium();

	console.log( '7. the real event\'s words' );
	var wordsFile = process.env.FHE_FORBIDDEN_WORDS_FILE || '';
	if ( ! wordsFile || ! fs.existsSync( wordsFile ) ) {
		console.log( '  SKIPPED (set FHE_FORBIDDEN_WORDS_FILE to the words file kept outside the repository)' );
	} else {
		var words = fs.readFileSync( wordsFile, 'utf8' ).split( /\r?\n/ ).map( function ( w ) { return w.trim(); } ).filter( Boolean );
		var found = [];
		filesIn( DIR, false ).forEach( function ( f ) {
			var t = fs.readFileSync( f, 'utf8' ).toLowerCase();
			words.forEach( function ( w ) {
				if ( t.indexOf( w.toLowerCase() ) >= 0 ) {
					found.push( path.relative( DIR, f ) + ': ' + w );
				}
			} );
		} );
		ok( 'none in the ' + filesIn( DIR, false ).length + ' files of the folder', 0 === found.length, found.join( '; ' ) );
	}

	console.log( '\n' + ( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' ) );
	process.exit( failures ? 1 : 0 );
}

/* ---- real Chromium: the show over a real page, frame by frame ------------ */
async function chromium() {
	console.log( '6b. in real Chromium (Playwright)' );
	var pw = null;
	try {
		pw = require( 'playwright' );
	} catch ( e ) {
		pw = null;
	}
	if ( ! pw ) {
		console.log( '  SKIPPED (Playwright is not installed)' );
		return;
	}
	var browser = null;
	try {
		browser = await pw.chromium.launch();
	} catch ( e ) {
		console.log( '  SKIPPED (Chromium would not start: ' + String( e && e.message ).split( '\n' )[ 0 ] + ')' );
		return;
	}
	var tmp  = fs.mkdtempSync( path.join( os.tmpdir(), 'fhe-wl-' ) );
	var html = path.join( tmp, 'page.html' );
	var u    = function ( f ) { return 'file://' + f; };
	var m    = JSON.parse( read( 'theme.json' ) );
	fs.writeFileSync( html, '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
		+ '<link rel="stylesheet" href="' + u( path.join( EVENTS, 'core', 'css', 'event.css' ) ) + '">'
		+ '<link rel="stylesheet" href="' + u( path.join( EVENTS, 'core', 'css', 'stage.css' ) ) + '">'
		+ '<link rel="stylesheet" href="' + u( path.join( DIR, 'theme.css' ) ) + '"></head>'
		+ '<body class="fhe-theme-winter-lights fhe-ev-page"><main class="fhe-ev-main"><div class="fhe-ev fhe-ev--contest"><div class="fhe-place" data-ht-place="head"></div>'
		+ '<header class="fhe-ev-panel"><h1 class="fhe-ev-title">Thank-you draw</h1></header>'
		+ '<section class="fhe-stage" id="watch"><div class="fhe-place" data-ht-place="stage-frame"></div><div class="fhe-stage__card" data-ht-keepout><div class="fhe-place" data-ht-place="card-corner"></div>'
		+ '<div class="fhe-stage__show fhe-style-plain"><p class="fhe-plain__title">The winner</p><p class="fhe-plain__winner" data-fhe-landed>KelpBo the Great</p></div></div>'
		+ '<p class="fhe-stage__status">Drawn on 01-10-31.</p><div class="fhe-stage__bar" data-ht-keepout><button class="fhe-btn">Watch the reveal again</button></div></section>'
		+ '<div class="fhe-place" data-ht-place="foot"></div></div></main>'
		+ '<script>window.FHETheme={"id":"winter-lights","places":' + JSON.stringify( m.places ) + ',"reduced":false};</script>'
		+ '<script src="' + u( path.join( DIR, 'theme.js' ) ) + '"></script></body></html>' );
	var outside = 0;
	var results = [];
	try {
		var sizes = [ { width: 1280, height: 800, label: 'desktop' }, { width: 390, height: 844, label: 'phone 390' } ];
		for ( var s = 0; s < sizes.length; s++ ) {
			var ctx  = await browser.newContext( { viewport: { width: sizes[ s ].width, height: sizes[ s ].height } } );
			var pg   = await ctx.newPage();
			var errs = [];
			pg.on( 'pageerror', function ( e ) { errs.push( String( e ) ); } );
			await pg.route( '**/*', function ( route ) {
				if ( /^file:\/\//.test( route.request().url() ) ) {
					return route.continue();
				}
				outside++;
				return route.abort();
			} );
			await pg.goto( u( html ) );
			await pg.waitForTimeout( 150 );
			var r = await pg.evaluate( function () {
				return new Promise( function ( done ) {
					var name = document.querySelector( '.fhe-plain__winner' );
					document.dispatchEvent( new CustomEvent( 'fh:moment', { detail: { kind: 'winner', name: name.textContent, card: name, big: true } } ) );
					var frames = 0;
					var bad    = [];
					var shown  = 0;
					function guards() {
						var out = [];
						document.querySelectorAll( '[data-ht-keepout]' ).forEach( function ( k ) { out.push( k.getBoundingClientRect() ); } );
						return out;
					}
					function over( a, b ) {
						return a.right > b.left && a.left < b.right && a.bottom > b.top && a.top < b.bottom;
					}
					function step() {
						frames++;
						var layer = document.querySelector( '.fhe-wl-show' );
						if ( layer ) {
							shown++;
							var g = guards();
							layer.querySelectorAll( '.fhe-wl-toss, .fhe-wl-cheer' ).forEach( function ( p ) {
								var o = parseFloat( getComputedStyle( p ).opacity );
								if ( o > 0.05 && ! p.classList.contains( 'is-hidden' ) && g.some( function ( b ) { return over( p.getBoundingClientRect(), b ); } ) ) {
									bad.push( 'piece ' + p.className + ' over a guarded place at frame ' + frames );
								}
							} );
							var cv = layer.querySelector( 'canvas' );
							if ( cv && 0 === frames % 4 ) {
								var cx  = cv.getContext( '2d' );
								var res = cv.width / window.innerWidth;
								g.forEach( function ( b ) {
									var x0 = Math.max( 0, Math.floor( b.left * res ) ), y0 = Math.max( 0, Math.floor( b.top * res ) );
									var x1 = Math.min( cv.width, Math.ceil( b.right * res ) ), y1 = Math.min( cv.height, Math.ceil( b.bottom * res ) );
									if ( x1 <= x0 || y1 <= y0 ) {
										return;
									}
									var px = cx.getImageData( x0, y0, x1 - x0, y1 - y0 ).data;
									for ( var i = 3; i < px.length; i += 4 ) {
										if ( px[ i ] > 0 ) {
											bad.push( 'a spark drawn on a guarded place at frame ' + frames );
											break;
										}
									}
								} );
							}
						}
						var z = layer ? parseInt( getComputedStyle( layer ).zIndex, 10 ) : 0;
						if ( z > 50 ) {
							bad.push( 'layer z-index ' + z );
						}
						if ( frames < 200 ) {
							requestAnimationFrame( step );
						} else {
							done( { frames: frames, shown: shown, bad: bad.slice( 0, 5 ), nbad: bad.length } );
						}
					}
					requestAnimationFrame( step );
				} );
			} );
			r.errs = errs;
			results.push( [ sizes[ s ].label, r ] );
			await ctx.close();
		}
		var rctx = await browser.newContext( { viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' } );
		var rp   = await rctx.newPage();
		await rp.route( '**/*', function ( route ) {
			if ( /^file:\/\//.test( route.request().url() ) ) {
				return route.continue();
			}
			outside++;
			return route.abort();
		} );
		await rp.goto( u( html ) );
		await rp.waitForTimeout( 150 );
		var still = await rp.evaluate( function () {
			var name = document.querySelector( '.fhe-plain__winner' );
			document.dispatchEvent( new CustomEvent( 'fh:moment', { detail: { kind: 'winner', name: name.textContent, card: name, big: true } } ) );
			var moving = document.getAnimations().filter( function ( a ) { return 'running' === a.playState; } ).length;
			return { snow: document.querySelectorAll( '.fhe-wl-snow' ).length, show: document.querySelectorAll( '.fhe-wl-show' ).length, moving: moving };
		} );
		await rctx.close();
		results.forEach( function ( x ) {
			ok( 'Chromium ' + x[ 0 ] + ': the show played (' + x[ 1 ].shown + ' of ' + x[ 1 ].frames + ' frames) and never covered a guarded place', x[ 1 ].shown > 20 && 0 === x[ 1 ].nbad, x[ 1 ].bad.join( '; ' ) );
			ok( 'Chromium ' + x[ 0 ] + ': no page error', 0 === x[ 1 ].errs.length, x[ 1 ].errs.join( '; ' ) );
		} );
		ok( 'Chromium reduced motion: no snow, no show, nothing animating', 0 === still.snow && 0 === still.show && 0 === still.moving, JSON.stringify( still ) );
		ok( 'Chromium: no request left the machine (' + outside + ' blocked)', 0 === outside );
		await mantelChromium( browser, tmp, u, m );
		await mantelWinnerChromium( browser, tmp, u, m );
		await cornerHatChromium( browser, tmp, u, m );
	} catch ( e ) {
		ok( 'Chromium run', false, e && e.stack );
	} finally {
		await browser.close();
		fs.rmSync( tmp, { recursive: true, force: true } );
	}
}

/* ---- real Chromium: the mantel with 2 to 8 contests and long titles ------- */
async function mantelChromium( browser, tmp, u, m ) {
	var outside = 0;
	var widths  = [ { width: 1280, height: 900, label: 'desktop' }, { width: 1000, height: 800, label: 'desktop 1000' }, { width: 700, height: 900, label: 'tablet 700' }, { width: 390, height: 844, label: 'phone 390' }, { width: 320, height: 700, label: 'phone 320' } ];
	// Titles of the lengths a real event uses (invented): each must be read whole
	// on its tag, on two lines when it needs them. Contest 1 keeps a title too
	// long for two lines, which alone is cut with "…".
	var TITLES = [ 'Winter Photo', 'Weigh the Pile', 'Evening Feeding Frenzy', 'Thank-you draw (final)' ];
	for ( var k = 2; k <= 8; k++ ) {
		var ev   = eventWith( k );
		ev.contests.forEach( function ( c, i ) {
			c.title = 0 === i ? 'Contest 1 with a long title that keeps going on and on past the two lines of any tag at all, even the widest tag on the widest screen there is' : TITLES[ i % TITLES.length ];
		} );
		var html = path.join( tmp, 'mantel-' + k + '.html' );
		// The event page's hero as core prints it (core/class-event-pages.php): the scene holds the days and the contests.
		fs.writeFileSync( html, '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
			+ '<link rel="stylesheet" href="' + u( path.join( EVENTS, 'core', 'css', 'event.css' ) ) + '">'
			+ '<link rel="stylesheet" href="' + u( path.join( DIR, 'theme.css' ) ) + '"></head>'
			+ '<body class="fhe-theme-winter-lights fhe-ev-page"><main class="fhe-ev-main"><div class="fhe-ev fhe-ev--event" data-fhe-event="' + JSON.stringify( ev ).replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' ) + '">'
			+ '<header class="fhe-ev-panel fhe-ev-hero"><div class="fhe-ev-hero__text"><h1 class="fhe-ev-title">Winter Fun</h1></div>'
			+ '<div class="fhe-ev-scene"><div class="fhe-place" data-ht-place="days" data-ht-n="12"></div><div class="fhe-place" data-ht-place="contests" data-ht-n="' + k + '"></div></div></header>'
			+ '</div></main><script>window.FHETheme={"id":"winter-lights","places":' + JSON.stringify( m.places ) + ',"reduced":true};</script>'
			+ '<script src="' + u( path.join( DIR, 'theme.js' ) ) + '"></script></body></html>' );
		for ( var w = 0; w < widths.length; w++ ) {
			var ctx = await browser.newContext( { viewport: { width: widths[ w ].width, height: widths[ w ].height }, reducedMotion: 'reduce' } );
			var pg  = await ctx.newPage();
			await pg.route( '**/*', function ( route ) {
				if ( /^file:\/\//.test( route.request().url() ) ) {
					return route.continue();
				}
				outside++;
				return route.abort();
			} );
			await pg.goto( u( html ) );
			await pg.waitForTimeout( 60 );
			var r = await pg.evaluate( function () {
				function box( e ) {
					var b = e.getBoundingClientRect();
					return { l: b.left, t: b.top, r: b.right, b: b.bottom, w: b.width, h: b.height };
				}
				function over( a, b ) {
					return a.r > b.l + 0.5 && a.l < b.r - 0.5 && a.b > b.t + 0.5 && a.t < b.b - 0.5;
				}
				var fire  = document.querySelector( '.fhe-wl-mantel .fhe-wl-art--fireplace' );
				var tags  = Array.prototype.slice.call( document.querySelectorAll( '.fhe-wl-sock__tag' ) );
				var socks = Array.prototype.slice.call( document.querySelectorAll( '.fhe-wl-sock__art' ) );
				var bad   = [];
				if ( ! fire || ! tags.length ) {
					return { bad: [ 'no mantel' ] };
				}
				var f = box( fire );
				tags.forEach( function ( t, i ) {
					var b = box( t );
					if ( over( b, f ) ) {
						bad.push( 'tag ' + ( i + 1 ) + ' over the fireplace' );
					}
					tags.forEach( function ( o, j ) {
						if ( j > i && over( b, box( o ) ) ) {
							bad.push( 'tags ' + ( i + 1 ) + ' and ' + ( j + 1 ) + ' overlap' );
						}
					} );
					if ( Math.abs( b.w - box( tags[ 0 ] ).w ) > 1 || Math.abs( b.h - box( tags[ 0 ] ).h ) > 1 ) {
						bad.push( 'tag ' + ( i + 1 ) + ' is ' + Math.round( b.w ) + ' x ' + Math.round( b.h ) + ', tag 1 ' + Math.round( box( tags[ 0 ] ).w ) + ' x ' + Math.round( box( tags[ 0 ] ).h ) );
					}
					var ti = t.querySelector( '.fhe-wl-sock__title' );
					var cs = getComputedStyle( ti );
					var lh = parseFloat( cs.lineHeight ) || parseFloat( cs.fontSize ) * 1.3;
					var cut = ti.scrollWidth > ti.clientWidth + 1 || ti.scrollHeight > ti.clientHeight + 1;
					if ( ti.getBoundingClientRect().height > lh * 2.5 ) {
						bad.push( 'title ' + ( i + 1 ) + ' on more than two lines' );
					}
					if ( i > 0 && cut ) {
						bad.push( 'title ' + ( i + 1 ) + ' "' + ti.textContent + '" is cut (' + Math.round( ti.clientWidth ) + ' px wide)' );
					}
					if ( cut && 'ellipsis' !== cs.textOverflow ) {
						bad.push( 'title ' + ( i + 1 ) + ' cut without an ellipsis' );
					}
					var ln = t.querySelector( '.fhe-wl-sock__line' );
					if ( ! ln || ! ln.textContent || ln.getBoundingClientRect().height < 1 || ln.getBoundingClientRect().bottom > b.b + 0.5 ) {
						bad.push( 'tag ' + ( i + 1 ) + ' lost its third line' );
					}
					if ( 0 !== String( t.getAttribute( 'title' ) || '' ).indexOf( ti.textContent ) ) {
						bad.push( 'tag ' + ( i + 1 ) + ' has not its full title as title text' );
					}
					if ( b.r > document.documentElement.clientWidth + 0.5 || b.l < -0.5 ) {
						bad.push( 'tag ' + ( i + 1 ) + ' off the screen' );
					}
				} );
				socks.forEach( function ( s, i ) {
					var b = box( s );
					if ( b.b > f.b + 0.5 || b.t < f.t ) {
						bad.push( 'stocking ' + ( i + 1 ) + ' hangs outside the fireplace' );
					}
					socks.forEach( function ( o, j ) {
						if ( j > i && over( b, box( o ) ) ) {
							bad.push( 'stockings ' + ( i + 1 ) + ' and ' + ( j + 1 ) + ' overlap' );
						}
					} );
				} );
				var long = document.querySelector( '.fhe-wl-sock__tag[title^="Contest 1 with"] .fhe-wl-sock__title' );
				return {
					bad: bad,
					cut: !! long && ( long.scrollWidth > long.clientWidth + 1 || long.scrollHeight > long.clientHeight + 1 ),
					list: tags.every( function ( t ) { return Math.abs( box( t ).l - box( tags[ 0 ] ).l ) < 1; } ),
					sideways: document.documentElement.scrollWidth > document.documentElement.clientWidth
				};
			} );
			ok( 'Chromium mantel, ' + k + ' contests, ' + widths[ w ].label + ': tags clear of the fireplace, one size, every title of a real length whole (two lines at most), the third line kept, the full title as title text', 0 === r.bad.length, r.bad.slice( 0, 4 ).join( '; ' ) );
			if ( r.bad.length ) {
				await ctx.close();
				continue;
			}
			ok( 'Chromium mantel, ' + k + ' contests, ' + widths[ w ].label + ': only a title too long for two lines is cut with an ellipsis, no sideways scroll', r.cut && ! r.sideways );
			if ( widths[ w ].width < 600 ) {
				ok( 'Chromium mantel, ' + k + ' contests, ' + widths[ w ].label + ': the tags are a neat list (one under the other)', r.list );
			}
			await ctx.close();
		}
	}
	ok( 'Chromium mantel: no request left the machine (' + outside + ' blocked)', 0 === outside );
}

/* ---- real Chromium: the winner's name on the mantel tags ----------------- */
// The winner line takes up to two lines ("Winner:" then the name, or both on
// one line when they fit); only a name wider than a whole tag line by itself
// is cut with "…". Invented names of 9, 16, 24 and 40 characters, with and
// without spaces or underscores.
async function mantelWinnerChromium( browser, tmp, u, m ) {
	var outside = 0;
	var widths  = [ { width: 1280, height: 900, label: 'desktop' }, { width: 1000, height: 800, label: 'desktop 1000' }, { width: 390, height: 844, label: 'phone 390' } ];
	var NAMES   = [ 'DamselDee', 'TangTwinsForever', 'Blue Tang Lover2', 'SaltyReefDiver_from_Lake', 'Captain of the Kelp Deep', 'TheVeryPatientClownfishWatcherOfTheNorth', 'the_reef_keeper_who_never_sleeps_at_all1', 'A Quiet Hobbyist From Up North Who Waits' ];
	var TITLES  = [ 'Winter Photo', 'Weigh the Pile', 'Evening Feeding Frenzy', 'Thank-you draw (final)' ];
	var runs    = [];
	[ 2, 4, 5, 8 ].forEach( function ( k ) {
		for ( var s = 0; s < NAMES.length; s += k > 2 ? 3 : 2 ) {
			runs.push( { k: k, from: s } );
		}
	} );
	for ( var r0 = 0; r0 < runs.length; r0++ ) {
		var k  = runs[ r0 ].k;
		var ev = eventWith( k );
		ev.contests.forEach( function ( c, i ) {
			c.title = TITLES[ i % TITLES.length ];
			// The last contest is on now, the one before it to come; the rest have a winner.
			if ( i === k - 1 ) {
				c.state   = 'open';
				c.winners = [];
			} else if ( i === k - 2 && k > 2 ) {
				c.state   = 'upcoming';
				c.winners = [];
				c.from    = 7;
				c.to      = 9;
			} else {
				c.state   = 'decided';
				c.winners = [ NAMES[ ( runs[ r0 ].from + i ) % NAMES.length ] ];
			}
		} );
		var html = path.join( tmp, 'mantel-winner-' + r0 + '.html' );
		fs.writeFileSync( html, '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
			+ '<link rel="stylesheet" href="' + u( path.join( EVENTS, 'core', 'css', 'event.css' ) ) + '">'
			+ '<link rel="stylesheet" href="' + u( path.join( DIR, 'theme.css' ) ) + '"></head>'
			+ '<body class="fhe-theme-winter-lights fhe-ev-page"><main class="fhe-ev-main"><div class="fhe-ev fhe-ev--event" data-fhe-event="' + JSON.stringify( ev ).replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' ) + '">'
			+ '<header class="fhe-ev-panel fhe-ev-hero"><div class="fhe-ev-hero__text"><h1 class="fhe-ev-title">Winter Fun</h1></div>'
			+ '<div class="fhe-ev-scene"><div class="fhe-place" data-ht-place="days" data-ht-n="12"></div><div class="fhe-place" data-ht-place="contests" data-ht-n="' + k + '"></div></div></header>'
			+ '</div></main><script>window.FHETheme={"id":"winter-lights","places":' + JSON.stringify( m.places ) + ',"reduced":true};</script>'
			+ '<script src="' + u( path.join( DIR, 'theme.js' ) ) + '"></script></body></html>' );
		for ( var w = 0; w < widths.length; w++ ) {
			var ctx = await browser.newContext( { viewport: { width: widths[ w ].width, height: widths[ w ].height }, reducedMotion: 'reduce' } );
			var pg  = await ctx.newPage();
			await pg.route( '**/*', function ( route ) {
				if ( /^file:\/\//.test( route.request().url() ) ) {
					return route.continue();
				}
				outside++;
				return route.abort();
			} );
			await pg.goto( u( html ) );
			await pg.waitForTimeout( 60 );
			var r = await pg.evaluate( function ( contests ) {
				function box( e ) {
					var b = e.getBoundingClientRect();
					return { l: b.left, t: b.top, r: b.right, b: b.bottom, w: b.width, h: b.height };
				}
				function over( a, b ) {
					return a.r > b.l + 0.5 && a.l < b.r - 0.5 && a.b > b.t + 0.5 && a.t < b.b - 0.5;
				}
				// How wide a text is on one line, in the winner line's own font.
				function natural( ln, s ) {
					var p = document.createElement( 'span' );
					var c = getComputedStyle( ln );
					p.style.cssText = 'position:absolute;left:-9999px;top:0;white-space:nowrap;font:' + c.font + ';letter-spacing:' + c.letterSpacing;
					p.textContent = s;
					document.body.appendChild( p );
					var x = p.getBoundingClientRect().width;
					p.remove();
					return x;
				}
				// Every element of the line that hides some of its text.
				function cuts( ln ) {
					var out = [];
					[ ln ].concat( Array.prototype.slice.call( ln.querySelectorAll( '*' ) ) ).forEach( function ( e ) {
						if ( e.scrollWidth > e.clientWidth + 1 || e.scrollHeight > e.clientHeight + 1 ) {
							out.push( e );
						}
					} );
					return out;
				}
				var phone = document.documentElement.clientWidth < 600;
				var fire  = document.querySelector( '.fhe-wl-mantel .fhe-wl-art--fireplace' );
				var scene = document.querySelector( '.fhe-ev-scene' );
				var tags  = Array.prototype.slice.call( document.querySelectorAll( '.fhe-wl-sock__tag' ) );
				var bad   = [];
				var seen  = { whole: 0, cut: 0, one: 0 };
				if ( ! fire || tags.length !== contests.length ) {
					return { bad: [ 'no mantel' ], seen: seen };
				}
				var f  = box( fire );
				var sc = box( scene );
				tags.forEach( function ( t, i ) {
					var c  = contests[ i ];
					var b  = box( t );
					var ln = t.querySelector( '.fhe-wl-sock__line' );
					var ti = t.querySelector( '.fhe-wl-sock__title' );
					if ( over( b, f ) ) {
						bad.push( 'tag ' + ( i + 1 ) + ' over the fireplace' );
					}
					tags.forEach( function ( o, j ) {
						if ( j > i && over( b, box( o ) ) ) {
							bad.push( 'tags ' + ( i + 1 ) + ' and ' + ( j + 1 ) + ' overlap' );
						}
					} );
					if ( Math.abs( b.w - box( tags[ 0 ] ).w ) > 1 || Math.abs( b.h - box( tags[ 0 ] ).h ) > 1 ) {
						bad.push( 'tag ' + ( i + 1 ) + ' is ' + Math.round( b.w ) + ' x ' + Math.round( b.h ) + ', tag 1 ' + Math.round( box( tags[ 0 ] ).w ) + ' x ' + Math.round( box( tags[ 0 ] ).h ) );
					}
					if ( b.l < sc.l - 0.5 || b.r > sc.r + 0.5 || b.b > sc.b + 0.5 ) {
						bad.push( 'tag ' + ( i + 1 ) + ' outside the scene' );
					}
					if ( ti.scrollWidth > ti.clientWidth + 1 || ti.scrollHeight > ti.clientHeight + 1 ) {
						bad.push( 'title ' + ( i + 1 ) + ' "' + ti.textContent + '" is cut (' + ti.scrollWidth + ' x ' + ti.scrollHeight + ' in ' + ti.clientWidth + ' x ' + ti.clientHeight + ')' );
					}
					if ( ! ln || box( ln ).b > b.b + 0.5 || box( ln ).h < 1 ) {
						bad.push( 'tag ' + ( i + 1 ) + ' lost its last line' );
						return;
					}
					var cl = getComputedStyle( ln );
					var lh = parseFloat( cl.lineHeight ) || parseFloat( cl.fontSize ) * 1.3;
					if ( 'decided' !== c.state ) {
						var want = 'open' === c.state ? 'On now' : 'Days 7 to 9';
						if ( ln.textContent !== want || box( ln ).h > lh * 1.5 || cuts( ln ).length ) {
							bad.push( 'tag ' + ( i + 1 ) + ' says "' + ln.textContent + '" (' + Math.round( box( ln ).h ) + ' px high), not "' + want + '" on one line' );
						}
						return;
					}
					var name  = c.winners[ 0 ];
					var label = 'Winner:';
					if ( ln.textContent.replace( /\s+/g, ' ' ).trim() !== label + ' ' + name ) {
						bad.push( 'tag ' + ( i + 1 ) + ' says "' + ln.textContent + '"' );
					}
					if ( String( t.getAttribute( 'title' ) || '' ).indexOf( label + ' ' + name ) < 0 ) {
						bad.push( 'tag ' + ( i + 1 ) + ' has not "' + label + ' ' + name + '" in its title text' );
					}
					// A whole tag line: the tag's inside, less the number on a phone.
					var cs   = getComputedStyle( t );
					var room = t.clientWidth - parseFloat( cs.paddingLeft ) - parseFloat( cs.paddingRight );
					if ( phone ) {
						room = b.r - parseFloat( cs.paddingRight ) - parseFloat( cs.borderRightWidth ) - box( t.querySelector( '.fhe-wl-sock__n' ) ).r - parseFloat( cs.columnGap || 0 );
					}
					var nw   = natural( ln, name );
					var both = natural( ln, label + ' ' + name );
					var cut  = cuts( ln );
					var hgt  = box( ln ).h;

					if ( hgt > lh * 2.5 ) {
						bad.push( 'winner line ' + ( i + 1 ) + ' on more than two lines' );
					}
					if ( Math.abs( nw - room ) < 1 ) {
						return; // on the edge: either is right
					}
					if ( nw < room ) {
						seen.whole++;
						if ( cut.length ) {
							bad.push( 'winner ' + ( i + 1 ) + ' "' + name + '" is cut (' + Math.round( nw ) + ' px of name, ' + Math.round( room ) + ' px of tag line)' );
						}
						if ( both < room - 1 ) {
							seen.one++;
							if ( hgt > lh * 1.5 ) {
								bad.push( 'winner line ' + ( i + 1 ) + ' "' + label + ' ' + name + '" fits one line but takes two' );
							}
						}
					} else {
						seen.cut++;
						if ( ! cut.length ) {
							bad.push( 'winner ' + ( i + 1 ) + ' "' + name + '" wider than the tag but not cut' );
						}
						cut.forEach( function ( e ) {
							if ( 'ellipsis' !== getComputedStyle( e ).textOverflow || e.textContent.indexOf( label ) >= 0 ) {
								bad.push( 'winner ' + ( i + 1 ) + ' cut without an ellipsis on the name alone' );
							}
						} );
					}
				} );
				return { bad: bad, seen: seen, sideways: document.documentElement.scrollWidth > document.documentElement.clientWidth };
			}, ev.contests );
			var names = ev.contests.filter( function ( c ) { return 'decided' === c.state; } ).map( function ( c ) { return c.winners[ 0 ].length; } ).join( '/' );
			ok( 'Chromium mantel winners, ' + k + ' contests, ' + widths[ w ].label + ', names of ' + names + ' characters: the name whole on up to two lines (only one wider than a tag line cut with "…"), "On now" / "Days 7 to 9" as they were, tags one size, clear of the fire and of each other, inside the scene', 0 === r.bad.length && ! r.sideways, r.bad.slice( 0, 4 ).join( '; ' ) + ( r.sideways ? '; sideways scroll' : '' ) );
			runs[ r0 ][ widths[ w ].label ] = r.seen;
			await ctx.close();
		}
	}
	// The cases above must hold names that fit whole, names that fit with "Winner:" on one line, and names cut.
	var tally = { whole: 0, cut: 0, one: 0 };
	runs.forEach( function ( x ) {
		widths.forEach( function ( wd ) {
			var s = x[ wd.label ] || {};
			tally.whole += s.whole || 0;
			tally.cut   += s.cut || 0;
			tally.one   += s.one || 0;
		} );
	} );
	ok( 'Chromium mantel winners: the cases hold whole names (' + tally.whole + '), names beside "Winner:" (' + tally.one + ') and names too wide for a tag (' + tally.cut + ')', tally.whole > 10 && tally.cut > 2 && tally.one > 2 );
	ok( 'Chromium mantel winners: no request left the machine (' + outside + ' blocked)', 0 === outside );
}

/* ---- real Chromium: the corner hat in front of the Lobby Board ----------- */
// The board as the Lobby Board draws it while it calls the winner (lights
// down: the veil over the board, the rays, the confetti layer, the plate).
// The hat is in front when raising it to the very top of the card changes
// no pixel, and whole when letting the card overflow changes no pixel.
async function cornerHatChromium( browser, tmp, u, m ) {
	var outside = 0;
	var html    = path.join( tmp, 'corner-hat.html' );
	fs.writeFileSync( html, '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
		+ '<link rel="stylesheet" href="' + u( path.join( EVENTS, 'core', 'css', 'event.css' ) ) + '">'
		+ '<link rel="stylesheet" href="' + u( path.join( EVENTS, 'core', 'css', 'stage.css' ) ) + '">'
		+ '<link rel="stylesheet" href="' + u( path.join( EVENTS, 'styles', 'lobby-board', 'style.css' ) ) + '">'
		+ '<link rel="stylesheet" href="' + u( path.join( DIR, 'theme.css' ) ) + '">'
		+ '<link rel="stylesheet" href="' + u( path.join( DIR, 'dress', 'lobby-board.css' ) ) + '">'
		+ '<style>*,*::before,*::after{animation:none!important;transition:none!important}</style></head>'
		+ '<body class="fhe-theme-winter-lights fhe-ev-page"><main class="fhe-ev-main"><div class="fhe-ev fhe-ev--contest">'
		+ '<section class="fhe-stage" id="watch"><div class="fhe-place" data-ht-place="stage-frame"></div><div class="fhe-stage__card" data-ht-keepout><div class="fhe-place" data-ht-place="card-corner"></div>'
		+ '<div class="fhe-stage__show fhe-style-lobby-board"><div class="fhe-lobby is-running is-dark is-calling"><div class="fhe-lobby__rays"></div><div class="fhe-lobby__veil"></div>'
		+ '<div class="fhe-lobby__head"><p class="fhe-lobby__eyebrow">Thank-you draw</p><p class="fhe-lobby__title">And the winner is</p><p class="fhe-lobby__status">The winner: KelpBo.</p></div>'
		+ '<ol class="fhe-lobby__plates"><li class="fhe-lobby__plate is-calling is-landed is-lit"><span class="fhe-lobby__plateno">The winner</span><span data-fhe-landed>KelpBo the Great</span></li></ol>'
		+ '<div class="fhe-lobby__boardwrap"><p class="fhe-lobby__boardhead">Every entry, a key on the board</p></div><canvas class="fhe-lobby__confetti"></canvas></div></div></div>'
		+ '<p class="fhe-stage__status">Drawn on 01-10-31.</p><div class="fhe-stage__bar" data-ht-keepout><button class="fhe-btn">Watch the reveal again</button> <button class="fhe-btn">Skip to the winner</button></div></section>'
		+ '</div></main><script>window.FHETheme={"id":"winter-lights","places":' + JSON.stringify( m.places ) + ',"reduced":true};</script>'
		+ '<script src="' + u( path.join( DIR, 'theme.js' ) ) + '"></script></body></html>' );
	var sizes = [ { width: 1280, height: 900, label: 'desktop' }, { width: 390, height: 844, label: 'phone 390' } ];
	for ( var s = 0; s < sizes.length; s++ ) {
		var ctx = await browser.newContext( { viewport: { width: sizes[ s ].width, height: sizes[ s ].height }, deviceScaleFactor: 2 } );
		var pg  = await ctx.newPage();
		await pg.route( '**/*', function ( route ) {
			if ( /^file:\/\//.test( route.request().url() ) ) {
				return route.continue();
			}
			outside++;
			return route.abort();
		} );
		await pg.goto( u( html ) );
		await pg.waitForTimeout( 150 );
		var g = await pg.evaluate( function () {
			var hat  = document.querySelector( '.fhe-stage__card .fhe-wl-hat' );
			var card = document.querySelector( '.fhe-stage__card' );
			if ( ! hat || ! card ) {
				return { err: 'no hat on the card' };
			}
			var h = hat.getBoundingClientRect();
			function over( a ) {
				return a.width > 0.5 && a.right > h.left && a.left < h.right && a.bottom > h.top && a.top < h.bottom;
			}
			var hit = [];
			var w   = document.createTreeWalker( card, NodeFilter.SHOW_TEXT );
			var t;
			while ( ( t = w.nextNode() ) ) {
				var rg = document.createRange();
				rg.selectNodeContents( t );
				Array.prototype.forEach.call( rg.getClientRects(), function ( q ) {
					if ( t.data.trim() && over( q ) ) {
						hit.push( '"' + t.data.trim().slice( 0, 24 ) + '"' );
					}
				} );
			}
			document.querySelectorAll( '.fhe-lobby__plate, .fhe-stage__bar button' ).forEach( function ( b ) {
				if ( over( b.getBoundingClientRect() ) ) {
					hit.push( b.className || b.tagName );
				}
			} );
			var veil = document.querySelector( '.fhe-lobby__veil' );
			return {
				box: { x: Math.max( 0, h.left - 6 ), y: Math.max( 0, h.top - 6 ), width: h.width + 12, height: h.height + 12 },
				hit: hit,
				veil: parseFloat( getComputedStyle( veil ).opacity ),
				onBoard: over( document.querySelector( '.fhe-lobby' ).getBoundingClientRect() )
			};
		} );
		if ( g.err ) {
			ok( 'Chromium corner hat, ' + sizes[ s ].label, false, g.err );
			await ctx.close();
			continue;
		}
		var asIs = await pg.screenshot( { clip: g.box } );
		var top  = await pg.addStyleTag( { content: '.fhe-stage__card > .fhe-place[data-ht-place="card-corner"]{z-index:2147483647!important}' } );
		var atTop = await pg.screenshot( { clip: g.box } );
		await top.evaluate( function ( e ) { e.remove(); } );
		await pg.addStyleTag( { content: '.fhe-stage__card{overflow:visible!important}' } );
		var free = await pg.screenshot( { clip: g.box } );
		ok( 'Chromium corner hat, ' + sizes[ s ].label + ': the hat sits on the Lobby Board\'s corner with the lights down (veil ' + g.veil + ')', g.onBoard && g.veil > 0.9 );
		var moved = await pixelsApart( pg, asIs, [ atTop, free ] );
		ok( 'Chromium corner hat, ' + sizes[ s ].label + ': in front of the board (raised to the top of the card, not one pixel changes)', 0 === moved[ 0 ], moved[ 0 ] + ' pixels changed' );
		ok( 'Chromium corner hat, ' + sizes[ s ].label + ': the whole hat shows (the card cuts none of it off)', 0 === moved[ 1 ], moved[ 1 ] + ' pixels changed' );
		ok( 'Chromium corner hat, ' + sizes[ s ].label + ': covers no letter, plate or button', 0 === g.hit.length, g.hit.join( ', ' ) );
		await ctx.close();
	}
	ok( 'Chromium corner hat: no request left the machine (' + outside + ' blocked)', 0 === outside );
}

// How many pixels of each picture differ from the first by more than 8 in a
// channel (the compositor may round a colour by 1 when a layer is raised).
async function pixelsApart( pg, first, others ) {
	return pg.evaluate( async function ( a ) {
		function load( b64 ) {
			var img = new Image();
			img.src = 'data:image/png;base64,' + b64;
			return img.decode().then( function () {
				var cv = document.createElement( 'canvas' );
				cv.width = img.width;
				cv.height = img.height;
				var cx = cv.getContext( '2d' );
				cx.drawImage( img, 0, 0 );
				return cx.getImageData( 0, 0, img.width, img.height ).data;
			} );
		}
		var base = await load( a.first );
		var out  = [];
		for ( var k = 0; k < a.others.length; k++ ) {
			var d = await load( a.others[ k ] );
			var n = d.length === base.length ? 0 : -1;
			for ( var i = 0; n >= 0 && i < d.length; i += 4 ) {
				if ( Math.abs( d[ i ] - base[ i ] ) > 8 || Math.abs( d[ i + 1 ] - base[ i + 1 ] ) > 8 || Math.abs( d[ i + 2 ] - base[ i + 2 ] ) > 8 ) {
					n++;
				}
			}
			out.push( n );
		}
		return out;
	}, { first: first.toString( 'base64' ), others: others.map( function ( b ) { return b.toString( 'base64' ); } ) } );
}

main().catch( function ( e ) {
	console.log( '  FAIL the test itself threw: ' + ( e && e.stack ? e.stack : e ) );
	process.exit( 1 );
} );
