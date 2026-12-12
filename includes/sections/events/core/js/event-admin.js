/**
 * FisHotel Tools → Events, the Events tab (handle fhe-event-admin):
 *   - a "hidden until" link (like "Use my own seed") opens the fields
 *     behind it; without this script they are simply shown;
 *   - a form with data-fhe-confirm asks its sentence before it is sent
 *     ({field} in it is filled with that field's typed value, as text);
 *   - a Copy button copies its text box;
 *   - a new event's web address word follows its title until the owner
 *     types his own.
 * No request of its own; nothing here writes a name as HTML.
 */
( function () {
	'use strict';

	function each( list, fn ) {
		for ( var i = 0; i < list.length; i++ ) {
			fn( list[ i ] );
		}
	}

	function reveals( doc ) {
		each( doc.querySelectorAll( '.fhe-hidden-until' ), function ( box ) {
			var btn = doc.querySelector( '[aria-controls="' + box.id + '"]' );
			if ( ! btn ) {
				return;
			}
			var open = box.getAttribute( 'data-fhe-open' ) === '1';
			btn.hidden = false;
			box.hidden = ! open;
			btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			btn.addEventListener( 'click', function () {
				var now = box.hidden;
				box.hidden = ! now;
				btn.setAttribute( 'aria-expanded', now ? 'true' : 'false' );
				if ( now ) {
					var f = box.querySelector( 'input, textarea, select' );
					if ( f && f.focus ) {
						f.focus();
					}
				}
			} );
		} );
	}

	/**
	 * A confirm sentence may name a field of its form in braces ({winner}):
	 * it is filled with what is typed there now, as text (confirm() shows
	 * text only). A name the form has no field for stays as it is.
	 */
	function fill( form, say ) {
		return String( say ).replace( /\{([a-z][a-z0-9_]*)\}/g, function ( whole, name ) {
			var f = form.querySelector ? form.querySelector( '[name="' + name + '"]' ) : null;
			return f && 'string' === typeof f.value ? f.value.trim().slice( 0, 80 ) : whole;
		} );
	}

	function confirms( doc, win ) {
		doc.addEventListener( 'submit', function ( e ) {
			var form = e.target;
			var say  = form && form.getAttribute ? form.getAttribute( 'data-fhe-confirm' ) : '';
			if ( say ) {
				say = fill( form, say );
			}
			if ( say && ! win.confirm( say ) ) {
				e.preventDefault();
				if ( e.stopImmediatePropagation ) {
					e.stopImmediatePropagation();
				}
			}
		}, true );
	}

	function copies( doc, win ) {
		each( doc.querySelectorAll( '[data-fhe-copy]' ), function ( btn ) {
			var box = doc.getElementById( btn.getAttribute( 'data-fhe-copy' ) );
			if ( ! box ) {
				return;
			}
			var label = btn.textContent;
			btn.hidden = false;
			btn.addEventListener( 'click', function () {
				var done = function () {
					btn.textContent = 'Copied';
					win.setTimeout( function () {
						btn.textContent = label;
					}, 2000 );
				};
				var old = function () {
					box.focus();
					box.select();
					try {
						if ( doc.execCommand( 'copy' ) ) {
							done();
							return;
						}
					} catch ( err ) {}
					btn.textContent = 'Selected: press Ctrl+C';
				};
				if ( win.navigator && win.navigator.clipboard && win.navigator.clipboard.writeText ) {
					win.navigator.clipboard.writeText( box.value ).then( done, old );
				} else {
					old();
				}
			} );
		} );
	}

	/** "Winter Fun!" → "winter-fun": what the web address word box takes. */
	function word( t ) {
		var s = String( t ).toLowerCase();
		if ( s.normalize ) {
			s = s.normalize( 'NFKD' ).replace( /[\u0300-\u036f]/g, '' );
		}
		return s.replace( /['\u2019]/g, '' ).replace( /[^a-z0-9]+/g, '-' ).replace( /^-+/, '' ).slice( 0, 40 ).replace( /-+$/, '' );
	}

	/**
	 * A new event's web address word follows its title while the owner has
	 * not typed one of his own (a word kept after a refusal counts as his).
	 * A contest's word still "contest-N" (data-fhe-word-default) follows it
	 * too: that word was given by the site, not typed.
	 */
	function words( doc ) {
		each( doc.querySelectorAll( 'input[data-fhe-from-title]' ), function ( box ) {
			var form  = box.closest ? box.closest( 'form' ) : null;
			var title = form ? form.querySelector( 'input[name="title"]' ) : null;
			if ( ! title ) {
				return;
			}
			var own = '' !== box.value && ! ( box.hasAttribute( 'data-fhe-word-default' ) && /^contest-\d+$/.test( box.value ) );
			box.addEventListener( 'input', function () {
				own = '' !== box.value;
			} );
			title.addEventListener( 'input', function () {
				if ( ! own ) {
					box.value = word( title.value );
				}
			} );
		} );
	}

	function boot() {
		reveals( document );
		confirms( document, window );
		copies( document, window );
		words( document );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
