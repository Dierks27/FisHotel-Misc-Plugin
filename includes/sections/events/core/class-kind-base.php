<?php
/**
 * The defaults every kind may keep. A kind extends this and writes id(),
 * label(), shows(), fields(), clean(), actions(), act() and label_for();
 * the rest has a sensible default here.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Kind_Base
 */
abstract class Kind_Base implements Kind {

	/**
	 * The proof keys a visitor may see. A kind lists its own; core also
	 * drops by / who / set_aside_by / ip / ip_hash / email at any depth.
	 *
	 * @var string[]
	 */
	const PUBLIC_PROOF_KEYS = array( 'method' );

	/**
	 * Only these keys of an array, in the order of $keys (pure helper).
	 *
	 * @param array    $a    Array.
	 * @param string[] $keys Keys.
	 * @return array
	 */
	public static function keep( array $a, array $keys ) {
		$out = array();
		foreach ( $keys as $k ) {
			if ( array_key_exists( $k, $a ) ) {
				$out[ $k ] = $a[ $k ];
			}
		}
		return $out;
	}

	/** Nothing to hook by default. */
	public function boot() {}

	/** @inheritDoc */
	public function entries_help() {
		return '';
	}

	/** @inheritDoc */
	public function read_entries( $text, array $settings ) {
		return array(
			'rows'     => array(),
			'problems' => array(),
		);
	}

	/** @inheritDoc */
	public function is_locked( array $state ) {
		return '';
	}

	/** @inheritDoc */
	public function facts( array $c, array $state, $phase ) {
		return array();
	}

	/**
	 * The winner and the lines, every name escaped once.
	 *
	 * @param array $c    The contest.
	 * @param array $view View::build().
	 * @return string
	 */
	public function record_html( array $c, array $view ) {
		$r = isset( $view['result'] ) && is_array( $view['result'] ) ? $view['result'] : null;
		if ( ! $r ) {
			return '';
		}
		$html  = '<div class="fhe-record">';
		$html .= '<p class="fhe-record__winner">' . esc_html__( 'Winner:', 'fishotel-misc-plugin' ) . ' <strong>' . Event_Pages::h( implode( ', ', (array) $r['winners'] ) ) . '</strong></p>';
		if ( '' !== (string) ( $r['label'] ?? '' ) ) {
			$html .= '<p class="fhe-record__how">' . esc_html( $r['label'] ) . '</p>';
		}
		$html .= '<ol class="fhe-record__lines">';
		foreach ( (array) $r['lines'] as $line ) {
			// "Name — picked <time>", then on a set-aside line "Set aside: <reason>." on its own, so
			// the reason never runs into the time (which is when the line was picked).
			$html .= '<li><span class="fhe-record__name">' . Event_Pages::h( $line['name'] ) . '</span>';
			if ( '' !== (string) $line['at'] ) {
				/* translators: %s: date and time */
				$html .= ' <span class="fhe-record__at">' . esc_html( sprintf( __( '— picked %s', 'fishotel-misc-plugin' ), $line['at'] ) ) . '</span>';
			}
			if ( '' !== trim( (string) $line['reason'] ) ) {
				$html .= ' <span class="fhe-record__reason">' . esc_html__( 'Set aside:', 'fishotel-misc-plugin' ) . ' ' . Event_Pages::h( rtrim( trim( (string) $line['reason'] ), '.' ) ) . '.</span>';
			}
			$html .= '</li>';
		}
		$html .= '</ol></div>';
		return $html;
	}

	/** @inheritDoc */
	public function public_proof( array $proof ) {
		return self::keep( $proof, static::PUBLIC_PROOF_KEYS );
	}

	/** @inheritDoc */
	public function ranked_grows() {
		return false;
	}

	/**
	 * Opening: title, prize, how to enter, closing time, the page link.
	 * Result: title, prize, the winner, the page link. Plain text.
	 *
	 * @param array  $c    The contest.
	 * @param array  $view View::build().
	 * @param array  $urls contest, watch, event, check_page.
	 * @param string $when 'opening' | 'result'.
	 * @return string
	 */
	public function forum_text( array $c, array $view, array $urls, $when ) {
		$vc    = isset( $view['contest'] ) && is_array( $view['contest'] ) ? $view['contest'] : array();
		$title = (string) ( $vc['title'] ?? ( $c['title'] ?? '' ) );
		$prize = (string) ( $vc['prize'] ?? ( $c['prize'] ?? '' ) );
		$lines = array( '' !== $prize ? $title . ' — ' . $prize : $title );
		$r     = isset( $view['result'] ) && is_array( $view['result'] ) ? $view['result'] : null;
		if ( 'result' === $when && $r ) {
			$lines[] = __( 'Winner:', 'fishotel-misc-plugin' ) . ' ' . implode( ', ', (array) $r['winners'] );
		} else {
			$how = (string) ( $vc['how_to_enter'] ?? ( $c['how_to_enter'] ?? '' ) );
			if ( '' !== $how ) {
				$lines[] = $how;
			}
			if ( '' !== (string) ( $vc['closes'] ?? '' ) ) {
				$lines[] = sprintf( __( 'Closes %s.', 'fishotel-misc-plugin' ), $vc['closes'] );
			}
			$lines[] = self::announce_line( $view );
		}
		$lines[] = (string) ( $urls['contest'] ?? '' );
		return implode( "\n", array_filter( $lines, 'strlen' ) );
	}

	/**
	 * "The winner is announced Monday, January 6." for an opening post, when the
	 * contest has that day set ('' when not).
	 *
	 * @param array $view View::build().
	 * @return string
	 */
	public static function announce_line( array $view ) {
		$day = isset( $view['contest']['announce'] ) && is_scalar( $view['contest']['announce'] ) ? trim( (string) $view['contest']['announce'] ) : '';
		/* translators: %s: day, like Monday, January 6 */
		return '' !== $day ? sprintf( __( 'The winner is announced %s.', 'fishotel-misc-plugin' ), $day ) : '';
	}

	/** @inheritDoc */
	public function assets() {
		return array();
	}
}
