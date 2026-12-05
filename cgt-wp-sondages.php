<?php
/**
 * Plugin Name:       CGT Foix Haute-Ariège — Sondages & Inscriptions
 * Plugin URI:        https://github.com/Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages
 * Update URI:        https://github.com/Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages
 * Description:       Plateforme autonome d'inscriptions (1 Référent + N Proches), sondages syndicaux (compatibles 1-clic mail), sondages de dates façon Framadate, rapports imprimables A4, exports CSV et diffusion Roundcube pour l'Union Locale CGT Foix Haute-Ariège.
 * Version:           1.0.1
 * Requires at least: 6.4
 * Tested up to:      6.9
 * Requires PHP:      8.3
 * Author:            Union Locale CGT Foix Haute-Ariège
 * Author URI:        https://cgt-fha.fr/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cgt-wp-sondages
 * Domain Path:       /languages
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CGT_SONDAGES_VERSION', '1.0.1' );
define( 'CGT_SONDAGES_DB_VERSION', '1.0.0' );
define( 'CGT_SONDAGES_FILE', __FILE__ );
define( 'CGT_SONDAGES_PATH', plugin_dir_path( __FILE__ ) );
define( 'CGT_SONDAGES_URL', plugin_dir_url( __FILE__ ) );
define( 'CGT_SONDAGES_BASENAME', plugin_basename( __FILE__ ) );

require_once CGT_SONDAGES_PATH . 'includes/class-cgt-sondages-db.php';
require_once CGT_SONDAGES_PATH . 'includes/class-cgt-sondages-presets.php';
require_once CGT_SONDAGES_PATH . 'includes/class-cgt-sondages-router.php';
require_once CGT_SONDAGES_PATH . 'includes/class-cgt-sondages-shortcodes.php';
require_once CGT_SONDAGES_PATH . 'includes/class-cgt-sondages-mailer.php';
require_once CGT_SONDAGES_PATH . 'includes/class-cgt-sondages-roundcube-html.php';
require_once CGT_SONDAGES_PATH . 'includes/class-cgt-sondages-reports.php';
require_once CGT_SONDAGES_PATH . 'includes/class-cgt-sondages-rest-api.php';
require_once CGT_SONDAGES_PATH . 'includes/class-cgt-sondages-calendar-bridge.php';
require_once CGT_SONDAGES_PATH . 'includes/class-cgt-sondages-github-updater.php';
require_once CGT_SONDAGES_PATH . 'includes/class-cgt-sondages-plugin.php';

if ( is_admin() ) {
	require_once CGT_SONDAGES_PATH . 'includes/class-cgt-sondages-admin.php';
}

register_activation_hook( __FILE__, array( CGT_Sondages_Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( CGT_Sondages_Plugin::class, 'deactivate' ) );

/**
 * Initialise l'extension après chargement des plugins WordPress.
 */
function cgt_sondages_boot(): void {
	CGT_Sondages_Plugin::instance()->init();
}
add_action( 'plugins_loaded', 'cgt_sondages_boot' );
