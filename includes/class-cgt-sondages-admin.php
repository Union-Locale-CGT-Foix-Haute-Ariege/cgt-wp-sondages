<?php
/**
 * Back-Office complet WordPress :
 * - Liste des campagnes & 5 Modèles 1-clic (presets)
 * - Constructeur visuel de campagne (Paramètres, Champs/Questions/Créneaux SortableJS, E-mails)
 * - Onglet Participants (ajout manuel admin, promotion liste d'attente, annulation, renvoi lien SHA-256)
 * - Onglet Rapport & Exports (KPIs, filtres en direct, Chart.js local, A4 Synthèse/Complet, Émargement, CSV, Résumé Express)
 * - Onglet Partager & Diffuser (WhatsApp/SMS + HTML <table> Roundcube + Sondage 1-clic)
 * - Réglages globaux & Mises à jour GitHub (bouton vérification manuelle)
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CGT_Sondages_Admin {

	/**
	 * Enregistre les menus, scripts admin et actions admin-post.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		add_action( 'admin_post_cgt_sondages_create_preset', array( __CLASS__, 'handle_create_preset' ) );
		add_action( 'admin_post_cgt_sondages_save_campaign', array( __CLASS__, 'handle_save_campaign' ) );
		add_action( 'admin_post_cgt_sondages_duplicate_campaign', array( __CLASS__, 'handle_duplicate_campaign' ) );
		add_action( 'admin_post_cgt_sondages_delete_campaign', array( __CLASS__, 'handle_delete_campaign' ) );
		add_action( 'admin_post_cgt_sondages_manual_submission', array( __CLASS__, 'handle_manual_submission' ) );
		add_action( 'admin_post_cgt_sondages_submission_action', array( __CLASS__, 'handle_submission_action' ) );
		add_action( 'admin_post_cgt_sondages_export_csv', array( __CLASS__, 'handle_export_csv' ) );
		add_action( 'admin_post_cgt_sondages_print_report', array( __CLASS__, 'handle_print_report' ) );
		add_action( 'admin_post_cgt_sondages_print_emargement', array( __CLASS__, 'handle_print_emargement' ) );
		add_action( 'admin_post_cgt_sondages_save_settings', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_cgt_sondages_run_rgpd_now', array( __CLASS__, 'handle_run_rgpd_now' ) );
	}

	/**
	 * Ajoute le menu « Sondages & Inscriptions » dans l'admin WordPress.
	 */
	public static function register_menus(): void {
		add_menu_page(
			__( 'Sondages & Inscriptions', 'cgt-wp-sondages' ),
			__( 'Sondages & Inscriptions', 'cgt-wp-sondages' ),
			'edit_posts',
			'cgt-sondages',
			array( __CLASS__, 'render_main_page' ),
			'dashicons-forms',
			26
		);

		add_submenu_page(
			'cgt-sondages',
			__( 'Toutes les campagnes', 'cgt-wp-sondages' ),
			__( 'Toutes les campagnes', 'cgt-wp-sondages' ),
			'edit_posts',
			'cgt-sondages',
			array( __CLASS__, 'render_main_page' )
		);

		add_submenu_page(
			'cgt-sondages',
			__( 'Nouvelle campagne', 'cgt-wp-sondages' ),
			__( 'Nouvelle campagne', 'cgt-wp-sondages' ),
			'edit_posts',
			'cgt-sondages-new',
			array( __CLASS__, 'render_new_page' )
		);

		add_submenu_page(
			'cgt-sondages',
			__( 'Réglages & Mises à jour', 'cgt-wp-sondages' ),
			__( 'Réglages', 'cgt-wp-sondages' ),
			'manage_options',
			'cgt-sondages-settings',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Charge les CSS/JS locaux uniquement sur les écrans de l'extension.
	 */
	public static function enqueue_assets( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, 'cgt-sondages' ) ) {
			return;
		}

		wp_enqueue_style(
			'cgt-sondages-admin',
			CGT_SONDAGES_URL . 'assets/css/cgt-sondages-admin.css',
			array(),
			CGT_SONDAGES_VERSION
		);

		wp_enqueue_script(
			'cgt-sondages-sortable',
			CGT_SONDAGES_URL . 'assets/vendor/sortable.min.js',
			array(),
			'1.15.6',
			true
		);

		wp_enqueue_script(
			'cgt-sondages-admin',
			CGT_SONDAGES_URL . 'assets/js/cgt-sondages-admin.js',
			array( 'cgt-sondages-sortable' ),
			CGT_SONDAGES_VERSION,
			true
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		if ( 'report' === $action ) {
			wp_enqueue_script(
				'cgt-sondages-chartjs',
				CGT_SONDAGES_URL . 'assets/vendor/chart.umd.min.js',
				array(),
				'4.4.7',
				true
			);
			wp_enqueue_script(
				'cgt-sondages-reports',
				CGT_SONDAGES_URL . 'assets/js/cgt-sondages-reports.js',
				array( 'cgt-sondages-chartjs' ),
				CGT_SONDAGES_VERSION,
				true
			);
		}
	}

	/**
	 * Routeur principal de la page `cgt-sondages`.
	 */
	public static function render_main_page(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Accès refusé.', 'cgt-wp-sondages' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		if ( in_array( $action, array( 'edit', 'participants', 'report', 'share' ), true ) && $id > 0 ) {
			$campaign = CGT_Sondages_DB::get_campaign( $id );
			if ( null === $campaign ) {
				echo '<div class="wrap"><div class="notice notice-error"><p>' . esc_html__( 'Campagne introuvable.', 'cgt-wp-sondages' ) . '</p></div></div>';
				return;
			}
			self::render_campaign_workspace( $campaign, $action );
			return;
		}

		if ( 'new' === $action ) {
			self::render_new_page();
			return;
		}

		self::render_campaigns_list();
	}

	/**
	 * Page « Nouvelle campagne » (création vierge ou via les 5 modèles 1-clic).
	 */
	public static function render_new_page(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Accès refusé.', 'cgt-wp-sondages' ) );
		}

		$blank = array(
			'id'                   => 0,
			'slug'                 => '',
			'title'                => '',
			'description'          => '',
			'location'             => '',
			'event_date_label'     => '',
			'mode'                 => 'inscription',
			'status'               => 'brouillon',
			'visibility'           => 'public',
			'opens_at'             => null,
			'closes_at'            => null,
			'max_capacity'         => null,
			'allow_guests'         => true,
			'max_guests_per_entry' => 6,
			'guest_name_required'  => false,
			'allow_waitlist'       => true,
			'allow_self_edit'      => true,
			'edit_deadline_at'     => null,
			'calendar_event_id'    => null,
			'retention_days'       => (int) CGT_Sondages_Plugin::get_settings()['default_retention_days'],
			'config'               => CGT_Sondages_DB::default_config( 'inscription' ),
		);

		self::render_campaign_workspace( $blank, 'edit', true );
	}

	/**
	 * Liste des campagnes + bande des 5 presets 1-clic.
	 */
	private static function render_campaigns_list(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status_filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

		$campaigns     = CGT_Sondages_DB::get_campaigns( array( 'status' => $status_filter, 'search' => $search ) );
		$ids           = array_map( static fn( array $c ): int => (int) $c['id'], $campaigns );
		$counts_map    = CGT_Sondages_DB::get_counts_for_campaigns( $ids );
		$status_counts = CGT_Sondages_DB::count_campaigns_by_status();
		$presets       = CGT_Sondages_Presets::get_presets();
		?>
		<div class="wrap cgt-sondages-admin">
			<div class="cgt-admin-header">
				<h1><?php esc_html_e( 'Sondages & Inscriptions — Union Locale CGT', 'cgt-wp-sondages' ); ?></h1>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=cgt-sondages-new' ) ); ?>" class="button button-primary button-hero">
					+ <?php esc_html_e( 'Créer une campagne personnalisée', 'cgt-wp-sondages' ); ?>
				</a>
			</div>

			<?php self::render_admin_notices(); ?>

			<div class="cgt-admin-panel">
				<h2><?php esc_html_e( 'Démarrer en 1 clic depuis un modèle CGT', 'cgt-wp-sondages' ); ?></h2>
				<div class="cgt-admin-presets">
					<?php foreach ( $presets as $p ) : ?>
						<?php
						$preset_url = wp_nonce_url(
							admin_url( 'admin-post.php?action=cgt_sondages_create_preset&preset=' . rawurlencode( (string) $p['key'] ) ),
							'cgt_sondages_preset_' . (string) $p['key']
						);
						?>
						<div class="cgt-preset-card">
							<div>
								<div class="cgt-preset-card__head">
									<span class="cgt-preset-card__icon"><?php echo esc_html( (string) $p['icon'] ); ?></span>
									<span><?php echo esc_html( (string) $p['label'] ); ?></span>
								</div>
								<p class="cgt-preset-card__desc"><?php echo esc_html( (string) $p['subtitle'] ); ?></p>
							</div>
							<a href="<?php echo esc_url( $preset_url ); ?>" class="button button-secondary">
								<?php esc_html_e( 'Créer ce modèle →', 'cgt-wp-sondages' ); ?>
							</a>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=cgt-sondages' ) ); ?>" class="<?php echo '' === $status_filter ? 'current' : ''; ?>">Toutes (<?php echo (int) $status_counts['all']; ?>)</a> |</li>
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=cgt-sondages&status=ouvert' ) ); ?>" class="<?php echo 'ouvert' === $status_filter ? 'current' : ''; ?>">Ouvertes (<?php echo (int) $status_counts['ouvert']; ?>)</a> |</li>
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=cgt-sondages&status=brouillon' ) ); ?>" class="<?php echo 'brouillon' === $status_filter ? 'current' : ''; ?>">Brouillons (<?php echo (int) $status_counts['brouillon']; ?>)</a> |</li>
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=cgt-sondages&status=clos' ) ); ?>" class="<?php echo 'clos' === $status_filter ? 'current' : ''; ?>">Clôturées (<?php echo (int) $status_counts['clos']; ?>)</a></li>
			</ul>

			<form method="get" style="float:right;margin-bottom:10px;">
				<input type="hidden" name="page" value="cgt-sondages" />
				<?php if ( '' !== $status_filter ) : ?><input type="hidden" name="status" value="<?php echo esc_attr( $status_filter ); ?>" /><?php endif; ?>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Rechercher titre, lieu…', 'cgt-wp-sondages' ); ?>" />
				<button type="submit" class="button"><?php esc_html_e( 'Filtrer', 'cgt-wp-sondages' ); ?></button>
			</form>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th style="width:26%;">Titre</th>
						<th style="width:12%;">Mode</th>
						<th style="width:10%;">Statut</th>
						<th style="width:16%;">Participation</th>
						<th style="width:14%;">Clôture</th>
						<th style="width:22%;">Actions rapides</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $campaigns ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'Aucune campagne trouvée. Utilisez un modèle 1-clic ci-dessus pour démarrer.', 'cgt-wp-sondages' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $campaigns as $camp ) : ?>
							<?php
							$cid      = (int) $camp['id'];
							$cnt      = $counts_map[ $cid ] ?? array( 'confirmed_participants' => 0, 'waitlist_participants' => 0, 'confirmed_submissions' => 0 );
							$edit_url = admin_url( 'admin.php?page=cgt-sondages&action=edit&id=' . $cid );
							$rep_url  = admin_url( 'admin.php?page=cgt-sondages&action=report&id=' . $cid );
							$part_url = admin_url( 'admin.php?page=cgt-sondages&action=participants&id=' . $cid );
							$shr_url  = admin_url( 'admin.php?page=cgt-sondages&action=share&id=' . $cid );
							$pub_url  = CGT_Sondages_Router::get_campaign_url( (string) $camp['slug'] );
							$dup_url  = wp_nonce_url( admin_url( 'admin-post.php?action=cgt_sondages_duplicate_campaign&id=' . $cid ), 'cgt_sondages_dup_' . $cid );
							$del_url  = wp_nonce_url( admin_url( 'admin-post.php?action=cgt_sondages_delete_campaign&id=' . $cid ), 'cgt_sondages_del_' . $cid );
							?>
							<tr>
								<td>
									<strong><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( (string) $camp['title'] ); ?></a></strong>
									<div style="font-size:12px;color:#64748b;">
										/repondre/<?php echo esc_html( (string) $camp['slug'] ); ?>/
										<?php if ( 'lien_prive' === $camp['visibility'] ) : ?> · 🔒 Privé<?php endif; ?>
									</div>
								</td>
								<td>
									<?php
									echo match ( $camp['mode'] ) {
										'sondage' => '📊 Sondage',
										'dates'   => '📅 Dates',
										default   => '📝 Inscription',
									};
									?>
								</td>
								<td>
									<span class="cgt-status-pill cgt-status-pill--<?php echo esc_attr( (string) $camp['status'] ); ?>">
										<?php echo esc_html( ucfirst( (string) $camp['status'] ) ); ?>
									</span>
								</td>
								<td>
									<?php if ( 'inscription' === $camp['mode'] ) : ?>
										<strong><?php echo (int) $cnt['confirmed_participants']; ?></strong>
										<?php if ( null !== $camp['max_capacity'] ) : ?>/ <?php echo (int) $camp['max_capacity']; ?><?php endif; ?>
										pers.
										<?php if ( (int) $cnt['waitlist_participants'] > 0 ) : ?>
											<br /><small>+ <?php echo (int) $cnt['waitlist_participants']; ?> en attente</small>
										<?php endif; ?>
									<?php else : ?>
										<strong><?php echo (int) $cnt['confirmed_submissions']; ?></strong> réponse(s)
									<?php endif; ?>
								</td>
								<td><?php echo ! empty( $camp['closes_at'] ) ? esc_html( wp_date( 'd/m/Y H:i', strtotime( (string) $camp['closes_at'] ) ) ) : '—'; ?></td>
								<td>
									<a href="<?php echo esc_url( $rep_url ); ?>" class="button button-small button-primary">Rapports</a>
									<a href="<?php echo esc_url( $part_url ); ?>" class="button button-small">Participants</a>
									<a href="<?php echo esc_url( $shr_url ); ?>" class="button button-small">Roundcube</a>
									<a href="<?php echo esc_url( $pub_url ); ?>" class="button button-small" target="_blank">Voir ↗</a>
									<a href="<?php echo esc_url( $dup_url ); ?>" class="button button-small">Dupliquer</a>
									<a href="<?php echo esc_url( $del_url ); ?>" class="button button-small button-link-delete" onclick="return confirm('Supprimer définitivement cette campagne et toutes ses données ?');">Supprimer</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Espace de travail d'une campagne avec ses 4 onglets.
	 */
	private static function render_campaign_workspace( array $campaign, string $tab, bool $is_new = false ): void {
		$cid     = (int) $campaign['id'];
		$pub_url = ! $is_new ? CGT_Sondages_Router::get_campaign_url( (string) $campaign['slug'] ) : '';
		?>
		<div class="wrap cgt-sondages-admin">
			<div class="cgt-admin-header">
				<div>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=cgt-sondages' ) ); ?>">← <?php esc_html_e( 'Retour à la liste', 'cgt-wp-sondages' ); ?></a>
					<h1 style="margin-top:6px;">
						<?php echo $is_new ? esc_html__( 'Nouvelle campagne', 'cgt-wp-sondages' ) : esc_html( (string) $campaign['title'] ); ?>
					</h1>
				</div>
				<?php if ( ! $is_new ) : ?>
					<div>
						<a href="<?php echo esc_url( $pub_url ); ?>" target="_blank" class="button button-secondary">
							<?php esc_html_e( 'Ouvrir la page publique ↗', 'cgt-wp-sondages' ); ?>
						</a>
					</div>
				<?php endif; ?>
			</div>

			<?php self::render_admin_notices(); ?>

			<?php if ( ! $is_new ) : ?>
				<nav class="cgt-admin-nav-tabs">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=cgt-sondages&action=edit&id=' . $cid ) ); ?>" class="cgt-admin-nav-tab <?php echo 'edit' === $tab ? 'is-active' : ''; ?>">⚙️ Paramètres & Constructeur</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=cgt-sondages&action=participants&id=' . $cid ) ); ?>" class="cgt-admin-nav-tab <?php echo 'participants' === $tab ? 'is-active' : ''; ?>">👥 Participants & Saisie manuelle</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=cgt-sondages&action=report&id=' . $cid ) ); ?>" class="cgt-admin-nav-tab <?php echo 'report' === $tab ? 'is-active' : ''; ?>">📊 Rapport & Exports</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=cgt-sondages&action=share&id=' . $cid ) ); ?>" class="cgt-admin-nav-tab <?php echo 'share' === $tab ? 'is-active' : ''; ?>">✉️ Partager & Diffuser (Roundcube)</a>
				</nav>
			<?php endif; ?>

			<?php
			if ( 'participants' === $tab && ! $is_new ) {
				self::render_tab_participants( $campaign );
			} elseif ( 'report' === $tab && ! $is_new ) {
				self::render_tab_report( $campaign );
			} elseif ( 'share' === $tab && ! $is_new ) {
				self::render_tab_share( $campaign );
			} else {
				self::render_tab_builder( $campaign );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Onglet 1 : Constructeur visuel & Paramètres de campagne.
	 */
	private static function render_tab_builder( array $campaign ): void {
		$config     = $campaign['config'];
		$cal_events = CGT_Sondages_Calendar_Bridge::get_calendar_events_for_select();
		$ref_fields = $config['referent_fields'];
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-cgt-campaign-form>
			<input type="hidden" name="action" value="cgt_sondages_save_campaign" />
			<input type="hidden" name="id" value="<?php echo (int) $campaign['id']; ?>" />
			<input type="hidden" id="cgt_sondages_builder_json" name="builder_json" value="" />
			<?php wp_nonce_field( 'cgt_sondages_save_campaign' ); ?>

			<div class="cgt-admin-grid-2">
				<div class="cgt-admin-panel">
					<h2>Informations générales</h2>
					<table class="form-table">
						<tr>
							<th><label for="cgt_title">Titre *</label></th>
							<td><input id="cgt_title" type="text" name="title" class="large-text" required value="<?php echo esc_attr( (string) $campaign['title'] ); ?>" /></td>
						</tr>
						<tr>
							<th><label for="cgt_slug">Slug URL</label></th>
							<td>
								<input id="cgt_slug" type="text" name="slug" class="regular-text" value="<?php echo esc_attr( (string) $campaign['slug'] ); ?>" placeholder="genere-automatiquement" />
								<p class="description">URL : <code>/repondre/{slug}/</code></p>
							</td>
						</tr>
						<tr>
							<th><label for="cgt_mode">Mode métier</label></th>
							<td>
								<select id="cgt_mode" name="mode">
									<option value="inscription" <?php selected( $campaign['mode'], 'inscription' ); ?>>📝 Inscription (1 Référent + N Proches)</option>
									<option value="sondage" <?php selected( $campaign['mode'], 'sondage' ); ?>>📊 Sondage / Consultation syndicale</option>
									<option value="dates" <?php selected( $campaign['mode'], 'dates' ); ?>>📅 Sondage de dates (façon Framadate)</option>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="cgt_status">Statut & Visibilité</label></th>
							<td>
								<select name="status">
									<option value="brouillon" <?php selected( $campaign['status'], 'brouillon' ); ?>>Brouillon</option>
									<option value="ouvert" <?php selected( $campaign['status'], 'ouvert' ); ?>>Ouvert</option>
									<option value="clos" <?php selected( $campaign['status'], 'clos' ); ?>>Clos</option>
								</select>
								<select name="visibility">
									<option value="public" <?php selected( $campaign['visibility'], 'public' ); ?>>Public (listé + indexé)</option>
									<option value="lien_prive" <?php selected( $campaign['visibility'], 'lien_prive' ); ?>>Lien privé (noindex)</option>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="cgt_event_date">Date &amp; Horaire</label></th>
							<td>
								<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
									<input id="cgt_event_date" type="date" name="config[event_date]" value="<?php echo esc_attr( (string) ( $config['event_date'] ?? '' ) ); ?>" />
									<input id="cgt_event_time" type="time" name="config[event_time]" value="<?php echo esc_attr( (string) ( $config['event_time'] ?? '' ) ); ?>" />
									<button type="button" class="button button-small" data-cgt-clear-event-date>Effacer</button>
								</div>
								<p class="description">
									Aperçu affiché : <strong data-cgt-event-date-preview><?php echo esc_html( '' !== (string) $campaign['event_date_label'] ? (string) $campaign['event_date_label'] : 'Aucune date définie' ); ?></strong>
								</p>
							</td>
						</tr>
						<tr>
							<th><label for="cgt_loc">Lieu</label></th>
							<td><input id="cgt_loc" type="text" name="location" class="regular-text" value="<?php echo esc_attr( (string) $campaign['location'] ); ?>" placeholder="Ex: Bourse du Travail — Foix" /></td>
						</tr>
						<tr>
							<th><label for="cgt_desc">Description</label></th>
							<td><textarea id="cgt_desc" name="description" rows="4" class="large-text"><?php echo esc_textarea( (string) $campaign['description'] ); ?></textarea></td>
						</tr>
					</table>
				</div>

				<div class="cgt-admin-panel">
					<h2>Capacité, Dates, RGPD & Agenda</h2>
					<table class="form-table">
						<tr>
							<th>Ouverture / Clôture</th>
							<td>
								<label>Ouvre le : <input type="datetime-local" name="opens_at" value="<?php echo esc_attr( self::to_datetime_local( $campaign['opens_at'] ) ); ?>" /></label><br /><br />
								<label>Clôture le : <input type="datetime-local" name="closes_at" value="<?php echo esc_attr( self::to_datetime_local( $campaign['closes_at'] ) ); ?>" /></label>
							</td>
						</tr>
						<tr data-mode-only="inscription">
							<th>Places & Proches</th>
							<td>
								<label>Jauge max (total pers.) : <input type="number" name="max_capacity" min="0" class="small-text" value="<?php echo null !== $campaign['max_capacity'] ? (int) $campaign['max_capacity'] : ''; ?>" placeholder="Illimité" /></label><br /><br />
								<label><input type="checkbox" name="allow_guests" value="1" <?php checked( ! empty( $campaign['allow_guests'] ) ); ?> /> Activer le mode <strong>Ouvert aux proches</strong></label><br />
								<label>Max personnes / soumission : <input type="number" name="max_guests_per_entry" min="1" max="25" class="small-text" value="<?php echo (int) $campaign['max_guests_per_entry']; ?>" /></label><br />
								<label><input type="checkbox" name="guest_name_required" value="1" <?php checked( ! empty( $campaign['guest_name_required'] ) ); ?> /> Nom du proche obligatoire (sinon généré auto)</label><br />
								<label><input type="checkbox" name="allow_waitlist" value="1" <?php checked( ! empty( $campaign['allow_waitlist'] ) ); ?> /> Basculer en liste d'attente si complet</label>
							</td>
						</tr>
						<tr>
							<th>Modification autonome</th>
							<td>
								<label><input type="checkbox" name="allow_self_edit" value="1" <?php checked( ! empty( $campaign['allow_self_edit'] ) ); ?> /> Générer un lien personnel sécurisé (SHA-256) de modification/annulation</label><br />
								<label>Date limite modif : <input type="datetime-local" name="edit_deadline_at" value="<?php echo esc_attr( self::to_datetime_local( $campaign['edit_deadline_at'] ) ); ?>" /></label>
							</td>
						</tr>
						<tr>
							<th>Options consultation</th>
							<td>
								<div data-mode-only="sondage">
									<label>Identité :
										<select name="config[identity_mode]">
											<option value="anonymous" <?php selected( $config['identity_mode'], 'anonymous' ); ?>>Anonyme</option>
											<option value="identified" <?php selected( $config['identity_mode'], 'identified' ); ?>>Identifié (Nom / Syndicat)</option>
										</select>
									</label><br />
									<label><input type="checkbox" name="config[prevent_duplicate]" value="1" <?php checked( ! empty( $config['prevent_duplicate'] ) ); ?> /> Limiter à 1 vote par IP hashée</label><br />
								</div>
								<label><input type="checkbox" name="config[show_public_results]" value="1" <?php checked( ! empty( $config['show_public_results'] ) ); ?> /> Afficher les résultats publics / disponibilités après vote</label><br />
								<label><input type="checkbox" name="config[show_remaining_seats]" value="1" <?php checked( ! empty( $config['show_remaining_seats'] ) ); ?> /> Afficher la jauge de places restantes</label><br />
								<label><input type="checkbox" name="config[collect_notes]" value="1" <?php checked( ! empty( $config['collect_notes'] ) ); ?> /> Champ Allergies / Remarque groupe</label>
							</td>
						</tr>
						<tr>
							<th><label for="cgt_cal_id">Lien cgt-wp-calendar</label></th>
							<td>
								<?php if ( empty( $cal_events ) ) : ?>
									<p class="description">Aucun événement calendrier détecté (ou `cgt-wp-calendar` inactif).</p>
									<input type="hidden" name="calendar_event_id" value="<?php echo (int) ( $campaign['calendar_event_id'] ?? 0 ); ?>" />
								<?php else : ?>
									<select id="cgt_cal_id" name="calendar_event_id" class="regular-text">
										<option value="">— Aucun lien agenda —</option>
										<?php foreach ( $cal_events as $ev ) : ?>
											<?php
											$ev_date = strlen( (string) $ev['start'] ) >= 10 ? substr( (string) $ev['start'], 0, 10 ) : '';
											$ev_time = strlen( (string) $ev['start'] ) >= 16 ? substr( (string) $ev['start'], 11, 5 ) : '';
											?>
											<option
												value="<?php echo (int) $ev['id']; ?>"
												data-cal-date="<?php echo esc_attr( $ev_date ); ?>"
												data-cal-time="<?php echo esc_attr( $ev_time ); ?>"
												data-cal-location="<?php echo esc_attr( (string) $ev['location'] ); ?>"
												<?php selected( (int) ( $campaign['calendar_event_id'] ?? 0 ), (int) $ev['id'] ); ?>
											>
												<?php echo esc_html( $ev['title'] . ( '' !== $ev['start'] ? ' (' . substr( $ev['start'], 0, 10 ) . ')' : '' ) ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th>Rétention RGPD</th>
							<td>
								<input type="number" name="retention_days" min="0" max="3650" class="small-text" value="<?php echo (int) $campaign['retention_days']; ?>" /> jours après clôture (<code>0</code> = manuel).
							</td>
						</tr>
					</table>
				</div>
			</div>

			<div class="cgt-admin-panel">
				<h2>1. Coordonnées du camarade (saisies 1×)</h2>
				<div style="display:flex;flex-wrap:wrap;gap:18px;margin-bottom:14px;">
					<?php foreach ( $ref_fields as $rk => $rf ) : ?>
						<label style="background:#f8fafc;border:1px solid #e2e8f0;padding:8px 12px;border-radius:6px;">
							<strong><?php echo esc_html( (string) $rf['label'] ); ?></strong><br />
							<input type="checkbox" name="config[referent_fields][<?php echo esc_attr( $rk ); ?>][enabled]" value="1" <?php checked( ! empty( $rf['enabled'] ) ); ?> /> Actif &nbsp;
							<input type="checkbox" name="config[referent_fields][<?php echo esc_attr( $rk ); ?>][required]" value="1" <?php checked( ! empty( $rf['required'] ) ); ?> /> Obligatoire
							<input type="hidden" name="config[referent_fields][<?php echo esc_attr( $rk ); ?>][label]" value="<?php echo esc_attr( (string) $rf['label'] ); ?>" />
						</label>
					<?php endforeach; ?>
				</div>

				<h3>Champs Référent personnalisés (optionnel)</h3>
				<div id="cgt-list-extra" class="cgt-builder-list" data-init-extra="<?php echo esc_attr( (string) wp_json_encode( $config['referent_extra_fields'] ) ); ?>"></div>
				<button type="button" class="button" data-cgt-add-builder="extra">+ Ajouter un champ Référent</button>
			</div>

			<div class="cgt-admin-panel" data-mode-only="inscription">
				<h2>2. Choix par participant (répétés × N proches)</h2>
				<p class="description">Glissez-déposez les blocs ou utilisez ↑ / ↓. Ces champs apparaîtront en boutons-pilules tactiles sur chaque carte convive.</p>
				<div id="cgt-list-participant" class="cgt-builder-list" data-init-participant="<?php echo esc_attr( (string) wp_json_encode( $config['participant_fields'] ) ); ?>"></div>
				<button type="button" class="button button-secondary" data-cgt-add-builder="participant">+ Ajouter un choix par participant (Entrée, Plat, Bus…)</button>
			</div>

			<div class="cgt-admin-panel" data-mode-only="sondage">
				<h2>2. Questions du sondage</h2>
				<p class="description">Astuce : si la 1ère question est un choix unique ou Oui/Non, elle sera compatible avec le bloc Roundcube « Sondage 1-clic ».</p>
				<div id="cgt-list-questions" class="cgt-builder-list" data-init-questions="<?php echo esc_attr( (string) wp_json_encode( $config['questions'] ) ); ?>"></div>
				<button type="button" class="button button-secondary" data-cgt-add-builder="question">+ Ajouter une question</button>
			</div>

			<div class="cgt-admin-panel" data-mode-only="dates">
				<h2>2. Créneaux proposés (façon Framadate)</h2>
				<p class="description">Utilisez « Dupliquer jour » pour ajouter rapidement plusieurs horaires sur la même date.</p>
				<div id="cgt-list-slots" class="cgt-builder-list" data-init-slots="<?php echo esc_attr( (string) wp_json_encode( $config['date_slots'] ) ); ?>"></div>
				<button type="button" class="button button-secondary" data-cgt-add-builder="slot">+ Ajouter un créneau</button>
			</div>

			<div class="cgt-admin-panel">
				<h2>3. E-mails & Messages de confirmation</h2>
				<table class="form-table">
					<tr>
						<th>Confirmation e-mail</th>
						<td>
							<label><input type="checkbox" name="config[send_confirmation_email]" value="1" <?php checked( ! empty( $config['send_confirmation_email'] ) ); ?> /> Envoyer automatiquement un e-mail HTML récapitulatif au camarade (avec son lien modifier/annuler)</label>
						</td>
					</tr>
					<tr>
						<th><label for="cgt_notify_email">Alerte responsable</label></th>
						<td><input id="cgt_notify_email" type="email" name="config[notify_admin_email]" class="regular-text" value="<?php echo esc_attr( (string) $config['notify_admin_email'] ); ?>" placeholder="Ex: union-locale@cgt-fha.fr" /></td>
					</tr>
					<tr>
						<th><label for="cgt_confirm_msg">Message de confirmation écran</label></th>
						<td><input id="cgt_confirm_msg" type="text" name="config[confirmation_message]" class="large-text" value="<?php echo esc_attr( (string) $config['confirmation_message'] ); ?>" /></td>
					</tr>
				</table>
			</div>

			<p class="submit">
				<button type="submit" class="button button-primary button-hero">💾 Enregistrer la campagne</button>
			</p>
		</form>
		<?php
	}

	/**
	 * Onglet 2 : Liste des participants, gestion des statuts & ajout manuel (ex. téléphone).
	 */
	private static function render_tab_participants( array $campaign ): void {
		$cid    = (int) $campaign['id'];
		$subs   = CGT_Sondages_DB::get_submissions( $cid );
		$parts  = CGT_Sondages_DB::get_participants_by_campaign( $cid );
		$by_sub = array();
		foreach ( $parts as $p ) {
			$by_sub[ (int) $p['submission_id'] ][] = $p;
		}
		?>
		<div class="cgt-admin-panel">
			<h2>Ajouter manuellement une participation (ex. inscription prise par téléphone)</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cgt_sondages_manual_submission" />
				<input type="hidden" name="campaign_id" value="<?php echo $cid; ?>" />
				<?php wp_nonce_field( 'cgt_sondages_manual_' . $cid ); ?>

				<div class="cgt-filter-bar">
					<label>Prénom *<input type="text" name="first_name" required /></label>
					<label>Nom *<input type="text" name="last_name" required /></label>
					<label>E-mail<input type="email" name="email" /></label>
					<label>Téléphone<input type="text" name="phone" /></label>
					<label>Syndicat<input type="text" name="syndicat" /></label>
					<?php if ( 'inscription' === $campaign['mode'] ) : ?>
						<label>Nb personnes<input type="number" name="participant_count" min="1" max="15" value="1" class="small-text" /></label>
					<?php endif; ?>
					<label>Statut
						<select name="status">
							<option value="confirme">Confirmé</option>
							<option value="liste_attente">Liste d'attente</option>
						</select>
					</label>
					<label>Remarque / Allergies<input type="text" name="notes" /></label>
					<button type="submit" class="button button-primary">+ Ajouter</button>
				</div>
			</form>
		</div>

		<div class="cgt-admin-panel">
			<h2>Soumissions enregistrées (<?php echo count( $subs ); ?>)</h2>
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th style="width:18%;">Référent / Répondant</th>
						<th style="width:18%;">Coordonnées & Syndicat</th>
						<th style="width:10%;">Statut</th>
						<th style="width:32%;">Détail convives / réponses</th>
						<th style="width:22%;">Actions</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $subs ) ) : ?>
						<tr><td colspan="5">Aucune soumission pour le moment.</td></tr>
					<?php else : ?>
						<?php foreach ( $subs as $s ) : ?>
							<?php
							$sid     = (int) $s['id'];
							$s_parts = $by_sub[ $sid ] ?? array();
							$base_act = admin_url( 'admin-post.php?action=cgt_sondages_submission_action&campaign_id=' . $cid . '&submission_id=' . $sid );
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( trim( $s['referent_first_name'] . ' ' . $s['referent_last_name'] ) ?: 'Anonyme' ); ?></strong>
									<br /><small><?php echo (int) $s['participant_count']; ?> pers. · <?php echo esc_html( wp_date( 'd/m/Y H:i', strtotime( (string) $s['created_at'] ) ) ); ?></small>
								</td>
								<td>
									<?php echo esc_html( (string) $s['referent_syndicat'] ); ?>
									<?php if ( '' !== $s['referent_email'] ) : ?><br /><small><?php echo esc_html( (string) $s['referent_email'] ); ?></small><?php endif; ?>
									<?php if ( '' !== $s['referent_phone'] ) : ?><br /><small><?php echo esc_html( (string) $s['referent_phone'] ); ?></small><?php endif; ?>
								</td>
								<td>
									<span class="cgt-status-pill cgt-status-pill--<?php echo esc_attr( (string) $s['status'] ); ?>">
										<?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) $s['status'] ) ) ); ?>
									</span>
								</td>
								<td>
									<?php foreach ( $s_parts as $p ) : ?>
										<div>
											<strong><?php echo esc_html( (string) $p['participant_label'] ); ?> :</strong>
											<?php
											$vals = array();
											foreach ( $p['answers'] as $k => $av ) {
												$vals[] = is_array( $av ) ? implode( ', ', $av ) : (string) $av;
											}
											echo esc_html( implode( ' | ', array_filter( $vals ) ) ?: '—' );
											?>
										</div>
									<?php endforeach; ?>
									<?php if ( '' !== $s['referent_notes'] ) : ?>
										<div style="color:#b91c1c;"><small>📝 <?php echo esc_html( (string) $s['referent_notes'] ); ?></small></div>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( 'confirme' !== $s['status'] ) : ?>
										<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'do', 'confirm', $base_act ), 'cgt_sub_act_' . $sid ) ); ?>" class="button button-small button-primary">Confirmer / Promouvoir</a>
									<?php endif; ?>
									<?php if ( 'annule' !== $s['status'] ) : ?>
										<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'do', 'cancel', $base_act ), 'cgt_sub_act_' . $sid ) ); ?>" class="button button-small">Annuler</a>
									<?php endif; ?>
									<?php if ( '' !== $s['referent_email'] && 'annule' !== $s['status'] ) : ?>
										<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'do', 'resend', $base_act ), 'cgt_sub_act_' . $sid ) ); ?>" class="button button-small">Renvoyer lien</a>
									<?php endif; ?>
									<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'do', 'delete', $base_act ), 'cgt_sub_act_' . $sid ) ); ?>" class="button button-small button-link-delete" onclick="return confirm('Supprimer cette soumission ?');">Supprimer</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Onglet 3 : Rapport & Exports (KPIs, filtres en direct, Chart.js local, 4 formats de sortie).
	 */
	private static function render_tab_report( array $campaign ): void {
		$cid = (int) $campaign['id'];

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filters = array(
			'status'    => isset( $_GET['f_status'] ) ? sanitize_key( wp_unslash( $_GET['f_status'] ) ) : '',
			'syndicat'  => isset( $_GET['f_syndicat'] ) ? sanitize_text_field( wp_unslash( $_GET['f_syndicat'] ) ) : '',
			'date_from' => isset( $_GET['f_from'] ) ? sanitize_text_field( wp_unslash( $_GET['f_from'] ) ) : '',
			'date_to'   => isset( $_GET['f_to'] ) ? sanitize_text_field( wp_unslash( $_GET['f_to'] ) ) : '',
		);

		$report          = CGT_Sondages_Reports::get_campaign_report( $cid, $filters );
		$kpis            = $report['kpis'];
		$express_summary = CGT_Sondages_Reports::generate_text_summary( $report );

		$filter_qs = array(
			'status'    => $filters['status'],
			'syndicat'  => $filters['syndicat'],
			'date_from' => $filters['date_from'],
			'date_to'   => $filters['date_to'],
		);

		$print_nonce = wp_create_nonce( 'cgt_sondages_print_' . $cid );
		$csv_nonce   = wp_create_nonce( 'cgt_sondages_csv_' . $cid );

		$url_print_summary = add_query_arg( array_merge( $filter_qs, array( 'action' => 'cgt_sondages_print_report', 'id' => $cid, 'privacy' => 'summary', '_wpnonce' => $print_nonce ) ), admin_url( 'admin-post.php' ) );
		$url_print_full    = add_query_arg( array_merge( $filter_qs, array( 'action' => 'cgt_sondages_print_report', 'id' => $cid, 'privacy' => 'full', '_wpnonce' => $print_nonce ) ), admin_url( 'admin-post.php' ) );
		$url_emargement    = add_query_arg( array( 'action' => 'cgt_sondages_print_emargement', 'id' => $cid, 'sort' => 'group', '_wpnonce' => $print_nonce ), admin_url( 'admin-post.php' ) );
		$url_csv_detailed  = add_query_arg( array_merge( $filter_qs, array( 'action' => 'cgt_sondages_export_csv', 'id' => $cid, 'type' => 'detailed', '_wpnonce' => $csv_nonce ) ), admin_url( 'admin-post.php' ) );
		$url_csv_summary   = add_query_arg( array_merge( $filter_qs, array( 'action' => 'cgt_sondages_export_csv', 'id' => $cid, 'type' => 'summary', '_wpnonce' => $csv_nonce ) ), admin_url( 'admin-post.php' ) );
		?>
		<!-- Barre d'exports en 1 clic -->
		<div class="cgt-export-bar">
			<strong>Exports & Impressions :</strong>
			<a href="<?php echo esc_url( $url_print_summary ); ?>" target="_blank" class="button button-primary">🖨️ Rapport A4 (Synthèse anonymisée)</a>
			<a href="<?php echo esc_url( $url_print_full ); ?>" target="_blank" class="button button-secondary">🖨️ Rapport A4 (Complet nominatif)</a>
			<?php if ( 'inscription' === $campaign['mode'] ) : ?>
				<a href="<?php echo esc_url( $url_emargement ); ?>" target="_blank" class="button button-secondary">📋 Feuille d'émargement jour J</a>
			<?php endif; ?>
			<a href="<?php echo esc_url( $url_csv_detailed ); ?>" class="button">⬇️ CSV Détaillé</a>
			<a href="<?php echo esc_url( $url_csv_summary ); ?>" class="button">⬇️ CSV Synthèse</a>
			<button type="button" class="button" id="cgt-copy-express-summary">📋 Copier Résumé Express</button>
			<textarea id="cgt-express-summary-source" style="position:absolute;left:-9999px;"><?php echo esc_textarea( $express_summary ); ?></textarea>
		</div>

		<!-- Filtres dynamiques -->
		<form method="get" class="cgt-admin-panel cgt-filter-bar">
			<input type="hidden" name="page" value="cgt-sondages" />
			<input type="hidden" name="action" value="report" />
			<input type="hidden" name="id" value="<?php echo $cid; ?>" />
			<label>Statut
				<select name="f_status">
					<option value="">Actifs (Confirmés + Attente)</option>
					<option value="confirme" <?php selected( $filters['status'], 'confirme' ); ?>>Confirmés uniquement</option>
					<option value="liste_attente" <?php selected( $filters['status'], 'liste_attente' ); ?>>Liste d'attente</option>
					<option value="annule" <?php selected( $filters['status'], 'annule' ); ?>>Annulés</option>
				</select>
			</label>
			<?php if ( ! empty( $report['available_syndicats'] ) ) : ?>
				<label>Syndicat / Entreprise
					<select name="f_syndicat">
						<option value="">Tous</option>
						<?php foreach ( $report['available_syndicats'] as $syn ) : ?>
							<option value="<?php echo esc_attr( $syn ); ?>" <?php selected( $filters['syndicat'], $syn ); ?>><?php echo esc_html( $syn ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<label>Du<input type="date" name="f_from" value="<?php echo esc_attr( $filters['date_from'] ); ?>" /></label>
			<label>Au<input type="date" name="f_to" value="<?php echo esc_attr( $filters['date_to'] ); ?>" /></label>
			<button type="submit" class="button button-secondary">Appliquer les filtres</button>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=cgt-sondages&action=report&id=' . $cid ) ); ?>" class="button">Réinitialiser</a>
		</form>

		<!-- Bandeau KPI -->
		<div class="cgt-report-kpis">
			<?php if ( 'inscription' === $campaign['mode'] ) : ?>
				<div class="cgt-kpi-card">
					<div class="cgt-kpi-card__val"><?php echo (int) $kpis['confirmed_participants']; ?><?php if ( null !== $kpis['max_capacity'] ) : ?> / <?php echo (int) $kpis['max_capacity']; ?><?php endif; ?></div>
					<div class="cgt-kpi-card__lbl">Confirmés <?php echo null !== $kpis['fill_rate'] ? '(' . esc_html( (string) $kpis['fill_rate'] ) . ' %)' : ''; ?></div>
				</div>
				<div class="cgt-kpi-card">
					<div class="cgt-kpi-card__val"><?php echo (int) $kpis['total_referents']; ?> / <?php echo (int) $kpis['total_guests']; ?></div>
					<div class="cgt-kpi-card__lbl">Référents / Proches</div>
				</div>
				<div class="cgt-kpi-card">
					<div class="cgt-kpi-card__val"><?php echo (int) $kpis['waitlist_participants']; ?></div>
					<div class="cgt-kpi-card__lbl">Liste d'attente</div>
				</div>
				<div class="cgt-kpi-card">
					<div class="cgt-kpi-card__val"><?php echo (int) $kpis['cancelled_participants']; ?></div>
					<div class="cgt-kpi-card__lbl">Annulations</div>
				</div>
			<?php elseif ( 'dates' === $campaign['mode'] ) : ?>
				<div class="cgt-kpi-card">
					<div class="cgt-kpi-card__val"><?php echo (int) $kpis['total_submissions']; ?></div>
					<div class="cgt-kpi-card__lbl">Participants</div>
				</div>
				<?php foreach ( $report['top_slots'] as $idx => $ts ) : ?>
					<div class="cgt-kpi-card">
						<div class="cgt-kpi-card__val">#<?php echo (int) ( $idx + 1 ); ?> · <?php echo (int) $ts['yes']; ?> Oui</div>
						<div class="cgt-kpi-card__lbl"><?php echo esc_html( (string) $ts['label'] ); ?> (+<?php echo (int) $ts['maybe']; ?> si besoin)</div>
					</div>
				<?php endforeach; ?>
			<?php else : ?>
				<div class="cgt-kpi-card">
					<div class="cgt-kpi-card__val"><?php echo (int) $kpis['total_submissions']; ?></div>
					<div class="cgt-kpi-card__lbl">Réponses valides</div>
				</div>
				<div class="cgt-kpi-card">
					<div class="cgt-kpi-card__val"><?php echo count( $report['syndicats_breakdown'] ); ?></div>
					<div class="cgt-kpi-card__lbl">Syndicats / Sections</div>
				</div>
				<div class="cgt-kpi-card">
					<div class="cgt-kpi-card__val"><?php echo '' !== $kpis['first_response_at'] ? esc_html( wp_date( 'd/m', strtotime( $kpis['first_response_at'] ) ) ) : '—'; ?></div>
					<div class="cgt-kpi-card__lbl">Première réponse</div>
				</div>
				<div class="cgt-kpi-card">
					<div class="cgt-kpi-card__val"><?php echo '' !== $kpis['last_response_at'] ? esc_html( wp_date( 'd/m', strtotime( $kpis['last_response_at'] ) ) ) : '—'; ?></div>
					<div class="cgt-kpi-card__lbl">Dernière réponse</div>
				</div>
			<?php endif; ?>
		</div>

		<?php if ( 'inscription' === $campaign['mode'] ) : ?>
			<?php foreach ( $report['logistics_breakdown'] as $block ) : ?>
				<?php
				$chart_data = array(
					'chartType'    => 'bar',
					'datasetLabel' => (string) $block['label'],
					'labels'       => array_column( $block['options'], 'label' ),
					'values'       => array_column( $block['options'], 'count' ),
				);
				?>
				<div class="cgt-admin-panel">
					<h3>Synthèse : <?php echo esc_html( (string) $block['label'] ); ?></h3>
					<div class="cgt-chart-card">
						<table class="widefat striped">
							<thead><tr><th>Option</th><th>Effectif</th><th>%</th></tr></thead>
							<tbody>
								<?php foreach ( $block['options'] as $opt ) : ?>
									<tr>
										<td><?php echo esc_html( (string) $opt['label'] ); ?></td>
										<td><strong><?php echo (int) $opt['count']; ?></strong></td>
										<td><?php echo esc_html( (string) $opt['percent'] ); ?> %</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<div class="cgt-chart-wrap">
							<canvas data-cgt-chart="<?php echo esc_attr( (string) wp_json_encode( $chart_data ) ); ?>"></canvas>
							<div data-cgt-chart-fallback>
								<?php foreach ( $block['options'] as $opt ) : ?>
									<div class="cgt-fallback-bar">
										<small><?php echo esc_html( (string) $opt['label'] ); ?> (<?php echo (int) $opt['count']; ?>)</small>
										<div class="cgt-fallback-bar__track"><div class="cgt-fallback-bar__fill" style="width:<?php echo (float) $opt['percent']; ?>%;"></div></div>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
					</div>
				</div>
			<?php endforeach; ?>

			<?php if ( ! empty( $report['allergies_notes'] ) ) : ?>
				<div class="cgt-admin-panel">
					<h3>⚠️ Allergies, régimes & remarques (<?php echo count( $report['allergies_notes'] ); ?>)</h3>
					<table class="widefat striped">
						<thead><tr><th>Référent</th><th>Téléphone / Syndicat</th><th>Remarque</th></tr></thead>
						<tbody>
							<?php foreach ( $report['allergies_notes'] as $an ) : ?>
								<tr>
									<td><strong><?php echo esc_html( (string) $an['referent'] ); ?></strong> (<?php echo (int) $an['count']; ?> pers.)</td>
									<td><?php echo esc_html( trim( (string) $an['phone'] . ' ' . (string) $an['syndicat'] ) ); ?></td>
									<td><?php echo esc_html( (string) $an['note'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( 'sondage' === $campaign['mode'] ) : ?>
			<?php foreach ( $report['questions_breakdown'] as $q ) : ?>
				<div class="cgt-admin-panel">
					<h3><?php echo esc_html( (string) $q['label'] ); ?> (<?php echo (int) $q['answered']; ?> réponse(s))</h3>
					<?php if ( ! empty( $q['options'] ) ) : ?>
						<?php
						$chart_data = array(
							'chartType' => 'bar',
							'labels'    => array_column( $q['options'], 'label' ),
							'values'    => array_column( $q['options'], 'count' ),
						);
						?>
						<div class="cgt-chart-card">
							<table class="widefat striped">
								<thead><tr><th>Choix</th><th>Votes</th><th>%</th></tr></thead>
								<tbody>
									<?php foreach ( $q['options'] as $opt ) : ?>
										<tr>
											<td><?php echo esc_html( (string) $opt['label'] ); ?></td>
											<td><strong><?php echo (int) $opt['count']; ?></strong></td>
											<td><?php echo esc_html( (string) $opt['percent'] ); ?> %</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							<div class="cgt-chart-wrap">
								<canvas data-cgt-chart="<?php echo esc_attr( (string) wp_json_encode( $chart_data ) ); ?>"></canvas>
								<div data-cgt-chart-fallback></div>
							</div>
						</div>
					<?php else : ?>
						<p><input type="search" id="cgt-report-text-search" class="regular-text" placeholder="Rechercher dans les réponses libres…" /></p>
						<ul>
							<?php foreach ( $q['text_answers'] as $ta ) : ?>
								<li data-cgt-text-answer style="padding:8px 0;border-bottom:1px solid #e2e8f0;">
									<strong><?php echo esc_html( (string) $ta['author'] ); ?> :</strong> <?php echo esc_html( (string) $ta['text'] ); ?>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>

			<?php if ( ! empty( $report['timeline'] ) ) : ?>
				<?php
				$line_data = array(
					'chartType'    => 'line',
					'datasetLabel' => 'Réponses / jour',
					'labels'       => array_column( $report['timeline'], 'date' ),
					'values'       => array_column( $report['timeline'], 'count' ),
				);
				?>
				<div class="cgt-admin-panel">
					<h3>Évolution des réponses dans le temps</h3>
					<div class="cgt-chart-wrap" style="height:220px;">
						<canvas data-cgt-chart="<?php echo esc_attr( (string) wp_json_encode( $line_data ) ); ?>"></canvas>
					</div>
				</div>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( 'dates' === $campaign['mode'] ) : ?>
			<?php
			$frama_data = array(
				'chartType' => 'framadate',
				'labels'    => array_column( $report['slots_summary'], 'label' ),
				'yes'       => array_column( $report['slots_summary'], 'yes' ),
				'maybe'     => array_column( $report['slots_summary'], 'maybe' ),
				'no'        => array_column( $report['slots_summary'], 'no' ),
			);
			?>
			<div class="cgt-admin-panel">
				<h3>Comparatif des créneaux (Framadate)</h3>
				<div class="cgt-chart-wrap" style="height:240px;margin-bottom:16px;">
					<canvas data-cgt-chart="<?php echo esc_attr( (string) wp_json_encode( $frama_data ) ); ?>"></canvas>
				</div>
				<table class="widefat striped">
					<thead>
						<tr>
							<th>Participant</th>
							<?php foreach ( $report['slots_summary'] as $sl ) : ?>
								<th><?php echo esc_html( (string) $sl['label'] ); ?></th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $report['matrix'] as $row ) : ?>
							<tr>
								<td><strong><?php echo esc_html( (string) $row['name'] ); ?></strong> <small><?php echo esc_html( (string) $row['syndicat'] ); ?></small></td>
								<?php foreach ( $report['slots_summary'] as $sl ) : ?>
									<?php $v = (string) ( $row['slots'][ (string) $sl['id'] ] ?? 'no' ); ?>
									<td><?php echo 'yes' === $v ? '✓ Oui' : ( 'maybe' === $v ? '~ Si besoin' : '✕ Non' ); ?></td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Onglet 4 : Partager & Diffuser (100 % autonome pour Roundcube, WhatsApp, Shortcode).
	 */
	private static function render_tab_share( array $campaign ): void {
		$counts         = CGT_Sondages_DB::get_campaign_counts( $campaign );
		$direct_url     = CGT_Sondages_Router::get_campaign_url( (string) $campaign['slug'] );
		$shortcode      = sprintf( '[cgt_sondage slug="%s"]', (string) $campaign['slug'] );
		$whatsapp_txt   = CGT_Sondages_Roundcube_HTML::build_whatsapp_text( $campaign, $counts );
		$roundcube_html = CGT_Sondages_Roundcube_HTML::build_campaign_card_html( $campaign, $counts );
		$oneclick_html  = CGT_Sondages_Roundcube_HTML::build_oneclick_poll_html( $campaign );
		?>
		<div class="cgt-admin-grid-2">
			<div class="cgt-admin-panel">
				<h2>Lien direct & Shortcode WordPress</h2>
				<p>
					<strong>URL publique :</strong><br />
					<input type="text" id="cgt-share-url" class="large-text" readonly value="<?php echo esc_attr( $direct_url ); ?>" />
					<button type="button" class="button button-secondary" style="margin-top:6px;" data-cgt-copy-target="cgt-share-url">📋 Copier le lien</button>
					<span class="cgt-copy-feedback"></span>
				</p>
				<p>
					<strong>Shortcode à intégrer dans une page/article :</strong><br />
					<input type="text" id="cgt-share-shortcode" class="regular-text" readonly value="<?php echo esc_attr( $shortcode ); ?>" />
					<button type="button" class="button" data-cgt-copy-target="cgt-share-shortcode">Copier</button>
					<span class="cgt-copy-feedback"></span>
				</p>
			</div>

			<div class="cgt-admin-panel">
				<h2>Message prêt pour WhatsApp / SMS / Nextcloud Talk</h2>
				<textarea id="cgt-share-wa" rows="6" class="large-text" readonly><?php echo esc_textarea( $whatsapp_txt ); ?></textarea>
				<button type="button" class="button button-secondary" style="margin-top:8px;" data-cgt-copy-target="cgt-share-wa">📋 Copier le message WhatsApp / SMS</button>
				<span class="cgt-copy-feedback"></span>
			</div>
		</div>

		<div class="cgt-admin-panel">
			<h2>Bloc HTML prêt pour Roundcube (mode <code>&lt;&gt; Code source</code>)</h2>
			<p class="description">100 % tableaux <code>&lt;table&gt;</code> CSS inline (<code>max-width: 552px</code>), volontairement sans en-tête ni logo UL afin de s'insérer directement dans vos modèles d'e-mails Roundcube existants. Cliquez sur <strong>&lt;&gt; Code source</strong> dans Roundcube et collez le bloc ci-dessous.</p>
			<div class="cgt-admin-grid-2">
				<div>
					<textarea id="cgt-share-roundcube" rows="14" class="cgt-code-textarea" readonly><?php echo esc_textarea( $roundcube_html ); ?></textarea>
					<p style="margin-top:8px;">
						<button type="button" class="button button-primary" data-cgt-copy-target="cgt-share-roundcube">📋 Copier le bloc HTML Roundcube</button>
						<span class="cgt-copy-feedback"></span>
					</p>
				</div>
				<div class="cgt-roundcube-preview">
					<?php echo $roundcube_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</div>
		</div>

		<?php if ( '' !== $oneclick_html ) : ?>
			<div class="cgt-admin-panel">
				<h2>Bloc « Sondage 1-clic » pour Roundcube</h2>
				<p class="description">Chaque choix ci-dessous ouvre directement le sondage avec la réponse pré-sélectionnée (<code>?preselect={index}</code>).</p>
				<div class="cgt-admin-grid-2">
					<div>
						<textarea id="cgt-share-oneclick" rows="12" class="cgt-code-textarea" readonly><?php echo esc_textarea( $oneclick_html ); ?></textarea>
						<p style="margin-top:8px;">
							<button type="button" class="button button-primary" data-cgt-copy-target="cgt-share-oneclick">📋 Copier le bloc Sondage 1-clic</button>
							<span class="cgt-copy-feedback"></span>
						</p>
					</div>
					<div class="cgt-roundcube-preview">
						<?php echo $oneclick_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				</div>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Page Réglages & Mises à jour GitHub (avec bouton vérification manuelle).
	 */
	public static function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès refusé.', 'cgt-wp-sondages' ) );
		}

		$settings = CGT_Sondages_Plugin::get_settings();
		$gh       = CGT_Sondages_GitHub_Updater::get_status();
		$rgpd_url = wp_nonce_url( admin_url( 'admin-post.php?action=cgt_sondages_run_rgpd_now' ), 'cgt_sondages_rgpd_now' );
		?>
		<div class="wrap cgt-sondages-admin">
			<h1><?php esc_html_e( 'Réglages — CGT Sondages & Inscriptions', 'cgt-wp-sondages' ); ?></h1>
			<?php self::render_admin_notices(); ?>

			<div class="cgt-admin-panel">
				<h2>Mises à jour GitHub</h2>
				<p><strong>Dépôt officiel :</strong> <code><?php echo esc_html( (string) $gh['repo_url'] ); ?></code> (branche <code>main</code>)</p>
				<p>
					<strong>Version locale installée :</strong> <code>v<?php echo esc_html( (string) $gh['installed_version'] ); ?></code> &nbsp;|&nbsp;
					<strong>Dernière version détectée sur GitHub :</strong>
					<?php if ( '' !== $gh['remote_version'] ) : ?>
						<code>v<?php echo esc_html( (string) $gh['remote_version'] ); ?></code>
					<?php else : ?>
						<em>Non vérifiée</em>
					<?php endif; ?>
					&nbsp;|&nbsp;
					<strong>État :</strong>
					<?php if ( ! empty( $gh['has_update'] ) ) : ?>
						<span class="cgt-status-pill cgt-status-pill--clos">Mise à jour v<?php echo esc_html( (string) $gh['remote_version'] ); ?> disponible</span>
					<?php else : ?>
						<span class="cgt-status-pill cgt-status-pill--ouvert">À jour</span>
					<?php endif; ?>
				</p>
				<?php if ( (int) $gh['checked_at'] > 0 ) : ?>
					<p class="description">Dernière vérification : <?php echo esc_html( wp_date( 'd/m/Y à H:i:s', (int) $gh['checked_at'] ) ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $gh['error'] ) : ?>
					<div class="notice notice-warning inline"><p><?php echo esc_html( (string) $gh['error'] ); ?></p></div>
				<?php endif; ?>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-top:8px;">
					<input type="hidden" name="action" value="cgt_sondages_check_update" />
					<input type="hidden" name="from" value="settings" />
					<?php wp_nonce_field( 'cgt_sondages_check_update' ); ?>
					<button type="submit" class="button button-secondary">🔄 Vérifier les mises à jour maintenant</button>
				</form>

				<?php if ( ! empty( $gh['has_update'] ) ) : ?>
					<a href="<?php echo esc_url( (string) $gh['upgrade_url'] ); ?>" class="button button-primary" style="margin-top:8px;margin-left:8px;">
						⬆️ Mettre à jour maintenant (v<?php echo esc_html( (string) $gh['remote_version'] ); ?>)
					</a>
				<?php endif; ?>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cgt-admin-panel">
				<input type="hidden" name="action" value="cgt_sondages_save_settings" />
				<?php wp_nonce_field( 'cgt_sondages_save_settings' ); ?>

				<h2>Paramètres E-mail, Sécurité, RGPD & GitHub</h2>
				<table class="form-table">
					<tr>
						<th><label for="s_from_name">Nom d'expéditeur</label></th>
						<td><input id="s_from_name" type="text" name="from_name" class="regular-text" value="<?php echo esc_attr( (string) $settings['from_name'] ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="s_from_email">E-mail expéditeur (From:)</label></th>
						<td><input id="s_from_email" type="email" name="from_email" class="regular-text" value="<?php echo esc_attr( (string) $settings['from_email'] ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="s_reply_to">Répondre à (Reply-To:)</label></th>
						<td><input id="s_reply_to" type="email" name="reply_to" class="regular-text" value="<?php echo esc_attr( (string) $settings['reply_to'] ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="s_logo">URL du logo UL CGT (e-mails & Roundcube)</label></th>
						<td><input id="s_logo" type="url" name="logo_url" class="large-text" value="<?php echo esc_attr( (string) $settings['logo_url'] ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="s_rl">Anti-spam : soumissions max / heure / IP</label></th>
						<td><input id="s_rl" type="number" name="rate_limit_per_hour" min="3" max="200" class="small-text" value="<?php echo (int) $settings['rate_limit_per_hour']; ?>" /></td>
					</tr>
					<tr>
						<th><label for="s_ret">Rétention nominative par défaut (jours)</label></th>
						<td>
							<input id="s_ret" type="number" name="default_retention_days" min="0" max="3650" class="small-text" value="<?php echo (int) $settings['default_retention_days']; ?>" />
							<a href="<?php echo esc_url( $rgpd_url ); ?>" class="button button-small" style="margin-left:10px;">Exécuter l'anonymisation RGPD maintenant</a>
						</td>
					</tr>
					<tr>
						<th><label for="s_gh_token">GitHub Personal Access Token (optionnel)</label></th>
						<td>
							<input id="s_gh_token" type="password" name="github_token" class="regular-text" value="<?php echo esc_attr( (string) $settings['github_token'] ); ?>" autocomplete="new-password" />
							<p class="description">Laissez vide tant que le dépôt GitHub reste public.</p>
						</td>
					</tr>
					<tr>
						<th>Désinstallation</th>
						<td>
							<label><input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( ! empty( $settings['delete_data_on_uninstall'] ) ); ?> /> Supprimer les tables SQL lors de la désinstallation définitive (décoché par défaut pour protéger vos données)</label>
						</td>
					</tr>
				</table>
				<p class="submit"><button type="submit" class="button button-primary">Enregistrer les réglages</button></p>
			</form>
		</div>
		<?php
	}

	/* ======================================================================
	   HANDLERS ADMIN-POST
	   ====================================================================== */

	public static function handle_create_preset(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$preset = isset( $_GET['preset'] ) ? sanitize_key( wp_unslash( $_GET['preset'] ) ) : '';
		check_admin_referer( 'cgt_sondages_preset_' . $preset );

		$id = CGT_Sondages_Presets::create_campaign_from_preset( $preset, get_current_user_id() );
		if ( is_wp_error( $id ) ) {
			wp_safe_redirect( add_query_arg( 'cgt_msg', 'error', admin_url( 'admin.php?page=cgt-sondages' ) ) );
			exit;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=cgt-sondages&action=edit&id=' . (int) $id . '&cgt_msg=preset_created' ) );
		exit;
	}

	public static function handle_save_campaign(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		check_admin_referer( 'cgt_sondages_save_campaign' );

		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'inscription';

		$raw_config  = isset( $_POST['config'] ) && is_array( $_POST['config'] ) ? wp_unslash( $_POST['config'] ) : array();
		$builder_raw = isset( $_POST['builder_json'] ) ? json_decode( (string) wp_unslash( $_POST['builder_json'] ), true ) : array();
		if ( is_array( $builder_raw ) ) {
			$raw_config['referent_extra_fields'] = $builder_raw['referent_extra_fields'] ?? array();
			$raw_config['participant_fields']    = $builder_raw['participant_fields'] ?? array();
			$raw_config['questions']             = $builder_raw['questions'] ?? array();
			$raw_config['date_slots']            = $builder_raw['date_slots'] ?? array();
		}

		// Préserver les cases décochées.
		$raw_config['prevent_duplicate']       = ! empty( $raw_config['prevent_duplicate'] );
		$raw_config['show_public_results']     = ! empty( $raw_config['show_public_results'] );
		$raw_config['show_remaining_seats']    = ! empty( $raw_config['show_remaining_seats'] );
		$raw_config['collect_notes']           = ! empty( $raw_config['collect_notes'] );
		$raw_config['send_confirmation_email'] = ! empty( $raw_config['send_confirmation_email'] );

		$saved = CGT_Sondages_DB::save_campaign(
			array(
				'id'                   => $id,
				'title'                => wp_unslash( $_POST['title'] ?? '' ),
				'slug'                 => wp_unslash( $_POST['slug'] ?? '' ),
				'description'          => wp_unslash( $_POST['description'] ?? '' ),
				'location'             => wp_unslash( $_POST['location'] ?? '' ),
				'event_date_label'     => '',
				'mode'                 => $mode,
				'status'               => wp_unslash( $_POST['status'] ?? 'brouillon' ),
				'visibility'           => wp_unslash( $_POST['visibility'] ?? 'public' ),
				'opens_at'             => wp_unslash( $_POST['opens_at'] ?? '' ),
				'closes_at'            => wp_unslash( $_POST['closes_at'] ?? '' ),
				'max_capacity'         => wp_unslash( $_POST['max_capacity'] ?? '' ),
				'allow_guests'         => ! empty( $_POST['allow_guests'] ) ? 1 : 0,
				'max_guests_per_entry' => absint( $_POST['max_guests_per_entry'] ?? 6 ),
				'guest_name_required'  => ! empty( $_POST['guest_name_required'] ) ? 1 : 0,
				'allow_waitlist'       => ! empty( $_POST['allow_waitlist'] ) ? 1 : 0,
				'allow_self_edit'      => ! empty( $_POST['allow_self_edit'] ) ? 1 : 0,
				'edit_deadline_at'     => wp_unslash( $_POST['edit_deadline_at'] ?? '' ),
				'calendar_event_id'    => absint( $_POST['calendar_event_id'] ?? 0 ),
				'retention_days'       => absint( $_POST['retention_days'] ?? 90 ),
				'config'               => $raw_config,
			)
		);

		if ( is_wp_error( $saved ) ) {
			wp_die( esc_html( $saved->get_error_message() ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=cgt-sondages&action=edit&id=' . (int) $saved . '&cgt_msg=saved' ) );
		exit;
	}

	public static function handle_duplicate_campaign(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'cgt_sondages_dup_' . $id );
		$new_id = CGT_Sondages_DB::duplicate_campaign( $id );
		$target = is_wp_error( $new_id ) ? admin_url( 'admin.php?page=cgt-sondages' ) : admin_url( 'admin.php?page=cgt-sondages&action=edit&id=' . (int) $new_id . '&cgt_msg=saved' );
		wp_safe_redirect( $target );
		exit;
	}

	public static function handle_delete_campaign(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'cgt_sondages_del_' . $id );
		CGT_Sondages_DB::delete_campaign( $id );
		wp_safe_redirect( admin_url( 'admin.php?page=cgt-sondages&cgt_msg=deleted' ) );
		exit;
	}

	public static function handle_manual_submission(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		$cid = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		check_admin_referer( 'cgt_sondages_manual_' . $cid );

		$campaign = CGT_Sondages_DB::get_campaign( $cid );
		if ( null === $campaign ) {
			wp_die( 'Campagne introuvable' );
		}

		$first = sanitize_text_field( (string) wp_unslash( $_POST['first_name'] ?? '' ) );
		$last  = sanitize_text_field( (string) wp_unslash( $_POST['last_name'] ?? '' ) );
		$cnt   = max( 1, min( 15, absint( $_POST['participant_count'] ?? 1 ) ) );
		$parts = array();

		for ( $i = 1; $i <= $cnt; $i++ ) {
			$parts[] = array(
				'participant_index' => $i,
				'participant_label' => 1 === $i ? trim( $first . ' ' . $last ) : sprintf( 'Accompagnant #%d de %s', $i, trim( $first . ' ' . $last ) ),
				'answers'           => array(),
			);
		}

		$res = CGT_Sondages_DB::create_submission_atomic(
			$cid,
			array(
				'status'              => sanitize_key( (string) wp_unslash( $_POST['status'] ?? 'confirme' ) ),
				'referent_first_name' => $first,
				'referent_last_name'  => $last,
				'referent_email'      => sanitize_email( (string) wp_unslash( $_POST['email'] ?? '' ) ),
				'referent_phone'      => sanitize_text_field( (string) wp_unslash( $_POST['phone'] ?? '' ) ),
				'referent_syndicat'   => sanitize_text_field( (string) wp_unslash( $_POST['syndicat'] ?? '' ) ),
				'referent_notes'      => sanitize_textarea_field( (string) wp_unslash( $_POST['notes'] ?? '' ) ),
			),
			$parts,
			true
		);

		if ( ! is_wp_error( $res ) && ! empty( $res['submission']['referent_email'] ) ) {
			CGT_Sondages_Mailer::send_submission_email( $campaign, $res['submission'], $res['participants'], $res['raw_token'], 'created' );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=cgt-sondages&action=participants&id=' . $cid . '&cgt_msg=sub_added' ) );
		exit;
	}

	public static function handle_submission_action(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cid = isset( $_GET['campaign_id'] ) ? absint( $_GET['campaign_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sid = isset( $_GET['submission_id'] ) ? absint( $_GET['submission_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';

		check_admin_referer( 'cgt_sub_act_' . $sid );

		if ( 'confirm' === $do ) {
			$old = CGT_Sondages_DB::get_submission( $sid );
			$res = CGT_Sondages_DB::set_submission_status_atomic( $sid, 'confirme' );
			if ( ! is_wp_error( $res ) && is_array( $old ) && 'liste_attente' === $old['status'] ) {
				$tok = CGT_Sondages_DB::regenerate_edit_token( $sid );
				CGT_Sondages_Mailer::send_submission_email( $res['campaign'], $res['submission'], $res['participants'], $tok, 'promoted' );
			}
		} elseif ( 'cancel' === $do ) {
			$res = CGT_Sondages_DB::cancel_submission( $cid, $sid, true );
			if ( ! is_wp_error( $res ) ) {
				CGT_Sondages_Mailer::send_submission_email( $res['campaign'], $res['submission'], $res['participants'], null, 'cancelled' );
			}
		} elseif ( 'resend' === $do ) {
			$camp  = CGT_Sondages_DB::get_campaign( $cid );
			$sub   = CGT_Sondages_DB::get_submission( $sid );
			$parts = CGT_Sondages_DB::get_participants_by_submission( $sid );
			$tok   = CGT_Sondages_DB::regenerate_edit_token( $sid );
			if ( null !== $camp && null !== $sub ) {
				CGT_Sondages_Mailer::send_submission_email( $camp, $sub, $parts, $tok, 'resend' );
			}
		} elseif ( 'delete' === $do ) {
			CGT_Sondages_DB::delete_submission( $sid );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=cgt-sondages&action=participants&id=' . $cid . '&cgt_msg=sub_updated' ) );
		exit;
	}

	public static function handle_export_csv(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'cgt_sondages_csv_' . $id );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'detailed';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filters = array(
			'status'    => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			'syndicat'  => isset( $_GET['syndicat'] ) ? sanitize_text_field( wp_unslash( $_GET['syndicat'] ) ) : '',
			'date_from' => isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '',
			'date_to'   => isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '',
		);

		if ( 'summary' === $type ) {
			CGT_Sondages_Reports::stream_csv_summary( $id, $filters );
		} else {
			CGT_Sondages_Reports::stream_csv_detailed( $id, $filters );
		}
	}

	public static function handle_print_report(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'cgt_sondages_print_' . $id );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$privacy = isset( $_GET['privacy'] ) ? sanitize_key( wp_unslash( $_GET['privacy'] ) ) : 'summary';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filters = array(
			'status'    => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			'syndicat'  => isset( $_GET['syndicat'] ) ? sanitize_text_field( wp_unslash( $_GET['syndicat'] ) ) : '',
			'date_from' => isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '',
			'date_to'   => isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '',
		);
		CGT_Sondages_Reports::render_print_report( $id, $privacy, $filters );
	}

	public static function handle_print_emargement(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'cgt_sondages_print_' . $id );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sort = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'group';
		CGT_Sondages_Reports::render_print_emargement( $id, $sort );
	}

	public static function handle_save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		check_admin_referer( 'cgt_sondages_save_settings' );

		$settings = array(
			'from_name'                => sanitize_text_field( (string) wp_unslash( $_POST['from_name'] ?? '' ) ),
			'from_email'               => sanitize_email( (string) wp_unslash( $_POST['from_email'] ?? '' ) ),
			'reply_to'                 => sanitize_email( (string) wp_unslash( $_POST['reply_to'] ?? '' ) ),
			'logo_url'                 => esc_url_raw( (string) wp_unslash( $_POST['logo_url'] ?? '' ) ),
			'rate_limit_per_hour'      => max( 3, min( 200, absint( $_POST['rate_limit_per_hour'] ?? 15 ) ) ),
			'default_retention_days'   => max( 0, min( 3650, absint( $_POST['default_retention_days'] ?? 90 ) ) ),
			'github_token'             => sanitize_text_field( (string) wp_unslash( $_POST['github_token'] ?? '' ) ),
			'delete_data_on_uninstall' => ! empty( $_POST['delete_data_on_uninstall'] ),
		);

		update_option( CGT_Sondages_Plugin::OPTION_SETTINGS, $settings, false );
		wp_safe_redirect( admin_url( 'admin.php?page=cgt-sondages-settings&cgt_msg=settings_saved' ) );
		exit;
	}

	public static function handle_run_rgpd_now(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		check_admin_referer( 'cgt_sondages_rgpd_now' );
		$res   = CGT_Sondages_DB::anonymize_expired_campaigns();
		$count = array_sum( $res );
		wp_safe_redirect( admin_url( 'admin.php?page=cgt-sondages-settings&cgt_msg=rgpd_done&rgpd_count=' . (int) $count ) );
		exit;
	}

	private static function render_admin_notices(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['cgt_sondages_update_checked'] ) ) {
			$gh = CGT_Sondages_GitHub_Updater::get_status();
			if ( '' !== $gh['error'] ) {
				echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( (string) $gh['error'] ) . '</p></div>';
			} elseif ( ! empty( $gh['has_update'] ) ) {
				echo '<div class="notice notice-info is-dismissible"><p><strong>Mise à jour disponible :</strong> <code>v' . esc_html( (string) $gh['remote_version'] ) . '</code>. <a href="' . esc_url( (string) $gh['upgrade_url'] ) . '" class="button button-primary">Mettre à jour maintenant</a></p></div>';
			} else {
				echo '<div class="notice notice-success is-dismissible"><p>Extension à jour (<code>v' . esc_html( (string) $gh['installed_version'] ) . '</code>).</p></div>';
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['cgt_msg'] ) ? sanitize_key( wp_unslash( $_GET['cgt_msg'] ) ) : '';
		if ( '' === $msg ) {
			return;
		}

		$map = array(
			'preset_created' => 'Campagne créée depuis le modèle ! Personnalisez-la ci-dessous puis passez son statut sur « Ouvert ».',
			'saved'          => 'Campagne enregistrée.',
			'deleted'        => 'Campagne supprimée.',
			'sub_added'      => 'Participant ajouté manuellement.',
			'sub_updated'    => 'Statut / action appliqué au participant.',
			'settings_saved' => 'Réglages enregistrés.',
			'rgpd_done'      => 'Anonymisation RGPD exécutée (' . ( isset( $_GET['rgpd_count'] ) ? absint( $_GET['rgpd_count'] ) : 0 ) . ' soumission(s) anonymisée(s)).',
		);

		if ( isset( $map[ $msg ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $map[ $msg ] ) . '</p></div>';
		}
	}

	private static function to_datetime_local( ?string $mysql_dt ): string {
		if ( null === $mysql_dt || '' === $mysql_dt ) {
			return '';
		}
		return substr( str_replace( ' ', 'T', $mysql_dt ), 0, 16 );
	}
}
