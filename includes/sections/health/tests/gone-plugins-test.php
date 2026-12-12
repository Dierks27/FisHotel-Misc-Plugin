<?php
/**
 * The shop no longer has FH Boards or WPIT Updater (0.46.30): Health,
 * the FisHotel versions card and the one menu's "Where is it?" list never
 * expect them, never list them and never send the owner to them. The six
 * builds the shop runs keep their checks exactly as they were.
 *
 * Run from the plugin root:  php includes/sections/health/tests/gone-plugins-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/class-versions.php';

use FisHotel\Misc\Sections\Health\Checks;
use FisHotel\Misc\Sections\Health\Facts;
use FisHotel\Misc\Versions;

$fh_root = rtrim( FISHOTEL_MISC_PATH, '/' );

echo "1. Health's list of FisHotel plugins\n";
$fh_reg = Facts::plugin_registry();
check( 'exactly FisHotel Misc, Batch Manager, ShipTracker and FisHotel SMTP, in that order', array( 'misc', 'batch', 'shiptracker', 'smtp' ) === array_keys( $fh_reg ), implode( ',', array_keys( $fh_reg ) ) );
check(
	'… each exactly as before (name, constant, main file, update check and how long it is kept)',
	array(
		'misc'        => array( 'label' => 'FisHotel Misc', 'constant' => 'FISHOTEL_MISC_VERSION', 'file' => 'fishotel-misc-plugin/fishotel-misc-plugin.php', 'transient' => 'fishotel_misc_update_check', 'ttl' => 3600 ),
		'batch'       => array( 'label' => 'FisHotel Batch Manager', 'constant' => 'FISHOTEL_VERSION', 'file' => 'fishotel-batch-plugin/fishotel-batch-manager.php', 'transient' => 'fishotel_github_updater_version', 'ttl' => 3600 ),
		'shiptracker' => array( 'label' => 'FisHotel ShipTracker', 'constant' => 'FST_VERSION', 'file' => 'fishotel-shiptracker/fishotel-shiptracker.php', 'transient' => 'fst_github_update', 'ttl' => 21600 ),
		'smtp'        => array( 'label' => 'FisHotel SMTP', 'constant' => 'FHSMTP_VERSION', 'file' => 'fishotel-smtp/fishotel-smtp.php', 'transient' => 'fhsmtp_update_check', 'ttl' => 43200 ),
	) === $fh_reg
);
$fh_owners = array_unique( array_column( Facts::cron_registry(), 'owner' ) );
sort( $fh_owners );
check( 'no scheduled job belongs to a plugin the shop does not have', array( 'batch', 'misc', 'shiptracker', 'smtp', 'weather' ) === $fh_owners, implode( ',', $fh_owners ) );

echo "2. The Plugins and Updates rows of a site without them\n";
$fh_facts = array(
	'plugins' => array(),
	'updates' => array(),
);
foreach ( $fh_reg as $fh_key => $fh_def ) {
	$fh_facts['plugins'][ $fh_key ] = array( 'label' => $fh_def['label'], 'version' => '1.0', 'installed' => true, 'active' => true );
	$fh_facts['updates'][ $fh_key ] = array( 'label' => $fh_def['label'], 'active' => true, 'present' => true, 'checked_at' => 0, 'age' => 600 );
}
$fh_rows = Checks::evaluate( $fh_facts + array( 'now' => time() ), time() );
$fh_ids  = array_column( $fh_rows, 'id' );
check( 'no row names FH Boards or WPIT Updater', 0 === count( preg_grep( '/boards|wpit/i', array_merge( $fh_ids, array_column( $fh_rows, 'label' ), array_column( $fh_rows, 'value' ), array_column( $fh_rows, 'hint' ) ) ) ) );
foreach ( array( 'misc', 'batch', 'shiptracker', 'smtp' ) as $fh_key ) {
	check( "the $fh_key plugin keeps its Plugins row and its Updates row", in_array( 'plugin-' . $fh_key, $fh_ids, true ) && in_array( 'update-' . $fh_key, $fh_ids, true ) );
}
check( 'the theme and WooCommerce keep their rows', in_array( 'theme', $fh_ids, true ) && in_array( 'woocommerce', $fh_ids, true ) );

echo "3. GitHub refusing an update check: what to do, in plain words\n";
$fh_f                       = $fh_facts + array( 'now' => time() );
$fh_f['github_auth_failed'] = array( 'host' => 'github.com', 'code' => 401, 'time' => time() - 60 );
$fh_auth                    = null;
foreach ( Checks::evaluate( $fh_f, time() ) as $fh_row ) {
	if ( 'github-auth' === $fh_row['id'] ) {
		$fh_auth = $fh_row;
	}
}
check( 'still an error row', null !== $fh_auth && 'error' === $fh_auth['status'] );
check( '… that sends nobody to the WPIT settings or to a new token (no token is needed)', null !== $fh_auth && ! preg_match( '/wpit|updater settings|token is expired|fresh .*token|WPIT_GITHUB_TOKEN/i', $fh_auth['hint'] ) && false !== strpos( $fh_auth['hint'], 'no token or password is needed' ), $fh_auth ? $fh_auth['hint'] : '' );
check( '… and says what to do instead: the site must reach github.com, then "Check for Updates" again', null !== $fh_auth && false !== strpos( $fh_auth['hint'], 'github.com' ) && false !== strpos( $fh_auth['hint'], 'Check for Updates' ) && false !== strpos( $fh_auth['hint'], 'public' ), $fh_auth ? $fh_auth['hint'] : '' );

echo "4. What the Today page counts\n";
check( 'no special case left for a plugin the shop does not have', false === stripos( (string) file_get_contents( $fh_root . '/includes/sections/health/class-checks.php' ), 'wpit' ) );
$fh_owner = Checks::owner_rows( array( array( 'id' => 'plugin-smtp', 'status' => 'warn' ), array( 'id' => 'update-smtp', 'status' => 'warn' ) ) );
check( 'a FisHotel plugin switched off still counts; a late update check still does not', array( 'plugin-smtp' ) === array_column( $fh_owner, 'id' ) );

echo "5. The FisHotel versions card\n";
check( 'its builds: FisHotel SMTP, ShipTracker, Batch Manager, Misc', array( 'smtp', 'shiptracker', 'batch', 'misc' ) === array_keys( Versions::PLUGINS ) );
$fh_v = Versions::rows(
	array(
		'fh-boards/fh-boards.php'         => array( 'Name' => 'FH Boards', 'Version' => '1.0' ),
		'wpit-updater/wpit-updater.php'   => array( 'Name' => 'WPIT Updater', 'Version' => '1.0' ),
		'fishotel-smtp/fishotel-smtp.php' => array( 'Name' => 'FisHotel SMTP', 'Version' => '1.0' ),
	),
	array( 'fishotel-smtp/fishotel-smtp.php' ),
	array( 'name' => 'FisHotel', 'version' => '1.0', 'folder' => 'fishotel-theme' )
);
check( 'a copy of either left in the plugins folder gets no row', 0 === count( preg_grep( '/boards|wpit/i', array_column( $fh_v, 'key' ) ) ) );

echo "6. Nothing in the plugin names them any more\n";
$fh_hits = array();
$fh_it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $fh_root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $fh_it as $fh_file ) {
	$fh_path = str_replace( '\\', '/', $fh_file->getPathname() );
	$fh_rel  = substr( $fh_path, strlen( $fh_root ) + 1 );
	if ( 0 === strpos( $fh_rel, '.git/' ) || false !== strpos( $fh_rel, '/vendor/' ) || ! preg_match( '/\.(php|js|css|json|md)$/', $fh_rel ) ) {
		continue;
	}
	if ( 'includes/sections/health/tests/gone-plugins-test.php' === $fh_rel ) {
		continue;
	}
	$fh_text = (string) file_get_contents( $fh_path );
	if ( 'README.md' === $fh_rel ) {
		$fh_text = (string) substr( $fh_text, 0, (int) strpos( $fh_text, "\n## Version" ) ); // The version history says what each old version did.
	}
	foreach ( preg_split( '/\R/', $fh_text ) as $fh_n => $fh_line ) {
		if ( preg_match( '/wpit|FH Boards|fh-boards|FHB_VERSION|fhb_github/i', $fh_line ) && ! preg_match( '/no longer|are gone/i', $fh_line ) ) { // A note that says they are gone is fine.
			$fh_hits[] = $fh_rel . ':' . ( $fh_n + 1 ) . ': ' . trim( substr( $fh_line, 0, 120 ) );
		}
	}
}
check( 'no file (code, tests, READMEs above the version history) mentions FH Boards or WPIT', array() === $fh_hits, implode( "\n       ", $fh_hits ) );

fh_finish();
