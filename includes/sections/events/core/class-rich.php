<?php
/**
 * A contest's "How to enter" as rich text (0.46.34): what the owner writes
 * in the editor on the Events screens, kept safe for a public page.
 *
 * One layer, our own (no wp_kses, no look at unfiltered_html): clean()
 * reads any text with a small reader of its own and writes it out again in
 * one fixed shape. Nothing of the input is copied through; every tag and
 * every word is written fresh. Kept: p, br, strong (b), em (i), u, ul, ol,
 * li, a with href only, h3 (the "Small heading"; h1–h6 become h3). A span
 * whose style says underline / bold / italic (a paste from a word
 * processor) becomes u / strong / em; the style itself is never kept. Every
 * other tag is dropped with its words kept; script, style, iframe, svg,
 * math … are dropped with everything inside. An href is kept only when
 * Links::url_ok() takes it (entities decoded first); otherwise the words
 * stay without the link. The result is the same when cleaned again.
 *
 * Also: the plain version every other reader keeps using (to_plain()), the
 * rich text of a contest saved before 0.46.34 (from_plain()), the letters
 * counted against the limit (letters()) and the short line on a card
 * (short_line()).
 *
 * Pure (no database, no WordPress function but those Links uses).
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Rich
 */
final class Rich {

	/** The most letters How to enter may hold (the words a reader sees; link addresses not counted). */
	const LETTERS_MAX = 5000;

	/** The most characters of cleaned rich text stored. */
	const STORED_MAX = 60000;

	/** A posted text longer than this is refused before it is read. */
	const POSTED_MAX = 200000;

	/** The most letters of the short line on a card. */
	const SHORT_MAX = 200;

	/** The most list levels (a deeper item joins the last level). */
	const DEPTH_MAX = 3;

	/** The longest address kept as a link. */
	const HREF_MAX = 2000;

	/** Tags dropped with everything inside them, up to their closing tag (or the end). */
	const DROP_WHOLE = array( 'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'textarea', 'title', 'xmp', 'noembed', 'noframes', 'select', 'head', 'canvas', 'video', 'audio', 'applet', 'frameset', 'frame', 'plaintext', 'option', 'datalist', 'map' );

	/** Tags that end a paragraph (their words are kept). */
	const BOUNDARY = array( 'div', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'caption', 'blockquote', 'pre', 'section', 'article', 'aside', 'header', 'footer', 'nav', 'main', 'figure', 'figcaption', 'address', 'dl', 'dt', 'dd', 'hr', 'center', 'details', 'summary', 'fieldset', 'legend', 'form', 'hgroup', 'body', 'html' );

	/** Formatting marks: bit => tag, in the order they nest when written. */
	const MARKS = array(
		1 => 'strong',
		2 => 'em',
		4 => 'u',
	);

	/* ---- the reader's state (one per read) ------------------------------- */

	/** @var object[] Blocks: { k: p|h3, runs } or { k: ul|ol, items }. */
	private $doc = array();

	/** @var object|null The paragraph text goes into now. */
	private $para = null;

	/** @var object[] The lists open now, outermost first. */
	private $lists = array();

	/** @var int List tags ignored for being too deep (their ends are ignored too). */
	private $skipped_lists = 0;

	/** @var array[] Formatting open now: [ name, bits ]. */
	private $fmt = array();

	/** @var string|null The link the words go into now (null: none). */
	private $href = null;

	/** @var bool A link refused for its address is open and has had no words yet. */
	private $refused = false;

	/** @var int Links with words taken out in this read. */
	private $taken = 0;

	/** @var int Links with words taken out by the last read (clean_counted()). */
	private static $dropped = 0;

	/**
	 * Not made from outside: read() makes one per text.
	 */
	private function __construct() {
	}

	/* ---- what the rest of the section calls ------------------------------ */

	/**
	 * The text cleaned, in the one shape stored. clean( clean( x ) ) === clean( x ).
	 *
	 * @param mixed $html Any text.
	 * @return string
	 */
	public static function clean( $html ) {
		return self::write( self::read( $html ), false );
	}

	/**
	 * The text cleaned, and how many links with words were taken out (an
	 * address that is not a web address, or link words naming another
	 * address): the owner is told after a save.
	 *
	 * @param mixed $html Any text.
	 * @return array [ string clean, int links taken out ].
	 */
	public static function clean_counted( $html ) {
		$clean = self::write( self::read( $html ), false );
		return array( $clean, self::$dropped );
	}

	/**
	 * The text as a page prints it: cleaned again, a link to another site
	 * with rel="nofollow noopener".
	 *
	 * @param mixed $html Stored rich text.
	 * @return string
	 */
	public static function page( $html ) {
		return self::write( self::read( $html ), true );
	}

	/**
	 * A contest's rich How to enter ('' when it has none: saved before 0.46.34).
	 *
	 * @param array $c Contest.
	 * @return string
	 */
	public static function of( array $c ) {
		$r = $c['how_to_enter_rich'] ?? '';
		// Longer than a save can store (only a hand edit of the database gets there): treated as
		// absent, so the plain text prints and no page has to read it.
		return is_string( $r ) && strlen( $r ) <= self::STORED_MAX ? trim( $r ) : '';
	}

	/**
	 * The plain version: paragraphs and headings as lines with a blank line
	 * between them, a line break as a new line, list items as lines with "- "
	 * or "1. " in front (two spaces more per level), a link as
	 * [words](address) (or "words (address)" when the words would not read
	 * back as a link), bold / italic / underline dropped, entities decoded.
	 *
	 * @param mixed $html Rich text.
	 * @return string
	 */
	public static function to_plain( $html ) {
		$parts = array();
		foreach ( self::read( $html ) as $b ) {
			if ( isset( $b->items ) ) {
				$parts[] = implode( "\n", self::plain_list( $b, 0 ) );
			} else {
				$parts[] = self::plain_runs( $b->runs, '' );
			}
		}
		return implode( "\n\n", $parts );
	}

	/**
	 * Rich text from plain text (a contest saved before 0.46.34; the box
	 * without JavaScript): a blank line ends a paragraph, a line break stays
	 * one; "- ", "* ", "• " lines a bulleted list, "1. " / "1) " a numbered
	 * one (two spaces more per level nests it), and a list goes on across
	 * blank lines between its items ("1. a", blank line, "2. b" is one
	 * numbered list); [words](address) and [words] (address) a link on the
	 * words, a bare address a link on the whole address. Everything else is
	 * words.
	 *
	 * @param mixed $text Plain text.
	 * @return string Cleaned rich text.
	 */
	public static function from_plain( $text ) {
		$t     = str_replace( array( "\r\n", "\r" ), "\n", self::scrub( (string) $text ) );
		$html  = '';
		$para  = array();
		$items = array();
		$gap   = false; // A blank line since the last list item (the list may still go on).
		foreach ( explode( "\n", $t ) as $line ) {
			$line = rtrim( str_replace( "\t", '  ', $line ) );
			if ( '' === trim( $line ) ) {
				$html .= self::para_html( $para );
				$para  = array();
				$gap   = true;
				continue;
			}
			if ( preg_match( '/^( *)([-*]|\x{2022}|\d{1,3}[.)])[ ]+(\S.*)$/u', $line, $m ) ) {
				$html   .= self::para_html( $para );
				$para    = array();
				$gap     = false;
				$items[] = array( min( self::DEPTH_MAX - 1, intdiv( strlen( $m[1] ), 2 ) ), ctype_digit( $m[2][0] ) ? 'ol' : 'ul', self::inline_html( $m[3] ) );
				continue;
			}
			if ( $items && ! $gap && preg_match( '/^ {2,}\S/', $line ) ) {
				$items[ count( $items ) - 1 ][2] .= '<br>' . self::inline_html( trim( $line ) );
				continue;
			}
			$html  .= self::list_html( $items );
			$items  = array();
			$gap    = false;
			$para[] = self::inline_html( trim( $line ) );
		}
		return self::clean( $html . self::para_html( $para ) . self::list_html( $items ) );
	}

	/**
	 * Letters counted against LETTERS_MAX: the words a reader sees, blanks
	 * run together, link addresses not counted.
	 *
	 * @param mixed $html Rich text.
	 * @return int
	 */
	public static function letters( $html ) {
		$n = 0;
		foreach ( self::containers( self::read( $html ) ) as $runs ) {
			foreach ( $runs as $r ) {
				if ( ! isset( $r['br'] ) ) {
					$n += self::len( $r['t'] );
				}
			}
		}
		return $n;
	}

	/**
	 * The short line a contest card shows: the first paragraph or list item
	 * (a small heading only when nothing follows it), words only, at most
	 * SHORT_MAX letters, cut at a blank with "…". Plain text: the caller
	 * escapes it.
	 *
	 * @param mixed $html Rich text.
	 * @return string
	 */
	public static function short_line( $html ) {
		$t = '';
		foreach ( self::short_parts( $html ) as $p ) {
			$t .= $p[0];
		}
		return $t;
	}

	/**
	 * The same short line as a page prints it: its links kept (another
	 * site's with rel="nofollow noopener"), no bold or italic. '' when none.
	 *
	 * @param mixed $html Rich text.
	 * @return string HTML.
	 */
	public static function short_html( $html ) {
		$o = '';
		foreach ( self::short_parts( $html ) as $p ) {
			$o .= null === $p[1] ? self::esc( $p[0] ) : '<a href="' . esc_url( $p[1] ) . '"' . Links::rel( $p[1] ) . '>' . self::esc( $p[0] ) . '</a>';
		}
		return $o;
	}

	/**
	 * The short line's parts: [ words, address or null ].
	 *
	 * @param mixed $html Rich text.
	 * @return array[]
	 */
	private static function short_parts( $html ) {
		$blocks = self::read( $html );
		$runs   = null;
		foreach ( $blocks as $i => $b ) {
			if ( isset( $b->items ) ) {
				$c    = self::containers( array( $b ) );
				$runs = $c ? $c[0] : null;
			} elseif ( 'h3' !== $b->k || count( $blocks ) === $i + 1 ) {
				$runs = $b->runs;
			}
			if ( $runs ) {
				break;
			}
		}
		$parts = array();
		foreach ( (array) $runs as $r ) {
			$t = isset( $r['br'] ) ? ' ' : str_replace( "\u{00A0}", ' ', $r['t'] );
			$h = isset( $r['br'] ) ? null : $r['h'];
			$n = count( $parts );
			if ( $n && $parts[ $n - 1 ][1] === $h ) {
				$parts[ $n - 1 ][0] .= $t;
			} else {
				$parts[] = array( $t, $h );
			}
		}
		$all = '';
		foreach ( $parts as $p ) {
			$all .= $p[0];
		}
		if ( self::len( $all ) <= self::SHORT_MAX ) {
			return $parts;
		}
		$cut = self::sub( $all, self::SHORT_MAX - 1 );
		$sp  = strrpos( $cut, ' ' );
		if ( false !== $sp && $sp > strlen( $cut ) / 2 ) {
			$cut = substr( $cut, 0, $sp );
		}
		$left = strlen( rtrim( $cut, ' ,.;:' ) );
		$out  = array();
		foreach ( $parts as $p ) {
			if ( $left <= 0 ) {
				break;
			}
			$out[] = array( substr( $p[0], 0, $left ), $p[1] );
			$left -= strlen( $p[0] );
		}
		$out[] = array( '…', null );
		return $out;
	}

	/* ---- reading --------------------------------------------------------- */

	/**
	 * Any text read into blocks, tidied (empty parts left out).
	 *
	 * @param mixed $html Text.
	 * @return object[]
	 */
	private static function read( $html ) {
		$me = new self();
		$me->scan( self::scrub( is_scalar( $html ) ? (string) $html : '' ) );
		$taken         = 0;
		$blocks        = self::prune( $me->doc, $taken );
		self::$dropped = $me->taken + $taken;
		return $blocks;
	}

	/**
	 * Valid UTF-8 only (a broken byte is left out), no null byte.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function scrub( $s ) {
		$s = str_replace( "\0", '', (string) $s );
		if ( '' === $s || 1 === preg_match( '//u', $s ) ) {
			return $s;
		}
		$ok = '(?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})';
		$out = preg_replace( '/(' . $ok . '+)|./s', '$1', $s );
		return null === $out ? '' : $out;
	}

	/**
	 * One pass over the text: words, tags, comments.
	 *
	 * @param string $s Text (valid UTF-8).
	 */
	private function scan( $s ) {
		$len  = strlen( $s );
		$from = 0; // Where the words not yet handed on start.
		$i    = 0;
		while ( $i < $len ) {
			$lt = strpos( $s, '<', $i );
			if ( false === $lt ) {
				break;
			}
			$next = $this->tag( $s, $lt, $len, $from );
			if ( $next < 0 ) {
				$i = $lt + 1; // Not a tag: the "<" stays in the words.
				continue;
			}
			$from = $next;
			$i    = $next;
		}
		if ( $from < $len ) {
			$this->words( substr( $s, $from ) );
		}
	}

	/**
	 * What starts at a "<": a tag or a comment (the words before it are
	 * handed on first), or -1 for a plain "<" that stays in the words.
	 *
	 * @param string $s    Text.
	 * @param int    $at   Where the "<" is.
	 * @param int    $len  Length of the text.
	 * @param int    $from Where the words before it start.
	 * @return int Where to go on, or -1.
	 */
	private function tag( $s, $at, $len, $from ) {
		$words = function () use ( $s, $at, $from ) {
			if ( $at > $from ) {
				$this->words( substr( $s, $from, $at - $from ) );
			}
		};
		if ( '<!--' === substr( $s, $at, 4 ) ) {
			$words();
			$end = strpos( $s, '-->', $at + 4 );
			return false === $end ? $len : $end + 3;
		}
		$next = $at + 1 < $len ? $s[ $at + 1 ] : '';
		if ( '!' === $next || '?' === $next ) {
			$words();
			$end = strpos( $s, '>', $at );
			return false === $end ? $len : $end + 1;
		}
		if ( '/' === $next ) {
			if ( preg_match( '#\G</([A-Za-z][A-Za-z0-9]{0,30})(?:[\s/][^<>]*+)?>#', $s, $m, 0, $at ) ) {
				$words();
				$this->end_tag( strtolower( $m[1] ) );
				return $at + strlen( $m[0] );
			}
			return -1;
		}
		// Quick refusal (no pattern run): another "<" before any ">" or quote cannot be a tag.
		$skip = strcspn( $s, '<>"\'', $at + 1 );
		if ( $at + 1 + $skip < $len && '<' === $s[ $at + 1 + $skip ] ) {
			return -1;
		}
		if ( ! preg_match( '#\G<([A-Za-z][A-Za-z0-9]{0,30})((?:[^<>"\']++|"[^"]*+"|\'[^\']*+\')*+)>#', $s, $m, 0, $at ) ) {
			return -1;
		}
		$words();
		$name = strtolower( $m[1] );
		$next = $at + strlen( $m[0] );
		if ( in_array( $name, self::DROP_WHOLE, true ) ) {
			return self::past_end_of( $s, $name, $next, $len );
		}
		$this->start_tag( $name, (string) $m[2] );
		return $next;
	}

	/**
	 * Where a dropped tag's content ends: after its closing tag, or the end.
	 *
	 * @param string $s    Text.
	 * @param string $name Tag.
	 * @param int    $from Where its content starts.
	 * @param int    $len  Length of the text.
	 * @return int
	 */
	private static function past_end_of( $s, $name, $from, $len ) {
		if ( 'plaintext' === $name ) {
			return $len;
		}
		$at = $from;
		while ( false !== ( $p = stripos( $s, '</' . $name, $at ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$after = $p + 2 + strlen( $name );
			$c     = $after < $len ? $s[ $after ] : '>';
			if ( '>' === $c || '/' === $c || ctype_space( $c ) ) {
				$gt = strpos( $s, '>', $after );
				return false === $gt ? $len : $gt + 1;
			}
			$at = $after;
		}
		return $len;
	}

	/**
	 * A tag's attributes (the first of a name wins), values decoded.
	 *
	 * @param string $a The text between the name and ">".
	 * @return string[]
	 */
	private static function attrs( $a ) {
		$out = array();
		if ( preg_match_all( '#([^\s"\'>/=]++)(?:\s*+=\s*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\s"\'=<>`]++)))?#', (string) $a, $mm, PREG_SET_ORDER ) ) {
			foreach ( $mm as $m ) {
				$k = strtolower( $m[1] );
				if ( isset( $out[ $k ] ) ) {
					continue;
				}
				$v         = isset( $m[4] ) && '' !== $m[4] ? $m[4] : ( isset( $m[3] ) && '' !== $m[3] ? $m[3] : ( $m[2] ?? '' ) );
				$out[ $k ] = html_entity_decode( $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
		return $out;
	}

	/**
	 * The marks a style asks for (underline, bold, italic), as bits.
	 *
	 * @param string $style The style text.
	 * @return int
	 */
	private static function style_bits( $style ) {
		$s    = strtolower( (string) $style );
		$bits = 0;
		if ( preg_match( '/font-weight\s*:\s*(bold|bolder|[6-9]00)/', $s ) ) {
			$bits |= 1;
		}
		if ( preg_match( '/font-style\s*:\s*(italic|oblique)/', $s ) ) {
			$bits |= 2;
		}
		if ( preg_match( '/text-decoration[a-z-]*\s*:[^;]*underline/', $s ) ) {
			$bits |= 4;
		}
		return $bits;
	}

	/**
	 * A start tag.
	 *
	 * @param string $name  Tag (lower case).
	 * @param string $attrs Its attributes, as written.
	 */
	private function start_tag( $name, $attrs ) {
		switch ( $name ) {
			case 'p':
				$this->block_start( 'p' );
				return;
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				$this->block_start( 'h3' );
				return;
			case 'br':
				$t = $this->target( true );
				$t->runs[] = array( 'br' => 1 );
				return;
			case 'ul':
			case 'ol':
				$this->list_start( $name );
				return;
			case 'li':
				$this->item_start();
				return;
			case 'a':
				$a             = self::attrs( $attrs );
				$this->href    = self::href_ok( $a['href'] ?? '' );
				$this->refused = null === $this->href && '' !== trim( (string) ( $a['href'] ?? '' ) );
				return;
			case 'b':
			case 'strong':
				$a    = self::attrs( $attrs );
				$bits = isset( $a['style'] ) && preg_match( '/font-weight\s*:\s*(normal|lighter|[1-4]00)/i', $a['style'] ) ? 0 : 1;
				$this->fmt_push( 'strong', $bits );
				return;
			case 'i':
			case 'em':
				$this->fmt_push( 'em', 2 );
				return;
			case 'u':
			case 'ins':
				$this->fmt_push( 'u', 4 );
				return;
			case 'span':
				$a = self::attrs( $attrs );
				$this->fmt_push( 'span', self::style_bits( $a['style'] ?? '' ) );
				return;
		}
		if ( in_array( $name, self::BOUNDARY, true ) ) {
			$this->boundary();
		}
	}

	/**
	 * An end tag.
	 *
	 * @param string $name Tag (lower case).
	 */
	private function end_tag( $name ) {
		switch ( $name ) {
			case 'p':
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				if ( ! $this->lists ) {
					$this->para = null;
				} else {
					$this->item_break(); // A paragraph or heading inside a list item: its words end a line.
				}
				return;
			case 'ul':
			case 'ol':
				if ( $this->skipped_lists > 0 ) {
					$this->skipped_lists--;
				} elseif ( $this->lists ) {
					array_pop( $this->lists );
				}
				return;
			case 'li':
				$it = $this->last_item();
				if ( $it ) {
					$it->open = false;
				}
				return;
			case 'a':
				$this->href    = null;
				$this->refused = false;
				return;
			case 'b':
			case 'strong':
				$this->fmt_pop( 'strong' );
				return;
			case 'i':
			case 'em':
				$this->fmt_pop( 'em' );
				return;
			case 'u':
			case 'ins':
				$this->fmt_pop( 'u' );
				return;
			case 'span':
				$this->fmt_pop( 'span' );
				return;
		}
		if ( in_array( $name, self::BOUNDARY, true ) ) {
			$this->boundary();
		}
	}

	/**
	 * Formatting opens (at most 64 open at once; more are ignored).
	 *
	 * @param string $name Its name.
	 * @param int    $bits Its marks.
	 */
	private function fmt_push( $name, $bits ) {
		if ( count( $this->fmt ) < 64 ) {
			$this->fmt[] = array( $name, $bits );
		}
	}

	/**
	 * The latest formatting of that name closes (an unmatched end is ignored).
	 *
	 * @param string $name Its name.
	 */
	private function fmt_pop( $name ) {
		for ( $i = count( $this->fmt ) - 1; $i >= 0; $i-- ) {
			if ( $name === $this->fmt[ $i ][0] ) {
				array_splice( $this->fmt, $i, 1 );
				return;
			}
		}
	}

	/**
	 * The marks open now.
	 *
	 * @return int
	 */
	private function bits() {
		$b = 0;
		foreach ( $this->fmt as $f ) {
			$b |= (int) $f[1];
		}
		return $b;
	}

	/**
	 * An address kept as a link, or null.
	 *
	 * @param string $raw Decoded href.
	 * @return string|null
	 */
	private static function href_ok( $raw ) {
		$url = trim( (string) $raw, " \t\n\r\f" );
		return '' !== $url && strlen( $url ) <= self::HREF_MAX && Links::url_ok( $url ) ? $url : null;
	}

	/**
	 * Words between tags (entities decoded, controls left out).
	 *
	 * @param string $raw As written.
	 */
	private function words( $raw ) {
		$t = html_entity_decode( (string) $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$t = (string) preg_replace( '/[\x00-\x08\x0B\x0E-\x1F\x7F\x{0080}-\x{009F}\x{FEFF}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $t );
		if ( '' === $t ) {
			return;
		}
		$blank = '' === trim( $t, " \t\n\r\f\x0B" );
		if ( $this->refused && '' !== trim( str_replace( "\u{00A0}", ' ', $t ) ) ) {
			$this->taken++;
			$this->refused = false;
		}
		$target = $this->target( ! $blank );
		if ( ! $target ) {
			return;
		}
		$target->runs[] = array(
			't' => $t,
			'm' => $this->bits(),
			'h' => $this->href,
		);
	}

	/**
	 * Where words go now; with $make, a paragraph or list item is opened
	 * when none takes words.
	 *
	 * @param bool $make Open one when needed.
	 * @return object|null
	 */
	private function target( $make ) {
		if ( $this->lists ) {
			$l  = $this->lists[ count( $this->lists ) - 1 ];
			$it = $l->items ? $l->items[ count( $l->items ) - 1 ] : null;
			if ( $it && $it->open && ! $it->lists ) {
				return $it;
			}
			if ( ! $make ) {
				return null;
			}
			if ( $it ) {
				$it->open = false;
			}
			$it         = self::item();
			$l->items[] = $it;
			return $it;
		}
		if ( $this->para ) {
			return $this->para;
		}
		if ( ! $make ) {
			return null;
		}
		$this->para  = (object) array(
			'k'    => 'p',
			'runs' => array(),
		);
		$this->doc[] = $this->para;
		return $this->para;
	}

	/**
	 * A new list item.
	 *
	 * @return object
	 */
	private static function item() {
		return (object) array(
			'runs'  => array(),
			'lists' => array(),
			'open'  => true,
		);
	}

	/**
	 * The last item of the innermost list, if any.
	 *
	 * @return object|null
	 */
	private function last_item() {
		if ( ! $this->lists ) {
			return null;
		}
		$l = $this->lists[ count( $this->lists ) - 1 ];
		return $l->items ? $l->items[ count( $l->items ) - 1 ] : null;
	}

	/**
	 * Inside a list item a block becomes a line break; outside, a new block.
	 *
	 * @param string $k p or h3.
	 */
	private function block_start( $k ) {
		if ( $this->lists ) {
			$this->item_break();
			return;
		}
		$this->para  = (object) array(
			'k'    => $k,
			'runs' => array(),
		);
		$this->doc[] = $this->para;
	}

	/**
	 * A tag that ends a paragraph (a line break inside a list item).
	 */
	private function boundary() {
		if ( $this->lists ) {
			$this->item_break();
			return;
		}
		$this->para = null;
	}

	/**
	 * A line break in the open list item that has words.
	 */
	private function item_break() {
		$it = $this->last_item();
		if ( $it && $it->open && ! $it->lists && $it->runs ) {
			$it->runs[] = array( 'br' => 1 );
		}
	}

	/**
	 * A list opens: at the top, or inside the last item of the list open now.
	 *
	 * @param string $k ul or ol.
	 */
	private function list_start( $k ) {
		$l = (object) array(
			'k'     => $k,
			'items' => array(),
		);
		if ( ! $this->lists ) {
			$this->para    = null;
			$this->doc[]   = $l;
			$this->lists[] = $l;
			return;
		}
		if ( count( $this->lists ) >= self::DEPTH_MAX ) {
			$this->skipped_lists++;
			return;
		}
		$parent = $this->lists[ count( $this->lists ) - 1 ];
		$it     = $parent->items ? $parent->items[ count( $parent->items ) - 1 ] : null;
		if ( ! $it ) {
			$it              = self::item();
			$parent->items[] = $it;
		}
		$it->lists[]   = $l;
		$this->lists[] = $l;
	}

	/**
	 * A list item opens (in a bulleted list of its own when no list is open).
	 */
	private function item_start() {
		if ( ! $this->lists ) {
			$this->list_start( 'ul' );
		}
		$l  = $this->lists[ count( $this->lists ) - 1 ];
		$it = $l->items ? $l->items[ count( $l->items ) - 1 ] : null;
		if ( $it ) {
			$it->open = false;
		}
		$l->items[] = self::item();
	}

	/* ---- tidying --------------------------------------------------------- */

	/**
	 * Blocks with their runs tidied; empty ones left out.
	 *
	 * @param object[] $blocks Blocks.
	 * @param int      $taken  Links taken out by linked() are added here.
	 * @return object[]
	 */
	private static function prune( array $blocks, &$taken ) {
		$out = array();
		foreach ( $blocks as $b ) {
			if ( isset( $b->items ) ) {
				$l = self::prune_list( $b, $taken );
				if ( $l ) {
					$out[] = $l;
				}
				continue;
			}
			$runs = self::linked( self::tidy( $b->runs ), $taken );
			if ( $runs ) {
				$out[] = (object) array(
					'k'    => $b->k,
					'runs' => $runs,
				);
			}
		}
		return $out;
	}

	/**
	 * A list with its items tidied (null when nothing is left).
	 *
	 * @param object $l     List.
	 * @param int    $taken Links taken out by linked() are added here.
	 * @return object|null
	 */
	private static function prune_list( $l, &$taken ) {
		$items = array();
		foreach ( $l->items as $it ) {
			$runs  = self::linked( self::tidy( $it->runs ), $taken );
			$lists = array();
			foreach ( $it->lists as $sub ) {
				$sub = self::prune_list( $sub, $taken );
				if ( $sub ) {
					$lists[] = $sub;
				}
			}
			if ( $runs || $lists ) {
				$items[] = (object) array(
					'runs'  => $runs,
					'lists' => $lists,
				);
			}
		}
		return $items ? (object) array(
			'k'     => $l->k,
			'items' => $items,
		) : null;
	}

	/**
	 * One block's runs: blanks run together (none at the start, at the end
	 * or around a line break), a blank run loses its marks and link, no line
	 * break at the start or end and at most two in a row, neighbours with
	 * the same marks and link joined (a no-break space is a blank); nothing
	 * at all when only blanks are left.
	 *
	 * @param array[] $runs Runs.
	 * @return array[]
	 */
	private static function tidy( array $runs ) {
		$out   = array();
		$space = true;
		foreach ( $runs as $r ) {
			if ( isset( $r['br'] ) ) {
				self::rtrim_last( $out );
				$out[] = array( 'br' => 1 );
				$space = true;
				continue;
			}
			// A no-break space counts as a blank (the editor types one before bold words).
			$t = (string) preg_replace( '/[ \t\n\r\f\x0B\x{00A0}]+/u', ' ', $r['t'] );
			if ( $space ) {
				$t = ltrim( $t, ' ' );
			}
			if ( '' === $t ) {
				continue;
			}
			$space = ' ' === substr( $t, -1 );
			$r['t'] = $t;
			if ( ' ' === $t ) {
				$r['m'] = 0;
				$r['h'] = null;
			}
			$out[] = $r;
		}
		self::rtrim_last( $out );
		while ( $out && isset( $out[0]['br'] ) ) {
			array_shift( $out );
		}
		while ( $out && isset( $out[ count( $out ) - 1 ]['br'] ) ) {
			array_pop( $out );
		}
		$seen = false;
		foreach ( $out as $r ) {
			$seen = $seen || ( ! isset( $r['br'] ) && '' !== trim( str_replace( "\u{00A0}", ' ', $r['t'] ), ' ' ) );
		}
		if ( ! $seen ) {
			return array(); // Only blanks (an empty paragraph of the editor is a no-break space).
		}
		$joined = array();
		$brs    = 0;
		foreach ( $out as $r ) {
			if ( isset( $r['br'] ) ) {
				if ( ++$brs <= 2 ) {
					$joined[] = $r;
				}
				continue;
			}
			$brs  = 0;
			$last = $joined ? count( $joined ) - 1 : -1;
			if ( $last >= 0 && ! isset( $joined[ $last ]['br'] ) && $joined[ $last ]['m'] === $r['m'] && $joined[ $last ]['h'] === $r['h'] ) {
				$joined[ $last ]['t'] .= $r['t'];
				continue;
			}
			$joined[] = $r;
		}
		return $joined;
	}

	/**
	 * One block's links made honest and complete (runs already tidied):
	 * - a link whose words are or hold an address other than the one it
	 *   goes to loses the link (its words stay): a page never shows one
	 *   address and goes to another (Links refuses words with "://" the same
	 *   way). Words that look like an address are those holding "://", and
	 *   those that are a site's name with a path ("other.example/login") or
	 *   start with "www."; words that are the address itself (typed or pasted
	 *   and made a link by the editor) stay a link, a trailing "/" aside, and
	 *   so do words that are the address shown short as Links shows it;
	 * - words outside a link that Links reads as a link — a whole web
	 *   address, or [words](address) typed by hand — become one, as the
	 *   plain box made them (an address keeps its whole self as its words).
	 * Cleaning the result again changes nothing.
	 *
	 * @param array[] $runs  Runs (tidied).
	 * @param int     $taken Links taken out are added here.
	 * @return array[]
	 */
	private static function linked( array $runs, &$taken ) {
		// Until nothing changes: a link made from words can join a link next to it that goes to the
		// same address, and the two together may then name another address (a few rounds at most).
		for ( $round = 0; $round < 8; $round++ ) {
			$dropped = self::honest( $runs );
			$taken  += $round ? 0 : $dropped;
			$made    = false;
			$out     = array();
			foreach ( $runs as $r ) {
				if ( isset( $r['br'] ) || null !== $r['h'] || ( false === strpos( $r['t'], '://' ) && false === strpos( $r['t'], '](' ) && false === strpos( $r['t'], '] (' ) ) ) {
					$out[] = $r;
					continue;
				}
				foreach ( Links::parts( $r['t'], true ) as $p ) {
					$made  = $made || isset( $p['href'] );
					$out[] = array(
						't' => isset( $p['href'] ) ? $p['words'] : $p['text'],
						'm' => $r['m'],
						'h' => isset( $p['href'] ) ? $p['href'] : null,
					);
				}
			}
			if ( ! $dropped && ! $made ) {
				return $out;
			}
			$runs = self::tidy( $out );
		}
		return $runs;
	}

	/**
	 * Links whose words name another address lose the link (their words
	 * stay): see linked().
	 *
	 * @param array[] $runs Runs (changed in place).
	 * @return int How many links lost.
	 */
	private static function honest( array &$runs ) {
		$n       = count( $runs );
		$dropped = 0;
		for ( $i = 0; $i < $n; ) {
			if ( isset( $runs[ $i ]['br'] ) || null === $runs[ $i ]['h'] ) {
				$i++;
				continue;
			}
			$h     = $runs[ $i ]['h'];
			$words = '';
			for ( $j = $i; $j < $n && ! isset( $runs[ $j ]['br'] ) && $h === $runs[ $j ]['h']; $j++ ) {
				$words .= $runs[ $j ]['t'];
			}
			$words = trim( str_replace( "\u{00A0}", ' ', $words ) );
			if ( false !== strpos( $words, '://' ) ? rtrim( $words, '/' ) !== rtrim( $h, '/' ) : ( Links::shown( $h ) !== $words && 1 === preg_match( '#^(?:www\.\S+|[a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,}(?::[0-9]+)?/\S*)$#i', $words ) && self::site_path( $words ) !== self::site_path( $h ) ) ) {
				$dropped++;
				for ( $k = $i; $k < $j; $k++ ) {
					$runs[ $k ]['h'] = null;
				}
			}
			$i = $j;
		}
		return $dropped;
	}

	/**
	 * An address without its scheme, "www." and a trailing "/", the site's
	 * name in small letters: "Forum.example/t/1" and "https://forum.example/t/1/"
	 * are the same.
	 *
	 * @param string $a Address or words.
	 * @return string
	 */
	private static function site_path( $a ) {
		$a = (string) preg_replace( '#^(?:https?://)?(?:www\.)?#i', '', trim( (string) $a ) );
		$c = strcspn( $a, '/?#' );
		return rtrim( strtolower( substr( $a, 0, $c ) ) . substr( $a, $c ), '/' );
	}

	/**
	 * The last run, if words, without blanks at its end (gone when empty).
	 *
	 * @param array[] $out Runs so far.
	 */
	private static function rtrim_last( array &$out ) {
		$i = count( $out ) - 1;
		if ( $i < 0 || isset( $out[ $i ]['br'] ) ) {
			return;
		}
		$out[ $i ]['t'] = rtrim( $out[ $i ]['t'], ' ' );
		if ( '' === $out[ $i ]['t'] ) {
			array_pop( $out );
		}
	}

	/**
	 * Every paragraph, heading and list item's runs, in reading order.
	 *
	 * @param object[] $blocks Blocks.
	 * @return array[]
	 */
	private static function containers( array $blocks ) {
		$out = array();
		foreach ( $blocks as $b ) {
			if ( isset( $b->items ) ) {
				foreach ( $b->items as $it ) {
					if ( $it->runs ) {
						$out[] = $it->runs;
					}
					$out = array_merge( $out, self::containers( $it->lists ) );
				}
			} else {
				$out[] = $b->runs;
			}
		}
		return $out;
	}

	/* ---- writing --------------------------------------------------------- */

	/**
	 * Blocks written out.
	 *
	 * @param object[] $blocks Blocks.
	 * @param bool     $page   For a page (rel on another site's links).
	 * @return string
	 */
	private static function write( array $blocks, $page ) {
		$out = array();
		foreach ( $blocks as $b ) {
			$out[] = isset( $b->items ) ? self::write_list( $b, $page ) : '<' . $b->k . '>' . self::write_runs( $b->runs, $page ) . '</' . $b->k . '>';
		}
		return implode( "\n", $out );
	}

	/**
	 * A list written out.
	 *
	 * @param object $l    List.
	 * @param bool   $page For a page.
	 * @return string
	 */
	private static function write_list( $l, $page ) {
		$o = '<' . $l->k . '>';
		foreach ( $l->items as $it ) {
			$o .= '<li>' . self::write_runs( $it->runs, $page );
			foreach ( $it->lists as $sub ) {
				$o .= self::write_list( $sub, $page );
			}
			$o .= '</li>';
		}
		return $o . '</' . $l->k . '>';
	}

	/**
	 * Runs written out: a link outermost, then strong, em, u.
	 *
	 * @param array[] $runs Runs.
	 * @param bool    $page For a page.
	 * @return string
	 */
	private static function write_runs( array $runs, $page ) {
		$o    = '';
		$open = array();
		$href = null;
		foreach ( $runs as $r ) {
			$br   = isset( $r['br'] );
			$want = $br ? null : $r['h'];
			$bits = $br ? 0 : (int) $r['m'];
			if ( $want !== $href ) {
				while ( $open ) {
					$o .= '</' . array_pop( $open ) . '>';
				}
				if ( null !== $href ) {
					$o .= '</a>';
				}
				if ( null !== $want ) {
					$o .= $page ? '<a href="' . esc_url( $want ) . '"' . Links::rel( $want ) . '>' : '<a href="' . self::esc( $want ) . '">';
				}
				$href = $want;
			}
			$names = array();
			foreach ( self::MARKS as $bit => $name ) {
				if ( $bits & $bit ) {
					$names[] = $name;
				}
			}
			$k = 0;
			while ( $k < count( $open ) && $k < count( $names ) && $open[ $k ] === $names[ $k ] ) {
				$k++;
			}
			while ( count( $open ) > $k ) {
				$o .= '</' . array_pop( $open ) . '>';
			}
			for ( $j = $k; $j < count( $names ); $j++ ) {
				$o     .= '<' . $names[ $j ] . '>';
				$open[] = $names[ $j ];
			}
			$o .= $br ? '<br>' : self::esc( $r['t'] );
		}
		while ( $open ) {
			$o .= '</' . array_pop( $open ) . '>';
		}
		return null !== $href ? $o . '</a>' : $o;
	}

	/**
	 * Words for HTML: & < > " ' and nothing else encoded.
	 *
	 * @param string $t Words.
	 * @return string
	 */
	private static function esc( $t ) {
		return htmlspecialchars( (string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/* ---- the plain version ----------------------------------------------- */

	/**
	 * A list's lines.
	 *
	 * @param object $l     List.
	 * @param int    $level Level (0 at the top).
	 * @return string[]
	 */
	private static function plain_list( $l, $level ) {
		$lines = array();
		$n     = 0;
		$ind   = str_repeat( '  ', $level );
		foreach ( $l->items as $it ) {
			$n++;
			$mark    = 'ol' === $l->k ? $n . '. ' : '- ';
			$lines[] = rtrim( $ind . $mark . self::plain_runs( $it->runs, $ind . str_repeat( ' ', strlen( $mark ) ) ) );
			foreach ( $it->lists as $sub ) {
				$lines = array_merge( $lines, self::plain_list( $sub, $level + 1 ) );
			}
		}
		return $lines;
	}

	/**
	 * One block's words as plain text.
	 *
	 * @param array[] $runs   Runs.
	 * @param string  $indent What a line after a line break starts with.
	 * @return string
	 */
	private static function plain_runs( array $runs, $indent ) {
		$o     = '';
		$words = '';
		$href  = null;
		$flush = function () use ( &$o, &$words, &$href ) {
			if ( null !== $href ) {
				$o .= self::plain_link( $words, $href );
			}
			$words = '';
			$href  = null;
		};
		foreach ( $runs as $r ) {
			if ( isset( $r['br'] ) ) {
				$flush();
				$o .= "\n" . $indent;
				continue;
			}
			$t = str_replace( "\u{00A0}", ' ', $r['t'] );
			if ( null === $r['h'] ) {
				$flush();
				$o .= $t;
				continue;
			}
			if ( $r['h'] !== $href ) {
				$flush();
				$href = $r['h'];
			}
			$words .= $t;
		}
		$flush();
		return $o;
	}

	/**
	 * A link as plain text: [words](address) when Links reads it back as
	 * the same link, else the address after the words.
	 *
	 * @param string $words Words.
	 * @param string $url   Address.
	 * @return string
	 */
	private static function plain_link( $words, $url ) {
		$w = trim( $words );
		if ( '' === $w ) {
			return $url;
		}
		if ( false !== strpos( $w, '://' ) ) {
			return rtrim( $w, '/' ) === rtrim( $url, '/' ) ? $url : $w . ' (' . $url . ')';
		}
		if ( Links::shown( $url ) === $w ) {
			return $url; // Words that are the address shown short: the address alone.
		}
		if ( ! preg_match( '/[\[\]\n]/', $w ) && self::len( $w ) <= Links::WORDS_MAX && preg_match( '#^https?://[^\s()<>"\'\[\]]+$#i', $url ) ) {
			return ( ' ' === substr( $words, 0, 1 ) ? ' ' : '' ) . '[' . $w . '](' . $url . ')' . ( ' ' === substr( $words, -1 ) ? ' ' : '' );
		}
		return $w . ' (' . $url . ')';
	}

	/* ---- from plain ------------------------------------------------------ */

	/**
	 * A line's words as rich text: links as Links reads them.
	 *
	 * @param string $line Line.
	 * @return string
	 */
	private static function inline_html( $line ) {
		$o = '';
		foreach ( Links::parts( $line, true ) as $p ) {
			$o .= isset( $p['href'] ) ? '<a href="' . self::esc( $p['href'] ) . '">' . self::esc( $p['words'] ) . '</a>' : self::esc( $p['text'] );
		}
		return $o;
	}

	/**
	 * Lines of a paragraph.
	 *
	 * @param string[] $lines Lines (rich).
	 * @return string
	 */
	private static function para_html( array $lines ) {
		return $lines ? '<p>' . implode( '<br>', $lines ) . '</p>' : '';
	}

	/**
	 * List items ( [ level, ul|ol, rich ] ) as nested lists.
	 *
	 * @param array[] $items Items.
	 * @return string
	 */
	private static function list_html( array $items ) {
		$o    = '';
		$open = array();
		foreach ( $items as $item ) {
			list( $level, $type, $html ) = $item;
			$level = min( $level, count( $open ) );
			while ( count( $open ) > $level + 1 ) {
				$o .= '</li></' . array_pop( $open ) . '>';
			}
			if ( count( $open ) === $level + 1 ) {
				if ( $open[ $level ] !== $type ) {
					$o     .= '</li></' . array_pop( $open ) . '><' . $type . '>';
					$open[] = $type;
					$o     .= '<li>' . $html;
				} else {
					$o .= '</li><li>' . $html;
				}
			} else {
				$o     .= '<' . $type . '><li>' . $html;
				$open[] = $type;
			}
		}
		while ( $open ) {
			$o .= '</li></' . array_pop( $open ) . '>';
		}
		return $o;
	}

	/* ---- letters --------------------------------------------------------- */

	/**
	 * Length in letters.
	 *
	 * @param string $s Text.
	 * @return int
	 */
	private static function len( $s ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $s, 'UTF-8' ) : (int) preg_match_all( '/./us', (string) $s );
	}

	/**
	 * The first $n letters.
	 *
	 * @param string $s Text.
	 * @param int    $n Letters.
	 * @return string
	 */
	private static function sub( $s, $n ) {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( (string) $s, 0, $n, 'UTF-8' );
		}
		preg_match( '/^.{0,' . (int) $n . '}/us', (string) $s, $m );
		return $m[0] ?? '';
	}
}
