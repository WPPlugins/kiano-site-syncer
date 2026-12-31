<?php
/**
 * Plugin Name:       Kiano Site Syncer
 * Description:       One-way, event-driven content synchronization from a Source WordPress site to an independent Destination mirror.
 * Version:           1.1.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Kian Rasoulian
 * Author URI:        https://github.com/kianrasoulian
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kiano-site-syncer
 *
 * @package KianoSiteSyncer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KIANO_SITE_SYNCER_VERSION', '1.1.1' );
define( 'KIANO_SITE_SYNCER_DB_VERSION', 2 );
define( 'KIANO_SITE_SYNCER_PROTOCOL', 'KIANOSITESYNCER1' );
define( 'KIANO_SITE_SYNCER_FILE', __FILE__ );
define( 'KIANO_SITE_SYNCER_DIR', plugin_dir_path( __FILE__ ) );
define( 'KIANO_SITE_SYNCER_URL', plugin_dir_url( __FILE__ ) );

require_once KIANO_SITE_SYNCER_DIR . 'includes/class-autoloader.php';
\KianoSiteSyncer\Autoloader::register();

register_activation_hook( __FILE__, array( '\KianoSiteSyncer\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\KianoSiteSyncer\Installer', 'deactivate' ) );

\KianoSiteSyncer\Plugin::instance()->boot();
