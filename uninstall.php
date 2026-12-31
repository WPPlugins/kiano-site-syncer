<?php
/**
 * Uninstall: removes plugin tables and options only when the administrator
 * enabled "Delete data on uninstall". Content and media are never removed.
 *
 * @package KianoSiteSyncer
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$kiano_site_syncer_settings = get_option( 'kiano_site_syncer_settings', array() );
if ( empty( $kiano_site_syncer_settings['delete_on_uninstall'] ) ) {
	return;
}

define( 'KIANO_SITE_SYNCER_DIR', plugin_dir_path( __FILE__ ) );
require_once KIANO_SITE_SYNCER_DIR . 'includes/class-autoloader.php';
\KianoSiteSyncer\Autoloader::register();
\KianoSiteSyncer\Scheduler::unschedule_all();
\KianoSiteSyncer\Installer::uninstall();
