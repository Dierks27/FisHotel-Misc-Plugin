<?php
/**
 * The tab strip shared by every Clean Room admin tab.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var string $tab          Current tab.
 * @var bool   $can_settings Whether the Settings tab is offered.
 * @var string $flash        A one-time notice (optional).
 */

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;

$fh_tabs = array(
	'board'    => __( 'Board', 'fishotel-misc-plugin' ),
	'todo'     => __( 'To do', 'fishotel-misc-plugin' ),
	'stays'    => __( 'Fish groups', 'fishotel-misc-plugin' ),
	'arrivals' => __( 'Fish orders', 'fishotel-misc-plugin' ),
	'species'  => __( 'Species', 'fishotel-misc-plugin' ),
	'stats'    => __( 'Stats', 'fishotel-misc-plugin' ),
	'events'   => __( 'History', 'fishotel-misc-plugin' ),
);
if ( ! empty( $can_settings ) ) {
	$fh_tabs['settings'] = __( 'Settings', 'fishotel-misc-plugin' );
}
?>
<nav class="fh-cr-tabs">
	<?php foreach ( $fh_tabs as $fh_key => $fh_label ) : ?>
		<a class="fh-cr-tab<?php echo $tab === $fh_key ? ' is-active' : ''; ?>" href="<?php echo esc_url( Admin::page_url( $fh_key ) ); ?>"><?php echo esc_html( $fh_label ); ?></a>
	<?php endforeach; ?>
</nav>
<?php if ( ! empty( $flash ) ) : // Shown once, here only: green for something done, yellow otherwise. ?>
	<div class="fishotel-misc-notice fh-cr-flash fishotel-misc-notice--<?php echo esc_attr( Admin_Workbook::flash_ok() ? 'success' : 'warning' ); ?>"><?php echo esc_html( $flash ); ?><?php $fh_flash_link = Admin_Workbook::flash_link(); if ( $fh_flash_link ) : ?> <a href="<?php echo esc_url( (string) $fh_flash_link['url'] ); ?>"><?php echo esc_html( (string) $fh_flash_link['text'] ); ?></a><?php endif; ?></div>
<?php endif; ?>
