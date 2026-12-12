/**
 * Not a test: the owner's real screen (printed by PHP with the test stubs)
 * turned into elements of tests/dom-stub.js, so a kind's admin script is
 * tested against the markup the screen really prints, not hand-made
 * markup.
 *
 *   var html = require( './html.js' );
 *   var page = html.screen( 'seed-site' );   // php tests/screen.php seed-site
 *   html.build( dom.document, dom.document.body, page );
 *
 * A small reader for the screen's own well-formed HTML: tags, attributes,
 * text, comments, void elements and raw text (script, style, textarea).
 * Inputs and textareas get .value / .defaultValue, radios and boxes
 * .checked, from the markup.
 */
'use strict';

var path  = require( 'path' );
var child = require( 'child_process' );

var VOID = { area: 1, base: 1, br: 1, col: 1, embed: 1, hr: 1, img: 1, input: 1, link: 1, meta: 1, source: 1, track: 1, wbr: 1 };
var RAW  = { script: 1, style: 1, textarea: 1 };

function decode( s ) {
	return String( s ).replace( /&(#x[0-9a-f]+|#\d+|amp|lt|gt|quot|apos|nbsp);/gi, function ( m, e ) {
		var l = e.toLowerCase();
		if ( 'amp' === l ) { return '&'; }
		if ( 'lt' === l ) { return '<'; }
		if ( 'gt' === l ) { return '>'; }
		if ( 'quot' === l ) { return '"'; }
		if ( 'apos' === l ) { return '\''; }
		if ( 'nbsp' === l ) { return ' '; }
		return String.fromCodePoint( '#x' === l.slice( 0, 2 ) ? parseInt( l.slice( 2 ), 16 ) : parseInt( l.slice( 1 ), 10 ) );
	} );
}

function attrs( text ) {
	var out = [];
	var re  = /([^\s=\/>]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?/g;
	var m;
	while ( ( m = re.exec( text ) ) ) {
		out.push( [ m[ 1 ].toLowerCase(), decode( undefined !== m[ 2 ] ? m[ 2 ] : undefined !== m[ 3 ] ? m[ 3 ] : undefined !== m[ 4 ] ? m[ 4 ] : '' ) ] );
	}
	return out;
}

/**
 * Build the markup into `parent` (dom-stub elements of `doc`).
 *
 * @param {Object} doc    dom-stub document.
 * @param {Object} parent Where the nodes go.
 * @param {string} src    The HTML.
 */
function build( doc, parent, src ) {
	var stack = [ parent ];
	var re    = /<!--[\s\S]*?-->|<!doctype[^>]*>|<\/([a-zA-Z][\w-]*)\s*>|<([a-zA-Z][\w-]*)((?:\s+[^\s=\/>]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?)*)\s*\/?>|([^<]+|<)/gi;
	var m;
	while ( ( m = re.exec( src ) ) ) {
		var top = stack[ stack.length - 1 ];
		if ( m[ 1 ] ) {
			var name = m[ 1 ].toLowerCase();
			for ( var i = stack.length - 1; i > 0; i-- ) {
				if ( stack[ i ].tagName.toLowerCase() === name ) {
					stack.length = i;
					break;
				}
			}
		} else if ( m[ 2 ] ) {
			var tag = m[ 2 ].toLowerCase();
			var el  = doc.createElement( tag );
			attrs( m[ 3 ] || '' ).forEach( function ( a ) {
				el.setAttribute( a[ 0 ], a[ 1 ] );
			} );
			top.appendChild( el );
			if ( 'input' === tag ) {
				el.value        = el.getAttribute( 'value' ) || '';
				el.defaultValue = el.value;
				el.checked      = el.hasAttribute( 'checked' );
			}
			if ( RAW[ tag ] ) {
				var end  = src.toLowerCase().indexOf( '</' + tag, re.lastIndex );
				var body = src.slice( re.lastIndex, end < 0 ? src.length : end );
				re.lastIndex = end < 0 ? src.length : src.indexOf( '>', end ) + 1;
				var text = 'textarea' === tag ? decode( body.replace( /^\n/, '' ) ) : body;
				el.appendChild( doc.createTextNode( text ) );
				if ( 'textarea' === tag ) {
					el.value        = text;
					el.defaultValue = text;
				}
			} else if ( ! VOID[ tag ] ) {
				stack.push( el );
			}
		} else if ( m[ 4 ] ) {
			top.appendChild( doc.createTextNode( decode( m[ 4 ] ) ) );
		}
	}
}

/**
 * The screen of a scenario, printed by tests/screen.php in a PHP process.
 *
 * @param {string} scenario The scenario name.
 * @return {string} HTML.
 */
function screen( scenario ) {
	var root = path.join( __dirname, '..', '..', '..', '..', '..', '..' );
	var r    = child.spawnSync( process.env.PHP || 'php', [ path.join( __dirname, 'screen.php' ), scenario ], { cwd: root, encoding: 'utf8' } );
	if ( r.error || 0 !== r.status ) {
		throw new Error( 'php tests/screen.php ' + scenario + ' failed: ' + ( r.error ? r.error.message : r.stdout + r.stderr ) );
	}
	return r.stdout;
}

module.exports = { build: build, screen: screen, decode: decode };
