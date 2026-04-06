<?php
/**
 * CiteKit – Block registration, RichText format registration, and REST API
 *
 * Loaded by reference-manager.php. Requires the main CiteKit_Manager instance
 * to be passed in so render callbacks can delegate to the shortcode methods.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Blocks {

	private CiteKit_Manager $manager;
	private string $url;
	private string $dir;

	public function __construct( CiteKit_Manager $manager, string $plugin_url, string $plugin_dir ) {
		$this->manager = $manager;
		$this->url     = $plugin_url;
		$this->dir     = $plugin_dir;

		add_action( 'init',                        [ $this, 'register_blocks'         ] );
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_format_assets'   ] );
		add_action( 'rest_api_init',               [ $this, 'register_rest_routes'    ] );

		// Convert inline token spans to citation/tooltip HTML on the front end
		add_filter( 'render_block', [ $this, 'process_token_spans' ], 10, 2 );
	}

	// ─────────────────────────────────────────────────────────────────────────
	// BLOCK REGISTRATION (Bibliography only)
	// ─────────────────────────────────────────────────────────────────────────

	public function register_blocks(): void {
		if ( ! function_exists( 'register_block_type' ) ) return;

		add_filter( 'block_categories_all', function ( array $cats ): array {
			array_unshift( $cats, [
				'slug'  => 'citekit',
				'title' => 'CiteKit',
				'icon'  => 'book-alt',
			] );
			return $cats;
		} );

		// ── Shared editor CSS ─────────────────────────────────────────────────
		wp_register_style(
			'citekit-blocks-editor',
			$this->url . 'assets/css/blocks-editor.css',
			[ 'wp-edit-blocks' ],
			filemtime( $this->dir . 'assets/css/blocks-editor.css' )
		);

		// ── Bibliography block ────────────────────────────────────────────────
		wp_register_script(
			'citekit-block-bibliography-editor',
			$this->url . 'blocks/bibliography/editor.js',
			[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ],
			filemtime( $this->dir . 'blocks/bibliography/editor.js' ),
			true
		);
		register_block_type( $this->dir . 'blocks/bibliography/block.json', [
			'render_callback' => [ $this, 'render_block_bibliography' ],
			'editor_style'    => 'citekit-blocks-editor',
		] );
	}

	// ─────────────────────────────────────────────────────────────────────────
	// RICHTEXT FORMAT ASSETS
	// ─────────────────────────────────────────────────────────────────────────

	public function enqueue_format_assets(): void {
		wp_enqueue_script(
			'citekit-formats',
			$this->url . 'assets/js/formats.js',
			[
				'wp-dom-ready',
				'wp-hooks',
				'wp-compose',
				'wp-block-editor',
				'wp-blocks',
				'wp-element',
				'wp-components',
				'wp-i18n',
				'wp-api-fetch',
				'wp-rich-text',
			],
			filemtime( $this->dir . 'assets/js/formats.js' ),
			true
		);

		wp_localize_script( 'citekit-formats', 'citekitAjax', [
			'ajax_url'          => admin_url( 'admin-ajax.php' ),
			'citekit_box_nonce' => wp_create_nonce( 'citekit_box_nonce' ),
		] );

		wp_enqueue_style(
			'citekit-blocks-editor',
			$this->url . 'assets/css/blocks-editor.css',
			[ 'wp-edit-blocks' ],
			filemtime( $this->dir . 'assets/css/blocks-editor.css' )
		);
	}

	// ─────────────────────────────────────────────────────────────────────────
	// RENDER CALLBACKS
	// ─────────────────────────────────────────────────────────────────────────

	public function render_block_bibliography( array $atts ): string {
		$sc_atts = [];
		if ( ! empty( $atts['style'] ) ) $sc_atts['style'] = sanitize_text_field( $atts['style'] );
		if ( ! empty( $atts['title'] ) ) $sc_atts['title'] = sanitize_text_field( $atts['title'] );
		return $this->manager->sc_bibliography( $sc_atts );
	}

	/**
	 * Convert [cite]/[tooltip] shortcodes and ck-cite-token/ck-tip-token spans
	 * to rendered HTML. Runs on render_block for every block.
	 *
	 * The block editor stores paragraph content as HTML. WordPress runs
	 * do_shortcode on the_content, but block-rendered HTML bypasses that filter.
	 * We handle shortcodes here on render_block instead.
	 *
	 * Gutenberg also HTML-encodes square brackets ([ → &#91;) in paragraph
	 * content, so we decode before processing.
	 */
	public function process_token_spans( string $html, array $block ): string {
		if ( empty( $html ) ) return $html;

		// ── [cite] and [tooltip] shortcodes ───────────────────────────────
		// Gutenberg encodes [ as &#91; and ] as &#93; inside block HTML.
		// Decode those entities then run do_shortcode.
		$has_encoded = strpos( $html, '&#91;' ) !== false;
		$has_literal = strpos( $html, '[cite ' ) !== false || strpos( $html, '[tooltip ' ) !== false;

		if ( $has_encoded || $has_literal ) {
			if ( $has_encoded ) {
				$html = str_replace( [ '&#91;', '&#93;' ], [ '[', ']' ], $html );
			}
			$html = do_shortcode( $html );
		}

		if ( strpos( $html, 'ck-cite-token' ) === false && strpos( $html, 'ck-tip-token' ) === false ) return $html;

		// Citation tokens — span may have text content like [1] set by JS
		$html = preg_replace_callback(
			'/<span\s+class="ck-cite-token"\s+data-id="([^"]+)"[^>]*>.*?<\/span>/is',
			function ( $m ) {
				$id = sanitize_text_field( $m[1] );
				if ( ! $id ) return '';
				return $this->manager->sc_cite( [ 'id' => $id ] );
			},
			$html
		);

		// Tooltip tokens — data-marker / data-tip may appear in any attribute order.
		// Capture the full attribute string and extract each attribute separately.
		$html = preg_replace_callback(
			'/<span\s+class="ck-tip-token"([^>]*)>.*?<\/span>/is',
			function ( $m ) {
				$attrs = $m[1];
				preg_match( '/data-marker="([^"]*)"/', $attrs, $marker_m );
				preg_match( '/data-tip="([^"]*)"/',    $attrs, $tip_m   );
				$marker = isset( $marker_m[1] ) ? ( wp_strip_all_tags( html_entity_decode( $marker_m[1] ) ) ?: '†' ) : '†';
				$tip    = isset( $tip_m[1] )    ? wp_kses_post( html_entity_decode( $tip_m[1] ) )                    : '';
				if ( ! $tip ) return '';
				return $this->manager->sc_tooltip( [ 'style' => $marker ], $tip );
			},
			$html
		);

		return $html;
	}
	// ─────────────────────────────────────────────────────────────────────────
	// REST API
	// ─────────────────────────────────────────────────────────────────────────

	public function register_rest_routes(): void {
		register_rest_route( 'citekit/v1', '/references', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'rest_get_references' ],
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
		] );
	}

	public function rest_get_references( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		$t = $wpdb->prefix . 'citekit_citations';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			"SELECT uuid, author, title, year, url FROM `$t` ORDER BY author, title",
			ARRAY_A
		);

		$data = array_map( function ( $r ) {
			return [
				'uuid'   => $r['uuid'],
				'author' => $r['author'],
				'title'  => $r['title'],
				'year'   => $r['year'],
				'url'    => $r['url'],
			];
		}, $rows ?: [] );

		return new WP_REST_Response( $data, 200 );
	}
}
