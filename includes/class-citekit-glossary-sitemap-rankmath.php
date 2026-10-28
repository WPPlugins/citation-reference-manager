<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CiteKit_Glossary_Sitemap_RankMath implements \RankMath\Sitemap\Providers\Provider {
	public function handles_type( $type ) {
		return 'glossary-terms' === $type;
	}

	public function get_index_links( $max_entries ) {
		$urls = CiteKit_Glossary_SEO::term_urls();
		if ( ! $urls ) {
			return [];
		}
		$pages = (int) ceil( count( $urls ) / max( 1, (int) $max_entries ) );
		$mods  = array_filter( wp_list_pluck( $urls, 'mod' ) );
		rsort( $mods );
		$links = [];
		for ( $i = 1; $i <= $pages; $i++ ) {
			$links[] = [
				'loc'     => home_url( '/glossary-terms-sitemap' . ( $i > 1 ? $i : '' ) . '.xml' ),
				'lastmod' => $mods ? $mods[0] : '',
			];
		}
		return $links;
	}

	public function get_sitemap_links( $type, $max_entries, $current_page ) {
		$per   = max( 1, (int) $max_entries );
		$slice = array_slice( CiteKit_Glossary_SEO::term_urls(), max( 0, ( (int) $current_page - 1 ) * $per ), $per );
		$out   = [];
		foreach ( $slice as $u ) {
			$out[] = [ 'loc' => $u['loc'], 'mod' => $u['mod'] ];
		}
		return $out;
	}
}
