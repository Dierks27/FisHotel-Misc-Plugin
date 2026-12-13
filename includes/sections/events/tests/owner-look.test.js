/**
 * The owner's Events screens, measured in Chromium (0.46.33): every piece
 * of text shown on every owner screen reads at 4.5 : 1 or more against
 * the colour really behind it — with the Dark admin section's style sheet
 * loaded (body.fh-dark-admin) and without it, at 1280 and at 390 px — and
 * no screen is wider than a 390 px phone.
 *
 * The screens are the real markup owner-look-test.php collects (every
 * way of picking a winner in every state, refusals, messages, the Games
 * and drawings tab, the empty list, New event, the stand-down notice),
 * dumped with FHE_LOOK_DUMP. They are drawn the way wp-admin draws them:
 * WordPress's own admin style sheets first (read from a WordPress copy:
 * FHE_WP_DIR=/path/to/wordpress), then the plugin's admin-style.css, the
 * two Events admin style sheets, then (dark on) dark-admin.css — the order
 * WordPress prints them in (Dark admin enqueues at priority 100). No
 * request leaves the page.
 *
 * Says SKIPPED (and passes) where Playwright or a WordPress copy is not
 * there, as in CI; run it by hand:
 *   FHE_WP_DIR=/path/to/wordpress node includes/sections/events/tests/owner-look.test.js
 */
'use strict';

const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const { spawnSync } = require( 'child_process' );

let chromium;
try {
	chromium = require( 'playwright' ).chromium;
} catch ( e ) {
	console.log( 'SKIPPED: Playwright is not installed here.' );
	process.exit( 0 );
}
const WP = process.env.FHE_WP_DIR || '';
if ( ! WP || ! fs.existsSync( path.join( WP, 'wp-admin/css/common.css' ) ) ) {
	console.log( 'SKIPPED: set FHE_WP_DIR to a WordPress copy (its wp-admin/css is read).' );
	process.exit( 0 );
}

const ROOT = path.resolve( __dirname, '../../../..' );
const read = ( p ) => fs.readFileSync( p, 'utf8' );
const WP_CSS = [
	'wp-includes/css/dashicons.css',
	'wp-includes/css/buttons.css',
	'wp-admin/css/common.css',
	'wp-admin/css/forms.css',
	'wp-admin/css/admin-menu.css',
	'wp-admin/css/list-tables.css',
	'wp-admin/css/edit.css',
].map( ( p ) => read( path.join( WP, p ) ) ).join( '\n' );
const OURS = [
	'admin/css/admin-style.css',
	'includes/sections/events/css/events-admin.css',
	'includes/sections/events/core/css/event-admin.css',
].map( ( p ) => read( path.join( ROOT, p ) ) ).join( '\n' );
const DARK = read( path.join( ROOT, 'includes/sections/dark-admin/css/dark-admin.css' ) );

const dump = path.join( os.tmpdir(), 'fhe-look-' + process.pid + '.json' );
spawnSync( 'php', [ path.join( __dirname, 'owner-look-test.php' ) ], { env: Object.assign( {}, process.env, { FHE_LOOK_DUMP: dump } ), stdio: 'ignore' } ); // Its own checks may fail: the screens are written first.
const screens = JSON.parse( read( dump ) );
fs.unlinkSync( dump );

function page( html, dark ) {
	return '<!doctype html><html><head><meta charset="utf-8"><style>' + WP_CSS + '</style><style>' + OURS + '</style>' +
		( dark ? '<style>' + DARK + '</style>' : '' ) +
		'</head><body class="wp-admin wp-core-ui js fishotel-tools_page_fishotel-misc-events' + ( dark ? ' fh-dark-admin' : '' ) + '">' +
		'<div id="wpwrap"><div id="wpcontent"><div id="wpbody" role="main"><div id="wpbody-content">' + html + '</div></div></div></div></body></html>';
}

/* In the page: every shown text against the colour behind it. */
function measure() {
	function rgba( s ) {
		const m = String( s ).match( /rgba?\(([^)]+)\)/ );
		if ( ! m ) {
			return null;
		}
		const p = m[ 1 ].split( /[ ,/]+/ ).filter( Boolean ).map( Number );
		return [ p[ 0 ], p[ 1 ], p[ 2 ], p.length > 3 ? p[ 3 ] : 1 ];
	}
	function over( top, under ) {
		const a = top[ 3 ];
		return [ 0, 1, 2 ].map( ( i ) => top[ i ] * a + under[ i ] * ( 1 - a ) ).concat( 1 );
	}
	function lum( c ) {
		const v = c.slice( 0, 3 ).map( ( x ) => {
			x /= 255;
			return x <= 0.03928 ? x / 12.92 : Math.pow( ( x + 0.055 ) / 1.055, 2.4 );
		} );
		return 0.2126 * v[ 0 ] + 0.7152 * v[ 1 ] + 0.0722 * v[ 2 ];
	}
	function behind( el ) {
		const chain = [];
		for ( let n = el; n && 1 === n.nodeType; n = n.parentElement ) {
			chain.unshift( n );
		}
		let bg = [ 255, 255, 255, 1 ];
		for ( const n of chain ) {
			const c = rgba( getComputedStyle( n ).backgroundColor );
			if ( c && c[ 3 ] > 0 ) {
				bg = over( c, bg );
			}
		}
		return bg;
	}
	function opacity( el ) {
		let o = 1;
		for ( let n = el; n && 1 === n.nodeType; n = n.parentElement ) {
			o *= Number( getComputedStyle( n ).opacity );
		}
		return o;
	}
	document.querySelectorAll( 'details' ).forEach( ( d ) => {
		d.open = true;
	} );
	const out = [];
	const els = document.querySelectorAll( '#wpbody-content *' );
	for ( const el of els ) {
		const field = /^(INPUT|TEXTAREA|SELECT)$/.test( el.tagName ) && ! /^(hidden|checkbox|radio|submit)$/.test( el.type || '' );
		const own = Array.prototype.some.call( el.childNodes, ( n ) => 3 === n.nodeType && n.textContent.trim() );
		if ( ! own && ! ( field && ( el.value || '' ).trim() ) ) {
			continue;
		}
		const r = el.getBoundingClientRect();
		const cs = getComputedStyle( el );
		if ( r.width < 1 || r.height < 1 || 'hidden' === cs.visibility || el.closest( '[hidden], .screen-reader-text' ) ) {
			continue;
		}
		const bg = behind( el );
		let fg = rgba( cs.color );
		fg = over( [ fg[ 0 ], fg[ 1 ], fg[ 2 ], fg[ 3 ] * opacity( el ) ], bg );
		const l1 = lum( fg );
		const l2 = lum( bg );
		const ratio = ( Math.max( l1, l2 ) + 0.05 ) / ( Math.min( l1, l2 ) + 0.05 );
		const text = field ? ( el.value || '' ) : Array.prototype.filter.call( el.childNodes, ( n ) => 3 === n.nodeType ).map( ( n ) => n.textContent ).join( '' );
		out.push( { ratio: Math.round( ratio * 100 ) / 100, tag: el.tagName.toLowerCase(), cls: String( el.className || '' ).slice( 0, 60 ), text: text.trim().replace( /\s+/g, ' ' ).slice( 0, 50 ), fg: cs.color, bg: 'rgb(' + bg.slice( 0, 3 ).map( Math.round ).join( ',' ) + ')' } );
	}
	const wide = document.documentElement.scrollWidth > window.innerWidth + 1;
	return { items: out, wide: wide, width: document.documentElement.scrollWidth };
}

( async () => {
	const browser = await chromium.launch();
	let failures = 0;
	let checks = 0;
	let measured = 0;
	let lowest = 99;
	for ( const dark of [ true, false ] ) {
		for ( const width of [ 1280, 390 ] ) {
			const ctx = await browser.newContext( { viewport: { width: width, height: 900 } } );
			await ctx.route( '**/*', ( r ) => r.abort() );
			const p = await ctx.newPage();
			const bad = [];
			let wide = 0;
			for ( const s of screens ) {
				await p.setContent( page( s.html, dark ), { waitUntil: 'domcontentloaded' } );
				const m = await p.evaluate( measure );
				measured += m.items.length;
				for ( const it of m.items ) {
					lowest = Math.min( lowest, it.ratio );
					if ( it.ratio < 4.5 ) {
						bad.push( s.test + ' ' + new URLSearchParams( s.get ).toString() + ': ' + it.ratio + ' : 1 <' + it.tag + ' class="' + it.cls + '"> "' + it.text + '" ' + it.fg + ' on ' + it.bg );
					}
				}
				if ( 390 === width && m.wide ) {
					wide++;
				}
			}
			const label = ( dark ? 'Dark admin on' : 'Dark admin off' ) + ', ' + width + ' px, ' + screens.length + ' screens';
			checks++;
			if ( bad.length ) {
				failures++;
				console.log( '  FAIL ' + label + ': ' + bad.length + ' texts under 4.5 : 1' );
				[ ...new Set( bad ) ].slice( 0, 15 ).forEach( ( b ) => console.log( '       ' + b ) );
			} else {
				console.log( '  ok   ' + label + ': every text 4.5 : 1 or more' );
			}
			if ( 390 === width ) {
				checks++;
				if ( wide ) {
					failures++;
					console.log( '  FAIL ' + label + ': ' + wide + ' screen(s) wider than the phone (the page scrolls sideways)' );
				} else {
					console.log( '  ok   ' + label + ': no screen wider than the phone' );
				}
			}
			await ctx.close();
		}
	}
	await browser.close();
	console.log( '\n' + measured + ' texts measured; the lowest ' + lowest + ' : 1' );
	console.log( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' );
	process.exit( failures ? 1 : 0 );
} )().catch( ( e ) => {
	console.log( 'FAIL ' + e.stack );
	process.exit( 1 );
} );
