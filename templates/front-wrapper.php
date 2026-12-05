<?php
/**
 * Gabarit dédié de la page `/repondre/{slug}/`, intégré proprement dans `cgt-wp-theme`
 * avec fil d'Ariane, en-tête et conteneur centré `max-width: 860px`.
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$campaign = CGT_Sondages_Router::get_current_campaign();
if ( null === $campaign ) {
	return;
}

$mode_badge = match ( $campaign['mode'] ) {
	'sondage' => __( 'Consultation / Sondage', 'cgt-wp-sondages' ),
	'dates'   => __( 'Sondage de dates', 'cgt-wp-sondages' ),
	default   => __( 'Inscription', 'cgt-wp-sondages' ),
};

get_header();
?>
<section class="cgt-page-hero cgt-sondages-hero">
	<div class="cgt-container cgt-sondages-wrap">
		<nav class="cgt-breadcrumb" aria-label="<?php esc_attr_e( 'Fil d\'Ariane', 'cgt-wp-sondages' ); ?>">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Accueil', 'cgt-wp-sondages' ); ?></a>
			<span aria-hidden="true">/</span>
			<span><?php echo esc_html( $mode_badge ); ?></span>
			<span aria-hidden="true">/</span>
			<span aria-current="page"><?php echo esc_html( (string) $campaign['title'] ); ?></span>
		</nav>

		<div class="cgt-sondages-hero__badges">
			<span class="cgt-badge cgt-badge--red"><?php echo esc_html( $mode_badge ); ?></span>
			<?php if ( 'lien_prive' === $campaign['visibility'] ) : ?>
				<span class="cgt-badge cgt-badge--dark"><?php esc_html_e( 'Lien privé', 'cgt-wp-sondages' ); ?></span>
			<?php endif; ?>
		</div>

		<h1 class="cgt-page-hero__title"><?php echo esc_html( (string) $campaign['title'] ); ?></h1>
	</div>
</section>

<section class="cgt-article-wrap cgt-sondages-page">
	<div class="cgt-container cgt-sondages-wrap">
		<?php
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo CGT_Sondages_Shortcodes::render_campaign_html(
			$campaign,
			array(
				'show_title' => false,
				'in_wrapper' => true,
			)
		);
		?>
	</div>
</section>
<?php
get_footer();
