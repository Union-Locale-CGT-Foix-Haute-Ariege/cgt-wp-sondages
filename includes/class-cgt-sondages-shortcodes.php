<?php
/**
 * Shortcodes front-office : `[cgt_sondage slug="..."]` et `[cgt_sondages_liste]`.
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CGT_Sondages_Shortcodes {

	/**
	 * Enregistre les shortcodes.
	 */
	public static function init(): void {
		add_shortcode( 'cgt_sondage', array( __CLASS__, 'render_campaign_shortcode' ) );
		add_shortcode( 'cgt_sondages_liste', array( __CLASS__, 'render_list_shortcode' ) );
	}

	/**
	 * Rendu du shortcode `[cgt_sondage slug="..."]`.
	 *
	 * @param array<string, mixed>|string $atts Attributs du shortcode.
	 */
	public static function render_campaign_shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'slug'       => '',
				'show_title' => '1',
			),
			is_array( $atts ) ? $atts : array(),
			'cgt_sondage'
		);

		$slug = sanitize_title( (string) $atts['slug'] );
		if ( '' === $slug ) {
			return '';
		}

		$campaign = CGT_Sondages_DB::get_campaign_by_slug( $slug );
		if ( null === $campaign || ( 'brouillon' === $campaign['status'] && ! current_user_can( 'edit_posts' ) ) ) {
			return '<div class="cgt-sondages-alert cgt-sondages-alert--warning">' . esc_html__( 'Cette consultation n\'est pas disponible.', 'cgt-wp-sondages' ) . '</div>';
		}

		CGT_Sondages_Plugin::instance()->enqueue_front_assets();

		return self::render_campaign_html(
			$campaign,
			array(
				'show_title' => '1' === (string) $atts['show_title'],
				'in_wrapper' => false,
			)
		);
	}

	/**
	 * Génère le HTML complet d'une campagne selon son mode métier.
	 *
	 * @param array<string, mixed> $campaign Campagne hydratée.
	 * @param array<string, mixed> $options  Options d'affichage.
	 */
	public static function render_campaign_html( array $campaign, array $options = array() ): string {
		$options = wp_parse_args(
			$options,
			array(
				'show_title' => true,
				'in_wrapper' => false,
			)
		);

		$counts       = CGT_Sondages_DB::get_campaign_counts( $campaign );
		$edit_context = CGT_Sondages_Router::get_current_edit_context();
		$edit_invalid = false;

		if ( null === $edit_context ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['modifier'] ) && is_string( $_GET['modifier'] ) && '' !== trim( (string) $_GET['modifier'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$raw_token = sanitize_text_field( wp_unslash( $_GET['modifier'] ) );
				$sub       = CGT_Sondages_DB::get_submission_by_token( (int) $campaign['id'], $raw_token );
				if ( null !== $sub ) {
					$edit_context = array(
						'token'        => $raw_token,
						'submission'   => $sub,
						'participants' => CGT_Sondages_DB::get_participants_by_submission( (int) $sub['id'] ),
					);
				} else {
					$edit_invalid = true;
				}
			}
		} elseif ( (int) $edit_context['submission']['campaign_id'] !== (int) $campaign['id'] ) {
			$edit_context = null;
		}

		// Support ?preselect={index} ou ?q0={val} pour sondages 1-clic depuis Roundcube.
		$preselect = null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['preselect'] ) && is_numeric( $_GET['preselect'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$preselect = max( 0, (int) $_GET['preselect'] );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( isset( $_GET['q0'] ) && is_string( $_GET['q0'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$preselect = sanitize_text_field( wp_unslash( $_GET['q0'] ) );
		}

		$form_ts  = time();
		$form_sig = CGT_Sondages_Plugin::sign_form_timestamp( (string) $campaign['slug'], $form_ts );

		// Variables exposées aux templates.
		$cgt_sondage_campaign     = $campaign;
		$cgt_sondage_counts       = $counts;
		$cgt_sondage_edit         = $edit_context;
		$cgt_sondage_edit_invalid = $edit_invalid;
		$cgt_sondage_preselect    = $preselect;
		$cgt_sondage_form_ts      = $form_ts;
		$cgt_sondage_form_sig     = $form_sig;
		$cgt_sondage_show_title   = ! empty( $options['show_title'] );

		$template_file = match ( $campaign['mode'] ) {
			'sondage' => CGT_SONDAGES_PATH . 'templates/form-sondage.php',
			'dates'   => CGT_SONDAGES_PATH . 'templates/form-dates.php',
			default   => CGT_SONDAGES_PATH . 'templates/form-inscription.php',
		};

		ob_start();
		if ( file_exists( $template_file ) ) {
			include $template_file;
		}
		return (string) ob_get_clean();
	}

	/**
	 * Rendu du shortcode `[cgt_sondages_liste]` (campagnes ouvertes et publiques).
	 *
	 * @param array<string, mixed>|string $atts Attributs.
	 */
	public static function render_list_shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'mode'  => '',
				'limit' => '20',
			),
			is_array( $atts ) ? $atts : array(),
			'cgt_sondages_liste'
		);

		CGT_Sondages_Plugin::instance()->enqueue_front_assets();

		$campaigns = CGT_Sondages_DB::get_campaigns(
			array(
				'status'     => 'ouvert',
				'visibility' => 'public',
				'mode'       => sanitize_key( (string) $atts['mode'] ),
				'limit'      => max( 1, min( 50, absint( $atts['limit'] ) ) ),
				'orderby'    => 'created_at',
				'order'      => 'DESC',
			)
		);

		$ids        = array_map( static fn( array $c ): int => (int) $c['id'], $campaigns );
		$counts_map = CGT_Sondages_DB::get_counts_for_campaigns( $ids );
		$now        = current_time( 'mysql' );

		$open_items = array();
		foreach ( $campaigns as $camp ) {
			if ( ! empty( $camp['opens_at'] ) && $now < (string) $camp['opens_at'] ) {
				continue;
			}
			if ( ! empty( $camp['closes_at'] ) && $now > (string) $camp['closes_at'] ) {
				continue;
			}
			$open_items[] = $camp;
		}

		ob_start();
		if ( empty( $open_items ) ) {
			echo '<div class="cgt-sondages-empty">' . esc_html__( 'Aucune inscription ou consultation publique ouverte pour le moment.', 'cgt-wp-sondages' ) . '</div>';
			return (string) ob_get_clean();
		}
		?>
		<div class="cgt-tools-grid cgt-sondages-list-grid">
			<?php foreach ( $open_items as $camp ) : ?>
				<?php
				$cid        = (int) $camp['id'];
				$raw_counts = $counts_map[ $cid ] ?? array( 'confirmed_participants' => 0, 'confirmed_submissions' => 0 );
				$taken      = (int) $raw_counts['confirmed_participants'];
				$max_cap    = $camp['max_capacity'];
				$rem        = null !== $max_cap ? max( 0, (int) $max_cap - $taken ) : null;
				$url        = CGT_Sondages_Router::get_campaign_url( (string) $camp['slug'] );
				$mode_label = match ( $camp['mode'] ) {
					'sondage' => __( 'Sondage', 'cgt-wp-sondages' ),
					'dates'   => __( 'Sondage de dates', 'cgt-wp-sondages' ),
					default   => __( 'Inscription', 'cgt-wp-sondages' ),
				};
				$cta_label = match ( $camp['mode'] ) {
					'sondage' => __( 'Répondre au sondage →', 'cgt-wp-sondages' ),
					'dates'   => __( 'Indiquer mes disponibilités →', 'cgt-wp-sondages' ),
					default   => __( 'S\'inscrire →', 'cgt-wp-sondages' ),
				};
				?>
				<article class="cgt-tool-card cgt-sondages-list-card">
					<div class="cgt-sondages-list-card__badges">
						<span class="cgt-badge cgt-badge--red"><?php echo esc_html( $mode_label ); ?></span>
						<?php if ( null !== $rem ) : ?>
							<span class="cgt-badge cgt-badge--soft">
								<?php
								if ( $rem > 0 ) {
									printf( esc_html__( '%d place(s) restante(s)', 'cgt-wp-sondages' ), $rem );
								} elseif ( ! empty( $camp['allow_waitlist'] ) ) {
									esc_html_e( 'Liste d\'attente', 'cgt-wp-sondages' );
								} else {
									esc_html_e( 'Complet', 'cgt-wp-sondages' );
								}
								?>
							</span>
						<?php endif; ?>
					</div>

					<h2 class="cgt-tool-card__title">
						<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( (string) $camp['title'] ); ?></a>
					</h2>

					<?php if ( '' !== $camp['event_date_label'] || '' !== $camp['location'] ) : ?>
						<p class="cgt-sondages-list-card__meta">
							<?php if ( '' !== $camp['event_date_label'] ) : ?>
								<span>📅 <?php echo esc_html( (string) $camp['event_date_label'] ); ?></span>
							<?php endif; ?>
							<?php if ( '' !== $camp['location'] ) : ?>
								<span>📍 <?php echo esc_html( (string) $camp['location'] ); ?></span>
							<?php endif; ?>
						</p>
					<?php endif; ?>

					<?php
					$excerpt = wp_html_excerpt( wp_strip_all_tags( (string) $camp['description'] ), 140, '…' );
					if ( '' !== $excerpt ) :
						?>
						<p class="cgt-tool-card__desc"><?php echo esc_html( $excerpt ); ?></p>
					<?php endif; ?>

					<div class="cgt-tool-card__footer">
						<a href="<?php echo esc_url( $url ); ?>" class="cgt-btn cgt-btn--primary">
							<?php echo esc_html( $cta_label ); ?>
						</a>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
