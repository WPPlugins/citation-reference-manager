<?php
/**
 * CiteKit – Uninstall
 *
 * The citations table is only dropped if "Delete all citation data on uninstall"
 * is enabled in Settings > CiteKit. Defaults to OFF so data survives reinstalls.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }

global $wpdb;

if ( get_option( 'citekit_delete_on_uninstall' ) === '1' ) {
	$table = $wpdb->prefix . 'citekit_citations';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
}

delete_option( 'citekit_db_version' );
delete_option( 'citekit_bib_style' );
delete_option( 'citekit_bib_title' );
delete_option( 'citekit_delete_on_uninstall' );
