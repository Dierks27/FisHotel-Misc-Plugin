<?php
/**
 * Clean Room identify — unknown and mislabeled fish, and the ONE
 * correction that puts a stay and its fish order line right together.
 *
 * Fish come in mislabeled, or with no usable label at all. So:
 *
 *   unknown   a fish order line and a stay can be flagged needs_id
 *             ("needs identifying"). Its name is then "??" followed by an
 *             optional description — "?? small wrasse" (unknown_name()) —
 *             so every screen, toast and export that prints a species
 *             prints the "??" without knowing about the flag. An unknown
 *             fish gets its tank, count, size, percent of a box and landed
 *             cost like any other; only a remembered box share is never
 *             written for it (Box_Shares::eligible()). A name typed with a
 *             leading "??" on the order page, the Stays tab's Edit or the
 *             Front Desk is an unknown fish too; the workbook import never
 *             flags anything.
 *
 *   label     an order line keeps label_name: what the supplier's label or
 *             invoice called the fish. It is set from the line's name the
 *             first time the line is corrected to a different fish, and
 *             never overwritten after that (label_for()). A fish that
 *             arrived unknown had no usable label: the first time it is
 *             identified its "??" name takes the label's place, so a later
 *             correction of that first guess is not read as a mislabel —
 *             such a "??" label is never shown as "arrived labeled" and
 *             never counted (label_shown(), is_mislabeled()). A received
 *             line whose label differs from the fish it turned out to be
 *             is "mislabeled" — the Stats tab counts them per supplier and
 *             per origin.
 *
 *   correct   stay() (from the Stays tab, its Edit and the Front Desk) and
 *             line() (from the order page) take the real fish — picked
 *             from the same search the Arrival sheet uses (fish_from(): a
 *             product, a species-list fish or a typed name) — and its
 *             size, and:
 *               - the stay gets the name, the product link, the size, and
 *                 loses the flag;
 *               - its order line gets the species-list id, the name, the
 *                 scientific name and the size, loses the flag, and keeps
 *                 its old name as label_name;
 *               - the stay gets a note event ("identified: <old> → <new>")
 *                 so the Events tab shows who corrected what and when (a
 *                 change of size alone writes none);
 *               - the remembered box share of the corrected fish is
 *                 written (Box_Shares::remember_line()), the one counted
 *                 under the wrong fish given back.
 *
 *   split     a group that was split has several stays on one order line.
 *             The line follows its stays only when they all agree: while
 *             a sister stay is still a different fish, a correction
 *             changes the stay alone and the line gets a note —
 *             "[part of this line is <fish> — stay #<id>]" — for every
 *             stay that is not what the line says (part_notes()). Once the
 *             last sister is corrected to the same fish the line follows
 *             and the notes go. A correction made on the order line
 *             corrects the line and every stay that still carried the
 *             line's old name (closed ones too) — the one step for a
 *             split group that is all the same fish; a sister already
 *             identified as something else keeps its own.
 *
 *   stale     a page loaded before a fish was corrected elsewhere (the
 *             phone, the Stays tab, another tab) still holds the old fish.
 *             The order page and the Stays tab's Edit post back the token
 *             their row was rendered with (seen()); when it is no longer
 *             the row as stored, that page's copy of the fish is never
 *             written over the correction (keep_corrected()).
 *
 * Nothing here touches $wpdb: stay() and line() take the store they write
 * to (the real Store or the tests' stand-in), like Orders::check_in().
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Identify
 */
class Identify {

	/**
	 * What the name of an unknown fish starts with.
	 *
	 * @var string
	 */
	const MARK = '??';

	/**
	 * The notes of the event a correction writes on a stay: the result is
	 * a known fish, or the fish was marked unknown.
	 */
	const NOTE_IDENTIFIED = 'identified: ';
	const NOTE_UNKNOWN    = 'marked unknown: ';

	/**
	 * The note an order line carries for a stay that is not what the line
	 * says: PART_OPEN + the stay's fish + " — stay #<id>]".
	 *
	 * @var string
	 */
	const PART_OPEN = '[part of this line is ';

	const MAX_NAME = 120;

	/* ============================================================== */
	/*  Names                                                          */
	/* ============================================================== */

	/**
	 * The name of an unknown fish: "??", or "?? " + a description. A mark
	 * that is already there is not doubled.
	 *
	 * @param mixed $description What it looks like ("small wrasse"), or nothing.
	 * @return string
	 */
	public static function unknown_name( $description = '' ) {
		$text = is_scalar( $description ) && ! is_bool( $description ) ? (string) $description : '';
		$text = trim( (string) preg_replace( '/\s+/', ' ', $text ) );
		$text = trim( ltrim( $text, '? ' ) );

		return (string) substr( '' === $text ? self::MARK : self::MARK . ' ' . $text, 0, self::MAX_NAME );
	}

	/**
	 * Whether a name is the placeholder of an unknown fish (it starts
	 * with "??").
	 *
	 * @param mixed $name A name.
	 * @return bool
	 */
	public static function is_unknown_name( $name ) {
		return is_scalar( $name ) && 0 === strpos( ltrim( (string) $name ), self::MARK );
	}

	/**
	 * Whether two names are the same fish: case and spacing aside.
	 *
	 * @param mixed $a One name.
	 * @param mixed $b The other.
	 * @return bool
	 */
	public static function same_fish( $a, $b ) {
		return Species::key( (string) $a ) === Species::key( (string) $b );
	}

	/**
	 * Whether a stay or a line is this fish: the same name, and as unknown.
	 *
	 * @param array $row  species, needs_id.
	 * @param array $fish name, unknown.
	 * @return bool
	 */
	public static function is( array $row, array $fish ) {
		return self::same_fish( $row['species'] ?? '', $fish['name'] ?? '' ) && ! empty( $row['needs_id'] ) === ! empty( $fish['unknown'] );
	}

	/**
	 * Flag the lines of an order form whose name was typed with a leading
	 * "??" (pure): such a line is an unknown fish even when the box was
	 * not ticked, and an unknown fish is no species-list fish. Not used by
	 * the workbook import — an imported line is never flagged.
	 *
	 * @param array[] $lines Clean lines (Orders::normalize_lines()).
	 * @return array[]
	 */
	public static function flag_lines( array $lines ) {
		foreach ( $lines as $index => $line ) {
			if ( ! is_array( $line ) || ( empty( $line['needs_id'] ) && ! self::is_unknown_name( $line['species'] ?? '' ) ) ) {
				continue;
			}
			$lines[ $index ]['needs_id']   = true;
			$lines[ $index ]['species']    = self::unknown_name( $line['species'] ?? '' );
			$lines[ $index ]['species_id'] = null;
		}
		return $lines;
	}

	/* ============================================================== */
	/*  The label                                                      */
	/* ============================================================== */

	/**
	 * The label_name a correction gives a line (pure): its old name, the
	 * first time it is corrected to a different fish. A fish that arrived
	 * unknown had no usable label: the first time it is identified, its
	 * "??" name is kept in the label's place — so correcting that first
	 * guess later does not make the guess "what the label said". Null =
	 * leave the column alone — the line has one already (never
	 * overwritten), it has no name, an unknown fish is only described
	 * again, or the new name is the same fish.
	 *
	 * @param array  $line     The line before the correction (species, needs_id, label_name).
	 * @param string $new_name The corrected name.
	 * @return string|null
	 */
	public static function label_for( array $line, $new_name ) {
		if ( isset( $line['label_name'] ) && '' !== trim( (string) $line['label_name'] ) ) {
			return null;
		}
		$old = trim( (string) ( $line['species'] ?? '' ) );
		if ( '' === $old ) {
			return null;
		}
		if ( ! empty( $line['needs_id'] ) || self::is_unknown_name( $old ) ) {
			return self::is_unknown_name( $new_name ) ? null : self::unknown_name( $old );
		}
		if ( self::same_fish( $old, $new_name ) ) {
			return null;
		}
		return (string) substr( $old, 0, self::MAX_NAME );
	}

	/**
	 * What a line's label said, to show or export as such (pure): its
	 * label_name — '' when it has none, or when it is the "??" name of a
	 * fish that arrived unknown (no label said that).
	 *
	 * @param array $line label_name.
	 * @return string
	 */
	public static function label_shown( array $line ) {
		$label = isset( $line['label_name'] ) ? trim( (string) $line['label_name'] ) : '';
		return self::is_unknown_name( $label ) ? '' : $label;
	}

	/**
	 * Whether a line was mislabeled (pure): it has a label, the fish is
	 * identified, and the label names a different fish. A fish that
	 * arrived unknown (a "??" label) was never mislabeled.
	 *
	 * @param array $line species, needs_id, label_name.
	 * @return bool
	 */
	public static function is_mislabeled( array $line ) {
		$label = self::label_shown( $line );
		return '' !== $label && empty( $line['needs_id'] ) && ! self::same_fish( $label, $line['species'] ?? '' );
	}

	/**
	 * A line's notes with one "[part of this line is … — stay #N]" per
	 * stay that is not what the line says (pure): the older ones are
	 * dropped first, so the notes always describe the stays as they are.
	 *
	 * @param string  $notes   The line's notes.
	 * @param string  $name    The line's fish.
	 * @param bool    $unknown Whether the line still needs identifying.
	 * @param array[] $stays   Every stay of the line (id, species, needs_id).
	 * @return string
	 */
	public static function part_notes( $notes, $name, $unknown, array $stays ) {
		$kept  = preg_replace( '/\s*' . preg_quote( self::PART_OPEN, '/' ) . '[^\]]*\]/', '', (string) $notes );
		$base  = trim( null === $kept ? (string) $notes : $kept );
		$marks = array();
		$fish  = array(
			'name'    => (string) $name,
			'unknown' => (bool) $unknown,
		);
		foreach ( $stays as $stay ) {
			if ( ! is_array( $stay ) || self::is( $stay, $fish ) ) {
				continue;
			}
			$marks[] = self::PART_OPEN . str_replace( array( '[', ']' ), array( '(', ')' ), (string) ( $stay['species'] ?? '' ) ) . ' — stay #' . (int) ( $stay['id'] ?? 0 ) . ']';
		}
		return trim( $base . ( $marks ? ' ' . implode( ' ', $marks ) : '' ) );
	}

	/* ============================================================== */
	/*  The fish a correction names                                    */
	/* ============================================================== */

	/**
	 * The fish a form picked — the same choice the Arrival sheet offers: a
	 * product, a species-list fish, a typed name, or "Unknown fish (??)"
	 * with an optional description — and its size. A product that does not
	 * exist is dropped (never assumed); a species-list fish is found by
	 * its product, else by its name, and brings its id, its scientific
	 * name and, when no product was picked, its spelling and its product
	 * link. A name that is the fish the row already is — typed again, not
	 * picked from the list — keeps the product the row is linked to. A
	 * size is one of the standard sizes, the row's own stored size, or
	 * none; a payload without a `size` leaves the size as it is.
	 *
	 * @param object $store    Store (or stand-in) with product_title(), species_by_product(), species_by_name().
	 * @param array  $raw      Unslashed payload: species, product_id, unknown, size.
	 * @param array  $settings Settings (for the standard sizes).
	 * @param array  $current  The stay or the line being corrected (species, product_id, size_slug, size_label).
	 * @return array name, unknown, product_id, species_id, sci_name (record_sci()), size_slug, size_label
	 *               (+ sci_box, sci_typed, sci_pick, sci_names when the payload has a Sci name box; sci_sent_off) — or error.
	 */
	public static function fish_from( $store, array $raw, array $settings, array $current = array() ) {
		$name       = isset( $raw['species'] ) && is_scalar( $raw['species'] ) && ! is_bool( $raw['species'] ) ? sanitize_text_field( (string) preg_replace( '/\s+/', ' ', (string) $raw['species'] ) ) : '';
		$name       = wp_specialchars_decode( (string) substr( $name, 0, self::MAX_NAME ) ); // "Goby <1in" keeps its "<", as an order line does.
		$unknown    = isset( $raw['unknown'] ) && is_scalar( $raw['unknown'] ) && ! in_array( strtolower( trim( (string) $raw['unknown'] ) ), array( '', '0', 'false', 'no' ), true );
		$product_id = isset( $raw['product_id'] ) && is_scalar( $raw['product_id'] ) && is_numeric( $raw['product_id'] ) ? max( 0, (int) $raw['product_id'] ) : 0;
		$names      = array();

		if ( $unknown || self::is_unknown_name( $name ) ) {
			$fish = array(
				'name'       => self::unknown_name( $name ),
				'unknown'    => true,
				'product_id' => null,
				'species_id' => null,
				'sci_name'   => '',
			);
		} else {
			if ( $product_id > 0 ) {
				$title = (string) $store->product_title( $product_id );
				if ( '' === $title ) {
					$product_id = 0; // Never assume a product exists.
				} elseif ( '' === $name ) {
					$name = $title;
				}
			}
			if ( '' === $name ) {
				return array( 'error' => __( 'Which fish? Type or pick a species.', 'fishotel-misc-plugin' ) );
			}
			$row = null;
			if ( $product_id > 0 && method_exists( $store, 'species_by_product' ) ) {
				$row = $store->species_by_product( $product_id );
			}
			if ( ! $row && method_exists( $store, 'species_by_name' ) ) {
				$row = $store->species_by_name( $name );
				if ( $row && $product_id <= 0 && '' !== trim( (string) $row['name'] ) ) {
					$name = (string) $row['name']; // Typed any which way: the species list's spelling.
				}
			}
			if ( $row && $product_id <= 0 && ! empty( $row['product_id'] ) && '' !== (string) $store->product_title( (int) $row['product_id'] ) ) {
				$product_id = (int) $row['product_id'];
			}
			// The same fish typed again (to set its size, say) keeps the product it is linked to.
			if ( $product_id <= 0 && ! empty( $current['product_id'] ) && self::same_fish( $current['species'] ?? '', $name ) && '' !== (string) $store->product_title( (int) $current['product_id'] ) ) {
				$product_id = (int) $current['product_id'];
			}
			$fish = array(
				'name'       => $name,
				'unknown'    => false,
				'product_id' => $product_id > 0 ? $product_id : null,
				'species_id' => $row ? (int) $row['id'] : null,
				'sci_name'   => self::record_sci( $store, $row, $product_id ),
			);
			$names = self::record_names( $store, $row, $product_id );
		}

		// The panel's Sci name box (0.46.38.1): what it held at Save, whether the owner typed it
		// (or pressed "Use it") — else it only showed what the site works out — and "none".
		if ( array_key_exists( 'sci_name', $raw ) ) {
			$fish['sci_box']   = self::clean_sci( $raw['sci_name'] );
			$fish['sci_names'] = $names; // The names on record a picked fish's box may hold (record_names()).
			$fish['sci_typed'] = self::flag( $raw['sci_typed'] ?? '' );
			$fish['sci_pick']  = self::flag( $raw['sci_pick'] ?? '' ); // The fish was picked from the list, not typed.
		}
		if ( self::flag( $raw['sci_sent_off'] ?? '' ) ) {
			$fish['sci_sent_off'] = true;
		}

		if ( array_key_exists( 'size', $raw ) ) {
			// The slug as posted (a term slug may hold percent-encoded characters): it is
			// only ever compared with the list's own slugs.
			$slug   = is_scalar( $raw['size'] ) && ! is_bool( $raw['size'] ) ? trim( (string) $raw['size'] ) : $raw['size'];
			$picked = Sizes::pick( $slug, is_string( $slug ) && '' !== $slug ? Sizes::standard( $store, $settings )['sizes'] : array(), $current );
			if ( ! $picked['ok'] ) {
				return array( 'error' => __( 'That size is not in the list of sizes (Settings → Sizes). Pick one, or none.', 'fishotel-misc-plugin' ) );
			}
			$fish['size_slug']  = $picked['slug'];
			$fish['size_label'] = $picked['label'];
		} else {
			$fish['size_slug']  = isset( $current['size_slug'] ) && '' !== (string) $current['size_slug'] ? (string) $current['size_slug'] : null;
			$fish['size_label'] = null !== $fish['size_slug'] && isset( $current['size_label'] ) ? (string) $current['size_label'] : null;
		}

		return $fish;
	}

	/**
	 * The scientific name the site has on record for a fish (0.46.38.1),
	 * the one the fish search shows beside it (Species::merge_candidates(),
	 * Store::fold_species_rows()): the product's own ("_fh_scientific_name")
	 * first, else the species list's. '' when a record exists but names
	 * none; null when the fish is on no record at all (no species-list
	 * row, no product).
	 *
	 * @param object     $store      Store (or stand-in); product_sci() when it has one.
	 * @param array|null $row        The species-list row, or null.
	 * @param int        $product_id The product, or 0.
	 * @return string|null
	 */
	public static function record_sci( $store, $row, $product_id ) {
		$names = self::record_names( $store, $row, $product_id );
		if ( $names ) {
			return $names[0];
		}
		return $row || (int) $product_id > 0 ? '' : null;
	}

	/**
	 * Every scientific name the site has on record for a fish, the one the
	 * search shows first (record_sci()): the product's own, then the
	 * species list's when it differs. A species-list row the search shows
	 * on its own (its product's title did not match) shows the row's name:
	 * a picked fish's box may hold either, and either is stored as shown —
	 * never a name that is on no record.
	 *
	 * @param object     $store      Store (or stand-in).
	 * @param array|null $row        The species-list row, or null.
	 * @param int        $product_id The product, or 0.
	 * @return string[]
	 */
	public static function record_names( $store, $row, $product_id ) {
		$pid    = (int) $product_id > 0 ? (int) $product_id : ( $row ? (int) ( $row['product_id'] ?? 0 ) : 0 );
		$own    = $pid > 0 && method_exists( $store, 'product_sci' ) ? self::clean_sci( $store->product_sci( $pid ) ) : '';
		$listed = $row ? self::clean_sci( $row['sci_name'] ?? '' ) : '';
		$out    = array();
		foreach ( array( $own, $listed ) as $name ) {
			if ( '' !== $name && ! in_array( $name, $out, true ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * A scientific name as typed, cleaned (pure): one line, single spaces,
	 * at most 120 characters, no tags.
	 *
	 * @param mixed $text Posted.
	 * @return string
	 */
	public static function clean_sci( $text ) {
		if ( ! is_scalar( $text ) || is_bool( $text ) ) {
			return '';
		}
		$text = sanitize_text_field( (string) preg_replace( '/\s+/', ' ', (string) $text ) );
		$text = wp_specialchars_decode( $text );
		return trim( (string) ( function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX_NAME, 'UTF-8' ) : substr( $text, 0, self::MAX_NAME ) ) ); // Whole letters: a cut mid-letter is refused by the database.
	}

	/**
	 * A posted yes / no (pure).
	 *
	 * @param mixed $value Posted.
	 * @return bool
	 */
	private static function flag( $value ) {
		return is_scalar( $value ) && ! is_bool( $value ) ? ! in_array( strtolower( trim( (string) $value ) ), array( '', '0', 'false', 'no' ), true ) : true === $value;
	}

	/**
	 * What a correction writes about a line's scientific name (pure,
	 * 0.46.38.1) — the columns sci_name, sci_sent_as, sci_sent_off, only
	 * those that change:
	 *
	 *   - a fish that is still unknown (??): no scientific name (as before);
	 *   - with the panel's Sci name box: what the owner typed there (or put
	 *     there with "Use it") is stored as typed; else the same fish typed
	 *     again (to set its size, say) changes nothing; else a fish picked
	 *     from the list, or another fish, on
	 *     record gets its record's name (record_sci() — the site works it
	 *     out itself, a posted name is never trusted for a picked fish);
	 *     else (a fish on no record) none;
	 *   - without the box (the phone, an older page): the record's name,
	 *     else none for another fish, else nothing changes — as before;
	 *     except a split group that was another fish corrected back to its
	 *     line's fish (sci_keep, set by stay()): the line's own name stays.
	 *
	 * The name a line had the first time it is left empty is kept as
	 * sci_sent_as ("sent as") and never overwritten; "none" (sci_sent_off)
	 * only hides the note.
	 *
	 * @param array $line The line before (species, sci_name, sci_sent_as, sci_sent_off).
	 * @param array $fish fish_from().
	 * @return array
	 */
	public static function sci_fields( array $line, array $fish ) {
		$same   = empty( $fish['unknown'] ) && empty( $line['needs_id'] ) && self::same_fish( $line['species'] ?? '', $fish['name'] ?? '' );
		$record = isset( $fish['sci_name'] ) ? $fish['sci_name'] : null;
		if ( ! empty( $fish['unknown'] ) ) {
			$new = '';
		} elseif ( $same && ! empty( $fish['sci_keep'] ) ) {
			$new = null; // A split group corrected back to its line's fish (stay()): the line's own Sci name stays.
		} elseif ( array_key_exists( 'sci_box', $fish ) ) {
			if ( ! empty( $fish['sci_typed'] ) ) {
				$new = self::clean_sci( $fish['sci_box'] );
			} elseif ( $same && empty( $fish['sci_pick'] ) ) {
				$new = null;
			} elseif ( ! empty( $fish['sci_pick'] ) && in_array( self::clean_sci( $fish['sci_box'] ), (array) ( $fish['sci_names'] ?? array() ), true ) ) {
				$new = self::clean_sci( $fish['sci_box'] ); // The name the list showed, when it is one on record.
			} else {
				$new = null !== $record ? self::clean_sci( $record ) : '';
			}
		} elseif ( null !== $record ) {
			$new = self::clean_sci( $record );
		} else {
			$new = $same ? null : '';
		}
		return self::sent_fields( $line, $new, ! empty( $fish['sci_sent_off'] ) );
	}

	/**
	 * The scientific name a line will have and what is kept of the old one
	 * (pure): $new null = unchanged. The old name goes into sci_sent_as the
	 * first time it is left empty; $off hides the note.
	 *
	 * @param array       $line The line before.
	 * @param string|null $new  The new scientific name, or null.
	 * @param bool        $off  "none" pressed.
	 * @return array
	 */
	public static function sent_fields( array $line, $new, $off = false ) {
		$out  = array();
		$old  = self::clean_sci( $line['sci_name'] ?? '' );
		$sent = self::clean_sci( $line['sci_sent_as'] ?? '' );
		if ( null !== $new ) {
			$out['sci_name'] = (string) $new;
			if ( '' === $new && '' !== $old && '' === $sent ) {
				$out['sci_sent_as'] = $old; // Kept, never lost: "sent as".
			}
		}
		if ( $off && ( '' !== $sent || isset( $out['sci_sent_as'] ) ) && empty( $line['sci_sent_off'] ) ) {
			$out['sci_sent_off'] = 1;
		}
		return $out;
	}

	/**
	 * The fields of sci_fields() that really change the line (pure).
	 *
	 * @param array $line   The line.
	 * @param array $fields sci_fields().
	 * @return array
	 */
	public static function sci_changes( array $line, array $fields ) {
		$out = array();
		foreach ( $fields as $key => $value ) {
			$was = $line[ $key ] ?? null;
			if ( 'sci_sent_off' === $key ? (int) $was !== (int) $value : self::clean_sci( $was ) !== self::clean_sci( $value ) ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * The "sent as" note a line shows under its empty Sci name (pure): the
	 * scientific name it had before a correction left it empty, while it is
	 * still empty and the owner has not said "none". '' = no note. A line
	 * whose name was blanked before 0.46.38.1 has no such name: nothing is
	 * shown, nothing invented.
	 *
	 * @param array $line sci_name, sci_sent_as, sci_sent_off, needs_id, species.
	 * @return string
	 */
	public static function sent_as( array $line ) {
		if ( ! empty( $line['needs_id'] ) || '' === trim( (string) ( $line['species'] ?? '' ) ) || '' !== self::clean_sci( $line['sci_name'] ?? '' ) || ! empty( $line['sci_sent_off'] ) ) {
			return '';
		}
		return self::clean_sci( $line['sci_sent_as'] ?? '' );
	}

	/**
	 * A group's scientific name, from its fish order line (pure; a group
	 * keeps none of its own): sci (the line's), sent (sent_as() of the
	 * line), box (whether a correction of the group can write one: only a
	 * group checked in from a line that still names the group's fish — a
	 * split group corrected to another fish has no box and no note, and
	 * stay() never writes its line's Sci name).
	 *
	 * @param array $stay A hydrated stay (order_line_id, species, needs_id, line_species,
	 *                    line_needs_id, line_sci_name, line_sci_sent_as, line_sci_sent_off).
	 * @return array{sci: string, sent: string, box: bool}
	 */
	public static function stay_sci( array $stay ) {
		$box = (int) ( $stay['order_line_id'] ?? 0 ) > 0;
		if ( $box && isset( $stay['line_species'] ) && null !== $stay['line_species'] ) {
			$box = self::is(
				array(
					'species'  => $stay['line_species'],
					'needs_id' => $stay['line_needs_id'] ?? 0,
				),
				array(
					'name'    => $stay['species'] ?? '',
					'unknown' => ! empty( $stay['needs_id'] ),
				)
			);
		}
		$sci = $box ? self::clean_sci( $stay['line_sci_name'] ?? '' ) : '';
		return array(
			'sci'  => $sci,
			'sent' => $box ? self::sent_as(
				array(
					'species'      => $stay['species'] ?? '',
					'needs_id'     => $stay['needs_id'] ?? 0,
					'sci_name'     => $sci,
					'sci_sent_as'  => $stay['line_sci_sent_as'] ?? '',
					'sci_sent_off' => $stay['line_sci_sent_off'] ?? 0,
				)
			) : '',
			'box'  => $box,
		);
	}

	/**
	 * The fish of the OTHER groups of this group's line (pure, 0.46.38.1),
	 * for the "Correct fish…" panel's Sci name box: corrected to a fish
	 * that is not the line's, the line follows (and stores the box) only
	 * when every other group is already that fish (stay()); else the group
	 * changes alone, keeps no Sci name of its own, and the panel hides the
	 * box. A group without a box (stay_sci()) gets none: its panel has no
	 * box to hide. An unknown group is its "??" name, never a fish typed.
	 *
	 * @param array   $stay   A hydrated stay (as stay_sci()).
	 * @param array[] $groups Every group of its line (Store::line_groups(): id, species, needs_id).
	 * @return string[]
	 */
	public static function stay_others( array $stay, array $groups ) {
		if ( ! self::stay_sci( $stay )['box'] ) {
			return array();
		}
		$out = array();
		foreach ( $groups as $other ) {
			if ( (int) ( $other['id'] ?? 0 ) === (int) ( $stay['id'] ?? 0 ) ) {
				continue;
			}
			$name  = (string) ( $other['species'] ?? '' );
			$out[] = ! empty( $other['needs_id'] ) && ! self::is_unknown_name( $name ) ? '?? ' . $name : $name;
		}
		return $out;
	}

	/**
	 * The lines of an order whose scientific name is to be looked up
	 * (pure): a fish, no Sci name, and a "sent as" note (sent_as()).
	 *
	 * @param array[] $lines The order's lines.
	 * @return int[] Their ids, in the order's order.
	 */
	public static function sci_to_look_up( array $lines ) {
		$out = array();
		foreach ( $lines as $line ) {
			if ( is_array( $line ) && (int) ( $line['id'] ?? 0 ) > 0 && '' !== self::sent_as( $line ) ) {
				$out[] = (int) $line['id'];
			}
		}
		return $out;
	}

	/**
	 * The fish an order line names, as fish_from() gives one — for a line
	 * that became a stay and was changed in the order editor's grid.
	 *
	 * @param object $store Store (or stand-in) with species(), species_by_name(), product_title().
	 * @param array  $line  The line as saved (species, species_id, sci_name, needs_id, size_slug, size_label).
	 * @return array fish_from().
	 */
	public static function fish_of_line( $store, array $line ) {
		$unknown = ! empty( $line['needs_id'] );
		$row     = null;
		if ( ! $unknown ) {
			if ( (int) ( $line['species_id'] ?? 0 ) > 0 && method_exists( $store, 'species' ) ) {
				$row = $store->species( (int) $line['species_id'] );
			}
			if ( ! $row && method_exists( $store, 'species_by_name' ) ) {
				$row = $store->species_by_name( (string) ( $line['species'] ?? '' ) );
			}
		}
		$product_id = $row && ! empty( $row['product_id'] ) && '' !== (string) $store->product_title( (int) $row['product_id'] ) ? (int) $row['product_id'] : null;
		$size       = isset( $line['size_slug'] ) && '' !== (string) $line['size_slug'] ? (string) $line['size_slug'] : null;

		return array(
			'name'       => (string) ( $line['species'] ?? '' ),
			'unknown'    => $unknown,
			'product_id' => $product_id,
			'species_id' => $row ? (int) $row['id'] : null,
			'sci_name'   => (string) ( $line['sci_name'] ?? '' ),
			'size_slug'  => $size,
			'size_label' => null !== $size && isset( $line['size_label'] ) ? (string) $line['size_label'] : null,
		);
	}

	/**
	 * What a screen showed of a row's fish, as one token (pure): the name
	 * (spacing aside), the "??" flag, the size and — on a stay — the
	 * product link. The order page (per line) and the Stays tab's Edit
	 * post it back as "seen".
	 *
	 * @param array $row A line or a stay: species, needs_id, size_slug, product_id.
	 * @return string 32 hex.
	 */
	public static function seen( array $row ) {
		$name = trim( (string) preg_replace( '/\s+/', ' ', (string) ( $row['species'] ?? '' ) ) );
		return md5( $name . '|' . ( ! empty( $row['needs_id'] ) ? '1' : '0' ) . '|' . (string) ( $row['size_slug'] ?? '' ) . '|' . (int) ( $row['product_id'] ?? 0 ) );
	}

	/**
	 * Whether a posted "seen" token says the page was loaded before the
	 * row's fish changed (pure). No token — an older page, a test, the
	 * importer — is never stale.
	 *
	 * @param mixed $seen The posted token.
	 * @param array $row  The line or the stay as stored.
	 * @return bool
	 */
	public static function is_stale( $seen, array $row ) {
		return is_string( $seen ) && '' !== $seen && self::seen( $row ) !== $seen;
	}

	/**
	 * The lines of an order form with the fish of every stale row put
	 * back (pure). A row is stale when the token it was rendered with is
	 * no longer the line as stored: the fish was corrected elsewhere after
	 * the page was loaded — the phone, the Stays tab, another tab — and
	 * what the form posts for it is the old fish. Such a line keeps its
	 * stored name, species-list id, scientific name, flag and size; a row
	 * that posts no token, or the fish the line already is, is taken as
	 * typed.
	 *
	 * @param array[]  $lines  Clean lines (Orders::normalize_lines(), flag_lines()).
	 * @param string[] $seen   Line id → the posted token.
	 * @param array[]  $before Line id → the line as stored.
	 * @param array    $kept   Filled: line id → array( species: the stored name, typed: whether the
	 *                         form had changed the fish itself — a change that is not saved ).
	 * @return array[]
	 */
	public static function keep_corrected( array $lines, array $seen, array $before, array &$kept ) {
		foreach ( $lines as $index => $line ) {
			$id = is_array( $line ) ? (int) ( $line['id'] ?? 0 ) : 0;
			if ( $id <= 0 || ! isset( $before[ $id ], $seen[ $id ] ) || ! self::is_stale( $seen[ $id ], $before[ $id ] ) ) {
				continue;
			}
			$posted = self::seen( $line );
			if ( self::seen( $before[ $id ] ) === $posted ) {
				continue; // Typed to the very fish the line is now.
			}
			$kept[ $id ] = array(
				'species' => (string) ( $before[ $id ]['species'] ?? '' ),
				'typed'   => $posted !== $seen[ $id ],
			);
			foreach ( array( 'species', 'species_id', 'sci_name', 'needs_id', 'size_slug', 'size_label' ) as $key ) {
				$lines[ $index ][ $key ] = isset( $before[ $id ][ $key ] ) ? $before[ $id ][ $key ] : null;
			}
		}
		return $lines;
	}

	/**
	 * Whether the fish of a line changed between two of its states (pure):
	 * the name as written, the flag, or the size.
	 *
	 * @param array $before The line as it was.
	 * @param array $after  The line as it is.
	 * @return bool
	 */
	public static function line_differs( array $before, array $after ) {
		return trim( (string) ( $before['species'] ?? '' ) ) !== trim( (string) ( $after['species'] ?? '' ) )
			|| ! empty( $before['needs_id'] ) !== ! empty( $after['needs_id'] )
			|| (string) ( $before['size_slug'] ?? '' ) !== (string) ( $after['size_slug'] ?? '' );
	}

	/* ============================================================== */
	/*  The correction                                                 */
	/* ============================================================== */

	/**
	 * Correct the fish of ONE stay — and its order line with it, when
	 * every stay of that line is the same fish afterwards (a stay without
	 * a line, or split off a line whose other stays are something else,
	 * changes alone; the line then gets its "part of this line" note).
	 * Needs the store's update_stay_fields(), record_event(), order(),
	 * stays_for_line(), update_line_fields() and the box-share methods.
	 *
	 * @param object $store Store or stand-in.
	 * @param array  $stay  The hydrated stay.
	 * @param array  $fish  fish_from().
	 * @param array  $ctx   today, settings, actor_id, source.
	 * @return array ok, changed (false = nothing was different: no write, no event, no message), error,
	 *               message, event_ids, stays, line ('' | followed | part), line_id, label.
	 */
	public static function stay( $store, array $stay, array $fish, array $ctx ) {
		$out     = self::result();
		$stay_id = (int) ( $stay['id'] ?? 0 );
		$renamed = (string) ( $stay['species'] ?? '' ) !== (string) $fish['name'] || ! empty( $stay['needs_id'] ) !== ! empty( $fish['unknown'] );
		$resized = (string) ( $stay['size_slug'] ?? '' ) !== (string) ( $fish['size_slug'] ?? '' );
		$linked  = (int) ( $stay['product_id'] ?? 0 ) !== (int) ( $fish['product_id'] ?? 0 );

		if ( ! $renamed && ! $resized && ! $linked ) {
			// The fish is as it was; the panel's Sci name box may still have changed its line's (0.46.38.1).
			// Only while the line still names this fish: a split group that is another fish now
			// leaves its line's (the other fish's) Sci name alone, as it leaves its name.
			$found = self::line_of( $store, $stay );
			$sci   = $found && self::is( $found[1], $fish ) ? self::sci_changes( $found[1], self::sci_fields( $found[1], $fish ) ) : array();
			if ( $sci && $store->update_line_fields( (int) $found[1]['id'], $sci ) ) {
				$out['changed'] = true;
				$out['line_id'] = (int) $found[1]['id'];
				$out['message'] = __( 'Sci name saved', 'fishotel-misc-plugin' );
			}
			return $out; // Nothing else changed: no event.
		}

		if ( ! $store->update_stay_fields( $stay_id, self::stay_fields( $fish, true ) ) ) {
			return self::failed( $out, __( 'The fish could not be saved.', 'fishotel-misc-plugin' ) );
		}
		$out['changed'] = true;
		$out['stays'][] = $stay_id;
		if ( $renamed ) {
			$out['event_ids'] = array_merge( $out['event_ids'], self::write_event( $store, $stay_id, (string) $stay['species'], $fish, $ctx ) );
		}

		$found = $renamed || $resized ? self::line_of( $store, $stay ) : null;
		if ( $found ) {
			list( $order, $line ) = $found;
			$out['line_id']       = (int) $line['id'];
			$stays                = (array) $store->stays_for_line( (int) $line['id'], (string) ( $ctx['today'] ?? '' ), (array) ( $ctx['settings'] ?? array() ) );
			$agree                = true;
			foreach ( $stays as $other ) {
				if ( ! self::is( $other, $fish ) ) {
					$agree = false;
					break;
				}
			}
			if ( $agree ) {
				// A split group that was another fish, corrected BACK to its line's fish (0.46.38.1): its
				// panel had no Sci name box, so the line keeps its own Sci name — the record's never overwrites it.
				$back         = ! array_key_exists( 'sci_box', $fish ) && self::is( $line, $fish ) && ! self::is(
					$line,
					array(
						'name'    => (string) ( $stay['species'] ?? '' ),
						'unknown' => ! empty( $stay['needs_id'] ),
					)
				);
				$out['line']  = 'followed';
				$out['label'] = self::apply_to_line( $store, $order, $line, $back ? array_merge( $fish, array( 'sci_keep' => true ) ) : $fish, $stays, $ctx );
			} else {
				$out['line'] = 'part';
				$notes       = self::part_notes( (string) ( $line['notes'] ?? '' ), (string) $line['species'], ! empty( $line['needs_id'] ), $stays );
				if ( $notes !== (string) ( $line['notes'] ?? '' ) ) {
					$store->update_line_fields( (int) $line['id'], array( 'notes' => $notes ) );
				}
			}
		}

		$out['message'] = self::message( (string) ( $stay['species'] ?? '' ), $fish, $renamed, $out, false );
		return $out;
	}

	/**
	 * Correct the fish of an order LINE: the line itself, and every stay
	 * of it that still carried the line's old name (a sister stay already
	 * identified as something else keeps its own and stays noted on the
	 * line). A line without a stay — received fish not checked in, or
	 * imported history — is corrected alone.
	 *
	 * @param object $store Store or stand-in.
	 * @param array  $order The line's order (Store::order()).
	 * @param array  $line  The line BEFORE the correction.
	 * @param array  $fish  fish_from() / fish_of_line().
	 * @param array  $ctx   today, settings, actor_id, source.
	 * @return array As stay().
	 */
	public static function line( $store, array $order, array $line, array $fish, array $ctx ) {
		$out     = self::result();
		$line_id = (int) ( $line['id'] ?? 0 );
		$old     = array(
			'name'    => (string) ( $line['species'] ?? '' ),
			'unknown' => ! empty( $line['needs_id'] ),
		);
		$renamed = $old['name'] !== (string) $fish['name'] || $old['unknown'] !== ! empty( $fish['unknown'] );
		$resized = (string) ( $line['size_slug'] ?? '' ) !== (string) ( $fish['size_slug'] ?? '' );
		$listed  = empty( $fish['unknown'] ) && null !== ( $fish['species_id'] ?? null ) && (int) $fish['species_id'] !== (int) ( $line['species_id'] ?? 0 );
		$sci     = self::sci_changes( $line, self::sci_fields( $line, $fish ) ); // The Sci name box alone (0.46.38.1).

		$out['line_id'] = $line_id;
		if ( $line_id <= 0 || ( ! $renamed && ! $resized && ! $listed && ! $sci ) ) {
			return $out; // Nothing changed: no write, no event, no message.
		}

		$today    = (string) ( $ctx['today'] ?? '' );
		$settings = (array) ( $ctx['settings'] ?? array() );
		foreach ( (array) $store->stays_for_line( $line_id, $today, $settings ) as $stay ) {
			if ( ! self::is( $stay, $old ) ) {
				continue; // Already identified as something else: it keeps its own.
			}
			$same_size = (string) ( $stay['size_slug'] ?? '' ) === (string) ( $fish['size_slug'] ?? '' );
			if ( ! $renamed && $same_size ) {
				continue;
			}
			if ( ! $store->update_stay_fields( (int) $stay['id'], self::stay_fields( $fish, $renamed ) ) ) {
				continue;
			}
			$out['stays'][] = (int) $stay['id'];
			if ( $renamed ) {
				$out['event_ids'] = array_merge( $out['event_ids'], self::write_event( $store, (int) $stay['id'], (string) $stay['species'], $fish, $ctx ) );
			}
		}

		$out['changed'] = true;
		$out['line']    = 'followed';
		$out['label']   = self::apply_to_line( $store, $order, $line, $fish, (array) $store->stays_for_line( $line_id, $today, $settings ), $ctx );
		$out['message'] = self::message( $old['name'], $fish, $renamed, $out, true );

		return $out;
	}

	/**
	 * Write the corrected fish on a line: the species-list id, the name,
	 * the scientific name, the size, the flag, the label the first time,
	 * the "part of this line" notes as the stays are now — then the
	 * remembered box share of the line as it is stored.
	 *
	 * @param object  $store Store or stand-in.
	 * @param array   $order The line's order.
	 * @param array   $line  The line before the correction.
	 * @param array   $fish  The fish.
	 * @param array[] $stays Every stay of the line, as they are now.
	 * @param array   $ctx   today.
	 * @return string|null The label_name this correction set (null = none, or the "??" name of a
	 *                     fish that arrived unknown — kept, but nothing a label said).
	 */
	private static function apply_to_line( $store, array $order, array $line, array $fish, array $stays, array $ctx ) {
		$line_id = (int) $line['id'];
		$unknown = ! empty( $fish['unknown'] );
		$same    = self::same_fish( $line['species'] ?? '', $fish['name'] );
		$fields  = array(
			'species'    => (string) $fish['name'],
			'size_slug'  => $fish['size_slug'] ?? null,
			'size_label' => $fish['size_label'] ?? null,
			'needs_id'   => $unknown,
		);
		// The same fish respelled or resized keeps the species-list id it had when none was found.
		if ( $unknown || null !== ( $fish['species_id'] ?? null ) || ! $same ) {
			$fields['species_id'] = $unknown ? null : ( $fish['species_id'] ?? null );
		}
		$fields = array_merge( $fields, self::sci_fields( $line, $fish ) );
		$label = self::label_for( $line, (string) $fish['name'] );
		if ( null !== $label ) {
			$fields['label_name'] = $label;
		}
		$notes = self::part_notes( (string) ( $line['notes'] ?? '' ), (string) $fish['name'], $unknown, $stays );
		if ( $notes !== (string) ( $line['notes'] ?? '' ) ) {
			$fields['notes'] = $notes;
		}
		$store->update_line_fields( $line_id, $fields );

		// The remembered share: counted under the corrected fish, given back by the wrong one
		// (and by a fish that still needs identifying — Box_Shares::eligible()).
		$fresh = $store->order( (int) ( $order['id'] ?? 0 ) );
		foreach ( (array) ( $fresh['lines'] ?? array() ) as $stored ) {
			if ( (int) $stored['id'] === $line_id ) {
				Box_Shares::remember_line( $store, $fresh, $stored, (string) ( $ctx['today'] ?? '' ) );
				break;
			}
		}

		return null !== $label && ! self::is_unknown_name( $label ) ? $label : null;
	}

	/**
	 * The order and the order line a stay was checked in from.
	 *
	 * @param object $store Store or stand-in.
	 * @param array  $stay  Hydrated stay (order_line_id, batch_order_id).
	 * @return array|null array( order, line ).
	 */
	public static function line_of( $store, array $stay ) {
		$line_id  = (int) ( $stay['order_line_id'] ?? 0 );
		$order_id = (int) ( $stay['batch_order_id'] ?? 0 );
		if ( $line_id <= 0 || $order_id <= 0 ) {
			return null;
		}
		$order = $store->order( $order_id );
		foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
			if ( (int) $line['id'] === $line_id ) {
				return array( $order, $line );
			}
		}
		return null;
	}

	/**
	 * The stay columns a fish writes.
	 *
	 * @param array $fish    The fish.
	 * @param bool  $product Whether the product link follows (it does when the fish changed).
	 * @return array
	 */
	private static function stay_fields( array $fish, $product ) {
		$fields = array(
			'species'    => (string) $fish['name'],
			'size_slug'  => $fish['size_slug'] ?? null,
			'size_label' => $fish['size_label'] ?? null,
			'needs_id'   => ! empty( $fish['unknown'] ),
		);
		if ( $product ) {
			$fields['product_id'] = (int) ( $fish['product_id'] ?? 0 );
		}
		return $fields;
	}

	/**
	 * The note of a correction's event (pure): "identified: ?? small
	 * wrasse → Lined Wrasse · 2-3"", or "marked unknown: …" when the
	 * result is a fish that still has to be identified.
	 *
	 * @param string $old_name The stay's name before.
	 * @param array  $fish     The fish.
	 * @return string
	 */
	public static function note( $old_name, array $fish ) {
		$new = (string) $fish['name'] . ( isset( $fish['size_label'] ) && '' !== (string) $fish['size_label'] ? ' · ' . (string) $fish['size_label'] : '' );
		return ( ! empty( $fish['unknown'] ) ? self::NOTE_UNKNOWN : self::NOTE_IDENTIFIED ) . (string) $old_name . ' → ' . $new;
	}

	/**
	 * Whether an event note is a correction's.
	 *
	 * @param string $note An event's note.
	 * @return bool
	 */
	public static function is_note( $note ) {
		return 0 === strpos( (string) $note, self::NOTE_IDENTIFIED ) || 0 === strpos( (string) $note, self::NOTE_UNKNOWN );
	}

	/**
	 * Write the note event of a correction on a stay.
	 *
	 * @param object $store    Store or stand-in.
	 * @param int    $stay_id  The stay.
	 * @param string $old_name Its name before.
	 * @param array  $fish     The fish.
	 * @param array  $ctx      today, settings, actor_id, source.
	 * @return int[] The event id (empty when it could not be written).
	 */
	private static function write_event( $store, $stay_id, $old_name, array $fish, array $ctx ) {
		$written = $store->record_event(
			(int) $stay_id,
			array(
				'type'     => 'note',
				'note'     => self::note( $old_name, $fish ),
				'event_at' => gmdate( 'Y-m-d H:i:s' ),
				'actor_id' => (int) ( $ctx['actor_id'] ?? 0 ),
				'source'   => (string) ( $ctx['source'] ?? 'manual' ),
			),
			(string) ( $ctx['today'] ?? '' ),
			(array) ( $ctx['settings'] ?? array() )
		);
		return $written ? array( (int) $written['event_id'] ) : array();
	}

	/**
	 * What a correction did, in one line without its full stop — '' for a
	 * change of size or product link alone that touched nothing else.
	 *
	 * @param string $old_name  The name before.
	 * @param array  $fish      The fish.
	 * @param bool   $renamed   Whether the name or the flag changed.
	 * @param array  $out       The result so far (line, label, stays).
	 * @param bool   $from_line Whether the correction was made on the order line (else on a stay).
	 * @return string
	 */
	private static function message( $old_name, array $fish, $renamed, array $out, $from_line ) {
		$parts = array();
		if ( $renamed ) {
			$new     = (string) $fish['name'] . ( isset( $fish['size_label'] ) && '' !== (string) $fish['size_label'] ? ' · ' . (string) $fish['size_label'] : '' );
			$parts[] = ! empty( $fish['unknown'] )
				/* translators: 1: the name before, 2: the "??" name now */
				? sprintf( __( 'Marked unknown: %1$s → %2$s', 'fishotel-misc-plugin' ), $old_name, $new )
				/* translators: 1: the name before, 2: the fish it is */
				: sprintf( __( 'Identified: %1$s → %2$s', 'fishotel-misc-plugin' ), $old_name, $new );
		}
		if ( $from_line ) {
			$stays = count( (array) $out['stays'] );
			if ( $stays > 0 ) {
				/* translators: %d: stays */
				$parts[] = sprintf( _n( '%d group is corrected with it', '%d groups are corrected with it', $stays, 'fishotel-misc-plugin' ), $stays );
			}
		} elseif ( 'followed' === $out['line'] ) {
			$parts[] = __( 'the fish order line follows', 'fishotel-misc-plugin' );
		} elseif ( 'part' === $out['line'] ) {
			$parts[] = __( 'its fish order line keeps its name: the group was split and another group of that line is a different fish — correct that one too, or the whole line on its fish order', 'fishotel-misc-plugin' );
		}
		if ( null !== $out['label'] ) {
			/* translators: %s: what the supplier's label called the fish */
			$parts[] = sprintf( __( 'arrived labeled: %s', 'fishotel-misc-plugin' ), (string) $out['label'] );
		}
		return ucfirst( implode( ' · ', $parts ) );
	}

	private static function result() {
		return array(
			'ok'        => true,
			'changed'   => false,
			'error'     => '',
			'message'   => '',
			'event_ids' => array(),
			'stays'     => array(),
			'line'      => '',
			'line_id'   => 0,
			'label'     => null,
		);
	}

	private static function failed( array $out, $error ) {
		$out['ok']    = false;
		$out['error'] = (string) $error;
		return $out;
	}
}
