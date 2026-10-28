<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CiteKit_Glossary_Pages {
	const QV = 'citekit_term';

	private static ?self $instance = null;

	private static ?array $current = null;

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', [ $this, 'add_rules' ], 20 );
		add_action( 'wp_loaded', [ $this, 'maybe_flush' ] );
		add_filter( 'query_vars', [ $this, 'query_vars' ] );
		add_filter( 'request', [ $this, 'request' ] );
		add_action( 'wp', [ $this, 'resolve' ], 1 );
		add_filter( 'redirect_canonical', [ $this, 'no_canonical_redirect' ] );
		add_filter( 'the_content', [ $this, 'swap_content' ], 1000 );
		add_filter( 'the_title', [ $this, 'swap_title' ], 10, 2 );
		add_filter( 'body_class', [ $this, 'body_class' ] );
	}

	public static function current(): ?array {
		return self::$current;
	}

	public static function glossary_url( array $set ): string {
		if ( $set['page_id'] <= 0 || 'publish' !== get_post_status( $set['page_id'] ) ) {
			return '';
		}
		return (string) get_permalink( $set['page_id'] );
	}

	public static function has_term_pages( array $set ): bool {
		return 'page' === $set['link_mode']
			&& '' !== self::glossary_url( $set )
			&& (int) get_option( 'page_on_front' ) !== $set['page_id'];
	}

	public static function term_url( array $term, array $set ): string {
		$base = self::glossary_url( $set );
		if ( '' === $base ) {
			return '';
		}
		if ( self::has_term_pages( $set ) ) {
			if ( get_option( 'permalink_structure' ) ) {
				return trailingslashit( $base ) . rawurlencode( $term['slug'] ) . '/';
			}
			return add_query_arg( self::QV, rawurlencode( $term['slug'] ), $base );
		}
		return $base . '#' . rawurlencode( $term['slug'] );
	}

	public function query_vars( array $vars ): array {
		$vars[] = self::QV;
		return $vars;
	}

	private static function page_mode_paths(): array {
		$out = [];
		foreach ( CiteKit_Glossary::instance()->licensed_sets() as $set ) {
			if ( ! self::has_term_pages( $set ) ) {
				continue;
			}
			$path = trim( (string) get_page_uri( $set['page_id'] ), '/' );
			if ( '' !== $path ) {
				$out[ $set['id'] ] = [ $set['page_id'], $path ];
			}
		}
		return $out;
	}

	public function add_rules(): void {
		foreach ( self::page_mode_paths() as $info ) {
			list( $page_id, $path ) = $info;
			add_rewrite_rule(
				'^' . preg_quote( $path, '#' ) . '/([^/]+)/?$',
				'index.php?page_id=' . (int) $page_id . '&' . self::QV . '=$matches[1]',
				'top'
			);
		}
	}

	public function maybe_flush(): void {
		$sig = md5( (string) wp_json_encode( self::page_mode_paths() ) );
		if ( get_option( 'citekit_glossary_rewrite_sig' ) !== $sig ) {
			flush_rewrite_rules( false );
			update_option( 'citekit_glossary_rewrite_sig', $sig );
		}
	}

	public function request( array $qv ): array {
		if ( empty( $qv[ self::QV ] ) || empty( $qv['page_id'] ) ) {
			return $qv;
		}
		$path  = trim( (string) get_page_uri( (int) $qv['page_id'] ), '/' );
		$child = get_page_by_path( $path . '/' . sanitize_title( $qv[ self::QV ] ), OBJECT, 'page' );
		if ( $child ) {
			unset( $qv[ self::QV ], $qv['page_id'] );
			$qv['pagename'] = $path . '/' . $child->post_name;
		}
		return $qv;
	}

	public function resolve(): void {
		$slug = get_query_var( self::QV );
		if ( '' === $slug || null === $slug || is_admin() ) {
			return;
		}
		$slug     = sanitize_title( rawurldecode( (string) $slug ) );
		$glossary = CiteKit_Glossary::instance();
		$set      = $glossary->set_by_page( (int) get_queried_object_id() );

		if ( ! $set || ! self::has_term_pages( $set ) ) {
			self::not_found();
			return;
		}

		$term = $glossary->get_by_slug( $slug, $set['id'] );
		if ( $term ) {
			self::$current = [ 'term' => $term, 'set' => $set ];
			do_action( 'citekit_glossary_term_view', $term, $set );
			return;
		}

		$history = $glossary->slug_history( $set['id'], $slug );
		if ( $history && isset( $history['term'] ) && (int) $history['term']['glossary_id'] === $set['id'] ) {
			wp_safe_redirect( self::term_url( $history['term'], $set ), 301 );
			exit;
		}
		if ( $history && ! empty( $history['removed'] ) ) {
			$to = (string) apply_filters( 'citekit_glossary_removed_redirect', self::glossary_url( $set ), $slug, $set );
			if ( '' !== $to ) {
				wp_safe_redirect( $to, 301 );
				exit;
			}
		}
		self::not_found();
	}

	private static function not_found(): void {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	public function no_canonical_redirect( $url ) {
		return get_query_var( self::QV ) ? false : $url;
	}

	private static function is_host_in_main_loop( $post_id ): bool {
		return null !== self::$current
			&& (int) $post_id === (int) self::$current['set']['page_id']
			&& in_the_loop()
			&& is_main_query();
	}

	public function swap_content( $content ) {
		if ( ! self::is_host_in_main_loop( get_the_ID() ) ) {
			return $content;
		}
		return self::render( self::$current['term'], self::$current['set'] );
	}

	public function swap_title( $title, $post_id = 0 ) {
		if ( ! self::is_host_in_main_loop( $post_id ) ) {
			return $title;
		}
		return esc_html( self::$current['term']['term'] );
	}

	public function body_class( array $classes ): array {
		if ( null !== self::$current ) {
			$classes[] = 'citekit-glossary-term';
		}
		return $classes;
	}

	public static function render( array $term, array $set ): string {
		$glossary = CiteKit_Glossary::instance();
		$glossary->enqueue_front();

		$by_slug = [];
		foreach ( $glossary->get_all( 'term', $set['id'] ) as $e ) {
			$by_slug[ $e['slug'] ] = $e;
		}

		$h  = '<article class="ck-glossary-term-page" data-ck-term="' . (int) $term['id'] . '">';
		$h .= '<div class="ck-glossary-term-page__definition">' . $glossary->definition_html( $term, 'page' ) . '</div>';

		$facts = '';
		if ( $term['aliases'] ) {
			$facts .= '<dt>' . esc_html__( 'Also known as', 'reference-manager' ) . '</dt><dd>' . esc_html( implode( ', ', $term['aliases'] ) ) . '</dd>';
		}
		if ( '' !== $term['concept'] ) {
			$facts .= '<dt>' . esc_html__( 'Concept', 'reference-manager' ) . '</dt><dd>'
				. '<a href="' . esc_url( self::glossary_url( $set ) . '#' . $glossary->concept_anchor( $term['concept'] ) ) . '">'
				. esc_html( $glossary->concept_label( $term['concept'] ) ) . '</a></dd>';
		}
		if ( '' !== $facts ) {
			$h .= '<dl class="ck-glossary-term-page__facts">' . $facts . '</dl>';
		}

		if ( $term['examples'] ) {
			$h .= '<section class="ck-glossary-term-page__section"><h2>' . esc_html__( 'Examples', 'reference-manager' ) . '</h2><ul>';
			foreach ( $term['examples'] as $ex ) {
				$h .= '<li>' . esc_html( $ex ) . '</li>';
			}
			$h .= '</ul></section>';
		}

		$related = [];
		foreach ( $term['related'] as $rs ) {
			if ( isset( $by_slug[ $rs ] ) ) {
				$related[] = '<li><a href="' . esc_url( self::term_url( $by_slug[ $rs ], $set ) ) . '">' . esc_html( $by_slug[ $rs ]['term'] ) . '</a></li>';
			}
		}
		if ( $related ) {
			$h .= '<section class="ck-glossary-term-page__section"><h2>' . esc_html__( 'Related terms', 'reference-manager' ) . '</h2><ul>' . implode( '', $related ) . '</ul></section>';
		}

		ob_start();
		do_action( 'citekit_glossary_term_page_sections', $term, $set );
		$h .= (string) ob_get_clean();

		$links = '';
		if ( '' !== $term['url'] ) {
			/* translators: %s: the glossary term */
			$links .= '<a class="ck-glossary-term-page__more" href="' . esc_url( $term['url'] ) . '">' . esc_html( sprintf( __( 'Learn more about %s', 'reference-manager' ), $term['term'] ) ) . '</a>';
		}
		/* translators: %s: the glossary name */
		$links .= '<a class="ck-glossary-term-page__back" href="' . esc_url( self::glossary_url( $set ) ) . '">' . esc_html( sprintf( __( 'All terms in %s', 'reference-manager' ), $set['name'] ) ) . '</a>';

		return $h . '<p class="ck-glossary-term-page__links">' . $links . '</p></article>';
	}

	public static function summary( string $text, int $max = 155 ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		$len  = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
		if ( $len <= $max ) {
			return $text;
		}
		$cut = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max - 1, 'UTF-8' ) : substr( $text, 0, $max - 1 );
		$sp  = strrpos( $cut, ' ' );
		if ( false !== $sp && $sp > $max * 0.6 ) {
			$cut = substr( $cut, 0, $sp );
		}
		return rtrim( $cut, " ,;:.-" ) . '…';
	}
}
