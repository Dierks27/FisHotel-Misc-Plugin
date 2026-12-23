<?php
/**
 * To do — On the shelf (0.46.40): how many copper tests and how much of
 * each counted medication is left, at the foot of the tab. One row per
 * counted thing with its buttons, its reminder and a closed list of the
 * changes and of what was used since the count. Before the first count it
 * is one quiet line with a box to type the number, and nothing anywhere
 * else.
 *
 * Every form posts its fields with the row's revision (data-rev): a second
 * press, or a press from an older page, changes nothing and says so.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var array  $shelf_panel Shelf_Book::panel(): box, copper_tests, items, more.
 * @var array  $said        The answer of a press kept across the reload (at 'shelf').
 */

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Dates;
use FisHotel\Misc\Sections\Clean_Room\Shelf;
use FisHotel\Misc\Sections\Clean_Room\Shelf_Book;

$fh_shelf_meds = false;
?>
<section id="<?php echo esc_attr( Shelf_Book::ANCHOR ); ?>" class="fh-cr-shelf<?php echo $shelf_panel['items'] ? '' : ' is-quiet'; ?>" aria-labelledby="fh-shelf-title">
	<h2 id="fh-shelf-title"><?php esc_html_e( 'On the shelf', 'fishotel-misc-plugin' ); ?></h2>
	<?php if ( ! empty( $said ) && 'shelf' === $said['at'] ) : ?>
		<div class="fishotel-misc-notice fh-cr-flash fh-cr-shelf__kept fishotel-misc-notice--<?php echo esc_attr( ! empty( $said['ok'] ) ? 'success' : 'warning' ); ?>" role="<?php echo esc_attr( ! empty( $said['ok'] ) ? 'status' : 'alert' ); ?>"><?php echo esc_html( $said['text'] ); ?></div>
	<?php endif; ?>
	<p class="fh-cr-status fh-cr-shelf__status" aria-live="polite"></p>

	<?php if ( empty( $shelf_panel['copper_tests'] ) ) : ?>
		<form class="fh-cr-shelf__form fh-cr-shelf__first" data-verb="count" data-item="<?php echo esc_attr( Shelf::TESTS ); ?>" data-rev="0" onsubmit="return false;">
			<label for="fh-shelf-first"><?php esc_html_e( 'Copper tests on the shelf: not counted yet.', 'fishotel-misc-plugin' ); ?></label>
			<input type="text" inputmode="numeric" autocomplete="off" size="5" maxlength="10" id="fh-shelf-first" name="qty" class="fh-cr-input" placeholder="<?php esc_attr_e( 'how many', 'fishotel-misc-plugin' ); ?>">
			<button type="submit" class="button button-small"><?php esc_html_e( 'Save', 'fishotel-misc-plugin' ); ?></button>
		</form>
	<?php endif; ?>

	<?php foreach ( $shelf_panel['items'] as $fh_n => $fh_row ) : ?>
		<?php
		$fh_tests = '' === $fh_row['med'];
		$fh_units = $fh_tests ? array() : Shelf_Book::units( (string) $fh_row['type_in'] );
		$fh_sid   = 'fh-shelf-' . (int) $fh_n;
		$fh_need  = Shelf::need_text( $fh_row );
		$fh_none  = Shelf::unknown_text( $fh_row );
		$fh_shelf_meds = $fh_shelf_meds || ! $fh_tests;
		$fh_data  = ' data-item="' . esc_attr( $fh_row['key'] ) . '" data-rev="' . esc_attr( (string) (int) $fh_row['item']['rev'] ) . '" onsubmit="return false;"';
		$fh_unit  = static function () use ( $fh_units ) {
			if ( count( $fh_units ) > 1 ) {
				echo '<select name="unit" class="fh-cr-input" aria-label="' . esc_attr__( 'Unit', 'fishotel-misc-plugin' ) . '">';
				foreach ( $fh_units as $fh_one ) {
					echo '<option value="' . esc_attr( $fh_one ) . '">' . esc_html( $fh_one ) . '</option>';
				}
				echo '</select>';
			} elseif ( $fh_units ) {
				echo '<span>' . esc_html( $fh_units[0] ) . '</span>';
			}
		};
		?>
		<div class="fh-cr-shelf__item<?php echo $fh_row['red'] ? ' is-red' : ''; ?>" data-item="<?php echo esc_attr( $fh_row['key'] ); ?>">
			<p class="fh-cr-shelf__left">
				<strong><?php echo esc_html( $fh_row['name'] . ': ' . Shelf::left_text( $fh_row ) ); ?></strong>
				<?php if ( '' !== $fh_row['ordered'] ) : ?>
					<span class="fh-cr-shelf__ordered"><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'ordered %s', 'fishotel-misc-plugin' ), Dates::us( $fh_row['ordered'] ) ) ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $fh_need ) : ?>
					<span class="fh-cr-shelf__need"><?php echo esc_html( $fh_need ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $fh_none ) : ?>
					<span class="fh-cr-shelf__unknown"><?php echo esc_html( $fh_none ); ?></span>
				<?php endif; ?>
			</p>
			<div class="fh-cr-shelf__forms">
				<form class="fh-cr-shelf__form" data-verb="count"<?php echo $fh_data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>>
					<label for="<?php echo esc_attr( $fh_sid . '-count' ); ?>"><?php echo esc_html( $fh_tests ? __( 'Count them', 'fishotel-misc-plugin' ) : __( 'Count', 'fishotel-misc-plugin' ) ); ?></label>
					<input type="text" inputmode="decimal" autocomplete="off" size="6" maxlength="10" id="<?php echo esc_attr( $fh_sid . '-count' ); ?>" name="qty" class="fh-cr-input">
					<?php $fh_unit(); ?>
					<button type="submit" class="button button-small"><?php esc_html_e( 'Save', 'fishotel-misc-plugin' ); ?></button>
				</form>
				<form class="fh-cr-shelf__form" data-verb="add"<?php echo $fh_data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>>
					<?php if ( $fh_tests ) : ?>
						<label for="<?php echo esc_attr( $fh_sid . '-add' ); ?>"><?php echo esc_html( sprintf( /* translators: %d: tests in a box */ __( 'Boxes of %d', 'fishotel-misc-plugin' ), (int) $shelf_panel['box'] ) ); ?></label>
						<input type="text" inputmode="numeric" autocomplete="off" size="4" maxlength="10" id="<?php echo esc_attr( $fh_sid . '-add' ); ?>" name="boxes" class="fh-cr-input" value="1">
						<button type="submit" class="button button-small"><?php esc_html_e( 'Add boxes', 'fishotel-misc-plugin' ); ?></button>
					<?php else : ?>
						<label for="<?php echo esc_attr( $fh_sid . '-add' ); ?>"><?php esc_html_e( 'Came in', 'fishotel-misc-plugin' ); ?></label>
						<input type="text" inputmode="decimal" autocomplete="off" size="6" maxlength="10" id="<?php echo esc_attr( $fh_sid . '-add' ); ?>" name="qty" class="fh-cr-input">
						<?php $fh_unit(); ?>
						<button type="submit" class="button button-small"><?php esc_html_e( 'Add', 'fishotel-misc-plugin' ); ?></button>
					<?php endif; ?>
				</form>
				<form class="fh-cr-shelf__form" data-verb="used"<?php echo $fh_data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>>
					<?php if ( $fh_tests ) : ?>
						<button type="submit" class="button button-small"><?php esc_html_e( 'Used one, not logged', 'fishotel-misc-plugin' ); ?></button>
					<?php else : ?>
						<input type="hidden" name="noted" value="<?php echo esc_attr( (string) Shelf::noted( $fh_row ) ); ?>">
						<label for="<?php echo esc_attr( $fh_sid . '-used' ); ?>"><?php esc_html_e( 'Took', 'fishotel-misc-plugin' ); ?></label>
						<input type="text" inputmode="decimal" autocomplete="off" size="6" maxlength="10" id="<?php echo esc_attr( $fh_sid . '-used' ); ?>" name="qty" class="fh-cr-input">
						<?php $fh_unit(); ?>
						<button type="submit" class="button button-small"><?php esc_html_e( 'Used some, not logged', 'fishotel-misc-plugin' ); ?></button>
					<?php endif; ?>
				</form>
				<form class="fh-cr-shelf__form" data-verb="ordered"<?php echo $fh_data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>>
					<button type="submit" class="button button-small"><?php esc_html_e( 'I ordered more', 'fishotel-misc-plugin' ); ?></button>
				</form>
				<form class="fh-cr-shelf__form fh-cr-shelf__set" data-verb="remind"<?php echo $fh_data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>>
					<label for="<?php echo esc_attr( $fh_sid . '-remind' ); ?>"><?php esc_html_e( 'Remind me at', 'fishotel-misc-plugin' ); ?></label>
					<input type="text" inputmode="decimal" autocomplete="off" size="5" maxlength="10" id="<?php echo esc_attr( $fh_sid . '-remind' ); ?>" name="qty" class="fh-cr-input" value="<?php echo esc_attr( Shelf_Book::remind_value( $fh_row ) ); ?>">
					<?php $fh_unit(); ?>
					<?php if ( $fh_tests ) : ?>
						<label for="<?php echo esc_attr( $fh_sid . '-box' ); ?>"><?php esc_html_e( 'tests. A box holds', 'fishotel-misc-plugin' ); ?></label>
						<input type="text" inputmode="numeric" autocomplete="off" size="4" maxlength="10" id="<?php echo esc_attr( $fh_sid . '-box' ); ?>" name="box" class="fh-cr-input" value="<?php echo esc_attr( (string) (int) $shelf_panel['box'] ); ?>">
					<?php endif; ?>
					<button type="submit" class="button button-small"><?php esc_html_e( 'Save', 'fishotel-misc-plugin' ); ?></button>
					<span class="fh-cr-muted"><?php echo esc_html( $fh_tests ? __( '0 = never', 'fishotel-misc-plugin' ) : __( 'blank = only when the quarantines need more than is left', 'fishotel-misc-plugin' ) ); ?></span>
				</form>
			</div>
			<details class="fh-cr-shelf__list">
				<summary><?php esc_html_e( 'The last changes, and what was used since the count', 'fishotel-misc-plugin' ); ?></summary>
				<ul>
					<?php foreach ( $fh_row['changes'] as $fh_text ) : ?>
						<li><?php echo esc_html( $fh_text ); ?></li>
					<?php endforeach; ?>
				</ul>
				<p><?php echo esc_html( $fh_tests ? __( 'Copper readings since the count, the newest first:', 'fishotel-misc-plugin' ) : __( 'Doses since the count, the newest first:', 'fishotel-misc-plugin' ) ); ?></p>
				<?php if ( ! $fh_row['used'] ) : ?>
					<p class="fh-cr-muted"><?php esc_html_e( 'None yet.', 'fishotel-misc-plugin' ); ?></p>
				<?php else : ?>
					<ul>
						<?php foreach ( array_slice( $fh_row['used'], 0, 100 ) as $fh_text ) : ?>
							<li><?php echo esc_html( $fh_text ); ?></li>
						<?php endforeach; ?>
					</ul>
					<?php if ( count( $fh_row['used'] ) > 100 ) : ?>
						<p class="fh-cr-muted"><?php echo esc_html( sprintf( /* translators: %d: more lines */ __( 'and %d earlier, counted too.', 'fishotel-misc-plugin' ), count( $fh_row['used'] ) - 100 ) ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			</details>
		</div>
	<?php endforeach; ?>

	<?php if ( $shelf_panel['more'] ) : ?>
		<details class="fh-cr-shelf__more">
			<summary><?php esc_html_e( 'Count another medication', 'fishotel-misc-plugin' ); ?></summary>
			<form class="fh-cr-shelf__form" data-verb="count" data-item="" data-rev="0" onsubmit="return false;">
				<label for="fh-shelf-more"><?php esc_html_e( 'Medication', 'fishotel-misc-plugin' ); ?></label>
				<select id="fh-shelf-more" name="item" class="fh-cr-input fh-cr-shelf__pick">
					<?php foreach ( $shelf_panel['more'] as $fh_med ) : ?>
						<option value="<?php echo esc_attr( $fh_med['item'] ); ?>" data-units="<?php echo esc_attr( implode( ' ', $fh_med['units'] ) ); ?>"><?php echo esc_html( $fh_med['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="fh-shelf-more-qty"><?php esc_html_e( 'On the shelf now', 'fishotel-misc-plugin' ); ?></label>
				<input type="text" inputmode="decimal" autocomplete="off" size="6" maxlength="10" id="fh-shelf-more-qty" name="qty" class="fh-cr-input">
				<select name="unit" class="fh-cr-input fh-cr-shelf__units" aria-label="<?php esc_attr_e( 'Unit', 'fishotel-misc-plugin' ); ?>">
					<?php foreach ( $shelf_panel['more'][0]['units'] as $fh_one ) : ?>
						<option value="<?php echo esc_attr( $fh_one ); ?>"><?php echo esc_html( $fh_one ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button button-small"><?php esc_html_e( 'Start counting', 'fishotel-misc-plugin' ); ?></button>
			</form>
		</details>
	<?php endif; ?>

	<?php if ( ! empty( $shelf_panel['copper_tests'] ) ) : ?>
		<p class="fh-cr-muted fh-cr-shelf__rule"><?php esc_html_e( 'One copper reading is one test. The same number typed again in the same water within 10 minutes is the same test, also with the dot in another place (24, then 2.4). A copper test ticked Done with no number (also "Done late, on this day") takes no test off: type the reading, or press "Used one, not logged".', 'fishotel-misc-plugin' ); ?></p>
	<?php endif; ?>
	<?php if ( $fh_shelf_meds ) : ?>
		<p class="fh-cr-muted fh-cr-shelf__rule"><?php esc_html_e( 'A dose ticked Done counts as the suggested amount. If you used more or less, type the amount on the dose line before you press.', 'fishotel-misc-plugin' ); ?></p>
	<?php endif; ?>
</section>
