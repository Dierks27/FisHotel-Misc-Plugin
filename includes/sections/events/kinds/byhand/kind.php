<?php
/**
 * Kind "I already know the winner (picked on the forum)": the winner was
 * decided away from the site (a drawing or a vote on the forum), and the
 * shop types the name in. The record keeps one line saying how the winner
 * was picked and, when given, a link to the forum post. Pick another
 * winner takes a typed name and a reason; the earlier line stays on the
 * record with its reason.
 *
 * No entries, no seed, no commit: the record is the only thing written,
 * once, by core (Contest_Store::run_act()).
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Kinds\Byhand;

use FisHotel\Misc\Sections\Events\Core;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Record;
use FisHotel\Misc\Sections\Events\Wheel;

defined( 'ABSPATH' ) || exit;

/**
 * Class Kind
 */
class Kind extends Core\Kind_Base {

	/**
	 * What a visitor may see of the proof.
	 *
	 * @var string[]
	 */
	const PUBLIC_PROOF_KEYS = array( 'method', 'how', 'link' );

	/**
	 * The longest how line kept.
	 */
	const HOW_MAX = 200;

	/**
	 * The longest reason kept.
	 */
	const REASON_MAX = 200;

	/**
	 * The longest name kept: a longer one is refused, never cut.
	 */
	const NAME_MAX = 60;

	/** @inheritDoc */
	public function id() {
		return 'byhand';
	}

	/** @inheritDoc */
	public function label() {
		return __( 'I already know the winner (picked on the forum)', 'fishotel-misc-plugin' );
	}

	/** @inheritDoc */
	public function shows() {
		return 'names';
	}

	/** A typed name is added to the order on Pick another winner. */
	public function ranked_grows() {
		return true;
	}

	/** @inheritDoc */
	public function fields() {
		return array(
			'how'  => array(
				'label' => __( 'How the winner was picked', 'fishotel-misc-plugin' ),
				'type'  => 'text',
				'help'  => __( 'For example: random drawing among everyone who posted, done on the forum', 'fishotel-misc-plugin' ),
			),
			'link' => array(
				'label' => __( 'Link to the forum post (optional)', 'fishotel-misc-plugin' ),
				'type'  => 'url',
				'help'  => __( 'Shown with the winner, so people can see where it was decided.', 'fishotel-misc-plugin' ),
			),
		);
	}

	/**
	 * A web address that starts with http:// or https:// and has a host
	 * ('' when it is not one). Pure.
	 *
	 * @param mixed $u Text.
	 * @return string
	 */
	public static function web_address( $u ) {
		$u = is_scalar( $u ) ? trim( (string) $u ) : '';
		if ( '' === $u || strlen( $u ) > 500 || 1 !== preg_match( '#^https?://[^\s/?\#@]+(?:[/?\#][^\s]*)?$#i', $u ) || false === filter_var( $u, FILTER_VALIDATE_URL ) ) {
			return '';
		}
		return $u;
	}

	/** @inheritDoc */
	public function clean( array $posted, array $old, $locked ) {
		$errors = array();
		$how    = array_key_exists( 'how', $posted ) ? Wheel::clean_text( $posted['how'], self::HOW_MAX ) : (string) ( $old['how'] ?? '' );
		$link   = (string) ( $old['link'] ?? '' );
		if ( array_key_exists( 'link', $posted ) ) {
			$typed = is_scalar( $posted['link'] ) ? trim( (string) $posted['link'] ) : '';
			if ( '' === $typed ) {
				$link = '';
			} elseif ( '' !== self::web_address( $typed ) ) {
				$link = esc_url_raw( $typed );
			} else {
				$errors[] = __( 'The forum link must be a web address starting with http:// or https://. The link was not changed.', 'fishotel-misc-plugin' );
			}
		}
		return array(
			'settings' => array(
				'how'  => $how,
				'link' => $link,
			),
			'errors'   => $errors,
		);
	}

	/** @inheritDoc */
	public function actions( array $c, array $state, Core\Ctx $ctx ) {
		$phase  = (string) ( $state['phase'] ?? '' );
		$winner = array(
			'label'     => __( 'Winner\'s name (as on the forum)', 'fishotel-misc-plugin' ),
			'type'      => 'text',
			'maxlength' => self::NAME_MAX, // For the screen's box, once core prints it (a longer name is refused in act() anyway).
		);
		if ( empty( $state['record'] ) && in_array( $phase, array( 'open', 'closed' ), true ) ) {
			$kept = __( 'Record "{winner}" as the winner? A recorded result is kept for good.', 'fishotel-misc-plugin' );
			// The how line and the forum link are asked here too, filled with what is saved: once
			// the winner is recorded the contest's own boxes are locked, and the record keeps this copy.
			$set    = is_array( $c['settings'] ?? null ) ? $c['settings'] : array();
			$fields = $this->fields();
			$how    = $fields['how'];
			$link   = $fields['link'];
			$how['default']   = (string) ( $set['how'] ?? '' );
			$how['maxlength'] = self::HOW_MAX;
			$link['default']  = (string) ( $set['link'] ?? '' );
			return array(
				array(
					'do'      => 'record',
					'label'   => __( 'Record the winner', 'fishotel-misc-plugin' ),
					'fields'  => array(
						'winner' => $winner,
						'how'    => $how,
						'link'   => $link,
					),
					'confirm' => 'open' === $phase
						? __( 'The contest has not closed yet.', 'fishotel-misc-plugin' ) . ' ' . $kept
						: $kept,
					'primary' => 'closed' === $phase,
				),
			);
		}
		if ( ! empty( $state['record'] ) ) {
			$winner['label'] = __( 'Name of the next winner', 'fishotel-misc-plugin' );
			return array(
				array(
					'do'      => 'pick_another',
					'label'   => __( 'Pick another winner', 'fishotel-misc-plugin' ),
					'fields'  => array(
						'winner' => $winner,
						'reason' => array(
							'label' => __( 'Why the winner is set aside (shown on the page)', 'fishotel-misc-plugin' ),
							'type'  => 'text',
						),
					),
					'confirm' => __( 'Set the winner aside and record "{winner}" instead? Both stay on the record for good.', 'fishotel-misc-plugin' ),
				),
			);
		}
		return array();
	}

	/** @inheritDoc */
	public function act( $do, array $c, array $state, array $input, Core\Ctx $ctx ) {
		if ( 'screen' !== $ctx->source ) {
			return array( 'error' => __( 'Only a person can record this winner; the site does not do it by itself.', 'fishotel-misc-plugin' ) );
		}
		$phase = (string) ( $state['phase'] ?? '' );
		$at    = Clock::utc( $ctx->now );
		switch ( (string) $do ) {
			case 'record':
				if ( ! empty( $state['record'] ) || 'decided' === $phase ) {
					return array( 'error' => __( 'This contest already has a result. To change the winner, use Pick another winner.', 'fishotel-misc-plugin' ) );
				}
				if ( ! in_array( $phase, array( 'open', 'closed' ), true ) ) {
					return array( 'error' => __( 'The contest has not started yet, so there is no winner to record.', 'fishotel-misc-plugin' ) );
				}
				$name = self::name_of( $input['winner'] ?? '' );
				if ( '' === $name ) {
					return array( 'error' => __( 'Type the winner\'s name.', 'fishotel-misc-plugin' ) );
				}
				if ( self::too_long( $name ) ) {
					return array( 'error' => self::too_long_words() );
				}
				$settings = is_array( $c['settings'] ?? null ) ? $c['settings'] : array();
				// The Record form's own how line and link when posted (an older page posts neither: the saved ones).
				$typed = $this->clean( array_intersect_key( $input, array( 'how' => true, 'link' => true ) ), $settings, false );
				if ( $typed['errors'] ) {
					return array( 'error' => __( 'The forum link must be a web address starting with http:// or https://, or left empty. Nothing was recorded.', 'fishotel-misc-plugin' ) );
				}
				$proof = array(
					'method' => 'by-hand',
					'how'    => (string) $typed['settings']['how'],
					'link'   => self::web_address( $typed['settings']['link'] ),
				);
				return array(
					'record' => Record::make(
						(string) $c['id'],
						$this->id(),
						array(
							array(
								'name' => $name,
								'note' => '',
							),
						),
						$proof,
						array(
							'people'  => 0,
							'entries' => 0,
						),
						$at,
						$ctx->who
					),
					/* translators: %s: the winner's name */
					'notice' => sprintf( __( 'Recorded %s as the winner.', 'fishotel-misc-plugin' ), $name ),
				);

			case 'pick_another':
				if ( empty( $state['record'] ) || ! is_array( $state['record'] ) ) {
					return array( 'error' => __( 'There is no result yet. Record the winner first.', 'fishotel-misc-plugin' ) );
				}
				$reason = Wheel::clean_text( $input['reason'] ?? '', self::REASON_MAX );
				if ( '' === $reason ) {
					return array( 'error' => __( 'Say why another winner is picked.', 'fishotel-misc-plugin' ) );
				}
				$name = self::name_of( $input['winner'] ?? '' );
				if ( '' === $name ) {
					return array( 'error' => __( 'Type the name of the next winner.', 'fishotel-misc-plugin' ) );
				}
				if ( self::too_long( $name ) ) {
					return array( 'error' => self::too_long_words() );
				}
				$standing = Record::current_winners( $state['record'] );
				foreach ( $standing as $w ) {
					if ( self::lower( $w ) === self::lower( $name ) ) {
						return array( 'error' => __( 'That name is the winner already. Type the name of the next winner.', 'fishotel-misc-plugin' ) );
					}
				}
				$r = Record::set_aside( $state['record'], $reason, $at, $ctx->who, $name );
				if ( '' !== $r['error'] ) {
					return array( 'error' => $r['error'] );
				}
				return array(
					'record_update' => $r['record'],
					/* translators: 1: the new winner, 2: the winner set aside */
					'notice'        => sprintf( __( '%1$s is now the winner; %2$s was set aside.', 'fishotel-misc-plugin' ), $name, implode( ', ', $standing ) ),
				);
		}
		return array( 'error' => __( 'This contest cannot do that.', 'fishotel-misc-plugin' ) );
	}

	/**
	 * A typed name, cleaned like every name on the site (tags gone, spaces
	 * collapsed) but never cut: too_long() refuses one over NAME_MAX.
	 *
	 * @param mixed $n Typed text.
	 * @return string
	 */
	private static function name_of( $n ) {
		$t = sanitize_text_field( is_scalar( $n ) ? (string) $n : '' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $t ) );
	}

	/**
	 * Whether a name is over NAME_MAX characters.
	 *
	 * @param string $name Name.
	 * @return bool
	 */
	private static function too_long( $name ) {
		return ( function_exists( 'mb_strlen' ) ? mb_strlen( $name, 'UTF-8' ) : strlen( $name ) ) > self::NAME_MAX;
	}

	/**
	 * The refusal for a name that is too long.
	 *
	 * @return string
	 */
	private static function too_long_words() {
		/* translators: %d: most characters */
		return sprintf( __( 'The name is longer than %d characters. Type a shorter form of it; nothing was saved.', 'fishotel-misc-plugin' ), self::NAME_MAX );
	}

	/**
	 * A name for the forum text: square brackets become their full-width
	 * look-alikes, so a typed name never carries forum code.
	 *
	 * @param mixed $name Name.
	 * @return string
	 */
	private static function forum_name( $name ) {
		return str_replace( array( '[', ']' ), array( "\u{FF3B}", "\u{FF3D}" ), is_scalar( $name ) ? (string) $name : '' );
	}

	/**
	 * Lower case, for comparing two names.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function lower( $s ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $s, 'UTF-8' ) : strtolower( (string) $s );
	}

	/** @inheritDoc */
	public function facts( array $c, array $state, $phase ) {
		$out    = array();
		$how    = trim( (string) ( $c['how_to_enter'] ?? '' ) );
		$closes = Clock::at( (string) ( $c['closes_at'] ?? '' ) );
		if ( in_array( $phase, array( 'upcoming', 'open' ), true ) ) {
			if ( '' !== $how ) {
				$out[] = $how;
			}
			if ( 'upcoming' === $phase && '' !== (string) ( $c['from'] ?? '' ) ) {
				/* translators: %s: the first day, MM-DD-YY */
				$out[] = sprintf( __( 'Opens %s.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( (string) $c['from'] ) );
			}
			if ( $closes ) {
				/* translators: %s: the closing time */
				$out[] = sprintf( __( 'Closes %s.', 'fishotel-misc-plugin' ), Clock::shown( $closes ) );
			}
			return $out;
		}
		if ( $closes ) {
			/* translators: %s: the closing time */
			$out[] = sprintf( __( 'Closed %s.', 'fishotel-misc-plugin' ), Clock::shown( $closes ) );
		}
		$ann = Clock::at( (string) ( $c['announce_on'] ?? '' ) );
		if ( 'decided' !== $phase && empty( $state['record'] ) && $ann ) {
			/* translators: %s: the day, in words */
			$out[] = sprintf( __( 'Winner announced %s.', 'fishotel-misc-plugin' ), $ann->format( 'l, F j' ) );
		}
		return $out;
	}

	/**
	 * The default record (winner, label, lines), then how the winner was
	 * picked and the forum link — every text escaped once, the link only
	 * when it is a web address.
	 *
	 * @param array $c    The contest.
	 * @param array $view View::build().
	 * @return string
	 */
	public function record_html( array $c, array $view ) {
		$html = parent::record_html( $c, $view );
		if ( '' === $html ) {
			return '';
		}
		$proof = (array) ( $view['result']['proof'] ?? array() );
		$extra = '';
		$how   = trim( (string) ( $proof['how'] ?? '' ) );
		if ( '' !== $how ) {
			$extra .= '<p class="fhe-record__proof">' . esc_html__( 'How the winner was picked:', 'fishotel-misc-plugin' ) . ' ' . esc_html( $how ) . '</p>';
		}
		$link = self::web_address( $proof['link'] ?? '' );
		if ( '' !== $link ) {
			$extra .= '<p class="fhe-record__proof"><a href="' . esc_url( $link ) . '" rel="nofollow noopener">' . esc_html__( 'See where it was decided on the forum', 'fishotel-misc-plugin' ) . '</a></p>';
		}
		if ( '' === $extra ) {
			return $html;
		}
		// The parent's markup ends with its closing </div>: the proof goes inside it.
		return substr( $html, 0, -6 ) . $extra . '</div>';
	}

	/** @inheritDoc */
	public function label_for( array $record ) {
		return __( 'Decided by the shop (picked on the forum)', 'fishotel-misc-plugin' );
	}

	/**
	 * Result: title and prize, the winner, how the winner was picked, the
	 * page link. Opening: the default (how to enter, when it closes, the link).
	 *
	 * @param array  $c    The contest.
	 * @param array  $view View::build().
	 * @param array  $urls contest, watch, event, check_page.
	 * @param string $when 'opening' | 'result'.
	 * @return string
	 */
	public function forum_text( array $c, array $view, array $urls, $when ) {
		$r = isset( $view['result'] ) && is_array( $view['result'] ) ? $view['result'] : null;
		if ( 'result' !== $when || ! $r ) {
			return self::with_announce( parent::forum_text( $c, $view, $urls, $when ), $view, $urls );
		}
		$vc    = isset( $view['contest'] ) && is_array( $view['contest'] ) ? $view['contest'] : array();
		$title = (string) ( $vc['title'] ?? ( $c['title'] ?? '' ) );
		$prize = (string) ( $vc['prize'] ?? ( $c['prize'] ?? '' ) );
		$lines = array(
			'' !== $prize ? $title . ' — ' . $prize : $title,
			__( 'Winner:', 'fishotel-misc-plugin' ) . ' ' . implode( ', ', array_map( array( __CLASS__, 'forum_name' ), (array) $r['winners'] ) ),
		);
		foreach ( (array) ( $r['lines'] ?? array() ) as $l ) {
			if ( is_array( $l ) && '' !== trim( (string) ( $l['reason'] ?? '' ) ) ) {
				/* translators: 1: a name, 2: the reason */
				$lines[] = sprintf( __( 'Set aside: %1$s (%2$s)', 'fishotel-misc-plugin' ), self::forum_name( $l['name'] ?? '' ), (string) $l['reason'] );
			}
		}
		$how = trim( (string) ( $r['proof']['how'] ?? '' ) );
		if ( '' !== $how ) {
			$lines[] = __( 'How the winner was picked:', 'fishotel-misc-plugin' ) . ' ' . $how;
		}
		$lines[] = (string) ( $urls['contest'] ?? '' );
		return implode( "\n", array_filter( $lines, 'strlen' ) );
	}

	/**
	 * The opening post with "The winner is announced …" before the page link
	 * (when the contest has an announce day and the text does not say it).
	 *
	 * @param string $text The opening post.
	 * @param array  $view View::build().
	 * @param array  $urls contest, ….
	 * @return string
	 */
	private static function with_announce( $text, array $view, array $urls ) {
		$day = (string) ( $view['contest']['announce'] ?? '' );
		if ( '' === $day || false !== stripos( (string) $text, 'announced' ) ) {
			return (string) $text;
		}
		$lines = explode( "\n", (string) $text );
		$link  = '' !== (string) ( $urls['contest'] ?? '' ) && end( $lines ) === (string) $urls['contest'] ? array( array_pop( $lines ) ) : array();
		/* translators: %s: the day, in words */
		$lines[] = sprintf( __( 'The winner is announced %s.', 'fishotel-misc-plugin' ), $day );
		return implode( "\n", array_merge( $lines, $link ) );
	}
}

return new Kind();
