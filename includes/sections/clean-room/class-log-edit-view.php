<?php
/**
 * What the desk draws of 0.46.44 on To do (Log_Edit): the closed "Done on
 * another day?" of a dose line, "Tested on another day?" of a reading box,
 * the folded line at the foot of a block with today's entries, and the
 * small Edit of a done line. Each answers ready HTML, every word escaped
 * here, and nothing at all where there is nothing to show — a page then
 * keeps every byte it had. js/temp-tanks-admin.js posts the forms.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

use FisHotel\Misc\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Class Log_Edit_View
 */
class Log_Edit_View {

	/**
	 * "Done on another day?" on an open dose line.
	 *
	 * @param array $block A To do block ('late').
	 * @param array $item  Its line ('another').
	 * @return string
	 */
	public static function another( array $block, array $item ) {
		if ( empty( $item['another'] ) || empty( $block['late'] ) || ! empty( $item['done'] ) ) {
			return '';
		}
		$html = '';
		foreach ( $item['another']['boxes'] as $box ) {
			$html .= '<span class="fh-cr-late__box"><label>' . esc_html( '' !== $box['name'] ? $box['name'] . ':' : __( 'Amount', 'fishotel-misc-plugin' ) )
				. ' <input type="text" inputmode="decimal" autocomplete="off" size="6" maxlength="8" class="fh-cr-input fh-cr-late__amount" data-med="' . esc_attr( $box['med'] ) . '" data-unit="' . esc_attr( $box['unit'] ) . '" value="' . esc_attr( $box['amount'] ) . '"></label> '
				. ( $box['units'] ? self::units( $box['units'], $box['unit'], 'data-med="' . esc_attr( $box['med'] ) . '"' ) : '<span>' . esc_html( $box['unit'] ) . '</span>' ) . '</span>';
		}
		return self::fold(
			__( 'Done on another day?', 'fishotel-misc-plugin' ),
			self::form(
				$block['late'],
				'line',
				$item['another']['day'],
				$html,
				/* translators: %s: date */
				$item['another']['boxes'] ? __( 'Log dose for %s', 'fishotel-misc-plugin' ) : __( 'Done on %s', 'fishotel-misc-plugin' ),
				(string) $item['key'],
				(string) $item['label'] . ', ' . (string) $block['title']
			)
		);
	}

	/**
	 * "Tested on another day?" with a copper reading box.
	 *
	 * @param array $block A To do block ('late').
	 * @return string
	 */
	public static function reading( array $block ) {
		if ( empty( $block['late'] ) ) {
			return '';
		}
		return self::fold(
			__( 'Tested on another day?', 'fishotel-misc-plugin' ),
			self::form(
				$block['late'],
				'reading',
				$block['late']['reading_day'],
				'<span class="fh-cr-late__box"><label>' . esc_html__( 'Reading', 'fishotel-misc-plugin' ) . ' <input type="text" inputmode="decimal" autocomplete="off" size="6" maxlength="8" class="fh-cr-input fh-cr-late__amount"></label></span>',
				/* translators: %s: date */
				__( 'Log reading for %s', 'fishotel-misc-plugin' ),
				'',
				(string) $block['title']
			)
		);
	}

	/**
	 * The answer of a dose or reading of an earlier day (or of Put back here)
	 * when the line it was pressed on is gone, or it was pressed at the foot:
	 * in its block, above the foot — the page comes back where it was
	 * scrolled to, and its top is often out of sight.
	 *
	 * @param array $block A To do block.
	 * @param array $said  text, ok, at ("<block>|<key>"), late ( empty = no answer).
	 * @return string '' = none, or it stands on its line or with the reading box already.
	 */
	public static function answer( array $block, array $said ) {
		if ( empty( $said['late'] ) ) {
			return '';
		}
		$bits = explode( '|', (string) $said['at'], 2 );
		$temp = 'temp' === (string) $block['type'];
		if ( ! in_array( $bits[0], $temp ? array( 't' . (int) $block['number'], 's' . (int) $block['setup_id'] ) : array( 'b' . (int) $block['building_id'] ), true ) ) {
			return '';
		}
		if ( ! isset( $bits[1] ) && ! empty( $block['reading']['show'] ) ) {
			return '';
		}
		foreach ( isset( $bits[1] ) ? (array) $block['items'] : array() as $item ) {
			if ( 'feed' !== (string) $item['scope'] && (string) $item['key'] === $bits[1] ) {
				return '';
			}
		}
		return '<div class="fishotel-misc-notice fh-cr-flash fh-cr-late__kept fishotel-misc-notice--' . ( ! empty( $said['ok'] ) ? 'success' : 'warning' ) . '" role="' . ( ! empty( $said['ok'] ) ? 'status' : 'alert' ) . '">' . esc_html( $said['text'] ) . '</div>';
	}

	/**
	 * The folded line at the foot of a block: a dose or reading of an
	 * earlier day that is on no line of today's list, and today's entries of
	 * that water, each with a way to its row in History.
	 *
	 * @param array   $block A To do block ('late', 'logged').
	 * @param array[] $meds  The list's 'late_meds'.
	 * @return string
	 */
	public static function foot( array $block, array $meds ) {
		if ( empty( $block['late'] ) && empty( $block['logged'] ) ) {
			return '';
		}
		$html = '';
		if ( ! empty( $block['late'] ) ) {
			$options = '<option value="reading">' . esc_html__( 'Copper reading', 'fishotel-misc-plugin' ) . '</option>';
			foreach ( $meds as $med ) {
				$options .= '<option value="' . esc_attr( 'med:' . $med['key'] ) . '" data-units="' . esc_attr( implode( ' ', $med['units'] ) ) . '" data-unit="' . esc_attr( $med['unit'] ) . '">' . esc_html( $med['label'] ) . '</option>';
			}
			foreach ( (array) ( $block['late']['steps'] ?? array() ) as $step ) {
				$options .= '<option value="' . esc_attr( 'step:' . $step['key'] ) . '">' . esc_html( $step['label'] ) . '</option>'; // Ticked for that day, no amount.
			}
			$html .= self::form(
				$block['late'],
				'pick',
				$block['late']['day'],
				'<span class="fh-cr-late__box"><label>' . esc_html__( 'How much', 'fishotel-misc-plugin' ) . ' <input type="text" inputmode="decimal" autocomplete="off" size="6" maxlength="8" class="fh-cr-input fh-cr-late__amount"></label> ' . self::units( array(), '', 'hidden' ) . '</span>',
				/* translators: %s: date */
				__( 'Log it for %s', 'fishotel-misc-plugin' ),
				'',
				(string) $block['title'],
				'<span class="fh-cr-late__box"><label>' . esc_html__( 'What', 'fishotel-misc-plugin' ) . ' <select class="fh-cr-input fh-cr-late__what">' . $options . '</select></label></span>'
			);
		}
		if ( ! empty( $block['logged'] ) ) {
			$html .= '<p class="fh-cr-late__head">' . esc_html__( 'Logged in this water today:', 'fishotel-misc-plugin' ) . '</p><ul class="fh-cr-late__today">';
			foreach ( $block['logged'] as $entry ) {
				$html .= '<li>' . esc_html( $entry['at'] . '  ' . $entry['text'] ) . ' · ' . ( 'removed' === $entry['kind']
					? '<button type="button" class="button-link fh-cr-log-back" data-id="' . esc_attr( $entry['id'] ) . '" data-sig="' . esc_attr( $entry['sig'] ) . '" data-water="' . esc_attr( self::water( $block ) ) . '">' . esc_html__( 'Put back', 'fishotel-misc-plugin' ) . '</button>'
					: self::link( $entry['id'], $entry['at'] . ' ' . $entry['text'] ) ) . '</li>';
			}
			$html .= '</ul>';
		}
		return self::fold( __( 'Log a dose or reading from an earlier day', 'fishotel-misc-plugin' ), $html, ' fh-cr-late-fold--foot' );
	}

	/**
	 * The small Edit of a done line: to the row that made it done, on the
	 * History tab, and back — or, when several did, to that water's log.
	 *
	 * @param array $item  A done line ('entry').
	 * @param array $block Its block.
	 * @return string
	 */
	public static function done_edit( array $item, array $block ) {
		if ( empty( $item['done'] ) || ! array_key_exists( 'entry', $item ) ) {
			return '';
		}
		if ( (int) $item['entry'] > 0 ) {
			return ' ' . self::link( (int) $item['entry'], (string) $item['label'] );
		}
		$water = self::water( $block );
		return ' <a class="fh-cr-log-edit" href="' . esc_url( Log_Edit::history_url( array( 'water' => $water, 'show' => 'treat' ) ) ) . '">' . esc_html__( 'Edit', 'fishotel-misc-plugin' ) . '</a>';
	}

	/* ---- the parts -------------------------------------------------- */

	private static function water( array $block ) {
		return 'temp' === (string) $block['type'] ? 's' . (int) $block['setup_id'] : 'b' . (int) $block['building_id'];
	}

	private static function link( $id, $what ) {
		/* translators: %s: the entry */
		return '<a class="fh-cr-log-edit" href="' . esc_url( Log_Edit::history_url( array( 'edit' => (string) (int) $id, 'from' => 'todo' ) ) ) . '" aria-label="' . esc_attr( sprintf( __( 'Edit: %s', 'fishotel-misc-plugin' ), $what ) ) . '">' . esc_html__( 'Edit', 'fishotel-misc-plugin' ) . '</a>';
	}

	private static function fold( $summary, $inside, $class = '' ) {
		return '<details class="fh-cr-late-fold' . esc_attr( $class ) . '"><summary>' . esc_html( $summary ) . '</summary>' . $inside . '</details>';
	}

	private static function units( array $units, $now, $attr ) {
		$html = '<select class="fh-cr-input fh-cr-late__unit" ' . $attr . ' aria-label="' . esc_attr__( 'Unit', 'fishotel-misc-plugin' ) . '">';
		foreach ( $units as $unit ) {
			$html .= '<option value="' . esc_attr( $unit ) . '"' . ( $unit === $now ? ' selected' : '' ) . '>' . esc_html( $unit ) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * One form: the day, what the caller draws, and a button that says the day.
	 */
	private static function form( array $late, $what, $day, $inside, $say, $key, $where, $before = '' ) {
		return '<form class="fh-cr-late" data-what="' . esc_attr( $what ) . '" data-scope="' . esc_attr( $late['scope'] ) . '" data-building="' . esc_attr( $late['building'] ) . '" data-tank="' . esc_attr( $late['tank'] ) . '" data-water="' . esc_attr( $late['water'] ) . '" data-key="' . esc_attr( $key ) . '" data-say="' . esc_attr( $say ) . '" aria-label="' . esc_attr( $where ) . '" onsubmit="return false;">'
			. $before
			. ( 'pick' === $what ? $inside : '' )
			. '<span class="fh-cr-late__box"><label>' . esc_html__( 'Day', 'fishotel-misc-plugin' ) . ' <input type="date" class="fh-cr-input fh-cr-late__day" required min="' . esc_attr( $late['min'] ) . '" max="' . esc_attr( $late['max'] ) . '" value="' . esc_attr( $day ) . '"></label></span>'
			. ( 'pick' === $what ? '' : $inside )
			. '<button type="submit" class="button button-small fh-cr-late__log">' . esc_html( sprintf( $say, Dates::us( $day ) ) ) . '</button>'
			. '<span class="fh-cr-status fh-cr-late__said" aria-live="polite"></span></form>';
	}
}
