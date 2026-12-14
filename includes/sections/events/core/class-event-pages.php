<?php
/**
 * The public pages of an event (ARCHITECTURE §4):
 *
 *   /giveaways/<event>/             the event page: title, tagline, the days
 *                                   strip with the contests laid along it, the
 *                                   contest on now, one card per contest
 *   /giveaways/<event>/<contest>/   a contest page: where it sits, its facts,
 *                                   the stage (#watch replays the reveal), the
 *                                   kind's record, Copy for the forum (owner)
 *   the event cards on the Giveaways list, and the built-in cards a public
 *   event's contests `replaces`
 *
 * Pages::serve_giveaways() asks serve() first: null = not an event (today's
 * code runs unchanged); otherwise [ title, html, theme ], html null = a 404.
 * A non-public event answers only manage_options, with a banner.
 *
 * Every page reads the public view (View::build()) or the summary, never a
 * record. Names are escaped once (h()): a stored "&lt;" shows as "<", a
 * "<b>" as text. Places are printed empty; a theme fills them. Everything
 * here is drawn with core's variables (--fhe-*), which the event's theme sets.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Core;

use FisHotel\Misc\Sections\Events\Events;
use FisHotel\Misc\Sections\Events\Pages;

defined( 'ABSPATH' ) || exit;

/**
 * Class Event_Pages
 */
final class Event_Pages {

	/**
	 * At most this many days are drawn in a strip.
	 *
	 * @var int
	 */
	const MAX_DAYS = 62;

	/**
	 * The theme of the page being served (for the body class).
	 *
	 * @var string
	 */
	private static $body_theme = '';

	/* ---- small helpers ---------------------------------------------------- */

	/**
	 * Text for HTML, escaped once (an entity already there is kept, as
	 * WordPress's esc_html() does): never markup. A typed name can still not
	 * move the text around it: the characters that turn a line right to left
	 * (U+202A–U+202E, U+2066–U+2069) are left out, and an entity for one of
	 * them or for a control character (a line break written &#10;) is shown
	 * as typed instead of becoming that character.
	 *
	 * @param mixed $s Text.
	 * @return string
	 */
	public static function h( $s ) {
		$s     = (string) $s;
		$plain = preg_replace( '/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $s );
		$out   = htmlspecialchars( null === $plain ? $s : $plain, ENT_QUOTES, 'UTF-8', false );
		$safe  = preg_replace_callback(
			'/&(#[xX][0-9a-fA-F]+|#[0-9]+|NewLine|Tab);/',
			function ( $m ) {
				$e = $m[1];
				if ( '#' !== $e[0] ) {
					return '&amp;' . $e . ';';
				}
				$cp = ( 'x' === strtolower( $e[1] ) ) ? hexdec( substr( $e, 2 ) ) : (int) substr( $e, 1 );
				$bad = $cp < 0x20 || ( $cp >= 0x7F && $cp <= 0x9F ) || ( $cp >= 0x202A && $cp <= 0x202E ) || ( $cp >= 0x2066 && $cp <= 0x2069 );
				return $bad ? '&amp;' . $e . ';' : $m[0];
			},
			$out
		);
		return null === $safe ? $out : $safe;
	}

	/**
	 * A value as JSON inside an attribute (every & encoded, so the browser
	 * gives back exactly the JSON).
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	private static function json_attr( $v ) {
		return htmlspecialchars( (string) wp_json_encode( $v ), ENT_QUOTES, 'UTF-8', true );
	}

	/**
	 * An empty place a theme may fill.
	 *
	 * @param string   $place One of Registry::PLACES.
	 * @param int|null $n     data-ht-n.
	 * @return string
	 */
	private static function place( $place, $n = null ) {
		return '<div class="fhe-place" data-ht-place="' . self::h( $place ) . '"' . ( null === $n ? '' : ' data-ht-n="' . (int) $n . '"' ) . '></div>';
	}

	/**
	 * Whether the visitor runs the events.
	 *
	 * @return bool
	 */
	private static function owner() {
		return current_user_can( Events::CAP );
	}

	/**
	 * Whether this visitor may see the event.
	 *
	 * @param array $event Event.
	 * @return bool
	 */
	private static function visible( array $event ) {
		return ! empty( $event['public'] ) || self::owner();
	}

	/**
	 * A count in words.
	 *
	 * @param int    $n    Number.
	 * @param string $one  One.
	 * @param string $many Many.
	 * @return string
	 */
	private static function count( $n, $one, $many ) {
		return (int) $n . ' ' . ( 1 === (int) $n ? $one : $many );
	}

	/**
	 * A calendar day as a timestamp-free number (days since 1970), or null.
	 *
	 * @param string $ymd Y-m-d.
	 * @return int|null
	 */
	private static function daynum( $ymd ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $ymd, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		$d = new \DateTimeImmutable( $m[1] . '-' . $m[2] . '-' . $m[3] . ' 00:00:00', new \DateTimeZone( 'UTC' ) );
		return (int) floor( $d->getTimestamp() / 86400 );
	}

	/**
	 * Today in the shop's zone.
	 *
	 * @return string Y-m-d.
	 */
	private static function today() {
		return Clock::now()->format( 'Y-m-d' );
	}

	/**
	 * The event's days, first to last (at most MAX_DAYS).
	 *
	 * @param array $event Event.
	 * @return string[] Y-m-d.
	 */
	public static function days( array $event ) {
		$a = self::daynum( (string) ( $event['first_day'] ?? '' ) );
		$b = self::daynum( (string) ( $event['last_day'] ?? '' ) );
		if ( null === $a || null === $b || $b < $a ) {
			return array();
		}
		$out = array();
		for ( $d = $a; $d <= $b && count( $out ) < self::MAX_DAYS; $d++ ) {
			$out[] = gmdate( 'Y-m-d', $d * 86400 );
		}
		return $out;
	}

	/**
	 * A day's number in the event (1 = first day); may be < 1 or past the end.
	 *
	 * @param array  $event Event.
	 * @param string $ymd   Day.
	 * @return int|null
	 */
	private static function day_no( array $event, $ymd ) {
		$a = self::daynum( (string) ( $event['first_day'] ?? '' ) );
		$d = self::daynum( (string) $ymd );
		return null === $a || null === $d ? null : $d - $a + 1;
	}

	/**
	 * The event's contests in order (number, then id).
	 *
	 * @param array $event Event.
	 * @return array[]
	 */
	public static function contests_of( array $event ) {
		$out = array();
		foreach ( Contest_Store::defs()['contests'] as $c ) {
			if ( is_array( $c ) && (string) ( $c['event'] ?? '' ) === (string) ( $event['id'] ?? '' ) ) {
				$out[] = $c;
			}
		}
		usort(
			$out,
			function ( $x, $y ) {
				$d = (int) ( $x['n'] ?? 0 ) - (int) ( $y['n'] ?? 0 );
				return 0 !== $d ? $d : strnatcmp( (string) $x['id'], (string) $y['id'] );
			}
		);
		return $out;
	}

	/**
	 * "Days 4 to 6" (or "Day 4").
	 *
	 * @param array $event Event.
	 * @param array $c     Contest.
	 * @return string
	 */
	private static function days_line( array $event, array $c ) {
		$a = self::day_no( $event, (string) ( $c['from'] ?? '' ) );
		$b = self::day_no( $event, (string) ( $c['to'] ?? '' ) );
		if ( null === $a || null === $b ) {
			return '';
		}
		/* translators: 1: first day number, 2: last day number */
		return $a === $b ? sprintf( __( 'Day %d', 'fishotel-misc-plugin' ), $a ) : sprintf( __( 'Days %1$d to %2$d', 'fishotel-misc-plugin' ), $a, $b );
	}

	/**
	 * "01-04-31 to 01-06-31".
	 *
	 * @param string $a From.
	 * @param string $b To.
	 * @return string
	 */
	private static function range( $a, $b ) {
		$a = \FisHotel\Misc\Dates::us( $a );
		$b = \FisHotel\Misc\Dates::us( $b );
		return $a === $b ? $a : $a . ' ' . __( 'to', 'fishotel-misc-plugin' ) . ' ' . $b;
	}

	/**
	 * A contest's closing time as people read it ('' when not set).
	 *
	 * @param array $c Contest.
	 * @return string
	 */
	private static function closes( array $c ) {
		$t = Clock::at( (string) ( $c['closes_at'] ?? '' ) );
		return $t ? Clock::shown( $t ) : '';
	}

	/**
	 * The words for where a contest is (ARCHITECTURE §2): "Starts …",
	 * "Open — closes …", "Closed — winner to be announced", "Drawing
	 * started", "Winner".
	 *
	 * @param string $phase Phase.
	 * @param array  $c     Contest.
	 * @return string
	 */
	public static function state_words( $phase, array $c ) {
		switch ( $phase ) {
			case 'upcoming':
				return __( 'Starts', 'fishotel-misc-plugin' ) . ' ' . \FisHotel\Misc\Dates::us( (string) ( $c['from'] ?? '' ) );
			case 'open':
				$cl = self::closes( $c );
				return '' !== $cl ? __( 'Open — closes', 'fishotel-misc-plugin' ) . ' ' . $cl : __( 'Open now', 'fishotel-misc-plugin' );
			case 'closed':
				return __( 'Closed — winner to be announced', 'fishotel-misc-plugin' );
			case 'started':
				return __( 'Drawing started', 'fishotel-misc-plugin' );
			case 'decided':
				return __( 'Winner', 'fishotel-misc-plugin' );
		}
		return '';
	}

	/**
	 * The stage's line under the winner card (stage.js writes the same
	 * sentences for closed / started / decided when a poll changes them).
	 *
	 * @param array $view The public view.
	 * @param array $c    Contest.
	 * @return string
	 */
	public static function status_line( array $view, array $c ) {
		$vc = (array) $view['contest'];
		switch ( (string) $view['phase'] ) {
			case 'upcoming':
				return self::state_words( 'upcoming', $c ) . '. ' . __( 'The winner is shown here once it is picked.', 'fishotel-misc-plugin' );
			case 'open':
				return self::state_words( 'open', $c ) . '. ' . __( 'The winner is shown here once it is picked.', 'fishotel-misc-plugin' );
			case 'closed':
				return __( 'Closed — winner to be announced', 'fishotel-misc-plugin' ) . ' ' . ( '' !== (string) $vc['announce'] ? $vc['announce'] : __( 'soon', 'fishotel-misc-plugin' ) ) . '. ' . __( 'Keep this page open to watch it live.', 'fishotel-misc-plugin' );
			case 'started':
				return __( 'Drawing started — the winner shows here in a moment. Keep this page open.', 'fishotel-misc-plugin' );
			case 'decided':
				return __( 'Winner picked', 'fishotel-misc-plugin' ) . ( '' !== (string) ( $view['result']['decided'] ?? '' ) ? ' ' . $view['result']['decided'] : '' ) . '.';
		}
		return '';
	}

	/* ---- what a visitor may see -------------------------------------------- */

	/**
	 * The REST view of a contest: null when there is none, or its event is
	 * not public and the visitor does not run the events.
	 *
	 * @param string $cid Contest id.
	 * @return array|null
	 */
	public static function rest_view( $cid ) {
		$c = preg_match( '/^c\d+$/', (string) $cid ) ? Contest_Store::contest( (string) $cid ) : null;
		$e = $c ? Contest_Store::event( (string) ( $c['event'] ?? '' ) ) : null;
		if ( ! $c || ! $e || ! self::visible( $e ) ) {
			return null;
		}
		$now = Clock::now();
		return View::build( $c, $e, Contest_Store::state( (string) $c['id'], $now ), $now );
	}

	/**
	 * The Catalog slugs a public event's contest takes the place of.
	 *
	 * @return string[]
	 */
	public static function replaced_slugs() {
		$d   = Contest_Store::defs();
		$out = array();
		foreach ( $d['contests'] as $c ) {
			$r = is_array( $c ) ? (string) ( $c['replaces'] ?? '' ) : '';
			$e = '' !== $r && isset( $d['events'][ $c['event'] ?? '' ] ) ? $d['events'][ $c['event'] ] : null;
			if ( is_array( $e ) && ! empty( $e['public'] ) ) {
				$out[] = $r;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/* ---- serving ------------------------------------------------------------ */

	/**
	 * The page for /giveaways/<key>/[<contest>/], without side effects:
	 * null = not an event; [ title, html, theme ] with html null = a 404.
	 *
	 * @param string $key           Event word.
	 * @param string $contest_short Contest word ('' = the event page).
	 * @return array|null
	 */
	public static function page( $key, $contest_short ) {
		$key = (string) $key;
		if ( '' === $key || ! preg_match( '/^[a-z0-9-]+$/', $key ) ) {
			return null;
		}
		$event = Contest_Store::event_by_short( $key );
		if ( ! $event ) {
			return null;
		}
		$theme = Registry::theme_for( $event );
		$none  = array(
			'title' => '',
			'html'  => null,
			'theme' => $theme,
		);
		if ( ! self::visible( $event ) ) {
			return $none;
		}
		$contest_short = (string) $contest_short;
		if ( '' === $contest_short ) {
			return array(
				'title' => (string) $event['title'],
				'html'  => self::event_html( $event ),
				'theme' => $theme,
			);
		}
		$c = preg_match( '/^[a-z0-9-]+$/', $contest_short ) ? Contest_Store::contest_by_short( (string) $event['id'], $contest_short ) : null;
		if ( ! $c ) {
			return $none;
		}
		return array(
			'title' => (string) $c['title'],
			'html'  => self::contest_html( $event, $c ),
			'theme' => $theme,
			'event' => $event,
			'c'     => $c,
		);
	}

	/**
	 * page() plus what serving it needs: no-cache headers, the body class,
	 * the files. Same answer as page().
	 *
	 * @param string $key           Event word.
	 * @param string $contest_short Contest word.
	 * @return array|null
	 */
	public static function serve( $key, $contest_short ) {
		$p = self::page( $key, $contest_short );
		if ( null === $p || null === $p['html'] ) {
			return $p;
		}
		nocache_headers();
		self::$body_theme = (string) $p['theme'];
		add_filter( 'body_class', array( self::class, 'body_class' ) );
		$event = isset( $p['event'] ) ? $p['event'] : Contest_Store::event_by_short( (string) $key );
		self::enqueue( self::assets( $event, isset( $p['c'] ) ? $p['c'] : null ) );
		unset( $p['event'], $p['c'] );
		return $p;
	}

	/**
	 * body_class: the theme's class and fhe-ev-page.
	 *
	 * @param array $classes Classes.
	 * @return array
	 */
	public static function body_class( $classes ) {
		$classes   = (array) $classes;
		$classes[] = 'fhe-theme-' . ( '' !== self::$body_theme ? self::$body_theme : 'fishotel' );
		$classes[] = 'fhe-ev-page';
		return $classes;
	}

	/* ---- the files ---------------------------------------------------------- */

	/**
	 * The line that hands a theme script its settings. places is always an
	 * object ({} when empty).
	 *
	 * @param string $id     Theme id.
	 * @param array  $places Place => art.
	 * @return string
	 */
	public static function theme_boot_js( $id, array $places ) {
		return 'window.FHETheme = {"id":' . wp_json_encode( (string) $id ) . ',"places":' . wp_json_encode( (object) $places ) . ',"reduced":!!(window.matchMedia&&window.matchMedia("(prefers-reduced-motion: reduce)").matches)};';
	}

	/**
	 * A kind's public scripts: fhe-kind-<id>-public (-2, -3 … for more),
	 * from its folder, after the stage and the kind's deps.
	 *
	 * @param string $id  Kind id.
	 * @param Kind   $k   Kind.
	 * @param string $url Its folder's address ending in '/'.
	 * @return array[]
	 */
	public static function kind_assets( $id, Kind $k, $url ) {
		if ( '' === (string) $url ) {
			return array();
		}
		try {
			$a = (array) $k->assets();
		} catch ( \Throwable $e ) {
			return array();
		}
		$deps = array( 'fhe-stage' );
		foreach ( (array) ( $a['deps'] ?? array() ) as $d ) {
			if ( is_string( $d ) && '' !== $d ) {
				$deps[] = $d;
			}
		}
		$out = array();
		foreach ( array_values( (array) ( $a['public'] ?? array() ) ) as $i => $file ) {
			if ( ! is_string( $file ) || ! preg_match( '#^[\w-]+(/[\w-]+)*\.js$#', $file ) ) {
				continue;
			}
			$out[] = array(
				'type'   => 'js',
				'handle' => 'fhe-kind-' . $id . '-public' . ( $i > 0 ? '-' . ( $i + 1 ) : '' ),
				'src'    => $url . $file,
				'deps'   => $deps,
			);
		}
		return $out;
	}

	/**
	 * What an event or contest page loads (no outside address: every file
	 * is the plugin's).
	 *
	 * @param array|null $event Event.
	 * @param array|null $c     Contest (null = the event page).
	 * @return array[] [ type css|js, handle, src, deps, inline? ].
	 */
	public static function assets( $event, $c ) {
		$core = Events::url() . 'core/';
		$out  = array(
			array(
				'type'   => 'css',
				'handle' => 'fhe-event',
				'src'    => $core . 'css/event.css',
				'deps'   => array(),
			),
		);
		$tid    = Registry::theme_for( $event );
		$themes = Registry::themes();
		$t      = isset( $themes[ $tid ] ) ? $themes[ $tid ] : null;
		$style  = 'plain';
		if ( is_array( $c ) ) {
			$kinds = Registry::kinds();
			$k     = isset( $kinds[ (string) ( $c['kind'] ?? '' ) ] ) ? $kinds[ (string) $c['kind'] ] : null;
			$style = Registry::style_for( $c, $k ? $k->shows() : 'names' );
			$out[] = array(
				'type'   => 'css',
				'handle' => 'fhe-stage',
				'src'    => $core . 'css/stage.css',
				'deps'   => array( 'fhe-event' ),
			);
			$out[] = array(
				'type'   => 'js',
				'handle' => 'fhe-stage',
				'src'    => $core . 'js/stage.js',
				'deps'   => array(),
			);
			if ( 'plain' !== $style ) {
				$s     = Registry::styles()[ $style ];
				$out[] = array(
					'type'   => 'js',
					'handle' => 'fhe-style-' . $style,
					'src'    => $s['url'] . $s['js'],
					'deps'   => array( 'fhe-stage' ),
				);
				if ( '' !== $s['css'] ) {
					$out[] = array(
						'type'   => 'css',
						'handle' => 'fhe-style-' . $style,
						'src'    => $s['url'] . $s['css'],
						'deps'   => array( 'fhe-stage' ),
					);
				}
			}
			if ( $k ) {
				$out = array_merge( $out, self::kind_assets( (string) $c['kind'], $k, Registry::kind_url( (string) $c['kind'] ) ) );
			}
		}
		if ( $t && '' !== (string) $t['url'] ) {
			$out[] = array(
				'type'   => 'css',
				'handle' => 'fhe-theme-' . $tid,
				'src'    => $t['url'] . 'theme.css',
				'deps'   => array( 'fhe-event' ),
			);
			if ( is_array( $c ) && is_file( $t['dir'] . 'dress/' . $style . '.css' ) ) {
				$out[] = array(
					'type'   => 'css',
					'handle' => 'fhe-theme-' . $tid . '-dress-' . $style,
					'src'    => $t['url'] . 'dress/' . $style . '.css',
					'deps'   => array( 'fhe-theme-' . $tid ),
				);
			}
			$art = array();
			if ( is_file( $t['dir'] . 'art.js' ) ) {
				// The theme's pictures (inline SVG only), before its theme.js.
				$out[] = array(
					'type'   => 'js',
					'handle' => 'fhe-theme-' . $tid . '-art',
					'src'    => $t['url'] . 'art.js',
					'deps'   => array(),
				);
				$art   = array( 'fhe-theme-' . $tid . '-art' );
			}
			if ( is_file( $t['dir'] . 'theme.js' ) ) {
				$out[] = array(
					'type'   => 'js',
					'handle' => 'fhe-theme-' . $tid,
					'src'    => $t['url'] . 'theme.js',
					'deps'   => $art,
					'inline' => self::theme_boot_js( $tid, (array) $t['places'] ),
				);
			}
		}
		return $out;
	}

	/**
	 * Enqueue a list from assets().
	 *
	 * @param array[] $assets Assets.
	 */
	public static function enqueue( array $assets ) {
		$v = defined( 'FISHOTEL_MISC_VERSION' ) ? FISHOTEL_MISC_VERSION : false;
		foreach ( $assets as $a ) {
			if ( 'css' === $a['type'] ) {
				wp_enqueue_style( $a['handle'], $a['src'], $a['deps'], $v );
				continue;
			}
			wp_enqueue_script( $a['handle'], $a['src'], $a['deps'], $v, true );
			if ( ! empty( $a['inline'] ) ) {
				wp_add_inline_script( $a['handle'], $a['inline'], 'before' );
			}
		}
	}

	/* ---- the parts ------------------------------------------------------------ */

	/**
	 * Each contest of an event with its view.
	 *
	 * @param array $event Event.
	 * @return array[] [ c, view ].
	 */
	private static function contest_views( array $event ) {
		$now = Clock::now();
		$out = array();
		foreach ( self::contests_of( $event ) as $c ) {
			$out[] = array(
				'c'    => $c,
				'view' => View::build( $c, $event, Contest_Store::state( (string) $c['id'], $now ), $now ),
			);
		}
		return $out;
	}

	/**
	 * The banners above a page: not public (owner), ended.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	private static function banners( array $event ) {
		$out = '';
		if ( empty( $event['public'] ) ) {
			$out .= '<p class="fhe-ev-banner" role="note">' . self::h( __( 'Not public yet — only you can see this', 'fishotel-misc-plugin' ) ) . '</p>';
		}
		if ( ! empty( $event['ended'] ) ) {
			$out .= '<p class="fhe-ev-banner fhe-ev-banner--quiet">' . self::h( __( 'This event is over. Every winner stays on record here.', 'fishotel-misc-plugin' ) ) . '</p>';
		}
		return $out;
	}

	/**
	 * "Day 6 of 12 · Monday, January 6", or before / after.
	 *
	 * @param array    $event Event.
	 * @param string[] $days  Days.
	 * @return string
	 */
	private static function today_line( array $event, array $days ) {
		if ( ! $days ) {
			return '';
		}
		$today = self::today();
		$n     = count( $days );
		$i     = array_search( $today, $days, true );
		if ( false !== $i ) {
			/* translators: 1: day number, 2: day count, 3: the date in words */
			return sprintf( __( 'Day %1$d of %2$d · %3$s', 'fishotel-misc-plugin' ), $i + 1, $n, Clock::now()->format( 'l, F j' ) );
		}
		if ( $today < $days[0] ) {
			/* translators: %s: date */
			return sprintf( __( 'Starts %s', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $days[0] ) );
		}
		/* translators: %d: day count */
		return sprintf( __( 'All %d days are over.', 'fishotel-misc-plugin' ), $n );
	}

	/**
	 * A day's class.
	 *
	 * @param string $d     Day.
	 * @param string $today Today.
	 * @return string
	 */
	private static function day_state( $d, $today ) {
		return $d < $today ? 'is-past' : ( $d === $today ? 'is-today' : 'is-future' );
	}

	/**
	 * The days strip: one bulb per day, and the contests laid along their
	 * days as bands (on a phone, one band per row with its days).
	 *
	 * @param array   $event Event.
	 * @param array[] $cvs   contest_views().
	 * @param string  $here  The contest id this page is about ('' = none).
	 * @return string
	 */
	private static function strip( array $event, array $cvs, $here = '' ) {
		$days = self::days( $event );
		if ( ! $days ) {
			return '';
		}
		$n     = count( $days );
		$today = self::today();
		$out   = '<div class="fhe-ev-panel fhe-strip">';
		$line  = self::today_line( $event, $days );
		if ( '' !== $line ) {
			$out .= '<p class="fhe-strip__today">' . self::h( $line ) . '</p>';
		}
		/* translators: %d: day count */
		$out .= '<ol class="fhe-days" style="--fhe-days:' . $n . '" aria-label="' . self::h( sprintf( __( 'The %d days', 'fishotel-misc-plugin' ), $n ) ) . '">';
		foreach ( $days as $i => $d ) {
			$st   = self::day_state( $d, $today );
			$out .= '<li class="fhe-days__day ' . $st . '"><span class="fhe-days__n">' . ( $i + 1 ) . '</span><span class="fhe-days__date">' . self::h( \FisHotel\Misc\Dates::us( $d ) ) . '</span>' . ( 'is-today' === $st ? '<span class="fhe-sr"> ' . self::h( __( '(today)', 'fishotel-misc-plugin' ) ) . '</span>' : '' ) . '</li>';
		}
		$out .= '</ol>';
		$out .= '<ul class="fhe-bands" style="--fhe-days:' . $n . '">';
		foreach ( $cvs as $cv ) {
			$c    = $cv['c'];
			$v    = $cv['view'];
			$a    = self::day_no( $event, (string) ( $c['from'] ?? '' ) );
			$b    = self::day_no( $event, (string) ( $c['to'] ?? '' ) );
			$a    = null === $a ? 1 : max( 1, min( $n, $a ) );
			$b    = null === $b ? $a : max( $a, min( $n, $b ) );
			$sub  = 'decided' === $v['phase'] && $v['result'] ? __( 'Winner:', 'fishotel-misc-plugin' ) . ' ' . implode( ', ', (array) $v['result']['winners'] ) : self::state_words( (string) $v['phase'], $c );
			$out .= '<li class="fhe-bands__band is-' . self::h( $v['phase'] ) . ( (string) $c['id'] === (string) $here ? ' is-here' : '' ) . '" style="--fhe-from:' . $a . ';--fhe-to:' . ( $b + 1 ) . '">';
			$out .= '<a href="' . esc_url( (string) $v['contest']['url'] ) . '"' . ( (string) $c['id'] === (string) $here ? ' aria-current="page"' : '' ) . '><span class="fhe-bands__n">' . (int) $c['n'] . '</span> <span class="fhe-bands__title">' . self::h( $c['title'] ) . '</span><span class="fhe-bands__sub">' . self::h( $sub ) . '</span><span class="fhe-bands__days">' . self::h( self::days_line( $event, $c ) ) . '</span></a></li>';
		}
		return $out . '</ul></div>';
	}

	/**
	 * The event as data for a theme script (names only).
	 *
	 * @param array   $event Event.
	 * @param array[] $cvs   contest_views().
	 * @return array
	 */
	private static function event_data( array $event, array $cvs ) {
		$today = self::today();
		$days  = array();
		foreach ( self::days( $event ) as $d ) {
			$days[] = array(
				'day'   => $d,
				'state' => substr( self::day_state( $d, $today ), 3 ),
			);
		}
		$cs = array();
		foreach ( $cvs as $cv ) {
			$cs[] = array(
				'n'       => (int) $cv['c']['n'],
				'title'   => (string) $cv['c']['title'],
				'url'     => (string) $cv['view']['contest']['url'],
				'state'   => (string) $cv['view']['phase'],
				'from'    => self::day_no( $event, (string) ( $cv['c']['from'] ?? '' ) ),
				'to'      => self::day_no( $event, (string) ( $cv['c']['to'] ?? '' ) ),
				'winners' => $cv['view']['result'] ? array_values( (array) $cv['view']['result']['winners'] ) : array(),
			);
		}
		return array(
			'title'    => (string) $event['title'],
			'days'     => $days,
			'contests' => $cs,
		);
	}

	/**
	 * The winner plate.
	 *
	 * @param array $v View.
	 * @return string
	 */
	private static function plate( array $v ) {
		$w = (array) $v['result']['winners'];
		return '<p class="fhe-plate"><span class="fhe-plate__label">' . self::h( _n( 'Winner', 'Winners', count( $w ), 'fishotel-misc-plugin' ) ) . '</span> <strong class="fhe-plate__name">' . self::h( implode( ', ', $w ) ) . '</strong></p>';
	}

	/**
	 * A contest card's How to enter line: a rich text's short line (its
	 * links kept, cut with "…"), else the plain text with its links as
	 * before (also when the stored rich text cleans to nothing).
	 *
	 * @param array $c Contest.
	 * @return string HTML ('' when there is none).
	 */
	private static function how_short( array $c ) {
		$line = Rich::short_html( Rich::of( $c ) );
		if ( '' !== $line ) {
			return '<p class="fhe-ev-cardc__how">' . $line . '</p>';
		}
		return '' !== (string) ( $c['how_to_enter'] ?? '' ) ? '<p class="fhe-ev-cardc__how">' . Links::html( $c['how_to_enter'] ) . '</p>' : '';
	}

	/**
	 * One contest card on the event page.
	 *
	 * @param array $event Event.
	 * @param array $cv    [ c, view ].
	 * @return string
	 */
	private static function contest_card( array $event, array $cv ) {
		$c     = $cv['c'];
		$v     = $cv['view'];
		$phase = (string) $v['phase'];
		$url   = (string) $v['contest']['url'];
		$label = array(
			'upcoming' => self::state_words( 'upcoming', $c ),
			'open'     => __( 'On now', 'fishotel-misc-plugin' ),
			'closed'   => __( 'Closed', 'fishotel-misc-plugin' ),
			'started'  => __( 'Drawing started', 'fishotel-misc-plugin' ),
			'decided'  => __( 'Over', 'fishotel-misc-plugin' ),
		);
		$out   = '<li class="fhe-ev-cardc is-' . self::h( $phase ) . '">';
		$out  .= '<p class="fhe-ev-cardc__top"><span class="fhe-ev-cardc__n" aria-hidden="true">' . (int) $c['n'] . '</span><span class="fhe-ev-cardc__state">' . self::h( isset( $label[ $phase ] ) ? $label[ $phase ] : '' ) . '</span></p>';
		$out  .= '<h3 class="fhe-ev-cardc__title"><a href="' . esc_url( $url ) . '">' . self::h( $c['title'] ) . '</a></h3>';
		$out  .= '<p class="fhe-ev-cardc__days">' . self::h( trim( self::days_line( $event, $c ) . ' · ' . self::range( (string) ( $c['from'] ?? '' ), (string) ( $c['to'] ?? '' ) ), ' ·' ) ) . '</p>';
		$prize = '' !== (string) ( $c['prize'] ?? '' ) ? '<p class="fhe-ev-prize">' . self::h( __( 'Prize:', 'fishotel-misc-plugin' ) . ' ' . $c['prize'] ) . '</p>' : '';
		$how   = self::how_short( $c );
		$links = array();
		switch ( $phase ) {
			case 'decided':
				$out    .= $v['result'] ? self::plate( $v ) : '';
				$links[] = '<a class="fhe-btn fhe-btn--quiet" href="' . esc_url( $url . '#watch' ) . '">' . self::h( __( 'Watch the reveal again', 'fishotel-misc-plugin' ) ) . '</a>';
				break;
			case 'open':
				$out    .= $how . $prize . '<p class="fhe-ev-cardc__when">' . self::h( self::state_words( 'open', $c ) ) . '</p>';
				$links[] = '<a class="fhe-btn" href="' . esc_url( $url ) . '">' . self::h( __( 'See the contest', 'fishotel-misc-plugin' ) ) . '</a>';
				break;
			case 'closed':
				$out    .= '<p class="fhe-ev-cardc__when">' . self::h( self::state_words( 'closed', $c ) . ( '' !== (string) $v['contest']['announce'] ? ' ' . $v['contest']['announce'] : '' ) . '.' ) . '</p>' . $prize;
				$links[] = '<a class="fhe-btn fhe-btn--quiet" href="' . esc_url( $url ) . '">' . self::h( __( 'Watch it live', 'fishotel-misc-plugin' ) ) . '</a>';
				break;
			case 'started':
				$out    .= '<p class="fhe-ev-cardc__when">' . self::h( __( 'Drawing started — the winner shows on its page in a moment.', 'fishotel-misc-plugin' ) ) . '</p>' . $prize;
				$links[] = '<a class="fhe-btn" href="' . esc_url( $url . '#watch' ) . '">' . self::h( __( 'Watch it live', 'fishotel-misc-plugin' ) ) . '</a>';
				break;
			default:
				$out    .= $how . $prize . '<p class="fhe-ev-cardc__when">' . self::h( self::state_words( 'upcoming', $c ) ) . '</p>';
				$links[] = '<a class="fhe-btn fhe-btn--quiet" href="' . esc_url( $url ) . '">' . self::h( __( 'See the contest', 'fishotel-misc-plugin' ) ) . '</a>';
		}
		return $out . '<p class="fhe-ev-btns">' . implode( ' ', $links ) . '</p></li>';
	}

	/**
	 * The event page.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	public static function event_html( array $event ) {
		$cvs   = self::contest_views( $event );
		$days  = self::days( $event );
		$nc    = count( $cvs );
		$now   = null;
		$all   = $nc > 0;
		foreach ( $cvs as $cv ) {
			if ( null === $now && 'open' === $cv['view']['phase'] ) {
				$now = $cv;
			}
			$all = $all && 'decided' === $cv['view']['phase'];
		}
		$out  = '<div class="fhe-ev fhe-ev--event" data-fhe-event="' . self::json_attr( self::event_data( $event, $cvs ) ) . '">';
		$out .= self::banners( $event );
		$out .= self::place( 'head' );
		$out .= '<p class="fhe-ev-back"><a href="' . esc_url( Pages::record_url() ) . '">← ' . self::h( __( 'All giveaways', 'fishotel-misc-plugin' ) ) . '</a></p>';

		$out .= '<header class="fhe-ev-panel fhe-ev-hero"><div class="fhe-ev-hero__text">';
		$out .= '<p class="fhe-ev-kicker">' . self::h( __( 'The FisHotel · Giveaways', 'fishotel-misc-plugin' ) ) . '</p>';
		$out .= '<h1 class="fhe-ev-title">' . self::h( $event['title'] ) . '</h1>';
		$out .= '<ul class="fhe-ev-chips">';
		if ( $days ) {
			$out .= '<li>' . self::h( self::count( count( $days ), __( 'day', 'fishotel-misc-plugin' ), __( 'days', 'fishotel-misc-plugin' ) ) ) . '</li>';
		}
		$out .= '<li>' . self::h( self::count( $nc, __( 'contest', 'fishotel-misc-plugin' ), __( 'contests', 'fishotel-misc-plugin' ) ) ) . '</li>';
		if ( $days ) {
			$out .= '<li>' . self::h( self::range( $days[0], $days[ count( $days ) - 1 ] ) ) . '</li>';
		}
		$out .= '</ul>';
		if ( '' !== (string) ( $event['tagline'] ?? '' ) ) {
			$out .= '<p class="fhe-ev-lede">' . Links::html( $event['tagline'] ) . '</p>';
		}
		$btns = array();
		if ( $now ) {
			/* translators: 1: contest number, 2: contest title */
			$btns[] = '<a class="fhe-btn" href="' . esc_url( (string) $now['view']['contest']['url'] ) . '">' . self::h( sprintf( __( 'Enter contest %1$d: %2$s', 'fishotel-misc-plugin' ), (int) $now['c']['n'], $now['c']['title'] ) ) . '</a>';
		}
		if ( $nc ) {
			/* translators: %d: contest count */
			$btns[] = '<a class="fhe-btn fhe-btn--quiet" href="#contests">' . self::h( $all ? __( 'See the winners', 'fishotel-misc-plugin' ) : sprintf( _n( 'See the contest', 'See all %d contests', $nc, 'fishotel-misc-plugin' ), $nc ) ) . '</a>';
		}
		if ( $btns ) {
			$out .= '<p class="fhe-ev-btns">' . implode( ' ', $btns ) . '</p>';
		}
		$out .= '</div><div class="fhe-ev-scene">' . self::place( 'days', count( $days ) ) . self::place( 'contests', $nc ) . '</div></header>';

		$out .= self::strip( $event, $cvs );

		if ( $now ) {
			$c    = $now['c'];
			$out .= '<section class="fhe-ev-panel fhe-ev-onnow" aria-label="' . self::h( __( 'On now', 'fishotel-misc-plugin' ) ) . '">';
			/* translators: 1: contest number, 2: contest count */
			$out .= '<p class="fhe-ev-tag">' . self::h( sprintf( __( 'On now · contest %1$d of %2$d', 'fishotel-misc-plugin' ), (int) $c['n'], $nc ) ) . '</p>';
			$out .= '<h2 class="fhe-ev-h2">' . self::h( $c['title'] ) . '</h2>';
			$out .= '<p class="fhe-ev-closes">' . self::h( self::state_words( 'open', $c ) ) . '</p>';
			$rich = Rich::page( Rich::of( $c ) );
			if ( '' !== $rich ) {
				$out .= '<div class="fhe-rich">' . $rich . '</div>';
			} elseif ( '' !== (string) ( $c['how_to_enter'] ?? '' ) ) {
				$out .= '<p>' . Links::html( $c['how_to_enter'] ) . '</p>';
			}
			if ( '' !== (string) ( $c['prize'] ?? '' ) ) {
				$out .= '<p class="fhe-ev-prize">' . self::h( __( 'Prize:', 'fishotel-misc-plugin' ) . ' ' . $c['prize'] ) . '</p>';
			}
			$forum = Links::button( Links::forum_link( $event, $c ), true );
			$out  .= '<p class="fhe-ev-btns">' . $forum . ( '' !== $forum ? ' ' : '' ) . '<a class="fhe-btn' . ( '' !== $forum ? ' fhe-btn--quiet' : '' ) . '" href="' . esc_url( (string) $now['view']['contest']['url'] ) . '">' . self::h( __( 'The contest page', 'fishotel-misc-plugin' ) ) . '</a></p></section>';
		}

		/* translators: %d: contest count */
		$out .= '<h2 class="fhe-ev-h2 fhe-ev-cards-head" id="contests">' . self::h( $all ? sprintf( _n( 'The winner', 'The %d winners', $nc, 'fishotel-misc-plugin' ), $nc ) : sprintf( _n( 'The contest', 'The %d contests', $nc, 'fishotel-misc-plugin' ), $nc ) ) . '</h2>';
		if ( ! $cvs ) {
			$out .= '<p class="fhe-ev-none">' . self::h( __( 'The contests are added soon.', 'fishotel-misc-plugin' ) ) . '</p>';
		} else {
			$out .= '<ol class="fhe-ev-cards">';
			foreach ( $cvs as $cv ) {
				$out .= self::contest_card( $event, $cv );
			}
			$out .= '</ol>';
		}
		$out .= self::place( 'aside' );
		$out .= self::place( 'foot' );
		return $out . '</div>';
	}

	/**
	 * The stage (pinned markup): the view as JSON, the show inside the
	 * winner card, the bar. Without script the show already holds the
	 * winner (or the waiting words in the status line).
	 *
	 * @param array $view View.
	 * @param array $c    Contest.
	 * @return string
	 */
	public static function stage_html( array $view, array $c ) {
		$r    = $view['result'];
		$out  = '<section class="fhe-stage fhe-stage--' . self::h( $view['phase'] ) . '" id="watch" data-fhe-view="' . self::json_attr( $view ) . '"';
		$out .= ' data-fhe-poll="' . esc_url( rest_url( 'fishotel-events/v1/contest/' . $view['contest']['id'] . '/view' ) ) . '"';
		if ( self::owner() ) {
			$out .= ' data-fhe-nonce="' . self::h( wp_create_nonce( 'wp_rest' ) ) . '"';
		}
		if ( in_array( (string) $view['phase'], array( 'upcoming', 'open' ), true ) ) {
			// Seconds until the contest closes (worked out here, so the visitor's own clock does not
			// matter): a page left open starts asking for the result then.
			$at = Clock::at( (string) ( $c['closes_at'] ?? '' ) );
			if ( $at ) {
				$out .= ' data-fhe-closes-in="' . max( 0, $at->getTimestamp() - Clock::now()->getTimestamp() ) . '"';
			}
		}
		$out .= ' aria-label="' . self::h( __( 'The reveal', 'fishotel-misc-plugin' ) ) . '">';
		$out .= self::place( 'stage-frame' );
		$out .= '<div class="fhe-stage__card" data-ht-keepout>' . self::place( 'card-corner' ) . '<div class="fhe-stage__show fhe-style-' . self::h( $view['style'] ) . '" aria-live="polite">';
		if ( $r ) {
			$w    = (array) $r['winners'];
			$out .= '<p class="fhe-plain__title">' . self::h( count( $w ) > 1 ? __( 'The winners', 'fishotel-misc-plugin' ) : __( 'The winner', 'fishotel-misc-plugin' ) ) . '</p>';
			foreach ( $w as $name ) {
				$out .= '<p class="fhe-plain__winner">' . self::h( $name ) . '</p>';
			}
		} else {
			$out .= '<p class="fhe-stage__soon" aria-hidden="true">?</p>';
		}
		$out .= '</div></div>';
		$out .= '<p class="fhe-stage__status">' . self::h( self::status_line( $view, $c ) ) . '</p>';
		$out .= '<div class="fhe-stage__bar" data-ht-keepout>';
		// Hidden until the stage script runs (it shows it when there is a result): without script it would do nothing.
		$out .= '<button type="button" class="fhe-btn" data-fhe-act="watch" hidden>' . self::h( __( 'Watch the reveal again', 'fishotel-misc-plugin' ) ) . '</button>';
		$out .= '<button type="button" class="fhe-btn fhe-btn--quiet" data-fhe-act="skip" hidden>' . self::h( __( 'Skip to the winner', 'fishotel-misc-plugin' ) ) . '</button>';
		return $out . '</div></section>';
	}

	/**
	 * One fact line as HTML: the text escaped once, and every web address
	 * in it (http:// or https://) a link — so "Play here: <address>" can be
	 * pressed, on a phone too — shown short, and [words](address) a link on
	 * the words (Links::html()). A trailing full stop, comma or bracket stays
	 * text. An address of another site is marked nofollow. The view keeps
	 * the plain text.
	 *
	 * @param string $fact The line.
	 * @return string
	 */
	public static function fact_html( $fact ) {
		return Links::html( $fact );
	}

	/**
	 * The contest page.
	 *
	 * @param array $event Event.
	 * @param array $c     Contest.
	 * @return string
	 */
	public static function contest_html( array $event, array $c ) {
		$cvs  = self::contest_views( $event );
		$nc   = count( $cvs );
		$view = null;
		$prev = null;
		$next = null;
		foreach ( $cvs as $i => $cv ) {
			if ( (string) $cv['c']['id'] === (string) $c['id'] ) {
				$view = $cv['view'];
				$prev = $i > 0 ? $cvs[ $i - 1 ] : null;
				$next = isset( $cvs[ $i + 1 ] ) ? $cvs[ $i + 1 ] : null;
			}
		}
		if ( null === $view ) {
			$now  = Clock::now();
			$view = View::build( $c, $event, Contest_Store::state( (string) $c['id'], $now ), $now );
		}
		$kinds = Registry::kinds();
		$k     = isset( $kinds[ (string) ( $c['kind'] ?? '' ) ] ) ? $kinds[ (string) $c['kind'] ] : null;
		$eurl  = View::event_url( $event );

		$out  = '<div class="fhe-ev fhe-ev--contest">';
		$out .= self::banners( $event );
		$out .= self::place( 'head' );
		/* translators: 1: event title, 2: contest count */
		$out .= '<p class="fhe-ev-back"><a href="' . esc_url( $eurl ) . '">← ' . self::h( sprintf( _n( '%1$s: the contest', '%1$s: all %2$d contests', $nc, 'fishotel-misc-plugin' ), $event['title'], $nc ) ) . '</a></p>';
		$out .= self::strip( $event, $cvs, (string) $c['id'] );

		$out .= '<header class="fhe-ev-panel fhe-ev-now">';
		$where = array();
		if ( $nc ) {
			/* translators: 1: contest number, 2: contest count */
			$where[] = sprintf( __( 'Contest %1$d of %2$d', 'fishotel-misc-plugin' ), (int) $c['n'], $nc );
		}
		$dl = self::days_line( $event, $c );
		if ( '' !== $dl ) {
			$where[] = $dl;
		}
		$out .= '<p class="fhe-ev-tag">' . self::h( implode( ' · ', $where ) ) . '</p>';
		$out .= '<h1 class="fhe-ev-title">' . self::h( $c['title'] ) . '</h1>';
		$out .= '<p class="fhe-ev-cardc__days">' . self::h( self::range( (string) ( $c['from'] ?? '' ), (string) ( $c['to'] ?? '' ) ) ) . '</p>';
		if ( '' !== (string) ( $c['prize'] ?? '' ) ) {
			$out .= '<p class="fhe-ev-prize">' . self::h( __( 'Prize:', 'fishotel-misc-plugin' ) . ' ' . $c['prize'] ) . '</p>';
		}
		$facts = (array) $view['facts'];
		$rich  = Rich::page( Rich::of( $c ) ); // Decided on what prints: a stored text that cleans to nothing leaves the plain line.
		if ( '' !== $rich ) {
			// The rich How to enter in place of the plain line a kind lists among its facts (the line
			// leaves the list); a kind that lists none (a drawing) still shows it while entries are taken.
			$plain = trim( (string) ( $c['how_to_enter'] ?? '' ) );
			$found = false;
			foreach ( $facts as $i => $f ) {
				if ( '' !== $plain && trim( (string) $f ) === $plain ) {
					unset( $facts[ $i ] );
					$found = true;
					break;
				}
			}
			if ( $found || in_array( (string) $view['phase'], array( 'upcoming', 'open' ), true ) ) {
				$out .= '<div class="fhe-rich fhe-ev-howto">' . $rich . '</div>';
			}
			$facts = array_values( $facts );
		}
		if ( $facts ) {
			$out .= '<ul class="fhe-ev-facts"><li>' . implode( '</li><li>', array_map( array( self::class, 'fact_html' ), $facts ) ) . '</li></ul>';
		}
		if ( '' !== (string) $view['contest']['kind_label'] ) {
			$out .= '<p class="fhe-ev-how">' . self::h( __( 'How the winner is picked:', 'fishotel-misc-plugin' ) . ' ' . $view['contest']['kind_label'] ) . '</p>';
		}
		$forum = Links::button( Links::forum_link( $event, $c ), 'open' === (string) $view['phase'] );
		if ( '' !== $forum ) {
			$out .= '<p class="fhe-ev-btns">' . $forum . '</p>';
		}
		$out .= '<nav class="fhe-ev-where" aria-label="' . self::h( __( 'The other contests', 'fishotel-misc-plugin' ) ) . '">';
		if ( $prev ) {
			/* translators: 1: number, 2: title */
			$out .= '<a class="fhe-ev-where__prev" href="' . esc_url( (string) $prev['view']['contest']['url'] ) . '">← ' . self::h( sprintf( __( 'Contest %1$d: %2$s', 'fishotel-misc-plugin' ), (int) $prev['c']['n'], $prev['c']['title'] ) ) . '</a>';
		}
		$out .= '<a class="fhe-ev-where__event" href="' . esc_url( $eurl ) . '">' . self::h( $event['title'] ) . '</a>';
		if ( $next ) {
			$out .= '<a class="fhe-ev-where__next" href="' . esc_url( (string) $next['view']['contest']['url'] ) . '">' . self::h( sprintf( __( 'Contest %1$d: %2$s', 'fishotel-misc-plugin' ), (int) $next['c']['n'], $next['c']['title'] ) ) . ' →</a>';
		}
		$out .= '</nav></header>';

		$out .= self::stage_html( $view, $c );

		if ( $view['result'] && $k ) {
			try {
				$rec = (string) $k->record_html( $c, $view );
			} catch ( \Throwable $e ) {
				$rec = '';
			}
			if ( '' !== $rec ) {
				$out .= '<section class="fhe-ev-panel fhe-ev-record" aria-label="' . self::h( __( 'The record', 'fishotel-misc-plugin' ) ) . '">' . $rec . '</section>'; // The kind escapes its record (contract-tested).
			}
		}

		if ( self::owner() && $k ) {
			$out .= self::forum_html( $event, $c, $view, $k );
		}
		$out .= self::place( 'aside' );
		$out .= self::place( 'foot' );
		return $out . '</div>';
	}

	/**
	 * Copy for the forum (the owner only): read-only text, with Copy.
	 *
	 * @param array $event Event.
	 * @param array $c     Contest.
	 * @param array $view  View.
	 * @param Kind  $k     Kind.
	 * @return string
	 */
	private static function forum_html( array $event, array $c, array $view, Kind $k ) {
		$url  = (string) $view['contest']['url'];
		$urls = array(
			'contest'    => $url,
			'watch'      => $url . '#watch',
			'event'      => View::event_url( $event ),
			'check_page' => Contest_Store::settings()['check_page'],
		);
		$whens = array( 'opening' => __( 'The opening post', 'fishotel-misc-plugin' ) );
		if ( $view['result'] ) {
			$whens['result'] = __( 'The result post', 'fishotel-misc-plugin' );
		}
		$out  = '<section class="fhe-ev-panel fhe-ev-forum" aria-label="' . self::h( __( 'Copy for the forum', 'fishotel-misc-plugin' ) ) . '">';
		$out .= '<h2 class="fhe-ev-h2">' . self::h( __( 'Copy for the forum', 'fishotel-misc-plugin' ) ) . '</h2><p class="fhe-ev-note">' . self::h( __( 'Only you see this part.', 'fishotel-misc-plugin' ) ) . '</p>';
		foreach ( $whens as $when => $label ) {
			try {
				list( $fc, $fv ) = Links::for_forum( $c, $view ); // How to enter as plain lines: the words, then the address.
				$text            = (string) $k->forum_text( $fc, $fv, $urls, $when );
			} catch ( \Throwable $e ) {
				$text = '';
			}
			$id   = 'fhe-forum-' . $c['id'] . '-' . $when;
			$out .= '<p class="fhe-ev-forum__row"><label for="' . self::h( $id ) . '">' . self::h( $label ) . '</label>';
			$out .= '<textarea readonly id="' . self::h( $id ) . '" rows="6">' . htmlspecialchars( $text, ENT_QUOTES, 'UTF-8', true ) . '</textarea>';
			$out .= '<button type="button" class="fhe-btn fhe-btn--quiet" data-fhe-copy="' . self::h( $id ) . '">' . self::h( __( 'Copy', 'fishotel-misc-plugin' ) ) . '</button></p>';
		}
		return $out . '</section>';
	}

	/* ---- the Giveaways list ----------------------------------------------------- */

	/**
	 * The public events' cards, by group (open / drawn / past). Lines come
	 * from Contest_Store::summary(), never a record. With no public event
	 * every group is empty and nothing is enqueued.
	 *
	 * @return array{open: string[], drawn: string[], past: string[]}
	 */
	public static function list_cards() {
		$out    = array(
			'open'  => array(),
			'drawn' => array(),
			'past'  => array(),
		);
		$sort   = array(
			'open'  => array(),
			'drawn' => array(),
			'past'  => array(),
		);
		$themes = array();
		foreach ( Contest_Store::defs()['events'] as $event ) {
			if ( ! is_array( $event ) || empty( $event['public'] ) || '' === (string) ( $event['short'] ?? '' ) ) {
				continue;
			}
			$card              = self::list_card( $event );
			$out[ $card[0] ][] = $card[1];
			$sort[ $card[0] ][] = (string) ( $event['first_day'] ?? '' );
			$themes[]          = Registry::theme_for( $event );
		}
		foreach ( $out as $g => $list ) {
			if ( count( $list ) > 1 ) {
				$keys = $sort[ $g ];
				$idx  = array_keys( $list );
				usort(
					$idx,
					function ( $a, $b ) use ( $keys, $g ) {
						$d = strcmp( $keys[ $a ], $keys[ $b ] );
						return 'open' === $g ? $d : -$d;
					}
				);
				$out[ $g ] = array_map(
					function ( $i ) use ( $list ) {
						return $list[ $i ];
					},
					$idx
				);
			}
		}
		if ( $themes ) {
			$all = Registry::themes();
			wp_enqueue_style( 'fhe-event', Events::url() . 'core/css/event.css', array(), defined( 'FISHOTEL_MISC_VERSION' ) ? FISHOTEL_MISC_VERSION : false );
			foreach ( array_unique( $themes ) as $tid ) {
				if ( isset( $all[ $tid ] ) && '' !== (string) $all[ $tid ]['url'] ) {
					wp_enqueue_style( 'fhe-theme-' . $tid, $all[ $tid ]['url'] . 'theme.css', array( 'fhe-event' ), defined( 'FISHOTEL_MISC_VERSION' ) ? FISHOTEL_MISC_VERSION : false );
				}
			}
		}
		return $out;
	}

	/**
	 * One event's card for the list, and its group.
	 *
	 * @param array $event Event.
	 * @return array [ group, html ].
	 */
	private static function list_card( array $event ) {
		$tid   = Registry::theme_for( $event );
		$days  = self::days( $event );
		$today = self::today();
		$cs    = self::contests_of( $event );
		$all   = (bool) $cs;
		$lines = '';
		foreach ( $cs as $c ) {
			$s     = Contest_Store::summary( (string) $c['id'] );
			$phase = (string) $s['phase'];
			$all   = $all && 'decided' === $phase;
			$text  = 'decided' === $phase && $s['winners'] ? __( 'Winner:', 'fishotel-misc-plugin' ) . ' <strong>' . self::h( implode( ', ', (array) $s['winners'] ) ) . '</strong>' : self::h( self::state_words( $phase, $c ) );
			/* translators: 1: number, 2: title */
			$lines .= '<li class="fhe-ev-card__c is-' . self::h( $phase ) . '"><a href="' . esc_url( View::contest_url( $event, $c ) ) . '">' . self::h( sprintf( __( 'Contest %1$d: %2$s', 'fishotel-misc-plugin' ), (int) $c['n'], $c['title'] ) ) . '</a> <span class="fhe-ev-card__state">' . $text . '</span></li>';
		}
		$group = ! empty( $event['ended'] ) ? 'past' : ( $all ? 'drawn' : 'open' );
		$html  = '<article class="fhe-ev-card fhe-theme-' . self::h( $tid ) . '">';
		$meta  = array();
		if ( $days ) {
			$meta[] = self::count( count( $days ), __( 'day', 'fishotel-misc-plugin' ), __( 'days', 'fishotel-misc-plugin' ) );
		}
		$meta[] = self::count( count( $cs ), __( 'contest', 'fishotel-misc-plugin' ), __( 'contests', 'fishotel-misc-plugin' ) );
		$html  .= '<p class="fhe-gw-kind">' . self::h( __( 'Event', 'fishotel-misc-plugin' ) . ' · ' . implode( ' · ', $meta ) ) . '</p>';
		$html  .= '<h3><a href="' . esc_url( View::event_url( $event ) ) . '">' . self::h( $event['title'] ) . '</a></h3>';
		if ( '' !== (string) ( $event['tagline'] ?? '' ) ) {
			$html .= '<p class="fhe-ev-card__tag">' . Links::html( $event['tagline'] ) . '</p>';
		}
		if ( $days ) {
			$html .= '<ol class="fhe-days fhe-days--mini" style="--fhe-days:' . count( $days ) . '" aria-hidden="true">';
			foreach ( $days as $i => $d ) {
				$html .= '<li class="fhe-days__day ' . self::day_state( $d, $today ) . '"></li>';
			}
			$html .= '</ol><p class="fhe-gw-meta">' . self::h( self::range( $days[0], $days[ count( $days ) - 1 ] ) ) . '</p>';
		}
		if ( $lines ) {
			$html .= '<ul class="fhe-ev-card__list">' . $lines . '</ul>';
		}
		$html .= '<p class="fhe-gw-links"><a class="fhe-gw-go" href="' . esc_url( View::event_url( $event ) ) . '">' . self::h( __( 'See the event', 'fishotel-misc-plugin' ) ) . '</a></p>';
		return array( $group, $html . '</article>' );
	}
}
