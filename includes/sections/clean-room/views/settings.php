<?php
/**
 * Settings tab — the numbers, the protocol template, the layout editor,
 * the box rates, the standard sizes (with the read-only report of the
 * sizes the products' variations carry), the remembered box shares, the
 * workbook import, the order statuses that count as a sale on Stats →
 * Real sales (views/settings-sales.php), the learned aliases, the labels
 * button.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var array   $settings      Settings.
 * @var array   $protocols     Settings::protocols() — { default, templates }.
 * @var string  $template_name The template the editor shows.
 * @var array[] $protocol      Its steps.
 * @var string[] $used_for     What that template is used for (its tags).
 * @var array[] $buildings     Buildings.
 * @var array[] $tanks        Tanks.
 * @var array   $groups       Layout::group().
 * @var array[] $aliases      Aliases.
 * @var array[] $box_rates    Settings::box_rates().
 * @var array   $sizes        Admin::sizes_panel(): standard, report, list_text, attributes_url, terms_url.
 * @var array[] $shares       Store::box_shares() — every remembered share.
 * @var array[] $import_layouts Import_Layouts::all() — what "Import lines" remembers per supplier.
 * @var array   $import       Admin_Import::panel_data().
 * @var string  $flash        A one-time notice.
 * @var string  $labels_url   Printable labels URL.
 * @var bool    $tables_ok    Whether the tables exist.
 * @var bool    $can_settings Always true here.
 */

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Costing;
use FisHotel\Misc\Sections\Clean_Room\Feeding;
use FisHotel\Misc\Sections\Clean_Room\Layout;
use FisHotel\Misc\Sections\Clean_Room\Line_Dates;
use FisHotel\Misc\Sections\Clean_Room\Line_Dates_Shop;
use FisHotel\Misc\Sections\Clean_Room\Loss_Stock;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Public_Store;
use FisHotel\Misc\Sections\Clean_Room\Reserve;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Ship_Lines;
use FisHotel\Misc\Sections\Clean_Room\Sizes;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;

$tab          = 'settings';
$fh_standard  = $sizes['standard'];
$fh_from_attr = Sizes::SOURCE_ATTRIBUTE === $fh_standard['source'];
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

	<div class="fh-cr-columns">

		<?php /* ── Numbers ───────────────────────────────────────── */ ?>
		<form id="fishotel-cleanroom-form" class="fishotel-misc-card fh-cr-card" method="post" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" onsubmit="return false;">
			<?php wp_nonce_field( Settings::NONCE_ACTION ); ?>
			<input type="hidden" name="action" value="fishotel_cleanroom_save">
			<div class="fishotel-misc-card-header">
				<div class="fishotel-misc-card-icon"><span class="dashicons dashicons-calendar"></span></div>
				<h2 class="fishotel-misc-card-title"><?php esc_html_e( 'Numbers', 'fishotel-misc-plugin' ); ?></h2>
			</div>
			<p class="fishotel-misc-card-desc"><?php esc_html_e( 'A group\'s three days: Received (the day it arrived), Finished QT (the day it moves from the Spa into the Clean Room; it can be changed per group) and Ready to ship. A group is ready to ship from the date you choose: its fish order\'s date ("Ready to ship" on the fish order, Fish orders tab) or its own date (the Systems box on the product page, or Dates on the phone). The number below never makes anything ready to ship: it is only the suggested date (Received + this many days) shown next to the date pickers, which a tap on "suggested …" fills in.', 'fishotel-misc-plugin' ); ?></p>

			<div class="fh-cr-field fh-cr-field--row">
				<label class="fh-cr-label" for="fh-cr-days"><?php esc_html_e( 'Suggested Ready to ship day: days after Received (1–120)', 'fishotel-misc-plugin' ); ?></label>
				<input type="number" id="fh-cr-days" class="fh-cr-input fh-cr-input--num" name="sale_ready_days" min="<?php echo esc_attr( Settings::SALE_READY_MIN ); ?>" max="<?php echo esc_attr( Settings::SALE_READY_MAX ); ?>" step="1" required value="<?php echo esc_attr( $settings['sale_ready_days'] ); ?>">
			</div>
			<div class="fh-cr-field fh-cr-field--row">
				<label class="fh-cr-label" for="fh-cr-floor"><?php esc_html_e( 'Copper floor', 'fishotel-misc-plugin' ); ?></label>
				<input type="number" id="fh-cr-floor" class="fh-cr-input fh-cr-input--num" name="copper_floor" min="0" max="9.99" step="0.01" required value="<?php echo esc_attr( $settings['copper_floor'] ); ?>">
			</div>
			<div class="fh-cr-field fh-cr-field--row">
				<label class="fh-cr-label" for="fh-cr-target"><?php esc_html_e( 'Copper target', 'fishotel-misc-plugin' ); ?></label>
				<input type="number" id="fh-cr-target" class="fh-cr-input fh-cr-input--num" name="copper_target" min="0" max="9.99" step="0.01" required value="<?php echo esc_attr( $settings['copper_target'] ); ?>">
			</div>
			<div class="fh-cr-field fh-cr-field--row">
				<label class="fh-cr-label" for="fh-cr-confirm"><?php esc_html_e( 'Voice auto-confirm (seconds, 0 = tap to confirm)', 'fishotel-misc-plugin' ); ?></label>
				<input type="number" id="fh-cr-confirm" class="fh-cr-input fh-cr-input--num" name="auto_confirm_seconds" min="<?php echo esc_attr( Settings::AUTO_CONFIRM_MIN ); ?>" max="<?php echo esc_attr( Settings::AUTO_CONFIRM_MAX ); ?>" step="1" required value="<?php echo esc_attr( $settings['auto_confirm_seconds'] ); ?>">
			</div>
			<div class="fh-cr-field fh-cr-field--row">
				<div>
					<span class="fh-cr-label"><?php esc_html_e( 'Mic button on the Front Desk', 'fishotel-misc-plugin' ); ?></span>
					<p class="fishotel-misc-card-desc"><?php esc_html_e( 'Off: the Copper button takes its place; the typed phrase box still understands the same grammar.', 'fishotel-misc-plugin' ); ?></p>
				</div>
				<label class="fishotel-misc-toggle">
					<input type="checkbox" name="voice_enabled" value="1" <?php checked( ! empty( $settings['voice_enabled'] ) ); ?>>
					<span class="slider"></span>
				</label>
			</div>
			<?php $fh_feeding = Feeding::setting_text( Ship_Lines::state( array( Feeding::SETTING => true ) ) ); // What the tick does, and why it cannot right now. ?>
			<div class="fh-cr-field fh-cr-field--row">
				<div>
					<span class="fh-cr-label"><?php echo esc_html( $fh_feeding['label'] ); ?></span>
					<p class="fishotel-misc-card-desc"><?php echo esc_html( $fh_feeding['text'] ); ?></p>
					<?php if ( '' !== $fh_feeding['why'] ) : ?>
						<p class="fishotel-misc-card-desc fh-cr-feeding-why"><strong><?php echo esc_html( $fh_feeding['why'] ); ?></strong></p>
					<?php endif; ?>
				</div>
				<label class="fishotel-misc-toggle">
					<input type="checkbox" name="<?php echo esc_attr( Feeding::SETTING ); ?>" value="1" <?php checked( ! empty( $settings[ Feeding::SETTING ] ) ); ?>>
					<span class="slider"></span>
				</label>
			</div>
			<?php $fh_reserve = Reserve::setting_text(); // Reserved → Pull today → Shipped. ?>
			<div class="fh-cr-field fh-cr-field--row">
				<div>
					<span class="fh-cr-label"><?php echo esc_html( $fh_reserve['label'] ); ?></span>
					<p class="fishotel-misc-card-desc"><?php echo esc_html( $fh_reserve['text'] ); ?></p>
				</div>
				<label class="fishotel-misc-toggle">
					<input type="checkbox" name="<?php echo esc_attr( Reserve::SETTING ); ?>" value="1" <?php checked( ! empty( $settings[ Reserve::SETTING ] ) ); ?>>
					<span class="slider"></span>
				</label>
			</div>
			<?php $fh_loss = Loss_Stock::setting_text(); // A loss also lowers the shop's stock: off after the update. ?>
			<div class="fh-cr-field fh-cr-field--row">
				<div>
					<span class="fh-cr-label"><?php echo esc_html( $fh_loss['label'] ); ?></span>
					<p class="fishotel-misc-card-desc"><?php echo esc_html( $fh_loss['text'] ); ?></p>
				</div>
				<label class="fishotel-misc-toggle">
					<input type="checkbox" name="<?php echo esc_attr( Loss_Stock::SETTING ); ?>" value="1" <?php checked( ! empty( $settings[ Loss_Stock::SETTING ] ) ); ?>>
					<span class="slider"></span>
				</label>
			</div>
			<div class="fh-cr-field fh-cr-field--row">
				<div>
					<span class="fh-cr-label"><?php esc_html_e( 'Show real quarantine dates on fish pages', 'fishotel-misc-plugin' ); ?></span>
					<p class="fishotel-misc-card-desc"><?php esc_html_e( 'On: customers see two days. "Received" is the day the fish arrived. "Finished QT" is the Ready to ship day: the day it was ready, or, still to come, the day set here (else the suggested day). Customers never see the day the fish moved to a Clean Room tank, real or planned; that day stays on these staff screens. Where: once a fish is ready to ship, its green box on the fish page; a Coming Soon fish in its observation week says "In Observation"; and each fish line of a customer\'s invoice on the website. Never in e-mails or the PDF. A fish the records cannot vouch for keeps today\'s box. Off: every fish page shows today\'s box and panel, and invoice lines show no days. Leave this off until the page-cache check is done.', 'fishotel-misc-plugin' ); ?></p>
				</div>
				<label class="fishotel-misc-toggle">
					<input type="checkbox" name="<?php echo esc_attr( Public_Store::SETTING ); ?>" value="1" <?php checked( ! empty( $settings[ Public_Store::SETTING ] ) ); ?>>
					<span class="slider"></span>
				</label>
			</div>
			<?php
			$fh_origins = Line_Dates_Shop::origin_list( $store ); // What customers would read, each once.
			$fh_hidden  = Line_Dates_Shop::origin_hidden( $store ); // A box or section label: never shown.
			?>
			<div class="fh-cr-field fh-cr-field--row">
				<div>
					<span class="fh-cr-label"><?php esc_html_e( 'Show where fish came from (origin) to customers', 'fishotel-misc-plugin' ); ?></span>
					<p class="fishotel-misc-card-desc"><?php esc_html_e( 'On: while the quarantine dates are shown, each invoice line on the website (invoice page, cart, checkout, order pages) also says where its fish came from — the "Origin" of the fish order its fish group came from (Systems → Fish orders). Nothing else from the fish order is ever shown. Never in e-mails or the PDF. Off: no origin anywhere.', 'fishotel-misc-plugin' ); ?></p>
					<p class="fishotel-misc-card-desc fh-cr-origins">
						<strong><?php esc_html_e( 'What customers would read:', 'fishotel-misc-plugin' ); ?></strong>
						<?php if ( $fh_origins ) : ?>
							<?php echo esc_html( implode( ' · ', $fh_origins ) ); ?>
						<?php else : ?>
							<?php esc_html_e( 'no fish order has an origin yet.', 'fishotel-misc-plugin' ); ?>
						<?php endif; ?>
						<?php if ( $fh_hidden ) : ?>
							<br><strong><?php esc_html_e( 'Never shown (a box or section, not a place):', 'fishotel-misc-plugin' ); ?></strong>
							<?php echo esc_html( implode( ' · ', $fh_hidden ) ); ?>
						<?php endif; ?>
						<br><?php esc_html_e( 'The order import also fills this field from a sheet\'s origin, section or box/section column, so a box or section label can land here; those are never shown. A long place is cut at a word, with "…". If a value is not where the fish came from, change it on that fish order.', 'fishotel-misc-plugin' ); ?>
					</p>
				</div>
				<label class="fishotel-misc-toggle">
					<input type="checkbox" name="<?php echo esc_attr( Line_Dates::ORIGIN_SETTING ); ?>" value="1" <?php checked( ! empty( $settings[ Line_Dates::ORIGIN_SETTING ] ) ); ?>>
					<span class="slider"></span>
				</label>
			</div>
			<p class="fh-cr-actions-row">
				<button type="submit" class="button button-primary fh-cr-save"><?php esc_html_e( 'Save Settings', 'fishotel-misc-plugin' ); ?></button>
				<a class="button" href="<?php echo esc_url( $labels_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Print tank labels', 'fishotel-misc-plugin' ); ?></a>
			</p>
		</form>

		<?php /* ── Medications ───────────────────────────────────── */ ?>
		<?php include Clean_Room::path() . 'views/medications.php'; ?>

		<?php /* ── Protocol ──────────────────────────────────────── */ ?>
		<form id="fishotel-cleanroom-protocol" class="fishotel-misc-card fh-cr-card fh-cr-card--wide" method="post" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" onsubmit="return false;" data-template="<?php echo esc_attr( $template_name ); ?>" data-page-url="<?php echo esc_url( Admin::page_url( 'settings' ) ); ?>">
			<?php wp_nonce_field( Settings::NONCE_ACTION ); ?>
			<input type="hidden" name="action" value="fishotel_cleanroom_protocol">
			<input type="hidden" name="op" value="save">
			<input type="hidden" name="template" value="<?php echo esc_attr( $template_name ); ?>">
			<div class="fishotel-misc-card-header">
				<div class="fishotel-misc-card-icon"><span class="dashicons dashicons-list-view"></span></div>
				<h2 class="fishotel-misc-card-title"><?php esc_html_e( 'Treatment schedules', 'fishotel-misc-plugin' ); ?></h2>
			</div>
			<p class="fishotel-misc-card-desc"><?php esc_html_e( 'Each Spa building runs one of these templates (Layout, below); a building without one runs the default. The daily to-do of every tank comes from its building\'s template: day 1 is the Received day; "every" repeats a step until the last day; "where" limits it to the Spa or the Clean Room. The five seeds are the workbook\'s schedules with site day = sheet day + 1; a dose logged on the Front Desk ticks the dose step that names the same medication.', 'fishotel-misc-plugin' ); ?></p>

			<div class="fh-cr-template-bar">
				<label class="fh-cr-label" for="fh-cr-template"><?php esc_html_e( 'Template', 'fishotel-misc-plugin' ); ?></label>
				<select id="fh-cr-template" class="fh-cr-input fh-cr-template-pick">
					<?php foreach ( array_keys( $protocols['templates'] ) as $fh_name ) : ?>
						<option value="<?php echo esc_attr( $fh_name ); ?>" <?php selected( $template_name, $fh_name ); ?>><?php echo esc_html( $fh_name . ( (string) $fh_name === $protocols['default'] ? ' ' . __( '(default)', 'fishotel-misc-plugin' ) : '' ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="button" class="button button-small fh-cr-template-add"><?php esc_html_e( 'Add', 'fishotel-misc-plugin' ); ?></button>
				<button type="button" class="button button-small fh-cr-template-rename"><?php esc_html_e( 'Rename', 'fishotel-misc-plugin' ); ?></button>
				<button type="button" class="button button-small fh-cr-template-default" <?php disabled( $template_name === $protocols['default'] ); ?>><?php esc_html_e( 'Make default', 'fishotel-misc-plugin' ); ?></button>
				<button type="button" class="button button-small fh-cr-template-delete" <?php disabled( count( $protocols['templates'] ) <= 1 ); ?>><?php esc_html_e( 'Delete', 'fishotel-misc-plugin' ); ?></button>
			</div>
			<div class="fh-cr-run-sentences">
				<?php foreach ( Missed::template_sentences( $protocol, Missed::option() ) as $fh_run_sentence ) : // How its medication runs are counted (0.46.39): read only. ?>
					<p class="fh-cr-sub fh-cr-run-sentence"><?php echo esc_html( $fh_run_sentence ); ?></p>
				<?php endforeach; ?>
			</div>

			<div class="fh-cr-field fh-cr-used-for">
				<label class="fh-cr-label" for="fh-cr-used-for"><?php esc_html_e( 'Used for', 'fishotel-misc-plugin' ); ?></label>
				<input type="text" id="fh-cr-used-for" class="fh-cr-input" name="used_for" value="<?php echo esc_attr( implode( ', ', (array) $used_for ) ); ?>" maxlength="<?php echo esc_attr( ( Temp_Tanks::MAX_TAG + 2 ) * Temp_Tanks::MAX_TAGS ); ?>" placeholder="<?php esc_attr_e( 'what this schedule treats — a few words, commas between (e.g. bacterial infection)', 'fishotel-misc-plugin' ); ?>">
				<p class="fh-cr-sub"><?php esc_html_e( 'Setting up a temporary tank asks "What is it for?" and offers these words; choosing one offers the schedules that carry it. Saved with the template. Only Trifecta comes with one (bacterial infection) — the rest are yours to fill.', 'fishotel-misc-plugin' ); ?></p>
			</div>

			<p class="fh-cr-sub"><?php esc_html_e( 'A step\'s day is a day number, the first weekday after QT start (never the QT start day itself), or so many days after a step above it (counted from that step\'s first day).', 'fishotel-misc-plugin' ); ?></p>
			<table class="widefat fh-cr-table fh-cr-protocol fh-cr-steps" id="fh-cr-protocol-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Step', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Kind', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col" class="fh-cr-num"><?php esc_html_e( 'Day', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col" class="fh-cr-num"><?php esc_html_e( 'Every', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col" class="fh-cr-num"><?php esc_html_e( 'Until', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Where', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Hint', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col"></th>
					</tr>
				</thead>
				<tbody>
					<?php
					$fh_above = array();
					foreach ( $protocol as $fh_i => $fh_step ) :
						$fh_field = static function ( $name ) use ( $fh_i ) {
							return 'name="steps[' . esc_attr( $fh_i ) . '][' . esc_attr( $name ) . ']"';
						};
						?>
						<tr class="fh-cr-step" data-when="<?php echo esc_attr( $fh_step['rule']['type'] ?? 'day' ); ?>" data-once="<?php echo (int) $fh_step['every'] > 0 ? '0' : '1'; ?>">
							<td><input type="text" class="fh-cr-input" name="steps[<?php echo esc_attr( $fh_i ); ?>][label]" value="<?php echo esc_attr( $fh_step['label'] ); ?>" maxlength="80"></td>
							<td>
								<select class="fh-cr-input" name="steps[<?php echo esc_attr( $fh_i ); ?>][kind]">
									<?php foreach ( Protocol::KINDS as $fh_kind ) : ?>
										<option value="<?php echo esc_attr( $fh_kind ); ?>" <?php selected( $fh_step['kind'], $fh_kind ); ?>><?php echo esc_html( str_replace( '_', ' ', $fh_kind ) ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td><?php include Clean_Room::path() . 'views/step-day.php'; ?></td>
							<td><input type="number" class="fh-cr-input fh-cr-input--num" name="steps[<?php echo esc_attr( $fh_i ); ?>][every]" min="0" max="60" value="<?php echo esc_attr( $fh_step['every'] ); ?>"></td>
							<td><input type="number" class="fh-cr-input fh-cr-input--num" name="steps[<?php echo esc_attr( $fh_i ); ?>][until]" min="1" max="<?php echo esc_attr( Protocol::MAX_DAY ); ?>" value="<?php echo esc_attr( isset( $fh_step['rule'] ) ? ( $fh_step['rule']['for'] ?? '' ) : ( null === $fh_step['until'] ? '' : $fh_step['until'] ) ); ?>"><small class="fh-cr-stepday__until"><?php esc_html_e( 'days in all', 'fishotel-misc-plugin' ); ?></small></td>
							<td>
								<select class="fh-cr-input" name="steps[<?php echo esc_attr( $fh_i ); ?>][where]">
									<?php foreach ( Protocol::WHERES as $fh_where ) : ?>
										<option value="<?php echo esc_attr( $fh_where ); ?>" <?php selected( $fh_step['where'], $fh_where ); ?>><?php echo esc_html( 'any' === $fh_where ? __( 'anywhere', 'fishotel-misc-plugin' ) : Layout::area_label( $fh_where ) ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td><input type="text" class="fh-cr-input" name="steps[<?php echo esc_attr( $fh_i ); ?>][note]" value="<?php echo esc_attr( $fh_step['note'] ); ?>" maxlength="200"></td>
							<td><button type="button" class="button button-small fh-cr-step-remove">&times;</button></td>
						</tr>
						<?php
						$fh_above[ $fh_i ] = (string) $fh_step['label'];
					endforeach;
					?>
				</tbody>
			</table>
			<template class="fh-cr-step-day">
				<?php
				// An empty row's Day cell, for "Add step" on an empty schedule.
				$fh_step  = null;
				$fh_above = array();
				$fh_field = static function ( $name ) {
					return 'name="steps[0][' . esc_attr( $name ) . ']"';
				};
				include Clean_Room::path() . 'views/step-day.php';
				?>
			</template>
			<p class="fh-cr-sub fh-cr-week-line" role="status" aria-live="polite"><?php echo esc_html( Protocol::week_line( $protocol ) ); ?></p>
			<p class="fh-cr-actions-row">
				<button type="button" class="button fh-cr-step-add"><?php esc_html_e( 'Add step', 'fishotel-misc-plugin' ); ?></button>
				<button type="submit" class="button button-primary fh-cr-protocol-save"><?php echo esc_html( sprintf( /* translators: %s: template name */ __( 'Save "%s"', 'fishotel-misc-plugin' ), $template_name ) ); ?></button>
				<button type="button" class="button fh-cr-protocol-reset"><?php echo esc_html( null !== Protocol::seed_template( $template_name ) ? __( 'Reset to the workbook\'s schedule', 'fishotel-misc-plugin' ) : __( 'Reset to the daily feeding', 'fishotel-misc-plugin' ) ); ?></button>
			</p>
			<p class="fh-cr-status fh-cr-protocol-said" role="status"></p>
		</form>

		<?php /* ── Missed steps in quarantine (0.46.39) ─────────── */ ?>
		<?php include Clean_Room::path() . 'views/settings-missed.php'; ?>

		<?php /* ── Layout ────────────────────────────────────────── */ ?>
		<div class="fishotel-misc-card fh-cr-card fh-cr-card--wide">
			<div class="fishotel-misc-card-header">
				<div class="fishotel-misc-card-icon"><span class="dashicons dashicons-layout"></span></div>
				<h2 class="fishotel-misc-card-title"><?php esc_html_e( 'Layout', 'fishotel-misc-plugin' ); ?></h2>
			</div>
			<p class="fishotel-misc-card-desc"><?php esc_html_e( 'Buildings are round hundreds (100–900); a tank\'s number is derived from its building, level (1 bottom, 2 top) and position (1 = leftmost) — never typed. Retire with the status instead of deleting: stays point at tanks. Each building runs a schedule template (blank = the default) and has a system volume in gallons (sump included — blank = the sum of its tanks); the Dose sheet suggests amounts from it and the workbook import matches the log\'s 205 / 100 systems to it.', 'fishotel-misc-plugin' ); ?></p>

			<?php foreach ( $groups as $fh_area => $fh_group ) : ?>
				<h3 class="fh-cr-h3"><?php echo esc_html( $fh_group['label'] ); ?></h3>
				<?php foreach ( $fh_group['buildings'] as $fh_entry ) : ?>
					<?php
					$fh_b       = $fh_entry['building'];
					$fh_gallons = Layout::system_gallons( $fh_b, $fh_entry['tanks'] );
					if ( Layout::is_own_water( $fh_b ) ) {
						// The temporary tanks: slots, each its own water.
						include Clean_Room::path() . 'views/settings-temp.php';
						continue;
					}
					?>
					<div class="fh-cr-layout-building">
						<form class="fh-cr-layout-form" data-op="building_save">
							<input type="hidden" name="id" value="<?php echo esc_attr( $fh_b['id'] ); ?>">
							<strong class="fh-cr-layout-number"><?php echo esc_html( $fh_b['number'] ); ?></strong>
							<input type="text" class="fh-cr-input" name="name" value="<?php echo esc_attr( $fh_b['name'] ); ?>" placeholder="<?php echo esc_attr( 'Building ' . $fh_b['number'] ); ?>" maxlength="60">
							<select class="fh-cr-input" name="status">
								<?php foreach ( Layout::BUILDING_STATUSES as $fh_status ) : ?>
									<option value="<?php echo esc_attr( $fh_status ); ?>" <?php selected( $fh_b['status'], $fh_status ); ?>><?php echo esc_html( str_replace( '_', ' ', $fh_status ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<input type="number" class="fh-cr-input fh-cr-input--num" name="sort" value="<?php echo esc_attr( $fh_b['sort'] ); ?>" title="<?php esc_attr_e( 'sort', 'fishotel-misc-plugin' ); ?>">
							<select class="fh-cr-input" name="schedule" title="<?php esc_attr_e( 'schedule template', 'fishotel-misc-plugin' ); ?>">
								<option value=""><?php echo esc_html( sprintf( /* translators: %s: the default template */ __( 'schedule: default (%s)', 'fishotel-misc-plugin' ), $protocols['default'] ) ); ?></option>
								<?php foreach ( array_keys( $protocols['templates'] ) as $fh_name ) : ?>
									<option value="<?php echo esc_attr( $fh_name ); ?>" <?php selected( $fh_b['schedule'], $fh_name ); ?>><?php echo esc_html( $fh_name ); ?></option>
								<?php endforeach; ?>
							</select>
							<input type="number" class="fh-cr-input fh-cr-input--num" name="system_gallons" value="<?php echo esc_attr( null === $fh_b['system_gallons'] ? '' : $fh_b['system_gallons'] ); ?>" min="0" max="9999" placeholder="<?php echo esc_attr( $fh_gallons > 0 ? $fh_gallons : 'gal' ); ?>" title="<?php esc_attr_e( 'system gallons (blank = the sum of the tanks)', 'fishotel-misc-plugin' ); ?>">
							<span class="fh-cr-sub fh-cr-sub--inline"><?php echo esc_html( Layout::system_label( $fh_gallons ) ); ?></span>
							<input type="text" class="fh-cr-input" name="notes" value="<?php echo esc_attr( $fh_b['notes'] ); ?>" placeholder="<?php esc_attr_e( 'notes', 'fishotel-misc-plugin' ); ?>">
							<button type="submit" class="button button-small"><?php esc_html_e( 'Save', 'fishotel-misc-plugin' ); ?></button>
						</form>

						<table class="widefat fh-cr-table fh-cr-layout-tanks">
							<tbody>
								<?php foreach ( $fh_entry['tanks'] as $fh_tank ) : ?>
									<tr>
										<td>
											<form class="fh-cr-layout-form" data-op="tank_save">
												<input type="hidden" name="id" value="<?php echo esc_attr( $fh_tank['id'] ); ?>">
												<strong class="fh-cr-layout-number"><?php echo esc_html( $fh_tank['number'] ); ?></strong>
												<span class="fh-cr-sub"><?php echo esc_html( Layout::LEVELS[ (int) $fh_tank['level'] ] ?? '' ); ?> · <?php echo esc_html( sprintf( /* translators: %d: position */ __( 'pos %d', 'fishotel-misc-plugin' ), (int) $fh_tank['position'] ) ); ?></span>
												<input type="text" class="fh-cr-input" name="size_label" value="<?php echo esc_attr( $fh_tank['size_label'] ); ?>" placeholder="<?php esc_attr_e( 'size', 'fishotel-misc-plugin' ); ?>" maxlength="40">
												<input type="number" class="fh-cr-input fh-cr-input--num" name="gallons" value="<?php echo esc_attr( $fh_tank['gallons'] ); ?>" min="0" max="9999" title="<?php esc_attr_e( 'gallons', 'fishotel-misc-plugin' ); ?>">
												<select class="fh-cr-input" name="status">
													<?php foreach ( Layout::TANK_STATUSES as $fh_status ) : ?>
														<option value="<?php echo esc_attr( $fh_status ); ?>" <?php selected( $fh_tank['status'], $fh_status ); ?>><?php echo esc_html( $fh_status ); ?></option>
													<?php endforeach; ?>
												</select>
												<button type="submit" class="button button-small"><?php esc_html_e( 'Save', 'fishotel-misc-plugin' ); ?></button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
								<tr>
									<td>
										<form class="fh-cr-layout-form fh-cr-layout-form--add" data-op="tank_add">
											<input type="hidden" name="building_id" value="<?php echo esc_attr( $fh_b['id'] ); ?>">
											<span class="fh-cr-sub"><?php esc_html_e( 'Add tank:', 'fishotel-misc-plugin' ); ?></span>
											<select class="fh-cr-input" name="level">
												<option value="2"><?php esc_html_e( 'top', 'fishotel-misc-plugin' ); ?></option>
												<option value="1"><?php esc_html_e( 'bottom', 'fishotel-misc-plugin' ); ?></option>
											</select>
											<input type="number" class="fh-cr-input fh-cr-input--num" name="position" min="1" max="9" value="1" title="<?php esc_attr_e( 'position (1 = leftmost)', 'fishotel-misc-plugin' ); ?>">
											<input type="text" class="fh-cr-input" name="size_label" placeholder="<?php esc_attr_e( '20G long', 'fishotel-misc-plugin' ); ?>" maxlength="40">
											<input type="number" class="fh-cr-input fh-cr-input--num" name="gallons" min="0" max="9999" placeholder="20">
											<button type="submit" class="button button-small"><?php esc_html_e( 'Add', 'fishotel-misc-plugin' ); ?></button>
										</form>
									</td>
								</tr>
							</tbody>
						</table>
					</div>
				<?php endforeach; ?>
			<?php endforeach; ?>

			<form class="fh-cr-layout-form fh-cr-layout-form--add" data-op="building_add">
				<span class="fh-cr-sub"><?php esc_html_e( 'Add building:', 'fishotel-misc-plugin' ); ?></span>
				<select class="fh-cr-input" name="area">
					<?php foreach ( Layout::AREAS as $fh_key => $fh_label ) : ?>
						<option value="<?php echo esc_attr( $fh_key ); ?>"><?php echo esc_html( $fh_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="number" class="fh-cr-input fh-cr-input--num" name="number" min="100" max="900" step="100" placeholder="700" required>
				<input type="text" class="fh-cr-input" name="name" placeholder="<?php esc_attr_e( 'name (optional)', 'fishotel-misc-plugin' ); ?>" maxlength="60">
				<select class="fh-cr-input" name="status">
					<?php foreach ( Layout::BUILDING_STATUSES as $fh_status ) : ?>
						<option value="<?php echo esc_attr( $fh_status ); ?>"><?php echo esc_html( str_replace( '_', ' ', $fh_status ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button button-small"><?php esc_html_e( 'Add', 'fishotel-misc-plugin' ); ?></button>
			</form>
			<p class="fh-cr-status fh-cr-layout-status" aria-live="polite"></p>
		</div>

		<?php /* ── Box rates ─────────────────────────────────────── */ ?>
		<form id="fishotel-cleanroom-box-rates" class="fishotel-misc-card fh-cr-card fh-cr-card--wide" method="post" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" onsubmit="return false;">
			<?php wp_nonce_field( Settings::NONCE_ACTION ); ?>
			<input type="hidden" name="action" value="fishotel_cleanroom_box_rates">
			<div class="fishotel-misc-card-header">
				<div class="fishotel-misc-card-icon"><span class="dashicons dashicons-archive"></span></div>
				<h2 class="fishotel-misc-card-title"><?php esc_html_e( 'Box rates', 'fishotel-misc-plugin' ); ?></h2>
			</div>
			<p class="fishotel-misc-card-desc"><?php esc_html_e( 'The per-box shipping and the re-ox fee each supplier charges by origin. The order editor\'s "Suggest" button fills the import & re-ox fees with boxes × (per box + re-ox) for the order\'s supplier and origin — never on its own. A row with no origin stands for every origin of that supplier.', 'fishotel-misc-plugin' ); ?></p>

			<table class="widefat fh-cr-table fh-cr-box-rates" id="fh-cr-box-rates-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Supplier', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Origin', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col" class="fh-cr-num"><?php esc_html_e( 'Per box', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col" class="fh-cr-num"><?php esc_html_e( 'Re-ox', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col"></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $box_rates as $fh_i => $fh_rate ) : ?>
						<tr class="fh-cr-rate">
							<td><input type="text" class="fh-cr-input" name="rates[<?php echo esc_attr( $fh_i ); ?>][supplier]" value="<?php echo esc_attr( $fh_rate['supplier'] ); ?>" maxlength="80"></td>
							<td><input type="text" class="fh-cr-input" name="rates[<?php echo esc_attr( $fh_i ); ?>][origin]" value="<?php echo esc_attr( $fh_rate['origin'] ); ?>" maxlength="80"></td>
							<td><input type="number" step="0.01" min="0" class="fh-cr-input fh-cr-input--num" name="rates[<?php echo esc_attr( $fh_i ); ?>][per_box]" value="<?php echo esc_attr( number_format( (float) $fh_rate['per_box'], 2, '.', '' ) ); ?>"></td>
							<td><input type="number" step="0.01" min="0" class="fh-cr-input fh-cr-input--num" name="rates[<?php echo esc_attr( $fh_i ); ?>][reox]" value="<?php echo esc_attr( number_format( (float) $fh_rate['reox'], 2, '.', '' ) ); ?>"></td>
							<td><button type="button" class="button button-small fh-cr-rate-remove">&times;</button></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="fh-cr-actions-row">
				<button type="button" class="button fh-cr-rate-add"><?php esc_html_e( 'Add rate', 'fishotel-misc-plugin' ); ?></button>
				<button type="submit" class="button button-primary fh-cr-box-rates-save"><?php esc_html_e( 'Save box rates', 'fishotel-misc-plugin' ); ?></button>
			</p>
		</form>

		<?php /* ── Sizes ─────────────────────────────────────────── */ ?>
		<form id="fishotel-cleanroom-sizes" class="fishotel-misc-card fh-cr-card fh-cr-card--wide" method="post" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" onsubmit="return false;">
			<?php wp_nonce_field( Settings::NONCE_ACTION ); ?>
			<input type="hidden" name="action" value="fishotel_cleanroom_sizes">
			<div class="fishotel-misc-card-header">
				<div class="fishotel-misc-card-icon"><span class="dashicons dashicons-editor-expand"></span></div>
				<h2 class="fishotel-misc-card-title"><?php esc_html_e( 'Sizes', 'fishotel-misc-plugin' ); ?></h2>
			</div>
			<p class="fishotel-misc-card-desc"><?php esc_html_e( 'One list of fish sizes for the lines of fish orders and for fish groups — the same list the product variations use, so everything matches. It is the product attribute with "size" in its name; its terms are the sizes, in the order and with the labels (in inches) they have there. Nothing in this card changes a product; the tool below, "Tidy up the sizes", is the one thing that can.', 'fishotel-misc-plugin' ); ?></p>

			<?php if ( $fh_from_attr ) : ?>
				<div class="fh-cr-field fh-cr-field--row">
					<label class="fh-cr-label" for="fh-cr-size-attribute"><?php esc_html_e( 'Product attribute in use', 'fishotel-misc-plugin' ); ?></label>
					<?php if ( count( $fh_standard['attributes'] ) > 1 ) : ?>
						<select id="fh-cr-size-attribute" class="fh-cr-input" name="size_attribute">
							<?php foreach ( $fh_standard['attributes'] as $fh_attribute ) : ?>
								<option value="<?php echo esc_attr( $fh_attribute['taxonomy'] ); ?>" <?php selected( $fh_standard['attribute'], $fh_attribute['taxonomy'] ); ?>><?php echo esc_html( $fh_attribute['label'] . ' (' . $fh_attribute['taxonomy'] . ')' ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php else : ?>
						<span id="fh-cr-size-attribute"><strong><?php echo esc_html( $fh_standard['label'] ); ?></strong> <code><?php echo esc_html( $fh_standard['attribute'] ); ?></code></span>
					<?php endif; ?>
				</div>
				<p class="fh-cr-sub"><?php esc_html_e( 'The standard sizes (read-only here):', 'fishotel-misc-plugin' ); ?></p>
				<?php if ( $fh_standard['sizes'] ) : ?>
					<div class="fh-cr-summary fh-cr-sizes__list">
						<?php foreach ( $fh_standard['sizes'] as $fh_size ) : ?>
							<span class="fh-cr-chip" title="<?php echo esc_attr( $fh_size['slug'] ); ?>"><?php echo esc_html( $fh_size['label'] ); ?></span>
						<?php endforeach; ?>
					</div>
				<?php else : ?>
					<p class="fh-cr-muted"><?php esc_html_e( 'This attribute has no terms yet — add the sizes under Products → Attributes.', 'fishotel-misc-plugin' ); ?></p>
				<?php endif; ?>
				<p class="fh-cr-actions-row">
					<?php if ( count( $fh_standard['attributes'] ) > 1 ) : ?>
						<button type="submit" class="button button-primary fh-cr-sizes-save"><?php esc_html_e( 'Use this attribute', 'fishotel-misc-plugin' ); ?></button>
					<?php endif; ?>
					<a class="button" href="<?php echo esc_url( '' !== $sizes['terms_url'] ? $sizes['terms_url'] : $sizes['attributes_url'] ); ?>"><?php esc_html_e( 'Edit the sizes (Products → Attributes)', 'fishotel-misc-plugin' ); ?></a>
				</p>
			<?php else : ?>
				<p class="fh-cr-sub"><?php esc_html_e( 'No product attribute with "size" in its name exists yet, so this plain list is used until one does. One size per line, as it should be labelled (in inches).', 'fishotel-misc-plugin' ); ?></p>
				<div class="fh-cr-field">
					<label class="screen-reader-text" for="fh-cr-size-list"><?php esc_html_e( 'Sizes, one per line', 'fishotel-misc-plugin' ); ?></label>
					<textarea id="fh-cr-size-list" class="fh-cr-input fh-cr-sizes__text" name="size_list" rows="6" placeholder="<?php echo esc_attr( "1-2\"\n2-3.5\"\n3.5-5\"" ); ?>"><?php echo esc_textarea( $sizes['list_text'] ); ?></textarea>
				</div>
				<p class="fh-cr-actions-row">
					<button type="submit" class="button button-primary fh-cr-sizes-save"><?php esc_html_e( 'Save sizes', 'fishotel-misc-plugin' ); ?></button>
					<a class="button" href="<?php echo esc_url( $sizes['attributes_url'] ); ?>"><?php esc_html_e( 'Products → Attributes', 'fishotel-misc-plugin' ); ?></a>
				</p>
			<?php endif; ?>

			<?php // 0.46.35: the owner sizes fish by measuring them — a supplier's S / M / L is no size of the shop unless ticked. ?>
			<h3 class="fh-cr-h3"><?php esc_html_e( 'A supplier\'s size letters', 'fishotel-misc-plugin' ); ?></h3>
			<div class="fh-cr-field fh-cr-field--row">
				<div>
					<span class="fh-cr-label" id="fh-cr-size-letters-label"><?php esc_html_e( 'Turn a supplier\'s size letters (S, M, L …) into my Small / Medium / Large sizes', 'fishotel-misc-plugin' ); ?></span>
					<p class="fishotel-misc-card-desc"><?php esc_html_e( 'Off: when lines are imported, a letter such as S, M, L or Juv gives the line no size. The letter is kept in the line\'s notes, and you set the size after measuring the fish. A size the supplier writes in inches that is in your list is still used. Lines already saved never change.', 'fishotel-misc-plugin' ); ?></p>
				</div>
				<input type="hidden" name="size_letters_said" value="1">
				<label class="fishotel-misc-toggle">
					<input type="checkbox" name="size_letters" value="1" aria-labelledby="fh-cr-size-letters-label" <?php checked( ! empty( $settings['size_letters'] ) ); ?>>
					<span class="slider"></span>
				</label>
			</div>
			<p class="fh-cr-actions-row">
				<button type="submit" class="button button-primary fh-cr-sizes-save"><?php esc_html_e( 'Save', 'fishotel-misc-plugin' ); ?></button>
			</p>

			<h3 class="fh-cr-h3"><?php esc_html_e( 'Sizes in use on products', 'fishotel-misc-plugin' ); ?></h3>
			<p class="fh-cr-sub"><?php esc_html_e( 'Every size the variations of the fish products carry today — a term of a product attribute, or a value typed on one product — and how many products use it. The ones that are not in the standard list come first: they are what needs cleaning up, on the products themselves.', 'fishotel-misc-plugin' ); ?></p>
			<?php if ( ! $sizes['report'] ) : ?>
				<p class="fh-cr-muted"><?php esc_html_e( 'No variation of a fish product carries a size.', 'fishotel-misc-plugin' ); ?></p>
			<?php else : ?>
				<table class="widefat striped fh-cr-table fh-cr-sizes__report">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Size', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Where it comes from', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col" class="fh-cr-num"><?php esc_html_e( 'Products', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Standard?', 'fishotel-misc-plugin' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $sizes['report'] as $fh_row ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $fh_row['label'] ); ?></strong><?php echo $fh_row['label'] !== $fh_row['value'] ? ' <code>' . esc_html( $fh_row['value'] ) . '</code>' : ''; ?></td>
								<td><?php echo esc_html( $fh_row['global'] ? sprintf( /* translators: %s: attribute taxonomy */ __( 'attribute term (%s)', 'fishotel-misc-plugin' ), $fh_row['key'] ) : sprintf( /* translators: %s: attribute key */ __( 'typed on the product (%s)', 'fishotel-misc-plugin' ), $fh_row['key'] ) ); ?></td>
								<td class="fh-cr-num"><?php echo esc_html( $fh_row['products'] ); ?></td>
								<td>
									<?php if ( $fh_row['standard'] ) : ?>
										<span class="fh-cr-up"><?php esc_html_e( 'yes', 'fishotel-misc-plugin' ); ?></span>
									<?php else : ?>
										<span class="fh-cr-warn"><?php echo esc_html( $fh_row['why'] ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</form>

		<?php
		/* ── Tidy up the sizes (an owner's tool; needs WooCommerce) ── */
		if ( class_exists( '\FisHotel\Misc\Sections\Clean_Room\Admin_Sizes_Tidy' ) ) {
			\FisHotel\Misc\Sections\Clean_Room\Admin_Sizes_Tidy::render( $store, $settings );
		}
		?>

		<?php /* ── Box shares ────────────────────────────────────── */ ?>
		<div class="fishotel-misc-card fh-cr-card fh-cr-card--wide" id="fishotel-cleanroom-box-shares">
			<div class="fishotel-misc-card-header">
				<div class="fishotel-misc-card-icon"><span class="dashicons dashicons-chart-pie"></span></div>
				<h2 class="fishotel-misc-card-title"><?php esc_html_e( 'Box shares', 'fishotel-misc-plugin' ); ?></h2>
			</div>
			<p class="fishotel-misc-card-desc"><?php esc_html_e( 'What the site remembers about how much of a box ONE fish takes, per supplier, origin, fish and size — learned from the "% of box" typed on received order lines (the percent ÷ the received count; the latest order wins). The next order from the same place offers it back as "suggested N%". Change a value or forget a row here; a forgotten row comes back the next time such a line is saved.', 'fishotel-misc-plugin' ); ?></p>
			<?php if ( ! $shares ) : ?>
				<p class="fh-cr-sub"><?php esc_html_e( 'Nothing remembered yet. Type a % of box on a received line of a fish order and save it.', 'fishotel-misc-plugin' ); ?></p>
			<?php else : ?>
				<table class="widefat striped fh-cr-table fh-cr-shares">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Supplier', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Origin', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Fish', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Size', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col" class="fh-cr-num"><?php esc_html_e( '% of a box per fish', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col" class="fh-cr-num"><?php esc_html_e( 'From orders', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Updated', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $shares as $fh_share ) : ?>
							<tr data-share="<?php echo esc_attr( $fh_share['id'] ); ?>">
								<td><?php echo esc_html( '' !== $fh_share['supplier'] ? $fh_share['supplier'] : '—' ); ?></td>
								<td><?php echo esc_html( '' !== $fh_share['origin'] ? $fh_share['origin'] : '—' ); ?></td>
								<td><?php echo esc_html( $fh_share['species'] ); ?><?php echo null === $fh_share['species_id'] ? ' <span class="fh-cr-sub fh-cr-sub--inline">' . esc_html__( 'by name', 'fishotel-misc-plugin' ) . '</span>' : ''; ?></td>
								<td><?php echo esc_html( '' !== $fh_share['size_slug'] ? ( '' !== $fh_share['size_label'] ? $fh_share['size_label'] : $fh_share['size_slug'] ) : '—' ); ?></td>
								<td class="fh-cr-num"><input type="number" class="fh-cr-input fh-cr-input--num fh-cr-share-value" value="<?php echo esc_attr( Costing::num( $fh_share['pct_per_fish'], '', 4 ) ); ?>" min="0.0001" max="<?php echo esc_attr( Costing::num( Costing::BOX_PCT_MAX ) ); ?>" step="0.0001" aria-label="<?php esc_attr_e( 'Percent of a box per fish', 'fishotel-misc-plugin' ); ?>"></td>
								<td class="fh-cr-num"><?php echo esc_html( $fh_share['order_count'] ); ?></td>
								<td><?php echo esc_html( Admin::site_time( $fh_share['updated_at'] ) ); ?></td>
								<td class="fh-cr-row__actions">
									<button type="button" class="button button-small fh-cr-share-save"><?php esc_html_e( 'Save', 'fishotel-misc-plugin' ); ?></button>
									<button type="button" class="button button-small fh-cr-share-delete"><?php esc_html_e( 'Forget', 'fishotel-misc-plugin' ); ?></button>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<?php /* ── Import workbook ───────────────────────────────── */ ?>
		<?php include Clean_Room::path() . 'views/import.php'; ?>

		<?php /* ── Saved import layouts (the order page's Import lines) ── */ ?>
		<?php include Clean_Room::path() . 'views/settings-import-layouts.php'; ?>

		<?php /* ── Sales statuses (Stats → Real sales) ───────────── */ ?>
		<?php include Clean_Room::path() . 'views/settings-sales.php'; ?>

		<?php /* ── Aliases ───────────────────────────────────────── */ ?>
		<div class="fishotel-misc-card fh-cr-card">
			<div class="fishotel-misc-card-header">
				<div class="fishotel-misc-card-icon"><span class="dashicons dashicons-microphone"></span></div>
				<h2 class="fishotel-misc-card-title"><?php esc_html_e( 'Learned aliases', 'fishotel-misc-plugin' ); ?></h2>
			</div>
			<p class="fishotel-misc-card-desc"><?php esc_html_e( 'What the Front Desk learned from "Not that fish": the spoken words on the left now mean the fish on the right.', 'fishotel-misc-plugin' ); ?></p>
			<?php if ( ! $aliases ) : ?>
				<p class="fh-cr-sub"><?php esc_html_e( 'Nothing learned yet.', 'fishotel-misc-plugin' ); ?></p>
			<?php else : ?>
				<table class="widefat striped fh-cr-table">
					<tbody>
						<?php foreach ( $aliases as $fh_alias ) : ?>
							<tr data-alias="<?php echo esc_attr( $fh_alias['id'] ); ?>">
								<td><code><?php echo esc_html( $fh_alias['alias'] ); ?></code></td>
								<td><?php echo esc_html( $fh_alias['species'] ); ?><?php echo $fh_alias['product_id'] ? ' <span class="fh-cr-sub">#' . esc_html( $fh_alias['product_id'] ) . '</span>' : ''; ?></td>
								<td class="fh-cr-row__actions"><button type="button" class="button button-small fh-cr-alias-delete"><?php esc_html_e( 'Forget', 'fishotel-misc-plugin' ); ?></button></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

	</div><!-- .fh-cr-columns -->
</div>
