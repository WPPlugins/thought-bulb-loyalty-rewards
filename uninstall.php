<?php
/**
 * Uninstall: only removes data when the merchant opted in
 * (Settings → Data → "Delete all data on uninstall").
 *
 * Points, store credit and gift card balances are money owed to customers,
 * so nothing is deleted by default.
 *
 * @package TBLR
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$tblr_settings = get_option( 'tblr_settings', array() );
if ( ! is_array( $tblr_settings ) || empty( $tblr_settings['delete_on_uninstall'] ) || 'yes' !== $tblr_settings['delete_on_uninstall'] ) {
	return;
}

global $wpdb;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables and options on uninstall.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'tblr_ledger' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'tblr_gift_cards' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'tblr_accounts' ) );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'tblr_' ) . '%' ) );
// phpcs:enable
delete_metadata( 'user', 0, 'tblr_dismissed', '', true );

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'tblr' );
}
