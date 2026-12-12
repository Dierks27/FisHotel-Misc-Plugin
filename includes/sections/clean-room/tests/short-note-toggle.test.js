/**
 * A short note's head (Admin::short_html(): a Board card's red line, the
 * Fish groups row's red line and grey note) — the page's own click
 * handler, run against a tiny stand-in for jQuery: the first click (a
 * tap, Enter or Space on the button) opens the rest under the head, the
 * second closes it again, the third opens it once more; aria-expanded
 * and the hidden part always agree.
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/short-note-toggle.test.js
 */
'use strict';

var path = require( 'path' );
var fs   = require( 'fs' );
var vm   = require( 'vm' );

var checks   = 0;
var failures = 0;
function check( label, ok ) {
	checks++;
	if ( ! ok ) {
		failures++;
	}
	console.log( ( ok ? '  ok   ' : '  FAIL ' ) + label );
}

// The elements of one short note.
var head = { attrs: { 'aria-expanded': 'false' }, props: {} };
var more = { attrs: {}, props: { hidden: true } };

var handlers = {};

/** A permissive stand-in: every method a page sets up with returns itself. */
function wrap( el ) {
	var w = {
		on: function ( events, selector, fn ) {
			if ( 'string' === typeof selector && 'function' === typeof fn ) {
				String( events ).split( ' ' ).forEach( function ( ev ) {
					handlers[ ev + ' ' + selector ] = fn;
				} );
			}
			return w;
		},
		attr: function ( name, value ) {
			if ( undefined === value ) {
				return el && el.attrs ? el.attrs[ name ] : undefined;
			}
			if ( el && el.attrs ) {
				el.attrs[ name ] = String( value );
			}
			return w;
		},
		prop: function ( name, value ) {
			if ( undefined === value ) {
				return el && el.props ? el.props[ name ] : undefined;
			}
			if ( el && el.props ) {
				el.props[ name ] = value;
			}
			return w;
		},
		siblings: function ( selector ) {
			return el === head && '.fh-cr-short__more' === selector ? wrap( more ) : wrap( null );
		}
	};
	return new Proxy( w, {
		get: function ( target, key ) {
			if ( key in target ) {
				return target[ key ];
			}
			return function () {
				return wrap( null );
			};
		}
	} );
}

function $( x ) {
	if ( 'function' === typeof x ) {
		return wrap( null ); // document ready: not run here.
	}
	return wrap( x === 'HEAD' ? head : null );
}
$.trim = function ( s ) {
	return String( s ).trim();
};

var src     = fs.readFileSync( path.join( __dirname, '..', 'js', 'clean-room-admin.js' ), 'utf8' );
var sandbox = { jQuery: $, window: undefined, console: console, document: {} };
sandbox.globalThis = sandbox;
vm.createContext( sandbox );
vm.runInContext( src, sandbox );

var click = handlers[ 'click .fh-cr-short__head' ];
check( 'the page listens for a click (a tap, Enter or Space) on a short note\'s head', 'function' === typeof click );

function press() {
	click.call( 'HEAD', { preventDefault: function () {}, target: 'HEAD' } );
}

// `this` is the head: the handler wraps it with $(this).
if ( 'function' === typeof click ) {
	press();
	check( 'first press: open — aria-expanded "true", the rest shown', 'true' === head.attrs[ 'aria-expanded' ] && false === more.props.hidden );
	press();
	check( 'second press: closed again — aria-expanded "false", the rest hidden', 'false' === head.attrs[ 'aria-expanded' ] && true === more.props.hidden );
	press();
	check( 'third press: open once more', 'true' === head.attrs[ 'aria-expanded' ] && false === more.props.hidden );
}

console.log( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' );
process.exit( failures ? 1 : 0 );
