<?php
/**
 * The events: the two built into the old plugin (still filterable through
 * `fhe_events`, as before) and the drawings the owner adds on the Events
 * screen (option fishotel_events_custom), which use the same wheel page.
 *
 * Each event: title, type ('game' default / 'wheel'), file (in games/),
 * min_secs and max_score (games), prize (drawings), reads (older slugs
 * whose scores also belong to it — frenzy also reads 'fishmas').
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events;

defined( 'ABSPATH' ) || exit;

/**
 * Class Catalog
 */
class Catalog {

	/**
	 * The owner's drawings.
	 *
	 * @var string
	 */
	const CUSTOM_OPTION = 'fishotel_events_custom';

	/**
	 * Slugs no new drawing may take (older slugs, the site's own addresses).
	 *
	 * @var string[]
	 */
	const RESERVED = array( 'fishmas', 'giveaways', 'play', 'wp-admin', 'wp-json', 'admin', 'login', 'feed', 'list', 'contest' );

	/**
	 * The series name on every game page (filter fhe_series, as before).
	 *
	 * @return string
	 */
	public static function series() {
		return (string) apply_filters( 'fhe_series', 'FisHotel\'s Holiday Splash' );
	}

	/**
	 * The two events of the old plugin, as it defined them.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'frenzy' => array(
				'title'     => 'Holiday Feeding Frenzy',
				'file'      => 'frenzy.html',
				'min_secs'  => 18,
				'max_score' => 10000,
				'reads'     => array( 'fishmas' ),
			),
			'finale' => array(
				'title' => 'Holiday Grand Finale Drawing',
				'type'  => 'wheel',
				'file'  => 'wheel.html',
				'prize' => '$50 FisHotel gift card',
				'words' => array(
					'kicker' => self::series() . ' · Grand Finale',
					'tag'    => self::series() . ' winner',
					'cheer'  => 'Happy holidays!',
					'when'   => 'The wheel spins live on Dec 22.',
				),
			),
		);
	}

	/**
	 * The words a wheel page shows around its title: the built-in drawing
	 * keeps its holiday words; a drawing the owner adds shows its own title
	 * and plain words.
	 *
	 * @param array $ev Event.
	 * @return array{kicker: string, tag: string, cheer: string, when: string}
	 */
	public static function wheel_words( array $ev ) {
		$w = isset( $ev['words'] ) && is_array( $ev['words'] ) ? $ev['words'] : array();
		return array(
			'kicker' => (string) ( $w['kicker'] ?? ( $ev['title'] ?? '' ) ),
			'tag'    => (string) ( $w['tag'] ?? 'Winner' ),
			'cheer'  => (string) ( $w['cheer'] ?? 'Congratulations!' ),
			'when'   => (string) ( $w['when'] ?? 'The wheel spins live on this page.' ),
		);
	}

	/**
	 * The owner's drawings as stored.
	 *
	 * @return array
	 */
	public static function custom() {
		$stored = get_option( self::CUSTOM_OPTION, array() );
		$out    = array();
		foreach ( is_array( $stored ) ? $stored : array() as $slug => $ev ) {
			if ( is_array( $ev ) && preg_match( '/^[a-z0-9-]{2,40}$/', (string) $slug ) ) {
				$out[ $slug ] = array(
					'title' => (string) ( $ev['title'] ?? $slug ),
					'type'  => 'wheel',
					'file'  => 'wheel.html',
					'prize' => (string) ( $ev['prize'] ?? '' ),
					'added' => (string) ( $ev['added'] ?? '' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Every event: built in, then the owner's, through the old filter.
	 *
	 * @return array
	 */
	public static function all() {
		$all = apply_filters( 'fhe_events', self::defaults() + self::custom() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * One event (null when there is none).
	 *
	 * @param string $slug Slug.
	 * @return array|null
	 */
	public static function get( $slug ) {
		$all = self::all();
		return isset( $all[ $slug ] ) && is_array( $all[ $slug ] ) ? $all[ $slug ] : null;
	}

	/**
	 * 'game' or 'wheel'.
	 *
	 * @param array|null $ev Event.
	 * @return string
	 */
	public static function type( $ev ) {
		return is_array( $ev ) && isset( $ev['type'] ) && 'wheel' === $ev['type'] ? 'wheel' : 'game';
	}

	/**
	 * The slugs whose scores belong to an event: its own, then older ones.
	 *
	 * @param string $slug Slug.
	 * @return string[]
	 */
	public static function reads( $slug ) {
		$ev    = self::get( $slug );
		$slugs = array( (string) $slug );
		if ( $ev && ! empty( $ev['reads'] ) ) {
			foreach ( (array) $ev['reads'] as $old ) {
				$old = (string) $old;
				if ( '' !== $old && ! in_array( $old, $slugs, true ) ) {
					$slugs[] = $old;
				}
			}
		}
		return $slugs;
	}

	/**
	 * Every slug an event claims (its own and its older ones).
	 *
	 * @return string[]
	 */
	public static function claimed() {
		$out = array();
		foreach ( array_keys( self::all() ) as $slug ) {
			$out = array_merge( $out, self::reads( (string) $slug ) );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Add a drawing (title, prize, slug).
	 *
	 * @param string $title Title.
	 * @param string $prize Prize.
	 * @param string $slug  Slug.
	 * @return array{error: string, slug: string}
	 */
	public static function add_drawing( $title, $prize, $slug ) {
		$title = Wheel::clean_text( $title, 80 );
		$prize = Wheel::clean_text( $prize, 80 );
		$slug  = strtolower( trim( (string) $slug ) );
		if ( '' === $title ) {
			return array( 'error' => 'fhe_title', 'slug' => $slug );
		}
		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{1,39}$/', $slug ) ) {
			return array( 'error' => 'fhe_slug', 'slug' => $slug );
		}
		if ( in_array( $slug, self::RESERVED, true ) || in_array( $slug, self::claimed(), true ) || 0 === strpos( $slug, 'record-' ) ) {
			return array( 'error' => 'fhe_slug_taken', 'slug' => $slug );
		}
		// An event's web address word shares /giveaways/<word>/ with drawings.
		if ( class_exists( Core\Contest_Store::class ) && in_array( $slug, Core\Contest_Store::event_shorts(), true ) ) {
			return array( 'error' => 'fhe_slug_taken', 'slug' => $slug );
		}
		// Stored data no event uses keeps its name, so it stays listed
		// (and is never taken over by a new drawing).
		if ( in_array( $slug, array_map( 'strval', array_column( Store::table_slugs(), 'event' ) ), true ) || false !== get_option( 'fhe_wheel_' . $slug, false ) ) {
			return array( 'error' => 'fhe_slug_taken', 'slug' => $slug );
		}
		$stored = get_option( self::CUSTOM_OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$stored[ $slug ] = array(
			'title' => $title,
			'prize' => $prize,
			'added' => current_time( 'mysql' ),
		);
		update_option( self::CUSTOM_OPTION, $stored, false );
		return array( 'error' => '', 'slug' => $slug );
	}

	/**
	 * The page file of an event, inside games/ only.
	 *
	 * @param array $ev Event.
	 * @return string Path ('' when there is none).
	 */
	public static function file_path( array $ev ) {
		$file = basename( (string) ( $ev['file'] ?? '' ) );
		if ( '' === $file ) {
			return '';
		}
		$path = Events::path() . 'games/' . $file;
		return is_readable( $path ) ? $path : '';
	}
}
