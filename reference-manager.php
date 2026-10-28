<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

( static function () {
	$dir  = __DIR__;
	$real = $dir . '/citation-reference-manager.php';
	if ( ! file_exists( $real ) ) {
		return;
	}

	$folder = basename( $dir );
	$old    = $folder . '/' . basename( __FILE__ );
	$new    = $folder . '/citation-reference-manager.php';
	if ( $old === $new ) {
		return;
	}

	$active = get_option( 'active_plugins' );
	if ( is_array( $active ) ) {
		$index = array_search( $old, $active, true );
		if ( false !== $index ) {
			if ( in_array( $new, $active, true ) ) {
				unset( $active[ $index ] );

			} else {
				$active[ $index ] = $new;
			}
			update_option( 'active_plugins', array_values( $active ) );
		}
	}

	if ( is_multisite() ) {
		$network = get_site_option( 'active_sitewide_plugins' );
		if ( is_array( $network ) && isset( $network[ $old ] ) ) {
			if ( ! isset( $network[ $new ] ) ) {
				$network[ $new ] = $network[ $old ];
			}
			unset( $network[ $old ] );
			update_site_option( 'active_sitewide_plugins', $network );
		}
	}
} )();

require_once __DIR__ . '/citation-reference-manager.php';
