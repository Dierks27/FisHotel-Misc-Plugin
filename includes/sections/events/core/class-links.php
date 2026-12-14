<?php
/**
 * Clean links in the owner's words (the one line under the event's title,
 * How to enter of a contest not saved in the editor since 0.46.34, the plain
 * version of one that was) and the forum thread link of a contest or an
 * event. Since 0.46.34 "[words] (address)" — blanks between the brackets —
 * is a link too; url_ok() and rel() are also used by Rich.
 *
 * In those boxes words become a link by writing [the words](https://the-address);
 * the pages then show only the words. A bare address is still a link, but
 * shown short (the site's name and the start of the path, cut with "…"),
 * with the whole address as its target and title, so a long one never
 * wraps over two lines. Only http:// and https:// ever become links; any
 * other text, markup included, is escaped once and stays text. Another
 * site's links carry rel="nofollow noopener". Stored text is never changed:
 * the view (REST answer, data attributes) keeps it as typed.
 *
 * Pure (no database): pages and the owner's screen call it.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Links
 */
final class Links {

	/** The most characters a bare address is shown with ("…" included). */
	const SHOWN_MAX = 32;

	/** The most letters link words may have. */
	const WORDS_MAX = 200;

	/** The longest forum thread link kept. */
	const LINK_MAX = 500;

	/**
	 * [words](address) — also with blanks between "]" and "(", as typed by
	 * hand: [words] (address) — or a bare address; the address checked again
	 * in url_ok().
	 */
	const PATTERN = '#\[([^\[\]\r\n]{1,800})\][ \t]*\((https?://[^\s()<>"\'\[\]]+)\)|(https?://[^\s<>"]+)#i';

	/**
	 * The owner's text as HTML: escaped once, [words](address) a link on the
	 * words, a bare address a short link. Plain text comes out exactly as
	 * Event_Pages::h() gives it.
	 *
	 * @param string $text The text as stored.
	 * @return string
	 */
	public static function html( $text ) {
		$text = (string) $text;
		if ( ! preg_match_all( self::PATTERN, $text, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return Event_Pages::h( $text );
		}
		$out = '';
		$at  = 0;
		foreach ( $mm as $m ) {
			$start = (int) $m[0][1];
			$whole = (string) $m[0][0];
			$out  .= Event_Pages::h( substr( $text, $at, $start - $at ) );
			$at    = $start + strlen( $whole );
			if ( isset( $m[3] ) && '' !== $m[3][0] ) {
				$out .= self::bare( (string) $m[3][0] );
				continue;
			}
			$words = (string) $m[1][0];
			$url   = (string) $m[2][0];
			if ( ! self::words_ok( $words ) || ! self::url_ok( $url ) ) {
				// Not a link: the brackets stay as typed; an address inside is still a (short) link.
				$out .= Event_Pages::h( substr( $whole, 0, (int) $m[2][1] - $start ) ) . self::bare( $url . ')' );
				continue;
			}
			$out .= '<a href="' . esc_url( $url ) . '"' . self::rel( $url ) . '>' . Event_Pages::h( $words ) . '</a>';
		}
		return $out . Event_Pages::h( substr( $text, $at ) );
	}

	/**
	 * The owner's text in parts, read as html() reads it: words, and links
	 * ([words](address) with the words; a bare address with its short form
	 * as the words, or the whole address with $whole). Rich builds the rich
	 * text from them.
	 *
	 * @param string $text  The text.
	 * @param bool   $whole A bare address keeps its whole self as its words.
	 * @return array[] [ 'text' => … ] or [ 'href' => …, 'words' => … ].
	 */
	public static function parts( $text, $whole = false ) {
		$text = (string) $text;
		$out  = array();
		$add  = function ( $t ) use ( &$out ) {
			if ( '' !== $t ) {
				$out[] = array( 'text' => $t );
			}
		};
		$bare = function ( $part ) use ( $add, &$out, $whole ) {
			$tail = '';
			if ( preg_match( '#[.,;:!?)\]]+$#', $part, $t ) ) {
				$tail = $t[0];
				$part = substr( $part, 0, -strlen( $tail ) );
			}
			if ( '' === $part || ! self::url_ok( $part ) ) {
				$add( $part . $tail );
				return;
			}
			$out[] = array(
				'href'  => $part,
				'words' => $whole ? $part : self::shown( $part ),
			);
			$add( $tail );
		};
		if ( ! preg_match_all( self::PATTERN, $text, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			$add( $text );
			return $out;
		}
		$at = 0;
		foreach ( $mm as $m ) {
			$start = (int) $m[0][1];
			$whole = (string) $m[0][0];
			$add( substr( $text, $at, $start - $at ) );
			$at = $start + strlen( $whole );
			if ( isset( $m[3] ) && '' !== $m[3][0] ) {
				$bare( (string) $m[3][0] );
				continue;
			}
			$words = (string) $m[1][0];
			$url   = (string) $m[2][0];
			if ( ! self::words_ok( $words ) || ! self::url_ok( $url ) ) {
				$add( substr( $whole, 0, (int) $m[2][1] - $start ) );
				$bare( $url . ')' );
				continue;
			}
			$out[] = array(
				'href'  => $url,
				'words' => $words,
			);
		}
		$add( substr( $text, $at ) );
		return $out;
	}

	/**
	 * A bare address as a short link (a trailing full stop, comma or
	 * bracket stays text); text when it is not a web address.
	 *
	 * @param string $part The address as found.
	 * @return string
	 */
	private static function bare( $part ) {
		$tail = '';
		if ( preg_match( '#[.,;:!?)\]]+$#', $part, $t ) ) {
			$tail = $t[0];
			$part = substr( $part, 0, -strlen( $tail ) );
		}
		if ( '' === $part || ! self::url_ok( $part ) ) {
			return Event_Pages::h( $part . $tail );
		}
		return '<a class="fhe-short" href="' . esc_url( $part ) . '"' . self::rel( $part ) . ' title="' . Event_Pages::h( $part ) . '">' . Event_Pages::h( self::shown( $part ) ) . '</a>' . Event_Pages::h( $tail );
	}

	/**
	 * An address as shown: no http(s)://, no www., no lone trailing slash,
	 * at most SHOWN_MAX characters (cut with "…"). The site's name is never
	 * cut: a long one shows whole, followed by "/…" when there is a path.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function shown( $url ) {
		$s = (string) preg_replace( '#^https?://(www\.)?#i', '', (string) $url );
		if ( false === strpos( rtrim( $s, '/' ), '/' ) ) {
			$s = rtrim( $s, '/' );
		}
		$len  = function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
		$host = (string) preg_replace( '#[/?\#].*$#s', '', $s );
		if ( $len > self::SHOWN_MAX && strlen( $host ) >= self::SHOWN_MAX - 1 ) {
			return $host . ( strlen( $host ) < strlen( rtrim( $s, '/' ) ) ? '/…' : '' );
		}
		if ( $len > self::SHOWN_MAX ) {
			$s = ( function_exists( 'mb_substr' ) ? mb_substr( $s, 0, self::SHOWN_MAX - 1, 'UTF-8' ) : substr( $s, 0, self::SHOWN_MAX - 1 ) ) . '…';
		}
		return $s;
	}

	/**
	 * The owner's text for a forum post (plain lines): [words](address)
	 * becomes "words (address)"; everything else stays as typed.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function plain( $text ) {
		$out = preg_replace_callback(
			self::PATTERN,
			function ( $m ) {
				if ( isset( $m[3] ) && '' !== $m[3] ) {
					return $m[0];
				}
				return self::words_ok( $m[1] ) && self::url_ok( $m[2] ) ? $m[1] . ' (' . $m[2] . ')' : $m[0];
			},
			(string) $text
		);
		return null === $out ? (string) $text : $out;
	}

	/**
	 * The forum thread link box: '' (none), the address, or null (refused:
	 * not a whole http:// or https:// address with a site name holding a dot).
	 *
	 * @param string $raw As typed.
	 * @return string|null
	 */
	public static function clean_link( $raw ) {
		$url = trim( (string) $raw );
		if ( '' === $url ) {
			return '';
		}
		if ( strlen( $url ) > self::LINK_MAX || ! preg_match( '#^https?://[^\s/?\#]+\.[^\s/?\#]+(?:[/?\#][^\s<>"]*)?$#i', $url ) || false === filter_var( $url, FILTER_VALIDATE_URL ) || ! self::url_ok( $url ) ) {
			return null;
		}
		return esc_url_raw( $url );
	}

	/**
	 * The forum thread link of a contest: its own, else its event's ('' none).
	 *
	 * @param array      $event Event.
	 * @param array|null $c     Contest.
	 * @return string
	 */
	public static function forum_link( array $event, $c = null ) {
		$own = is_array( $c ) ? (string) ( $c['forum_link'] ?? '' ) : '';
		return '' !== $own ? $own : (string) ( $event['forum_link'] ?? '' );
	}

	/**
	 * The one forum button: "Enter on the forum" while the contest is open
	 * (the theme's main button look), "See the forum thread" otherwise (the
	 * quiet look). Opens a new tab. '' with no link.
	 *
	 * @param string $url  The link.
	 * @param bool   $open Whether the contest is open.
	 * @return string
	 */
	public static function button( $url, $open ) {
		$url = (string) $url;
		if ( '' === $url || ! self::url_ok( $url ) ) {
			return '';
		}
		$words = $open ? __( 'Enter on the forum', 'fishotel-misc-plugin' ) : __( 'See the forum thread', 'fishotel-misc-plugin' );
		return '<a class="fhe-btn' . ( $open ? '' : ' fhe-btn--quiet' ) . '" href="' . esc_url( $url ) . '" target="_blank" rel="nofollow noopener" data-fhe-forum>' . Event_Pages::h( $words ) . '<span class="fhe-sr"> ' . Event_Pages::h( __( '(opens in a new tab)', 'fishotel-misc-plugin' ) ) . '</span></a>';
	}

	/**
	 * The contest and view handed to a kind's forum_text(): How to enter as
	 * plain lines (words followed by the address). Nothing stored changes.
	 *
	 * @param array $c    Contest.
	 * @param array $view View.
	 * @return array [ contest, view ].
	 */
	public static function for_forum( array $c, array $view ) {
		if ( isset( $c['how_to_enter'] ) ) {
			$c['how_to_enter'] = self::plain( (string) $c['how_to_enter'] );
		}
		if ( isset( $view['contest'] ) && is_array( $view['contest'] ) && isset( $view['contest']['how_to_enter'] ) ) {
			$view['contest']['how_to_enter'] = self::plain( (string) $view['contest']['how_to_enter'] );
		}
		return array( $c, $view );
	}

	/**
	 * Whether link words may be used: 1 to WORDS_MAX letters, not only
	 * spaces, and not an address themselves (that would hide where it goes).
	 *
	 * @param string $words Words.
	 * @return bool
	 */
	private static function words_ok( $words ) {
		$words = (string) $words;
		$len   = function_exists( 'mb_strlen' ) ? mb_strlen( $words, 'UTF-8' ) : strlen( $words );
		return '' !== trim( $words ) && $len <= self::WORDS_MAX && false === strpos( $words, '://' );
	}

	/**
	 * Whether an address may be a link: http:// or https:// with a site,
	 * nothing that could leave the attribute.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	public static function url_ok( $url ) {
		$url = (string) $url;
		if ( ! preg_match( '#^https?://[^\s/?\#@]+#i', $url ) || preg_match( '#[\s<>"\'`\\\\]#', $url ) ) {
			return false;
		}
		// No blank, control or invisible character of any script (a no-break space, a right-to-left
		// mark, a line separator …) and nothing that is not whole UTF-8 (the pattern then fails too).
		if ( 1 !== preg_match( '/^[^\p{Z}\p{Cc}\p{Cf}]*$/u', $url ) ) {
			return false;
		}
		// The site's name in plain letters only: a % or a look-alike letter could hide where the link goes.
		if ( ! preg_match( '#^https?://[A-Za-z0-9.\-]+(?::[0-9]+)?(?:[/?\#]|$)#i', $url ) ) {
			return false;
		}
		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- PHP 7.4+.
		// A name before an @ ("https://shop.example@elsewhere.example") would hide where the link goes.
		return is_array( $parts ) && '' !== (string) ( $parts['host'] ?? '' ) && ! isset( $parts['user'] ) && '' !== (string) esc_url( $url );
	}

	/**
	 * ' rel="nofollow noopener"' for another site, '' for the shop itself.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function rel( $url ) {
		$host = (string) parse_url( (string) home_url( '/' ), PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$to   = (string) parse_url( (string) $url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		return '' !== $host && strtolower( $to ) === strtolower( $host ) ? '' : ' rel="nofollow noopener"';
	}
}
