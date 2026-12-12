/**
 * A small fake browser for the Events tests (not a test itself): elements,
 * text nodes, attributes, classList, dataset, simple selectors, events,
 * matchMedia, a 2d canvas that draws nothing, and FAKE TIMERS, so a reveal
 * can be played to its end in a test without waiting.
 *
 *   var dom = require( './dom-stub.js' ).makeDom( { reduced: false } );
 *   dom.load( '/path/to/stage.js' );        // runs a script in the page
 *   dom.window.FHEStage …                   // the page's globals
 *   await dom.run( 5000 );                  // let 5 s of page time pass
 *   dom.innerHTMLWrites                      // every string given to innerHTML
 *   dom.moments                              // every fh:moment detail sent
 *
 * Each makeDom() is its own page (its own Math, Promise, timers), so a
 * test can stub Math.random in one page without touching another:
 *   dom.eval( 'Math.random = function () { return 0.25; };' );
 *
 * Selectors understood: tag, #id, .class, [attr], [attr="value"] and
 * compounds of them, joined by spaces or '>' (both read as "inside"), in
 * comma lists. Enough for styles, themes and the stage; not a browser.
 */
'use strict';

var fs = require( 'fs' );
var vm = require( 'vm' );

function makeDom( options ) {
	options = options || {};
	var timers   = [];
	var timerSeq = 0;
	var clock    = 0;
	var writes   = [];
	var moments  = [];

	function camel( s ) {
		return s.replace( /-([a-z])/g, function ( m, c ) { return c.toUpperCase(); } );
	}

	function Node( type ) {
		this.nodeType   = type;
		this.childNodes = [];
		this.parentNode = null;
		this._listeners = {};
	}
	Node.prototype.appendChild = function ( n ) {
		if ( n.nodeType === 11 ) {
			var kids = n.childNodes.slice();
			for ( var i = 0; i < kids.length; i++ ) {
				this.appendChild( kids[ i ] );
			}
			return n;
		}
		if ( n.parentNode ) {
			n.parentNode.removeChild( n );
		}
		n.parentNode = this;
		this.childNodes.push( n );
		return n;
	};
	Node.prototype.insertBefore = function ( n, ref ) {
		if ( ! ref ) {
			return this.appendChild( n );
		}
		if ( n.parentNode ) {
			n.parentNode.removeChild( n );
		}
		var i = this.childNodes.indexOf( ref );
		n.parentNode = this;
		this.childNodes.splice( i < 0 ? this.childNodes.length : i, 0, n );
		return n;
	};
	Node.prototype.removeChild = function ( n ) {
		var i = this.childNodes.indexOf( n );
		if ( i >= 0 ) {
			this.childNodes.splice( i, 1 );
			n.parentNode = null;
		}
		return n;
	};
	Node.prototype.remove = function () {
		if ( this.parentNode ) {
			this.parentNode.removeChild( this );
		}
	};
	Node.prototype.append = function () {
		for ( var i = 0; i < arguments.length; i++ ) {
			var a = arguments[ i ];
			this.appendChild( typeof a === 'string' ? doc.createTextNode( a ) : a );
		}
	};
	Node.prototype.prepend = function () {
		var first = this.childNodes[ 0 ] || null;
		for ( var i = 0; i < arguments.length; i++ ) {
			var a = arguments[ i ];
			this.insertBefore( typeof a === 'string' ? doc.createTextNode( a ) : a, first );
		}
	};
	Node.prototype.replaceChildren = function () {
		while ( this.childNodes.length ) {
			this.removeChild( this.childNodes[ 0 ] );
		}
		this.append.apply( this, arguments );
	};
	Node.prototype.contains = function ( n ) {
		for ( ; n; n = n.parentNode ) {
			if ( n === this ) {
				return true;
			}
		}
		return false;
	};
	Node.prototype.addEventListener = function ( type, fn ) {
		( this._listeners[ type ] = this._listeners[ type ] || [] ).push( fn );
	};
	Node.prototype.removeEventListener = function ( type, fn ) {
		var l = this._listeners[ type ] || [];
		var i = l.indexOf( fn );
		if ( i >= 0 ) {
			l.splice( i, 1 );
		}
	};
	Node.prototype.dispatchEvent = function ( ev ) {
		if ( ! ev.target ) {
			ev.target = this;
		}
		for ( var n = this; n; n = n.parentNode || ( n === doc.documentElement ? doc : null ) ) {
			ev.currentTarget = n;
			var l = ( n._listeners[ ev.type ] || [] ).slice();
			for ( var i = 0; i < l.length; i++ ) {
				l[ i ].call( n, ev );
			}
			if ( ev._stopped || ! ev.bubbles ) {
				break;
			}
		}
		return ! ev.defaultPrevented;
	};
	Object.defineProperty( Node.prototype, 'textContent', {
		get: function () {
			if ( this.nodeType === 3 ) {
				return this.data;
			}
			return this.childNodes.map( function ( c ) { return c.textContent; } ).join( '' );
		},
		set: function ( v ) {
			if ( this.nodeType === 3 ) {
				this.data = String( v );
				return;
			}
			while ( this.childNodes.length ) {
				this.removeChild( this.childNodes[ 0 ] );
			}
			if ( v !== '' && v !== null && v !== undefined ) {
				this.appendChild( doc.createTextNode( String( v ) ) );
			}
		}
	} );
	[ 'firstChild', 'lastChild' ].forEach( function ( p, i ) {
		Object.defineProperty( Node.prototype, p, { get: function () { return this.childNodes[ i ? this.childNodes.length - 1 : 0 ] || null; } } );
	} );
	Object.defineProperty( Node.prototype, 'nextSibling', { get: function () {
		var s = this.parentNode ? this.parentNode.childNodes : [];
		return s[ s.indexOf( this ) + 1 ] || null;
	} } );
	Object.defineProperty( Node.prototype, 'previousSibling', { get: function () {
		var s = this.parentNode ? this.parentNode.childNodes : [];
		return s[ s.indexOf( this ) - 1 ] || null;
	} } );

	function Text( data ) {
		Node.call( this, 3 );
		this.data = String( data );
	}
	Text.prototype = Object.create( Node.prototype );
	Object.defineProperty( Text.prototype, 'nodeValue', { get: function () { return this.data; }, set: function ( v ) { this.data = String( v ); } } );

	function Element( tag ) {
		Node.call( this, 1 );
		this.tagName    = String( tag ).toUpperCase();
		this.nodeName   = this.tagName;
		this.attributes = {};
		this.style      = { setProperty: function ( k, v ) { this[ k ] = v; }, removeProperty: function ( k ) { delete this[ k ]; }, getPropertyValue: function ( k ) { return this[ k ] || ''; } };
		this.dataset    = {};
		this.scrollTop  = 0;
		this.scrollLeft = 0;
		this.hidden     = false;
		var self        = this;
		this.classList  = {
			_list: function () { return ( self.getAttribute( 'class' ) || '' ).split( /\s+/ ).filter( Boolean ); },
			add: function () { var l = this._list(); for ( var i = 0; i < arguments.length; i++ ) { if ( l.indexOf( arguments[ i ] ) < 0 ) { l.push( arguments[ i ] ); } } self.setAttribute( 'class', l.join( ' ' ) ); },
			remove: function () { var a = Array.prototype.slice.call( arguments ); self.setAttribute( 'class', this._list().filter( function ( c ) { return a.indexOf( c ) < 0; } ).join( ' ' ) ); },
			contains: function ( c ) { return this._list().indexOf( c ) >= 0; },
			toggle: function ( c, force ) { var on = force === undefined ? ! this.contains( c ) : !! force; if ( on ) { this.add( c ); } else { this.remove( c ); } return on; }
		};
		if ( this.tagName === 'CANVAS' ) {
			this.width  = 300;
			this.height = 150;
		}
	}
	Element.prototype = Object.create( Node.prototype );
	Element.prototype.setAttribute = function ( k, v ) {
		k = String( k ).toLowerCase();
		this.attributes[ k ] = String( v );
		if ( k.indexOf( 'data-' ) === 0 ) {
			this.dataset[ camel( k.slice( 5 ) ) ] = String( v );
		}
	};
	Element.prototype.getAttribute = function ( k ) {
		k = String( k ).toLowerCase();
		if ( k.indexOf( 'data-' ) === 0 && Object.prototype.hasOwnProperty.call( this.dataset, camel( k.slice( 5 ) ) ) ) {
			return this.dataset[ camel( k.slice( 5 ) ) ];
		}
		return Object.prototype.hasOwnProperty.call( this.attributes, k ) ? this.attributes[ k ] : null;
	};
	Element.prototype.hasAttribute = function ( k ) {
		return this.getAttribute( k ) !== null;
	};
	Element.prototype.removeAttribute = function ( k ) {
		k = String( k ).toLowerCase();
		delete this.attributes[ k ];
		if ( k.indexOf( 'data-' ) === 0 ) {
			delete this.dataset[ camel( k.slice( 5 ) ) ];
		}
	};
	Element.prototype.toggleAttribute = function ( k, force ) {
		var on = force === undefined ? ! this.hasAttribute( k ) : !! force;
		if ( on ) {
			this.setAttribute( k, '' );
		} else {
			this.removeAttribute( k );
		}
		return on;
	};
	Object.defineProperty( Element.prototype, 'className', { get: function () { return this.getAttribute( 'class' ) || ''; }, set: function ( v ) { this.setAttribute( 'class', v ); } } );
	Object.defineProperty( Element.prototype, 'id', { get: function () { return this.getAttribute( 'id' ) || ''; }, set: function ( v ) { this.setAttribute( 'id', v ); } } );
	Object.defineProperty( Element.prototype, 'children', { get: function () { return this.childNodes.filter( function ( c ) { return c.nodeType === 1; } ); } } );
	Object.defineProperty( Element.prototype, 'firstElementChild', { get: function () { return this.children[ 0 ] || null; } } );
	Object.defineProperty( Element.prototype, 'innerHTML', {
		get: function () { return this.textContent; },
		set: function ( v ) {
			writes.push( String( v ) );
			while ( this.childNodes.length ) {
				this.removeChild( this.childNodes[ 0 ] );
			}
		}
	} );
	Element.prototype.getBoundingClientRect = function () {
		return { x: 0, y: 0, top: 0, left: 0, right: 0, bottom: 0, width: 0, height: 0 };
	};
	[ 'offsetWidth', 'offsetHeight', 'clientWidth', 'clientHeight', 'scrollHeight', 'scrollWidth', 'offsetTop', 'offsetLeft' ].forEach( function ( p ) {
		Object.defineProperty( Element.prototype, p, { get: function () { return 0; } } );
	} );
	Element.prototype.scrollIntoView = function () {};
	Element.prototype.scrollTo = function () {};
	Element.prototype.focus = function () {};
	Element.prototype.blur = function () {};
	Element.prototype.click = function () {
		this.dispatchEvent( new Ev( 'click', { bubbles: true } ) );
	};
	Element.prototype.animate = function () {
		return { finished: Promise.resolve(), cancel: function () {}, finish: function () {}, onfinish: null };
	};
	Element.prototype.getContext = function () {
		return new Proxy( {}, { get: function ( t, k ) { return k in t ? t[ k ] : function () { return { addColorStop: function () {} }; }; }, set: function ( t, k, v ) { t[ k ] = v; return true; } } );
	};
	Element.prototype.cloneNode = function ( deep ) {
		var c = doc.createElement( this.tagName );
		Object.keys( this.attributes ).forEach( function ( k ) { c.setAttribute( k, this.attributes[ k ] ); }, this );
		if ( deep ) {
			this.childNodes.forEach( function ( n ) { c.appendChild( n.nodeType === 3 ? doc.createTextNode( n.data ) : n.cloneNode( true ) ); } );
		}
		return c;
	};

	function parseCompound( s ) {
		var out = { tag: null, id: null, classes: [], attrs: [] };
		var re  = /([a-zA-Z][\w-]*)|#([\w-]+)|\.([\w-]+)|\[([\w-]+)(?:([~^$*|]?=)"?([^"\]]*)"?)?\]|(\*)/g;
		var m;
		while ( ( m = re.exec( s ) ) ) {
			if ( m[ 1 ] ) {
				out.tag = m[ 1 ].toUpperCase();
			} else if ( m[ 2 ] ) {
				out.id = m[ 2 ];
			} else if ( m[ 3 ] ) {
				out.classes.push( m[ 3 ] );
			} else if ( m[ 4 ] ) {
				out.attrs.push( { name: m[ 4 ], op: m[ 5 ] || '', value: m[ 6 ] } );
			}
		}
		return out;
	}
	function matchCompound( el, c ) {
		if ( el.nodeType !== 1 ) {
			return false;
		}
		if ( c.tag && el.tagName !== c.tag ) {
			return false;
		}
		if ( c.id && el.id !== c.id ) {
			return false;
		}
		for ( var i = 0; i < c.classes.length; i++ ) {
			if ( ! el.classList.contains( c.classes[ i ] ) ) {
				return false;
			}
		}
		for ( var j = 0; j < c.attrs.length; j++ ) {
			var a = c.attrs[ j ];
			var v = el.getAttribute( a.name );
			if ( v === null || ( a.op === '=' && v !== a.value ) ) {
				return false;
			}
		}
		return true;
	}
	function matches( el, selector ) {
		return selector.split( ',' ).some( function ( one ) {
			var parts = one.trim().replace( />/g, ' ' ).split( /\s+/ ).filter( Boolean ).map( parseCompound );
			if ( ! parts.length || ! matchCompound( el, parts[ parts.length - 1 ] ) ) {
				return false;
			}
			var n = el.parentNode;
			for ( var i = parts.length - 2; i >= 0; i-- ) {
				while ( n && ! matchCompound( n, parts[ i ] ) ) {
					n = n.parentNode;
				}
				if ( ! n ) {
					return false;
				}
				n = n.parentNode;
			}
			return true;
		} );
	}
	function walk( root, fn ) {
		root.childNodes.forEach( function ( c ) {
			fn( c );
			walk( c, fn );
		} );
	}
	Node.prototype.querySelectorAll = function ( sel ) {
		var out = [];
		walk( this, function ( n ) {
			if ( n.nodeType === 1 && matches( n, sel ) ) {
				out.push( n );
			}
		} );
		return out;
	};
	Node.prototype.querySelector = function ( sel ) {
		return this.querySelectorAll( sel )[ 0 ] || null;
	};
	Element.prototype.matches = function ( sel ) {
		return matches( this, sel );
	};
	Element.prototype.closest = function ( sel ) {
		for ( var n = this; n && n.nodeType === 1; n = n.parentNode ) {
			if ( matches( n, sel ) ) {
				return n;
			}
		}
		return null;
	};

	function Ev( type, init ) {
		init = init || {};
		this.type             = type;
		this.bubbles          = !! init.bubbles;
		this.cancelable       = !! init.cancelable;
		this.detail           = init.detail === undefined ? null : init.detail;
		this.defaultPrevented = false;
	}
	Ev.prototype.preventDefault  = function () { this.defaultPrevented = true; };
	Ev.prototype.stopPropagation = function () { this._stopped = true; };

	var doc = new Node( 9 );
	doc.createElement   = function ( t ) { return new Element( t ); };
	doc.createElementNS = function ( ns, t ) { return new Element( t ); };
	doc.createTextNode  = function ( t ) { return new Text( t ); };
	doc.createDocumentFragment = function () { return new Node( 11 ); };
	doc.documentElement = new Element( 'html' );
	doc.head            = new Element( 'head' );
	doc.body            = new Element( 'body' );
	doc.documentElement.appendChild( doc.head );
	doc.documentElement.appendChild( doc.body );
	doc.documentElement.parentNode = null;
	doc.visibilityState = options.visibility || 'visible';
	doc.hidden          = doc.visibilityState !== 'visible';
	doc.readyState      = 'complete';
	doc.querySelectorAll = function ( sel ) { return doc.documentElement.querySelectorAll( sel ); };
	doc.querySelector    = function ( sel ) { return doc.documentElement.querySelector( sel ); };
	doc.getElementById   = function ( id ) { return doc.documentElement.querySelector( '#' + id ); };
	doc.addEventListener( 'fh:moment', function ( e ) { moments.push( e.detail ); } );

	function addTimer( fn, ms, repeat ) {
		var id = ++timerSeq;
		timers.push( { id: id, at: clock + Math.max( 0, +ms || 0 ), fn: fn, every: repeat ? Math.max( 1, +ms || 0 ) : 0 } );
		return id;
	}
	function clearTimer( id ) {
		timers = timers.filter( function ( t ) { return t.id !== id; } );
	}

	var win = {
		document: doc,
		navigator: { userAgent: 'fhe-dom-stub' },
		location: { hash: options.hash || '', href: 'https://shop.test/giveaways/winter-fun/photo/' + ( options.hash || '' ), search: '' },
		innerWidth: options.width || 390,
		innerHeight: 800,
		devicePixelRatio: 1,
		console: console,
		CustomEvent: Ev,
		Event: Ev,
		setTimeout: function ( fn, ms ) { return addTimer( fn, ms, false ); },
		setInterval: function ( fn, ms ) { return addTimer( fn, ms, true ); },
		clearTimeout: clearTimer,
		clearInterval: clearTimer,
		requestAnimationFrame: function ( fn ) { return addTimer( function () { fn( clock ); }, 16, false ); },
		cancelAnimationFrame: clearTimer,
		performance: { now: function () { return clock; } },
		matchMedia: function ( q ) {
			return { matches: /reduce/.test( q ) ? !! options.reduced : false, media: q, addEventListener: function () {}, removeEventListener: function () {}, addListener: function () {}, removeListener: function () {} };
		},
		getComputedStyle: function ( el ) { return el && el.style ? el.style : { getPropertyValue: function () { return ''; } }; },
		addEventListener: function () {},
		removeEventListener: function () {}
	};
	win.window     = win;
	win.self       = win;
	doc.defaultView = win;
	var ctx        = vm.createContext( win );

	return {
		window: win,
		document: doc,
		innerHTMLWrites: writes,
		moments: moments,
		now: function () { return clock; },
		pending: function () { return timers.length; },
		load: function ( file ) {
			vm.runInContext( fs.readFileSync( file, 'utf8' ), ctx, { filename: file } );
		},
		eval: function ( code ) {
			return vm.runInContext( code, ctx );
		},
		/**
		 * Markup the PHP printed, read into the page (inside `into`, the body
		 * by default): tags, quoted attributes, text and the entities PHP
		 * writes. Script and style text is skipped. Enough for this plugin's
		 * own pages, so a script can be tested on the markup they really print.
		 */
		html: function ( markup, into ) {
			var at    = into || doc.body;
			var stack = [ at ];
			var VOID  = /^(area|base|br|col|embed|hr|img|input|link|meta|source|track|wbr)$/i;
			function decode( t ) {
				return String( t ).replace( /&(#x[0-9a-f]+|#\d+|amp|lt|gt|quot|apos|nbsp);/gi, function ( m, e ) {
					var l = e.toLowerCase();
					if ( l[ 0 ] === '#' ) {
						return String.fromCodePoint( l[ 1 ] === 'x' ? parseInt( l.slice( 2 ), 16 ) : parseInt( l.slice( 1 ), 10 ) );
					}
					return { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: '\u00a0' }[ l ];
				} );
			}
			var re = /<!--[\s\S]*?-->|<(script|style)\b[^>]*>[\s\S]*?<\/\1>|<\/([a-zA-Z][\w-]*)\s*>|<([a-zA-Z][\w-]*)((?:\s+[^\s=>\/]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?)*)\s*(\/?)>|([^<]+)/g;
			var m;
			while ( ( m = re.exec( markup ) ) ) {
				var top = stack[ stack.length - 1 ];
				if ( m[ 6 ] !== undefined ) {
					top.appendChild( doc.createTextNode( decode( m[ 6 ] ) ) );
				} else if ( m[ 2 ] ) {
					for ( var i = stack.length - 1; i > 0; i-- ) {
						if ( stack[ i ].tagName === m[ 2 ].toUpperCase() ) {
							stack.length = i;
							break;
						}
					}
				} else if ( m[ 3 ] ) {
					var el = doc.createElement( m[ 3 ].toLowerCase() );
					var ar = /([^\s=>\/]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?/g;
					var a;
					while ( ( a = ar.exec( m[ 4 ] || '' ) ) ) {
						var v = a[ 2 ] !== undefined ? a[ 2 ] : ( a[ 3 ] !== undefined ? a[ 3 ] : ( a[ 4 ] !== undefined ? a[ 4 ] : '' ) );
						el.setAttribute( a[ 1 ].toLowerCase(), decode( v ) );
					}
					if ( el.hasAttribute( 'hidden' ) ) {
						el.hidden = true;
					}
					top.appendChild( el );
					if ( ! m[ 5 ] && ! VOID.test( m[ 3 ] ) ) {
						stack.push( el );
					}
				}
			}
			// A form field's value is what the markup gave it, as in a browser.
			walk( at, function ( c ) {
				if ( c.nodeType === 1 && c.tagName === 'TEXTAREA' && c.value === undefined ) {
					c.value = c.textContent;
				} else if ( c.nodeType === 1 && c.tagName === 'INPUT' && c.value === undefined ) {
					c.value = c.getAttribute( 'value' ) || '';
				}
			} );
			return at;
		},
		/** Let `ms` of page time pass, running timers in order and letting promises settle between them. */
		run: async function ( ms ) {
			var end = clock + ms;
			for ( var guard = 0; guard < 200000; guard++ ) {
				await new Promise( function ( r ) { setImmediate( r ); } );
				timers.sort( function ( a, b ) { return a.at - b.at || a.id - b.id; } );
				var t = timers[ 0 ];
				if ( ! t || t.at > end ) {
					break;
				}
				clock = t.at;
				if ( t.every ) {
					t.at += t.every;
				} else {
					timers.shift();
				}
				t.fn();
			}
			clock = Math.max( clock, end );
			await new Promise( function ( r ) { setImmediate( r ); } );
		},
		/** Text nodes under root whose text holds `needle`. */
		textNodesWith: function ( root, needle ) {
			var n = 0;
			walk( root, function ( c ) {
				if ( c.nodeType === 3 && c.data.indexOf( needle ) >= 0 ) {
					n++;
				}
			} );
			return n;
		},
		/** Every element under root with this tag name. */
		elementsByTag: function ( root, tag ) {
			var out = [];
			walk( root, function ( c ) {
				if ( c.nodeType === 1 && c.tagName === tag.toUpperCase() ) {
					out.push( c );
				}
			} );
			return out;
		}
	};
}

module.exports = { makeDom: makeDom };
