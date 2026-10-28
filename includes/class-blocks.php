<?php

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
		add_filter( 'allowed_block_types_all',     [ $this, 'filter_allowed_blocks'   ], 10, 2 );
		add_action( 'rest_api_init',               [ $this, 'register_rest_routes'    ] );
		add_action( 'enqueue_block_editor_assets', [ $this, 'glossary_editor_data'    ] );

		add_filter( 'render_block', [ $this, 'process_token_spans' ], 10, 2 );
	}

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

		wp_register_style(
			'citekit-blocks-editor',
			$this->url . 'assets/css/blocks-editor.css',
			[ 'wp-edit-blocks' ],
			filemtime( $this->dir . 'assets/css/blocks-editor.css' )
		);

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

		wp_register_script(
			'citekit-block-footnotes-editor',
			$this->url . 'blocks/footnotes/editor.js',
			[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ],
			filemtime( $this->dir . 'blocks/footnotes/editor.js' ),
			true
		);
		register_block_type( $this->dir . 'blocks/footnotes/block.json', [
			'render_callback' => [ $this, 'render_block_footnotes' ],
			'editor_style'    => 'citekit-blocks-editor',
		] );

		wp_register_script(
			'citekit-block-glossary-editor',
			$this->url . 'blocks/glossary/editor.js',
			[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ],
			filemtime( $this->dir . 'blocks/glossary/editor.js' ),
			true
		);
		register_block_type( $this->dir . 'blocks/glossary/block.json', [
			'render_callback' => [ $this, 'render_block_glossary' ],
			'editor_style'    => 'citekit-blocks-editor',
		] );
	}

	/**
	 * Print the glossary block's inspector data, only when the block editor
	 * actually loads. The concept list is small and changes rarely, so it is
	 * printed with the script rather than fetched: no REST route, and it is
	 * accurate for every editor load. (Previously this ran inside init on
	 * every request, front end included.)
	 */
	public function glossary_editor_data(): void {
		wp_add_inline_script(
			'citekit-block-glossary-editor',
			'window.CiteKitGlossaryBlock = ' . wp_json_encode( $this->glossary_block_data() ) . ';',
			'before'
		);
	}

	/**
	 * Concepts in use, and how many terms exist, for the glossary block's
	 * inspector. Returns empty data rather than querying if the Glossary class
	 * is unavailable, so a partial install cannot break block registration.
	 */
	private function glossary_block_data(): array {
		if ( ! class_exists( 'CiteKit_Glossary' ) ) {
			return [ 'concepts' => [], 'termCount' => null ];
		}

		$entries  = CiteKit_Glossary::instance()->get_all();
		$concepts = [];
		foreach ( $entries as $e ) {
			$c = trim( (string) ( $e['concept'] ?? '' ) );
			if ( $c !== '' ) $concepts[ $c ] = true;
		}
		$concepts = array_keys( $concepts );
		sort( $concepts, SORT_NATURAL | SORT_FLAG_CASE );

		return [
			'concepts'  => $concepts,
			'termCount' => count( $entries ),
		];
	}

	/**
	 * Is CiteKit's editing UI enabled for the post type being edited?
	 *
	 * Screens with no post type (site editor, widgets) are left alone rather
	 * than guessed at.
	 */
	private function editor_is_supported( string $post_type = '' ): bool {
		if ( $post_type === '' && function_exists( 'get_current_screen' ) ) {
			$screen     = get_current_screen();
			$post_type  = $screen ? (string) $screen->post_type : '';
		}
		if ( $post_type === '' ) return true;
		return in_array( $post_type, $this->manager->supported_post_types(), true );
	}

	/**
	 * Keep the CiteKit blocks out of the inserter on post types CiteKit isn't
	 * enabled for, so the blocks match the inline tools and the metabox.
	 */
	public function filter_allowed_blocks( $allowed, $context ) {
		$post_type = '';
		if ( is_object( $context ) && ! empty( $context->post ) && $context->post instanceof WP_Post ) {
			$post_type = $context->post->post_type;
		}
		if ( $post_type === '' || $this->editor_is_supported( $post_type ) ) return $allowed;

		$ours = [ 'citekit/bibliography', 'citekit/footnotes' ];

		if ( is_array( $allowed ) ) {
			return array_values( array_diff( $allowed, $ours ) );
		}
		if ( true === $allowed && class_exists( 'WP_Block_Type_Registry' ) ) {
			$all = array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() );
			return array_values( array_diff( $all, $ours ) );
		}
		return $allowed;
	}

	public function enqueue_format_assets(): void {
		// The inline cite/tooltip/footnote tools follow the same post-type
		// setting as the rest of CiteKit's editing UI.
		if ( ! $this->editor_is_supported() ) return;

		// Shared "Add source" drawer — loaded before formats.js so the inline
		// citation tool can open it. Also drives the document sidebar button.
		wp_enqueue_style(
			'citekit-add-source',
			$this->url . 'assets/css/add-source.css',
			[],
			filemtime( $this->dir . 'assets/css/add-source.css' )
		);
		wp_enqueue_script(
			'citekit-add-source',
			$this->url . 'assets/js/add-source.js',
			[],
			filemtime( $this->dir . 'assets/js/add-source.js' ),
			true
		);
		wp_localize_script( 'citekit-add-source', 'citekitAddSource', $this->manager->add_source_config() );

		wp_enqueue_script(
			'citekit-formats',
			$this->url . 'assets/js/formats.js',
			[
				'citekit-add-source',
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
			'premium'           => (bool) apply_filters( 'citekit_is_premium', false ),
		] );

		// The per-post Citation Style panel is Premium (multi-style switching).
		if ( (bool) apply_filters( 'citekit_is_premium', false ) ) {
		wp_enqueue_script(
			'citekit-doc-panel',
			$this->url . 'assets/js/document-panel.js',
			[ 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-element', 'wp-data', 'wp-components', 'wp-i18n' ],
			filemtime( $this->dir . 'assets/js/document-panel.js' ),
			true
		);
		wp_localize_script( 'citekit-doc-panel', 'citekitStyle', [
			'meta'    => '_citekit_style',
			'help'    => 'Sets the citation style for this entire post, overriding the site default. Applies to the bibliography and every citation here.',
			'options' => $this->manager->style_options_for_panel(),
		] );
		}

		wp_enqueue_style(
			'citekit-blocks-editor',
			$this->url . 'assets/css/blocks-editor.css',
			[ 'wp-edit-blocks' ],
			filemtime( $this->dir . 'assets/css/blocks-editor.css' )
		);
	}

	/**
	 * Server-rendered from the same callback the [glossary] shortcode uses, so
	 * markup and the DefinedTermSet JSON-LD have one source.
	 */
	public function render_block_glossary( array $atts ): string {
		if ( ! class_exists( 'CiteKit_Glossary' ) ) return '';

		$sc_atts = [
			'view'  => ( ( $atts['view']  ?? '' ) === 'toc' )     ? 'toc'     : 'terms',
			'group' => ( ( $atts['group'] ?? '' ) === 'concept' ) ? 'concept' : 'alphabetical',
			// The block's toggle is a boolean; the shortcode reads '1'/'0'.
			'examples' => empty( $atts['examples'] ) ? '0' : '1',
		];
		if ( ! empty( $atts['concept'] ) ) $sc_atts['concept'] = sanitize_text_field( $atts['concept'] );

		return CiteKit_Glossary::instance()->sc_glossary( $sc_atts );
	}

	public function render_block_bibliography( array $atts ): string {
		$sc_atts = [];
		if ( ! empty( $atts['style'] ) ) $sc_atts['style'] = sanitize_text_field( $atts['style'] );
		if ( ! empty( $atts['title'] ) ) $sc_atts['title'] = sanitize_text_field( $atts['title'] );
		return $this->manager->sc_bibliography( $sc_atts );
	}

	public function render_block_footnotes( array $atts ): string {
		$sc_atts = [];
		if ( ! empty( $atts['title'] ) ) $sc_atts['title'] = sanitize_text_field( $atts['title'] );
		return $this->manager->sc_footnotes( $sc_atts );
	}

	public function process_token_spans( string $html, array $block ): string {
		if ( empty( $html ) ) return $html;

		$has_encoded = strpos( $html, '&#91;' ) !== false;
		$has_literal = (
			strpos( $html, '[cite ' )      !== false ||
			strpos( $html, '[tooltip' )    !== false ||
			strpos( $html, '[footnote' )   !== false
		);

		if ( $has_encoded || $has_literal ) {
			if ( $has_encoded ) {
				$html = str_replace( [ '&#91;', '&#93;' ], [ '[', ']' ], $html );
			}
			$html = do_shortcode( $html );
		}

		$has_cite_token = strpos( $html, 'ck-cite-token' ) !== false;
		$has_tip_token  = strpos( $html, 'ck-tip-token'  ) !== false;
		$has_fn_token   = strpos( $html, 'ck-fn-token'   ) !== false;
		if ( ! $has_cite_token && ! $has_tip_token && ! $has_fn_token ) return $html;

		if ( $has_cite_token ) {
			$html = preg_replace_callback(
				'/<span\s+class="ck-cite-token"\s+data-id="([^"]+)"[^>]*>.*?<\/span>/is',
				function ( $m ) {
					$id = sanitize_text_field( $m[1] );
					if ( ! $id ) return '';
					return $this->manager->sc_cite( [ 'id' => $id ] );
				},
				$html
			);
		}

		if ( $has_tip_token ) {
			$html = preg_replace_callback(
				'/<span\s+class="ck-tip-token"([^>]*)>(.*?)<\/span>/is',
				function ( $m ) {
					$attrs        = $m[1];
					$inner_text   = $m[2];

					preg_match( '/data-style="([^"]*)"/',  $attrs, $style_m  );
					preg_match( '/data-marker="([^"]*)"/', $attrs, $marker_m );
					preg_match( '/data-term="([^"]*)"/',   $attrs, $term_m   );
					preg_match( '/data-def="([^"]*)"/',    $attrs, $def_m    );
					preg_match( '/data-tip="([^"]*)"/',    $attrs, $tip_m    );
					preg_match( '/data-text="([^"]*)"/',   $attrs, $text_m   );
					preg_match( '/data-glossary="([^"]*)"/', $attrs, $gl_m );
					$glossary = isset( $gl_m[1] ) ? (int) $gl_m[1] : 0;

					$style = isset( $style_m[1] ) && $style_m[1] !== ''
						? wp_strip_all_tags( html_entity_decode( $style_m[1] ) )
						: ( isset( $marker_m[1] ) ? wp_strip_all_tags( html_entity_decode( $marker_m[1] ) ) : 'dashed' );
					if ( $style === '' ) $style = 'dashed';

					$is_underline = in_array( $style, [ 'dashed', 'dotted' ], true );

					if ( $is_underline ) {

						$term       = isset( $term_m[1] ) ? wp_kses_post( html_entity_decode( $term_m[1] ) )
						             : ( isset( $text_m[1] ) ? wp_kses_post( html_entity_decode( $text_m[1] ) ) : '' );
						$definition = isset( $def_m[1] )  ? wp_kses_post( html_entity_decode( $def_m[1] ) )
						             : ( isset( $tip_m[1] ) ? wp_kses_post( html_entity_decode( $tip_m[1] ) )  : '' );

						if ( $term === '' ) $term = wp_kses_post( $inner_text );
						if ( $term === '' ) return '';

						return $this->manager->sc_tooltip(
							[ 'style' => $style, 'tip' => $term, 'glossary' => $glossary ],
							$definition
						);
					}

					$popup = isset( $tip_m[1] ) ? wp_kses_post( html_entity_decode( $tip_m[1] ) ) : '';
					if ( $popup === '' ) return '';
					return $this->manager->sc_tooltip(
						[ 'style' => $style ],
						$popup
					);
				},
				$html
			);
		}

		if ( $has_fn_token ) {
			$html = preg_replace_callback(
				'/<span\s+class="ck-fn-token"([^>]*)>.*?<\/span>/is',
				function ( $m ) {
					$attrs = $m[1];
					preg_match( '/data-fn="([^"]*)"/', $attrs, $fn_m );
					$text = isset( $fn_m[1] ) ? wp_kses_post( html_entity_decode( $fn_m[1] ) ) : '';
					if ( $text === '' ) return '';
					return $this->manager->sc_footnote( [], $text );
				},
				$html
			);
		}

		return $html;
	}

	public function register_rest_routes(): void {
		// Library search (in-post reference search) is Premium. Fetching one
		// reference by id (below) stays open: editing an existing citation needs it.
		register_rest_route( 'citekit/v1', '/references', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'rest_get_references' ],
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' ) && (bool) apply_filters( 'citekit_is_premium', false );
			},
			'args' => [
				'search' => [ 'type' => 'string',  'sanitize_callback' => 'sanitize_text_field' ],
				'limit'  => [ 'type' => 'integer', 'default' => 50, 'sanitize_callback' => 'absint' ],
			],
		] );
		register_rest_route( 'citekit/v1', '/references/(?P<uuid>[a-f0-9-]+)', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'rest_get_single_reference' ],
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
		] );
	}

public function rest_get_references( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		$t = $wpdb->prefix . 'citekit_citations';

		$search = $request->get_param( 'search' );
		$limit  = min( (int) ( $request->get_param( 'limit' ) ?: 50 ), 200 );

		if ( $search && strlen( $search ) >= 2 ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';

			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT uuid, author, title, year, url, source_type, journal, volume, issue, pages, publisher, place, editor, edition, doi, model, prompt, accessed
				 FROM `$t` WHERE ( author LIKE %s OR title LIKE %s OR uuid LIKE %s )
				 ORDER BY author, title LIMIT %d",
				$like, $like, $like, $limit
			), ARRAY_A );
		} else {

			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT uuid, author, title, year, url, source_type, journal, volume, issue, pages, publisher, place, editor, edition, doi, model, prompt, accessed
				 FROM `$t` ORDER BY author, title LIMIT %d",
				$limit
			), ARRAY_A );
		}

		$data = array_map( [ $this, 'format_ref_row' ], $rows ?: [] );
		$data = array_map( [ $this, 'redact_for_user' ], $data );

		$count   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$t`" );
		$premium = (bool) apply_filters( 'citekit_is_premium', false );
		$cap     = $premium ? 0 : ( defined( 'CiteKit_Manager::FREE_REF_CAP' ) ? CiteKit_Manager::FREE_REF_CAP : 500 );

		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'X-CiteKit-Count', (string) $count );
		$response->header( 'X-CiteKit-Cap', (string) $cap );
		return $response;
	}

	public function rest_get_single_reference( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		$t    = $wpdb->prefix . 'citekit_citations';
		$uuid = sanitize_text_field( $request->get_param( 'uuid' ) );

		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT uuid, author, title, year, url, source_type, journal, volume, issue, pages, publisher, place, editor, edition, doi, model, prompt, accessed FROM `$t` WHERE uuid = %s", $uuid
		), ARRAY_A );
		if ( ! $row ) {
			return new WP_REST_Response( null, 404 );
		}
		return new WP_REST_Response( $this->redact_for_user( $this->format_ref_row( $row ) ), 200 );
	}

	/**
	 * AI prompts are private working data. The picker only needs them for
	 * users who manage the library; everyone else gets the public fields.
	 */
	private function redact_for_user( array $ref ): array {
		if ( ! $this->manager->can_manage_references() ) {
			$ref['prompt'] = '';
		}
		return $ref;
	}

	private function format_ref_row( array $r ): array {
		return [
			'uuid'        => $r['uuid'],
			'author'      => (string) ( $r['author']      ?? '' ),
			'title'       => (string) ( $r['title']       ?? '' ),
			'year'        => (string) ( $r['year']        ?? '' ),
			'url'         => (string) ( $r['url']         ?? '' ),
			'source_type' => $r['source_type'] !== null && $r['source_type'] !== ''
			                 ? (string) $r['source_type'] : 'webpage',
			'journal'     => (string) ( $r['journal']     ?? '' ),
			'volume'      => (string) ( $r['volume']      ?? '' ),
			'issue'       => (string) ( $r['issue']       ?? '' ),
			'pages'       => (string) ( $r['pages']       ?? '' ),
			'publisher'   => (string) ( $r['publisher']   ?? '' ),
			'place'       => (string) ( $r['place']       ?? '' ),
			'edition'     => (string) ( $r['edition']     ?? '' ),
			'editor'      => (string) ( $r['editor']      ?? '' ),
			'doi'         => (string) ( $r['doi']         ?? '' ),
			'model'       => (string) ( $r['model']       ?? '' ),
			'prompt'      => (string) ( $r['prompt']      ?? '' ),
			'accessed'    => (string) ( $r['accessed']    ?? '' ),
		];
	}
}

