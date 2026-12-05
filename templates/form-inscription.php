<?php
/**
 * Formulaire Mode 1 : Inscription rapide « 1 Référent + N Proches » avec boutons-pilules tactiles (44px),
 * bouton « Copier mes choix » et lien autonome SHA-256 de modification/annulation.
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

$is_edit_mode    = is_array( $edit_ctx );
$edit_token      = $is_edit_mode ? (string) $edit_ctx['token'] : '';
$edit_sub        = $is_edit_mode ? $edit_ctx['submission'] : null;
$edit_parts      = $is_edit_mode && ! empty( $edit_ctx['participants'] ) ? $edit_ctx['participants'] : array( array( 'participant_index' => 1, 'participant_label' => '', 'answers' => array() ) );
$edit_deadline   = ! empty( $campaign['edit_deadline_at'] ) ? (string) $campaign['edit_deadline_at'] : (string) ( $campaign['closes_at'] ?? '' );
$edit_expired    = $is_edit_mode && ( 'ouvert' !== $campaign['status'] || ( '' !== $edit_deadline && current_time( 'mysql' ) > $edit_deadline ) );
$is_cancelled    = $is_edit_mode && 'annule' === (string) $edit_sub['status'];

$max_cap       = $campaign['max_capacity'];
$remaining     = $counts['remaining_seats'];
$allow_guests  = ! empty( $campaign['allow_guests'] );
$max_per_entry = $allow_guests ? max( 1, (int) $campaign['max_guests_per_entry'] ) : 1;

// Calcul du plafond dynamique du stepper [ - ] N [ + ].
$max_selectable = $max_per_entry;
if ( ! $is_edit_mode && null !== $remaining && empty( $campaign['allow_waitlist'] ) ) {
	$max_selectable = max( 1, min( $max_per_entry, (int) $remaining ) );
} elseif ( $is_edit_mode && null !== $remaining && 'confirme' === (string) $edit_sub['status'] ) {
	$max_selectable = max( (int) $edit_sub['participant_count'], min( $max_per_entry, (int) $edit_sub['participant_count'] + (int) $remaining ) );
}

$initial_count = $is_edit_mode ? max( 1, count( $edit_parts ) ) : 1;
$ref_fields    = $config['referent_fields'];
$part_fields   = $config['participant_fields'];

/**
 * Helper interne de rendu des champs par participant (réutilisé pour #1, #2..N et <template>).
 */
$render_participant_fields = static function ( string $index_token, array $saved_answers = array() ) use ( $part_fields ): void {
	foreach ( $part_fields as $field ) :
		$fid      = (string) $field['id'];
		$ftype    = (string) $field['type'];
		$required = ! empty( $field['required'] );
		$options  = is_array( $field['options'] ) ? $field['options'] : array();
		$saved    = $saved_answers[ $fid ] ?? ( 'checkbox' === $ftype ? array() : '' );
		?>
		<div class="cgt-sondages-pfield" data-field-id="<?php echo esc_attr( $fid ); ?>" data-field-type="<?php echo esc_attr( $ftype ); ?>">
			<div class="cgt-sondages-pfield__label">
				<?php echo esc_html( (string) $field['label'] ); ?>
				<?php if ( $required ) : ?>
					<span class="cgt-sondages-req" aria-hidden="true">*</span>
				<?php endif; ?>
			</div>

			<?php if ( 'radio' === $ftype && ! empty( $options ) ) : ?>
				<div class="cgt-sondages-pills" role="radiogroup" aria-label="<?php echo esc_attr( (string) $field['label'] ); ?>">
					<?php foreach ( $options as $opt ) : ?>
						<?php $checked = ( (string) $saved === (string) $opt ); ?>
						<label class="cgt-sondages-pill">
							<input
								type="radio"
								name="p[<?php echo esc_attr( $index_token ); ?>][<?php echo esc_attr( $fid ); ?>]"
								value="<?php echo esc_attr( (string) $opt ); ?>"
								<?php checked( $checked ); ?>
								<?php echo $required ? 'required' : ''; ?>
							/>
							<span class="cgt-sondages-pill__ui">
								<span class="cgt-sondages-pill__check" aria-hidden="true">✓</span>
								<span><?php echo esc_html( (string) $opt ); ?></span>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
			<?php elseif ( 'checkbox' === $ftype && ! empty( $options ) ) : ?>
				<?php $saved_arr = is_array( $saved ) ? $saved : array(); ?>
				<div class="cgt-sondages-pills" role="group" aria-label="<?php echo esc_attr( (string) $field['label'] ); ?>">
					<?php foreach ( $options as $opt ) : ?>
						<?php $checked = in_array( (string) $opt, $saved_arr, true ); ?>
						<label class="cgt-sondages-pill">
							<input
								type="checkbox"
								name="p[<?php echo esc_attr( $index_token ); ?>][<?php echo esc_attr( $fid ); ?>][]"
								value="<?php echo esc_attr( (string) $opt ); ?>"
								<?php checked( $checked ); ?>
							/>
							<span class="cgt-sondages-pill__ui">
								<span class="cgt-sondages-pill__check" aria-hidden="true">✓</span>
								<span><?php echo esc_html( (string) $opt ); ?></span>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
			<?php elseif ( 'select' === $ftype && ! empty( $options ) ) : ?>
				<select
					class="cgt-select cgt-sondages-input"
					name="p[<?php echo esc_attr( $index_token ); ?>][<?php echo esc_attr( $fid ); ?>]"
					<?php echo $required ? 'required' : ''; ?>
				>
					<option value=""><?php esc_html_e( '— Choisir —', 'cgt-wp-sondages' ); ?></option>
					<?php foreach ( $options as $opt ) : ?>
						<option value="<?php echo esc_attr( (string) $opt ); ?>" <?php selected( (string) $saved, (string) $opt ); ?>>
							<?php echo esc_html( (string) $opt ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			<?php else : ?>
				<input
					type="text"
					class="cgt-input cgt-sondages-input"
					name="p[<?php echo esc_attr( $index_token ); ?>][<?php echo esc_attr( $fid ); ?>]"
					value="<?php echo esc_attr( is_string( $saved ) ? $saved : '' ); ?>"
					placeholder="<?php echo esc_attr( (string) ( $field['placeholder'] ?? '' ) ); ?>"
					<?php echo $required ? 'required' : ''; ?>
				/>
			<?php endif; ?>
		</div>
		<?php
	endforeach;
};
?>
<div
	class="cgt-sondages-app"
	data-cgt-sondages-form="inscription"
	data-slug="<?php echo esc_attr( (string) $campaign['slug'] ); ?>"
	data-mode="inscription"
	data-edit-mode="<?php echo $is_edit_mode ? '1' : '0'; ?>"
	data-edit-token="<?php echo esc_attr( $edit_token ); ?>"
	data-allow-guests="<?php echo $allow_guests ? '1' : '0'; ?>"
	data-max-guests="<?php echo (int) $max_selectable; ?>"
	data-guest-name-required="<?php echo ! empty( $campaign['guest_name_required'] ) ? '1' : '0'; ?>"
>
	<header class="cgt-sondages-card cgt-sondages-head">
		<?php if ( $show_title ) : ?>
			<h2 class="cgt-sondages-head__title"><?php echo esc_html( (string) $campaign['title'] ); ?></h2>
		<?php endif; ?>

		<?php if ( '' !== $campaign['event_date_label'] || '' !== $campaign['location'] || ( null !== $max_cap && ! empty( $config['show_remaining_seats'] ) ) ) : ?>
			<div class="cgt-sondages-meta-row">
				<?php if ( '' !== $campaign['event_date_label'] ) : ?>
					<span class="cgt-sondages-meta-pill">📅 <?php echo esc_html( (string) $campaign['event_date_label'] ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $campaign['location'] ) : ?>
					<span class="cgt-sondages-meta-pill">📍 <?php echo esc_html( (string) $campaign['location'] ); ?></span>
				<?php endif; ?>
				<?php if ( null !== $max_cap && ! empty( $config['show_remaining_seats'] ) ) : ?>
					<?php
					$rem_int   = (int) $remaining;
					$gauge_cls = $rem_int > 0 ? 'is-open' : ( ! empty( $campaign['allow_waitlist'] ) ? 'is-waitlist' : 'is-full' );
					?>
					<span class="cgt-sondages-gauge <?php echo esc_attr( $gauge_cls ); ?>" data-cgt-gauge>
						<?php
						if ( $rem_int > 0 ) {
							printf( esc_html__( '%1$d place(s) restante(s) sur %2$d', 'cgt-wp-sondages' ), $rem_int, (int) $max_cap );
						} elseif ( ! empty( $campaign['allow_waitlist'] ) ) {
							esc_html_e( 'Complet — Liste d\'attente ouverte', 'cgt-wp-sondages' );
						} else {
							esc_html_e( 'Complet', 'cgt-wp-sondages' );
						}
						?>
					</span>
				<?php endif; ?>
			</div>
		<?php endif; ?>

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

	<?php if ( $is_edit_mode && $is_cancelled ) : ?>
		<div class="cgt-callout cgt-callout--warning" role="status">
			<p><?php esc_html_e( 'Cette inscription a été annulée. Vous pouvez effectuer une nouvelle inscription si des places sont disponibles.', 'cgt-wp-sondages' ); ?></p>
		</div>
	<?php elseif ( $is_edit_mode && $edit_expired ) : ?>
		<div class="cgt-callout cgt-callout--warning" role="status">
			<p><?php esc_html_e( 'La date limite de modification est dépassée pour cette inscription. Contactez l\'Union Locale en cas de changement urgent.', 'cgt-wp-sondages' ); ?></p>
		</div>
	<?php elseif ( ! $is_edit_mode && ! $counts['is_open'] ) : ?>
		<div class="cgt-callout cgt-callout--warning" role="status">
			<p>
				<?php
				echo match ( $counts['close_reason'] ) {
					'not_started' => esc_html__( 'Les inscriptions ne sont pas encore ouvertes.', 'cgt-wp-sondages' ),
					'full'        => esc_html__( 'Cette activité est complète, les inscriptions sont closes.', 'cgt-wp-sondages' ),
					default       => esc_html__( 'Les inscriptions pour cette campagne sont clôturées.', 'cgt-wp-sondages' ),
				};
				?>
			</p>
		</div>
	<?php else : ?>
		<?php if ( $is_edit_mode ) : ?>
			<div class="cgt-callout cgt-callout--info" role="status">
				<strong><?php esc_html_e( 'Mode modification :', 'cgt-wp-sondages' ); ?></strong>
				<?php esc_html_e( 'Vous modifiez votre inscription existante. Vous pouvez ajuster vos choix, ajouter ou retirer un proche, ou annuler votre venue.', 'cgt-wp-sondages' ); ?>
			</div>
		<?php endif; ?>

		<form class="cgt-sondages-form" data-cgt-form novalidate>
			<div class="cgt-sondages-hp" aria-hidden="true">
				<label>Site web <input type="text" name="cgt_hp_website" tabindex="-1" autocomplete="off" /></label>
			</div>
			<input type="hidden" name="form_ts" value="<?php echo (int) $cgt_sondage_form_ts; ?>" />
			<input type="hidden" name="form_sig" value="<?php echo esc_attr( (string) $cgt_sondage_form_sig ); ?>" />

			<!-- ÉTAGE 1 : Vos coordonnées (saisies UNE seule fois) -->
			<section class="cgt-sondages-card cgt-sondages-stage">
				<div class="cgt-sondages-stage__head">
					<span class="cgt-sondages-stage__num">1</span>
					<div>
						<h3 class="cgt-sondages-stage__title"><?php esc_html_e( 'Vos coordonnées (camarade référent·e)', 'cgt-wp-sondages' ); ?></h3>
						<p class="cgt-sondages-stage__hint"><?php esc_html_e( 'Saisies une seule fois, même si vous inscrivez plusieurs proches.', 'cgt-wp-sondages' ); ?></p>
					</div>
				</div>

				<div class="cgt-sondages-grid">
					<?php if ( ! empty( $ref_fields['first_name']['enabled'] ) ) : ?>
						<p class="cgt-field">
							<label class="cgt-label" for="cgt-ref-first-name">
								<?php echo esc_html( (string) $ref_fields['first_name']['label'] ); ?>
								<?php echo ! empty( $ref_fields['first_name']['required'] ) ? '<span class="cgt-sondages-req">*</span>' : ''; ?>
							</label>
							<input
								id="cgt-ref-first-name"
								type="text"
								name="referent[first_name]"
								class="cgt-input"
								autocomplete="given-name"
								value="<?php echo esc_attr( $is_edit_mode ? (string) $edit_sub['referent_first_name'] : '' ); ?>"
								<?php echo ! empty( $ref_fields['first_name']['required'] ) ? 'required' : ''; ?>
								data-cgt-ref-first
							/>
						</p>
					<?php endif; ?>

					<?php if ( ! empty( $ref_fields['last_name']['enabled'] ) ) : ?>
						<p class="cgt-field">
							<label class="cgt-label" for="cgt-ref-last-name">
								<?php echo esc_html( (string) $ref_fields['last_name']['label'] ); ?>
								<?php echo ! empty( $ref_fields['last_name']['required'] ) ? '<span class="cgt-sondages-req">*</span>' : ''; ?>
							</label>
							<input
								id="cgt-ref-last-name"
								type="text"
								name="referent[last_name]"
								class="cgt-input"
								autocomplete="family-name"
								value="<?php echo esc_attr( $is_edit_mode ? (string) $edit_sub['referent_last_name'] : '' ); ?>"
								<?php echo ! empty( $ref_fields['last_name']['required'] ) ? 'required' : ''; ?>
								data-cgt-ref-last
							/>
						</p>
					<?php endif; ?>

					<?php if ( ! empty( $ref_fields['email']['enabled'] ) ) : ?>
						<p class="cgt-field">
							<label class="cgt-label" for="cgt-ref-email">
								<?php echo esc_html( (string) $ref_fields['email']['label'] ); ?>
								<?php echo ! empty( $ref_fields['email']['required'] ) ? '<span class="cgt-sondages-req">*</span>' : ''; ?>
							</label>
							<input
								id="cgt-ref-email"
								type="email"
								name="referent[email]"
								class="cgt-input"
								autocomplete="email"
								value="<?php echo esc_attr( $is_edit_mode ? (string) $edit_sub['referent_email'] : '' ); ?>"
								<?php echo ! empty( $ref_fields['email']['required'] ) ? 'required' : ''; ?>
							/>
							<?php if ( ! empty( $campaign['allow_self_edit'] ) ) : ?>
								<span class="cgt-help"><?php esc_html_e( 'Sert à recevoir votre récapitulatif et le lien pour modifier/annuler.', 'cgt-wp-sondages' ); ?></span>
							<?php endif; ?>
						</p>
					<?php endif; ?>

					<?php if ( ! empty( $ref_fields['phone']['enabled'] ) ) : ?>
						<p class="cgt-field">
							<label class="cgt-label" for="cgt-ref-phone">
								<?php echo esc_html( (string) $ref_fields['phone']['label'] ); ?>
								<?php echo ! empty( $ref_fields['phone']['required'] ) ? '<span class="cgt-sondages-req">*</span>' : ''; ?>
							</label>
							<input
								id="cgt-ref-phone"
								type="tel"
								name="referent[phone]"
								class="cgt-input"
								autocomplete="tel"
								value="<?php echo esc_attr( $is_edit_mode ? (string) $edit_sub['referent_phone'] : '' ); ?>"
								<?php echo ! empty( $ref_fields['phone']['required'] ) ? 'required' : ''; ?>
							/>
						</p>
					<?php endif; ?>

					<?php if ( ! empty( $ref_fields['syndicat']['enabled'] ) ) : ?>
						<p class="cgt-field cgt-sondages-field--full">
							<label class="cgt-label" for="cgt-ref-syndicat">
								<?php echo esc_html( (string) $ref_fields['syndicat']['label'] ); ?>
								<?php echo ! empty( $ref_fields['syndicat']['required'] ) ? '<span class="cgt-sondages-req">*</span>' : ''; ?>
							</label>
							<input
								id="cgt-ref-syndicat"
								type="text"
								name="referent[syndicat]"
								class="cgt-input"
								value="<?php echo esc_attr( $is_edit_mode ? (string) $edit_sub['referent_syndicat'] : '' ); ?>"
								<?php echo ! empty( $ref_fields['syndicat']['required'] ) ? 'required' : ''; ?>
							/>
						</p>
					<?php endif; ?>

					<?php foreach ( $config['referent_extra_fields'] as $ef ) : ?>
						<?php
						$ef_id  = (string) $ef['id'];
						$ef_val = $is_edit_mode ? ( $edit_sub['referent_extra'][ $ef_id ] ?? '' ) : '';
						?>
						<div class="cgt-field cgt-sondages-field--full">
							<label class="cgt-label">
								<?php echo esc_html( (string) $ef['label'] ); ?>
								<?php echo ! empty( $ef['required'] ) ? '<span class="cgt-sondages-req">*</span>' : ''; ?>
							</label>
							<?php if ( 'textarea' === $ef['type'] ) : ?>
								<textarea class="cgt-textarea" name="referent[extra][<?php echo esc_attr( $ef_id ); ?>]" rows="2" <?php echo ! empty( $ef['required'] ) ? 'required' : ''; ?>><?php echo esc_textarea( is_string( $ef_val ) ? $ef_val : '' ); ?></textarea>
							<?php elseif ( 'select' === $ef['type'] ) : ?>
								<select class="cgt-select" name="referent[extra][<?php echo esc_attr( $ef_id ); ?>]" <?php echo ! empty( $ef['required'] ) ? 'required' : ''; ?>>
									<option value=""><?php esc_html_e( '— Choisir —', 'cgt-wp-sondages' ); ?></option>
									<?php foreach ( $ef['options'] as $opt ) : ?>
										<option value="<?php echo esc_attr( (string) $opt ); ?>" <?php selected( (string) $ef_val, (string) $opt ); ?>><?php echo esc_html( (string) $opt ); ?></option>
									<?php endforeach; ?>
								</select>
							<?php else : ?>
								<input type="text" class="cgt-input" name="referent[extra][<?php echo esc_attr( $ef_id ); ?>]" value="<?php echo esc_attr( is_string( $ef_val ) ? $ef_val : '' ); ?>" <?php echo ! empty( $ef['required'] ) ? 'required' : ''; ?> />
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>

				<?php if ( $allow_guests && $max_selectable > 1 ) : ?>
					<div class="cgt-sondages-stepper-box">
						<div class="cgt-sondages-stepper-box__label">
							<strong><?php esc_html_e( 'Combien de personnes inscrivez-vous ?', 'cgt-wp-sondages' ); ?></strong>
							<span><?php printf( esc_html__( 'Jusqu\'à %d personnes par inscription (vous inclus·e).', 'cgt-wp-sondages' ), (int) $max_selectable ); ?></span>
						</div>
						<div class="cgt-sondages-stepper-controls">
							<button type="button" class="cgt-sondages-step-btn" data-cgt-step="-1" aria-label="<?php esc_attr_e( 'Retirer une personne', 'cgt-wp-sondages' ); ?>">−</button>
							<span class="cgt-sondages-step-count" data-cgt-step-display aria-live="polite">
								<?php
								echo 1 === $initial_count
									? esc_html__( '1 personne (vous)', 'cgt-wp-sondages' )
									: sprintf( esc_html__( '%1$d personnes (vous + %2$d)', 'cgt-wp-sondages' ), $initial_count, $initial_count - 1 );
								?>
							</span>
							<button type="button" class="cgt-sondages-step-btn" data-cgt-step="1" aria-label="<?php esc_attr_e( 'Ajouter une personne', 'cgt-wp-sondages' ); ?>">+</button>
						</div>
					</div>
				<?php endif; ?>
			</section>

			<!-- ÉTAGE 2 : Les choix par personne -->
			<section class="cgt-sondages-stage-wrap">
				<div class="cgt-sondages-cards-list" data-cgt-participants-list>
					<?php foreach ( $edit_parts as $idx => $part ) : ?>
						<?php
						$p_num   = $idx + 1;
						$is_main = ( 1 === $p_num );
						$p_label = (string) ( $part['participant_label'] ?? '' );
						$p_ans   = isset( $part['answers'] ) && is_array( $part['answers'] ) ? $part['answers'] : array();
						?>
						<article class="cgt-sondages-card cgt-sondages-person" data-cgt-person-card data-person-index="<?php echo (int) $p_num; ?>">
							<header class="cgt-sondages-person__head">
								<div class="cgt-sondages-person__title">
									<span class="cgt-sondages-person__badge">#<?php echo (int) $p_num; ?></span>
									<?php if ( $is_main ) : ?>
										<strong data-cgt-person1-name>
											<?php echo '' !== $p_label ? esc_html( $p_label ) . ' — ' : ''; ?><?php esc_html_e( 'Vous', 'cgt-wp-sondages' ); ?>
										</strong>
									<?php else : ?>
										<strong><?php printf( esc_html__( 'Proche #%d', 'cgt-wp-sondages' ), $p_num ); ?></strong>
									<?php endif; ?>
								</div>

								<?php if ( ! $is_main ) : ?>
									<div class="cgt-sondages-person__actions">
										<?php if ( ! empty( $part_fields ) ) : ?>
											<button type="button" class="cgt-sondages-mini-btn" data-cgt-copy-choices>
												📋 <?php esc_html_e( 'Copier mes choix', 'cgt-wp-sondages' ); ?>
											</button>
										<?php endif; ?>
										<button type="button" class="cgt-sondages-mini-btn cgt-sondages-mini-btn--danger" data-cgt-remove-person aria-label="<?php esc_attr_e( 'Retirer ce proche', 'cgt-wp-sondages' ); ?>">
											× <?php esc_html_e( 'Retirer', 'cgt-wp-sondages' ); ?>
										</button>
									</div>
								<?php endif; ?>
							</header>

							<?php if ( ! $is_main ) : ?>
								<p class="cgt-field">
									<label class="cgt-label">
										<?php
										echo ! empty( $campaign['guest_name_required'] )
											? esc_html__( 'Prénom et Nom du proche *', 'cgt-wp-sondages' )
											: esc_html__( 'Prénom et Nom (facultatif)', 'cgt-wp-sondages' );
										?>
									</label>
									<input
										type="text"
										class="cgt-input"
										name="p[<?php echo (int) $p_num; ?>][_label]"
										value="<?php echo esc_attr( $p_label ); ?>"
										placeholder="<?php esc_attr_e( 'Laisser vide pour « Accompagnant »', 'cgt-wp-sondages' ); ?>"
										<?php echo ! empty( $campaign['guest_name_required'] ) ? 'required' : ''; ?>
									/>
								</p>
							<?php endif; ?>

							<?php if ( ! empty( $part_fields ) ) : ?>
								<div class="cgt-sondages-person__fields">
									<?php $render_participant_fields( (string) $p_num, $p_ans ); ?>
								</div>
							<?php endif; ?>
						</article>
					<?php endforeach; ?>
				</div>

				<?php if ( $allow_guests && $max_selectable > 1 ) : ?>
					<div class="cgt-sondages-add-guest-row">
						<button type="button" class="cgt-btn cgt-btn--subtle cgt-sondages-add-btn" data-cgt-add-person>
							+ <?php esc_html_e( 'Ajouter un proche', 'cgt-wp-sondages' ); ?>
						</button>
					</div>

					<template data-cgt-person-template>
						<article class="cgt-sondages-card cgt-sondages-person" data-cgt-person-card data-person-index="__INDEX__">
							<header class="cgt-sondages-person__head">
								<div class="cgt-sondages-person__title">
									<span class="cgt-sondages-person__badge">#__INDEX__</span>
									<strong><?php esc_html_e( 'Proche #__INDEX__', 'cgt-wp-sondages' ); ?></strong>
								</div>
								<div class="cgt-sondages-person__actions">
									<?php if ( ! empty( $part_fields ) ) : ?>
										<button type="button" class="cgt-sondages-mini-btn" data-cgt-copy-choices>
											📋 <?php esc_html_e( 'Copier mes choix', 'cgt-wp-sondages' ); ?>
										</button>
									<?php endif; ?>
									<button type="button" class="cgt-sondages-mini-btn cgt-sondages-mini-btn--danger" data-cgt-remove-person aria-label="<?php esc_attr_e( 'Retirer ce proche', 'cgt-wp-sondages' ); ?>">
										× <?php esc_html_e( 'Retirer', 'cgt-wp-sondages' ); ?>
									</button>
								</div>
							</header>
							<p class="cgt-field">
								<label class="cgt-label">
									<?php
									echo ! empty( $campaign['guest_name_required'] )
										? esc_html__( 'Prénom et Nom du proche *', 'cgt-wp-sondages' )
										: esc_html__( 'Prénom et Nom (facultatif)', 'cgt-wp-sondages' );
									?>
								</label>
								<input
									type="text"
									class="cgt-input"
									name="p[__INDEX__][_label]"
									placeholder="<?php esc_attr_e( 'Laisser vide pour « Accompagnant »', 'cgt-wp-sondages' ); ?>"
									<?php echo ! empty( $campaign['guest_name_required'] ) ? 'required' : ''; ?>
								/>
							</p>
							<?php if ( ! empty( $part_fields ) ) : ?>
								<div class="cgt-sondages-person__fields">
									<?php $render_participant_fields( '__INDEX__', array() ); ?>
								</div>
							<?php endif; ?>
						</article>
					</template>
				<?php endif; ?>
			</section>

			<!-- PIED DE FORMULAIRE -->
			<section class="cgt-sondages-card cgt-sondages-footer-card">
				<?php if ( ! empty( $config['collect_notes'] ) ) : ?>
					<p class="cgt-field">
						<label class="cgt-label" for="cgt-ref-notes"><?php echo esc_html( (string) ( $config['notes_label'] ?? 'Allergies / remarque pour le groupe' ) ); ?></label>
						<textarea id="cgt-ref-notes" name="notes" class="cgt-textarea" rows="2" maxlength="1000"><?php echo esc_textarea( $is_edit_mode ? (string) $edit_sub['referent_notes'] : '' ); ?></textarea>
					</p>
				<?php endif; ?>

				<div class="cgt-sondages-feedback" data-cgt-feedback role="alert" aria-live="polite" hidden></div>

				<div class="cgt-sondages-submit-row">
					<button type="submit" class="cgt-btn cgt-btn--primary cgt-sondages-submit-btn" data-cgt-submit-btn>
						<?php
						if ( $is_edit_mode ) {
							echo 1 === $initial_count
								? esc_html__( 'Enregistrer les modifications (1 personne)', 'cgt-wp-sondages' )
								: sprintf( esc_html__( 'Enregistrer les modifications (%d personnes)', 'cgt-wp-sondages' ), $initial_count );
						} else {
							echo 1 === $initial_count
								? esc_html__( 'Valider l\'inscription (1 personne)', 'cgt-wp-sondages' )
								: sprintf( esc_html__( 'Valider l\'inscription (%d personnes)', 'cgt-wp-sondages' ), $initial_count );
						}
						?>
					</button>

					<?php if ( $is_edit_mode ) : ?>
						<button type="button" class="cgt-btn cgt-btn--subtle cgt-sondages-cancel-btn" data-cgt-cancel-btn>
							<?php esc_html_e( 'Annuler mon inscription', 'cgt-wp-sondages' ); ?>
						</button>
					<?php endif; ?>
				</div>
			</section>
		</form>

		<div class="cgt-sondages-card cgt-sondages-success" data-cgt-success aria-live="polite" hidden></div>
	<?php endif; ?>
</div>
