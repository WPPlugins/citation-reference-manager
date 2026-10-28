<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CiteKit_Glossary_Sitemap extends WP_Sitemaps_Provider {
	public function __construct() {
		$this->name        = 'glossaryterms';
		$this->object_type = 'glossaryterm';
	}

	public function get_url_list( $page_num, $object_subtype = '' ) {
		$per   = (int) wp_sitemaps_get_max_urls( $this->object_type );
		$slice = array_slice( CiteKit_Glossary_SEO::term_urls(), max( 0, ( (int) $page_num - 1 ) * $per ), $per );
		$out   = [];
		foreach ( $slice as $u ) {
			$item = [ 'loc' => $u['loc'] ];
			if ( $u['mod'] ) {
				$item['lastmod'] = $u['mod'];
			}
			$out[] = $item;
		}
		return $out;
	}

	public function get_max_num_pages( $object_subtype = '' ) {
		$per = max( 1, (int) wp_sitemaps_get_max_urls( $this->object_type ) );
		return (int) ceil( count( CiteKit_Glossary_SEO::term_urls() ) / $per );
	}
}
