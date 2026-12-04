<?php
/**
 * Room Board — Area → Building → Level grid of tank cards. A card's
 * fish are the lines of views/board-lines.php; its foot says once how
 * many of its groups have no sale date.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var array  $groups       Layout::group() over tanks with occupants.
 * @var array  $filters      area, species.
 * @var array  $totals       Admin::totals().
 * @var array  $settings     Settings.
 * @var array  $protocols    Settings::protocols().
 * @var array  $doses        Store::latest_doses(): building id => medication => { label, logged_at }.
 * @var array  $temp         Admin_Temp::board(): the Temporary area (building, slots, doses, sheet, closed).
 * @var array  $todo         Todo::build(): the day's list by water system (left, total).
 * @var array[] $sizes       The standard sizes (slug, label).
 * @var string $today        Site date.
 * @var bool   $tables_ok    Whether the tables exist.
 * @var bool   $can_settings Whether the Settings tab is offered.
 * @var string $labels_url   Printable labels URL.
 * @var array  $origins      Admin::origins(): stay id => the quarantine tank a cleared group came out of.
 */

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Dates;
use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_No_Product;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Board_Lines;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Layout;
use FisHotel\Misc\Sections\Clean_Room\Past_Due;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Reserve;
use FisHotel\Misc\Sections\Clean_Room\Todo;

$fh_species   = (string) $filters['species'];
$fh_temp_done = false;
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
			<label class="fh-cr-filter">
				<span><?php esc_html_e( 'Area', 'fishotel-misc-plugin' ); ?></span>
				<select name="area" class="fh-cr-input">
					<option value=""><?php esc_html_e( 'All', 'fishotel-misc-plugin' ); ?></option>
					<?php foreach ( Layout::AREAS as $fh_key => $fh_label ) : ?>
						<option value="<?php echo esc_attr( $fh_key ); ?>" <?php selected( $filters['area'], $fh_key ); ?>><?php echo esc_html( $fh_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="fh-cr-filter fh-cr-filter--grow">
				<span><?php esc_html_e( 'Species', 'fishotel-misc-plugin' ); ?></span>
				<input type="search" name="s" class="fh-cr-input" value="<?php echo esc_attr( $fh_species ); ?>" placeholder="<?php esc_attr_e( 'cardinal', 'fishotel-misc-plugin' ); ?>">
			</label>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'fishotel-misc-plugin' ); ?></button>
			<a class="button" href="<?php echo esc_url( Admin::page_url() ); ?>"><?php esc_html_e( 'Reset', 'fishotel-misc-plugin' ); ?></a>
		</form>
		<div class="fh-cr-actions">
			<a class="button" href="<?php echo esc_url( Clean_Room::front_desk_url( 0 ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Front Desk', 'fishotel-misc-plugin' ); ?></a>
			<a class="button" href="<?php echo esc_url( $labels_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Print tank labels', 'fishotel-misc-plugin' ); ?></a>
		</div>
	</div>

	<div class="fh-cr-summary">
		<a class="fh-cr-chip fh-cr-chip--todo<?php echo (int) $todo['left'] > 0 ? ' fh-cr-chip--warn' : ' fh-cr-chip--ready'; ?>" href="<?php echo esc_url( Admin_Temp::todo_url() ); ?>" title="<?php esc_attr_e( 'Everything due today, by water system — the To do tab.', 'fishotel-misc-plugin' ); ?>"><?php echo esc_html( ucfirst( (string) preg_replace( '/^[^:]+:\s*/', '', Todo::headline( $todo ) ) ) ); ?> &rarr;</a>
		<span class="fh-cr-chip" title="<?php echo esc_attr( Reserve::state_words( 'in_qt' )['help'] ); ?>"><strong><?php echo esc_html( $totals['in_qt'] ); ?></strong> <?php echo esc_html( _n( 'group in QT', 'groups in QT', (int) $totals['in_qt'], 'fishotel-misc-plugin' ) ); ?></span>
		<span class="fh-cr-chip" title="<?php echo esc_attr( Reserve::state_words( 'cleared' )['help'] ); ?>"><strong><?php echo esc_html( $totals['cleared'] ); ?></strong> <?php echo esc_html( _n( 'group finished QT', 'groups finished QT', (int) $totals['cleared'], 'fishotel-misc-plugin' ) ); ?></span>
		<span class="fh-cr-chip fh-cr-chip--ready" title="<?php echo esc_attr( Reserve::state_words( 'ready' )['help'] ); ?>"><strong><?php echo esc_html( $totals['ready'] ); ?></strong> <?php echo esc_html( _n( 'group ready', 'groups ready', (int) $totals['ready'], 'fishotel-misc-plugin' ) ); ?></span>
		<?php if ( ! empty( $totals['reserved'] ) ) : // Groups sold out (orders, by hand): never counted as cleared or for sale. ?>
			<span class="fh-cr-chip fh-cr-chip--reserved" title="<?php esc_attr_e( 'Groups whose every fish is reserved — for a customer\'s order or held by hand. They stay in their tank until they ship.', 'fishotel-misc-plugin' ); ?>"><strong><?php echo esc_html( $totals['reserved'] ); ?></strong> <?php echo esc_html( _n( 'group reserved', 'groups reserved', (int) $totals['reserved'], 'fishotel-misc-plugin' ) ); ?></span>
		<?php endif; ?>
		<?php if ( ! empty( $totals['on_invoice'] ) ) : // Groups whose every fish waits on an invoice not paid yet: never counted as cleared or for sale. ?>
			<span class="fh-cr-chip fh-cr-chip--invoiced" title="<?php echo esc_attr( Reserve::state_words( 'invoiced' )['help'] ); ?>"><strong><?php echo esc_html( $totals['on_invoice'] ); ?></strong> <?php echo esc_html( _n( 'group on invoice (unpaid)', 'groups on invoice (unpaid)', (int) $totals['on_invoice'], 'fishotel-misc-plugin' ) ); ?></span>
		<?php endif; ?>
		<?php if ( ! empty( $totals['past_due'] ) ) : // ACTION NEEDED (Past_Due): a planned day has passed — a ready day come while still in the Spa included. Opens the Fish groups tab filtered to them. ?>
			<a class="fh-cr-chip fh-cr-chip--pastdue" href="<?php echo esc_url( Past_Due::filter_url() ); ?>" title="<?php echo esc_attr( Past_Due::words()['help'] ); ?>"><strong><?php echo esc_html( (int) $totals['past_due'] ); ?></strong> <?php esc_html_e( 'past due', 'fishotel-misc-plugin' ); ?></a>
		<?php elseif ( $totals['ready_in_spa'] > 0 ) : // Groups read without the past-due rule (never on this page): the old warning. ?>
			<span class="fh-cr-chip fh-cr-chip--warn" title="<?php esc_attr_e( 'Their Ready to ship day has come but they are still in the Spa (IN QT). Move them to a Clean Room tank once their quarantine is done, or change their Ready to ship day.', 'fishotel-misc-plugin' ); ?>"><strong><?php echo esc_html( $totals['ready_in_spa'] ); ?></strong> <?php esc_html_e( 'past their Ready to ship day, still in the Spa', 'fishotel-misc-plugin' ); ?></span>
		<?php endif; ?>
		<?php if ( $totals['no_sale_date'] > 0 ) : ?>
			<a class="fh-cr-chip fh-cr-chip--muted" href="<?php echo esc_url( Admin::page_url( 'arrivals' ) ); ?>" title="<?php esc_attr_e( 'These groups are not ready to ship until they have a Ready to ship day. Set it on their fish order (Fish orders tab → "Ready to ship"), or give a group its own day on its product page.', 'fishotel-misc-plugin' ); ?>"><strong><?php echo esc_html( $totals['no_sale_date'] ); ?></strong> <?php esc_html_e( 'without a Ready to ship day', 'fishotel-misc-plugin' ); ?></a>
		<?php endif; ?>
		<?php if ( $totals['needs_id'] > 0 ) : ?>
			<a class="fh-cr-chip fh-cr-chip--warn" href="<?php echo esc_url( Admin::page_url( 'stays', array( 'needs_id' => '1' ) ) ); ?>" title="<?php esc_attr_e( 'Fish nobody knows yet (their name starts with ??). Name them with Identify… on the Fish groups tab, or on the phone.', 'fishotel-misc-plugin' ); ?>"><strong><?php echo esc_html( $totals['needs_id'] ); ?></strong> <?php echo esc_html( _n( 'needs identifying', 'need identifying', (int) $totals['needs_id'], 'fishotel-misc-plugin' ) ); ?></a>
		<?php endif; ?>
		<?php if ( isset( $no_product ) && (int) $no_product > 0 ) : ?>
			<a class="fh-cr-chip fh-cr-chip--warn fh-cr-chip--noproduct" href="<?php echo esc_url( Admin_No_Product::url() ); ?>" title="<?php esc_attr_e( 'Fish on a fish order that is not closed, or alive in a tank, that are not linked to a product of the shop yet. Opens the list: link each one to its product, or start a draft product for it.', 'fishotel-misc-plugin' ); ?>"><strong><?php echo esc_html( (int) $no_product ); ?></strong> <?php echo esc_html( _n( 'fish with no product yet', 'fish with no product yet', (int) $no_product, 'fishotel-misc-plugin' ) ); ?> &rarr;</a>
		<?php endif; ?>
		<span class="fh-cr-chip"><strong><?php echo esc_html( $totals['live'] ); ?></strong> <?php esc_html_e( 'fish alive', 'fishotel-misc-plugin' ); ?></span>
		<span class="fh-cr-chip"><strong><?php echo esc_html( $totals['empty'] ); ?></strong> / <?php echo esc_html( $totals['tanks'] ); ?> <?php esc_html_e( 'tanks empty', 'fishotel-misc-plugin' ); ?></span>
		<span class="fh-cr-summary__meta"><?php echo esc_html( Dates::us( $today ) ); ?></span>
	</div>
	<?php // What every tag on a card means, in plain words (Reserve::state_words(): the same words as each tag's tooltip). ?>
	<details class="fh-cr-legend">
		<summary><?php esc_html_e( 'What the tags mean', 'fishotel-misc-plugin' ); ?></summary>
		<ul>
			<?php foreach ( array( 'in_qt', 'cleared', 'ready', 'reserved', 'invoiced', 'closed' ) as $fh_key ) : ?>
				<?php $fh_words = Reserve::state_words( $fh_key ); ?>
				<li><span class="fh-cr-badge fh-cr-badge--<?php echo esc_attr( $fh_key ); ?>"><?php echo esc_html( $fh_words['label'] ); ?></span> <?php echo esc_html( $fh_words['help'] ); ?></li>
			<?php endforeach; ?>
			<li><span class="fh-cr-muted fh-cr-unrecorded"><?php echo esc_html( Reserve::unrecorded_words()['label'] ); ?></span> <?php echo esc_html( Reserve::unrecorded_words()['help'] ); ?></li>
			<li><span class="fh-cr-action"><?php echo esc_html( Past_Due::words()['label'] ); ?></span> <?php echo esc_html( Past_Due::words()['help'] ); ?></li>
			<li><span class="fh-cr-warn"><?php esc_html_e( 'needs identifying', 'fishotel-misc-plugin' ); ?></span> <?php esc_html_e( 'Nobody knows yet what this fish is (its name starts with ??). Name it with Identify… on the Fish groups tab or the phone.', 'fishotel-misc-plugin' ); ?></li>
			<li><?php esc_html_e( '"day 12" is a group\'s 12th day here (the day it was received is day 1). Cu is the copper level of the tank\'s water. A group\'s three days, in order: Received (the day it arrived) · Finished QT (it moved out of the Spa into a Clean Room tank) · Ready to ship (from this day its fish may be sold and shipped, once they stand in a Clean Room tank: its tag then reads READY; in a Spa tank it stays IN QT with ACTION NEEDED. Before that day a card shows the day as "ready 12-08-26").', 'fishotel-misc-plugin' ); ?></li>
		</ul>
	</details>
	<?php if ( ! empty( $todo['fast']['text'] ) ) : // A fish ships today and no tank group answers for it: no clean system is fed. ?>
		<p class="fh-cr-fast fh-cr-fast--all"><strong><?php echo esc_html( $todo['fast']['text'] ); ?></strong> <?php echo esc_html( $todo['fast']['hint'] ); ?></p>
	<?php endif; ?>

	<?php foreach ( $groups as $fh_area => $fh_group ) : ?>
		<?php
		if ( '' !== $filters['area'] && $filters['area'] !== $fh_area ) {
			continue;
		}
		if ( Layout::TEMP_AREA === $fh_area ) {
			// The temporary tanks are slots, not a rack: their own block.
			$fh_temp_done = true;
			include Clean_Room::path() . 'views/board-temp.php';
			continue;
		}
		?>
		<section class="fh-cr-area">
			<h2 class="fh-cr-area__title"><?php echo esc_html( $fh_group['label'] ); ?></h2>

			<?php foreach ( $fh_group['buildings'] as $fh_entry ) : ?>
				<?php
				$fh_building = $fh_entry['building'];
				$fh_counts   = Admin::totals( $fh_entry['tanks'] ); // The summary's rule: a group for sale counts as for sale, not in QT.
				$fh_in_qt    = $fh_counts['in_qt'];
				$fh_ready    = $fh_counts['ready'];
				$fh_coming   = 'coming_soon' === $fh_building['status'];
				$fh_off      = 'offline' === $fh_building['status'];
				$fh_gallons  = Layout::system_gallons( $fh_building, $fh_entry['tanks'] );
				$fh_doses    = isset( $doses[ (int) $fh_building['id'] ] ) ? $doses[ (int) $fh_building['id'] ] : array();
				?>
				<div class="fh-cr-building<?php echo $fh_coming ? ' is-coming' : ''; ?><?php echo $fh_off ? ' is-offline' : ''; ?>">
					<header class="fh-cr-building__head">
						<h3><?php echo esc_html( $fh_entry['label'] ); ?></h3>
						<span class="fh-cr-building__meta">
							<?php echo esc_html( $fh_gallons > 0 ? Layout::system_label( $fh_gallons ) : __( 'shared water (sump + skimmer)', 'fishotel-misc-plugin' ) ); ?>
							· <?php echo esc_html( Protocol::template_for( $fh_building, $protocols ) ); ?>
							<?php if ( $fh_coming ) : ?>
								· <?php esc_html_e( 'coming soon', 'fishotel-misc-plugin' ); ?>
							<?php elseif ( $fh_off ) : ?>
								· <?php esc_html_e( 'offline', 'fishotel-misc-plugin' ); ?>
							<?php else : ?>
								· <?php echo esc_html( sprintf( /* translators: %d: groups in quarantine */ _n( '%d group in QT', '%d groups in QT', $fh_in_qt, 'fishotel-misc-plugin' ), $fh_in_qt ) ); ?>
								<?php if ( $fh_ready > 0 ) : ?>
									· <?php echo esc_html( sprintf( /* translators: %d: groups for sale */ _n( '%d group ready', '%d groups ready', $fh_ready, 'fishotel-misc-plugin' ), $fh_ready ) ); ?>
								<?php endif; ?>
							<?php endif; ?>
						</span>
						<?php if ( $fh_doses ) : ?>
							<span class="fh-cr-building__doses">
								<?php
								$fh_parts = array();
								foreach ( $fh_doses as $fh_dose ) {
									$fh_parts[] = $fh_dose['label'] . ' ' . Admin::site_time( $fh_dose['logged_at'] );
								}
								echo esc_html( __( 'last dose:', 'fishotel-misc-plugin' ) . ' ' . implode( ' · ', $fh_parts ) );
								?>
							</span>
						<?php endif; ?>
					</header>

					<?php if ( '' !== Todo::fast_text( $todo, (int) $fh_building['id'] ) ) : // Its fish ship today: no Feed, and why. ?>
						<p class="fh-cr-fast"><?php echo esc_html( Todo::fast_text( $todo, (int) $fh_building['id'] ) ); ?></p>
					<?php endif; ?>

					<?php if ( ! $fh_entry['tanks'] ) : ?>
						<p class="fh-cr-building__empty"><?php esc_html_e( 'No tanks yet.', 'fishotel-misc-plugin' ); ?></p>
					<?php endif; ?>

					<?php foreach ( array( 2, 1 ) as $fh_level ) : ?>
						<?php if ( empty( $fh_entry['levels'][ $fh_level ] ) ) { continue; } ?>
						<div class="fh-cr-level">
							<span class="fh-cr-level__label"><?php echo esc_html( Layout::LEVELS[ $fh_level ] ); ?></span>
							<div class="fh-cr-tanks">
								<?php foreach ( $fh_entry['levels'][ $fh_level ] as $fh_tank ) : ?>
									<?php
									$fh_occupants = (array) ( $fh_tank['occupants'] ?? array() );
									$fh_card      = Board_Lines::card( $fh_occupants, $sizes ); // In order, the same fish gathered.
									$fh_match     = false;
									if ( '' !== $fh_species ) {
										foreach ( $fh_occupants as $fh_stay ) {
											if ( Admin::matches_species( $fh_stay, $fh_species ) ) {
												$fh_match = true;
												break;
											}
										}
									}
									$fh_dim    = ! $fh_occupants || ( '' !== $fh_species && ! $fh_match ) || 'offline' === $fh_tank['status'];
									$fh_late   = (bool) Past_Due::of_line( $fh_occupants ); // ACTION NEEDED: a dark red border and tint on the whole card.
									$fh_todo   = (array) ( $fh_tank['todo'] ?? array() );
									$fh_due    = array_values( array_filter( $fh_todo, static function ( $i ) { return empty( $i['done'] ); } ) );
									$fh_open   = count( $fh_due );
									$fh_labels = array_values( array_unique( array_map( static function ( $i ) { return (string) $i['label']; }, $fh_due ) ) );
									$fh_cu     = $fh_tank['copper'] ?? null;
									$fh_state  = $fh_cu ? Protocol::copper_state( (float) $fh_cu['value'], (float) $settings['copper_floor'] ) : 'none';
									?>
									<div class="fh-cr-tank<?php echo $fh_dim ? ' is-dim' : ''; ?><?php echo $fh_late ? ' is-pastdue' : ''; ?>">
										<div class="fh-cr-tank__head">
											<span class="fh-cr-tank__number"><?php echo esc_html( $fh_tank['number'] ); ?></span>
											<span class="fh-cr-tank__size"><?php echo esc_html( $fh_tank['size_label'] ); ?><?php echo 'offline' === $fh_tank['status'] ? ' · ' . esc_html__( 'offline', 'fishotel-misc-plugin' ) : ''; ?></span>
										</div>
										<?php if ( $fh_occupants ) : ?>
											<?php
											$fh_qt = false;
											include Clean_Room::path() . 'views/board-lines.php';
											?>
										<?php else : ?>
											<p class="fh-cr-tank__empty"><?php esc_html_e( 'empty', 'fishotel-misc-plugin' ); ?></p>
										<?php endif; ?>
										<div class="fh-cr-tank__foot">
											<?php if ( $fh_cu ) : ?>
												<span class="fh-cr-cu fh-cr-cu--<?php echo esc_attr( $fh_state ); ?>" title="<?php esc_attr_e( 'Copper level of the tank\'s water (the newest reading in this building)', 'fishotel-misc-plugin' ); ?>">Cu <?php echo esc_html( rtrim( rtrim( number_format( (float) $fh_cu['value'], 2, '.', '' ), '0' ), '.' ) ); ?></span>
											<?php endif; ?>
											<?php if ( $fh_todo ) : ?>
												<span class="fh-cr-todo"><?php echo esc_html( sprintf( /* translators: 1: open items, 2: all items */ __( 'to do: %1$d of %2$d left', 'fishotel-misc-plugin' ), $fh_open, count( $fh_todo ) ) ); ?></span>
												<?php if ( $fh_labels ) : ?>
													<span class="fh-cr-todo__due"><?php echo esc_html( implode( ' · ', $fh_labels ) ); ?></span>
												<?php endif; ?>
											<?php endif; ?>
											<?php if ( $fh_card['no_sale'] > 0 ) : ?>
												<a class="fh-cr-tank__nosale" href="<?php echo esc_url( Admin::tank_stays_url( (int) $fh_tank['number'], true ) ); ?>"><?php echo esc_html( sprintf( /* translators: %d: groups in this tank without a sale date */ __( 'No Ready to ship day set yet: %d', 'fishotel-misc-plugin' ), $fh_card['no_sale'] ) ); ?> &rarr;</a>
											<?php endif; ?>
											<a class="fh-cr-tank__link" href="<?php echo esc_url( Clean_Room::front_desk_url( (int) $fh_tank['number'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Front Desk', 'fishotel-misc-plugin' ); ?> &rarr;</a>
										</div>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
		</section>
	<?php endforeach; ?>

	<?php if ( ! $fh_temp_done && '' === $filters['area'] ) : ?>
		<?php include Clean_Room::path() . 'views/board-temp.php'; // No own-water building in the layout: the block says so. ?>
	<?php endif; ?>

	<p class="fh-cr-footnote">
		<?php esc_html_e( 'Tank numbers: hundreds = building, tens = level (1 bottom, 2 top), ones = position from the left. Every building is one water system: a dose, a test or a water change is done once for the whole building (the To do tab lists them that way). The Temporary slots (TEMP 1 · 901 …) are each their own water with their own schedule. New fish always go into the Spa — the quarantine (QT) tanks — first; the day they arrive is their Received day. A group has Finished QT on the day it moves from the Spa into a Clean Room tank. "day 12" is a group\'s 12th day here (its Received day is day 1). A fish nobody has identified yet reads "??" until somebody names it (Fish groups tab, or the phone). A group is Ready to ship from the date you choose — its fish order\'s "Ready to ship" date, or its own date on the product page — and not before; one whose date has come while it is still in the Spa is flagged. A card lists its fish in alphabetical order; the same fish of the same size and state share one line with the counts added up — click or tap a line to see its groups one by one. Each card also lists what is still due today; the QR label on each tank opens its phone screen (Front Desk).', 'fishotel-misc-plugin' ); ?>
	</p>
</div>
