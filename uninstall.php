<?php
/**
 * Opruimen bij verwijderen van de plugin.
 *
 * @package NPO_Top2000
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

delete_option( 'npo_top2000_settings' );
delete_option( 'npo_top2000_stale_tracks' );
delete_option( 'npo_top2000_stale_broadcasts' );
delete_option( 'npo_top2000_played' );
delete_option( 'npo_top2000_last_contact' );
delete_option( 'npo_top2000_dbversie' );

delete_transient( 'npo_top2000_tracks' );
delete_transient( 'npo_top2000_broadcasts' );

wp_unschedule_event( wp_next_scheduled( 'npo_top2000_warm' ), 'npo_top2000_warm' );
wp_clear_scheduled_hook( 'npo_top2000_warm' );

$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'npo_top2000_entries' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

delete_metadata( 'user', 0, 'npo_top2000_favorites', '', true );
delete_metadata( 'user', 0, 'npo_top2000_votes', '', true );
delete_metadata( 'user', 0, 'npo_top2000_starred', '', true );
