/**
 * Winter lights: the moving parts of the theme. It
 *   - fills the places core prints empty, by the map core hands over in
 *     window.FHETheme.places (theme.json): the garland under the header,
 *     the tree that holds the days and the mantel with one stocking per
 *     contest (from the event page's own data on .fhe-ev[data-fhe-event]),
 *     the frosted window round the stage, a Santa hat on the card's corner
 *     and the toy train at the foot;
 *   - lets the snow fall, under the page (it never passes over a panel);
 *   - plays its part of a winner moment when a style sends one:
 *       fh:moment { kind: 'winner', name, card, big }
 *     snow and sparks from the card's edges, Santa hats tossed at the
 *     sides, the snowman, a present losing its lid and, on a wide screen,
 *     the toy train pulling a copy of the name. Nothing of it is ever
 *     drawn on the name card or on anything marked data-ht-keepout: those
 *     places are measured again on every frame.
 *
 * It only dresses. It never decides anything, never changes the order of
 * the reveal or any text of the page, never reads or writes the record,
 * makes no request and writes no HTML (names are text only). Reduced
 * motion (or ?rm=1): no snow, no show, nothing moves.
 */
( function ( root ) {
	'use strict';

	var doc = root.document;
	if ( ! doc ) {
		return;
	}
	var cfg    = root.FHETheme || {};
	var PLACES = cfg.places && 'object' === typeof cfg.places ? cfg.places : {};
	var LIGHTS = 6;

	function calm() {
		var mq = false;
		try {
			mq = !! ( root.matchMedia && root.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
		} catch ( e ) {
			mq = false;
		}
		return !! cfg.reduced || mq || /[?&]rm=1(?:&|$)/.test( String( ( root.location && root.location.search ) || '' ) );
	}

	function el( tag, cls ) {
		var n = doc.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		return n;
	}
	function text( tag, cls, s ) {
		var n = el( tag, cls );
		n.textContent = String( s );
		return n;
	}
	/** One art piece: a span the CSS paints with its file (theme.css, the art list). */
	function art( name, cls ) {
		var s = el( 'span', 'fhe-wl-art fhe-wl-art--' + name + ( cls ? ' ' + cls : '' ) );
		s.setAttribute( 'aria-hidden', 'true' );
		return s;
	}
	function each( list, fn ) {
		Array.prototype.forEach.call( list, fn );
	}

	/* ---- the event's own data (names only) ------------------------------- */
	function eventData() {
		var ev = doc.querySelector( '.fhe-ev[data-fhe-event]' );
		if ( ! ev ) {
			return null;
		}
		try {
			var d = JSON.parse( ev.getAttribute( 'data-fhe-event' ) || '' );
			return d && 'object' === typeof d ? d : null;
		} catch ( e ) {
			return null;
		}
	}
	function safeUrl( u ) {
		u = String( u || '' );
		return /^https?:\/\//i.test( u ) || /^\/(?!\/)/.test( u ) ? u : '';
	}

	/* ---- the places ------------------------------------------------------ */
	var garlands = [];

	function train( cars, sign ) {
		var t = el( 'span', 'fhe-wl-train' );
		t.setAttribute( 'aria-hidden', 'true' );
		t.appendChild( art( 'train-engine' ) );
		cars.forEach( function ( c ) {
			var car = art( 'train-' + c );
			if ( 'car' === c ) {
				car.className += ' fhe-wl-car';
				car.appendChild( text( 'span', 'fhe-wl-car__name', sign ) );
				car.setAttribute( 'title', String( sign ) );
			}
			t.appendChild( car );
		} );
		return t;
	}

	function present() {
		var p = el( 'span', 'fhe-wl-present' );
		p.setAttribute( 'aria-hidden', 'true' );
		p.appendChild( art( 'present', 'fhe-wl-present__box' ) );
		p.appendChild( art( 'present-lid', 'fhe-wl-present__lid' ) );
		return p;
	}

	// The garland: one swag of garland.svg (240 x 92) repeated a whole number
	// of times across, a light bulb hung on each swag's wire (M0 16 Q120 80 240 16).
	function drawGarland( n ) {
		var w = Math.max( 300, Math.round( n.getBoundingClientRect().width || root.innerWidth || 0 ) );
		if ( n._fheW === w ) {
			return;
		}
		n._fheW = w;
		while ( n.firstChild ) {
			n.removeChild( n.firstChild );
		}
		var phone = w < 600;
		var H     = phone ? 64 : 84;
		var k     = H / 92;
		var tiles = Math.max( 2, Math.round( w / ( 240 * k ) ) );
		var tw    = w / tiles;
		var rope  = art( 'garland', 'fhe-wl-garland__rope' );
		rope.style.backgroundSize = tw.toFixed( 1 ) + 'px ' + H + 'px';
		n.appendChild( rope );
		var per = phone ? 4 : 6;
		var i   = 0;
		for ( var t = 0; t < tiles; t++ ) {
			for ( var j = 1; j < per; j++ ) {
				var u     = j / per;
				var x     = t * tw + tw * u;
				var y     = ( ( 1 - u ) * ( 1 - u ) * 16 + 2 * ( 1 - u ) * u * 80 + u * u * 16 ) * k;
				var slope = ( 2 * ( 1 - u ) * 64 - 2 * u * 64 ) * k / tw;
				var b     = el( 'span', 'fhe-wl-bulb fhe-wl-l' + ( i % LIGHTS + 1 ) );
				b.style.left = x.toFixed( 1 ) + 'px';
				b.style.top  = y.toFixed( 1 ) + 'px';
				b.style.setProperty( '--fhe-wl-i', String( i ) );
				b.style.setProperty( '--fhe-wl-rot', ( Math.atan( slope ) * 57.3 * 0.6 ).toFixed( 1 ) + 'deg' );
				n.appendChild( b );
				i++;
			}
		}
	}

	// The tree that holds the days: rows widen down the tree, more ornaments
	// on the wider rows, for any number of days. In the tree's own units
	// (360 x 440) the rows run from y 128 to y 354, centred on x 180.
	function tree( n, data ) {
		var days = data && Array.isArray( data.days ) ? data.days : [];
		var N    = days.length || Math.max( 0, parseInt( n.getAttribute( 'data-ht-n' ) || '0', 10 ) || 0 );
		if ( ! N ) {
			return;
		}
		var wrap = el( 'div', 'fhe-wl-tree' );
		wrap.setAttribute( 'aria-hidden', 'true' );
		wrap.appendChild( art( 'tree' ) );
		var ol   = el( 'ol', 'fhe-wl-orns' );
		var rows = Math.max( 1, Math.round( Math.sqrt( N / 0.75 ) ) );
		var wsum = 0;
		var counts = [];
		var rem    = [];
		var r;
		for ( r = 0; r < rows; r++ ) {
			wsum += r + 1.5;
		}
		for ( r = 0; r < rows; r++ ) {
			var ex = N * ( r + 1.5 ) / wsum;
			counts.push( Math.floor( ex ) );
			rem.push( [ ex - Math.floor( ex ), r ] );
		}
		var left = N - counts.reduce( function ( a, b ) { return a + b; }, 0 );
		rem.sort( function ( a, b ) { return b[ 0 ] - a[ 0 ] || a[ 1 ] - b[ 1 ]; } ).slice( 0, left ).forEach( function ( x ) { counts[ x[ 1 ] ]++; } );
		var maxc = Math.max.apply( null, counts );
		var R    = Math.min( 46, 360 * 0.62 / maxc ); // ornament size in tree units
		wrap.style.setProperty( '--fhe-wl-r', ( R / 360 * 100 ).toFixed( 2 ) );
		var d = 0;
		for ( r = 0; r < rows; r++ ) {
			var y    = 128 + r * ( 226 / Math.max( 1, rows - 0.5 ) );
			var half = ( y - 40 ) * 0.44;
			for ( var c = 0; c < counts[ r ]; c++, d++ ) {
				var x     = 1 === counts[ r ] ? 180 : 180 - half * 0.78 + ( 2 * half * 0.78 ) * c / ( counts[ r ] - 1 );
				var state = days[ d ] && /^(past|today|future)$/.test( days[ d ].state ) ? days[ d ].state : 'future';
				var li    = text( 'li', 'fhe-wl-orn fhe-wl-l' + ( d % LIGHTS + 1 ) + ' is-' + state, d + 1 );
				li.style.left = ( x / 360 * 100 ).toFixed( 2 ) + '%';
				li.style.top  = ( y / 440 * 100 ).toFixed( 2 ) + '%';
				ol.appendChild( li );
			}
		}
		wrap.appendChild( ol );
		n.appendChild( wrap );
	}

	// The mantel: one stocking per contest, full once it has its winner, the
	// one on now glowing, the ones to come empty, each with its number on the
	// cuff. The tags are a list of their own under the fireplace (never over
	// the fire), all one size: number, title on up to two lines (only a title
	// too long for two is cut with "…"; the whole title is the tag's title
	// text) and the state; a winner's name also on up to two lines.
	function mantel( n, data ) {
		var cs = data && Array.isArray( data.contests ) ? data.contests : [];
		if ( ! cs.length ) {
			return;
		}
		var wrap = el( 'div', 'fhe-wl-mantel' );
		var room = el( 'div', 'fhe-wl-mantel__room' );
		room.appendChild( art( 'fireplace' ) );
		room.appendChild( art( 'fish', 'fhe-wl-mantel__fish' ) );
		var ol = el( 'ol', 'fhe-wl-socks' );
		ol.setAttribute( 'aria-hidden', 'true' );
		ol.style.setProperty( '--fhe-wl-n', String( cs.length ) );
		ol.style.setProperty( '--fhe-wl-cols', String( cs.length ) );
		var tags = el( 'ol', 'fhe-wl-tags' );
		tags.setAttribute( 'aria-label', 'The contests' );
		tags.style.setProperty( '--fhe-wl-tcols', String( cs.length <= 4 ? cs.length : Math.ceil( cs.length / 2 ) ) );
		cs.forEach( function ( c ) {
			c = c && 'object' === typeof c ? c : {};
			var state = /^(upcoming|open|closed|started|decided)$/.test( c.state ) ? c.state : 'upcoming';
			var num   = String( parseInt( c.n, 10 ) || '' );
			var li    = el( 'li', 'fhe-wl-sock is-' + state );
			var sock  = art( 'decided' === state ? 'stocking-full' : 'stocking-empty', 'fhe-wl-sock__art' );
			sock.appendChild( text( 'span', 'fhe-wl-sock__n', num ) );
			li.appendChild( sock );
			ol.appendChild( li );

			var url = safeUrl( c.url );
			var row = el( 'li', 'fhe-wl-tagrow fhe-wl-tagrow--' + state );
			var tag = el( url ? 'a' : 'span', 'fhe-wl-sock__tag' );
			if ( url ) {
				tag.setAttribute( 'href', url );
			}
			var title = String( c.title || '' );
			var w     = Array.isArray( c.winners ) ? c.winners.map( String ) : [];
			var line  = '';
			var who   = '';
			if ( 'decided' === state && w.length ) {
				who  = w.join( ', ' );
				line = ( w.length > 1 ? 'Winners: ' : 'Winner: ' ) + who;
			} else if ( 'open' === state ) {
				line = 'On now';
			} else if ( 'closed' === state || 'started' === state ) {
				line = 'Winner soon';
			} else if ( c.from ) {
				line = c.to && c.to !== c.from ? 'Days ' + c.from + ' to ' + c.to : 'Day ' + c.from;
			} else {
				line = 'Coming soon';
			}
			tag.setAttribute( 'title', title + ( line ? ' — ' + line : '' ) );
			tag.appendChild( text( 'span', 'fhe-wl-sock__n', num ) );
			tag.appendChild( text( 'span', 'fhe-wl-sock__title', title ) );
			if ( who ) {
				// "Winner:" then the name, on one line when both fit, else the
				// name on a line of its own (cut with "…" only when it is wider
				// than a whole tag line; the title text holds all of it).
				var ln = text( 'span', 'fhe-wl-sock__line fhe-wl-sock__line--won', line.slice( 0, line.length - who.length ) );
				ln.appendChild( text( 'span', 'fhe-wl-sock__who', who ) );
				tag.appendChild( ln );
			} else {
				tag.appendChild( text( 'span', 'fhe-wl-sock__line', line ) );
			}
			row.appendChild( tag );
			tags.appendChild( row );
		} );
		room.appendChild( ol );
		wrap.appendChild( room );
		wrap.appendChild( tags );
		n.appendChild( wrap );
	}

	// The window round the stage: frost from the corners, icicles on the top edge.
	function frame( n ) {
		n.appendChild( art( 'frost', 'fhe-wl-frost' ) );
		n.appendChild( art( 'icicles', 'fhe-wl-icicles' ) );
	}

	function fill( n, data ) {
		var name = n.getAttribute( 'data-ht-place' );
		var what = Object.prototype.hasOwnProperty.call( PLACES, name ) ? String( PLACES[ name ] ) : '';
		if ( ! what || n.hasAttribute( 'data-fhe-wl' ) ) {
			return;
		}
		n.setAttribute( 'data-fhe-wl', what );
		n.classList.add( 'fhe-wl-place', 'fhe-wl-at-' + what );
		if ( 'garland' === what ) {
			n.setAttribute( 'aria-hidden', 'true' );
			garlands.push( n );
			drawGarland( n );
		} else if ( 'train' === what ) {
			n.setAttribute( 'aria-hidden', 'true' );
			n.appendChild( train( [ 'gifts', 'car', 'gifts', 'caboose' ], 'Happy Holidays' ) );
		} else if ( 'day-tree' === what ) {
			tree( n, data );
		} else if ( 'mantel' === what ) {
			mantel( n, data );
		} else if ( 'window' === what ) {
			n.setAttribute( 'aria-hidden', 'true' );
			frame( n );
		} else if ( 'corner-hats' === what ) {
			n.setAttribute( 'aria-hidden', 'true' );
			n.appendChild( art( 'santa-hat', 'fhe-wl-hat' ) );
		}
	}

	function fillAll() {
		var data = eventData();
		each( doc.querySelectorAll( '[data-ht-place]' ), function ( n ) {
			fill( n, data );
		} );
	}

	/* ---- the snow (under the page: z-index -1) --------------------------- */
	var snow = { cv: null, cx: null, flakes: [], raf: 0, w: 0, h: 0 };

	function flake( anywhere ) {
		var z = Math.random();
		return { x: Math.random() * snow.w, y: anywhere ? Math.random() * snow.h : -10, r: 0.8 + z * z * 3.2, vy: 0.35 + z * 1.0, sway: Math.random() * 6.28, sw: 0.4 + Math.random() * 0.8, a: 0.45 + z * 0.5 };
	}
	function snowSize() {
		var dpr = Math.min( root.devicePixelRatio || 1, 2 );
		snow.w  = root.innerWidth || 0;
		snow.h  = root.innerHeight || 0;
		snow.cv.width  = Math.round( snow.w * dpr );
		snow.cv.height = Math.round( snow.h * dpr );
		snow.cx.setTransform( dpr, 0, 0, dpr, 0, 0 );
	}
	function snowFrame() {
		var cx = snow.cx;
		cx.clearRect( 0, 0, snow.w, snow.h );
		cx.fillStyle = '#ffffff';
		snow.flakes.forEach( function ( f, i ) {
			f.y    += f.vy;
			f.sway += 0.012;
			f.x    += Math.sin( f.sway ) * f.sw * 0.4;
			if ( f.y > snow.h + 6 ) {
				snow.flakes[ i ] = flake( false );
				return;
			}
			cx.globalAlpha = f.a;
			cx.beginPath();
			cx.arc( f.x, f.y, f.r, 0, 6.283 );
			cx.fill();
		} );
		cx.globalAlpha = 1;
		snow.raf = root.requestAnimationFrame( snowFrame );
	}
	function snowStart() {
		if ( calm() || ! doc.body || ! root.requestAnimationFrame ) {
			return;
		}
		var cv = snow.cv = el( 'canvas', 'fhe-wl-snow' );
		cv.setAttribute( 'aria-hidden', 'true' );
		doc.body.insertBefore( cv, doc.body.firstChild );
		snow.cx = cv.getContext( '2d' );
		snowSize();
		var n = Math.round( Math.min( 140, snow.w * snow.h / 9000 ) );
		for ( var i = 0; i < n; i++ ) {
			snow.flakes.push( flake( true ) );
		}
		snow.raf = root.requestAnimationFrame( snowFrame );
	}

	/* ---- the winner moment ----------------------------------------------- */
	var show = null;

	/**
	 * The places nothing may cover: the whole card around the name (the
	 * nearest [data-ht-keepout] holding it, else the card itself) and every
	 * [data-ht-keepout], each once, measured now.
	 */
	function guarded( card ) {
		var els = [];
		if ( card ) {
			els.push( card.closest ? ( card.closest( '[data-ht-keepout]' ) || card ) : card );
		}
		each( doc.querySelectorAll( '[data-ht-keepout]' ), function ( k ) {
			if ( els.indexOf( k ) < 0 ) {
				els.push( k );
			}
		} );
		var H   = root.innerHeight || 0;
		var out = [];
		els.forEach( function ( n ) {
			var r = n.getBoundingClientRect();
			if ( r.width && r.bottom > 0 && r.top < H && ! n.hidden ) {
				out.push( r );
			}
		} );
		return out;
	}
	/**
	 * How strongly a spark at (x, y) of this reach (its radius, or a
	 * flake's arm) may be drawn: 0 while any of it could touch a guarded
	 * place (reach + 3 px), fading in over the next 24 px.
	 */
	function keepAlpha( x, y, guards, reach ) {
		var pad  = ( +reach > 0 ? +reach : 0 ) + 3;
		var near = 999;
		for ( var i = 0; i < guards.length; i++ ) {
			var b  = guards[ i ];
			var dx = Math.max( b.left - x, 0, x - b.right );
			var dy = Math.max( b.top - y, 0, y - b.bottom );
			near   = Math.min( near, Math.max( dx, dy ) );
		}
		return near < pad ? 0 : Math.min( 1, ( near - pad ) / 24 );
	}
	function hits( a, list, pad ) {
		for ( var i = 0; i < list.length; i++ ) {
			var b = list[ i ];
			if ( a.right > b.left - pad && a.left < b.right + pad && a.bottom > b.top - pad && a.top < b.bottom + pad ) {
				return true;
			}
		}
		return false;
	}

	function clearMoment() {
		if ( show ) {
			root.cancelAnimationFrame( show.raf );
			show.timers.forEach( function ( t ) { root.clearTimeout( t ); } );
			if ( show.layer.parentNode ) {
				show.layer.parentNode.removeChild( show.layer );
			}
		}
		show = null;
		if ( doc.body ) {
			doc.body.classList.remove( 'fhe-wl-chasing' );
		}
	}

	function winnerMoment( d ) {
		clearMoment();
		if ( ! d.card || ! d.card.getBoundingClientRect || calm() || ! doc.body ) {
			return; // Reduced motion: the hats stay still on the card; nothing flies.
		}
		var anchor = d.card.closest ? ( d.card.closest( '[data-ht-keepout]' ) || d.card ) : d.card;
		var cr     = anchor.getBoundingClientRect();
		var W      = root.innerWidth || 0;
		var H      = root.innerHeight || 0;
		if ( ! cr.width || cr.bottom < 0 || cr.top > H ) {
			return; // The name is off screen: no show over other things.
		}
		var phone = W < 600;
		var big   = !! d.big;
		var L     = el( 'div', 'fhe-wl-show' + ( big ? ' is-big' : '' ) );
		L.setAttribute( 'aria-hidden', 'true' );
		show = { layer: L, card: d.card, pieces: [], sparks: [], raf: 0, timers: [], n: 0 };
		doc.body.classList.add( 'fhe-wl-chasing' );

		// 1. Snow and sparks from the edges of the card (one canvas; a phone at half resolution).
		var res = phone ? 0.5 : 1;
		var cv  = el( 'canvas', 'fhe-wl-show__sparks' );
		cv.width  = Math.round( W * res );
		cv.height = Math.round( H * res );
		L.appendChild( cv );
		show.cx  = cv.getContext( '2d' );
		show.res = res;
		show.cx.setTransform( res, 0, 0, res, 0, 0 );
		var n    = Math.round( ( phone ? 46 : 110 ) * ( big ? 1.3 : 1 ) );
		var mx   = cr.left + cr.width / 2;
		var my   = cr.top + cr.height / 2;
		var cols = [ '#ffffff', '#ffffff', '#dff0ff', '#ffcf4a', '#ff4d5e', '#3ddc84', '#4db8ff' ];
		for ( var i = 0; i < n; i++ ) {
			var a  = Math.random() * 6.283;
			var ex = Math.cos( a );
			var ey = Math.sin( a );
			var k  = Math.min( Math.abs( cr.width / 2 / ( ex || 1e-6 ) ), Math.abs( cr.height / 2 / ( ey || 1e-6 ) ) ) + 14;
			var sp = 2.5 + Math.random() * ( big ? 8 : 6 );
			show.sparks.push( { x: mx + ex * k, y: my + ey * k, vx: ex * sp, vy: ey * sp - 1.5, r: 1.6 + Math.random() * 3, c: cols[ i % cols.length ], flake: ! phone && 0 === i % 5, life: 0, max: 60 + Math.random() * 50, rot: Math.random() * 6 } );
		}
		// 2. Santa hats tossed up at the two sides (a tilt, never a spin).
		var hats = phone ? 2 : ( big ? 6 : 4 );
		for ( var h = 0; h < hats; h++ ) {
			var side = h % 2;
			var hat  = art( 'santa-hat', 'fhe-wl-toss' );
			hat.style.left = Math.round( side ? W * ( 0.005 + 0.04 * Math.random() ) : W * ( 0.955 + 0.04 * Math.random() ) - 72 ) + 'px';
			hat.style.setProperty( '--fhe-wl-dx', Math.round( ( side ? 1 : -1 ) * ( 10 + Math.random() * 40 ) ) + 'px' );
			hat.style.setProperty( '--fhe-wl-up', Math.round( H * ( 0.4 + Math.random() * 0.35 ) ) + 'px' );
			hat.style.setProperty( '--fhe-wl-tilt', Math.round( ( side ? -1 : 1 ) * ( 12 + Math.random() * 14 ) ) + 'deg' );
			hat.style.animationDelay = Math.round( h * 140 + Math.random() * 120 ) + 'ms';
			L.appendChild( hat );
			show.pieces.push( hat );
		}
		// 3. The snowman pops up and cheers; 4. a present loses its lid.
		var sm = el( 'span', 'fhe-wl-cheer fhe-wl-cheer--snowman' );
		sm.appendChild( art( 'snowman' ) );
		L.appendChild( sm );
		show.pieces.push( sm );
		var gp = el( 'span', 'fhe-wl-cheer fhe-wl-cheer--gift' );
		gp.appendChild( present() );
		L.appendChild( gp );
		show.pieces.push( gp );
		// 5. On a wide screen the toy train pulls a copy of the name (the card stays the real one).
		if ( ! phone ) {
			var tr = el( 'span', 'fhe-wl-cheer fhe-wl-cheer--train' );
			tr.appendChild( train( [ 'car', 'gifts', 'caboose' ], d.name || '' ) );
			L.appendChild( tr );
			show.pieces.push( tr );
		}
		doc.body.appendChild( L );
		hidePieces( guarded( d.card ) ); // before the first frame is painted
		show.raf = root.requestAnimationFrame( step );
		var s = show;
		s.timers.push( root.setTimeout( function () { doc.body.classList.remove( 'fhe-wl-chasing' ); }, big ? 4400 : 3600 ) );
		s.timers.push( root.setTimeout( function () {
			if ( show === s ) {
				clearMoment();
			}
		}, big ? 5200 : 4300 ) );
	}

	// A piece vanishes at once when it comes near a guarded place and fades
	// back in when clear. "Near" grows with its speed: 8 px plus twice what it
	// moved since the last frame (60 px before its first move is known), so
	// it is hidden a frame before it could reach one.
	function hidePieces( g ) {
		show.pieces.forEach( function ( p ) {
			var r   = p.getBoundingClientRect();
			var pad = 60;
			if ( p._fheLast ) {
				pad = Math.min( 80, 8 + 2 * Math.max( Math.abs( r.left - p._fheLast.left ), Math.abs( r.top - p._fheLast.top ), Math.abs( r.right - p._fheLast.right ), Math.abs( r.bottom - p._fheLast.bottom ) ) );
			}
			p._fheLast = { left: r.left, top: r.top, right: r.right, bottom: r.bottom };
			p.classList.toggle( 'is-hidden', hits( r, g, pad ) );
		} );
	}

	function step() {
		if ( ! show ) {
			return;
		}
		var g  = guarded( show.card );
		var cx = show.cx;
		var W  = ( cx.canvas ? cx.canvas.width : 0 ) / show.res;
		var H  = ( cx.canvas ? cx.canvas.height : 0 ) / show.res;
		show.n++;
		hidePieces( g );
		cx.clearRect( 0, 0, W, H );
		show.sparks = show.sparks.filter( function ( p ) { return p.life < p.max; } );
		show.sparks.forEach( function ( p ) {
			p.life++;
			p.vx  *= 0.975;
			p.vy   = p.vy * 0.975 + 0.06;
			p.x   += p.vx;
			p.y   += p.vy;
			p.rot += 0.05;
			var a = keepAlpha( p.x, p.y, g, p.flake ? p.r * 2.2 + 1 : p.r + 1 );
			if ( a <= 0 ) {
				return;
			}
			cx.globalAlpha = Math.max( 0, 1 - p.life / p.max ) * a;
			if ( p.flake ) {
				cx.save();
				cx.translate( p.x, p.y );
				cx.rotate( p.rot );
				cx.strokeStyle = '#ffffff';
				cx.lineWidth   = 1.4;
				for ( var k = 0; k < 3; k++ ) {
					cx.rotate( 1.047 );
					cx.beginPath();
					cx.moveTo( -p.r * 2.2, 0 );
					cx.lineTo( p.r * 2.2, 0 );
					cx.stroke();
				}
				cx.restore();
			} else {
				cx.fillStyle = p.c;
				cx.beginPath();
				cx.arc( p.x, p.y, p.r, 0, 6.283 );
				cx.fill();
			}
		} );
		cx.globalAlpha = 1;
		show.raf = root.requestAnimationFrame( step );
	}

	doc.addEventListener( 'fh:moment', function ( e ) {
		var d = ( e && e.detail ) || {};
		if ( 'winner' === d.kind ) {
			winnerMoment( d );
		} else if ( 'start' === d.kind || 'clear' === d.kind ) {
			clearMoment();
		}
	} );

	/* ---- go -------------------------------------------------------------- */
	function go() {
		if ( calm() && doc.body ) {
			doc.body.classList.add( 'fhe-wl-calm' );
		}
		fillAll();
		snowStart();
		if ( root.addEventListener ) {
			var t     = 0;
			var lastW = root.innerWidth;
			root.addEventListener( 'resize', function () {
				root.clearTimeout( t );
				t = root.setTimeout( function () {
					garlands.forEach( drawGarland );
					if ( snow.cv ) {
						snowSize();
					}
					// A phone's address bar changes only the height: the show goes on.
					if ( show && root.innerWidth !== lastW ) {
						clearMoment();
					}
					lastW = root.innerWidth;
				}, 120 );
			} );
		}
		doc.addEventListener( 'visibilitychange', function () {
			if ( ! snow.cv ) {
				return;
			}
			root.cancelAnimationFrame( snow.raf );
			if ( ! doc.hidden ) {
				snow.raf = root.requestAnimationFrame( snowFrame );
			}
		} );
	}
	if ( 'loading' === doc.readyState ) {
		doc.addEventListener( 'DOMContentLoaded', go );
	} else {
		go();
	}

	root.FHEWinterLights = { keepAlpha: keepAlpha, guarded: guarded, clear: clearMoment, fill: fillAll };
}( window ) );
