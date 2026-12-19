<?php
/**
 * The "Identify… / Correct the fish…" panel — a row the page's JS opens
 * under a stay (Stays tab) or under an order line (order page): the real
 * fish (the same search the order editor uses: products, the species
 * list, or a typed name), its scientific name (0.46.38.1), its size, or
 * "still unknown" with what it looks like. The inputs carry no name, so they are never part of a form that
 * surrounds the table; the JS posts them.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var array[] $sizes               The standard sizes (slug, label).
 * @var int     $fh_identify_colspan The columns of the table the row goes into.
 */

defined( 'ABSPATH' ) || exit;
?>
<template id="fh-cr-identify-template">
	<tr class="fh-cr-identify">
		<td colspan="<?php echo esc_attr( (int) $fh_identify_colspan ); ?>">
			<div class="fh-cr-fields__row fh-cr-identify__row">
				<label class="fh-cr-identify__fish">
					<?php esc_html_e( 'The real fish', 'fishotel-misc-plugin' ); ?>
					<span class="fh-cr-suggest-wrap"><input type="text" class="fh-cr-input fh-cr-identify-search" maxlength="120" autocomplete="off"></span>
				</label>
				<?php // 0.46.38.1: the fish's scientific name. Picking a fish fills it with the one the list shows; a fish on no record leaves it empty, with what the line was sent as and "Use it". What it holds at Save is stored. ?>
				<span class="fh-cr-identify__sci">
					<label class="fh-cr-identify__sci-box"><?php esc_html_e( 'Sci name', 'fishotel-misc-plugin' ); ?>
						<input type="text" class="fh-cr-input fh-cr-identify-sci" maxlength="120" autocomplete="off" spellcheck="false"></label>
					<?php // A split group becoming another fish (0.46.38.1): no box — it would keep no Sci name of its own. ?>
					<span class="fh-cr-sub fh-cr-identify__sci-none" hidden><?php esc_html_e( 'No Sci name: as another fish, this group keeps none of its own. Its fish order line keeps its own Sci name.', 'fishotel-misc-plugin' ); ?></span>
					<span class="fh-cr-sub fh-cr-identify__sent" hidden><span class="fh-cr-identify__sent-text"></span> <button type="button" class="button-link fh-cr-identify-sent-use"><?php esc_html_e( 'Use it', 'fishotel-misc-plugin' ); ?></button> · <button type="button" class="button-link fh-cr-identify-sent-off" title="<?php esc_attr_e( 'No scientific name for this fish: the note goes. What it was sent as is still kept.', 'fishotel-misc-plugin' ); ?>"><?php esc_html_e( 'none', 'fishotel-misc-plugin' ); ?></button></span>
				</span>
				<label>
					<?php esc_html_e( 'Size', 'fishotel-misc-plugin' ); ?>
					<select class="fh-cr-input fh-cr-identify-size">
						<option value=""><?php esc_html_e( 'none', 'fishotel-misc-plugin' ); ?></option>
						<?php foreach ( $sizes as $fh_size ) : ?>
							<option value="<?php echo esc_attr( $fh_size['slug'] ); ?>"><?php echo esc_html( $fh_size['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="fh-cr-identify__unknown"><input type="checkbox" class="fh-cr-identify-unknown"> <?php esc_html_e( 'Still unknown (??)', 'fishotel-misc-plugin' ); ?></label>
				<button type="button" class="button button-primary fh-cr-identify-save"><?php esc_html_e( 'Save', 'fishotel-misc-plugin' ); ?></button>
				<button type="button" class="button fh-cr-identify-cancel"><?php esc_html_e( 'Cancel', 'fishotel-misc-plugin' ); ?></button>
			</div>
			<p class="fh-cr-sub fh-cr-identify__hint"><?php esc_html_e( 'One correction: this group, its fish order line (which keeps what the label said) and the remembered box share are corrected together. If this group was split off from another one that is still a different fish, only this group changes and the order line gets a note; to correct every part of a split group at once, correct its line on the fish order.', 'fishotel-misc-plugin' ); ?></p>
		</td>
	</tr>
</template>
