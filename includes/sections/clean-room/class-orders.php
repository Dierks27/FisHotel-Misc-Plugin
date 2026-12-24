<?php
/**
 * Clean Room orders — the fish order (what the workbook's "Recieved
 * (N)" sheet held) on top of the Store: the sanitised header and lines
 * from a form, the live figures of a line that was checked in, the
 * costing of an order, and the check-in itself.
 *
 * Nothing here touches $wpdb: every method takes the store it needs (the
 * real Store or the tests' in-memory one), exactly as Front_Desk::perform()
 * does, so the check-in path runs headless.
 *
 * Check-in (check_in()): for every line that received fish and has no
 * stay yet, one stay through the SAME Store::create_stay() +
 * record_event() path the Front Desk uses — an `arrival` of the received
 * count on the order's received date, into the line's tank, else the
 * first empty active Spa tank of the order's building, else any empty
 * Spa tank, else the first Spa tank of the building, else the first Spa
 * tank — with source 'order', the order line, its size, the supplier, the
 * order ref and the landed cost per fish filled; then a `loss` of the DOA count
 * with the note "doa". A line with a stay is skipped, so a second click
 * creates nothing; the order's status becomes "received".
 *
 * A line may carry a size (the slug of a standard size + a snapshot of
 * its label — Sizes), the box it came out of (box_no) and the percent of
 * ONE box the whole line took (box_pct; Costing uses it in box mode in
 * place of received ÷ per box). The check-in carries the size from the
 * line to its stay; a split carries it on to the sister stay.
 *
 * A line may also be an unknown fish (needs_id): its name is then "??"
 * and what it looks like (Identify::unknown_name()), it names no
 * species-list fish, and its stay is checked in as unknown as the line —
 * with its tank, count, size, percent of a box and landed cost like any
 * other.
 *
 * Once a line is linked, its figures are live: survived = arrived − every
 * loss (any reason), sold = the shipped events, DOA = the losses noted
 * "doa" (undos honoured) — over the line's own stay AND its sister stays
 * (with_sisters(): a group split over tanks is still one line). Imported
 * history (lines without stays) keeps the typed survived / DOA numbers.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Orders
 */
class Orders {

	const STATUSES = array( 'draft', 'ordered', 'received', 'closed' );

	const MAX_LINES = 400;
	const MAX_QTY   = 9999;
	const MAX_MONEY = 999999.99;

	/**
	 * The longest forum thread link an order keeps (its column).
	 *
	 * @var int
	 */
	const MAX_FORUM_URL = 255;

	/**
	 * The note on the loss event a check-in writes for the DOA count (the
	 * Front Desk's own DOA reason).
	 *
	 * @var string
	 */
	const DOA_NOTE = 'doa';

	/* ============================================================== */
	/*  From a form                                                    */
	/* ============================================================== */

	/**
	 * Clean an order header from a form (or the importer).
	 *
	 * @param array $raw ref, supplier, origin, order_date, received_date, status, boxes, cost_mode,
	 *                   tariffs, domestic_flight, import_fees, credit, markup, worth_threshold,
	 *                   schedule, building_id, notes, id.
	 * @return array
	 */
	public static function normalize_order( array $raw ) {
		$text = static function ( $key, $max ) use ( $raw ) {
			$value = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? trim( preg_replace( '/\s+/', ' ', (string) $raw[ $key ] ) ) : '';
			return (string) substr( $value, 0, $max );
		};
		$date = static function ( $key ) use ( $raw ) {
			$value = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? \FisHotel\Misc\Dates::field( $raw[ $key ] ) : ''; // A year typed as "26" (0026) is 2026.
			return Replay::is_date( $value ) && \FisHotel\Misc\Dates::in_years( $value ) ? $value : null; // Never a year the shop cannot mean.
		};
		$money = static function ( $key, $default ) use ( $raw ) {
			$value = Costing::money_in( $raw[ $key ] ?? null, $default );
			return max( 0.0, min( self::MAX_MONEY, $value ) );
		};

		$status = isset( $raw['status'] ) && is_scalar( $raw['status'] ) ? strtolower( trim( (string) $raw['status'] ) ) : 'draft';
		$mode   = isset( $raw['cost_mode'] ) && is_scalar( $raw['cost_mode'] ) ? strtolower( trim( (string) $raw['cost_mode'] ) ) : 'box';
		$boxes  = isset( $raw['boxes'] ) && is_scalar( $raw['boxes'] ) && '' !== trim( (string) $raw['boxes'] ) && is_numeric( $raw['boxes'] ) ? (int) $raw['boxes'] : null;
		$markup = $money( 'markup', Costing::DEFAULT_MARKUP );

		$header = array(
			'id'              => isset( $raw['id'] ) && is_scalar( $raw['id'] ) ? max( 0, (int) $raw['id'] ) : 0,
			'ref'             => $text( 'ref', 40 ),
			'supplier'        => $text( 'supplier', 80 ),
			'origin'          => $text( 'origin', 80 ),
			'order_date'      => $date( 'order_date' ),
			'received_date'   => $date( 'received_date' ),
			'status'          => in_array( $status, self::STATUSES, true ) ? $status : 'draft',
			'boxes'           => null === $boxes ? null : max( 0, min( 999, $boxes ) ),
			'cost_mode'       => in_array( $mode, Costing::MODES, true ) ? $mode : 'box',
			'tariffs'         => $money( 'tariffs', 0 ),
			'domestic_flight' => $money( 'domestic_flight', 0 ),
			'import_fees'     => $money( 'import_fees', 0 ),
			'credit'          => $money( 'credit', 0 ),
			'markup'          => $markup > 0 ? $markup : Costing::DEFAULT_MARKUP,
			'worth_threshold' => $money( 'worth_threshold', Costing::DEFAULT_THRESHOLD ),
			'schedule'        => $text( 'schedule', 40 ),
			'building_id'     => isset( $raw['building_id'] ) && is_scalar( $raw['building_id'] ) && (int) $raw['building_id'] > 0 ? (int) $raw['building_id'] : null,
			'notes'           => isset( $raw['notes'] ) && is_scalar( $raw['notes'] ) ? (string) substr( trim( (string) $raw['notes'] ), 0, 4000 ) : '',
		);
		// The forum thread link only when the form has the box (an older page, the workbook import
		// and the import of lines from another form leave the stored link alone). A text that is no
		// web address is kept in forum_url_bad for the save to refuse — never stored, never dropped silently.
		if ( array_key_exists( 'forum_url', $raw ) ) {
			$url                 = self::forum_url_in( $raw['forum_url'] );
			$header['forum_url'] = is_string( $url ) ? $url : '';
			if ( false === $url ) {
				$typed                   = trim( (string) ( is_scalar( $raw['forum_url'] ) ? $raw['forum_url'] : '' ) );
				$header['forum_url_bad'] = substr( $typed, 0, 80 );
				if ( strlen( $typed ) > self::MAX_FORUM_URL ) {
					$header['forum_url_long'] = strlen( $typed ); // Said as such: the box no longer cuts a long one quietly.
				}
			}
		}
		return $header;
	}

	/**
	 * A forum thread link as typed (pure): '' for an empty box; the ONE
	 * whole web address — http:// or https://, a host with a dot in it
	 * (or localhost), no space, at most MAX_FORUM_URL characters — trimmed;
	 * else false (refused: words, two addresses, "forum.example/…" without
	 * its https://, a javascript: or mailto: link).
	 *
	 * @param mixed $text What the box holds.
	 * @return string|false
	 */
	public static function forum_url_in( $text ) {
		if ( null === $text || is_bool( $text ) || ! is_scalar( $text ) ) {
			return '';
		}
		$url = trim( (string) $text );
		if ( '' === $url ) {
			return '';
		}
		if ( strlen( $url ) > self::MAX_FORUM_URL || 1 !== preg_match( '#^https?://([a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+|localhost)(?::\d{1,5})?(?:[/?\#][^\s<>"]*)?$#i', $url ) ) {
			return false;
		}
		return $url;
	}

	/**
	 * The ONE web address in an order's notes (pure), with the notes
	 * without it — what "Move this address to the forum thread link"
	 * offers. '' when the notes hold no address or more than one. A full
	 * stop, comma or closing bracket right after the address belongs to
	 * the sentence, not to the address. The other words stay as typed; the
	 * line the address stood on alone goes, and so do the spaces and the
	 * empty brackets it leaves.
	 * The page's notesAddress() does the same (fixtures/forum-addresses.json).
	 *
	 * @param string $notes The notes.
	 * @return array{address: string, rest: string}
	 */
	public static function notes_address( $notes ) {
		$notes = (string) $notes;
		$none  = array(
			'address' => '',
			'rest'    => $notes,
		);
		if ( ! preg_match_all( '#https?://[^\s<>"]+#i', $notes, $found, PREG_OFFSET_CAPTURE ) || 1 !== count( $found[0] ) ) {
			return $none;
		}
		$address = (string) $found[0][0][0];
		$at      = (int) $found[0][0][1];
		$trimmed = rtrim( $address, '.,;:!?)]}\'' );
		if ( false === self::forum_url_in( $trimmed ) || '' === $trimmed ) {
			return $none;
		}
		$before = substr( $notes, 0, $at );
		$after  = (string) substr( $notes, $at + strlen( $trimmed ) );
		$start  = false === strrpos( $before, "\n" ) ? 0 : strrpos( $before, "\n" ) + 1;
		$end    = strpos( $after, "\n" );
		$line   = substr( $before, $start ) . ( false === $end ? $after : substr( $after, 0, $end ) );
		if ( '' === trim( $line ) ) {
			// The address was a line of its own: the line goes, with its line break.
			$rest = false === $end ? substr( $before, 0, max( 0, $start - 1 ) ) : substr( $before, 0, $start ) . substr( $after, $end + 1 );
		} else {
			$rest = $before . $after;
		}
		$rest = (string) preg_replace( '/\(\s*\)|\[\s*\]/', '', $rest ); // "(the address)": the brackets go with it.
		$rest = (string) preg_replace( '/[ \t]+([.,;:!?])/', '$1', $rest );
		$rest = (string) preg_replace( '/[ \t]{2,}/', ' ', $rest );
		$rest = (string) preg_replace( '/[ \t]+$/m', '', $rest );
		$rest = (string) preg_replace( '/^[ \t]+/m', '', $rest );
		return array(
			'address' => $trimmed,
			'rest'    => trim( $rest ),
		);
	}

	/**
	 * Clean one order line from a form. A line without a species name is
	 * for the caller to drop (normalize_lines() does).
	 *
	 * @param array $raw id, species_id, species, sci_name, needs_id, size_slug, size_label,
	 *                   qty_ordered, qty_received, per_box, box_no, box_pct, bags, unit_price,
	 *                   worth, qty_doa, qty_survived, tank_id, sort, notes.
	 * @return array A box number or a percent that is blank or out of range is null here
	 *               (line_errors() names the ones that were typed wrong); the size is the
	 *               posted slug and label as text — Sizes::apply_to_lines() checks it
	 *               against the standard list before an order from a form is saved. A
	 *               line ticked "needs identifying" is named "??" + what was typed and
	 *               names no species-list fish.
	 */
	public static function normalize_line( array $raw ) {
		$text = static function ( $key, $max ) use ( $raw ) {
			$value = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? trim( preg_replace( '/\s+/', ' ', (string) $raw[ $key ] ) ) : '';
			return (string) substr( $value, 0, $max );
		};
		$int = static function ( $key, $nullable ) use ( $raw ) {
			if ( ! isset( $raw[ $key ] ) || ! is_scalar( $raw[ $key ] ) || '' === trim( (string) $raw[ $key ] ) || ! is_numeric( $raw[ $key ] ) ) {
				return $nullable ? null : 0;
			}
			return max( 0, min( self::MAX_QTY, (int) $raw[ $key ] ) );
		};
		$money = static function ( $key, $decimals ) use ( $raw ) {
			if ( ! isset( $raw[ $key ] ) || ! is_scalar( $raw[ $key ] ) ) {
				return null;
			}
			$value = str_replace( array( '$', ',', ' ' ), '', (string) $raw[ $key ] );
			if ( '' === $value || ! is_numeric( $value ) ) {
				return null;
			}
			return max( 0.0, min( self::MAX_MONEY, round( (float) $value, $decimals ) ) );
		};

		$per_box = $int( 'per_box', true );
		$bags    = $int( 'bags', true );
		$size    = $text( 'size_slug', Sizes::MAX_LABEL );
		$unknown = isset( $raw['needs_id'] ) && is_scalar( $raw['needs_id'] ) && ! in_array( strtolower( trim( (string) $raw['needs_id'] ) ), array( '', '0', 'false', 'no' ), true );

		return array(
			'id'           => isset( $raw['id'] ) && is_scalar( $raw['id'] ) ? max( 0, (int) $raw['id'] ) : 0,
			'species_id'   => ! $unknown && isset( $raw['species_id'] ) && is_scalar( $raw['species_id'] ) && (int) $raw['species_id'] > 0 ? (int) $raw['species_id'] : null,
			'species'      => $unknown ? Identify::unknown_name( $text( 'species', 120 ) ) : $text( 'species', 120 ),
			'sci_name'     => $text( 'sci_name', 120 ),
			'needs_id'     => $unknown,
			'size_slug'    => '' !== $size ? $size : null,
			'size_label'   => '' !== $size && '' !== $text( 'size_label', Sizes::MAX_LABEL ) ? $text( 'size_label', Sizes::MAX_LABEL ) : null,
			'qty_ordered'  => $int( 'qty_ordered', false ),
			'qty_received' => $int( 'qty_received', true ),
			'per_box'      => null === $per_box || $per_box < 1 ? null : min( Species::MAX_PER_BOX, $per_box ),
			'box_no'       => Costing::box_no_in( $raw['box_no'] ?? null ),
			'box_pct'      => Costing::box_pct_in( $raw['box_pct'] ?? null ),
			'bags'         => null === $bags || $bags < 1 ? null : $bags,
			'unit_price'   => $money( 'unit_price', 4 ),
			'worth'        => $money( 'worth', 2 ),
			'qty_doa'      => $int( 'qty_doa', false ),
			'qty_survived' => $int( 'qty_survived', true ),
			'tank_id'      => isset( $raw['tank_id'] ) && is_scalar( $raw['tank_id'] ) && (int) $raw['tank_id'] > 0 ? (int) $raw['tank_id'] : null,
			'sort'         => isset( $raw['sort'] ) && is_scalar( $raw['sort'] ) && is_numeric( $raw['sort'] ) ? (int) $raw['sort'] : 0,
			'notes'        => $text( 'notes', 500 ),
		);
	}

	/**
	 * Clean a form's line rows: empty species dropped, sort = position,
	 * at most MAX_LINES.
	 *
	 * @param mixed $raw lines[n][…].
	 * @return array[]
	 */
	public static function normalize_lines( $raw ) {
		$out = array();
		foreach ( (array) $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$line = self::normalize_line( $row );
			if ( '' === $line['species'] ) {
				continue;
			}
			$line['sort'] = count( $out );
			$out[]        = $line;
			if ( count( $out ) >= self::MAX_LINES ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * What is wrong with the box numbers and percents typed on a form's
	 * lines (pure) — checked before an order is saved, so a mistyped
	 * percent is refused instead of silently falling back to the per-box
	 * count. A blank field, and a percent of exactly 0, mean "none"; a
	 * percent must otherwise be above 0 and at most Costing::BOX_PCT_MAX
	 * (a line may span boxes), a box number a whole number from 1 to
	 * Costing::BOX_NO_MAX. Lines are numbered as normalize_lines() keeps
	 * them (a row without a species is skipped).
	 *
	 * @param mixed $raw lines[n][…].
	 * @return string[] One message per mistake; empty when all is well.
	 */
	public static function line_errors( $raw ) {
		$errors = array();
		$n      = 0;
		foreach ( (array) $raw as $row ) {
			if ( ! is_array( $row ) || '' === self::normalize_line( $row )['species'] ) {
				continue;
			}
			$n++;
			if ( $n > self::MAX_LINES ) {
				break;
			}
			$name = self::normalize_line( $row )['species'];

			$pct = isset( $row['box_pct'] ) && is_scalar( $row['box_pct'] ) ? trim( (string) $row['box_pct'] ) : '';
			if ( '' !== $pct && null === Costing::box_pct_in( $pct ) && ! ( is_numeric( $pct ) && 0.0 === (float) $pct ) ) {
				/* translators: 1: line number, 2: species, 3: the most a line may take */
				$errors[] = sprintf( __( 'Line %1$d (%2$s): the %% of box must be above 0 and at most %3$s.', 'fishotel-misc-plugin' ), $n, $name, Costing::num( Costing::BOX_PCT_MAX ) );
			}

			$box = isset( $row['box_no'] ) && is_scalar( $row['box_no'] ) ? trim( (string) $row['box_no'] ) : '';
			if ( '' !== $box && null === Costing::box_no_in( $box ) ) {
				/* translators: 1: line number, 2: species, 3: the highest box number */
				$errors[] = sprintf( __( 'Line %1$d (%2$s): the box number must be a whole number from 1 to %3$d.', 'fishotel-misc-plugin' ), $n, $name, Costing::BOX_NO_MAX );
			}

			if ( isset( $row['cost_bad'] ) && is_scalar( $row['cost_bad'] ) ) {
				/* translators: 1: line number, 2: species, 3: what was typed */
				$errors[] = sprintf( __( 'Line %1$d (%2$s): the cost "%3$s" is not an amount of dollars. Type it like 12.34 or $12.34.', 'fishotel-misc-plugin' ), $n, $name, substr( (string) $row['cost_bad'], 0, 40 ) );
			}
		}
		return $errors;
	}

	/**
	 * The Cost boxes of the order page, read (pure). The box shows a
	 * supplier's price as money — "$12.34", to the cent — and posts what
	 * it holds with price_box = 1 beside it. For such a row:
	 *
	 *   - the same amount, to the cent, as the line's stored price keeps
	 *     the stored price to its last digit (a price list's 0.2291666 is
	 *     stored 0.2292, shows $0.23, and is still 0.2292 after a Save of
	 *     another field: no old order's totals move);
	 *   - another amount is what the owner typed: stored rounded to the
	 *     cent ("12.3" → 12.30);
	 *   - an empty box is no price;
	 *   - a text that is no amount ("abc", "6,50") is left as cost_bad for
	 *     line_errors(), which refuses the save.
	 *
	 * A row without price_box (a page from before 0.46.35, a price an
	 * import writes, the workbook import) is not touched: normalize_line()
	 * reads it as it always did. The marker goes once read, so a second
	 * pass changes nothing.
	 *
	 * @param mixed $rows   lines[n][…] as posted (id, unit_price, price_box).
	 * @param array $before The order's stored lines by id (unit_price).
	 * @return array The rows, each Cost box read into unit_price.
	 */
	public static function typed_costs( $rows, array $before ) {
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $key => $row ) {
			if ( ! is_array( $row ) || ! array_key_exists( 'price_box', $row ) ) {
				$out[ $key ] = $row;
				continue;
			}
			unset( $row['price_box'], $row['cost_bad'] );
			$typed = Costing::cost_in( $row['unit_price'] ?? '' );
			if ( 'bad' === $typed['state'] ) {
				$row['cost_bad']   = is_scalar( $row['unit_price'] ?? '' ) ? trim( (string) $row['unit_price'] ) : '';
				$row['unit_price'] = '';
			} elseif ( 'blank' === $typed['state'] ) {
				$row['unit_price'] = '';
			} else {
				$id     = isset( $row['id'] ) && is_scalar( $row['id'] ) ? (int) $row['id'] : 0;
				$stored = $id > 0 && isset( $before[ $id ]['unit_price'] ) && is_numeric( $before[ $id ]['unit_price'] ) ? (float) $before[ $id ]['unit_price'] : null;
				$cents  = round( $typed['value'], 2 );
				$row['unit_price'] = null !== $stored && round( $stored, 2 ) === $cents
					? (string) $before[ $id ]['unit_price'] // Not changed: the stored price, to its last digit.
					: number_format( $cents, 2, '.', '' );
			}
			$out[ $key ] = $row;
		}
		return $out;
	}

	/**
	 * What a form's rows carry beside the line itself (pure), in the order
	 * normalize_lines() keeps the lines (a row without a species is
	 * skipped): per line its posted split plan (Splits::parts_in(): parts,
	 * NONE or null), its live fish as typed (received − DOA; null while
	 * nothing is received), the supplier's code when the row posts one
	 * (the Entry view's "More columns"; null when the row has no such
	 * field — an older page —, so a stored code is then left alone), its
	 * name and its id — and whether the row posts a split field at all
	 * (said): an older page does not, and its save must not forget a plan
	 * made elsewhere.
	 *
	 * @param mixed $raw lines[n][…] (split, code, qty_received, qty_doa, species, id).
	 * @return array[] plan, said, live, code, species, id.
	 */
	public static function posted_extras( $raw ) {
		$out = array();
		foreach ( (array) $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$line = self::normalize_line( $row );
			if ( '' === $line['species'] ) {
				continue;
			}
			$out[] = array(
				'plan'    => Splits::parts_in( $row['split'] ?? null ),
				'said'    => array_key_exists( 'split', $row ), // An emptied field forgets the plan; a missing one says nothing.
				'live'    => Splits::live_of( $line ),
				'code'    => isset( $row['code'] ) && is_scalar( $row['code'] ) && ! is_bool( $row['code'] ) ? (string) substr( trim( preg_replace( '/\s+/', ' ', preg_replace( '/[\x00-\x1F\x7F<>]/', ' ', (string) $row['code'] ) ) ), 0, 40 ) : null,
				'sci_off' => isset( $row['sci_sent_off'] ) && is_scalar( $row['sci_sent_off'] ) && '1' === trim( (string) $row['sci_sent_off'] ), // "none" under a "sent as" note (0.46.38.1).
				'species' => $line['species'],
				'id'      => (int) $line['id'],
			);
			if ( count( $out ) >= self::MAX_LINES ) {
				break;
			}
		}
		return $out;
	}

	/* ============================================================== */
	/*  Figures                                                        */
	/* ============================================================== */

	/**
	 * The live figures of one stay from its events: arrived, lost (every
	 * reason), sold, doa (the losses noted "doa", their undos honoured),
	 * live, survived = arrived − lost.
	 *
	 * @param array[] $events The stay's events (any order).
	 * @return array{arrived: int, lost: int, sold: int, doa: int, live: int, survived: int}
	 */
	public static function figures_from_events( array $events ) {
		$state = Replay::state( array(), $events, '', array() );

		$by_id = array();
		foreach ( $events as $event ) {
			$by_id[ (int) ( $event['id'] ?? 0 ) ] = $event;
		}

		$doa = 0;
		foreach ( $events as $event ) {
			if ( 'loss' !== (string) ( $event['type'] ?? '' ) ) {
				continue;
			}
			$qty  = isset( $event['qty'] ) && null !== $event['qty'] ? (int) $event['qty'] : 1;
			$note = (string) ( $event['note'] ?? '' );
			if ( self::DOA_NOTE === $note ) {
				$doa += $qty;
				continue;
			}
			if ( 0 === strpos( $note, Replay::NOTE_UNDO ) ) {
				$target = (int) substr( $note, strlen( Replay::NOTE_UNDO ) );
				if ( $target > 0 && isset( $by_id[ $target ] ) && self::DOA_NOTE === (string) ( $by_id[ $target ]['note'] ?? '' ) ) {
					$doa += $qty; // The undo of a DOA loss carries a negative quantity.
				}
			}
		}

		return array(
			'arrived'  => (int) $state['qty_arrived'],
			'lost'     => (int) $state['qty_lost'],
			'sold'     => (int) $state['qty_sold'],
			'doa'      => max( 0, $doa ),
			'live'     => (int) $state['qty_live'],
			'survived' => max( 0, (int) $state['qty_arrived'] - (int) $state['qty_lost'] ),
		);
	}

	/**
	 * A line's figures with its sister stays counted in (pure). A group
	 * that was split lives on in several stays of one order line: the fish
	 * that left the line's own stay in a split are not lost — they are the
	 * sister's arrival — so the line ARRIVED what its own stay arrived,
	 * while what is alive, lost, sold and DOA is the sum over every stay.
	 * Survived = arrived − every loss, as for one stay. A sister marked
	 * 'own_arrival' (a group put in a tank by hand and tied to the line as
	 * a further group of it — Tie::line_figures()) adds its arrival too.
	 *
	 * @param array   $own     figures_from_events() of the line's own stay.
	 * @param array[] $sisters figures_from_events() of each sister stay (+ own_arrival).
	 * @return array{arrived: int, lost: int, sold: int, doa: int, live: int, survived: int, stays: int}
	 */
	public static function with_sisters( array $own, array $sisters ) {
		$out = array(
			'arrived' => (int) ( $own['arrived'] ?? 0 ),
			'lost'    => (int) ( $own['lost'] ?? 0 ),
			'sold'    => (int) ( $own['sold'] ?? 0 ),
			'doa'     => (int) ( $own['doa'] ?? 0 ),
			'live'    => (int) ( $own['live'] ?? 0 ),
			'stays'   => 1,
		);
		foreach ( $sisters as $sister ) {
			if ( ! is_array( $sister ) ) {
				continue;
			}
			foreach ( array( 'lost', 'sold', 'doa', 'live' ) as $key ) {
				$out[ $key ] += (int) ( $sister[ $key ] ?? 0 );
			}
			if ( ! empty( $sister['own_arrival'] ) ) {
				// A second group of the line put in a tank by hand and tied to it (Tie): its fish came in on
				// their own — a split-off's arrival never counts (those fish left the line's own group).
				$out['arrived'] += (int) ( $sister['arrived'] ?? 0 );
			}
			$out['stays']++;
		}
		$out['survived'] = max( 0, $out['arrived'] - $out['lost'] );
		return $out;
	}

	/**
	 * The live figures of the lines' stays from a store: with the sister
	 * stays counted in where the store can (line_figures()), else each
	 * stay on its own.
	 *
	 * @param object $store    Store or stand-in.
	 * @param int[]  $stay_ids The lines' own stays.
	 * @return array<int, array>
	 */
	public static function figures_for( $store, array $stay_ids ) {
		if ( ! $stay_ids ) {
			return array();
		}
		return method_exists( $store, 'line_figures' ) ? (array) $store->line_figures( $stay_ids ) : (array) $store->stay_figures( $stay_ids );
	}

	/**
	 * An order with its lines' figures resolved and costed: a linked line
	 * reads survived / DOA / live / sold from its stay, an unlinked one
	 * keeps what was typed. Adds 'costing' (Costing::compute()) and, on
	 * every line, 'live', 'sold', 'survived', 'doa', 'linked' and the
	 * costed columns.
	 *
	 * @param array $order           The order with 'lines'.
	 * @param array $figures         stay_id → figures_from_events() (for the linked lines).
	 * @param int   $default_per_box Fish per box when nothing says.
	 * @return array
	 */
	public static function resolve( array $order, array $figures, $default_per_box = Costing::DEFAULT_PER_BOX ) {
		$lines = array();
		foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
			$stay_id = isset( $line['stay_id'] ) && (int) $line['stay_id'] > 0 ? (int) $line['stay_id'] : null;
			$linked  = null !== $stay_id && isset( $figures[ $stay_id ] );
			if ( $linked ) {
				$f   = $figures[ $stay_id ];
				$doa = Tie::line_doa( $line, $f ); // A tied group's fish that died in the bag count too (once).
				if ( ! empty( $f['tied'] ) ) {
					$line['tied']          = true;
					$line['qty_doa_typed'] = (int) ( $line['qty_doa_typed'] ?? ( $line['qty_doa'] ?? 0 ) ); // Resolved twice: still the typed one.
				}
				$line['live']         = (int) $f['live'];
				$line['sold']         = (int) $f['sold'];
				$line['doa_stored']   = (int) ( $line['doa_stored'] ?? ( $line['qty_doa'] ?? 0 ) );
				$line['survived']     = (int) $f['survived'];
				$line['doa']          = $doa;
				$line['qty_survived'] = (int) $f['survived'];
				$line['qty_doa']      = $doa;
			} else {
				$line['live']     = null;
				$line['sold']     = null;
				$line['survived'] = isset( $line['qty_survived'] ) && null !== $line['qty_survived'] ? (int) $line['qty_survived'] : null;
				$line['doa']      = (int) ( $line['qty_doa'] ?? 0 );
			}
			$line['linked'] = $linked;
			$lines[]        = $line;
		}

		$costing = Costing::compute( $order, $lines, $default_per_box );
		foreach ( $costing['lines'] as $index => $costed ) {
			foreach ( array( 'fraction', 'units', 'landed_total', 'landed_per_fish', 'suggested_price', 'profit', 'margin', 'worth_it', 'revenue', 'doa_cost', 'doa_cost_per_fish', 'priced', 'worth_from' ) as $key ) {
				$lines[ $index ][ $key ] = $costed[ $key ];
			}
			$lines[ $index ]['per_box_used'] = $costed['per_box'];
		}

		$order['lines']   = $lines;
		$order['costing'] = $costing['order'];

		return $order;
	}

	/**
	 * The order's figures the lists show, from a resolved order.
	 *
	 * @param array $order Resolved order (resolve()).
	 * @return array
	 */
	public static function summary( array $order ) {
		$c = (array) ( $order['costing'] ?? array() );
		return array(
			'lines'         => (int) ( $c['lines'] ?? 0 ),
			'ordered'       => (int) ( $c['ordered'] ?? 0 ),
			'received'      => (int) ( $c['received'] ?? 0 ),
			'survived'      => (int) ( $c['survived'] ?? 0 ),
			'doa'           => (int) ( $c['doa'] ?? 0 ),
			'fill_rate'     => $c['fill_rate'] ?? null,
			'doa_rate'      => $c['doa_rate'] ?? null,
			'survival_rate' => $c['survival_rate'] ?? null,
			'total'         => (float) ( $c['total'] ?? 0 ),
			'grand_total'   => (float) ( $c['grand_total'] ?? 0 ),
			'revenue'       => (float) ( $c['revenue'] ?? 0 ),
			// A fish with no shop price yet is left out of "up or down", as on the order page.
			'up_down'       => (float) ( $c['up_down_priced'] ?? ( $c['up_down'] ?? 0 ) ),
			'unpriced'      => (int) ( $c['unpriced'] ?? 0 ),
		);
	}

	/* ============================================================== */
	/*  Check-in                                                       */
	/* ============================================================== */

	/**
	 * The Spa tank a line checks in to (pure): the line's own tank when it
	 * is an active Spa tank, else the first empty active Spa tank of the
	 * building, else any empty one, else the first active Spa tank of the
	 * building, else the first active Spa tank at all; null when the Spa
	 * has no active tank.
	 *
	 * @param array[]  $spa_tanks    Active Spa tanks in rack order (id, number, building_id).
	 * @param int[]    $occupied     Tank ids with fish in them.
	 * @param int|null $building_id  The order's building.
	 * @param int|null $line_tank_id The line's tank.
	 * @return array|null
	 */
	public static function pick_tank( array $spa_tanks, array $occupied, $building_id, $line_tank_id ) {
		if ( ! $spa_tanks ) {
			return null;
		}
		$occupied = array_map( 'intval', $occupied );

		if ( (int) $line_tank_id > 0 ) {
			foreach ( $spa_tanks as $tank ) {
				if ( (int) $tank['id'] === (int) $line_tank_id ) {
					return $tank;
				}
			}
		}

		$in_building = array();
		foreach ( $spa_tanks as $tank ) {
			if ( (int) $building_id > 0 && (int) ( $tank['building_id'] ?? 0 ) === (int) $building_id ) {
				$in_building[] = $tank;
			}
		}

		foreach ( array( $in_building, $spa_tanks ) as $list ) {
			foreach ( $list as $tank ) {
				if ( ! in_array( (int) $tank['id'], $occupied, true ) ) {
					return $tank;
				}
			}
		}

		return $in_building ? $in_building[0] : $spa_tanks[0];
	}

	/**
	 * The active Spa tanks of a store, in rack order.
	 *
	 * @param object $store Store (or stand-in) with tanks().
	 * @return array[]
	 */
	public static function spa_tanks( $store ) {
		$out = array();
		foreach ( $store->tanks( false ) as $tank ) {
			if ( 'spa' !== (string) ( $tank['building']['area'] ?? '' ) || 'offline' === (string) ( $tank['building']['status'] ?? '' ) ) {
				continue;
			}
			$out[] = $tank;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return (int) $a['number'] <=> (int) $b['number'];
			}
		);
		return $out;
	}

	/**
	 * The product a line's stay belongs to: the one its species row is
	 * linked to, else — a line typed from a product suggestion carries the
	 * product's title and no species row, and the workbook links no species
	 * to a product — the one fish product named exactly like the line.
	 *
	 * @param object $store Store or stand-in.
	 * @param array  $line  The order line.
	 * @return int|null
	 */
	public static function line_product_id( $store, array $line ) {
		if ( ! empty( $line['species_product_id'] ) ) {
			return (int) $line['species_product_id'];
		}
		if ( ! is_object( $store ) || ! method_exists( $store, 'fish_product_names' ) ) {
			return null;
		}
		return self::product_named( (string) ( $line['species'] ?? '' ), (array) $store->fish_product_names() );
	}

	/**
	 * The id of the ONE product named exactly like a species (case and
	 * spacing aside); null when none or several are (pure).
	 *
	 * @param string $name     Species name.
	 * @param array  $products product id => title.
	 * @return int|null
	 */
	public static function product_named( $name, array $products ) {
		$key = Species::key( $name );
		if ( '' === $key ) {
			return null;
		}
		$found = array();
		foreach ( $products as $id => $title ) {
			if ( (int) $id > 0 && Species::key( $title ) === $key ) {
				$found[] = (int) $id;
			}
		}
		return 1 === count( $found ) ? $found[0] : null;
	}

	/**
	 * The lines whose own group was emptied by an Undo (0.46.37): the group
	 * is there, but no fish of it arrived (net) and none is in it — its
	 * bag, or its desk check-in, was taken back. Such a line is waiting
	 * again (Unpack::line_state()), so its next bag — or Check in received
	 * fish — is a FIRST check-in again: the same group takes the fish at the
	 * line's size, as a new group would. A group added by hand (tied), a
	 * group that finished QT and a group that holds fewer than 0 inside
	 * (overdrawn) are never taken.
	 *
	 * @param object  $store    Store or stand-in.
	 * @param array[] $lines    The order's lines.
	 * @param string  $today    Site date.
	 * @param array   $settings Settings.
	 * @return array<int, int> line id → its emptied group's id.
	 */
	public static function emptied_lines( $store, array $lines, $today, array $settings ) {
		$own = array();
		foreach ( $lines as $line ) {
			if ( ! empty( $line['stay_id'] ) ) {
				$own[ (int) $line['id'] ] = (int) $line['stay_id'];
			}
		}
		if ( ! $own ) {
			return array();
		}
		$figures = self::figures_for( $store, array_values( $own ) );
		$out     = array();
		foreach ( $own as $line_id => $stay_id ) {
			if ( ! isset( $figures[ $stay_id ] ) || (int) $figures[ $stay_id ]['arrived'] > 0 ) {
				continue;
			}
			$stay = $store->stay( $stay_id, $today, $settings );
			if ( ! $stay || (int) ( $stay['qty_live'] ?? 0 ) > 0 || 'cleared' === (string) ( $stay['status'] ?? '' ) || in_array( (string) ( $stay['source'] ?? '' ), Tie::HAND_SOURCES, true ) ) {
				continue;
			}
			// A group that holds fewer than 0 inside (an arrival taken back while its losses stood —
			// History allowed it until 0.46.37) is not taken again: its next fish would fill the hole,
			// and the tank would hold fewer than were put in. The desk skips the line, as before.
			$events = isset( $stay['events'] ) && is_array( $stay['events'] ) ? $stay['events'] : (array) $store->events( $stay_id );
			if ( ! empty( Replay::state( $stay, $events, $today )['overdrawn'] ) ) {
				continue;
			}
			$out[ $line_id ] = $stay_id;
		}
		return $out;
	}

	/**
	 * Check an order's received fish in: one stay per line that received
	 * fish and has no stay yet (idempotent). Needs the store's tanks(),
	 * open_stays(), create_stay(), record_event(), set_line_stay(),
	 * update_order_fields() and stay_figures().
	 *
	 * @param object $store           Store or stand-in.
	 * @param array  $order           The order with its lines (Store::order()).
	 * @param string $today           Site date.
	 * @param array  $settings        Settings.
	 * @param array  $base            actor_id, source ('import' for the workbook import, 'order' otherwise).
	 * @param int    $default_per_box Fish per box when nothing says.
	 * @param array  $opts            skip_line_ids: lines NOT to check in this time (their fish look like
	 *                                groups already in tanks — Tie::looks_here()); they are listed in 'held'.
	 *                                qt_start (Y-m-d, 0.46.36): QT starts later than the Received day — each
	 *                                new group gets the note "qt_start:<day>" after its arrival and DOA loss
	 *                                and before its split moves. Checked first (Qt_Start::checkin_day()):
	 *                                refused (before Received, more than 14 days after it, Systems still
	 *                                updating) → nothing at all is written and the reason is in 'errors'.
	 *                                The Received day itself, or '', means QT starts on Received (no note).
	 *                                Unpack on the phone (0.46.36) — one bag is this check-in for one line:
	 *                                only_line_ids (int[]): only these lines are looked at (the others are
	 *                                neither checked in nor counted as skipped); parts (line id → [{qty,
	 *                                tank_id}, …]): the bag's tanks, in place of the line's planned split (the
	 *                                first part is the first tank; the split memory is not taught by a bag);
	 *                                status (bool, default true): false = the order is not turned
	 *                                "received" (its Received day is still filled when empty); arrival_note
	 *                                (string): the arrival's note ("bag:<key>"); expected (bool): the lines
	 *                                still waiting are costed at their typed received count, else their
	 *                                ordered count, so an early bag does not carry the whole box's freight.
	 *                                Without these options the result and every write are exactly as before.
	 * @return array{created: array[], skipped: int, errors: string[], date: string, held: int[], qt_start: string}
	 *               created: line_id, stay_id, species, qty, doa, tank, tank_id, event_id, splits
	 *               (Splits::apply()['made']), qt_event_id (only when a QT start note was written),
	 *               doa_event_id (only when a DOA loss was written), checkin_event_id and reused
	 *               (a line's emptied group taken again — emptied_lines());
	 *               qt_start: the QT start written ('' = none); early (true, 0.46.42): the QT of this order ran before
	 *               this check-in; refused (true): nothing was written, the reason is in errors.
	 */
	public static function check_in( $store, array $order, $today, array $settings, array $base, $default_per_box = Costing::DEFAULT_PER_BOX, array $opts = array() ) {
		$result = array(
			'created' => array(),
			'skipped' => 0,
			'errors'  => array(),
			'date'     => '',
			'held'     => array(),
			'qt_start' => '',
		);
		$hold   = array_map( 'intval', (array) ( $opts['skip_line_ids'] ?? array() ) );
		// Unpack on the phone (0.46.36): one line, its bag's tanks, the order's status left alone.
		$only   = isset( $opts['only_line_ids'] ) && is_array( $opts['only_line_ids'] ) ? array_map( 'intval', $opts['only_line_ids'] ) : null;
		$posted = isset( $opts['parts'] ) && is_array( $opts['parts'] ) ? $opts['parts'] : array();
		$note   = isset( $opts['arrival_note'] ) && is_scalar( $opts['arrival_note'] ) ? (string) $opts['arrival_note'] : '';

		// A line whose own group was emptied by an Undo (0.46.37) is checked in again like a line
		// with no group: the same group takes the fish, at the line's size (emptied_lines()).
		$emptied = self::emptied_lines( $store, (array) ( $order['lines'] ?? array() ), $today, $settings );
		foreach ( (array) ( $order['lines'] ?? array() ) as $index => $line ) {
			if ( isset( $emptied[ (int) $line['id'] ] ) ) {
				$order['lines'][ $index ]['stay_id'] = null;
			}
		}
		$stay_ids = array();
		foreach ( (array) ( $order['lines'] ?? array() ) as $index => $line ) {
			if ( ! empty( $line['stay_id'] ) ) {
				$stay_ids[] = (int) $line['stay_id'];
			} elseif ( ! empty( $opts['expected'] ) && ( null === $only || ! in_array( (int) $line['id'], $only, true ) ) && ( ! isset( $line['qty_received'] ) || null === $line['qty_received'] ) ) {
				$order['lines'][ $index ]['qty_received'] = (int) ( $line['qty_ordered'] ?? 0 ); // Still in its bags: costed as ordered.
			}
		}
		$order = self::resolve( $order, self::figures_for( $store, $stay_ids ), $default_per_box );

		$date = Replay::is_date( $order['received_date'] ?? null ) ? (string) $order['received_date'] : (string) $today;
		if ( strcmp( $date, (string) $today ) > 0 ) {
			$date = (string) $today; // A check-in cannot be in the future.
		}
		$result['date'] = $date;

		// The QT of this order ran before its count (0.46.42): its record says the day and the water of each line;
		// everything it asks is checked here, before anything is written.
		$over = null;
		if ( 'import' !== (string) ( $base['source'] ?? '' ) && isset( Early_Qt::index()[ (int) ( $order['id'] ?? 0 ) ] ) ) {
			$mine = array();
			foreach ( (array) $order['lines'] as $line ) {
				if ( empty( $line['stay_id'] ) && (int) ( $line['qty_received'] ?? 0 ) > 0 && ! in_array( (int) $line['id'], $hold, true ) && ( null === $only || in_array( (int) $line['id'], $only, true ) ) ) {
					$mine[] = (int) $line['id'];
				}
			}
			$over = Early_Qt_Order::take_over( $store, $order, $mine, $date, isset( $opts['qt_start'] ) && is_scalar( $opts['qt_start'] ) ? trim( (string) $opts['qt_start'] ) : '', self::spa_tanks( $store ), Splits::plans( array_column( $order['lines'], 'id' ) ), $today );
			if ( null !== $over && '' !== $over['error'] ) {
				$result['errors'][] = $over['error'];
				$result['refused']  = true;
				return $result;
			}
			if ( null !== $over ) {
				$main             = Early_Qt::main_day( $over['set'] );
				$opts['qt_start'] = 1 === count( array_unique( array_column( $over['set'], 'qt' ) ) ) && in_array( Replay::qt_start_check( $main, null, $date, $today, 'in_qt' ), array( 'ok', 'same' ), true ) ? $main : ''; // For the words; each group takes its water's day below.
				$result['early']  = true;
			}
		}

		// Start QT late (0.46.36): checked against the Received day this check-in uses, before anything is written.
		$qt_day = isset( $opts['qt_start'] ) && is_scalar( $opts['qt_start'] ) && '' !== trim( (string) $opts['qt_start'] ) ? Qt_Start::checkin_day( $opts['qt_start'], $date, $today ) : array(
			'day'   => '',
			'error' => '',
		);
		if ( '' !== $qt_day['error'] ) {
			$result['errors'][] = $qt_day['error'];
			return $result;
		}
		if ( '' !== $qt_day['day'] && ! Qt_Start::ready() ) {
			$result['errors'][] = Qt_Start::updating_text();
			return $result;
		}
		$result['qt_start'] = $qt_day['day'];
		if ( '' !== $qt_day['day'] ) {
			$result['today'] = (string) $today; // For the words: "QT starts …" or "QT started …".
		}

		$spa      = self::spa_tanks( $store );
		$occupied = array();
		foreach ( $store->open_stays( array(), $today, $settings ) as $stay ) {
			if ( ! empty( $stay['tank_id'] ) ) {
				$occupied[] = (int) $stay['tank_id'];
			}
		}
		// The check-in button of a fish order writes source 'order'; the workbook import 'import'.
		$source = 'import' === (string) ( $base['source'] ?? '' ) ? 'import' : 'order';
		$base   = array_merge( $base, array( 'source' => $source ) );
		// The splits planned on the order page (the workbook import has none).
		$plans = 'order' === $source ? Splits::plans( array_column( $order['lines'], 'id' ) ) : array();
		$saved = $plans; // The plans stored for the lines: forgotten once a line is a group, whatever placed it.
		foreach ( $posted as $line_id => $parts ) {
			$plans[ (int) $line_id ] = is_array( $parts ) ? array_values( $parts ) : array(); // A bag's tanks are its plan.
		}

		// The tanks this check-in has already promised — every tank of every split plan, and the tank
		// typed on a line — are taken before the first line looks for an empty one: a line left on
		// "auto" never lands in a tank a later line was planned into while empty tanks stand beside it.
		foreach ( $order['lines'] as $line ) {
			if ( ! empty( $line['stay_id'] ) || (int) ( $line['qty_received'] ?? 0 ) < 1 || in_array( (int) $line['id'], $hold, true ) || ( null !== $only && ! in_array( (int) $line['id'], $only, true ) ) ) {
				continue;
			}
			$parts = isset( $plans[ (int) $line['id'] ] ) && is_array( $plans[ (int) $line['id'] ] ) ? $plans[ (int) $line['id'] ] : array();
			foreach ( $parts as $part ) {
				if ( (int) ( $part['tank_id'] ?? 0 ) > 0 ) {
					$occupied[] = (int) $part['tank_id'];
				}
			}
			if ( ! $parts && (int) ( $line['tank_id'] ?? 0 ) > 0 ) {
				$occupied[] = (int) $line['tank_id'];
			}
		}

		$taught = array(); // The fish this check-in has split (Splits::species_keys()).
		foreach ( $order['lines'] as $line ) {
			if ( null !== $only && ! in_array( (int) $line['id'], $only, true ) ) {
				continue; // Unpack: not this bag's line.
			}
			if ( ! empty( $line['stay_id'] ) ) {
				$result['skipped']++;
				continue;
			}
			$qty = (int) ( $line['qty_received'] ?? 0 );
			if ( $qty < 1 ) {
				$result['skipped']++;
				continue;
			}
			if ( in_array( (int) $line['id'], $hold, true ) ) {
				$result['held'][] = (int) $line['id']; // Its fish look like a group already in a tank: not doubled.
				continue;
			}

			// A split line arrives in the first tank of its plan; any other line where pick_tank() says.
			$parts = isset( $plans[ (int) $line['id'] ] ) && is_array( $plans[ (int) $line['id'] ] ) ? $plans[ (int) $line['id'] ] : array();
			$tank  = Splits::first_tank( $store, $parts );
			if ( ! $tank ) {
				$tank = self::pick_tank( null !== $over ? Early_Qt_Order::tanks_for( $over, $line ) : $spa, $occupied, $order['building_id'] ?? null, $line['tank_id'] ?? null );
			}
			if ( ! $tank ) {
				/* translators: %s: species */
				$result['errors'][] = sprintf( __( '%s: no active Spa tank to check in to.', 'fishotel-misc-plugin' ), (string) $line['species'] );
				continue;
			}

			$fields      = array(
				'product_id'    => self::line_product_id( $store, $line ),
				'species'       => (string) $line['species'],
				'size_slug'     => $line['size_slug'] ?? null,
				'size_label'    => $line['size_label'] ?? null,
				'needs_id'      => ! empty( $line['needs_id'] ),
				'checkin_date'  => $date,
				'tank_id'       => (int) $tank['id'],
				'source'        => $source,
				'order_line_id' => (int) $line['id'],
				'supplier'      => (string) ( $order['supplier'] ?? '' ),
				'order_ref'     => (string) ( $order['ref'] ?? '' ),
				'landed_cost'   => isset( $line['landed_per_fish'] ) && null !== $line['landed_per_fish'] ? Costing::cents( $line['landed_per_fish'] ) : null,
			);
			$checkin_ev  = 0;
			$reused      = isset( $emptied[ (int) $line['id'] ] ) ? $store->stay( (int) $emptied[ (int) $line['id'] ], $today, $settings ) : null;
			if ( $reused ) {
				// The line's emptied group takes these fish as a new group would: the line's size, its fish,
				// its cost — and the Received day this check-in uses (a "checkin:" note, only when it differs).
				$stay_id = (int) $reused['id'];
				$store->update_stay_fields( $stay_id, array_intersect_key( $fields, array_flip( array( 'product_id', 'species', 'size_slug', 'size_label', 'needs_id', 'supplier', 'order_ref', 'landed_cost' ) ) ) );
				if ( (string) ( $reused['checkin_date'] ?? '' ) !== $date ) {
					$moved      = $store->record_event( $stay_id, array_merge( $base, array( 'type' => 'note', 'note' => Replay::NOTE_CHECKIN . $date ) ), $today, $settings );
					$checkin_ev = $moved ? (int) $moved['event_id'] : 0;
				}
			} else {
				$stay_id = $store->create_stay( $fields );
			}
			if ( ! $stay_id ) {
				/* translators: %s: species */
				$result['errors'][] = sprintf( __( '%s: could not be checked in. Try again.', 'fishotel-misc-plugin' ), (string) $line['species'] );
				continue;
			}

			$event_at = $date === (string) $today ? gmdate( 'Y-m-d H:i:s' ) : Store::site_noon_utc( $date );
			$own_note = $note;
			if ( $reused ) {
				// The emptied group's events (an arrival and its Undo made today, its "checkin:" note just
				// written) stay before these fish: never under them (0.46.37). The Received day is the
				// group's "checkin:" day; the arrival carries it too when it is written on a later day.
				$event_at = Replay::after_events( (array) $store->events( $stay_id ), $event_at, gmdate( 'Y-m-d H:i:s' ) );
				if ( Replay::event_date( $event_at, Clean_Room::timezone() ) !== $date ) {
					$own_note = Replay::with_received( $own_note, $date );
				}
			}
			$written  = $store->record_event(
				$stay_id,
				array_merge(
					$base,
					array(
						'type'       => 'arrival',
						'qty'        => $qty,
						'to_tank_id' => (int) $tank['id'],
						'event_at'   => $event_at,
					) + ( '' !== $own_note ? array( 'note' => $own_note ) : array() )
				),
				$today,
				$settings
			);
			if ( ! $written ) {
				/* translators: %s: species */
				$result['errors'][] = sprintf( __( '%s: the arrival could not be recorded.', 'fishotel-misc-plugin' ), (string) $line['species'] );
				continue;
			}

			$doa       = (int) ( $line['qty_doa'] ?? 0 );
			$stock     = '';
			$doa_event = 0;
			if ( $doa > 0 ) {
				// Fish dead on arrival are a loss: with "a loss lowers the shop's stock" on, the same rule as any
				// loss (fish listed ahead from the supplier's list come off the shop). The check-in button only —
				// never the workbook import, whose losses are history.
				$snap = 'order' === $source && Loss_Stock::on( $settings ) ? Loss_Stock::before( $store, $settings, (array) $store->stay( $stay_id, $today, $settings ), $today ) : null;
				$lost = $store->record_event(
					$stay_id,
					array_merge(
						$base,
						array(
							'type'     => 'loss',
							'qty'      => min( $doa, $qty ),
							'note'     => self::DOA_NOTE,
							'event_at' => $event_at,
						)
					),
					$today,
					$settings
				);
				$doa_event = is_array( $lost ) ? (int) $lost['event_id'] : 0;
				if ( $snap && is_array( $lost ) ) {
					$stock = implode( ' · ', Loss_Stock::after_loss( $store, $settings, $snap, $lost, min( $doa, $qty ), (int) ( $base['actor_id'] ?? 0 ), $today )['parts'] );
				}
			}

			// QT starts later than the fish arrived: the group's QT start, before its split moves (the sisters carry it).
			// An emptied group that still has a QT start of its own is put back to the one this check-in gives.
			$qt_event = 0;
			$qt_here  = null !== $over ? Replay::qt_start_value( (string) ( $over['set'][ Missed::tank_water( $tank ) ]['qt'] ?? '' ), $date ) : $qt_day['day'];
			$own_qt   = $reused && Replay::is_date( $reused['qt_start_override'] ?? null ) ? (string) $reused['qt_start_override'] : '';
			if ( ( '' !== $qt_here || '' !== $own_qt ) && $own_qt !== $qt_here && $qty > $doa ) {
				$noted = $store->record_event(
					$stay_id,
					array_merge(
						$base,
						array(
							'type' => 'note',
							'note' => Replay::NOTE_QT_START . $qt_here,
						)
					),
					$today,
					$settings
				);
				$qt_event = $noted ? (int) $noted['event_id'] : 0;
			}

			$store->set_line_stay( (int) $line['id'], $stay_id, (int) $tank['id'] );
			$occupied[] = (int) $tank['id'];

			// The rest of the plan, exactly as by hand: one move of a smaller quantity per further tank.
			$split = array(
				'made'   => array(),
				'errors' => array(),
			);
			if ( Splits::is_split( $parts ) ) {
				$split = Splits::apply( $store, $stay_id, $parts, $base, $today, $settings, null !== $over ? $event_at : '' );
				foreach ( $split['made'] as $made ) {
					$occupied[] = (int) $made['tank_id'];
				}
				$result['errors'] = array_merge( $result['errors'], $split['errors'] );
			}
			if ( null !== $over && $qty > $doa ) {
				// Each new group says since when it is known: what To do asked and what was answered before the count stay its own.
				Early_Qt_Order::note_group( $store, $over, $stay_id, (int) $tank['id'], $base, $today, $settings );
				foreach ( $split['made'] as $made ) {
					$there = Replay::qt_start_value( (string) ( $over['set'][ Missed::tank_water( (array) $store->tank( (int) $made['tank_id'] ) ) ]['qt'] ?? '' ), $date );
					if ( $there !== $qt_here ) {
						// The QT started on another day in that building: this part has that day, not the one it carries from the first tank.
						$store->record_event( (int) $made['stay_id'], array_merge( $base, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . $there ) ), $today, $settings );
					}
					Early_Qt_Order::note_group( $store, $over, (int) $made['stay_id'], (int) $made['tank_id'], $base, $today, $settings );
				}
			}
			if ( 'order' === $source && ! isset( $posted[ (int) $line['id'] ] ) ) {
				// What this fish did this time is what its next line offers: split, and whether that
				// came out as one fish in every tank (the first tank's count may have been "the rest").
				$ones = false;
				if ( $split['made'] && count( $split['made'] ) === count( $parts ) - 1 && array( 1 ) === array_values( array_unique( array_map( 'intval', array_column( $split['made'], 'qty' ) ) ) ) ) {
					$left = $store->stay( $stay_id, $today, $settings );
					$ones = $left && 1 === (int) $left['qty_live'];
				}
				// The same fish on two lines of one order — two sizes — is one fish to the memory: a line
				// kept together does not take away what a split line of this very check-in taught.
				$keys = Splits::species_keys( $line );
				if ( $split['made'] ) {
					$taught = array_merge( $taught, $keys );
				}
				if ( $split['made'] || ! array_intersect( $keys, $taught ) ) {
					Splits::remember( $line, (bool) $split['made'], $ones, $today, $ones ? count( $split['made'] ) + 1 : 0 );
				}
			}

			$result['created'][] = array(
				'line_id'  => (int) $line['id'],
				'stay_id'  => (int) $stay_id,
				'species'  => (string) $line['species'],
				'qty'      => $qty,
				'doa'      => $doa,
				'tank'     => (int) $tank['number'],
				'tank_id'  => (int) $tank['id'],
				'event_id' => (int) $written['event_id'],
				'splits'   => $split['made'],
			) + ( '' !== $stock ? array( 'stock' => $stock ) : array() ) + ( $qt_event > 0 ? array( 'qt_event_id' => $qt_event ) : array() ) + ( $doa_event > 0 ? array( 'doa_event_id' => $doa_event ) : array() ) + ( $checkin_ev > 0 ? array( 'checkin_event_id' => $checkin_ev ) : array() ) + ( $reused ? array( 'reused' => true ) : array() );
		}

		if ( $saved ) {
			Splits::forget( array_column( $result['created'], 'line_id' ) ); // A plan is an intent: once the line is a stay it is done.
		}

		if ( $result['created'] ) {
			$fields = isset( $opts['status'] ) && false === $opts['status'] ? array() : array( 'status' => 'received' );
			if ( ! Replay::is_date( $order['received_date'] ?? null ) ) {
				$fields['received_date'] = $date;
			}
			if ( $fields ) {
				$store->update_order_fields( (int) $order['id'], $fields );
			}
			if ( isset( $fields['status'] ) && $stay_ids && method_exists( $store, 'events' ) ) {
				// Lines put in on the phone before this check-in (Unpack, 0.46.36): their groups take the
				// landed cost of the order as it now stands, as when the last line goes in through a bag.
				Unpack_Bag::refresh_landed( $store, (int) $order['id'], $today, $settings );
			}
			Early_Qt_Order::settle( $store, (int) $order['id'], $today, $settings, 'import' !== (string) ( $base['source'] ?? '' ) ); // Its last fish to count: its QT record is not read any more (also one that was stopped). Every check-in but the import's runs under the lock.
		}

		return $result;
	}

	/**
	 * The groups of a check-in that came in with no live fish — every fish
	 * dead on arrival (pure, 0.46.38.1). Such a group gets no QT start, so
	 * the result says why its QT start count is smaller.
	 *
	 * @param array[] $created check_in()['created'] rows (qty, doa, splits).
	 * @return int
	 */
	public static function no_live_groups( array $created ) {
		$n = 0;
		foreach ( $created as $row ) {
			if ( (int) ( $row['qty'] ?? 0 ) <= (int) ( $row['doa'] ?? 0 ) ) {
				$n += 1 + count( (array) ( $row['splits'] ?? array() ) );
			}
		}
		return $n;
	}

	/**
	 * The check-in result in one line.
	 *
	 * @param array $result check_in().
	 * @return string
	 */
	public static function check_in_message( array $result ) {
		// Groups, counted as the QT start sentence counts them: a split line makes one more group per
		// further tank (0.46.37: "29 groups checked in … for these 30 groups" counted lines first).
		$n = 0;
		foreach ( (array) $result['created'] as $row ) {
			$n += 1 + count( (array) ( $row['splits'] ?? array() ) );
		}
		$tanks = array();
		foreach ( (array) $result['created'] as $row ) {
			$tanks[ (int) $row['tank'] ] = true;
		}
		$tanks = array_keys( $tanks );
		sort( $tanks );

		if ( ! $result['created'] && ! empty( $result['held'] ) ) {
			$text = __( 'Nothing was checked in.', 'fishotel-misc-plugin' ); // Tie::held_text() says why.
		} elseif ( ! $result['created'] ) {
			$text = __( 'Nothing to check in: every line with fish was already checked in.', 'fishotel-misc-plugin' );
		} else {
			/* translators: 1: stays created, 2: tank numbers */
			$text = sprintf( _n( '%1$d group checked in to Tank %2$s.', '%1$d groups checked in to Tank %2$s.', $n, 'fishotel-misc-plugin' ), $n, implode( ', ', $tanks ) );

			$split_lines = 0;
			$more        = array();
			foreach ( (array) $result['created'] as $row ) {
				if ( ! empty( $row['splits'] ) ) {
					$split_lines++;
					foreach ( (array) $row['splits'] as $made ) {
						$more[ (int) $made['tank'] ] = true;
					}
				}
			}
			if ( $split_lines > 0 ) {
				$more = array_keys( $more );
				sort( $more );
				/* translators: 1: lines split, 2: tank numbers */
				$text .= ' ' . sprintf( _n( '%1$d line split on into Tank %2$s.', '%1$d lines split on into Tank %2$s.', $split_lines, 'fishotel-misc-plugin' ), $split_lines, implode( ', ', $more ) );
			}
		}
		$qt_groups = 0;
		foreach ( (array) $result['created'] as $row ) {
			$qt_groups += ! empty( $row['qt_event_id'] ) ? 1 + count( (array) ( $row['splits'] ?? array() ) ) : 0;
		}
		if ( $qt_groups > 0 && '' !== (string) ( $result['qt_start'] ?? '' ) ) {
			// Start QT late: "QT starts Mon 12-14-26 for these 6 groups."
			$text .= ' ' . Qt_Start::checkin_sentence( (string) $result['qt_start'], $qt_groups, (string) ( $result['today'] ?? $result['qt_start'] ) );
			// Why the two numbers differ (0.46.38.1: "50 groups checked in … for these 45 groups"): a group with
			// no live fish — every fish dead on arrival — gets no QT start.
			$dead = self::no_live_groups( (array) $result['created'] );
			if ( $dead > 0 && $qt_groups < $n ) {
				/* translators: %d: groups */
				$text .= ' ' . sprintf( _n( '%d group came in with no live fish (all dead on arrival), so it has no QT start.', '%d groups came in with no live fish (all dead on arrival), so they have no QT start.', $dead, 'fishotel-misc-plugin' ), $dead );
			}
		}
		if ( (int) $result['skipped'] > 0 ) {
			/* translators: %d: lines skipped */
			$text .= ' ' . sprintf( _n( '%d line skipped (already checked in, or nothing received).', '%d lines skipped (already checked in, or nothing received).', (int) $result['skipped'], 'fishotel-misc-plugin' ), (int) $result['skipped'] );
		}
		foreach ( (array) $result['created'] as $row ) {
			if ( '' !== (string) ( $row['stock'] ?? '' ) ) {
				// Fish dead on arrival and the shop's stock (Loss_Stock).
				$text .= ' ' . Loss_Stock::sentence( (string) $row['species'] . ': ' . (string) $row['stock'] );
			}
		}
		if ( ! empty( $result['errors'] ) ) {
			$text .= ' ' . implode( ' ', array_map( 'strval', (array) $result['errors'] ) );
		}
		return $text;
	}

	/* ============================================================== */
	/*  References                                                     */
	/* ============================================================== */

	/**
	 * The next free "YYYY-N" reference for a year (N = the highest used
	 * + 1, from 1).
	 *
	 * @param string[] $refs Existing refs.
	 * @param int      $year The year.
	 * @return string
	 */
	public static function next_ref( array $refs, $year ) {
		$year = (int) $year;
		$max  = 0;
		foreach ( $refs as $ref ) {
			if ( 1 === preg_match( '/^' . $year . '-(\d+)$/', trim( (string) $ref ), $m ) ) {
				$max = max( $max, (int) $m[1] );
			}
		}
		return $year . '-' . ( $max + 1 );
	}
}
