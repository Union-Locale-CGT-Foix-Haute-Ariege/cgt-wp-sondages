<?php
/**
 * Désinstallation propre de l'extension cgt-wp-sondages.
 *
 * Par défaut, toutes les tables SQL, campagnes, inscriptions, réponses et réglages
 * sont strictement préservés. La suppression complète n'est exécutée que si
 * l'option explicite `delete_data_on_uninstall` est activée dans les réglages.
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$cgt_sondages_settings = get_option( 'cgt_sondages_settings', array() );
$cgt_sondages_purge    = is_array( $cgt_sondages_settings ) && ! empty( $cgt_sondages_settings['delete_data_on_uninstall'] );

wp_clear_scheduled_hook( 'cgt_sondages_daily_rgpd_anonymize' );

delete_transient( 'cgt_sondages_github_update_check' );
delete_transient( 'cgt_sondages_github_update_error' );
delete_transient( 'cgt_sondages_github_readme_html' );
delete_option( 'cgt_sondages_github_last_check' );

if ( ! $cgt_sondages_purge ) {
	return;
}

global $wpdb;

$cgt_sondages_tables = array(
	$wpdb->prefix . 'cgt_sondages_participants',
	$wpdb->prefix . 'cgt_sondages_submissions',
	$wpdb->prefix . 'cgt_sondages_campaigns',
);

foreach ( $cgt_sondages_tables as $cgt_sondages_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS `{$cgt_sondages_table}`" );
}

$cgt_sondages_options = array(
	'cgt_sondages_settings',
	'cgt_sondages_db_version',
);

foreach ( $cgt_sondages_options as $cgt_sondages_option ) {
	delete_option( $cgt_sondages_option );
}
