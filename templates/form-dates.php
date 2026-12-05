<?php
/**
 * Formulaire Mode 3 : Sondage de dates / Réunion façon Framadate
 * (boutons Oui / Si besoin / Non, raccourcis Tout Oui / Tout Non,
 * tableau synthétique Desktop avec meilleur créneau mis en avant en vert + cartes Mobile).
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$campaign     = $cgt_sondage_campaign;
$counts       = $cgt_sondage_counts;
$edit_ctx     = $cgt_sondage_edit;
$edit_invalid = ! empty( $cgt_sondage_edit_invalid );
$config       = $campaign['config'];
$show_title   = ! empty( $cgt_sondage_show_title );

$is_edit_mode = is_array( $edit_ctx );
$edit_token   = $is_edit_mode ? (string) $edit_ctx['token'] : '';
$edit_sub     = $is_edit_mode ? $edit_ctx['submission'] : null;
$saved_slots  = ( $is_edit_mode && ! empty( $edit_ctx['participants'][0]['answers'] ) ) ? $edit_ctx['participants'][0]['answers'] : array();
$ref_fields   = $config['referent_fields'];
$slots        = $config['date_slots'];

$show_matrix  = ! empty( $config['show_public_results'] );
$report_data  = $show_matrix ? CGT_Sondages_Reports::get_campaign_report( (int) $campaign['id'], array( 'status' => 'confirme' ) ) : null;
?>
<div
	class="cgt-sondages-app"
	data-cgt-sondages-form="dates"
	data-slug="<?php echo esc_attr( (string) $campaign['slug'] ); ?>"
	data-mode="dates"
	data-edit-mode="<?php echo $is_edit_mode ? '1' : '0'; ?>"
	data-edit-token="<?php echo esc_attr( $edit_token ); ?>"
>
	<header class="cgt-sondages-card cgt-sondages-head">
		<?php if ( $show_title ) : ?>
			<h2 class="cgt-sondages-head__title"><?php echo esc_html( (string) $campaign['title'] ); ?></h2>
		<?php endif; ?>

		<div class="cgt-sondages-meta-row">
			<span class="cgt-sondages-meta-pill">📅 <?php esc_html_e( 'Sondage de dates', 'cgt-wp-sondages' ); ?></span>
			<?php if ( '' !== $campaign['location'] ) : ?>
				<span class="cgt-sondages-meta-pill">📍 <?php echo esc_html( (string) $campaign['location'] ); ?></span>
			<?php endif; ?>
			<span class="cgt-sondages-meta-pill">👥 <?php printf( esc_html__( '%d participant(s)', 'cgt-wp-sondages' ), (int) $counts['confirmed_submissions'] ); ?></span>
		</div>

		<?php if ( '' !== trim( (string) $campaign['description'] ) ) : ?>
			<div class="cgt-sondages-head__desc entry-content">
				<?php echo wp_kses_post( (string) $campaign['description'] ); ?>
			</div>
		<?php endif; ?>
	</header>

	<?php if ( $edit_invalid ) : ?>
		<div class="cgt-callout cgt-callout--warning" role="alert">
			<p><?php esc_html_e( 'Ce lien de modification est invalide ou a expiré.', 'cgt-wp-sondages' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( $is_edit_mode || $counts['is_open'] ) : ?>
		<form class="cgt-sondages-form" data-cgt-form novalidate>
			<div class="cgt-sondages-hp" aria-hidden="true">
				<label>Site web <input type="text" name="cgt_hp_website" tabindex="-1" autocomplete="off" /></label>
			</div>
			<input type="hidden" name="form_ts" value="<?php echo (int) $cgt_sondage_form_ts; ?>" />
			<input type="hidden" name="form_sig" value="<?php echo esc_attr( (string) $cgt_sondage_form_sig ); ?>" />

			<section class="cgt-sondages-card cgt-sondages-stage">
				<h3 class="cgt-sondages-stage__title"><?php esc_html_e( '1. Vos coordonnées', 'cgt-wp-sondages' ); ?></h3>
				<div class="cgt-sondages-grid">
					<?php if ( ! empty( $ref_fields['first_name']['enabled'] ) ) : ?>
						<p class="cgt-field">
							<label class="cgt-label"><?php echo esc_html( (string) $ref_fields['first_name']['label'] ); ?><?php echo ! empty( $ref_fields['first_name']['required'] ) ? '<span class="cgt-sondages-req">*</span>' : ''; ?></label>
							<input type="text" name="referent[first_name]" class="cgt-input" value="<?php echo esc_attr( $is_edit_mode ? (string) $edit_sub['referent_first_name'] : '' ); ?>" <?php echo ! empty( $ref_fields['first_name']['required'] ) ? 'required' : ''; ?> />
						</p>
					<?php endif; ?>
					<?php if ( ! empty( $ref_fields['last_name']['enabled'] ) ) : ?>
						<p class="cgt-field">
							<label class="cgt-label"><?php echo esc_html( (string) $ref_fields['last_name']['label'] ); ?><?php echo ! empty( $ref_fields['last_name']['required'] ) ? '<span class="cgt-sondages-req">*</span>' : ''; ?></label>
							<input type="text" name="referent[last_name]" class="cgt-input" value="<?php echo esc_attr( $is_edit_mode ? (string) $edit_sub['referent_last_name'] : '' ); ?>" <?php echo ! empty( $ref_fields['last_name']['required'] ) ? 'required' : ''; ?> />
						</p>
					<?php endif; ?>
					<?php if ( ! empty( $ref_fields['syndicat']['enabled'] ) ) : ?>
						<p class="cgt-field">
							<label class="cgt-label"><?php echo esc_html( (string) $ref_fields['syndicat']['label'] ); ?></label>
							<input type="text" name="referent[syndicat]" class="cgt-input" value="<?php echo esc_attr( $is_edit_mode ? (string) $edit_sub['referent_syndicat'] : '' ); ?>" />
						</p>
					<?php endif; ?>
					<?php if ( ! empty( $ref_fields['email']['enabled'] ) ) : ?>
						<p class="cgt-field">
							<label class="cgt-label"><?php echo esc_html( (string) $ref_fields['email']['label'] ); ?></label>
							<input type="email" name="referent[email]" class="cgt-input" value="<?php echo esc_attr( $is_edit_mode ? (string) $edit_sub['referent_email'] : '' ); ?>" />
						</p>
					<?php endif; ?>
				</div>
			</section>

			<section class="cgt-sondages-card cgt-sondages-stage">
				<div class="cgt-sondages-dates-head">
					<h3 class="cgt-sondages-stage__title"><?php esc_html_e( '2. Vos disponibilités par créneau', 'cgt-wp-sondages' ); ?></h3>
					<div class="cgt-sondages-dates-shortcuts">
						<button type="button" class="cgt-sondages-mini-btn" data-cgt-slots-all="yes">✓ <?php esc_html_e( 'Tout Oui', 'cgt-wp-sondages' ); ?></button>
						<button type="button" class="cgt-sondages-mini-btn" data-cgt-slots-all="no">✕ <?php esc_html_e( 'Tout Non', 'cgt-wp-sondages' ); ?></button>
					</div>
				</div>

				<div class="cgt-sondages-slots-list">
					<?php foreach ( $slots as $slot ) : ?>
						<?php
						$sid = (string) $slot['id'];
						$cur = isset( $saved_slots[ $sid ] ) ? (string) $saved_slots[ $sid ] : 'no';
						?>
						<div class="cgt-sondages-slot-row">
							<div class="cgt-sondages-slot-row__info">
								<strong><?php echo esc_html( (string) $slot['label'] ); ?></strong>
								<?php if ( '' !== (string) ( $slot['time'] ?? '' ) && false === strpos( (string) $slot['label'], (string) $slot['time'] ) ) : ?>
									<span><?php echo esc_html( (string) $slot['time'] ); ?></span>
								<?php endif; ?>
							</div>
							<div class="cgt-sondages-slot-row__choices" role="radiogroup" aria-label="<?php echo esc_attr( (string) $slot['label'] ); ?>">
								<label class="cgt-sondages-slot-btn is-yes">
									<input type="radio" name="slots[<?php echo esc_attr( $sid ); ?>]" value="yes" <?php checked( $cur, 'yes' ); ?> />
									<span>✓ <?php esc_html_e( 'Oui', 'cgt-wp-sondages' ); ?></span>
								</label>
								<label class="cgt-sondages-slot-btn is-maybe">
									<input type="radio" name="slots[<?php echo esc_attr( $sid ); ?>]" value="maybe" <?php checked( $cur, 'maybe' ); ?> />
									<span>~ <?php esc_html_e( 'Si besoin', 'cgt-wp-sondages' ); ?></span>
								</label>
								<label class="cgt-sondages-slot-btn is-no">
									<input type="radio" name="slots[<?php echo esc_attr( $sid ); ?>]" value="no" <?php checked( $cur, 'no' ); ?> />
									<span>✕ <?php esc_html_e( 'Non', 'cgt-wp-sondages' ); ?></span>
								</label>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<p class="cgt-field cgt-sondages-mt">
					<label class="cgt-label" for="cgt-dates-notes"><?php esc_html_e( 'Remarque (horaire de contrainte, visio possible…)', 'cgt-wp-sondages' ); ?></label>
					<input id="cgt-dates-notes" type="text" name="notes" class="cgt-input" value="<?php echo esc_attr( $is_edit_mode ? (string) $edit_sub['referent_notes'] : '' ); ?>" />
				</p>

				<div class="cgt-sondages-feedback" data-cgt-feedback role="alert" aria-live="polite" hidden></div>

				<div class="cgt-sondages-submit-row">
					<button type="submit" class="cgt-btn cgt-btn--primary cgt-sondages-submit-btn" data-cgt-submit-btn>
						<?php echo esc_html( (string) ( $config['submit_label'] ?: __( 'Enregistrer mes disponibilités', 'cgt-wp-sondages' ) ) ); ?>
					</button>
					<?php if ( $is_edit_mode ) : ?>
						<button type="button" class="cgt-btn cgt-btn--subtle cgt-sondages-cancel-btn" data-cgt-cancel-btn>
							<?php esc_html_e( 'Retirer ma participation', 'cgt-wp-sondages' ); ?>
						</button>
					<?php endif; ?>
				</div>
			</section>
		</form>

		<div class="cgt-sondages-card cgt-sondages-success" data-cgt-success aria-live="polite" hidden></div>
	<?php else : ?>
		<div class="cgt-callout cgt-callout--warning" role="status">
			<p><?php esc_html_e( 'Ce sondage de dates est clôturé.', 'cgt-wp-sondages' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( $show_matrix && is_array( $report_data ) ) : ?>
		<?php
		$slots_summary = $report_data['slots_summary'];
		$top_slots     = $report_data['top_slots'];
		$matrix        = $report_data['matrix'];
		$best_ids      = array();
		if ( ! empty( $top_slots ) && ( (int) $top_slots[0]['yes'] > 0 || (int) $top_slots[0]['maybe'] > 0 ) ) {
			$best_yes   = (int) $top_slots[0]['yes'];
			$best_maybe = (int) $top_slots[0]['maybe'];
			foreach ( $slots_summary as $ss ) {
				if ( (int) $ss['yes'] === $best_yes && (int) $ss['maybe'] === $best_maybe ) {
					$best_ids[] = (string) $ss['id'];
				}
			}
		}
		?>
		<section class="cgt-sondages-card cgt-sondages-framadate-board" data-cgt-framadate-board>
			<h3 class="cgt-sondages-stage__title"><?php esc_html_e( 'Disponibilités des camarades', 'cgt-wp-sondages' ); ?></h3>

			<?php if ( ! empty( $best_ids ) ) : ?>
				<div class="cgt-sondages-best-slot">
					<strong>🏆 <?php esc_html_e( 'Meilleur(s) créneau(x) actuel(s) :', 'cgt-wp-sondages' ); ?></strong>
					<?php
					$best_labels = array();
					foreach ( $slots_summary as $ss ) {
						if ( in_array( (string) $ss['id'], $best_ids, true ) ) {
							$best_labels[] = sprintf( '%s (%d Oui, %d Si besoin)', (string) $ss['label'], (int) $ss['yes'], (int) $ss['maybe'] );
						}
					}
					echo esc_html( implode( ' • ', $best_labels ) );
					?>
				</div>
			<?php endif; ?>

			<!-- Matrice Desktop -->
			<div class="cgt-sondages-matrix-wrap">
				<table class="cgt-sondages-matrix">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Participant', 'cgt-wp-sondages' ); ?></th>
							<?php foreach ( $slots_summary as $ss ) : ?>
								<?php $is_best = in_array( (string) $ss['id'], $best_ids, true ); ?>
								<th class="<?php echo $is_best ? 'is-best-slot' : ''; ?>">
									<?php echo esc_html( (string) $ss['label'] ); ?>
									<?php if ( $is_best ) : ?><span class="cgt-sondages-best-tag">★ Top</span><?php endif; ?>
								</th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $matrix ) ) : ?>
							<tr>
								<td colspan="<?php echo count( $slots_summary ) + 1; ?>" class="cgt-sondages-matrix-empty">
									<?php esc_html_e( 'Aucune réponse enregistrée pour le moment.', 'cgt-wp-sondages' ); ?>
								</td>
							</tr>
						<?php else : ?>
							<?php foreach ( $matrix as $row ) : ?>
								<tr>
									<th scope="row">
										<?php echo esc_html( (string) $row['name'] ); ?>
										<?php if ( '' !== (string) $row['syndicat'] ) : ?>
											<span class="cgt-sondages-matrix-sub"><?php echo esc_html( (string) $row['syndicat'] ); ?></span>
										<?php endif; ?>
									</th>
									<?php foreach ( $slots_summary as $ss ) : ?>
										<?php
										$sid     = (string) $ss['id'];
										$is_best = in_array( $sid, $best_ids, true );
										$val     = (string) ( $row['slots'][ $sid ] ?? 'no' );
										$sym     = 'yes' === $val ? '✓' : ( 'maybe' === $val ? '~' : '✕' );
										?>
										<td class="cell-<?php echo esc_attr( $val ); ?> <?php echo $is_best ? 'is-best-slot' : ''; ?>">
											<span aria-label="<?php echo esc_attr( $val ); ?>"><?php echo esc_html( $sym ); ?></span>
										</td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
					<tfoot>
						<tr>
							<th><?php esc_html_e( 'Total Oui / Si besoin', 'cgt-wp-sondages' ); ?></th>
							<?php foreach ( $slots_summary as $ss ) : ?>
								<?php $is_best = in_array( (string) $ss['id'], $best_ids, true ); ?>
								<td class="<?php echo $is_best ? 'is-best-slot' : ''; ?>">
									<strong><?php echo (int) $ss['yes']; ?></strong>
									<?php if ( (int) $ss['maybe'] > 0 ) : ?>
										<small>(+<?php echo (int) $ss['maybe']; ?>)</small>
									<?php endif; ?>
								</td>
							<?php endforeach; ?>
						</tr>
					</tfoot>
				</table>
			</div>

			<!-- Vue cartes dépliables Mobile -->
			<div class="cgt-sondages-mobile-slots">
				<?php foreach ( $slots_summary as $ss ) : ?>
					<?php
					$sid     = (string) $ss['id'];
					$is_best = in_array( $sid, $best_ids, true );
					?>
					<details class="cgt-sondages-mobile-slot <?php echo $is_best ? 'is-best-slot' : ''; ?>" <?php echo $is_best ? 'open' : ''; ?>>
						<summary>
							<span>
								<?php if ( $is_best ) : ?>🏆 <?php endif; ?>
								<strong><?php echo esc_html( (string) $ss['label'] ); ?></strong>
							</span>
							<span class="cgt-sondages-mobile-slot__counts">
								<span class="badge-yes">✓ <?php echo (int) $ss['yes']; ?></span>
								<span class="badge-maybe">~ <?php echo (int) $ss['maybe']; ?></span>
							</span>
						</summary>
						<div class="cgt-sondages-mobile-slot__body">
							<?php if ( empty( $matrix ) ) : ?>
								<p><?php esc_html_e( 'Aucune réponse.', 'cgt-wp-sondages' ); ?></p>
							<?php else : ?>
								<ul>
									<?php foreach ( $matrix as $row ) : ?>
										<?php $val = (string) ( $row['slots'][ $sid ] ?? 'no' ); ?>
										<li class="is-<?php echo esc_attr( $val ); ?>">
											<span><?php echo esc_html( (string) $row['name'] ); ?></span>
											<strong><?php echo 'yes' === $val ? '✓ Oui' : ( 'maybe' === $val ? '~ Si besoin' : '✕ Non' ); ?></strong>
										</li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</div>
					</details>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>
</div>
