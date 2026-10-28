<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CiteKit_Glossary_SEO {
	private static ?self $instance = null;

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'document_title_parts', [ $this, 'title_parts' ], 20 );
		add_filter( 'get_canonical_url', [ $this, 'core_canonical' ], 20, 2 );
		add_action( 'wp_head', [ $this, 'meta_description' ], 1 );

		add_filter( 'wpseo_title', [ $this, 'full_title' ], 20 );
		add_filter( 'wpseo_opengraph_title', [ $this, 'full_title' ], 20 );
		add_filter( 'wpseo_metadesc', [ $this, 'description' ], 20 );
		add_filter( 'wpseo_opengraph_desc', [ $this, 'description' ], 20 );
		add_filter( 'wpseo_canonical', [ $this, 'canonical' ], 20 );
		add_filter( 'wpseo_opengraph_url', [ $this, 'canonical' ], 20 );

		add_filter( 'rank_math/frontend/title', [ $this, 'full_title' ], 20 );
		add_filter( 'rank_math/frontend/description', [ $this, 'description' ], 20 );
		add_filter( 'rank_math/frontend/canonical', [ $this, 'canonical' ], 20 );
		add_filter( 'rank_math/opengraph/url', [ $this, 'canonical' ], 20 );

		add_action( 'init', [ $this, 'core_sitemap' ], 30 );
		add_action( 'init', [ $this, 'yoast_sitemap' ], 30 );
		add_filter( 'wpseo_sitemap_index', [ $this, 'yoast_sitemap_index' ] );
		add_filter( 'rank_math/sitemap/providers', [ $this, 'rankmath_provider' ] );
	}

	private static function term_title(): string {
		$c     = CiteKit_Glossary_Pages::current();
		$title = (string) apply_filters( 'citekit_glossary_term_seo_title', '', $c['term'], $c['set'] );
		return '' !== $title ? $title : $c['term']['term'] . ' – ' . $c['set']['name'];
	}

	private static function term_description(): string {
		$c    = CiteKit_Glossary_Pages::current();
		$desc = (string) apply_filters( 'citekit_glossary_term_seo_description', '', $c['term'], $c['set'] );
		return CiteKit_Glossary_Pages::summary( '' !== $desc ? $desc : $c['term']['definition'] );
	}

	private static function term_canonical(): string {
		$c = CiteKit_Glossary_Pages::current();
		return CiteKit_Glossary_Pages::term_url( $c['term'], $c['set'] );
	}

	public function title_parts( $parts ) {
		if ( ! CiteKit_Glossary_Pages::current() ) {
			return $parts;
		}
		$parts['title'] = self::term_title();
		unset( $parts['page'] );
		return $parts;
	}

	public function full_title( $title ) {
		if ( ! CiteKit_Glossary_Pages::current() ) {
			return $title;
		}
		return self::term_title() . ' – ' . get_bloginfo( 'name', 'display' );
	}

	public function description( $desc ) {
		return CiteKit_Glossary_Pages::current() ? self::term_description() : $desc;
	}

	public function canonical( $url ) {
		return CiteKit_Glossary_Pages::current() ? self::term_canonical() : $url;
	}

	public function core_canonical( $url, $post = null ) {
		$c = CiteKit_Glossary_Pages::current();
		if ( ! $c || ! $post || (int) $post->ID !== (int) $c['set']['page_id'] ) {
			return $url;
		}
		return self::term_canonical();
	}

	public function meta_description(): void {
		if ( ! CiteKit_Glossary_Pages::current() || defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) ) {
			return;
		}
		echo '<meta name="description" content="' . esc_attr( self::term_description() ) . '" />' . "\n";
	}

	public static function term_urls(): array {
		$glossary = CiteKit_Glossary::instance();
		$out      = [];
		foreach ( $glossary->licensed_sets() as $set ) {
			if ( ! CiteKit_Glossary_Pages::has_term_pages( $set ) ) {
				continue;
			}
			foreach ( $glossary->get_all( 'term', $set['id'] ) as $t ) {
				$out[] = [
					'loc' => CiteKit_Glossary_Pages::term_url( $t, $set ),
					'mod' => $t['updated_at'] ? (string) get_gmt_from_date( $t['updated_at'], 'c' ) : '',
				];
			}
		}
		return $out;
	}

	public function core_sitemap(): void {
		if ( ! function_exists( 'wp_register_sitemap_provider' ) || ! class_exists( 'WP_Sitemaps_Provider' ) ) {
			return;
		}
		require_once __DIR__ . '/class-citekit-glossary-sitemap.php';
		wp_register_sitemap_provider( 'glossaryterms', new CiteKit_Glossary_Sitemap() );
	}

	public function yoast_sitemap(): void {
		global $wpseo_sitemaps;
		if ( ! is_object( $wpseo_sitemaps ) || ! method_exists( $wpseo_sitemaps, 'register_sitemap' ) ) {
			return;
		}
		$wpseo_sitemaps->register_sitemap( 'glossary-terms', [ $this, 'yoast_render' ] );
	}

	public function yoast_render(): void {
		global $wpseo_sitemaps;
		$xml = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( self::term_urls() as $u ) {
			$xml .= "\t<url>\n\t\t<loc>" . esc_url( $u['loc'] ) . "</loc>\n";
			if ( $u['mod'] ) {
				$xml .= "\t\t<lastmod>" . esc_html( $u['mod'] ) . "</lastmod>\n";
			}
			$xml .= "\t</url>\n";
		}
		$wpseo_sitemaps->set_sitemap( $xml . '</urlset>' );
	}

	public function yoast_sitemap_index( $index ) {
		$urls = self::term_urls();
		if ( ! $urls ) {
			return $index;
		}
		$mods = array_filter( wp_list_pluck( $urls, 'mod' ) );
		rsort( $mods );
		$index .= "<sitemap>\n<loc>" . esc_url( home_url( '/glossary-terms-sitemap.xml' ) ) . "</loc>\n";
		if ( $mods ) {
			$index .= '<lastmod>' . esc_html( $mods[0] ) . "</lastmod>\n";
		}
		return $index . "</sitemap>\n";
	}

	public function rankmath_provider( $providers ) {
		if ( ! interface_exists( 'RankMath\\Sitemap\\Providers\\Provider' ) ) {
			return $providers;
		}
		require_once __DIR__ . '/class-citekit-glossary-sitemap-rankmath.php';
		$providers['glossary-terms'] = new CiteKit_Glossary_Sitemap_RankMath();
		return $providers;
	}
}
