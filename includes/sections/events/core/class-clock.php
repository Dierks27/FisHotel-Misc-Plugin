<?php
/**
 * The shop's clock: every time in Events is worked out in wp_timezone()
 * (never strtotime on a bare date), stored in UTC ('2031-01-09T15:02:11Z')
 * and shown as people read it: '01-07-31 9:00 PM CST' (the date through
 * \FisHotel\Misc\Dates::us(), the zone as its abbreviation, or 'UTC−6' for
 * a bare offset).
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Clock
 */
final class Clock {

	/**
	 * A frozen "now" (tests only).
	 *
	 * @var \DateTimeImmutable|null
	 */
	private static $frozen = null;

	/**
	 * The shop's zone.
	 *
	 * @return \DateTimeZone
	 */
	public static function zone() {
		return function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
	}

	/**
	 * Now, in the shop's zone.
	 *
	 * @return \DateTimeImmutable
	 */
	public static function now() {
		if ( self::$frozen ) {
			return self::$frozen->setTimezone( self::zone() );
		}
		return new \DateTimeImmutable( 'now', self::zone() );
	}

	/**
	 * Hold "now" at a time (tests); null lets it run again.
	 *
	 * @param \DateTimeImmutable|null $t Time.
	 */
	public static function freeze( $t ) {
		self::$frozen = $t instanceof \DateTimeImmutable ? $t : null;
	}

	/**
	 * 'Y-m-d H:i' in the shop's zone — also 'Y-m-d' (midnight), a
	 * datetime-local value ('Y-m-dTH:i', with or without ':s'), and a
	 * one-digit hour ('9:00'); null when it is not a real time (24:00,
	 * 21:60, 2031-02-30 …). A time in the hour skipped when the clocks go
	 * forward reads as the hour after; one in the hour repeated when they
	 * go back reads as the first (daylight) one — PHP's own rule.
	 *
	 * @param string $ymd_hi Text.
	 * @return \DateTimeImmutable|null
	 */
	public static function at( $ymd_hi ) {
		$s = trim( (string) $ymd_hi );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $s ) ) {
			$s .= ' 00:00';
		}
		if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2})[ T](\d{1,2}):(\d{2})(?::(\d{2}))?$/', $s, $m ) ) {
			return null;
		}
		$s = sprintf( '%s %02d:%s:%s', $m[1], (int) $m[2], $m[3], isset( $m[4] ) && '' !== $m[4] ? $m[4] : '00' );
		$t = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $s, self::zone() );
		$e = \DateTimeImmutable::getLastErrors();
		if ( ! $t || ( is_array( $e ) && ( $e['warning_count'] || $e['error_count'] ) ) ) {
			return null;
		}
		return $t;
	}

	/**
	 * A time stored in UTC: 2031-01-09T15:02:11Z.
	 *
	 * @param \DateTimeImmutable $t Time.
	 * @return string
	 */
	public static function utc( \DateTimeImmutable $t ) {
		return $t->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
	}

	/**
	 * A stored UTC time back in the shop's zone (null when it is not one).
	 *
	 * @param string $utc 2031-01-09T15:02:11Z (or 'Y-m-d H:i:s' in UTC).
	 * @return \DateTimeImmutable|null
	 */
	public static function from_utc( $utc ) {
		$s = trim( (string) $utc );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?Z?$/', $s ) ) {
			return null;
		}
		try {
			$t = new \DateTimeImmutable( rtrim( str_replace( 'T', ' ', $s ), 'Z' ), new \DateTimeZone( 'UTC' ) );
		} catch ( \Exception $e ) {
			return null;
		}
		return $t->setTimezone( self::zone() );
	}

	/**
	 * The zone in words for a moment: 'CST' / 'CDT' for a named zone, 'UTC−6' for an offset.
	 *
	 * @param \DateTimeImmutable $t Moment (any zone; read in the shop's).
	 * @return string
	 */
	private static function words_at( \DateTimeImmutable $t ) {
		$t    = $t->setTimezone( self::zone() );
		$name = self::zone()->getName();
		$abbr = $t->format( 'T' );
		if ( preg_match( '/^[+-]\d{2}:\d{2}$/', $name ) || ! preg_match( '/^[A-Z]{2,6}$/', $abbr ) ) {
			$secs = $t->getOffset();
			if ( 0 === $secs ) {
				return 'UTC';
			}
			$h = intdiv( abs( $secs ), 3600 );
			$m = intdiv( abs( $secs ) % 3600, 60 );
			return 'UTC' . ( $secs < 0 ? "\u{2212}" : '+' ) . $h . ( $m ? ':' . sprintf( '%02d', $m ) : '' );
		}
		return $abbr;
	}

	/**
	 * The shop's zone in words now: 'CST' for a named zone, 'UTC−6' for an offset.
	 *
	 * @return string
	 */
	public static function zone_words() {
		return self::words_at( self::now() );
	}

	/**
	 * Whether the shop is set to UTC+0 (the WordPress default nobody chose):
	 * the zone UTC (or Etc/UTC, GMT…) or the offset 0. A named zone that
	 * happens to be at +0 (Europe/London in winter) is a real choice: false.
	 *
	 * @return bool
	 */
	public static function is_utc_zero() {
		$name = self::zone()->getName();
		$utc = array( 'UTC', 'Etc/UTC', 'UCT', 'Etc/UCT', 'GMT', 'Etc/GMT', 'GMT0', 'Etc/GMT0', 'GMT+0', 'Etc/GMT+0', 'GMT-0', 'Etc/GMT-0', 'Greenwich', 'Etc/Greenwich', 'Universal', 'Etc/Universal', 'Zulu', 'Etc/Zulu', 'Z' );
		if ( in_array( $name, $utc, true ) ) {
			return true;
		}
		return (bool) preg_match( '/^[+-]00:00$/', $name );
	}

	/**
	 * A moment as people read it, in the shop's zone: '01-07-31 9:00 PM CST'.
	 *
	 * @param \DateTimeImmutable $t Moment.
	 * @return string
	 */
	public static function shown( \DateTimeImmutable $t ) {
		$l = $t->setTimezone( self::zone() );
		return \FisHotel\Misc\Dates::us( $l->format( 'Y-m-d' ) ) . ' ' . $l->format( 'g:i A' ) . ' ' . self::words_at( $l );
	}
}
