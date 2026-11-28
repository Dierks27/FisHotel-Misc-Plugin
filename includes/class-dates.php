<?php
/**
 * US dates — the one place this plugin's PHP writes a date for a person
 * to read, and reads a date a person typed.
 *
 * A person reads a date as MM-DD-YY (11-27-26). What is STORED never
 * changes: the database, event notes ("sale_ready:2026-05-20"), REST and
 * AJAX payloads, exports, file names and every value="" attribute stay
 * YYYY-MM-DD. Call us() at the last moment, where the date is printed.
 *
 *   - us( '2026-11-27' )                → '11-27-26'
 *   - us_time( '2026-11-27 09:14' )     → '11-27-26 09:14'
 *   - stamp( $unix_time )               → '11-27-26 09:14' in the site zone
 *   - day( $unix_time )                 → '11-27-26' in the site zone
 *   - from_utc( '2026-11-27 15:14:03' ) → '11-27-26 09:14' in the site zone
 *   - parse( '11/27/26' )               → [ 'date' => '2026-11-27', 'error' => '' ]
 *   - field( '0026-11-27' )             → '2026-11-27' — what a calendar field posted
 *   - why_not( '2099-01-01', '', $max ) → 'Pick a date on or before 11-28-28.'
 *   - in_text( 'changed 2026-12-20' )   → 'changed 12-20-26' — a stored sentence, as it is shown
 *   - html( 'on sale 12-12-26' )        → the same words, escaped, the date in a span that does not break
 *
 * To change how every date reads, change DATE (and the two sprintf()
 * lines of us(), which write the same shape without a clock) — and
 * admin/js/fishotel-dates.js, the page's twin. Both are run against
 * tests/fixtures/us-dates.json.
 *
 * us() works on the digits alone: a date is a calendar day, so it is
 * never passed through a time stamp or a time zone, where it could slip
 * to the day before.
 *
 * @package FisHotel\Misc
 */

namespace FisHotel\Misc;

defined( 'ABSPATH' ) || exit;

/**
 * Class Dates
 */
class Dates {

	/**
	 * A date as a person reads it — PHP date() letters (11-27-26).
	 *
	 * @var string
	 */
	const DATE = 'm-d-y';

	/**
	 * The time beside a date (09:14).
	 *
	 * @var string
	 */
	const TIME = 'H:i';

	/**
	 * The day a refusal shows as its example (stored form).
	 *
	 * @var string
	 */
	const EXAMPLE = '2026-11-27';

	/**
	 * A typed date is refused outside these years: nobody means the year
	 * 26 or 3026 (the page's twin: YEAR_FIRST / YEAR_LAST).
	 *
	 * @var int
	 */
	const YEAR_FIRST = 1900;
	const YEAR_LAST  = 2100;

	/**
	 * A day picked on a calendar is one of this shop's days: from FIRST
	 * to LAST (stored form). MM-DD-YY names every one of them.
	 *
	 * @var string
	 */
	const FIRST = '2000-01-01';
	const LAST  = '2099-12-31';

	/**
	 * The script handle of admin/js/fishotel-dates.js.
	 *
	 * @var string
	 */
	const SCRIPT = 'fishotel-dates';

	/**
	 * Whether a value is a stored date: YYYY-MM-DD and a real day.
	 *
	 * @param mixed $ymd A value.
	 * @return bool
	 */
	public static function is_ymd( $ymd ) {
		if ( ! is_string( $ymd ) || 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * A stored date as a person reads it: 2026-11-27 → 11-27-26.
	 *
	 * A date-time gives its date alone. A year outside 2000–2099 is
	 * written in full, so it cannot be read as another century. Anything
	 * that is not a stored date comes back as it was — nothing is hidden.
	 *
	 * @param mixed  $ymd   YYYY-MM-DD (or a date-time starting with one).
	 * @param string $empty What nothing reads as.
	 * @return string
	 */
	public static function us( $ymd, $empty = '' ) {
		if ( null === $ymd || false === $ymd || ! is_scalar( $ymd ) || '' === trim( (string) $ymd ) ) {
			return (string) $empty;
		}
		$text = trim( (string) $ymd );
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?:[ T].*)?$/', $text, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $text;
		}
		$year = (int) $m[1];
		if ( $year < 2000 || $year > 2099 ) {
			return sprintf( '%s-%s-%04d', $m[2], $m[3], $year );
		}
		return sprintf( '%s-%s-%02d', $m[2], $m[3], $year % 100 );
	}

	/**
	 * A stored date-time as a person reads it, its time part kept:
	 * 2026-11-27 09:14 → 11-27-26 09:14.
	 *
	 * @param mixed  $value YYYY-MM-DD HH:MM[:SS] (or a date alone).
	 * @param string $empty What nothing reads as.
	 * @return string
	 */
	public static function us_time( $value, $empty = '' ) {
		if ( null === $value || false === $value || ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
			return (string) $empty;
		}
		$text = trim( (string) $value );
		if ( 1 !== preg_match( '/^(\d{4}-\d{2}-\d{2})(?:[ T](.*))?$/', $text, $m ) || ! self::is_ymd( $m[1] ) ) {
			return $text;
		}
		$rest = isset( $m[2] ) ? trim( $m[2] ) : '';
		return self::us( $m[1] ) . ( '' !== $rest ? ' ' . $rest : '' );
	}

	/**
	 * A moment in the site's zone: 11-27-26 09:14.
	 *
	 * @param int                       $timestamp UNIX time.
	 * @param \DateTimeZone|string|null $tz        A zone (null = the site's, UTC without WordPress).
	 * @param bool                      $seconds   With the seconds.
	 * @return string '' when there is no moment.
	 */
	public static function stamp( $timestamp, $tz = null, $seconds = false ) {
		return self::moment( $timestamp, $tz, self::DATE . ' ' . self::TIME . ( $seconds ? ':s' : '' ) );
	}

	/**
	 * The calendar day of a moment in the site's zone: 11-27-26.
	 *
	 * @param int                       $timestamp UNIX time.
	 * @param \DateTimeZone|string|null $tz        A zone (null = the site's).
	 * @return string '' when there is no moment.
	 */
	public static function day( $timestamp, $tz = null ) {
		return self::moment( $timestamp, $tz, self::DATE );
	}

	/**
	 * A stored UTC date-time ('Y-m-d H:i:s') in the site's zone:
	 * 11-27-26 09:14. Text that is no time comes back as it was.
	 *
	 * @param mixed                     $utc A stored UTC date-time.
	 * @param \DateTimeZone|string|null $tz  A zone (null = the site's).
	 * @return string
	 */
	public static function from_utc( $utc, $tz = null ) {
		if ( null === $utc || ! is_scalar( $utc ) || '' === trim( (string) $utc ) || 0 === strpos( (string) $utc, '0000-00-00' ) ) {
			return '';
		}
		$ts = strtotime( trim( (string) $utc ) . ' UTC' );
		if ( false === $ts || $ts <= 0 ) {
			return (string) $utc;
		}
		return self::stamp( $ts, $tz );
	}

	/**
	 * A moment written with date() letters in a zone.
	 *
	 * @param int                       $timestamp UNIX time.
	 * @param \DateTimeZone|string|null $tz        A zone.
	 * @param string                    $format    date() letters.
	 * @return string
	 */
	private static function moment( $timestamp, $tz, $format ) {
		$timestamp = (int) $timestamp;
		if ( $timestamp <= 0 ) {
			return '';
		}
		try {
			$date = new \DateTimeImmutable( '@' . $timestamp );
			return $date->setTimezone( self::zone( $tz ) )->format( $format );
		} catch ( \Exception $e ) {
			return gmdate( $format, $timestamp );
		}
	}

	/**
	 * The zone to write a moment in.
	 *
	 * @param \DateTimeZone|string|null $tz A zone, a zone's name, or null for the site's.
	 * @return \DateTimeZone
	 */
	private static function zone( $tz ) {
		if ( $tz instanceof \DateTimeZone ) {
			return $tz;
		}
		if ( is_string( $tz ) && '' !== $tz ) {
			try {
				return new \DateTimeZone( $tz );
			} catch ( \Exception $e ) {
				return new \DateTimeZone( 'UTC' );
			}
		}
		if ( function_exists( 'wp_timezone' ) ) {
			$site = wp_timezone();
			if ( $site instanceof \DateTimeZone ) {
				return $site;
			}
		}
		return new \DateTimeZone( 'UTC' );
	}

	/**
	 * A date a person typed, read: month first — MM-DD-YY, MM/DD/YY,
	 * MM-DD-YYYY, M/D/YY (dots too) — or the stored YYYY-MM-DD. A year of
	 * two digits is 20YY. A date that does not exist (02-30-26, month 13)
	 * is refused with one plain sentence; it is never moved to another
	 * day. Nothing typed is no date and no error.
	 *
	 * @param mixed $typed What was typed.
	 * @return array{date:string,error:string} date is YYYY-MM-DD or ''.
	 */
	public static function parse( $typed ) {
		$out  = array( 'date' => '', 'error' => '' );
		$text = is_scalar( $typed ) ? trim( (string) $typed ) : '';
		if ( '' === $text ) {
			return $out;
		}

		if ( 1 === preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $m ) ) {
			$year  = (int) $m[1];
			$month = (int) $m[2];
			$day   = (int) $m[3];
		} elseif ( 1 === preg_match( '#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{2}|\d{4})$#', $text, $m ) ) {
			$month = (int) $m[1];
			$day   = (int) $m[2];
			$year  = 2 === strlen( $m[3] ) ? 2000 + (int) $m[3] : (int) $m[3];
		} else {
			/* translators: 1: what was typed, 2: an example date */
			$out['error'] = sprintf( __( '"%1$s" is not a date — type the month, the day and the year, like %2$s.', 'fishotel-misc-plugin' ), $text, self::us( self::EXAMPLE ) );
			return $out;
		}

		if ( $year < 1 || ! checkdate( $month, $day, $year ) ) {
			/* translators: %s: what was typed */
			$out['error'] = sprintf( __( '%s is not a day on the calendar.', 'fishotel-misc-plugin' ), $text );
			return $out;
		}
		if ( $year < self::YEAR_FIRST || $year > self::YEAR_LAST ) {
			$out['error'] = self::year_words( $text );
			return $out;
		}

		$out['date'] = sprintf( '%04d-%02d-%02d', $year, $month, $day );
		return $out;
	}

	/**
	 * The sentence for a year nobody means (0026, 1126, 3026).
	 *
	 * @param string $shown The date as the person sees it.
	 * @return string
	 */
	public static function year_words( $shown ) {
		/* translators: 1: the date, 2: a year in two digits, 3: the same year in four */
		return sprintf( __( '%1$s: that year cannot be right — type the year like %2$s or %3$s.', 'fishotel-misc-plugin' ), (string) $shown, substr( self::EXAMPLE, 2, 2 ), substr( self::EXAMPLE, 0, 4 ) );
	}

	/**
	 * What a calendar field posted, as the date it means. A browser's
	 * calendar writes a year typed as "26" as 0026; a two-digit year is
	 * 20YY, so that is 2026 (the page does the same in front of the
	 * person — fhDates.watch()). Anything else comes back trimmed, as it
	 * was: the handler's own checks refuse what is not a date.
	 *
	 * @param mixed $raw The posted value (YYYY-MM-DD, or with a time: YYYY-MM-DDTHH:MM).
	 * @return string
	 */
	public static function field( $raw ) {
		$text = is_scalar( $raw ) && ! is_bool( $raw ) ? trim( (string) $raw ) : '';
		if ( 1 === preg_match( '/^00(\d{2})(-\d{2}-\d{2}(?:T[\d:.]*)?)$/', $text, $m ) ) {
			return '20' . $m[1] . $m[2];
		}
		return $text;
	}

	/**
	 * Whether a stored date is one of this shop's days (FIRST to LAST):
	 * a real day whose year is not 0026, 1126 or 3026.
	 *
	 * @param mixed $ymd YYYY-MM-DD.
	 * @return bool
	 */
	public static function in_years( $ymd ) {
		return self::is_ymd( $ymd ) && strcmp( $ymd, self::FIRST ) >= 0 && strcmp( $ymd, self::LAST ) <= 0;
	}

	/**
	 * Why a picked day is refused, in one plain sentence ('' = it is
	 * fine) — the server's twin of the pop-up's check(). A year outside
	 * FIRST–LAST is named as the problem; an earliest day of FIRST only
	 * keeps such years out, so it is never written ("from 01-01-00 to …"
	 * reads like a mistake).
	 *
	 * @param mixed  $ymd A stored date (YYYY-MM-DD).
	 * @param string $min The earliest day allowed ('' = none).
	 * @param string $max The latest day allowed ('' = none).
	 * @return string
	 */
	public static function why_not( $ymd, $min = '', $max = '' ) {
		if ( ! self::is_ymd( $ymd ) ) {
			return __( 'That is not a date.', 'fishotel-misc-plugin' );
		}
		if ( ! self::in_years( $ymd ) ) {
			return self::year_words( self::us( $ymd ) );
		}
		$min   = self::is_ymd( $min ) && strcmp( $min, self::FIRST ) > 0 ? (string) $min : '';
		$max   = self::is_ymd( $max ) ? (string) $max : '';
		$early = '' !== $min && strcmp( $ymd, $min ) < 0;
		$late  = '' !== $max && strcmp( $ymd, $max ) > 0;
		if ( ! $early && ! $late ) {
			return '';
		}
		$words = self::script_words();
		if ( '' !== $min && '' !== $max ) {
			return sprintf( $words['range'], self::us( $min ), self::us( $max ) );
		}
		return $early ? sprintf( $words['tooEarly'], self::us( $min ) ) : sprintf( $words['tooLate'], self::us( $max ) );
	}

	/**
	 * A stored sentence as it is shown: every stored date standing in it
	 * as a word of its own (2026-12-20, with or without a time after it)
	 * reads MM-DD-YY. What is stored is not touched — call this where the
	 * sentence is printed. A date that is part of something else (a file
	 * name, a version, a longer number) is left alone.
	 *
	 * @param mixed $text A sentence.
	 * @return string
	 */
	public static function in_text( $text ) {
		if ( ! is_scalar( $text ) || '' === (string) $text ) {
			return '';
		}
		$out = preg_replace_callback(
			'/(?<![\w\/.:\-])(\d{4})-(\d{2})-(\d{2})(?![\w\/\-]|[.:]\w)/',
			static function ( $m ) {
				return self::in_years( $m[0] ) ? self::us( $m[0] ) : $m[0];
			},
			(string) $text
		);
		return null === $out ? (string) $text : $out;
	}

	/**
	 * Words for a screen, escaped, each date in them (11-27-26, with its
	 * time when one follows) in a span that does not break — so a narrow
	 * column never splits a date at its hyphen. Returns HTML: print it
	 * as it is.
	 *
	 * @param mixed $text Plain words (already through us() where they carry a date).
	 * @return string
	 */
	public static function html( $text ) {
		$plain = is_scalar( $text ) ? (string) $text : '';
		$safe  = function_exists( 'esc_html' ) ? esc_html( $plain ) : htmlspecialchars( $plain, ENT_QUOTES, 'UTF-8' );
		$out   = preg_replace( '/(?<![\w\-])\d{2}-\d{2}-(?:\d{4}|\d{2})(?: \d{2}:\d{2}(?::\d{2})?)?(?![\w\-])/', '<span class="fh-date" style="white-space:nowrap">$0</span>', $safe );
		return null === $out ? $safe : $out;
	}

	/**
	 * A typed date as YYYY-MM-DD, or null when there is none or it is
	 * refused (parse() says why).
	 *
	 * @param mixed $typed What was typed.
	 * @return string|null
	 */
	public static function to_ymd( $typed ) {
		$read = self::parse( $typed );
		return '' !== $read['date'] ? $read['date'] : null;
	}

	/**
	 * The page's twin: registers admin/js/fishotel-dates.js (the same
	 * format and parse, and the pop-up calendar that replaces a typed
	 * date) so a section's script can name it as a dependency. Safe to
	 * call more than once.
	 */
	public static function register_script() {
		if ( ! function_exists( 'wp_register_script' ) || ! defined( 'FISHOTEL_MISC_URL' ) ) {
			return;
		}
		if ( function_exists( 'wp_script_is' ) && wp_script_is( self::SCRIPT, 'registered' ) ) {
			return;
		}
		wp_register_script( self::SCRIPT, FISHOTEL_MISC_URL . 'admin/js/fishotel-dates.js', array(), FISHOTEL_MISC_VERSION, true );
		wp_localize_script( self::SCRIPT, 'fhDatesI18n', self::script_words() );
	}

	/**
	 * Every wp-admin page: the script is on it, so every calendar field
	 * there (<input type="date">) reads a year typed as "26" as 2026 in
	 * front of the person — a browser alone would keep the year 0026.
	 * Hooked on admin_enqueue_scripts by the plugin.
	 */
	public static function enqueue() {
		self::register_script();
		if ( function_exists( 'wp_enqueue_script' ) && defined( 'FISHOTEL_MISC_URL' ) ) {
			wp_enqueue_script( self::SCRIPT );
		}
	}

	/**
	 * WordPress's own list screens (Posts, Pages, Products, Media,
	 * Comments) write their Date column year first, through the
	 * translatable format 'Y/m/d'. In wp-admin that format reads as ours.
	 * Hooked on gettext_default by the plugin; only that one string of WordPress
	 * itself is answered.
	 *
	 * @param string $translation The translated text.
	 * @param string $text        The text as written in the code.
	 * @param string $domain      The text domain.
	 * @return string
	 */
	public static function wordpress_format( $translation, $text, $domain ) {
		return ( 'Y/m/d' === $text && 'default' === $domain ) ? self::DATE : $translation;
	}

	/**
	 * The words of the pop-up calendar and of the page's refusals.
	 *
	 * @return array<string,string>
	 */
	public static function script_words() {
		return array(
			'save'     => __( 'Save', 'fishotel-misc-plugin' ),
			'cancel'   => __( 'Cancel', 'fishotel-misc-plugin' ),
			'clear'    => __( 'No date', 'fishotel-misc-plugin' ),
			'date'     => __( 'Date', 'fishotel-misc-plugin' ),
			'pick'     => __( 'Pick a date first.', 'fishotel-misc-plugin' ),
			/* translators: %s: the words on the button that saves no date */
			'pickOr'   => __( 'Pick a date first, or choose "%s".', 'fishotel-misc-plugin' ),
			/* translators: 1: earliest date, 2: latest date */
			'range'    => __( 'Pick a date from %1$s to %2$s.', 'fishotel-misc-plugin' ),
			/* translators: %s: earliest date */
			'tooEarly' => __( 'Pick a date on or after %s.', 'fishotel-misc-plugin' ),
			/* translators: %s: latest date */
			'tooLate'  => __( 'Pick a date on or before %s.', 'fishotel-misc-plugin' ),
			/* translators: 1: what was typed, 2: an example date */
			'notDate'  => __( '"%1$s" is not a date — type the month, the day and the year, like %2$s.', 'fishotel-misc-plugin' ),
			/* translators: %s: what was typed */
			'noDay'    => __( '%s is not a day on the calendar.', 'fishotel-misc-plugin' ),
			/* translators: 1: the date, 2: a year in two digits, 3: the same year in four */
			'noYear'   => __( '%1$s: that year cannot be right — type the year like %2$s or %3$s.', 'fishotel-misc-plugin' ),
			'example'  => self::us( self::EXAMPLE ),
		);
	}
}
