/**
 * The schedule editor of Settings with its real script (0.46.41): what is
 * asked of the server and what the page says while a step's day is changed
 * — the whole of clean-room-admin.js (and of temp-tanks-admin.js, for a
 * temporary tank's own schedule) runs here on a page of a few rows,
 * with a small stand-in for the page and for jQuery (events go from the
 * box up through the form to the page, in that order, as in a browser).
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/schedule-rule-editor.test.js
 */

'use strict';

var fs   = require( 'fs' );
var path = require( 'path' );
var vm   = require( 'vm' );

var admin = require( path.join( __dirname, '..', 'js', 'clean-room-admin.js' ) );

var checks   = 0;
var failures = 0;
function check( name, ok, detail ) {
	checks++;
	if ( ! ok ) {
		failures++;
	}
	console.log( ( ok ? '  ok    ' : '  FAIL  ' ) + name + ( ok || undefined === detail ? '' : ' — ' + JSON.stringify( detail ) ) );
}

/* ── The page: elements, simple selectors, events that go up ── */

function El( tag, attrs, children ) {
	this.tag      = tag;
	this.attrs    = Object.assign( {}, attrs );
	this.value    = undefined === this.attrs.value ? '' : String( this.attrs.value );
	this.disabled = false;
	this.parent   = null;
	this.text     = '';
	this.kept     = {};   // $(el).data().
	this.on       = [];   // { type, selector, fn }.
	this.children = [];
	( children || [] ).forEach( this.add, this );
}
El.prototype.add = function ( child ) {
	child.parent = this;
	this.children.push( child );
	return child;
};
Object.defineProperty( El.prototype, 'name', {
	get: function () { return this.attrs.name || ''; },
	set: function ( v ) { this.attrs.name = v; }
} );

function under( node, out ) {
	out = out || [];
	node.children.forEach( function ( c ) { out.push( c ); under( c, out ); } );
	return out;
}
function isOne( el, simple ) {
	var rest = simple;
	var m;
	while ( rest ) {
		if ( ( m = /^\*|^([a-z]\w*)/.exec( rest ) ) ) {
			if ( m[1] && m[1] !== el.tag ) { return false; }
		} else if ( ( m = /^#([\w-]+)/.exec( rest ) ) ) {
			if ( m[1] !== el.attrs.id ) { return false; }
		} else if ( ( m = /^\.([\w-]+)/.exec( rest ) ) ) {
			if ( ( ' ' + ( el.attrs['class'] || '' ) + ' ' ).indexOf( ' ' + m[1] + ' ' ) < 0 ) { return false; }
		} else if ( ( m = /^\[([\w-]+)(?:(\$?)="([^"]*)")?\]/.exec( rest ) ) ) {
			var has = el.attrs[ m[1] ];
			if ( undefined === has ) { return false; }
			if ( undefined !== m[3] && ( m[2] ? String( has ).slice( -m[3].length ) !== m[3] : String( has ) !== m[3] ) ) { return false; }
		} else {
			return false; // Nothing on this small page.
		}
		rest = rest.slice( m[0].length );
	}
	return true;
}
function is( el, selector ) {
	return String( selector ).split( /\s*,\s*/ ).some( function ( one ) {
		var parts = one.trim().replace( /\s*>\s*/g, ' >' ).split( /\s+/ );
		var node  = el;
		var part  = parts.pop();
		if ( ! ( node instanceof El ) || ! isOne( node, part.replace( '>', '' ) ) ) {
			return false;
		}
		while ( parts.length ) {
			var direct = '>' === part.charAt( 0 );
			part = parts.pop();
			node = node.parent;
			while ( ! direct && node && ! isOne( node, part.replace( '>', '' ) ) ) {
				node = node.parent;
			}
			if ( ! node || ! isOne( node, part.replace( '>', '' ) ) ) {
				return false;
			}
		}
		return true;
	} );
}
function fire( el, type ) {
	var event = { type: type, target: el, preventDefault: function () {} };
	for ( var at = el; at; at = at.parent ) {
		at.on.slice().forEach( function ( h ) {
			if ( h.type !== type ) { return; }
			if ( ! h.selector ) { h.fn.call( at, event ); return; }
			for ( var hit = el; hit && hit !== at; hit = hit.parent ) {
				if ( is( hit, h.selector ) ) { h.fn.call( hit, event ); }
			}
		} );
	}
}

/* ── jQuery, as much of it as the editor uses; anything else does nothing and can be chained ── */

/** The page's own scripts, run on it: what they posted, their timers, the notice at the top. */
function run( doc, files, words, settings ) {
	var posts  = [];
	var timers = [];
	var top    = []; // What the notice at the top of the page said.

	var real = {
		find: function ( s ) { var out = []; this.each( function () { under( this ).forEach( function ( n ) { if ( is( n, s ) && out.indexOf( n ) < 0 ) { out.push( n ); } } ); } ); return $( out ); },
		closest: function ( s ) { for ( var n = this[0]; n; n = n.parent ) { if ( is( n, s ) ) { return $( [ n ] ); } } return $( [] ); },
		filter: function ( by ) { return $( this.get().filter( function ( n, i ) { return 'function' === typeof by ? by.call( n, i, n ) : is( n, by ); } ) ); },
		each: function ( fn ) { this.get().forEach( function ( n, i ) { fn.call( n, i, n ); } ); return this; },
		map: function ( fn ) { return $( this.get().map( function ( n, i ) { return fn.call( n, i, n ); } ) ); },
		get: function ( i ) { var all = Array.prototype.slice.call( this ); return undefined === i ? all : all[ i ]; },
		add: function ( $more ) { return $( this.get().concat( $more.get() ) ); },
		first: function () { return $( this.get().slice( 0, 1 ) ); },
		last: function () { return $( this.get().slice( -1 ) ); },
		val: function ( v ) { if ( ! arguments.length ) { return this[0] ? this[0].value : undefined; } return this.each( function () { this.value = null === v ? '' : String( v ); } ); },
		text: function ( v ) { if ( ! arguments.length ) { return this[0] ? this[0].text : ''; } return this.each( function () { this.text = String( v ); } ); },
		attr: function ( k, v ) { if ( 1 === arguments.length ) { return this[0] ? this[0].attrs[ k ] : undefined; } return this.each( function () { this.attrs[ k ] = String( v ); } ); },
		prop: function ( k, v ) { if ( 1 === arguments.length ) { return this[0] ? this[0][ k ] : undefined; } return this.each( function () { this[ k ] = v; } ); },
		data: function ( k, v ) { if ( 1 === arguments.length ) { return ! this[0] ? undefined : k in this[0].kept ? this[0].kept[ k ] : this[0].attrs[ 'data-' + k ]; } return this.each( function () { this.kept[ k ] = v; } ); },
		hasClass: function ( c ) { return !! this[0] && is( this[0], '.' + c ); },
		toggleClass: function ( c, on ) { return this.each( function () { var all = ( this.attrs['class'] || '' ).split( ' ' ).filter( function ( x ) { return c.split( ' ' ).indexOf( x ) < 0; } ); this.attrs['class'] = all.concat( on ? [ c ] : [] ).join( ' ' ); } ); },
		addClass: function ( c ) { return this.toggleClass( c, true ); },
		removeClass: function ( c ) { return this.toggleClass( c, false ); },
		empty: function () { return this.each( function () { this.children = []; } ); },
		remove: function () { return this.each( function () { var me = this; if ( me.parent ) { me.parent.children = me.parent.children.filter( function ( n ) { return n !== me; } ); } } ); },
		append: function ( $what ) { var to = this[0]; if ( Array.isArray( $what ) ) { $what.forEach( function ( x ) { $( [ to ] ).append( x ); } ); return this; } if ( to && $what.get ) { $what.get().forEach( function ( n ) { to.add( n ); } ); } return this; },
		insertAfter: function () { top.push( this[0].text ); return this; },
		on: function ( types, s, fn ) {
			if ( 'string' !== typeof types ) { return this; }
			var selector = 'string' === typeof s ? s : '';
			var run      = selector ? fn : s;
			return this.each( function () { var el = this; types.split( ' ' ).forEach( function ( type ) { el.on.push( { type: type.split( '.' )[0], selector: selector, fn: run } ); } ); } );
		},
		trigger: function ( type ) { return this.each( function () { fire( this, type ); } ); },
		serializeArray: function () { return under( this[0] ).filter( function ( n ) { return n.name && ! n.disabled; } ).map( function ( n ) { return { name: n.name, value: n.value }; } ); },
		serialize: function () { return this.serializeArray(); }
	};
	function $( what ) {
		var list;
		if ( 'function' === typeof what ) { what(); return $( [] ); }
		if ( Array.isArray( what ) ) { list = what; } else if ( 'string' !== typeof what ) { list = what && what.length && what.get ? what.get() : what ? [ what ] : []; } else if ( '<' === what.charAt( 0 ) ) { list = [ new El( /^<(\w+)/.exec( what )[1] ) ]; } else { list = under( doc ).filter( function ( n ) { return is( n, what ); } ); }
		var bag = { length: list.length };
		list.forEach( function ( n, i ) { bag[ i ] = n; } );
		return new Proxy( Object.assign( Object.create( real ), bag ), { get: function ( t, k, me ) { return k in t || 'symbol' === typeof k || /^\d+$/.test( k ) ? t[ k ] : function () { return me; }; } } );
	}
	$.trim   = function ( s ) { return String( null === s || undefined === s ? '' : s ).trim(); };
	$.extend = Object.assign;
	$.post   = function ( url, fields ) {
		var post = { fields: {}, on: { done: [], fail: [], always: [] } };
		if ( Array.isArray( fields ) ) { fields.forEach( function ( f ) { post.fields[ f.name ] = f.value; } ); } else { post.fields = fields; }
		posts.push( post );
		var chain = {};
		Object.keys( post.on ).forEach( function ( k ) { chain[ k ] = function ( fn ) { post.on[ k ].push( fn ); return chain; }; } );
		post.answer = function ( res ) { post.on.done.concat( post.on.always ).forEach( function ( fn ) { fn( res ); } ); };
		post.refuse = function ( res ) { post.on.fail.concat( post.on.always ).forEach( function ( fn ) { fn( res ); } ); };
		return chain;
	};

	var win = Object.assign( { fhCleanRoom: { ajaxUrl: '/ajax', i18n: words || {} }, fhDates: {}, location: { href: '', reload: function () { win.reloaded = true; } }, addEventListener: function () {}, navigator: {}, setTimeout: function ( fn ) { timers.push( fn ); return timers.length; }, clearTimeout: function ( id ) { timers[ id - 1 ] = null; }, document: doc }, settings || {} );
	win.window = win;
	win.jQuery = $;
	doc.addEventListener = function () {};
	vm.createContext( win );
	files.forEach( function ( file ) { vm.runInContext( fs.readFileSync( path.join( __dirname, '..', 'js', file ), 'utf8' ), win ); } );

	return {
		$: $, win: win, posts: posts, top: top,
		change: function ( box, value ) { box.value = String( value ); fire( box, 'input' ); fire( box, 'change' ); },
		wait: function () { timers.splice( 0, timers.length ).forEach( function ( fn ) { if ( fn ) { fn(); } } ); }
	};
}

/** The Day cell and the boxes beside it, each box named by $name. */
function cells( name, r ) {
	var field = function ( key, value, tag, cls ) { return new El( tag || 'input', Object.assign( { value: undefined === value ? '' : value, 'class': cls || '' }, name( key ) ) ); };
	return [
		field( 'label', r.label ),
		new El( 'div', { 'class': 'fh-cr-stepday' }, [
			field( 'when', r.when || 'day', 'select', 'fh-cr-stepday__how' ),
			new El( 'span', { 'class': 'fh-cr-stepday__part fh-cr-stepday__part--day' }, [ field( 'day', r.day || 1 ) ] ),
			new El( 'span', { 'class': 'fh-cr-stepday__part fh-cr-stepday__part--weekday' }, [ field( 'weekday', r.weekday || 3, 'select' ) ] ),
			new El( 'span', { 'class': 'fh-cr-stepday__part fh-cr-stepday__part--after' }, [ field( 'after_days', r.after_days ), field( 'after', r.after, 'select', 'fh-cr-stepday__after' ) ] )
		] ),
		field( 'every', r.every || 0 ), field( 'until', r.until ), new El( 'small', { 'class': 'fh-cr-stepday__until' } )
	];
}

/** Settings: the Treatment schedules card. */
function page( rows, words ) {
	var doc    = new El( '#document' );
	var body   = doc.add( new El( 'body', { 'class': 'fh-cr-wrap' } ) );
	body.add( new El( 'nav', { 'class': 'fh-cr-tabs' } ) );
	var tbody  = new El( 'tbody' );
	var line   = new El( 'p', { 'class': 'fh-cr-week-line' } );
	var said   = new El( 'p', { 'class': 'fh-cr-status fh-cr-protocol-said' } );
	var runs   = new El( 'div', { 'class': 'fh-cr-run-sentences' }, [ new El( 'p', { 'class': 'fh-cr-run-sentence' } ) ] );
	runs.children[0].text = 'As it was.';
	var form   = body.add( new El( 'form', { id: 'fishotel-cleanroom-protocol', 'data-template': 'Mine' }, [
		new El( 'input', { name: 'op', value: 'save' } ), new El( 'input', { name: 'template', value: 'Mine' } ), runs,
		new El( 'table', { id: 'fh-cr-protocol-table', 'class': 'fh-cr-steps' }, [ tbody ] ), line, said,
		new El( 'button', { 'class': 'fh-cr-protocol-save' } )
	] ) );
	rows.forEach( function ( r, i ) {
		tbody.add( new El( 'tr', { 'class': 'fh-cr-step', 'data-when': r.when || 'day' }, cells( function ( key ) { return { name: 'steps[' + i + '][' + key + ']' }; }, r ) ) );
	} );
	var own = run( doc, [ 'clean-room-admin.js' ], words );
	return Object.assign( own, {
		line: line, said: said, form: form, runs: runs,
		row: function ( n ) { return tbody.children[ n ]; },
		box: function ( n, name ) { return own.$( [ tbody.children[ n ] ] ).find( '[name$="[' + name + ']"]' ).get( 0 ); },
		/* What a person does with a box: a browser says input, then change. */
		set: function ( n, name, value ) { own.change( this.box( n, name ), value ); },
		save: function () { fire( form, 'submit' ); return own.posts[ own.posts.length - 1 ]; }
	} );
}

/** The Board: a temporary tank's card with its own schedule open. */
function tank( rows, days ) {
	var doc    = new El( '#document' );
	var body   = doc.add( new El( 'body', { 'class': 'fh-cr-wrap' } ) );
	var tbody  = new El( 'tbody' );
	var top    = body.add( new El( 'p', { 'class': 'fh-cr-status fh-cr-temp-status' } ) );
	var line   = new El( 'p', { 'class': 'fh-cr-sub fh-cr-days-line' } );
	var said   = new El( 'p', { 'class': 'fh-cr-status fh-cr-temp-steps__said' } );
	line.text  = days || '';
	var form   = new El( 'form', { 'class': 'fh-cr-temp-panel fh-cr-temp-steps' }, [ new El( 'table', { 'class': 'fh-cr-steps' }, [ tbody ] ), line, new El( 'button' ), said ] );
	body.add( new El( 'div', { 'class': 'fh-cr-tank--temp', 'data-tank': '901', 'data-setup': '7', 'data-seen': 'abc' }, [ form ] ) );
	rows.forEach( function ( r ) {
		var tr = tbody.add( new El( 'tr', { 'class': 'fh-cr-temp-step', 'data-when': r.when || 'day' }, cells( function ( key ) { return { 'data-field': key }; }, r ) ) );
		tr.add( new El( 'button', { 'class': 'fh-cr-temp-step-remove' } ) );
	} );
	var own = run( doc, [ 'clean-room-admin.js', 'temp-tanks-admin.js' ], {}, { fhCleanRoomTemp: { ajaxUrl: '/ajax', action: 'temp', nonce: 'n', i18n: { inThisTank: 'In this tank:' } } } );
	return Object.assign( own, {
		line: line, said: said, status: top,
		set: function ( n, name, value ) { own.change( own.$( [ tbody.children[ n ] ] ).find( '[data-field="' + name + '"]' ).get( 0 ), value ); },
		take: function ( n ) { fire( own.$( [ tbody.children[ n ] ] ).find( '.fh-cr-temp-step-remove' ).get( 0 ), 'click' ); },
		save: function () { fire( form, 'submit' ); return own.posts[ own.posts.length - 1 ]; }
	} );
}

var ROWS = [ { label: 'Feed', every: 1 }, { label: 'First', day: 8 }, { label: 'Second', day: 14 } ];

console.log( 'The line of a real week, before Save' );
var p = page( ROWS );
check( 'the page as it opens asks nothing', 0 === p.posts.length );
p.set( 1, 'when', 'weekday' );
p.wait();
check( 'ONE step set to Weekday, nothing else touched: the line is asked for', 1 === p.posts.length && 'preview' === p.posts[0].fields.op && 'weekday' === p.posts[0].fields['steps[1][when]'] && '3' === p.posts[0].fields['steps[1][weekday]'], p.posts.map( function ( x ) { return x.fields; } ) );
check( '…without the boxes the choice does not use', p.posts.length > 0 && undefined === p.posts[0].fields['steps[1][day]'] && '14' === p.posts[0].fields['steps[2][day]'] );
if ( p.posts.length ) {
	p.posts[0].answer( { success: true, data: { ok: true, line: 'First — QT start Mon: day 3' } } );
}
check( '…and shown', 'First — QT start Mon: day 3' === p.line.text, p.line.text );
p.set( 1, 'when', 'day' );
p.wait();
check( 'back to a day number: the line goes, at once and with nothing asked', '' === p.line.text && p.posts.length <= 1 );
p = page( ROWS );
p.set( 2, 'when', 'after' );
p.wait();
check( 'one step set to "After step": asked too, following the step right above it', 1 === p.posts.length && '1' === p.posts[0].fields['steps[2][after]'] );

console.log( 'Until keeps its meaning when the way of the day changes' );
p = page( [ { label: 'Feed', every: 1 }, { label: 'Again', when: 'weekday', day: 8, every: 1, until: 3 }, { label: 'Test', day: 2, every: 4, until: 15 }, { label: 'Open', day: 5, every: 2 }, { label: 'Once', day: 6 } ] );
p.set( 1, 'when', 'day' );
check( 'Weekday, "3 days in all", back to Day 8: Until is the last day number, 10', '8' === p.box( 1, 'day' ).value && '10' === p.box( 1, 'until' ).value, p.box( 1, 'until' ).value );
p.set( 1, 'when', 'after' );
check( '…and to a rule again: 3 days in all', '3' === p.box( 1, 'until' ).value, p.box( 1, 'until' ).value );
p.set( 1, 'when', 'weekday' );
check( '…from one rule to the other: as it was', '3' === p.box( 1, 'until' ).value );
p.set( 2, 'when', 'weekday' );
check( 'day 2 until 15, to a rule: 14 days in all', '14' === p.box( 2, 'until' ).value, p.box( 2, 'until' ).value );
p.set( 3, 'when', 'weekday' );
check( 'an empty Until stays empty', '' === p.box( 3, 'until' ).value );
check( '"days in all" stands only by a step that repeats', '0' === p.row( 1 ).attrs['data-once'] && '1' === p.row( 4 ).attrs['data-once'], p.row( 4 ).attrs );
p.set( 4, 'every', '2' );
var often = p.row( 4 ).attrs['data-once'];
p.set( 4, 'every', '0' );
check( '…as Every is typed', '0' === often && '1' === p.row( 4 ).attrs['data-once'] );
check( 'untilFor(): what is no number, or before the day', '' === admin.untilFor( 'day', 'weekday', '8', '3' ) && 'x' === admin.untilFor( 'day', 'after', '8', 'x' ) && '120' === admin.untilFor( 'after', 'day', '118', '9' ) && '4' === admin.untilFor( 'weekday', 'day', '', '4' ) );

console.log( 'Save answers where it was pressed' );
p = page( ROWS );
p.set( 1, 'when', 'weekday' );
var sent = p.save();
check( 'the rows are sent', 'save' === sent.fields.op && 'weekday' === sent.fields['steps[1][when]'] );
sent.answer( { success: true, data: { message: '"Mine" saved: 3 steps. More words.', line: 'First — QT start Mon: day 3' } } );
check( 'saved: said by the button, and at the top as before', '"Mine" saved: 3 steps. More words.' === p.said.text && '"Mine" saved: 3 steps. More words.' === p.top[ p.top.length - 1 ], p.said.text );
check( '…in green, the line of the week beside it', is( p.said, '.is-ok' ) && 'First — QT start Mon: day 3' === p.line.text );
p.set( 1, 'weekday', '4' );
check( 'the next change: "saved" is not said any more', '' === p.said.text );
sent = p.save();
sent.refuse( { responseJSON: { success: false, data: { message: 'Not this. Nothing was saved.' } } } );
check( 'refused: the sentence under the table, and nothing says saved', 'Not this. Nothing was saved.' === p.line.text && is( p.line, '.is-error' ) && '' === p.said.text );

p = page( ROWS );
p.set( 1, 'when', 'after' );
p.set( 1, 'after_days', '118' ); // The box is left by the press on Save: the line is still to be asked for.
sent = p.save();
var asked = p.posts.length;
sent.refuse( { responseJSON: { success: false, data: { message: 'Past day 120. Nothing was saved.' } } } );
p.wait();
check( 'a number typed and Save pressed at once: nothing is asked after the refusal, and its sentence stays whole', asked === p.posts.length && 'Past day 120. Nothing was saved.' === p.line.text, [ asked, p.posts.length, p.line.text ] );
p.set( 1, 'after_days', '6' );
p.wait();
var late = p.posts[ p.posts.length - 1 ];
p.save().refuse( { responseJSON: { success: false, data: { message: 'Not this. Nothing was saved.' } } } );
late.answer( { success: true, data: { ok: true, line: 'First, Second' } } );
check( '…nor does an answer on its way write over it', 'preview' === late.fields.op && 'Not this. Nothing was saved.' === p.line.text, p.line.text );
p = page( ROWS );
p.save().answer( { success: true, data: { message: 'Saved.', line: '', runs: [ 'One: a full run.', 'Two: <b>none</b>.' ] } } );
check( 'the sentences above the table say what was saved, without a reload', 'One: a full run.|Two: <b>none</b>.' === p.runs.children.map( function ( one ) { return one.text; } ).join( '|' ), p.runs.children.map( function ( one ) { return one.text; } ) );

console.log( 'A temporary tank\'s own schedule on the Board' );
var RULED = [ { label: 'Feed', every: 1 }, { label: 'First', when: 'weekday', day: 8 }, { label: 'Second', when: 'after', day: 14, after_days: 6, after: 1 } ];
var OLD   = 'In this tank: First day 4 (Wed 12-23-26) · Second day 10 (Tue 12-29-26)';
p = tank( RULED, OLD );
check( 'as it opens: its saved days, nothing asked', OLD === p.line.text && 0 === p.posts.length );
p.set( 1, 'weekday', '5' );
p.wait();
check( 'a row changed: the days of what is typed are asked for, nothing is saved', 1 === p.posts.length && 'setup_steps' === p.posts[0].fields.act && 'preview' === p.posts[0].fields.op && '901' === p.posts[0].fields.tank && '5' === p.posts[0].fields.steps[1].weekday, p.posts.map( function ( x ) { return x.fields; } ) );
if ( p.posts.length ) {
	p.posts[0].answer( { success: true, data: { message: '', line: 'First day 6 (Fri 12-25-26)', fine: true } } );
}
check( '…and shown', 'In this tank: First day 6 (Fri 12-25-26)' === p.line.text && ! is( p.line, '.is-error' ), p.line.text );
p.take( 1 );
p.wait();
if ( p.posts.length > 1 ) {
	p.posts[1].answer( { success: true, data: { message: '', line: '"Second" follows a step that is not there.', fine: false } } );
}
check( 'the followed row taken out: said at once, in red', 2 === p.posts.length && '"Second" follows a step that is not there.' === p.line.text && is( p.line, '.is-error' ), p.line.text );
sent = p.save();
check( 'Save sends the rows', 'save' === sent.fields.op && 2 === sent.fields.steps.length );
sent.refuse( { responseJSON: { success: false, data: { message: 'Not this. Nothing was saved.' } } } );
check( 'refused: the sentence stands by the button, in red, and at the top as before', 'Not this. Nothing was saved.' === p.said.text && is( p.said, '.is-error' ) && 'Not this. Nothing was saved.' === p.status.text, [ p.said.text, p.status.text ] );
check( '…and no days are said that look saved', '' === p.line.text, p.line.text );
p.set( 1, 'when', 'day' );
check( 'the next change: the refusal goes', '' === p.said.text );
p.wait();
check( 'no rule left: no days line, nothing asked', '' === p.line.text && 'save' === p.posts[ p.posts.length - 1 ].fields.op );
p = tank( RULED, OLD );
p.set( 2, 'after_days', '118' );
sent  = p.save();
asked = p.posts.length;
sent.refuse( { responseJSON: { success: false, data: { message: 'Past day 120. Nothing was saved.' } } } );
p.wait();
check( 'a number typed and Save pressed at once: the refusal stays, no days come after it', asked === p.posts.length && 'Past day 120. Nothing was saved.' === p.said.text && '' === p.line.text, [ asked, p.posts.length, p.said.text, p.line.text ] );
p = tank( RULED, OLD );
p.save().answer( { success: true, data: { message: 'Schedule saved: 3 steps, for this tank only.', tank: 901 } } );
check( 'saved: said by the button too', 0 === p.said.text.indexOf( 'Schedule saved: 3 steps' ) && is( p.said, '.is-ok' ), p.said.text );

console.log( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' );
process.exit( failures ? 1 : 0 );
