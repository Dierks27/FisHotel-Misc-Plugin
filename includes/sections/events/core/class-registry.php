<?php
/**
 * Finds the module folders: kinds/<id>/kind.php, styles/<id>/style.json,
 * themes/<id>/theme.json — under the section, and under any other base
 * folder given by the filter fishotel_events_module_dirs (the tests add
 * tests/fixtures/). There is no list to edit. A folder that breaks a rule
 * is skipped and named (skipped(), shown on the Events tab), never loaded
 * half-way.
 *
 * Nothing here runs while the old plugin is loaded: Events::boot() stands
 * down before it, so not even a folder is looked for.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Core;

use FisHotel\Misc\Sections\Events\Events;

defined( 'ABSPATH' ) || exit;

/**
 * Class Registry
 */
final class Registry {

	/**
	 * The places core prints, empty, on its pages (a theme fills them).
	 *
	 * @var string[]
	 */
	const PLACES = array( 'head', 'foot', 'stage-frame', 'card-corner', 'contests', 'days', 'aside' );

	/**
	 * What a kind's view shows; what a style fits.
	 *
	 * @var string[]
	 */
	const SHOWS = array( 'names', 'guesses', 'scores' );

	/**
	 * The field types a kind's fields() may use.
	 *
	 * @var string[]
	 */
	const FIELD_TYPES = array( 'text', 'number', 'select', 'radio', 'textarea', 'date', 'datetime-local', 'checkbox', 'url', 'hidden' );

	/**
	 * A folder name (= id): lower-case letters and digits, parts joined by
	 * single dashes, starting with a letter ('top-score'; never 'a-' or 'a--b').
	 *
	 * @var string
	 */
	const ID_RULE = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';

	/**
	 * The namespace kinds live under.
	 *
	 * @var string
	 */
	const KINDS_NS = 'FisHotel\\Misc\\Sections\\Events\\Kinds\\';

	/**
	 * Found this request.
	 *
	 * @var array|null
	 */
	private static $kinds = null;

	/**
	 * The folder of each kind found: id => [ dir, url ].
	 *
	 * @var array
	 */
	private static $kind_dirs = array();

	/**
	 * Kinds whose boot() threw: id => reason. Kept across reset(): the
	 * object (and whatever hooks it added) stays for the request.
	 *
	 * @var array
	 */
	private static $boot_failed = array();

	/**
	 * The kind.php of each kind whose boot() threw (id => file), so only that
	 * folder is held back, not a later one with the same id.
	 *
	 * @var array
	 */
	private static $kind_dirs_failed = array();

	/**
	 * Kind objects whose boot() ran (spl_object_hash => true), so no kind
	 * boots twice in a request.
	 *
	 * @var array
	 */
	private static $boot_done = array();

	/**
	 * Found this request.
	 *
	 * @var array|null
	 */
	private static $styles = null;

	/**
	 * Found this request.
	 *
	 * @var array|null
	 */
	private static $themes = null;

	/**
	 * 'kinds/x' => reason.
	 *
	 * @var array
	 */
	private static $skipped = array();

	/**
	 * kind.php files already required (path => what it returned), so a
	 * file is required once per request whatever reset() does.
	 *
	 * @var array
	 */
	private static $loaded = array();

	/**
	 * Whether boot() ran.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * The folder a kind was found in ('' when it is not found): its
	 * assets() files are relative to it.
	 *
	 * @param string $id Kind id.
	 * @return string Folder ending in '/'.
	 */
	public static function kind_dir( $id ) {
		self::kinds();
		return isset( self::$kind_dirs[ $id ] ) ? self::$kind_dirs[ $id ][0] : '';
	}

	/**
	 * The web address of a kind's folder, ending in '/' ('' when it is not
	 * found or lies outside the plugin): enqueue kind_url( $id ) . 'js/admin.js'.
	 *
	 * @param string $id Kind id.
	 * @return string
	 */
	public static function kind_url( $id ) {
		self::kinds();
		return isset( self::$kind_dirs[ $id ] ) ? self::$kind_dirs[ $id ][1] : '';
	}

	/**
	 * Forget what was found (tests; a later call looks again).
	 */
	public static function reset() {
		self::$kinds     = null;
		self::$kind_dirs = array();
		self::$styles  = null;
		self::$themes  = null;
		self::$skipped = array();
	}

	/**
	 * The base folders to look in, each ending in '/'.
	 *
	 * @return string[]
	 */
	public static function dirs() {
		$out = array();
		foreach ( (array) apply_filters( 'fishotel_events_module_dirs', array( Events::path() ) ) as $d ) {
			if ( is_string( $d ) && '' !== $d ) {
				$out[] = rtrim( $d, '/\\' ) . '/';
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The namespace part of a kind id: 'top-score' → 'Top_Score'.
	 *
	 * @param string $id Id.
	 * @return string
	 */
	public static function ns_for( $id ) {
		return implode( '_', array_map( 'ucfirst', explode( '-', (string) $id ) ) );
	}

	/**
	 * A folder's web address ('' outside the plugin).
	 *
	 * @param string $dir Folder ending in '/'.
	 * @return string
	 */
	public static function url_for( $dir ) {
		$base = FISHOTEL_MISC_PATH;
		return 0 === strpos( $dir, $base ) ? FISHOTEL_MISC_URL . substr( $dir, strlen( $base ) ) : '';
	}

	/**
	 * Every folder of one sort, in order: id => folder.
	 *
	 * @param string $what kinds | styles | themes.
	 * @return array[] [ [ id, dir ] ].
	 */
	private static function folders( $what ) {
		$out = array();
		foreach ( self::dirs() as $base ) {
			$list = glob( $base . $what . '/*', GLOB_ONLYDIR );
			$list = is_array( $list ) ? $list : array();
			sort( $list );
			foreach ( $list as $dir ) {
				$out[] = array( basename( $dir ), $dir . '/' );
			}
		}
		return $out;
	}

	/**
	 * Note a skipped folder.
	 *
	 * @param string $key    'kinds/x'.
	 * @param string $reason Sentence.
	 */
	private static function skip( $key, $reason ) {
		if ( ! isset( self::$skipped[ $key ] ) ) {
			self::$skipped[ $key ] = $reason;
		}
	}

	/**
	 * Require a kind.php and give back what it returned.
	 *
	 * @param string $file File.
	 * @return mixed
	 */
	private static function load_file( $file ) {
		return require $file;
	}

	/**
	 * The kinds found: id => Kind.
	 *
	 * @return Kind[]
	 */
	public static function kinds() {
		if ( null !== self::$kinds ) {
			return self::$kinds;
		}
		$out = array();
		foreach ( self::folders( 'kinds' ) as $f ) {
			list( $id, $dir ) = $f;
			$key              = 'kinds/' . $id;
			$file             = $dir . 'kind.php';
			$class            = self::KINDS_NS . self::ns_for( $id ) . '\\Kind';
			if ( ! preg_match( self::ID_RULE, $id ) ) {
				self::skip( $key, __( 'The folder name must be lower-case letters and digits, starting with a letter, with single dashes between parts.', 'fishotel-misc-plugin' ) );
				continue;
			}
			if ( ! is_file( $file ) ) {
				self::skip( $key, __( 'It has no kind.php.', 'fishotel-misc-plugin' ) );
				continue;
			}
			if ( isset( $out[ $id ] ) ) {
				self::skip( $key, __( 'Another folder already has this name; only the first one is used.', 'fishotel-misc-plugin' ) );
				continue;
			}
			if ( isset( self::$boot_failed[ $id ] ) && isset( self::$kind_dirs_failed[ $id ] ) && self::$kind_dirs_failed[ $id ] === $file ) {
				self::skip( $key, self::$boot_failed[ $id ] );
				continue;
			}
			if ( ! array_key_exists( $file, self::$loaded ) ) {
				if ( class_exists( $class, false ) ) {
					// Its own test may have required this very kind.php first: use that class. A class of
					// this name from any other file is another folder's (or another plugin's): skipped.
					$from = ( new \ReflectionClass( $class ) )->getFileName();
					if ( false === $from || realpath( $from ) !== realpath( $file ) ) {
						self::skip( $key, __( 'Another folder already has this name; only the first one is used.', 'fishotel-misc-plugin' ) );
						continue;
					}
					try {
						self::$loaded[ $file ] = new $class();
					} catch ( \Throwable $e ) {
						self::$loaded[ $file ] = null;
					}
				} else {
					try {
						self::$loaded[ $file ] = self::load_file( $file );
					} catch ( \Throwable $e ) {
						self::$loaded[ $file ] = null;
						/* translators: %d: line number */
						self::skip( $key, sprintf( __( 'Its kind.php has an error on line %d, so it was not loaded.', 'fishotel-misc-plugin' ), $e->getLine() ) );
						continue;
					}
				}
			}
			$obj = self::$loaded[ $file ];
			if ( ! $obj instanceof Kind ) {
				self::skip( $key, __( 'Its kind.php must end with "return new Kind();" for a class that extends Core\Kind_Base.', 'fishotel-misc-plugin' ) );
				continue;
			}
			if ( get_class( $obj ) !== $class ) {
				/* translators: %s: class name */
				self::skip( $key, sprintf( __( 'Its class must be %s.', 'fishotel-misc-plugin' ), $class ) );
				continue;
			}
			$why = self::kind_problem( $obj, $id );
			if ( '' !== $why ) {
				self::skip( $key, $why );
				continue;
			}
			$out[ $id ]              = $obj;
			self::$kind_dirs[ $id ] = array( $dir, self::url_for( $dir ) );
		}
		self::$kinds = $out;
		return $out;
	}

	/**
	 * What is wrong with a loaded kind's manifest ('' when nothing): its
	 * id(), label(), shows() and ranked_grows() are asked inside a catch, so
	 * a kind that throws is skipped instead of taking every page down.
	 *
	 * @param Kind   $obj Kind.
	 * @param string $id  Folder name.
	 * @return string
	 */
	private static function kind_problem( Kind $obj, $id ) {
		try {
			if ( $obj->id() !== $id ) {
				return __( 'Its id() must be the folder name.', 'fishotel-misc-plugin' );
			}
			$label = $obj->label();
			if ( ! is_string( $label ) || '' === trim( $label ) ) {
				return __( 'Its label() is empty.', 'fishotel-misc-plugin' );
			}
			if ( ! in_array( $obj->shows(), self::SHOWS, true ) ) {
				return __( 'Its shows() must be names, guesses or scores.', 'fishotel-misc-plugin' );
			}
			if ( ! is_bool( $obj->ranked_grows() ) ) {
				return __( 'Its ranked_grows() must be true or false.', 'fishotel-misc-plugin' );
			}
		} catch ( \Throwable $e ) {
			/* translators: %d: line number */
			return sprintf( __( 'Asking it its name stopped with an error on line %d, so it was not loaded.', 'fishotel-misc-plugin' ), $e->getLine() );
		}
		return '';
	}

	/**
	 * A manifest read as an array (null when it does not read).
	 *
	 * @param string $file File.
	 * @return array|null
	 */
	private static function manifest( $file ) {
		if ( ! is_file( $file ) ) {
			return null;
		}
		$m = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return is_array( $m ) ? $m : null;
	}

	/**
	 * The styles found (plain is built into stage.js and is not listed):
	 * id => [ id, label, fits[], js, css, dir, url ].
	 *
	 * @return array
	 */
	public static function styles() {
		if ( null !== self::$styles ) {
			return self::$styles;
		}
		$out = array();
		foreach ( self::folders( 'styles' ) as $f ) {
			list( $id, $dir ) = $f;
			$key              = 'styles/' . $id;
			if ( ! preg_match( self::ID_RULE, $id ) ) {
				self::skip( $key, __( 'The folder name must be lower-case letters and digits, starting with a letter, with single dashes between parts.', 'fishotel-misc-plugin' ) );
				continue;
			}
			if ( 'plain' === $id ) {
				self::skip( $key, __( 'Plain is built in; give this style another name.', 'fishotel-misc-plugin' ) );
				continue;
			}
			if ( isset( $out[ $id ] ) ) {
				self::skip( $key, __( 'Another folder already has this name; only the first one is used.', 'fishotel-misc-plugin' ) );
				continue;
			}
			if ( ! is_file( $dir . 'style.json' ) ) {
				self::skip( $key, __( 'It has no style.json.', 'fishotel-misc-plugin' ) );
				continue;
			}
			$m = self::manifest( $dir . 'style.json' );
			if ( null === $m ) {
				self::skip( $key, __( 'Its style.json does not read as JSON.', 'fishotel-misc-plugin' ) );
				continue;
			}
			if ( ( $m['id'] ?? null ) !== $id ) {
				self::skip( $key, __( 'The id in style.json must be the folder name.', 'fishotel-misc-plugin' ) );
				continue;
			}
			if ( ! isset( $m['label'] ) || ! is_string( $m['label'] ) || '' === trim( $m['label'] ) ) {
				self::skip( $key, __( 'Its style.json has no label.', 'fishotel-misc-plugin' ) );
				continue;
			}
			$fits = isset( $m['fits'] ) && is_array( $m['fits'] ) ? array_values( $m['fits'] ) : array();
			if ( ! $fits || array_diff( $fits, self::SHOWS ) ) {
				self::skip( $key, __( 'Its fits must list names, guesses and / or scores.', 'fishotel-misc-plugin' ) );
				continue;
			}
			$js = isset( $m['js'] ) && is_string( $m['js'] ) ? $m['js'] : '';
			if ( ! preg_match( '/^[\w-]+\.js$/', $js ) || ! is_file( $dir . $js ) ) {
				self::skip( $key, __( 'Its js must be a .js file in the folder.', 'fishotel-misc-plugin' ) );
				continue;
			}
			$css = isset( $m['css'] ) && is_string( $m['css'] ) ? $m['css'] : '';
			if ( '' !== $css && ( ! preg_match( '/^[\w-]+\.css$/', $css ) || ! is_file( $dir . $css ) ) ) {
				self::skip( $key, __( 'Its css must be empty or a .css file in the folder.', 'fishotel-misc-plugin' ) );
				continue;
			}
			$out[ $id ] = array(
				'id'    => $id,
				'label' => trim( $m['label'] ),
				'fits'  => $fits,
				'js'    => $js,
				'css'   => $css,
				'dir'   => $dir,
				'url'   => self::url_for( $dir ),
			);
		}
		self::$styles = $out;
		return $out;
	}

	/**
	 * The themes found: id => [ id, label, places{}, pairs[], dir, url ].
	 *
	 * @return array
	 */
	public static function themes() {
		if ( null !== self::$themes ) {
			return self::$themes;
		}
		$out = array();
		foreach ( self::folders( 'themes' ) as $f ) {
			list( $id, $dir ) = $f;
			$key              = 'themes/' . $id;
			if ( ! preg_match( self::ID_RULE, $id ) ) {
				self::skip( $key, __( 'The folder name must be lower-case letters and digits, starting with a letter, with single dashes between parts.', 'fishotel-misc-plugin' ) );
				continue;
			}
			if ( isset( $out[ $id ] ) ) {
				self::skip( $key, __( 'Another folder already has this name; only the first one is used.', 'fishotel-misc-plugin' ) );
				continue;
			}
			$m = self::manifest( $dir . 'theme.json' );
			if ( null === $m ) {
				self::skip( $key, __( 'It has no theme.json that reads as JSON.', 'fishotel-misc-plugin' ) );
				continue;
			}
			if ( ( $m['id'] ?? null ) !== $id ) {
				self::skip( $key, __( 'The id in theme.json must be the folder name.', 'fishotel-misc-plugin' ) );
				continue;
			}
			if ( ! isset( $m['label'] ) || ! is_string( $m['label'] ) || '' === trim( $m['label'] ) ) {
				self::skip( $key, __( 'Its theme.json has no label.', 'fishotel-misc-plugin' ) );
				continue;
			}
			$places = isset( $m['places'] ) ? $m['places'] : array();
			$ok     = is_array( $places );
			foreach ( (array) $places as $p => $art ) {
				$ok = $ok && is_string( $p ) && in_array( $p, self::PLACES, true ) && is_string( $art );
			}
			if ( ! $ok ) {
				self::skip( $key, __( 'Its places must map core\'s places (head, foot, stage-frame, card-corner, contests, days, aside) to names.', 'fishotel-misc-plugin' ) );
				continue;
			}
			$pairs = isset( $m['pairs'] ) && is_array( $m['pairs'] ) ? array_values( $m['pairs'] ) : null;
			$ok    = is_array( $pairs );
			foreach ( (array) $pairs as $pair ) {
				$ok = $ok && is_array( $pair ) && 2 === count( $pair ) && is_string( $pair[0] ?? null ) && is_string( $pair[1] ?? null ) && 0 === strpos( $pair[0], '--' ) && 0 === strpos( $pair[1], '--' );
			}
			if ( ! $ok ) {
				self::skip( $key, __( 'Its pairs must be [ text colour, background colour ] pairs of CSS variables.', 'fishotel-misc-plugin' ) );
				continue;
			}
			if ( ! is_file( $dir . 'theme.css' ) ) {
				self::skip( $key, __( 'It has no theme.css.', 'fishotel-misc-plugin' ) );
				continue;
			}
			$out[ $id ] = array(
				'id'     => $id,
				'label'  => trim( $m['label'] ),
				'places' => $places,
				'pairs'  => $pairs,
				'dir'    => $dir,
				'url'    => self::url_for( $dir ),
			);
		}
		self::$themes = $out;
		return $out;
	}

	/**
	 * Every skipped folder with its reason: 'kinds/x' => sentence.
	 *
	 * @return array
	 */
	public static function skipped() {
		self::kinds();
		self::styles();
		self::themes();
		return self::$skipped;
	}

	/**
	 * Run every kind's boot() on init (added once).
	 */
	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'init', array( self::class, 'boot_kinds' ) );
	}

	/**
	 * init: each kind's boot(), once. A kind whose boot() throws is named
	 * in skipped() and the others still boot.
	 */
	public static function boot_kinds() {
		$failed = false;
		foreach ( self::kinds() as $id => $k ) {
			$h = spl_object_hash( $k );
			if ( isset( self::$boot_done[ $h ] ) ) {
				continue;
			}
			self::$boot_done[ $h ] = true;
			try {
				$k->boot();
			} catch ( \Throwable $e ) {
				/* translators: %d: line number */
				self::$boot_failed[ $id ]      = sprintf( __( 'Its boot() stopped with an error on line %d, so it is not offered.', 'fishotel-misc-plugin' ), $e->getLine() );
				self::$kind_dirs_failed[ $id ] = self::$kind_dirs[ $id ][0] . 'kind.php';
				self::skip( 'kinds/' . $id, self::$boot_failed[ $id ] );
				$failed = true;
			}
		}
		if ( $failed ) {
			// A kind whose boot() failed is no longer offered (its hooks may be half added).
			self::$kinds = array_diff_key( self::$kinds, self::$boot_failed );
		}
	}

	/**
	 * The style a contest shows with: its stored style when that exists
	 * and fits what the kind shows, else plain.
	 *
	 * @param array  $c     Contest.
	 * @param string $shows names | guesses | scores.
	 * @return string
	 */
	public static function style_for( array $c, $shows ) {
		$id = (string) ( $c['style'] ?? '' );
		$s  = self::styles();
		return isset( $s[ $id ] ) && in_array( (string) $shows, $s[ $id ]['fits'], true ) ? $id : 'plain';
	}

	/**
	 * The theme an event wears: its stored theme when that exists, else fishotel.
	 *
	 * @param array|null $event Event.
	 * @return string
	 */
	public static function theme_for( $event ) {
		$id = is_array( $event ) ? (string) ( $event['theme'] ?? '' ) : '';
		return isset( self::themes()[ $id ] ) ? $id : 'fishotel';
	}
}
