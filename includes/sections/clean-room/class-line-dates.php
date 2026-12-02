<?php
/**
 * Line dates — PURE: the quarantine days of ONE line of a customer's
 * invoice, from the tank group(s) that line itself is in, as a small
 * answer that holds nothing private. The theme prints it beside the line
 * on the invoice page, the cart, the checkout, the order pages, the
 * e-mails and the PDF (Line_Dates_Shop is the edge that reads the
 * records; fishotel_cleanroom_order_dates() / _invoice_dates() hand it
 * out).
 *
 * WHY a second answer next to Public_Facts: the fish page's answer
 * counts only fish nobody holds — once the customer's own fish are
 * reserved it speaks of OTHER fish of that kind (or of nothing). An
 * invoice line must speak of its own group, held or not.
 *
 *   groups()   which group(s) a line is: its reservation (_fh_stay, all
 *              its fish placed), else the group the invoice was built
 *              from in the Invoices section, else none. Never "the
 *              earliest free group" and never a match by name: that would
 *              be a guess at somebody else's fish.
 *   group()    one group → released / in_quarantine (with the expected
 *              release day when the records can say it) / checked_in, or
 *              nothing. "Released" is the fish page's strict rule
 *              (Public_Facts::judge(), kind R).
 *   combine()  a line over two or more groups is ONE line: every check-in
 *              day, and the latest day (the line ships together).
 *   answer()   the only place a line answer is made: name, state,
 *              checked_in, expected_release, released_on — nothing else.
 *   pair()     an invoice product's `_fh_invoice_lines` JSON rows with the
 *              Invoices section's lines they were written from.
 *
 * Dates are Y-m-d (the stored form); the theme shows them MM-DD-YY.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Line_Dates
 */
class Line_Dates {

	/**
	 * The three state words of a line.
	 */
	const RELEASED      = 'released';
	const IN_QUARANTINE = 'in_quarantine';
	const CHECKED_IN    = 'checked_in';
	const STATES        = array( self::RELEASED, self::IN_QUARANTINE, self::CHECKED_IN );

	/**
	 * The keys of a line answer, in order — the allow-list.
	 */
	const ANSWER_KEYS = array( 'name', 'state', 'checked_in', 'expected_release', 'released_on' );

	/* ============================================================== */
	/*  A line → its groups                                            */
	/* ============================================================== */

	/**
	 * The group(s) a line is in, with how many of its fish each holds.
	 *
	 *   1. its reservation, cut to the fish the line still has (a refund
	 *      takes fish off the end) — when it places every one of them
	 *      (it wins over a different Invoices link: the owner's
	 *      correction or a hold is the truth);
	 *   2. else the Invoices link (the group the invoice was built from);
	 *   3. else nothing — also for a line with some fish placed and no
	 *      link, and for a line refunded to nothing.
	 *
	 * @param array $line qty (fish now, after refunds), held (stay id => fish), link (stay_id).
	 * @return array<int, int> Stay id => fish.
	 */
	public static function groups( array $line ) {
		$qty = (int) ( $line['qty'] ?? 0 );
		if ( $qty <= 0 ) {
			return array();
		}
		$held = Reserve::trim( Reserve::held( $line['held'] ?? array() ), $qty );
		if ( $held && Reserve::total( $held ) === $qty ) {
			return $held;
		}
		$link = isset( $line['link'] ) && is_array( $line['link'] ) ? (int) ( $line['link']['stay_id'] ?? 0 ) : 0;
		if ( $link > 0 ) {
			return array( $link => $qty );
		}
		return array();
	}

	/* ============================================================== */
	/*  One group                                                      */
	/* ============================================================== */

	/**
	 * One group's days for a line.
	 *
	 * @param array $stay Hydrated stay (Store::hydrate_stay()): status (effective), checkin_date,
	 *                    cleared_date, sale_ready_date (effective), sale_ready_suggested, qty_live.
	 * @param array $ctx  today, days (Public_Facts::days()), clean (the group is in clean water now),
	 *                    stayed (it stayed in clean water since it was cleared), relaid, cs (its product's
	 *                    Coming Soon moment is ahead), moment_day, window_end, left (this line has left
	 *                    the building), sold_day (the site day this line's fish came out of the group;
	 *                    '' = not known).
	 * @return array{state: string, checkin: string, expected: string|null, released: string|null}|null
	 */
	public static function group( array $stay, array $ctx ) {
		$today   = (string) ( $ctx['today'] ?? '' );
		$days    = max( 1, (int) ( $ctx['days'] ?? Public_Facts::DAYS ) );
		$checkin = Public_Facts::is_day( $stay['checkin_date'] ?? null ) ? (string) $stay['checkin_date'] : '';
		if ( '' === $checkin || ! Public_Facts::is_day( $today ) ) {
			return null;
		}
		$rd   = Public_Facts::is_day( $stay['sale_ready_date'] ?? null ) ? (string) $stay['sale_ready_date'] : '';
		$full = Public_Facts::add_days( $checkin, $days );

		// The line has left: what was true when it left, never what the group does after.
		if ( ! empty( $ctx['left'] ) ) {
			$sold = Public_Facts::is_day( $ctx['sold_day'] ?? null ) ? (string) $ctx['sold_day'] : $today;
			if ( '' !== $rd && strcmp( $rd, $full ) >= 0 && strcmp( $rd, $sold ) <= 0 ) {
				return self::one( self::RELEASED, $checkin, null, $rd );
			}
			return self::one( self::CHECKED_IN, $checkin );
		}

		// Not left, but the group is closed or empty: the fish died, or the records are wrong.
		if ( 'closed' === (string) ( $stay['status'] ?? '' ) || (int) ( $stay['qty_live'] ?? 0 ) <= 0 ) {
			return null;
		}

		$judged = Public_Facts::judge(
			array(
				'status'          => (string) ( $stay['status'] ?? '' ),
				'checkin_date'    => $checkin,
				'cleared_date'    => Public_Facts::is_day( $stay['cleared_date'] ?? null ) ? (string) $stay['cleared_date'] : '',
				'sale_ready_date' => '' !== $rd ? $rd : null,
				'clean'           => ! empty( $ctx['clean'] ),
				'stayed'          => ! empty( $ctx['stayed'] ),
				'relaid'          => ! empty( $ctx['relaid'] ),
				'named'           => false,
			),
			array(
				'today'      => $today,
				'days'       => $days,
				'cs'         => ! empty( $ctx['cs'] ),
				'moment_day' => (string) ( $ctx['moment_day'] ?? '' ),
				'window_end' => Public_Facts::is_day( $ctx['window_end'] ?? null ) ? (string) $ctx['window_end'] : Public_Facts::add_days( $today, Public_Facts::WINDOW_DAYS ),
			)
		);

		switch ( $judged['kind'] ) {
			case Public_Facts::KIND_R:
				return self::one( self::RELEASED, $checkin, null, $rd );
			case Public_Facts::KIND_O:
				$m = (string) ( $ctx['moment_day'] ?? '' );
				return self::one( self::IN_QUARANTINE, $checkin, Public_Facts::is_day( $m ) ? $m : null );
			case Public_Facts::KIND_Q:
			case Public_Facts::KIND_P:
				$e = '' !== $rd ? $rd : ( Public_Facts::is_day( $stay['sale_ready_suggested'] ?? null ) ? (string) $stay['sale_ready_suggested'] : '' );
				$e = '' !== $e && strcmp( $e, $full ) >= 0 && strcmp( $e, $today ) >= 0 ? $e : null;
				return self::one( self::IN_QUARANTINE, $checkin, $e );
		}
		return self::one( self::CHECKED_IN, $checkin );
	}

	/**
	 * One group's answer, key by key.
	 *
	 * @param string      $state    One of STATES.
	 * @param string      $checkin  Y-m-d.
	 * @param string|null $expected Y-m-d (in_quarantine only).
	 * @param string|null $released Y-m-d (released only).
	 * @return array{state: string, checkin: string, expected: string|null, released: string|null}
	 */
	private static function one( $state, $checkin, $expected = null, $released = null ) {
		return array(
			'state'    => $state,
			'checkin'  => $checkin,
			'expected' => self::IN_QUARANTINE === $state && Public_Facts::is_day( $expected ) ? (string) $expected : null,
			'released' => self::RELEASED === $state && Public_Facts::is_day( $released ) ? (string) $released : null,
		);
	}

	/* ============================================================== */
	/*  A line over its groups                                         */
	/* ============================================================== */

	/**
	 * The groups of one line as ONE answer (never one row per group: the
	 * line ships together, so its latest fish governs):
	 *
	 *   - any group with nothing → nothing;
	 *   - checked_in: every distinct check-in day, oldest first;
	 *   - every group released → released on the latest of their days;
	 *   - else, every group not released in quarantine → in quarantine,
	 *     expected the latest of all their days when each one has one
	 *     (else none);
	 *   - else → checked in.
	 *
	 * @param array $groups group() of each (null for a group with nothing).
	 * @return array{state: string, checked_in: string[], expected_release: string|null, released_on: string|null}|null
	 */
	public static function combine( array $groups ) {
		if ( ! $groups ) {
			return null;
		}
		$checkins = array();
		$days     = array();
		$waiting  = array();
		$released = true;
		foreach ( $groups as $g ) {
			if ( ! is_array( $g ) || ! in_array( $g['state'] ?? '', self::STATES, true ) || ! Public_Facts::is_day( $g['checkin'] ?? null ) ) {
				return null;
			}
			$checkins[] = (string) $g['checkin'];
			if ( self::RELEASED === $g['state'] ) {
				if ( ! Public_Facts::is_day( $g['released'] ?? null ) ) {
					return null;
				}
				$days[] = (string) $g['released'];
				continue;
			}
			$released  = false;
			$waiting[] = $g;
		}
		$checkins = array_values( array_unique( $checkins ) );
		sort( $checkins );

		if ( $released ) {
			return array(
				'state'            => self::RELEASED,
				'checked_in'       => $checkins,
				'expected_release' => null,
				'released_on'      => max( $days ),
			);
		}

		$all_qt = true;
		$dated  = true;
		foreach ( $waiting as $g ) {
			if ( self::IN_QUARANTINE !== $g['state'] ) {
				$all_qt = false;
				break;
			}
			if ( Public_Facts::is_day( $g['expected'] ?? null ) ) {
				$days[] = (string) $g['expected'];
			} else {
				$dated = false;
			}
		}
		if ( $all_qt ) {
			return array(
				'state'            => self::IN_QUARANTINE,
				'checked_in'       => $checkins,
				'expected_release' => $dated && $days ? max( $days ) : null,
				'released_on'      => null,
			);
		}
		return array(
			'state'            => self::CHECKED_IN,
			'checked_in'       => $checkins,
			'expected_release' => null,
			'released_on'      => null,
		);
	}

	/**
	 * A line answer — the only place one is made. Null unless it is
	 * whole: a name, one of the three states, at least one check-in day,
	 * the expected day only while in quarantine, the release day only
	 * once released.
	 *
	 * @param string     $name     The line's own name as it stands on the invoice / order.
	 * @param array|null $combined combine().
	 * @return array{name: string, state: string, checked_in: string[], expected_release: string|null, released_on: string|null}|null
	 */
	public static function answer( $name, $combined ) {
		$name = self::name( $name );
		if ( '' === $name || ! is_array( $combined ) || ! in_array( $combined['state'] ?? '', self::STATES, true ) ) {
			return null;
		}
		$days = array();
		foreach ( (array) ( $combined['checked_in'] ?? array() ) as $day ) {
			if ( Public_Facts::is_day( $day ) ) {
				$days[] = (string) $day;
			}
		}
		$days = array_values( array_unique( $days ) );
		sort( $days );
		if ( ! $days ) {
			return null;
		}
		$state    = (string) $combined['state'];
		$released = self::RELEASED === $state && Public_Facts::is_day( $combined['released_on'] ?? null ) ? (string) $combined['released_on'] : null;
		if ( self::RELEASED === $state && null === $released ) {
			return null;
		}
		return array(
			'name'             => $name,
			'state'            => $state,
			'checked_in'       => $days,
			'expected_release' => self::IN_QUARANTINE === $state && Public_Facts::is_day( $combined['expected_release'] ?? null ) ? (string) $combined['expected_release'] : null,
			'released_on'      => $released,
		);
	}

	/**
	 * A line's name as the theme reads it: tags dropped, entities
	 * decoded, spaces folded.
	 *
	 * @param mixed $name Name.
	 * @return string
	 */
	public static function name( $name ) {
		if ( ! is_scalar( $name ) || is_bool( $name ) ) {
			return '';
		}
		$text = html_entity_decode( strip_tags( (string) $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * The ref of an order line → its key in the order's answer: "<item>"
	 * for a fish line of its own, "<item>:<n>" for a fish of an invoice
	 * kept as one line ('' for anything else).
	 *
	 * @param string $ref The line's ref (Lost Fish Orders::lines()).
	 * @return string
	 */
	public static function key( $ref ) {
		if ( ! preg_match( '/^i:(\d+)(?::(\d+))?$/', (string) $ref, $m ) || (int) $m[1] <= 0 ) {
			return '';
		}
		return (string) (int) $m[1] . ( isset( $m[2] ) && '' !== $m[2] ? ':' . (int) $m[2] : '' );
	}

	/* ============================================================== */
	/*  An invoice product: JSON rows ↔ the Invoices lines             */
	/* ============================================================== */

	/**
	 * The `_fh_invoice_lines` JSON rows of an invoice built in the
	 * Invoices section, each paired with the line it was written from:
	 * that section writes one row per line, in order, skipping a line
	 * that is no array or has no name (Lines::theme_rows()) — a discount
	 * is a row too. A pair is kept only for a fish row of a fish line
	 * whose name is the row's (entities decoded); when the two lists do
	 * not have the same length, none is (the JSON was not written from
	 * these lines).
	 *
	 * @param mixed   $json  The meta (JSON string or decoded).
	 * @param array[] $lines fishotel_invoices_lines_for_product() (contract lines: kind, name, qty, stay_id, id).
	 * @return array<int, array{name: string, line: array}> Raw JSON index => the row's name as stored (what
	 *         the theme reads) and the line.
	 */
	public static function pair( $json, array $lines ) {
		if ( is_string( $json ) && '' !== trim( $json ) ) {
			$json = json_decode( $json, true );
		}
		if ( ! is_array( $json ) || ! $json ) {
			return array();
		}
		$rows = array_values( $json );
		$kept = array();
		foreach ( $lines as $line ) {
			if ( is_array( $line ) && '' !== trim( (string) ( $line['name'] ?? '' ) ) ) {
				$kept[] = $line;
			}
		}
		if ( count( $kept ) !== count( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $index => $row ) {
			$line = $kept[ $index ];
			if ( ! is_array( $row ) || 'fish' !== (string) ( $row['kind'] ?? 'fish' ) || 'fish' !== (string) ( $line['kind'] ?? '' ) || (int) ( $line['id'] ?? 0 ) <= 0 ) {
				continue;
			}
			$raw = isset( $row['name'] ) && is_scalar( $row['name'] ) ? (string) $row['name'] : '';
			if ( '' === $raw || htmlspecialchars_decode( $raw, ENT_NOQUOTES ) !== trim( (string) $line['name'] ) ) {
				continue;
			}
			$out[ $index ] = array(
				'name' => $raw,
				'line' => $line,
			);
		}
		return $out;
	}
}
