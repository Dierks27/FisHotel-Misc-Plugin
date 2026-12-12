<?php
/**
 * Closest guess: how a pasted line of guesses is read, and how the guesses
 * are put in order once the true value is known. Pure (no database, no
 * WordPress state): the same text always reads the same way.
 *
 * The rules (ARCHITECTURE §3.1):
 * - The LAST number on a line is the guess; the text before it, without
 *   trailing commas, colons and dashes, is the name. Nothing but a unit
 *   (and a full stop) may follow the number.
 * - No unit or mg: whole milligrams. g / gram / grams: up to 3 decimals,
 *   turned into milligrams by moving digits as text — never a float.
 *   Any other unit is refused.
 * - A comma only as a thousands comma (1,234); 1,25 is refused. A number
 *   with a decimal point and no unit (1.250) is refused as unclear.
 * - 0 to 1,000,000,000 mg.
 * - The first guess of each person counts (the name in lower case, spaces
 *   collapsed); a later one is read and listed as not counted.
 * - A name that looks like an e-mail address is not read: names are shown
 *   to everyone. A name is never cut: one over NAME_MAX characters is not
 *   read, and the "same person" check uses the whole name.
 * - A letter right before the guess (Pat 1e3) is not read: put a space,
 *   comma or colon between the name and the number.
 * - In order: the smallest distance to the true value first; a tie goes to
 *   the earlier line (so guesses are pasted in the order they were posted).
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Kinds\Closest;

defined( 'ABSPATH' ) || exit;

/**
 * Class Reader
 */
final class Reader {

	/**
	 * The most a guess (or the true value) may be, in mg, as text.
	 */
	const MAX_MG = '1000000000';

	/**
	 * How many characters of a line a sentence repeats.
	 */
	const QUOTE_MAX = 60;

	/**
	 * The longest name kept (a longer one is refused, never cut).
	 */
	const NAME_MAX = 60;

	/**
	 * One line: name, an optional minus that stands apart from the name,
	 * the number, the unit, and at most a full stop or ! after it.
	 */
	const LINE_RULE = '/^(?<name>.*?)(?<neg>(?<![^\s,:;(])[-\x{2212}])?(?<num>\d[\d,]*(?:\.\d*)?)\s*(?<unit>\p{L}*)[\s.!]*$/u';

	/**
	 * The words before a guess that are not part of the name (with the
	 * signs ~ and ≈: without_filler()), as a pattern.
	 */
	const FILLER_WORDS = 'about|around|approx\.?|approximately|roughly|circa';

	/**
	 * Read a pasted list. Blank lines are skipped; line numbers count them,
	 * so "Line 7" is the seventh line as pasted.
	 *
	 * @param string $text The pasted guesses.
	 * @param string $unit The contest's unit (only 'mg' for now).
	 * @return array{rows: array, problems: string[]} rows: [ line, raw, name, mg (int|null), counts (bool), note ].
	 */
	public static function read( $text, $unit = 'mg' ) {
		$rows     = array();
		$problems = array();
		$first    = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $i => $raw ) {
			if ( '' === trim( $raw ) ) {
				continue;
			}
			$n   = $i + 1;
			$one = self::read_line( $raw );
			$row = array(
				'line'   => $n,
				'raw'    => $raw,
				'name'   => $one['name'],
				'mg'     => $one['mg'],
				'counts' => false,
				'note'   => '',
				'left'   => $one['left'],
			);
			if ( '' !== $one['why'] ) {
				$row['mg']   = null;
				$row['note'] = sprintf( 'not read: %s', $one['why'] );
				/* translators: 1: line number, 2: the line as pasted, 3: why */
				$problems[] = sprintf( 'Line %1$d was not read: "%2$s" — %3$s. Write it as Name, 1234.', $n, self::quote( $raw ), $one['why'] );
				$rows[]     = $row;
				continue;
			}
			$key = self::key( $one['name'] );
			if ( isset( $first[ $key ] ) ) {
				$row['note'] = sprintf( '%s · not counted (second guess; line %d counts)', self::mg_text( $one['mg'] ), $first[ $key ] );
			} else {
				$first[ $key ] = $n;
				$row['counts'] = true;
				$row['note']   = self::mg_text( $one['mg'] );
			}
			$rows[] = $row;
		}
		return array(
			'rows'     => $rows,
			'problems' => $problems,
		);
	}

	/**
	 * One line: [ name, mg, why ] — why '' when it was read.
	 *
	 * @param string $raw The line.
	 * @return array{name: string, mg: int|null, why: string}
	 */
	private static function read_line( $raw ) {
		$s    = trim( (string) preg_replace( '/\s+/u', ' ', (string) $raw ) );
		$left = '';
		$fail = function ( $why, $name = '' ) use ( &$left ) {
			return array(
				'name' => $name,
				'mg'   => null,
				'why'  => $why,
				'left' => $left,
			);
		};
		if ( 1 !== preg_match( '/\d/', $s ) ) {
			return $fail( 'there is no number on it' );
		}
		if ( 1 !== preg_match( self::LINE_RULE, $s, $m ) ) {
			return $fail( 'something follows the number; write the number last' );
		}
		$before = (string) $m['name'];
		$bare   = self::without_filler( $before );
		$left   = $bare['left'];
		$name   = self::name_of( $bare['text'] );
		if ( 1 === preg_match( '/(^|[\s(])\d[\d.]*\s+$/u', $before ) || ( 1 === preg_match( '/(^|,)\s*\d{1,3},\s*$/u', $before ) && 1 === preg_match( '/^\d{3}$/', $m['num'] ) ) ) {
			return $fail( 'it has two numbers at the end, so the guess is unclear', $name );
		}
		if ( 1 === preg_match( '/(^|[\s\d])\.$/u', $before ) ) {
			return $fail( 'the number is unclear; write it like 1234 or 1.234 g', $name );
		}
		if ( '' !== (string) $m['neg'] ) {
			return $fail( 'a guess cannot be below 0', $name );
		}
		if ( 1 === preg_match( '/\p{L}$/u', $before ) ) {
			return $fail( 'a letter touches the guess; put a space between the name and the number', $name );
		}
		$got = self::parse( $m['num'], $m['unit'] );
		if ( '' !== $got['why'] ) {
			return $fail( $got['why'], $name );
		}
		if ( '' === $name ) {
			return $fail( 'there is no name before the number', '' );
		}
		if ( 1 === preg_match( '/[^\s@]+@[^\s@]+\.[^\s@]+/u', $name ) ) {
			return $fail( 'the name looks like an e-mail address, and names are shown to everyone; write the forum name instead', '' );
		}
		if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $name, 'UTF-8' ) : strlen( $name ) ) > self::NAME_MAX ) {
			return $fail( sprintf( 'the name is longer than %d characters; write a shorter name', self::NAME_MAX ), '' );
		}
		return array(
			'name' => $name,
			'mg'   => $got['mg'],
			'why'  => '',
			'left' => $left,
		);
	}

	/**
	 * The words before a guess that say it is a guess, not part of the name:
	 * "about", "around", "approx.", "approximately", "roughly", "circa" and
	 * the signs ~ and ≈, right before the number (any number of them). They
	 * are left out of the name; what was left out is returned so the screen
	 * can show it.
	 *
	 * @param string $before The text before the number.
	 * @return array{text: string, left: string}
	 */
	private static function without_filler( $before ) {
		$text = (string) $before;
		$left = array();
		while ( 1 === preg_match( '/(?:^|[\s,:;])(' . self::FILLER_WORDS . ')[\s,:;]*$/iu', $text, $m, PREG_OFFSET_CAPTURE ) || 1 === preg_match( '/([~\x{2248}])[\s,:;]*$/u', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			array_unshift( $left, $m[1][0] );
			$text = substr( $text, 0, $m[1][1] );
		}
		return array(
			'text' => $text,
			'left' => implode( ' ', $left ),
		);
	}

	/**
	 * The name: the text before the number without trailing commas, colons,
	 * semicolons and dashes, cleaned like every name on the site but never
	 * cut (read_line() refuses one over NAME_MAX).
	 *
	 * @param string $before Text before the number.
	 * @return string
	 */
	private static function name_of( $before ) {
		$t = (string) preg_replace( '/[\s,:;\-\x{2013}\x{2014}]+$/u', '', (string) $before );
		$t = sanitize_text_field( $t );
		return trim( (string) preg_replace( '/\s+/u', ' ', $t ) );
	}

	/**
	 * A number and its unit → [ mg, why ]. Digits are moved as text; the
	 * one conversion to int happens after the range is checked.
	 *
	 * @param string $num  The number as written (digits, thousands commas, one point).
	 * @param string $unit The unit as written ('' for none).
	 * @return array{mg: int|null, why: string}
	 */
	private static function parse( $num, $unit ) {
		$no   = function ( $why ) {
			return array(
				'mg'  => null,
				'why' => $why,
			);
		};
		$num  = trim( (string) $num );
		$unit = strtolower( trim( (string) $unit ) );
		if ( 1 !== preg_match( '/^(\d[\d,]*)(?:\.(\d*))?$/', $num, $m ) ) {
			return $no( 'there is no number on it' );
		}
		$whole = $m[1];
		$frac  = isset( $m[2] ) ? $m[2] : '';
		if ( false !== strpos( $whole, ',' ) ) {
			if ( 1 !== preg_match( '/^\d{1,3}(,\d{3})+$/', $whole ) ) {
				return $no( 'a comma is only for thousands (like 1,234)' );
			}
			$whole = str_replace( ',', '', $whole );
		}
		if ( in_array( $unit, array( '', 'mg', 'milligram', 'milligrams' ), true ) ) {
			if ( '' !== $frac ) {
				return $no( '' === $unit ? 'a number with a point and no unit is unclear; milligrams are whole numbers, and grams need g after them (1.234 g)' : 'milligrams are whole numbers' );
			}
			$digits = $whole;
		} elseif ( in_array( $unit, array( 'g', 'gram', 'grams' ), true ) ) {
			$frac = rtrim( $frac, '0' );
			if ( strlen( $frac ) > 3 ) {
				return $no( 'grams can have at most 3 decimals (like 1.234 g)' );
			}
			$digits = $whole . str_pad( $frac, 3, '0' );
		} else {
			return $no( 'only mg or g can follow the number' );
		}
		$digits = ltrim( $digits, '0' );
		if ( '' === $digits ) {
			$digits = '0';
		}
		if ( strlen( $digits ) > strlen( self::MAX_MG ) || ( strlen( $digits ) === strlen( self::MAX_MG ) && strcmp( $digits, self::MAX_MG ) > 0 ) ) {
			return $no( 'a guess cannot be over 1,000,000,000 mg' );
		}
		return array(
			'mg'  => (int) $digits,
			'why' => '',
		);
	}

	/**
	 * A number and its unit in mg, or null when it is not one the rules read.
	 *
	 * @param string $number_text The number as written ("1,234", "1.234").
	 * @param string $unit_text   '' / mg / g / gram / grams.
	 * @return int|null
	 */
	public static function to_mg( $number_text, $unit_text ) {
		return self::parse( $number_text, $unit_text )['mg'];
	}

	/**
	 * The true value as typed by the owner: "1234", "1,234 mg", "1.234 g".
	 *
	 * @param string $text Typed text.
	 * @return array{mg: int|null, why: string}
	 */
	public static function read_value( $text ) {
		$s = trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
		if ( '' === $s ) {
			return array(
				'mg'  => null,
				'why' => 'Type the true weight, like 1234 or 1.234 g.',
			);
		}
		if ( 1 !== preg_match( '/^(?<num>\d[\d,]*(?:\.\d*)?)\s*(?<unit>\p{L}*)\.?$/u', $s, $m ) ) {
			return array(
				'mg'  => null,
				'why' => 'The true weight was not read: write one number, like 1234, 1,234 mg or 1.234 g.',
			);
		}
		$got = self::parse( $m['num'], $m['unit'] );
		if ( '' !== $got['why'] ) {
			return array(
				'mg'  => null,
				'why' => sprintf( 'The true weight was not read: %s.', $got['why'] ),
			);
		}
		return $got;
	}

	/**
	 * The counted guesses, closest first: [ name, note, line, mg, off ].
	 * A tie goes to the earlier line.
	 *
	 * @param array $rows     Rows from read().
	 * @param int   $truth_mg The true value in mg.
	 * @return array[]
	 */
	public static function rank( array $rows, $truth_mg ) {
		$truth = (int) $truth_mg;
		$out   = array();
		foreach ( $rows as $r ) {
			if ( empty( $r['counts'] ) || ! is_int( $r['mg'] ?? null ) ) {
				continue;
			}
			$off   = abs( $r['mg'] - $truth );
			$out[] = array(
				'name' => (string) $r['name'],
				'note' => self::note( $r['mg'], $off ),
				'line' => (int) $r['line'],
				'mg'   => $r['mg'],
				'off'  => $off,
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				if ( $a['off'] !== $b['off'] ) {
					return $a['off'] < $b['off'] ? -1 : 1;
				}
				return $a['line'] - $b['line'];
			}
		);
		return $out;
	}

	/**
	 * "1,234 mg · 7 mg off" / "1,234 mg · exactly right".
	 *
	 * @param int $mg  The guess.
	 * @param int $off How far from the true value.
	 * @return string
	 */
	public static function note( $mg, $off ) {
		return self::mg_text( $mg ) . ' · ' . ( 0 === (int) $off ? 'exactly right' : self::mg_text( $off ) . ' off' );
	}

	/**
	 * "1,234 mg".
	 *
	 * @param int $mg Milligrams.
	 * @return string
	 */
	public static function mg_text( $mg ) {
		return number_format( (int) $mg ) . ' mg';
	}

	/**
	 * The key a person is known by: lower case, spaces collapsed.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function key( $name ) {
		$n = trim( (string) preg_replace( '/\s+/u', ' ', (string) $name ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $n, 'UTF-8' ) : strtolower( $n );
	}

	/**
	 * A line shortened for a sentence.
	 *
	 * @param string $raw The line.
	 * @return string
	 */
	private static function quote( $raw ) {
		$t = trim( (string) preg_replace( '/\s+/u', ' ', (string) $raw ) );
		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $t, 'UTF-8' ) > self::QUOTE_MAX : strlen( $t ) > self::QUOTE_MAX ) {
			$t = ( function_exists( 'mb_substr' ) ? mb_substr( $t, 0, self::QUOTE_MAX - 1, 'UTF-8' ) : substr( $t, 0, self::QUOTE_MAX - 1 ) ) . '…';
		}
		return $t;
	}
}
