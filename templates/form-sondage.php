<?php
/**
 * Formulaire Mode 2 : Sondage / Consultation syndicale
 * (anonyme ou identifié, support 1-clic ?preselect= et résultats publics optionnels).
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
$preselect    = $cgt_sondage_preselect;
$config       = $campaign['config'];
$show_title   = ! empty( $cgt_sondage_show_title );

$is_edit_mode = is_array( $edit_ctx );
$edit_token   = $is_edit_mode ? (string) $edit_ctx['token'] : '';
$edit_sub     = $is_edit_mode ? $edit_ctx['submission'] : null;
$saved_ans    = ( $is_edit_mode && ! empty( $edit_ctx['participants'][0]['answers'] ) ) ? $edit_ctx['participants'][0]['answers'] : array();
$is_anon      = ( 'anonymous' === (string) ( $config['identity_mode'] ?? 'anonymous' ) );
$ref_fields   = $config['referent_fields'];
$questions    = $config['questions'];

// Pré-sélection 1-clic sur la première question depuis un e-mail Roundcube (?preselect=0 ou ?q0=...).
$preselect_first_val = null;
if ( ! $is_edit_mode && null !== $preselect && ! empty( $questions[0] ) ) {
	$q0_opts = $questions[0]['options'] ?? array();
	if ( is_int( $preselect ) && isset( $q0_opts[ $preselect ] ) ) {
		$preselect_first_val = (string) $q0_opts[ $preselect ];
	} elseif ( is_string( $preselect ) && in_array( $preselect, $q0_opts, true ) ) {
		$preselect_first_val = $preselect;
	}
}
?>
<div
	class="cgt-sondages-app"
	data-cgt-sondages-form="sondage"
	data-slug="<?php echo esc_attr( (string) $campaign['slug'] ); ?>"
	data-mode="sondage"
	data-edit-mode="<?php echo $is_edit_mode ? '1' : '0'; ?>"
	data-edit-token="<?php echo esc_attr( $edit_token ); ?>"
	data-preselected="<?php echo null !== $preselect_first_val ? '1' : '0'; ?>"
>
	<header class="cgt-sondages-card cgt-sondages-head">
		<?php if ( $show_title ) : ?>
			<h2 class="cgt-sondages-head__title"><?php echo esc_html( (string) $campaign['title'] ); ?></h2>
		<?php endif; ?>

		<div class="cgt-sondages-meta-row">
			<span class="cgt-sondages-meta-pill">
				<?php echo $is_anon ? '🔒 ' . esc_html__( 'Consultation anonyme', 'cgt-wp-sondages' ) : '🪪 ' . esc_html__( 'Consultation identifiée', 'cgt-wp-sondages' ); ?>
			</span>
			<?php if ( '' !== $campaign['event_date_label'] ) : ?>
				<span class="cgt-sondages-meta-pill">📅 <?php echo esc_html( (string) $campaign['event_date_label'] ); ?></span>
			<?php endif; ?>
			<span class="cgt-sondages-meta-pill">
				📊 <?php printf( esc_html__( '%d participation(s)', 'cgt-wp-sondages' ), (int) $counts['confirmed_submissions'] ); ?>
			</span>
		</div>

		<?php if ( '' !== trim( (string) $campaign['description'] ) ) : ?>
			<div class="cgt-sondages-head__desc entry-content">
				<?php echo wp_kses_post( (string) $campaign['description'] ); ?>
			</div>
		<?php endif; ?>

		<?php if ( null !== $preselect_first_val ) : ?>
			<div class="cgt-callout cgt-callout--info" role="status">
				<?php
				printf(
					/* translators: %s: preselected option */
					esc_html__( 'Votre choix « %s » depuis l\'e-mail est pré-sélectionné ci-dessous. Vérifiez ou complétez puis validez.', 'cgt-wp-sondages' ),
					esc_html( $preselect_first_val )
				);
				?>
			</div>
		<?php endif; ?>
	</header>

	<?php if ( $edit_invalid ) : ?>
		<div class="cgt-callout cgt-callout--warning" role="alert">
			<p><?php esc_html_e( 'Ce lien de modification est invalide ou a expiré.', 'cgt-wp-sondages' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( ! $is_edit_mode && ! $counts['is_open'] ) : ?>
		<div class="cgt-callout cgt-callout--warning" role="status">
			<p><?php esc_html_e( 'Cette consultation est clôturée.', 'cgt-wp-sondages' ); ?></p>
		</div>
	<?php else : ?>
		<form class="cgt-sondages-form" data-cgt-form novalidate>
			<div class="cgt-sondages-hp" aria-hidden="true">
				<label>Site web <input type="text" name="cgt_hp_website" tabindex="-1" autocomplete="off" /></label>
			</div>
			<input type="hidden" name="form_ts" value="<?php echo (int) $cgt_sondage_form_ts; ?>" />
			<input type="hidden" name="form_sig" value="<?php echo esc_attr( (string) $cgt_sondage_form_sig ); ?>" />

			<?php if ( ! $is_anon ) : ?>
				<section class="cgt-sondages-card cgt-sondages-stage">
					<h3 class="cgt-sondages-stage__title"><?php esc_html_e( 'Votre identification', 'cgt-wp-sondages' ); ?></h3>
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
								<label class="cgt-label"><?php echo esc_html( (string) $ref_fields['syndicat']['label'] ); ?><?php echo ! empty( $ref_fields['syndicat']['required'] ) ? '<span class="cgt-sondages-req">*</span>' : ''; ?></label>
								<input type="text" name="referent[syndicat]" class="cgt-input" value="<?php echo esc_attr( $is_edit_mode ? (string) $edit_sub['referent_syndicat'] : '' ); ?>" <?php echo ! empty( $ref_fields['syndicat']['required'] ) ? 'required' : ''; ?> />
							</p>
						<?php endif; ?>
						<?php if ( ! empty( $ref_fields['email']['enabled'] ) ) : ?>
							<p class="cgt-field">
								<label class="cgt-label"><?php echo esc_html( (string) $ref_fields['email']['label'] ); ?><?php echo ! empty( $ref_fields['email']['required'] ) ? '<span class="cgt-sondages-req">*</span>' : ''; ?></label>
								<input type="email" name="referent[email]" class="cgt-input" value="<?php echo esc_attr( $is_edit_mode ? (string) $edit_sub['referent_email'] : '' ); ?>" <?php echo ! empty( $ref_fields['email']['required'] ) ? 'required' : ''; ?> />
							</p>
						<?php endif; ?>
					</div>
				</section>
			<?php endif; ?>

			<div class="cgt-sondages-questions">
				<?php foreach ( $questions as $q_idx => $q ) : ?>
					<?php
					$qid      = (string) $q['id'];
					$qtype    = (string) $q['type'];
					$required = ! empty( $q['required'] );
					$opts     = is_array( $q['options'] ) ? $q['options'] : array();
					$val      = $saved_ans[ $qid ] ?? ( 'checkbox' === $qtype ? array() : '' );
					if ( 0 === $q_idx && null !== $preselect_first_val ) {
						$val = $preselect_first_val;
					}
					?>
					<section class="cgt-sondages-card cgt-sondages-question <?php echo ( 0 === $q_idx && null !== $preselect_first_val ) ? 'is-preselected' : ''; ?>">
						<h3 class="cgt-sondages-question__title">
							<span class="cgt-sondages-question__num"><?php echo (int) ( $q_idx + 1 ); ?>.</span>
							<?php echo esc_html( (string) $q['label'] ); ?>
							<?php if ( $required ) : ?><span class="cgt-sondages-req">*</span><?php endif; ?>
						</h3>

						<?php if ( in_array( $qtype, array( 'radio', 'scale_yesno', 'scale_1_5' ), true ) ) : ?>
							<div class="cgt-sondages-pills <?php echo 'scale_1_5' === $qtype ? 'cgt-sondages-pills--scale' : ''; ?>" role="radiogroup">
								<?php foreach ( $opts as $opt ) : ?>
									<label class="cgt-sondages-pill">
										<input type="radio" name="answers[<?php echo esc_attr( $qid ); ?>]" value="<?php echo esc_attr( (string) $opt ); ?>" <?php checked( (string) $val, (string) $opt ); ?> <?php echo $required ? 'required' : ''; ?> />
										<span class="cgt-sondages-pill__ui">
											<span class="cgt-sondages-pill__check" aria-hidden="true">✓</span>
											<span><?php echo esc_html( (string) $opt ); ?></span>
										</span>
									</label>
								<?php endforeach; ?>
							</div>
						<?php elseif ( 'checkbox' === $qtype ) : ?>
							<?php $val_arr = is_array( $val ) ? $val : array(); ?>
							<div class="cgt-sondages-pills" role="group">
								<?php foreach ( $opts as $opt ) : ?>
									<label class="cgt-sondages-pill">
										<input type="checkbox" name="answers[<?php echo esc_attr( $qid ); ?>][]" value="<?php echo esc_attr( (string) $opt ); ?>" <?php checked( in_array( (string) $opt, $val_arr, true ) ); ?> />
										<span class="cgt-sondages-pill__ui">
											<span class="cgt-sondages-pill__check" aria-hidden="true">✓</span>
											<span><?php echo esc_html( (string) $opt ); ?></span>
										</span>
									</label>
								<?php endforeach; ?>
							</div>
						<?php elseif ( 'textarea' === $qtype ) : ?>
							<textarea class="cgt-textarea" name="answers[<?php echo esc_attr( $qid ); ?>]" rows="3" <?php echo $required ? 'required' : ''; ?>><?php echo esc_textarea( is_string( $val ) ? $val : '' ); ?></textarea>
						<?php else : ?>
							<input type="text" class="cgt-input" name="answers[<?php echo esc_attr( $qid ); ?>]" value="<?php echo esc_attr( is_string( $val ) ? $val : '' ); ?>" <?php echo $required ? 'required' : ''; ?> />
						<?php endif; ?>
					</section>
				<?php endforeach; ?>
			</div>

			<section class="cgt-sondages-card cgt-sondages-footer-card">
				<div class="cgt-sondages-feedback" data-cgt-feedback role="alert" aria-live="polite" hidden></div>
				<div class="cgt-sondages-submit-row">
					<button type="submit" class="cgt-btn cgt-btn--primary cgt-sondages-submit-btn" data-cgt-submit-btn>
						<?php echo esc_html( (string) ( $config['submit_label'] ?: __( 'Envoyer ma réponse', 'cgt-wp-sondages' ) ) ); ?>
					</button>
				</div>
			</section>
		</form>

		<div class="cgt-sondages-card cgt-sondages-success" data-cgt-success aria-live="polite" hidden></div>
	<?php endif; ?>
</div>
