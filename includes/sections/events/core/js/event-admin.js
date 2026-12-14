/**
 * FisHotel Tools → Events, the Events tab (handle fhe-event-admin):
 *   - a "hidden until" link (like "Use my own seed") opens the fields
 *     behind it; without this script they are simply shown;
 *   - a form with data-fhe-confirm asks its sentence before it is sent
 *     ({field} in it is filled with that field's typed value, as text);
 *   - a Copy button copies its text box;
 *   - a new event's web address word follows its title until the owner
 *     types his own;
 *   - How to enter (0.46.34): once WordPress's editor is on the page the
 *     plain box of the same field is turned off (not posted), and a counter
 *     under the editor says how many letters it holds and, past the most,
 *     how many too many — before the owner presses Save.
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

	/**
	 * Letters as the server counts them (Rich::letters()): the words a
	 * reader sees, blanks run together.
	 */
	function letters( text ) {
		return String( text ).replace( /\uFEFF/g, '' ).replace( /[ \t\n\r\f\v\u00A0]+/g, ' ' ).replace( /^ | $/g, '' ).length;
	}

	function numberWords( n ) {
		return String( n ).replace( /\B(?=(\d{3})+(?!\d))/g, ',' );
	}

	/** The words of rich text, read without running or loading anything in it. */
	function textOf( win, html ) {
		if ( ! win.DOMParser ) {
			return String( html ).replace( /<[^>]*>/g, ' ' );
		}
		var doc = new win.DOMParser().parseFromString( '<body>' + html + '</body>', 'text/html' );
		var out = '';
		each( doc.body.querySelectorAll( 'p, li, h3' ), function ( el ) {
			var own = '';
			for ( var n = el.firstChild; n; n = n.nextSibling ) {
				if ( 'UL' !== n.nodeName && 'OL' !== n.nodeName ) {
					own += n.textContent;
				}
			}
			out += own.replace( /^[ \t\n\r\f\v\u00A0]+|[ \t\n\r\f\v\u00A0]+$/g, '' );
		} );
		return doc.body.querySelector( 'p, li, h3' ) ? out : doc.body.textContent;
	}

	/** A sentence printed by the server with %1$s, %2$s, %3$s filled in (as text). */
	function sentence( words, values ) {
		return String( words || '' ).replace( /%([1-3])\$s/g, function ( m, n ) {
			return values[ n - 1 ];
		} );
	}

	/**
	 * A pasted page's blocks the editor does not keep (big headings, table
	 * cells, quotes, …) made small headings or paragraphs before the editor
	 * reads the paste, so their words never run together. Only tag names
	 * change; the editor and then the server still keep only what they allow.
	 */
	function pasteBlocks( html ) {
		return String( html )
			.replace( /<(\/?)h[1-6](?=[\s>\/])/gi, '<$1h3' )
			.replace( /<(\/?)(?:div|td|th|caption|blockquote|pre|section|article|aside|header|footer|figcaption|dt|dd|address|center)(?=[\s>\/])/gi, '<$1p' );
	}

	function hows( doc, win ) {
		each( doc.querySelectorAll( '[data-fhe-how]' ), function ( box ) {
			var plain = box.querySelector( '[data-fhe-how-plain]' );
			var rich  = box.querySelector( '[data-fhe-how-rich]' );
			var area  = rich ? rich.querySelector( 'textarea' ) : null;
			if ( ! plain || ! area ) {
				return;
			}
			// Only the editor's text is posted now (a disabled box is not sent).
			plain.disabled = true;
			box.className += ' is-rich';
			// The label names the editor now (its own box is off and hidden).
			var label = box.querySelector( '[data-fhe-how-label]' );
			if ( label ) {
				label.setAttribute( 'for', area.id );
			}
			var count = rich.querySelector( '[data-fhe-how-count]' );
			var max   = count ? parseInt( count.getAttribute( 'data-fhe-max' ), 10 ) || 5000 : 5000;
			var show  = function ( n ) {
				if ( ! count ) {
					return;
				}
				var over = n - max;
				count.textContent = over > 0
					? sentence( count.getAttribute( 'data-fhe-over' ), [ numberWords( n ), numberWords( max ), numberWords( over ) ] )
					: sentence( count.getAttribute( 'data-fhe-fits' ), [ numberWords( n ), numberWords( max ) ] );
				count.className = count.className.replace( / ?is-over/g, '' ) + ( over > 0 ? ' is-over' : '' );
			};
			show( letters( textOf( win, area.value ) ) );
			area.addEventListener( 'input', function () {
				show( letters( textOf( win, area.value ) ) );
			} );
			var hook = function ( ed ) {
				if ( ! ed || ed.id !== area.id ) {
					return;
				}
				var again = function () {
					var body = ed.getBody ? ed.getBody() : null;
					show( letters( body ? textOf( win, body.innerHTML ) : '' ) );
				};
				var body = ed.getBody ? ed.getBody() : null;
				if ( body && label ) {
					body.setAttribute( 'aria-label', label.textContent );
				}
				ed.on( 'input keyup change SetContent Undo Redo ExecCommand paste', again );
				ed.on( 'PastePreProcess', function ( e ) {
					if ( e && 'string' === typeof e.content ) {
						e.content = pasteBlocks( e.content );
					}
				} );
				again();
			};
			if ( win.tinymce && win.tinymce.get && win.tinymce.get( area.id ) ) {
				hook( win.tinymce.get( area.id ) );
			} else if ( win.jQuery ) {
				win.jQuery( doc ).on( 'tinymce-editor-init', function ( e, ed ) {
					hook( ed );
				} );
			}
		} );
	}

	function boot() {
		reveals( document );
		confirms( document, window );
		copies( document, window );
		words( document );
		hows( document, window );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
