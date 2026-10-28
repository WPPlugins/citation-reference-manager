<?php
/**
 * CiteKit — legacy main-file compatibility shim.
 *
 * INTENTIONALLY HEADERLESS. Do not add a plugin header to this file: a header
 * would make WordPress list it as a second, separate plugin.
 *
 * The plugin's main file is citation-reference-manager.php — that is what the
 * WordPress.org repository and the Freemius builds ship, and what current
 * installs have recorded. Releases before the Freemius migration used
 * reference-manager.php instead, so long-dormant sites still have this in their
 * active_plugins option:
 *
 *     citation-reference-manager/reference-manager.php
 *
 * Those sites still ask WordPress to load *this* filename. If nothing existed
 * here, WordPress would find no file to load and silently drop CiteKit from the
 * active plugin list — the plugin would look deactivated, and every [cite],
 * [bibliography], footnote and tooltip on the site would stop rendering until
 * someone reactivated it by hand.
 *
 * So this file stays. On an affected site it:
 *
 *   1. rewrites the active_plugins entry to citation-reference-manager.php
 *      (and the network-activated equivalent on multisite), then
 *   2. loads the real main file immediately, so CiteKit keeps running on this
 *      very request rather than after a reload.
 *
 * From the next request onward WordPress loads citation-reference-manager.php
 * directly and this shim is never touched again. The transition is invisible:
 * nothing deactivates, nothing needs reactivating, no second plugin appears.
 *
 * KEEP THIS FILE INDEFINITELY. A site that has not updated since the old naming
 * still has the old path in its database; this shim is what catches it whenever
 * that update finally happens, however many years later. Deleting it would
 * deactivate exactly those sites.
 *
 * Note: a site that was already deactivated by an earlier update cannot be
 * recovered from here — no CiteKit file runs on it — and must be reactivated
 * manually. This also only helps sites whose plugin folder is still
 * citation-reference-manager; a different folder is a different plugin to
 * WordPress.
 *
 * @package CiteKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Migrate the stored plugin path. Scoped in a closure so no variables leak into
 * the global namespace the real main file runs in.
 */
( static function () {
	$dir  = __DIR__;
	$real = $dir . '/citation-reference-manager.php';
	if ( ! file_exists( $real ) ) {
		return;
	}

	// Derive the folder from disk: the plugin directory may have been renamed.
	$folder = basename( $dir );
	$old    = $folder . '/' . basename( __FILE__ );
	$new    = $folder . '/citation-reference-manager.php';
	if ( $old === $new ) {
		return;
	}

	// Single site.
	$active = get_option( 'active_plugins' );
	if ( is_array( $active ) ) {
		$index = array_search( $old, $active, true );
		if ( false !== $index ) {
			if ( in_array( $new, $active, true ) ) {
				unset( $active[ $index ] );          // both listed: drop the stale one
			} else {
				$active[ $index ] = $new;
			}
			update_option( 'active_plugins', array_values( $active ) );
		}
	}

	// Network-activated on multisite: keyed by plugin path, value is a timestamp.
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

/*
 * Load the real plugin at global scope, so its bootstrap behaves exactly as it
 * does when WordPress includes it directly. require_once means no double-load
 * if WordPress happens to load both paths in one request.
 */
require_once __DIR__ . '/citation-reference-manager.php';
