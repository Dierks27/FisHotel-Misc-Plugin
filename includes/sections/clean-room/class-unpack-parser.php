<?php
/**
 * Unpack on the phone (0.46.36) — one spoken or typed BAG → a draft the
 * phone reads back (PURE: no WordPress, no store). The sentence is matched
 * only against the waiting order's own lines: their names, the scientific
 * names, what the supplier wrote (label_name, "[as written: …]"), the
 * supplier's code ("[code ZX-221]", said or typed after "code") and the
 * learned aliases. Every part but the fish may be left out.
 *
 *   "check in a 6 inch blonde naso into tank 511"   → the line, 1 fish, 6 in, Tank 511
 *   'Check in a 6" Blonde naso into Tank 511'       → the same (", ″, '', -inch, inches)
 *   "blonde naso six inch five eleven"              → the same ("five eleven", "5 11" = 511)
 *   "four blonde naso one dead 511"                 → 4 in the bag, 1 dead, 3 → 511
 *   "four yellow tangs, one dead, two in 512 and two in 513"
 *                                                   → 4 said, 1 dead, 2 → 512, 2 → 513 (the read-back
 *                                                     shows that makes 5 and offers "the bag held 5")
 *   "three yellow tangs two and a half inch two in 511 and one in 512"
 *   "two powder blues both dead" / "all dead"       → 2, 2 dead, no tank needed
 *   "a medium yellow tang"                          → the size Medium, only when the list has it
 *   "code ZX-221 two 513"                           → the line whose code is ZX-221
 *   "the yellow tangs did not come" / "no yellow tangs" → did not come, for that line
 *   "a naso and two anthias"                        → one bag at a time
 *
 * A number followed by an inch word is a SIZE, never a count ("two in
 * 511" stays two into 511: "in" is an inch word only between "a 6" and a
 * fish word — Parser::extra_words()). The count said first is everything
 * in the bag, dead included; counts in front of tanks are live fish. The
 * browser hands up to three alternatives; the one that matches a line
 * best wins. A fish matched weakly or two lines alike are asked about —
 * never guessed — and so is a size no single list size holds.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Unpack_Parser
 */
class Unpack_Parser {

	/**
	 * A match is taken when it scores this much and this much ahead of
	 * the next line (the gap is the occupants' rule; the score a little
	 * higher than theirs: one word shared with a line — "a clown trigger"
	 * against Orange Test Clown — is not that line).
	 */
	const MIN_SCORE = 0.5;
	const MIN_GAP   = 0.15;

	/**
	 * Words that are no part of a fish name in a bag. The owner's lead
	 * words (0.46.38.1) — "Confirmed received …", "Received …", "Confirm …",
	 * "Check in …" — are among them ("received" is an arrival verb,
	 * "check in" becomes it: Parser::check_in_tokens()).
	 */
	const NOT_NAME = array( 'bag', 'bags', 'fish', 'both', 'dead', 'doa', 'died', 'die', 'arrival', 'came', 'come', 'did', 'didn', 'not', 'never', 'missing', 't', 'no', 'code', 'measured', 'measuring', 'long', 'size', 'alive', 'live', 'and', 'confirm', 'confirmed', 'confirming', 'confirms' );

	/**
	 * The phone's largest inch choice on the bag sheet (the chips 1 to 8 in
	 * js/front-desk-unpack.js, INCH_CHOICES). A size of 10 inches or more
	 * ("24 inch", "24 in", "24.5 inch", "a 24 inch") may be a count and a
	 * size run together ("two four inch"): never taken, always asked
	 * (split_reading()).
	 *
	 * @var int
	 */
	const MAX_INCH_CHOICE = 8;

	/**
	 * The words that say a tank number follows: "tank 512", "spa 512",
	 * "QT 512" (0.46.38.1: Spa and QT also inside a split sentence).
	 */
	const TANK_WORDS = array( 'tank', 'tanks', 'spa', 'qt' );

	/**
	 * How a speech engine writes "four", "two" and "eight" just before an
	 * inch word ("2 for inch", "3 to inch", "2 ate inch"); read as the number
	 * (tokens()), and before "in" when a count comes before it and a fish on
	 * the order after it ("2 for in purple firefish", inch_in()).
	 *
	 * @var array
	 */
	const SOUNDS_LIKE = array(
		'for'  => 'four',
		'fore' => 'four',
		'to'   => 'two',
		'too'  => 'two',
		'ate'  => 'eight',
	);

	/**
	 * Read a bag from the browser's alternatives; the best one wins.
	 *
	 * @param string[] $texts   What was heard (best first), or one typed text.
	 * @param array[]  $lines   The order's lines: id, species, sci_name, label_name, notes, size_label,
	 *                          size_slug, species_product_id, state (in | none | waiting).
	 * @param array[]  $tanks   Tanks: number, area ('spa' takes arrivals), status.
	 * @param array[]  $sizes   The standard sizes (slug, label).
	 * @param array[]  $aliases Learned aliases (alias, product_id, species).
	 * @return array See read().
	 */
	public static function bag( array $texts, array $lines, array $tanks, array $sizes, array $aliases = array() ) {
		$best = null;
		$rank = null;
		foreach ( array_slice( array_values( $texts ), 0, 3 ) as $text ) {
			if ( ! is_scalar( $text ) || '' === trim( (string) $text ) ) {
				continue;
			}
			$read = self::read( (string) $text, $lines, $tanks, $sizes, $aliases );
			$r    = self::rank( $read );
			if ( null === $rank || $r > $rank ) {
				$best = $read;
				$rank = $r;
			}
		}
		return $best ? $best : self::read( '', $lines, $tanks, $sizes, $aliases );
	}

	/**
	 * How good a reading is, to pick among the alternatives: a line found
	 * beats none, then its score, then fewer questions.
	 *
	 * @param array $read read().
	 * @return float
	 */
	public static function rank( array $read ) {
		$found = (int) $read['line_id'] > 0 ? 10.0 : 0.0;
		return $found + (float) $read['score'] - 0.01 * count( (array) $read['needs'] ) - ( 'multi' === $read['intent'] ? 5.0 : 0.0 );
	}

	/**
	 * Read one sentence.
	 *
	 * @param string  $text    The sentence.
	 * @param array[] $lines   The order's lines.
	 * @param array[] $tanks   Tanks.
	 * @param array[] $sizes   Standard sizes.
	 * @param array[] $aliases Aliases.
	 * @return array{intent: string, heard: string, line_id: int, score: float, candidates: array[],
	 *               qty: int|null, dead: int|null, dead_all: bool, inches: float|null, size: array|null,
	 *               parts: array[], unknown_tanks: int[], not_spa: int[], code: string, words: string,
	 *               not_on_order: string, needs: string[], split: array|null}
	 *               split (0.46.38.1): split_reading() — needs then holds 'split'.
	 */
	public static function read( $text, array $lines, array $tanks, array $sizes, array $aliases = array() ) {
		$out = array(
			'intent'        => 'bag',
			'heard'         => trim( (string) $text ),
			'line_id'       => 0,
			'score'         => 0.0,
			'candidates'    => array(),
			'qty'           => null,
			'dead'          => null,
			'dead_all'      => false,
			'inches'        => null,
			'size'          => null,
			'parts'         => array(),
			'unknown_tanks' => array(),
			'not_spa'       => array(),
			'code'          => '',
			'words'         => '',
			'not_on_order'  => '',
			'needs'         => array(),
			'split'         => null,
		);
		$tokens = self::tokens( $out['heard'] );
		if ( ! $tokens ) {
			$out['intent']  = 'empty';
			$out['needs'][] = 'species';
			return $out;
		}
		$n    = count( $tokens );
		$used = array_fill( 0, $n, false );
		$mark = static function ( array $indexes ) use ( &$used ) {
			foreach ( $indexes as $i ) {
				$used[ $i ] = true;
			}
		};

		// 0. A number word that belongs to a fish's name ("six line wrasse"): a name word, never a count.
		$pairs = array(); // "6 line" => true, from the order's lines' names.
		foreach ( $lines as $line ) {
			foreach ( array( (string) ( $line['species'] ?? '' ), (string) ( $line['label_name'] ?? '' ) ) as $name ) {
				$name_tokens = self::tokens( $name );
				for ( $k = 0; $k + 1 < count( $name_tokens ); $k++ ) {
					$value = self::number_of( $name_tokens[ $k ] );
					if ( null !== $value && ! Parser::is_number_token( $name_tokens[ $k + 1 ] ) ) {
						$pairs[ $value . ' ' . $name_tokens[ $k + 1 ] ] = true;
					}
				}
			}
		}
		$named = self::named( $tokens, $pairs ); // Token index => true.
		$pool  = Unpack::candidates( $lines, $aliases );
		// "a 4 in six line wrasse", "24 in purple firefish": "in" there is inches (0.46.38.1 review).
		$inched = self::inch_in( $tokens, $named, $pool );
		if ( $inched !== $tokens ) {
			$tokens = self::joined( $inched ); // "twenty four in …" → "24 inch …", asked like "24 inch".
			$named  = self::named( $tokens, $pairs );
			$n      = count( $tokens );
			$used   = array_fill( 0, $n, false );
		}

		// 1. "did not come" / "didn't come" / "never came" / "no yellow tangs" / "missing".
		$not_came = false;
		for ( $i = 0; $i < $n; $i++ ) {
			$t = $tokens[ $i ];
			if ( 'come' === $t && $i > 0 && in_array( $tokens[ $i - 1 ], array( 'not', 't' ), true ) ) {
				$not_came = true;
				$mark( array_filter( array( $i, $i - 1, $i - 2 >= 0 && in_array( $tokens[ $i - 2 ], array( 'did', 'didn', 'do', 'does', 'doesn' ), true ) ? $i - 2 : -1 ), static function ( $x ) { return $x >= 0; } ) );
			} elseif ( 'came' === $t && $i > 0 && 'never' === $tokens[ $i - 1 ] ) {
				$not_came = true;
				$mark( array( $i, $i - 1 ) );
			} elseif ( 'arrive' === $t && $i > 0 && in_array( $tokens[ $i - 1 ], array( 'not', 't' ), true ) ) {
				$not_came = true;
				$mark( array( $i, $i - 1 ) );
			} elseif ( 'missing' === $t ) {
				$not_came = true;
				$mark( array( $i ) );
			}
		}
		if ( ! $not_came && 'no' === $tokens[0] && $n > 1 && ! Parser::is_number_token( $tokens[1] ) ) {
			$not_came = true;
			$mark( array( 0 ) );
		}
		if ( $not_came ) {
			$out['intent'] = 'not_came';
		}

		// 2. A supplier's code: "code ZX-221", "code zx 221".
		$codes = array();
		foreach ( $lines as $line ) {
			$code = Unpack::code_of( (string) ( $line['notes'] ?? '' ) );
			if ( '' !== $code ) {
				$codes[ Unpack::code_key( $code ) ] = (int) $line['id'];
			}
		}
		$coded = 0;
		for ( $i = 0; $i < $n && $codes; $i++ ) {
			if ( 'code' !== $tokens[ $i ] ) {
				continue;
			}
			for ( $len = min( 4, $n - $i - 1 ); $len >= 1; $len-- ) {
				$key = Unpack::code_key( implode( '', array_slice( $tokens, $i + 1, $len ) ) );
				if ( isset( $codes[ $key ] ) ) {
					$coded       = $codes[ $key ];
					$out['code'] = $key;
					$mark( range( $i, $i + $len ) );
					break 2;
				}
			}
		}

		// 3. The size in inches ("6 inch", "a 6 in blonde naso", "two and a half inch").
		$extra = Parser::extra_words( $tokens, '' );
		if ( ! empty( $extra['two_sizes'] ) ) {
			$out['intent'] = 'multi'; // "a six inch and a four inch blonde naso": two fish — one bag at a time.
			return $out;
		}
		if ( null !== $extra['inches'] ) {
			$out['inches'] = (float) $extra['inches'];
			$out['size']   = Parser::size_for_inches( $out['inches'], $sizes );
			foreach ( $extra['used'] as $i ) {
				if ( isset( $tokens[ $i ] ) && ( 'a' === $tokens[ $i ] || 'an' === $tokens[ $i ] || self::number_of( $tokens[ $i ] ) !== null || in_array( $tokens[ $i ], array( 'inch', 'inches', 'in' ), true ) ) ) {
					$used[ $i ] = true;
				}
			}
			if ( null !== $extra['qty'] ) {
				$out['qty'] = 1;
			}
		}

		// 4. Dead: "one dead", "1 DOA", "dead on arrival", "two died", "both dead", "all dead".
		for ( $i = 0; $i < $n; $i++ ) {
			if ( $used[ $i ] || ! in_array( $tokens[ $i ], array( 'dead', 'doa', 'died' ), true ) ) {
				continue;
			}
			$mark( array( $i ) );
			if ( 'dead' === $tokens[ $i ] && $i + 2 < $n && 'on' === $tokens[ $i + 1 ] && 'arrival' === $tokens[ $i + 2 ] ) {
				$mark( array( $i + 1, $i + 2 ) );
			}
			$prev = $i > 0 && ! $used[ $i - 1 ] ? $tokens[ $i - 1 ] : '';
			if ( in_array( $prev, array( 'both', 'all' ), true ) ) {
				$out['dead_all'] = true;
				$mark( array( $i - 1 ) );
			} elseif ( '' !== $prev && null !== self::number_of( $prev ) ) {
				$out['dead'] = (int) self::number_of( $prev );
				$mark( array( $i - 1 ) );
			} elseif ( 'a' === $prev || 'an' === $prev ) {
				$out['dead'] = 1;
				$mark( array( $i - 1 ) );
			} else {
				$out['dead_all'] = true; // "two powder blues dead": the bag's fish are.
			}
			break;
		}

		// 5. The tanks, each with the live fish said in front of it ("two in 511").
		$known = array();
		foreach ( $tanks as $tank ) {
			$known[ (int) ( $tank['number'] ?? 0 ) ] = $tank;
		}
		for ( $i = 0; $i < $n; $i++ ) {
			if ( $used[ $i ] || isset( $named[ $i ] ) ) {
				continue;
			}
			$t     = $tokens[ $i ];
			$start = $i;
			$j     = null;
			// "Spa" and "QT" name a tank as "tank" does (0.46.38.1): "2 in spa 512 and 2 in QT 513" is
			// 2 + 2, as "2 in 512 and 2 in 513" always was — never 0 + 0.
			if ( in_array( $t, array( 'in', 'into', 'to' ), true ) ) {
				$j = $i + 1;
				if ( $j < $n && 'the' === $tokens[ $j ] ) {
					$j++;
				}
				if ( $j < $n && in_array( $tokens[ $j ], self::TANK_WORDS, true ) ) {
					$j++;
				}
			} elseif ( in_array( $t, self::TANK_WORDS, true ) ) {
				$j = $i + 1;
			}
			$count = null;
			if ( null !== $j ) {
				$run    = Parser::number_run( $tokens, $j );
				$number = $run ? Parser::tank_value( self::pick( $tokens, $run ) ) : null;
				if ( $run && ( null === $number || ! isset( $known[ $number ] ) ) ) {
					// "two in 611 one in 621": the run took the next count along — the longest start that is a tank.
					for ( $len = count( $run ) - 1; $len >= 1; $len-- ) {
						$value = Parser::tank_value( self::pick( $tokens, array_slice( $run, 0, $len ) ) );
						if ( null !== $value && isset( $known[ $value ] ) ) {
							$number = $value;
							$run    = array_slice( $run, 0, $len );
							break;
						}
					}
				}
				if ( null === $number && $run ) {
					$number = Parser::tank_value( array( $tokens[ $run[0] ] ) ); // "two in 999 one in 611": 999 is a tank not in the layout.
					$run    = array( $run[0] );
				}
				if ( null === $number ) {
					continue;
				}
				$mark( range( $start, end( $run ) ) );
				$i = end( $run );
			} elseif ( Parser::is_number_token( $t ) ) {
				$run   = Parser::number_run( $tokens, $i );
				$found = self::bare_tank( $tokens, $run, $known );
				if ( null === $found ) {
					continue;
				}
				$number = $found['number'];
				$count  = $found['count'];
				$mark( $run );
				$i = end( $run );
			} else {
				continue;
			}
			// The live fish of that tank: the number just before it ("two in 511", "two into tank 511").
			if ( null === $count && $start > 0 && ! $used[ $start - 1 ] && null !== self::number_of( $tokens[ $start - 1 ] ) ) {
				$count = (int) self::number_of( $tokens[ $start - 1 ] );
				$mark( array( $start - 1 ) );
			}
			if ( ! isset( $known[ $number ] ) || 'offline' === (string) ( $known[ $number ]['status'] ?? '' ) ) {
				$out['unknown_tanks'][] = $number;
				continue;
			}
			if ( 'spa' !== (string) ( $known[ $number ]['area'] ?? '' ) ) {
				$out['not_spa'][] = $number;
				continue;
			}
			$out['parts'][] = array(
				'tank' => $number,
				'qty'  => $count,
			);
		}

		// 6. The count of the bag: the first number left, or "a", "a couple", "a dozen".
		if ( null === $out['qty'] ) {
			for ( $i = 0; $i < $n; $i++ ) {
				if ( $used[ $i ] || isset( $named[ $i ] ) ) {
					continue;
				}
				if ( Parser::is_number_token( $tokens[ $i ] ) ) {
					$q = Parser::qty_from_run( $tokens, Parser::number_run( $tokens, $i ) );
					if ( $q ) {
						$out['qty'] = (int) $q['value'];
						$mark( $q['used'] );
					}
					break;
				}
				if ( in_array( $tokens[ $i ], array( 'a', 'an', 'couple', 'pair', 'dozen', 'half' ), true ) ) {
					$q = Parser::special_qty( $tokens, $i );
					if ( $q ) {
						$out['qty'] = (int) $q['value'];
						$mark( $q['used'] );
						break;
					}
				}
			}
		}

		// 7. A size by its word ("a medium yellow tang"), only when the list has it.
		$words_of = array();
		foreach ( $sizes as $size ) {
			$label = strtolower( trim( (string) ( $size['label'] ?? '' ) ) );
			if ( '' !== $label && null === Parser::size_range( $label ) && 1 === preg_match( '/^[a-z]+$/', $label ) ) {
				$words_of[ $label ] = $size;
			}
		}
		$short = array(
			'med' => 'medium',
			'sm'  => 'small',
			'lg'  => 'large',
		);
		for ( $i = 0; $i < $n && null === $out['size']; $i++ ) {
			$word = $short[ $tokens[ $i ] ] ?? $tokens[ $i ];
			if ( ! $used[ $i ] && isset( $words_of[ $word ] ) ) {
				$out['size'] = array(
					'inches'  => null,
					'slug'    => (string) $words_of[ $word ]['slug'],
					'label'   => (string) $words_of[ $word ]['label'],
					'options' => array(),
					'ask'     => false,
				);
				$mark( array( $i ) );
			}
		}

		// 8. The fish: the words left, matched against the order's lines only.
		$segments = array( array() );
		for ( $i = 0; $i < $n; $i++ ) {
			$t = $tokens[ $i ];
			if ( 'and' === $t ) {
				if ( $segments[ count( $segments ) - 1 ] ) {
					$segments[] = array();
				}
				continue;
			}
			if ( isset( $named[ $i ] ) && ! $used[ $i ] ) {
				$segments[ count( $segments ) - 1 ][] = $t; // Part of the fish's name.
				continue;
			}
			if ( $used[ $i ] || ctype_digit( $t ) || ( null !== $out['qty'] && Parser::is_number_token( $t ) ) || Parser::is_decimal_token( $t ) || in_array( $t, self::NOT_NAME, true ) || in_array( $t, Parser::FILLER_WORDS, true ) || Parser::is_verb( $t ) || Parser::is_day_word( $t ) ) {
				continue;
			}
			$segments[ count( $segments ) - 1 ][] = $t;
		}
		$segments = array_values( array_filter( $segments ) );
		$words    = $segments ? array_merge( ...$segments ) : array();
		$words    = array_slice( $words, 0, Parser::MAX_SPECIES_WORDS );

		$out['words'] = implode( ' ', $words );
		$by_id        = array();
		foreach ( $lines as $line ) {
			$by_id[ (int) $line['id'] ] = $line;
		}

		if ( $coded > 0 ) {
			$out['line_id'] = $coded;
			$out['score']   = 1.0;
		} elseif ( $words ) {
			// Two fish in one bag: each part names a different line.
			if ( count( $segments ) >= 2 ) {
				$hits = array();
				foreach ( $segments as $segment ) {
					$segment = array_values( array_filter( $segment, static function ( $w ) { return ! Parser::is_number_token( $w ); } ) ); // "two anthias": the count is no name.
					$s       = $segment ? Parser::match_species( $segment, $pool ) : array();
					if ( $s && $s[0]['score'] >= self::MIN_SCORE ) {
						$hits[ (int) $pool[ $s[0]['index'] ]['line_id'] ] = true;
					}
				}
				if ( count( $hits ) >= 2 ) {
					$out['intent'] = 'multi';
					return $out;
				}
			}
			$scored = Parser::match_species( $words, $pool );
			foreach ( array_slice( $scored, 0, 3 ) as $s ) {
				$out['candidates'][] = array(
					'line_id' => (int) $pool[ $s['index'] ]['line_id'],
					'name'    => (string) $s['name'],
					'score'   => round( $s['score'], 3 ),
				);
			}
			$top    = $scored ? $scored[0] : null;
			$second = isset( $scored[1] ) ? $scored[1]['score'] : 0.0;
			if ( $top && $top['score'] >= self::MIN_SCORE ) {
				$out['score'] = round( $top['score'], 3 );
				$pick         = (int) $pool[ $top['index'] ]['line_id'];
				if ( 1 === count( $scored ) || $top['score'] - $second >= self::MIN_GAP ) {
					$out['line_id'] = $pick;
				} else {
					// Lines alike (one fish in two sizes): the size said tells them apart.
					$alike = array();
					foreach ( $scored as $s ) {
						if ( $top['score'] - $s['score'] < self::MIN_GAP ) {
							$alike[] = (int) $pool[ $s['index'] ]['line_id'];
						}
					}
					$by_size = self::by_size( $alike, $by_id, $out['size'], $out['inches'] );
					if ( $by_size > 0 ) {
						$out['line_id'] = $by_size;
					} else {
						$out['needs'][] = 'species';
					}
				}
			} else {
				$out['score']        = $top ? round( $top['score'], 3 ) : 0.0;
				$out['not_on_order'] = ucwords( implode( ' ', $words ) );
				$out['needs'][]      = 'species';
			}
		} else {
			$out['needs'][] = 'species';
		}

		// 9. What still has to be asked.
		if ( 'bag' === $out['intent'] ) {
			$out['split'] = self::split_reading( $out['inches'], $out['qty'], $sizes );
			if ( null !== $out['split'] ) {
				$out['needs'][] = 'split'; // "24 inch": 2 fish · 4 in? Asked, never taken (0.46.38.1).
			} elseif ( $out['size'] && ! empty( $out['size']['ask'] ) ) {
				$out['needs'][] = 'size';
			}
			if ( $out['unknown_tanks'] || $out['not_spa'] ) {
				$out['needs'][] = 'tank';
			}
		}
		$out['needs'] = array_values( array_unique( $out['needs'] ) );
		return $out;
	}

	/**
	 * Of lines alike, the one whose size holds what was said (pure): the
	 * size word's slug, else the inches within the line's size label.
	 * 0 when none or more than one does.
	 *
	 * @param int[]      $ids    Line ids.
	 * @param array      $by_id  Lines by id.
	 * @param array|null $size   The size heard.
	 * @param float|null $inches The inches heard.
	 * @return int
	 */
	private static function by_size( array $ids, array $by_id, $size, $inches ) {
		$fits = array();
		foreach ( $ids as $id ) {
			$line = $by_id[ $id ] ?? null;
			if ( ! $line ) {
				continue;
			}
			if ( $size && '' !== (string) $size['slug'] && (string) $size['slug'] === (string) ( $line['size_slug'] ?? '' ) ) {
				$fits[] = $id;
				continue;
			}
			$range = Parser::size_range( (string) ( $line['size_label'] ?? '' ) );
			if ( null !== $inches && null !== $range && $inches >= $range[0] && $inches <= $range[1] ) {
				$fits[] = $id;
			}
		}
		return 1 === count( $fits ) ? $fits[0] : 0;
	}

	/**
	 * A bare run of number words as a tank (pure): the whole run ("five
	 * eleven", "5 11", "511"), else a count followed by a tank ("three
	 * 511" — three into 511). Number words only for a tank in the layout
	 * ("two six line wrasse" is no Tank 206); three digits typed always
	 * (then it may be a tank that is not there).
	 *
	 * @param string[] $tokens Tokens.
	 * @param int[]    $run    The run.
	 * @param array    $known  number → tank.
	 * @return array{number: int, count: int|null}|null
	 */
	private static function bare_tank( array $tokens, array $run, array $known ) {
		$words  = self::pick( $tokens, $run );
		$number = Parser::tank_value( $words );
		if ( null !== $number && ( ( count( $run ) >= 2 && isset( $known[ $number ] ) ) || ( 1 === count( $run ) && strlen( (string) $tokens[ $run[0] ] ) >= 3 ) ) ) {
			return array(
				'number' => $number,
				'count'  => null,
			);
		}
		for ( $k = 1; $k < count( $run ); $k++ ) {
			$tail = Parser::tank_value( array_slice( $words, $k ) );
			if ( null !== $tail && isset( $known[ $tail ] ) ) {
				$q = Parser::qty_from_run( $tokens, array_slice( $run, 0, $k ) );
				return array(
					'number' => $tail,
					'count'  => $q && count( $q['used'] ) === $k ? (int) $q['value'] : null,
				);
			}
		}
		return null;
	}

	/**
	 * The question for a size of 10 inches or more, above the phone's
	 * largest inch choice (pure, 0.46.38.1): "24 inch" may be "two four
	 * inch" run together by the speech engine. Never taken as said:
	 *   - the split reading (2 fish · 4 in; "24 and a half" → 2 · 4.5) when
	 *     the whole inches are two digits and neither is 0;
	 *   - the whole reading (the count said just before the size — "a", "1",
	 *     "3" — else 1 · 24 in) only when a size on the list holds it.
	 * Null when neither can be offered ("20 inch", "245 inch" with no size
	 * holding them): then the size itself is asked. A count said before the
	 * size never stops the question.
	 *
	 * @param float|null $inches The inches heard.
	 * @param int|null   $qty    The count heard apart from the size.
	 * @param array[]    $sizes  The standard sizes.
	 * @return array{qty: int|null, inches: float|null, size: array|null, whole: array|null}|null
	 *         qty/inches/size: the split (null when none); whole: qty, inches, slug, label.
	 */
	public static function split_reading( $inches, $qty, array $sizes ) {
		if ( null === $inches || (float) $inches < 10.0 || (float) $inches <= self::MAX_INCH_CHOICE ) {
			return null;
		}
		$inches = (float) $inches;
		$tens   = (int) floor( $inches );
		$part   = $inches - $tens; // "24 and a half": 2 fish · 4.5 in.
		$as_one = Parser::size_for_inches( $inches, $sizes );
		$whole  = empty( $as_one['ask'] ) ? array(
			'qty'    => null === $qty ? 1 : (int) $qty,
			'inches' => $inches,
			'slug'   => (string) $as_one['slug'],
			'label'  => (string) $as_one['label'],
		) : null;
		$can    = $tens <= 99 && 0 !== $tens % 10;
		if ( ! $can && null === $whole ) {
			return null; // Nothing to offer: the size is asked ("20 inch", "245 inch" with no size holding it).
		}
		$split = $can ? (float) ( $tens % 10 ) + $part : null;
		return array(
			'qty'    => $can ? (int) floor( $tens / 10 ) : null,
			'inches' => $split,
			'size'   => $can ? Parser::size_for_inches( $split, $sizes ) : null,
			'whole'  => $whole,
		);
	}

	/**
	 * A sentence's fractions of an inch as a speech engine or a keyboard
	 * writes them, as decimals (pure, 0.46.38.1): "4 1/2" / "4-1/2" / "4½" /
	 * "4 ½" → "4.5". Plain string work and an ASCII-only pattern: the
	 * half sign is turned into " 1/2" by str_replace() first.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function halves( $text ) {
		$text = str_replace( "\xC2\xBD", ' 1/2', (string) $text ); // The half sign (U+00BD) in UTF-8.
		return (string) preg_replace( '/(\d)[ \t-]+1\/2(?![\d\/])/', '$1.5', $text );
	}

	/**
	 * The tokens of a bag sentence: Parser's (inch marks, "check in"),
	 * with "two and a half" → 2.5 and "two point five" → 2.5; "4 1/2" →
	 * 4.5 (halves()); "twenty four inch" → "24 inch", so a count and a size
	 * run together are asked about like "24 inch" (0.46.38.1).
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function tokens( $text ) {
		$tokens = Parser::check_in_tokens( Parser::tokenize( Parser::inch_marks( self::halves( (string) $text ) ) ) );
		$n      = count( $tokens );
		for ( $i = 1; $i + 1 < $n; $i++ ) {
			// "2 for inch", "3 to inch": how a speech engine writes "four" and "two" before an inch word.
			if ( in_array( $tokens[ $i + 1 ], array( 'inch', 'inches' ), true ) && isset( self::SOUNDS_LIKE[ $tokens[ $i ] ] ) ) {
				$tokens[ $i ] = self::SOUNDS_LIKE[ $tokens[ $i ] ];
			}
		}
		return self::joined( $tokens );
	}

	/**
	 * Number words run together into one token (pure): "twenty four inch"
	 * → "24 inch", "two and a half" → 2.5, "two point five" → 2.5, "didnt"
	 * → "did not". Running it twice changes nothing.
	 *
	 * @param string[] $tokens Tokens.
	 * @return string[]
	 */
	private static function joined( array $tokens ) {
		$out    = array();
		$n      = count( $tokens );
		for ( $i = 0; $i < $n; $i++ ) {
			$value = self::number_of( $tokens[ $i ] );
			if ( null !== $value && $value >= 20 && $value <= 90 && 0 === $value % 10 && ! ctype_digit( (string) $tokens[ $i ] ) && $i + 2 < $n && null !== self::number_of( $tokens[ $i + 1 ] ) && self::number_of( $tokens[ $i + 1 ] ) >= 1 && self::number_of( $tokens[ $i + 1 ] ) <= 9 && ! ctype_digit( (string) $tokens[ $i + 1 ] ) && in_array( $tokens[ $i + 2 ], array( 'inch', 'inches' ), true ) ) {
				$out[] = (string) ( $value + self::number_of( $tokens[ $i + 1 ] ) ); // "twenty four inch" = "24 inch".
				$i++;
				continue;
			}
			if ( null !== $value && $i + 3 < $n && 'and' === $tokens[ $i + 1 ] && 'a' === $tokens[ $i + 2 ] && 'half' === $tokens[ $i + 3 ] ) {
				$out[] = $value . '.5';
				$i    += 3;
				continue;
			}
			if ( null !== $value && $i + 2 < $n && 'point' === $tokens[ $i + 1 ] && null !== self::number_of( $tokens[ $i + 2 ] ) && self::number_of( $tokens[ $i + 2 ] ) < 10 ) {
				$out[] = $value . '.' . self::number_of( $tokens[ $i + 2 ] );
				$i    += 2;
				continue;
			}
			if ( 'didnt' === $tokens[ $i ] ) {
				$out[] = 'did';
				$out[] = 'not';
				continue;
			}
			$out[] = $tokens[ $i ];
		}
		return $out;
	}

	/**
	 * The tokens that are a number word of a fish's name (pure): "six" in
	 * "six line wrasse" when a line is called that.
	 *
	 * @param string[] $tokens Tokens.
	 * @param array    $pairs  "6 line" => true, from the order's lines.
	 * @return array Token index => true.
	 */
	private static function named( array $tokens, array $pairs ) {
		$named = array();
		$n     = count( $tokens );
		for ( $i = 0; $pairs && $i + 1 < $n; $i++ ) {
			$value = self::number_of( $tokens[ $i ] );
			if ( null !== $value && isset( $pairs[ $value . ' ' . $tokens[ $i + 1 ] ] ) ) {
				$named[ $i ] = true;
			}
		}
		return $named;
	}

	/**
	 * "in" after a number read as inches (pure, 0.46.38.1): only when the
	 * words after it start the name of a fish on the order ("a 4 in six
	 * line wrasse", "2 4 in purple firefish", "3 4 in tank test blenny" —
	 * scored like the fish itself), and only when a count was said before
	 * the size ("a", "2") or the size is above the phone's inch choices
	 * ("24 in purple firefish", asked about as "2 fish · 4 in"). Never a
	 * place: "2 in 511", "2 in tank 522", "2 in spa 521", "2 in QT 521" —
	 * one word and then a number is a tank, whatever the word. "3 in six
	 * line wrasse" with no count stays 3 fish, as before. The word becomes
	 * "inch" in place, so no number is ever dropped.
	 *
	 * @param string[] $tokens Tokens.
	 * @param array    $named  named().
	 * @param array    $pool   Unpack::candidates() of the order's lines.
	 * @return string[]
	 */
	private static function inch_in( array $tokens, array $named, array $pool ) {
		$n = count( $tokens );
		for ( $i = 1; $i + 1 < $n; $i++ ) {
			$size  = $tokens[ $i - 1 ];
			$sound = 'in' === $tokens[ $i ] && isset( self::SOUNDS_LIKE[ $size ] ) && $i >= 2 && Parser::is_number_token( $tokens[ $i - 2 ] ) && ! isset( $named[ $i - 2 ] );
			if ( $sound ) {
				$size = self::SOUNDS_LIKE[ $size ]; // "2 for in purple firefish": 2 fish · 4 in, when a fish follows.
			}
			if ( 'in' !== $tokens[ $i ] || isset( $named[ $i - 1 ] ) || ( ! Parser::is_number_token( $size ) && ! Parser::is_decimal_token( $size ) ) ) {
				continue;
			}
			$before  = $i >= 2 ? $tokens[ $i - 2 ] : '';
			$counted = '' !== $before && ! isset( $named[ $i - 2 ] ) && ( in_array( $before, array( 'a', 'an' ), true ) || Parser::is_number_token( $before ) );
			$value   = Parser::is_decimal_token( $size ) ? (float) $size : (float) self::number_of( $size );
			if ( ! $counted && $value <= self::MAX_INCH_CHOICE ) {
				continue; // "3 in six line wrasse": 3 fish, as it always read.
			}
			$next = $i + 1;
			while ( $next + 1 < $n && in_array( $tokens[ $next ], array( 'the', 'of' ), true ) ) {
				$next++; // "a 4 in the six line wrasse": the name starts after "the".
			}
			if ( Parser::is_number_token( $tokens[ $next ] ) || Parser::is_decimal_token( $tokens[ $next ] ) ) {
				$name = isset( $named[ $next ] ); // "2 in 511" is a tank; "a 4 in six line wrasse" a name.
			} else {
				$name = self::starts_name( $tokens, $next, $pool );
			}
			if ( $name ) {
				$tokens[ $i - 1 ] = $size;
				$tokens[ $i ]     = 'inch';
			}
		}
		return $tokens;
	}

	/**
	 * Whether the words from $from on start the name of a fish on the order
	 * (pure, 0.46.38.1), a leading "the" / "of" skipped: the run of name words there ("tank" may be one:
	 * Tank Test Blenny) scored like the fish itself. One word and then a
	 * number is a place ("spa 521", "QT 512", "thank 521"), never a name.
	 *
	 * @param string[] $tokens Tokens.
	 * @param int      $from   First index.
	 * @param array    $pool   Unpack::candidates().
	 * @return bool
	 */
	private static function starts_name( array $tokens, $from, array $pool ) {
		$n     = count( $tokens );
		$words = array();
		$k     = $from;
		while ( $k < $n && in_array( $tokens[ $k ], array( 'the', 'of' ), true ) ) {
			$k++; // "a 4 in the six line wrasse" (0.46.38.1): "the" / "of" before a name is no word of it.
		}
		for ( ; $k < $n && count( $words ) < Parser::MAX_SPECIES_WORDS; $k++ ) {
			$t = $tokens[ $k ];
			if ( in_array( $t, array( 'tank', 'tanks' ), true ) ) {
				$words[] = $t;
				continue;
			}
			if ( Parser::is_number_token( $t ) || Parser::is_decimal_token( $t ) || in_array( $t, self::NOT_NAME, true ) || in_array( $t, Parser::FILLER_WORDS, true ) || Parser::is_verb( $t ) || Parser::is_day_word( $t ) ) {
				break;
			}
			$words[] = $t;
		}
		$plain = array_diff( $words, array( 'tank', 'tanks' ) );
		if ( ! $plain || ( 1 === count( $words ) && $k < $n && ( Parser::is_number_token( $tokens[ $k ] ) || Parser::is_decimal_token( $tokens[ $k ] ) ) ) ) {
			return false;
		}
		$scored = Parser::match_species( $words, $pool );
		return $scored && $scored[0]['score'] >= self::MIN_SCORE;
	}

	/**
	 * A token's whole number (digits or a number word), else null.
	 *
	 * @param string $token Token.
	 * @return int|null
	 */
	private static function number_of( $token ) {
		return Parser::token_value( (string) $token );
	}

	/**
	 * The tokens at some indexes.
	 *
	 * @param string[] $tokens  Tokens.
	 * @param int[]    $indexes Indexes.
	 * @return string[]
	 */
	private static function pick( array $tokens, array $indexes ) {
		$out = array();
		foreach ( $indexes as $i ) {
			$out[] = $tokens[ $i ];
		}
		return $out;
	}
}
