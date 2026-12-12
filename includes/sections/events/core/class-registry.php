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
	 * Kind methods that threw this request: 'id:method' => [ id, method ].
	 *
	 * @var array
	 */
	private static $faults = array();

	/**
	 * Note that a kind's method threw (core showed a stand-in instead), so the
	 * owner's screen can name it.
	 *
	 * @param string $id     Kind id.
	 * @param string $method Method name.
	 */
	public static function fault( $id, $method ) {
		self::$faults[ $id . ':' . $method ] = array( (string) $id, (string) $method );
	}

	/**
	 * The kind methods that threw this request, each once: [ [ id, method ] ].
	 *
	 * @return array[]
	 */
	public static function faults() {
		return array_values( self::$faults );
	}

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
	 * A folder for the owner to read: its place under the plugin, else its full path.
	 *
	 * @param string $dir Folder ending in '/'.
	 * @return string
	 */
	public static function shown_dir( $dir ) {
		$base = FISHOTEL_MISC_PATH;
		return 0 === strpos( $dir, $base ) ? substr( $dir, strlen( $base ) ) : $dir;
	}

	/**
	 * The sentence for a second folder with a name already taken: both folders named.
	 *
	 * @param string $dir   The folder skipped.
	 * @param string $first The folder kept.
	 * @return string
	 */
	private static function same_name( $dir, $first ) {
		/* translators: 1: folder skipped, 2: folder kept */
		return sprintf( __( 'The folder %1$s has the same name as %2$s; only %2$s is used.', 'fishotel-misc-plugin' ), self::shown_dir( $dir ), self::shown_dir( $first ) );
	}

	/**
	 * A name read from the tokens at $i (namespace, extends, a type):
	 * 'A\B\C', with the position after it. Reads PHP 7.4's T_STRING +
	 * T_NS_SEPARATOR and PHP 8's single name tokens alike.
	 *
	 * @param array $t Tokens.
	 * @param int   $i Start (whitespace skipped).
	 * @return array [ name, next index ].
	 */
	private static function read_name( array $t, $i ) {
		$n     = count( $t );
		$parts = array( T_STRING, T_NS_SEPARATOR, T_ARRAY, T_CALLABLE );
		foreach ( array( 'T_NAME_QUALIFIED', 'T_NAME_FULLY_QUALIFIED', 'T_NAME_RELATIVE' ) as $c ) {
			if ( defined( $c ) ) {
				$parts[] = constant( $c );
			}
		}
		while ( $i < $n && is_array( $t[ $i ] ) && in_array( $t[ $i ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
			++$i;
		}
		$name = '';
		while ( $i < $n && ( ( is_array( $t[ $i ] ) && in_array( $t[ $i ][0], $parts, true ) ) || '?' === $t[ $i ] ) ) {
			$name .= is_array( $t[ $i ] ) ? $t[ $i ][1] : $t[ $i ];
			++$i;
		}
		return array( $name, $i );
	}

	/**
	 * The last part of a type or class name, lower case ('Core\Ctx' → 'ctx').
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function short_name( $name ) {
		$name = strtolower( ltrim( (string) $name, '?\\' ) );
		$at   = strrpos( $name, '\\' );
		return false === $at ? $name : substr( $name, $at + 1 );
	}

	/**
	 * A class name as PHP reads it in a file: fully qualified, no leading '\\'.
	 *
	 * @param string $name    Name as written.
	 * @param string $ns      The file's namespace.
	 * @param array  $aliases lower-case alias => name, from its `use` lines.
	 * @return string
	 */
	private static function resolve( $name, $ns, array $aliases ) {
		if ( '' === $name || '\\' === $name[0] ) {
			return ltrim( $name, '\\' );
		}
		$parts = explode( '\\', $name, 2 );
		$first = strtolower( $parts[0] );
		if ( isset( $aliases[ $first ] ) ) {
			return $aliases[ $first ] . ( isset( $parts[1] ) ? '\\' . $parts[1] : '' );
		}
		return ( '' === $ns ? '' : $ns . '\\' ) . $name;
	}

	/**
	 * What one PHP file declares, read from its tokens (pure):
	 * [ namespaces[], classes[ fq => [ extends, abstract, methods[ name => [ mods[], params[] ] ], dup ] ], functions[] ].
	 *
	 * @param string $code Source.
	 * @return array
	 */
	public static function declared( $code ) {
		$t       = token_get_all( (string) $code );
		$n       = count( $t );
		$ns      = '';
		$out     = array(
			'namespaces' => array(),
			'classes'    => array(),
			'functions'  => array(),
			'dup'        => array(),
		);
		$depth   = 0;
		$class   = null;
		$c_depth  = -1;
		$ns_depth = 0;
		$aliases  = array();
		$mods     = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$tok = $t[ $i ];
			if ( ! is_array( $tok ) ) {
				if ( '{' === $tok ) {
					++$depth;
				} elseif ( '}' === $tok ) {
					--$depth;
					if ( null !== $class && $depth === $c_depth ) {
						$class = null;
					}
				} elseif ( ';' === $tok ) {
					$mods = array();
				}
				continue;
			}
			$id = $tok[0];
			if ( T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) {
				++$depth;
				continue;
			}
			if ( null !== $class && $depth > $c_depth + 1 ) {
				continue; // Inside a method: only its braces matter.
			}
			if ( in_array( $id, array( T_ABSTRACT, T_FINAL, T_STATIC, T_PUBLIC, T_PROTECTED, T_PRIVATE ), true ) ) {
				$mods[] = strtolower( $tok[1] );
				continue;
			}
			if ( in_array( $id, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			if ( T_NAMESPACE === $id ) {
				list( $name, $j ) = self::read_name( $t, $i + 1 );
				if ( '' !== $name && '\\' !== $name[0] ) {
					$ns                  = $name;
					$aliases             = array();
					$out['namespaces'][] = $name;
					$i                   = $j - 1;
					// A braced namespace puts its functions one level in.
					for ( $m = $j; $m < $n && is_array( $t[ $m ] ) && T_WHITESPACE === $t[ $m ][0]; $m++ ) {
						continue;
					}
					$ns_depth = ( $m < $n && '{' === $t[ $m ] ) ? 1 : 0;
				}
				$mods = array();
				continue;
			}
			if ( T_USE === $id && null === $class && $depth <= $ns_depth ) {
				list( $name, $j ) = self::read_name( $t, $i + 1 );
				$alias            = '';
				for ( $m = $j; $m < $n && ';' !== $t[ $m ] && ',' !== $t[ $m ]; $m++ ) {
					if ( is_array( $t[ $m ] ) && T_AS === $t[ $m ][0] ) {
						list( $alias ) = self::read_name( $t, $m + 1 );
					}
				}
				$name = ltrim( $name, '\\' );
				if ( '' !== $name && ! in_array( strtolower( $name ), array( 'function', 'const' ), true ) ) {
					$alias                                 = '' !== $alias ? $alias : self::short_name( $name );
					$aliases[ strtolower( $alias ) ] = $name;
				}
				$mods = array();
				continue;
			}
			if ( in_array( $id, array( T_CLASS, T_INTERFACE, T_TRAIT ), true ) ) {
				// Not `Foo::class`, not `new class`.
				$k = $i - 1;
				while ( $k >= 0 && is_array( $t[ $k ] ) && in_array( $t[ $k ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
					--$k;
				}
				if ( $k >= 0 && is_array( $t[ $k ] ) && in_array( $t[ $k ][0], array( T_DOUBLE_COLON, T_NEW ), true ) ) {
					$mods = array();
					continue;
				}
				list( $name, $j ) = self::read_name( $t, $i + 1 );
				if ( '' === $name ) {
					$mods = array();
					continue;
				}
				$fq      = ( '' === $ns ? '' : $ns . '\\' ) . $name;
				$extends = '';
				for ( $m = $j; $m < $n && '{' !== $t[ $m ]; $m++ ) {
					if ( is_array( $t[ $m ] ) && T_EXTENDS === $t[ $m ][0] ) {
						list( $extends ) = self::read_name( $t, $m + 1 );
						$extends         = self::resolve( $extends, $ns, $aliases );
					}
				}
				if ( isset( $out['classes'][ $fq ] ) ) {
					$out['dup'][] = $fq;
				}
				$out['classes'][ $fq ] = array(
					'extends'  => $extends,
					'abstract' => in_array( 'abstract', $mods, true ),
					'methods'  => array(),
					'dup'      => array(),
				);
				$class   = $fq;
				$c_depth = $depth;
				$mods    = array();
				$i       = $m - 1;
				continue;
			}
			if ( T_FUNCTION === $id ) {
				$at_mods = $mods;
				$mods    = array();
				$j       = $i + 1;
				while ( $j < $n && ( ( is_array( $t[ $j ] ) && T_WHITESPACE === $t[ $j ][0] ) || '&' === $t[ $j ] ) ) {
					++$j;
				}
				if ( ! is_array( $t[ $j ] ) || T_STRING !== $t[ $j ][0] ) {
					continue; // A closure.
				}
				$fname = $t[ $j ][1];
				$k     = $i - 1;
				while ( $k >= 0 && is_array( $t[ $k ] ) && in_array( $t[ $k ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
					--$k;
				}
				if ( $k >= 0 && is_array( $t[ $k ] ) && T_USE === $t[ $k ][0] ) {
					continue; // `use function A\b;` imports, it declares nothing.
				}
				if ( null !== $class && $depth === $c_depth + 1 ) {
					// The parameters: each [ type, optional, variadic, by reference ].
					$params = array();
					$cur    = null;
					$pd     = 0;
					for ( $m = $j + 1; $m < $n; $m++ ) {
						$x = $t[ $m ];
						if ( '(' === $x ) {
							++$pd;
							if ( 1 === $pd ) {
								$cur = array( '', false, false, false, false );
								continue;
							}
						} elseif ( ')' === $x ) {
							--$pd;
							if ( 0 === $pd ) {
								break;
							}
						} elseif ( ',' === $x && 1 === $pd ) {
							if ( $cur[4] ) {
								$params[] = $cur;
							}
							$cur = array( '', false, false, false, false );
							continue;
						}
						if ( 1 !== $pd || null === $cur ) {
							continue;
						}
						if ( $cur[4] ) {
							if ( '=' === $x ) {
								$cur[1] = true; // A default: what follows is not read.
							}
						} elseif ( '&' === $x || ( is_array( $x ) && '&' === $x[1] ) ) {
							$cur[3] = true;
						} elseif ( is_array( $x ) && T_ELLIPSIS === $x[0] ) {
							$cur[2] = true;
						} elseif ( is_array( $x ) && T_VARIABLE === $x[0] ) {
							$cur[4] = true;
						} elseif ( '?' === $x || '|' === $x || ( is_array( $x ) && ! in_array( $x[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) ) {
							$cur[0] .= is_array( $x ) ? $x[1] : $x;
						}
					}
					if ( null !== $cur && $cur[4] ) {
						$params[] = $cur;
					}
					$key = strtolower( $fname );
					if ( isset( $out['classes'][ $class ]['methods'][ $key ] ) ) {
						$out['classes'][ $class ]['dup'][] = $fname;
					}
					$out['classes'][ $class ]['methods'][ $key ] = array(
						'mods'   => $at_mods,
						'params' => $params,
					);
				} elseif ( null === $class && $depth <= $ns_depth ) {
					$out['functions'][] = ( '' === $ns ? '' : $ns . '\\' ) . $fname;
				}
				continue;
			}
			$mods = array();
		}
		return $out;
	}

	/**
	 * Why a child method would not be accepted in place of the parent's (''
	 * when it would): the checks PHP makes when it links the class, which
	 * end the request when they fail.
	 *
	 * @param array             $m  The child's [ mods, params ].
	 * @param \ReflectionMethod $pm The parent's.
	 * @return string
	 */
	private static function method_problem( array $m, \ReflectionMethod $pm ) {
		$name = $pm->getName() . '()';
		if ( in_array( 'private', $m['mods'], true ) || in_array( 'protected', $m['mods'], true ) ) {
			/* translators: %s: method name */
			return sprintf( __( 'Its %s must be public.', 'fishotel-misc-plugin' ), $name );
		}
		if ( in_array( 'static', $m['mods'], true ) !== $pm->isStatic() ) {
			/* translators: %s: method name */
			return $pm->isStatic() ? sprintf( __( 'Its %s must be static, as in Core\Kind_Base.', 'fishotel-misc-plugin' ), $name ) : sprintf( __( 'Its %s must not be static.', 'fishotel-misc-plugin' ), $name );
		}
		if ( in_array( 'abstract', $m['mods'], true ) || $pm->isFinal() ) {
			/* translators: %s: method name */
			return sprintf( __( 'Its %s cannot be written that way here.', 'fishotel-misc-plugin' ), $name );
		}
		/* translators: %s: method name */
		$bad    = sprintf( __( 'Its %s must take the same parameters as in Core\Kind.', 'fishotel-misc-plugin' ), $name );
		$params = $m['params'];
		foreach ( $pm->getParameters() as $i => $pp ) {
			if ( ! isset( $params[ $i ] ) ) {
				$last = end( $params );
				if ( $last && $last[2] ) {
					break; // A variadic takes the rest.
				}
				return $bad;
			}
			list( $type, $opt, $variadic, $ref ) = $params[ $i ];
			if ( $variadic ) {
				break;
			}
			$pt = $pp->getType();
			$pt = $pt instanceof \ReflectionNamedType ? $pt->getName() : '';
			if ( '' !== $type && self::short_name( $type ) !== self::short_name( $pt ) ) {
				return $bad;
			}
			if ( $pp->isOptional() && ! $opt ) {
				return $bad;
			}
			if ( $ref !== $pp->isPassedByReference() ) {
				return $bad;
			}
		}
		$count = count( $pm->getParameters() );
		foreach ( array_slice( $params, $count ) as $extra ) {
			if ( ! $extra[1] && ! $extra[2] ) {
				return $bad;
			}
		}
		return '';
	}

	/**
	 * What would stop a kind folder's PHP files loading without ending the
	 * request ('' when nothing): read from their text BEFORE anything is
	 * required. Every file (tests/ aside) must declare its classes and
	 * functions under the folder's own namespace (a copied folder still
	 * using its original's would declare a class twice), no class twice;
	 * kind.php must declare class Kind extending Core\Kind_Base with every
	 * method Kind_Base leaves out, each with the parameters of Core\Kind.
	 *
	 * @param string $dir Folder ending in '/'.
	 * @param string $id  Folder name.
	 * @return string
	 */
	public static function source_problem( $dir, $id ) {
		$want  = self::KINDS_NS . self::ns_for( $id );
		$files = array();
		$it    = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
				function ( $f ) {
					return ! ( $f->isDir() && 'tests' === $f->getFilename() );
				}
			)
		);
		foreach ( $it as $f ) {
			if ( $f->isFile() && 'php' === strtolower( $f->getExtension() ) ) {
				$files[] = $f->getPathname();
			}
		}
		sort( $files );
		// The answer is remembered per folder in one small autoloaded option (so a normal request
		// reads no file and runs no extra query, with or without a persistent object cache), under
		// what the files are now: each one's path, size, change times and inode. Any edit, added or
		// removed file changes that, and the folder is read again; core's own kind files count too.
		self::$newest = 0;
		$sig          = md5( $want . '|' . ( function_exists( 'determine_locale' ) ? determine_locale() : '' ) . '|' . self::files_sig( array_merge( self::core_files(), $files ) ) );
		$key          = md5( $dir );
		$all          = get_option( self::SRC_OPTION, array() );
		$all          = is_array( $all ) ? $all : array();
		$hit          = isset( $all[ $key ] ) && is_array( $all[ $key ] ) ? $all[ $key ] : null;
		if ( $hit && ( $hit['sig'] ?? null ) === $sig && is_string( $hit['why'] ?? null ) && ( $hit['deps_sig'] ?? null ) === self::files_sig( (array) ( $hit['deps'] ?? array() ) ) ) {
			return $hit['why'];
		}
		self::$deps = array();
		$why        = self::files_problem( $dir, $want, $files );
		$deps       = array_values( array_unique( self::$deps ) );
		$deps_sig   = self::files_sig( $deps );
		if ( self::$newest >= time() - 2 ) {
			// A file changed within the last seconds: a second edit in that same second could keep
			// every detail above, so this answer is not remembered until the files have settled.
			return $why;
		}
		foreach ( $all as $k => $row ) {
			if ( ! is_array( $row ) || ! isset( $row['dir'] ) || ! is_dir( (string) $row['dir'] ) ) {
				unset( $all[ $k ] ); // A folder that is gone.
			}
		}
		$all[ $key ] = array(
			'dir'      => $dir,
			'sig'      => $sig,
			'why'      => $why,
			'deps'     => $deps,
			'deps_sig' => $deps_sig,
		);
		update_option( self::SRC_OPTION, $all, true );
		return $why;
	}

	/**
	 * Option holding source_problem()'s answers: folder => sig, why, deps.
	 *
	 * @var string
	 */
	const SRC_OPTION = 'fishotel_events_src_checks';

	/**
	 * Files outside the folder that its answer was worked out from (the
	 * loaded class a kind builds on, and that class's parents).
	 *
	 * @var string[]
	 */
	private static $deps = array();

	/**
	 * Core's files every kind's answer depends on.
	 *
	 * @return string[]
	 */
	private static function core_files() {
		return array( __FILE__, __DIR__ . '/class-kind-base.php', __DIR__ . '/interface-kind.php' );
	}

	/**
	 * What a list of files is now: path, size, modified and changed times
	 * and inode of each ("gone" for a file that is not there). The changed
	 * time moves on every write, even one that keeps the size and puts the
	 * modified time back.
	 *
	 * @param string[] $files Paths.
	 * @return string
	 */
	private static function files_sig( array $files ) {
		$out = '';
		clearstatcache();
		foreach ( $files as $f ) {
			$f  = (string) $f;
			$st = @stat( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a missing file is an answer, not an error.
			$out .= '|' . $f . '|' . ( $st ? $st['size'] . ':' . $st['mtime'] . ':' . $st['ctime'] . ':' . $st['ino'] : 'gone' );
			if ( $st ) {
				self::$newest = max( self::$newest, (int) $st['mtime'], (int) $st['ctime'] );
			}
		}
		return md5( $out );
	}

	/**
	 * The latest modified or changed time files_sig() saw.
	 *
	 * @var int
	 */
	private static $newest = 0;

	/**
	 * source_problem() for a list of files, read now.
	 *
	 * @param string   $dir   Folder ending in '/'.
	 * @param string   $want  The folder's namespace.
	 * @param string[] $files Its PHP files.
	 * @return string
	 */
	private static function files_problem( $dir, $want, array $files ) {
		$seen    = array();
		$classes = array();
		foreach ( $files as $file ) {
			$rel  = substr( $file, strlen( $dir ) );
			$code = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			try {
				$d = self::declared( $code );
			} catch ( \Throwable $e ) {
				/* translators: %s: file name */
				return sprintf( __( 'Its %s could not be read, so it was not loaded.', 'fishotel-misc-plugin' ), $rel );
			}
			$names = array_merge( array_keys( $d['classes'] ), $d['functions'] );
			if ( $names || 'kind.php' === $rel ) {
				foreach ( ( $d['namespaces'] ? $d['namespaces'] : array( '' ) ) as $ns ) {
					if ( $ns !== $want && 0 !== strpos( $ns, $want . '\\' ) ) {
						/* translators: 1: file name, 2: namespace */
						return sprintf( __( 'Its %1$s must use the namespace %2$s (a copied folder keeps the namespace of the folder it was copied from), so it was not loaded.', 'fishotel-misc-plugin' ), $rel, $want );
					}
				}
			}
			foreach ( array_merge( $names, $d['dup'] ) as $fq ) {
				$k = strtolower( $fq );
				if ( isset( $seen[ $k ] ) || in_array( $fq, $d['dup'], true ) ) {
					/* translators: 1: file name, 2: class or function name */
					return sprintf( __( 'Its %1$s declares %2$s a second time, so it was not loaded.', 'fishotel-misc-plugin' ), $rel, $fq );
				}
				$seen[ $k ] = true;
			}
			foreach ( $d['classes'] as $fq => $c ) {
				if ( $c['dup'] ) {
					/* translators: 1: file name, 2: method name */
					return sprintf( __( 'Its %1$s writes %2$s() twice, so it was not loaded.', 'fishotel-misc-plugin' ), $rel, $c['dup'][0] );
				}
				$c['file']                     = $rel;
				$classes[ strtolower( $fq ) ] = $c;
			}
		}
		/* translators: %s: class name */
		$no_kind = sprintf( __( 'Its kind.php must declare the class %s, extending Core\Kind_Base, so it was not loaded.', 'fishotel-misc-plugin' ), $want . '\\Kind' );
		$key     = strtolower( $want . '\\Kind' );
		if ( ! isset( $classes[ $key ] ) || 'kind.php' !== $classes[ $key ]['file'] || ! class_exists( Kind_Base::class ) ) {
			return class_exists( Kind_Base::class ) ? $no_kind : '';
		}
		// Up the chain of the folder's own classes to a class already loaded, which must be
		// Core\Kind_Base or a kind built on it; the nearer class's method is the one PHP uses.
		$methods  = array();
		$abstract = $classes[ $key ]['abstract'];
		for ( $hops = 0; $hops < 20 && isset( $classes[ $key ] ); $hops++ ) {
			$methods += $classes[ $key ]['methods'];
			$key      = strtolower( $classes[ $key ]['extends'] );
		}
		if ( '' === $key || isset( $classes[ $key ] ) || ! class_exists( $key, false ) ) {
			return $no_kind;
		}
		$base = new \ReflectionClass( $key );
		for ( $r = $base; $r; $r = $r->getParentClass() ) {
			if ( false !== $r->getFileName() ) {
				self::$deps[] = (string) $r->getFileName();
			}
		}
		if ( ! $base->isSubclassOf( Kind_Base::class ) && Kind_Base::class !== $base->getName() ) {
			return $no_kind;
		}
		foreach ( $base->getMethods() as $pm ) {
			$mkey = strtolower( $pm->getName() );
			if ( isset( $methods[ $mkey ] ) ) {
				if ( $pm->isPrivate() ) {
					continue;
				}
				$why = self::method_problem( $methods[ $mkey ], $pm );
				if ( '' !== $why ) {
					return $why . ' ' . __( 'It was not loaded.', 'fishotel-misc-plugin' );
				}
			} elseif ( $pm->isAbstract() && ! $abstract ) {
				/* translators: %s: method name */
				return sprintf( __( 'Its kind.php has no %s, which every kind must have, so it was not loaded.', 'fishotel-misc-plugin' ), $pm->getName() . '()' );
			}
		}
		return '';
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
				self::skip( $key, self::same_name( $dir, self::$kind_dirs[ $id ][0] ) );
				continue;
			}
			// Read before it is required: a class declared twice or a method left out is a fatal
			// error PHP cannot catch, and it would take every page of the shop down with it.
			$why = self::source_problem( $dir, $id );
			if ( '' !== $why ) {
				self::skip( $key, $why );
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
				self::skip( $key, self::same_name( $dir, $out[ $id ]['dir'] ) );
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
				self::skip( $key, self::same_name( $dir, $out[ $id ]['dir'] ) );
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
