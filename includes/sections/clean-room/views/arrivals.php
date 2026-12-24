<?php
/**
 * Fish orders tab — the fish orders of a year with their figures.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var array[] $rows         Resolved orders, each with 'summary', 'on_sale' (Admin_Workbook::on_sale_cell())
 *                            and 'to_identify' (its lines that are fish still to identify).
 * @var int[]   $years        Years with orders.
 * @var int     $year         The year shown (0 = all).
 * @var array   $exports      xlsx / csv URLs.
 * @var string  $new_url      The new-order URL.
 * @var string  $flash        One-time notice.
 * @var bool    $tables_ok    Whether the tables exist.
 * @var bool    $can_settings Whether the Settings tab is offered.
 */

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Dates;
use FisHotel\Misc\Sections\Clean_Room\Admin_No_Product;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\No_Product;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Costing;

$tab = 'arrivals';
?>
<div class="wrap fishotel-misc-wrap fh-cr-wrap">

	<div class="fishotel-misc-header">
		<h1><?php esc_html_e( 'Systems', 'fishotel-misc-plugin' ); ?></h1>
		<span class="version-badge">v<?php echo esc_html( FISHOTEL_MISC_VERSION ); ?></span>
	</div>

	<?php include Clean_Room::path() . 'views/tabs.php'; ?>

	<?php if ( ! $tables_ok ) : ?>
		<div class="fishotel-misc-notice fishotel-misc-notice--error">
			<?php esc_html_e( 'The Systems tables do not exist. Deactivate and reactivate the plugin to create them.', 'fishotel-misc-plugin' ); ?>
		</div>
	<?php endif; ?>

	<div class="fh-cr-toolbar">
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="fh-cr-filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( Clean_Room::MENU_SLUG ); ?>">
			<input type="hidden" name="tab" value="arrivals">
			<label class="fh-cr-filter">
				<span><?php esc_html_e( 'Year', 'fishotel-misc-plugin' ); ?></span>
				<select name="year" class="fh-cr-input" onchange="this.form.submit()">
					<option value="0" <?php selected( 0, $year ); ?>><?php esc_html_e( 'All years', 'fishotel-misc-plugin' ); ?></option>
					<?php foreach ( $years as $fh_year ) : ?>
						<option value="<?php echo esc_attr( $fh_year ); ?>" <?php selected( (int) $fh_year, $year ); ?>><?php echo esc_html( $fh_year ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<noscript><button type="submit" class="button"><?php esc_html_e( 'Filter', 'fishotel-misc-plugin' ); ?></button></noscript>
		</form>
		<div class="fh-cr-actions">
			<a class="button button-primary" href="<?php echo esc_url( $new_url ); ?>"><?php esc_html_e( 'New fish order', 'fishotel-misc-plugin' ); ?></a>
			<a class="button" href="<?php echo esc_url( add_query_arg( 'import', '1', $new_url ) ); ?>" title="<?php esc_attr_e( 'A new order with "Import lines" already open: paste your order sheet or pick the file.', 'fishotel-misc-plugin' ); ?>"><?php esc_html_e( 'New fish order from pasted lines / a file', 'fishotel-misc-plugin' ); ?></a>
			<a class="button" href="<?php echo esc_url( $exports['xlsx'] ); ?>"><?php esc_html_e( 'Export XLSX', 'fishotel-misc-plugin' ); ?></a>
			<a class="button" href="<?php echo esc_url( $exports['csv'] ); ?>"><?php esc_html_e( 'Export lines CSV', 'fishotel-misc-plugin' ); ?></a>
		</div>
	</div>

	<?php if ( ! $rows ) : ?>
		<div class="fishotel-misc-empty"><span class="dashicons dashicons-cart"></span><p><?php esc_html_e( 'No fish orders yet. "New fish order" starts one; the lines take the species, the counts and the prices, and "Check in received fish" turns each line into a group in a Spa (quarantine) tank.', 'fishotel-misc-plugin' ); ?></p></div>
	<?php else : ?>
		<p class="fh-cr-count"><?php echo esc_html( sprintf( /* translators: %d: fish orders */ _n( '%d fish order', '%d fish orders · newest first', count( $rows ), 'fishotel-misc-plugin' ), count( $rows ) ) ); ?></p>
		<div class="fh-cr-grid-wrap">
			<table class="widefat striped fh-cr-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Ref', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Supplier', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Origin', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Ordered', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Received', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Ready to ship', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col" class="fh-cr-num"><?php esc_html_e( 'Lines', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col" class="fh-cr-num"><?php esc_html_e( 'Ordered / received', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col" class="fh-cr-num"><?php esc_html_e( 'Fill', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col" class="fh-cr-num"><?php esc_html_e( 'DOA', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col" class="fh-cr-num"><?php esc_html_e( 'Survival', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col" class="fh-cr-num"><?php esc_html_e( 'Landed', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col" class="fh-cr-num"><?php esc_html_e( 'Revenue', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col" class="fh-cr-num"><?php esc_html_e( 'Up / down', 'fishotel-misc-plugin' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $fh_order ) : ?>
						<?php $fh_s = $fh_order['summary']; ?>
						<tr>
							<td><a href="<?php echo esc_url( Admin_Workbook::order_url( (int) $fh_order['id'] ) ); ?>"><strong><?php echo esc_html( $fh_order['ref'] ); ?></strong></a> <span class="fh-cr-sub"><?php echo esc_html( 'bag' === $fh_order['cost_mode'] ? __( 'bag mode', 'fishotel-misc-plugin' ) : __( 'box mode', 'fishotel-misc-plugin' ) ); ?></span><?php if ( '' !== (string) ( $fh_order['forum_url'] ?? '' ) ) : ?> <a class="fh-cr-sub fh-cr-forum__row" href="<?php echo esc_url( (string) $fh_order['forum_url'] ); ?>" target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e( 'The forum thread this order was made in (opens in a new tab)', 'fishotel-misc-plugin' ); ?>"><?php esc_html_e( 'forum thread', 'fishotel-misc-plugin' ); ?></a><?php endif; ?></td>
							<td><?php echo esc_html( '' !== $fh_order['supplier'] ? $fh_order['supplier'] : '—' ); ?></td>
							<td><?php echo esc_html( '' !== $fh_order['origin'] ? $fh_order['origin'] : '—' ); ?></td>
							<td class="fh-cr-date"><?php echo esc_html( Dates::us( $fh_order['order_date'], '—' ) ); ?></td>
							<td class="fh-cr-date"><?php echo esc_html( Dates::us( $fh_order['received_date'], '—' ) ); ?></td>
							<td>
								<span class="fh-cr-badge fh-cr-badge--order-<?php echo esc_attr( $fh_order['status'] ); ?>"><?php echo esc_html( $fh_order['status'] ) . '</span>' . ( ! empty( $fh_order['early'] ) ? ' <span class="fh-cr-sub">' . esc_html( $fh_order['early'] ) . '</span>' : '' ) . "\n"; // Its QT runs before the count (0.46.42). ?>
								<?php if ( $fh_order['to_identify'] > 0 ) : ?>
									<a class="fh-cr-sub fh-cr-warn fh-cr-unknown" href="<?php echo esc_url( Admin_Workbook::order_url( (int) $fh_order['id'] ) ); ?>"><?php echo esc_html( sprintf( /* translators: %d: order lines */ __( '?? %d to identify', 'fishotel-misc-plugin' ), (int) $fh_order['to_identify'] ) ); ?></a>
								<?php endif; ?>
								<?php if ( ! empty( $fh_order['no_product'] ) ) : ?>
									<a class="fh-cr-sub fh-cr-noproduct fh-cr-noproduct--count" href="<?php echo esc_url( Admin_No_Product::url( array( 'order' => (int) $fh_order['id'] ) ) ); ?>" title="<?php esc_attr_e( 'Fish of this order that are not linked to a product of the shop yet. Opens the list, where each can be linked to a product or get a draft product.', 'fishotel-misc-plugin' ); ?>"><?php echo esc_html( No_Product::count_text( (int) $fh_order['no_product'] ) ); ?> &rarr;</a>
								<?php endif; ?>
							</td>
							<td>
								<a href="<?php echo esc_url( Admin_Workbook::order_url( (int) $fh_order['id'] ) ); ?>" class="<?php echo '' === $fh_order['on_sale']['date'] ? 'fh-cr-muted' : ''; ?>"><?php echo Dates::html( $fh_order['on_sale']['text'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Dates::html(); the date does not break at its hyphen. ?></a>
								<?php if ( '' !== $fh_order['on_sale']['note'] ) : ?>
									<span class="fh-cr-sub"><?php echo esc_html( $fh_order['on_sale']['note'] ); ?></span>
								<?php endif; ?>
							</td>
							<td class="fh-cr-num"><?php echo esc_html( $fh_s['lines'] ); ?></td>
							<td class="fh-cr-num"><?php echo esc_html( $fh_s['ordered'] . ' / ' . $fh_s['received'] ); ?></td>
							<td class="fh-cr-num"><?php echo esc_html( Costing::pct( $fh_s['fill_rate'] ) ); ?></td>
							<td class="fh-cr-num"><?php echo esc_html( Costing::pct( $fh_s['doa_rate'] ) ); ?></td>
							<td class="fh-cr-num"><?php echo esc_html( Costing::pct( $fh_s['survival_rate'] ) ); ?></td>
							<td class="fh-cr-num"><?php echo esc_html( Costing::money( $fh_s['total'] ) ); ?></td>
							<td class="fh-cr-num"><?php echo esc_html( Costing::money( $fh_s['revenue'] ) ); ?></td>
							<td class="fh-cr-num <?php echo $fh_s['up_down'] >= 0 ? 'fh-cr-up' : 'fh-cr-down'; ?>"><?php echo esc_html( ( $fh_s['up_down'] > 0 ? '+' : '' ) . Costing::money( $fh_s['up_down'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>

	<p class="fh-cr-footnote">
		<?php esc_html_e( 'DOA = dead on arrival. "?? N to identify" = lines of that order whose fish nobody knows yet (identify them on the order, the Fish groups tab or the phone). Ready to ship = the order\'s "Ready to ship" date (set on the order): every group received from it is ready to ship that day, unless it has its own day on its product page. Landed = what the fish cost once tariffs, the domestic flight and the import & re-ox fees are spread over them (the workbook\'s order sheet, in box or bag mode). Revenue = every survivor at FisHotel\'s price; up / down = revenue minus the grand total. Survival is counted over the fish that did not arrive dead; a line whose fish are in the tanks reads its survivors live from its groups there.', 'fishotel-misc-plugin' ); ?>
	</p>
</div>
