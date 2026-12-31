<?php
/**
 * One-time copy of the data stored by this plugin under its previous name
 * ("Site Syncer", folder site-syncer, prefix site_syncer_).
 *
 * The old data is copied, never moved or deleted, so the old plugin can still
 * be reactivated if needed.
 *
 * @package KianoSiteSyncer
 */

namespace KianoSiteSyncer;

defined( 'ABSPATH' ) || exit;

/**
 * Legacy migration.
 */
final class LegacyMigration {

	const DONE        = 'kiano_site_syncer_legacy_migrated';
	const OLD_PREFIX  = 'site_syncer_';
	const OLD_META    = '_site_syncer_';
	const OLD_PLUGIN  = 'site-syncer/site-syncer.php';
	const OLD_CONSTS  = array( 'SITE_SYNCER_ROLE', 'SITE_SYNCER_SHARED_SECRET', 'SITE_SYNCER_DESTINATION_URL' );

	/**
	 * Copy tables, options and meta of the old plugin. Runs once, on activation.
	 * Tables must already exist (Installer::install()).
	 */
	public static function run() {
		if ( get_option( self::DONE ) ) {
			return;
		}
		global $wpdb;
		$done = array();

		// Stop the old copy first, so it does not capture or send while data is copied.
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active( self::OLD_PLUGIN ) ) {
			deactivate_plugins( self::OLD_PLUGIN );
			$done[] = 'old plugin deactivated';
		}

		// Tables: copy rows into the new, still empty tables.
		foreach ( array_keys( Installer::tables() ) as $name ) {
			$old = $wpdb->prefix . self::OLD_PREFIX . $name;
			$new = Installer::table( $name );
			if ( $old !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				continue;
			}
			if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $new ) ) > 0 ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				continue;
			}
			$cols = array_values( array_intersect( $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $new ) ), $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $old ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( ! $cols ) {
				continue;
			}
			// One %i placeholder per column name, the same list for INSERT and SELECT.
			$placeholders = implode( ', ', array_fill( 0, count( $cols ), '%i' ) );
			$rows         = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One placeholder per list item, values passed below.
					"INSERT INTO %i ( $placeholders ) SELECT $placeholders FROM %i", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					...array_merge( array( $new ), $cols, $cols, array( $old ) )
				)
			);
			if ( false === $rows ) {
				Logger::error( 'migration', sprintf( 'Could not copy the old table %s.', $old ) );
				continue;
			}
			$done[] = sprintf( '%s: %d rows', $name, $rows );
		}

		// Options: settings, site UUID, shared secret, schedule state. The run lock is not copied.
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( self::OLD_PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$count = 0;
		foreach ( $names as $old_name ) {
			if ( in_array( $old_name, array( self::OLD_PREFIX . 'dispatch_lock', self::OLD_PREFIX . 'secret' ), true ) ) {
				continue;
			}
			$new_name = 'kiano_' . $old_name;
			if ( false !== get_option( $new_name ) ) {
				continue;
			}
			$autoload = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT autoload FROM %i WHERE option_name = %s', $wpdb->options, $old_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			add_option( $new_name, get_option( $old_name ), '', in_array( $autoload, array( 'yes', 'on', 'auto', 'auto-on' ), true ) );
			++$count;
		}
		if ( $count ) {
			$done[] = sprintf( '%d options', $count );
		}
		if ( self::migrate_secret() ) {
			$done[] = 'shared secret';
		}

		// Meta that links Destination content to its Source item.
		$meta = array(
			'post_id'    => $wpdb->postmeta,
			'term_id'    => $wpdb->termmeta,
			'comment_id' => $wpdb->commentmeta,
		);
		foreach ( $meta as $col => $table ) {
			$rows = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"INSERT INTO %i ( %i, meta_key, meta_value ) SELECT m.%i, CONCAT( '_kiano', m.meta_key ), m.meta_value FROM %i m WHERE m.meta_key LIKE %s AND NOT EXISTS ( SELECT 1 FROM %i x WHERE x.%i = m.%i AND x.meta_key = CONCAT( '_kiano', m.meta_key ) )",
					$table,
					$col,
					$col,
					$table,
					$wpdb->esc_like( self::OLD_META ) . '%',
					$table,
					$col,
					$col
				)
			);
			if ( $rows ) {
				$done[] = sprintf( '%s meta: %d rows', str_replace( '_id', '', $col ), $rows );
			}
		}

		if ( $done ) {
			wp_cache_flush();
			Settings::flush();
			Logger::info( 'migration', 'Copied data from the previous plugin name (Site Syncer): ' . implode( ', ', $done ) . '.' );
		}
		foreach ( self::OLD_CONSTS as $const ) {
			if ( defined( $const ) && ! defined( 'KIANO_' . $const ) ) {
				Logger::warning( 'migration', sprintf( 'wp-config.php defines %1$s. Rename it to KIANO_%1$s, the old name is no longer read.', $const ) );
			}
		}
		update_option( self::DONE, time(), false );
	}

	/**
	 * The old secret is encrypted with a key that includes the old plugin name:
	 * decrypt it with that key and store it again with the current one.
	 *
	 * @return bool True when the secret was converted.
	 */
	private static function migrate_secret() {
		$old = (string) get_option( self::OLD_PREFIX . 'secret', '' );
		if ( '' === $old ) {
			return false;
		}
		$current = (string) get_option( Settings::SECRET, '' );
		if ( '' !== $current && '' !== Crypto::decrypt( $current ) ) {
			return false;
		}
		$plain = Crypto::decrypt( $old, Crypto::LEGACY_CONTEXT );
		if ( '' === $plain ) {
			Logger::warning( 'migration', 'The shared secret of the old plugin could not be read. Enter the shared secret again on this site.' );
			return false;
		}
		Settings::set_secret( $plain );
		return true;
	}
}
