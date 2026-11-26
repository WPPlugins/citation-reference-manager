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
		if ( CiteKit_Modules::on( 'references' ) ) {
			add_action( 'rest_api_init',               [ $this, 'register_rest_routes' ] );
		}
		if ( CiteKit_Modules::on( 'sets' ) ) {
			add_action( 'enqueue_block_editor_assets', [ $this, 'reference_set_editor_data' ] );
		}
		if ( CiteKit_Modules::on( 'glossary' ) ) {
			add_action( 'enqueue_block_editor_assets', [ $this, 'glossary_editor_data' ] );
		}

		add_filter( 'render_block', [ $this, 'process_token_spans' ], 10, 2 );
	}

	/**
	 * A block whose module is off still renders and can still be edited where it already is,
	 * but no longer appears in the inserter.
	 */
	private function block_args( string $module, array $args ): array {
		if ( ! CiteKit_Modules::on( $module ) ) {
			$args['supports'] = [ 'html' => false, 'multiple' => false, 'inserter' => false ];
		}
		return $args;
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
		register_block_type( $this->dir . 'blocks/bibliography/block.json', $this->block_args( 'references', [
			'render_callback' => [ $this, 'render_block_bibliography' ],
			'editor_style'    => 'citekit-blocks-editor',
		] ) );

		wp_register_script(
			'citekit-block-reference-set-editor',
			$this->url . 'blocks/reference-set/editor.js',
			[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ],
			filemtime( $this->dir . 'blocks/reference-set/editor.js' ),
			true
		);
		register_block_type( $this->dir . 'blocks/reference-set/block.json', $this->block_args( 'sets', [
			'render_callback' => [ $this, 'render_block_reference_set' ],
			'editor_style'    => 'citekit-blocks-editor',
		] ) );

		wp_register_script(
			'citekit-block-footnotes-editor',
			$this->url . 'blocks/footnotes/editor.js',
			[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ],
			filemtime( $this->dir . 'blocks/footnotes/editor.js' ),
			true
		);
		register_block_type( $this->dir . 'blocks/footnotes/block.json', $this->block_args( 'footnotes', [
			'render_callback' => [ $this, 'render_block_footnotes' ],
			'editor_style'    => 'citekit-blocks-editor',
		] ) );

		wp_register_script(
			'citekit-block-glossary-editor',
			$this->url . 'blocks/glossary/editor.js',
			[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ],
			filemtime( $this->dir . 'blocks/glossary/editor.js' ),
			true
		);
		register_block_type( $this->dir . 'blocks/glossary/block.json', $this->block_args( 'glossary', [
			'render_callback' => [ $this, 'render_block_glossary' ],
			'editor_style'    => 'citekit-blocks-editor',
		] ) );

		// A block stays out of the inserter for roles that can't use it; where it already is, it still shows and can be edited.
		$registry = WP_Block_Type_Registry::get_instance();
		foreach ( [
			'citekit/bibliography'  => CiteKit_Roles::CITE,
			'citekit/reference-set' => CiteKit_Roles::USE_SETS,
			'citekit/footnotes'     => CiteKit_Roles::ADD_FOOTNOTES,
			'citekit/glossary'      => CiteKit_Roles::USE_GLOSSARY,
		] as $name => $perm ) {
			$type = $registry->get_registered( $name );
			if ( $type && ! current_user_can( $perm ) ) {
				$type->supports = array_merge( (array) $type->supports, [ 'inserter' => false ] );
			}
		}
	}

	public function glossary_editor_data(): void {
		wp_add_inline_script(
			'citekit-block-glossary-editor',
			'window.CiteKitGlossaryBlock = ' . wp_json_encode( $this->glossary_block_data() ) . ';',
			'before'
		);
	}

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

	private function editor_is_supported( string $post_type = '' ): bool {
		if ( $post_type === '' && function_exists( 'get_current_screen' ) ) {
			$screen     = get_current_screen();
			$post_type  = $screen ? (string) $screen->post_type : '';
		}
		if ( $post_type === '' ) return true;
		return in_array( $post_type, $this->manager->supported_post_types(), true );
	}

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
		if ( ! $this->editor_is_supported() || ! CiteKit_Manager::editor_modules_on() ) return;
		$refs = CiteKit_Modules::on( 'references' ) && current_user_can( CiteKit_Roles::CITE );

		if ( $refs ) {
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
		}

		wp_enqueue_script(
			'citekit-formats',
			$this->url . 'assets/js/formats.js',
			array_merge( $refs ? [ 'citekit-add-source' ] : [], [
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
			] ),
			filemtime( $this->dir . 'assets/js/formats.js' ),
			true
		);

		wp_localize_script( 'citekit-formats', 'citekitAjax', [
			'ajax_url'          => admin_url( 'admin-ajax.php' ),
			'citekit_box_nonce' => wp_create_nonce( 'citekit_box_nonce' ),
			'premium'           => CiteKit_Manager::licensed(),
			'bibTitle'          => $this->manager->site_heading( $this->manager->default_style() ),
		] );
		// The editor controls follow the modules that are switched on.
		wp_add_inline_script(
			'citekit-formats',
			'window.citekitModules = ' . wp_json_encode( [
				'references' => $refs,
				'footnotes'  => CiteKit_Modules::on( 'footnotes' ) && current_user_can( CiteKit_Roles::ADD_FOOTNOTES ),
				'tooltips'   => CiteKit_Modules::on( 'tooltips' ) && current_user_can( CiteKit_Roles::ADD_TOOLTIPS ),
				'glossary'   => CiteKit_Modules::on( 'glossary' ) && current_user_can( CiteKit_Roles::USE_GLOSSARY ),
			] ) . ';',
			'before'
		);
		// Source types, their fields and labels for the citation form.
		wp_add_inline_script(
			'citekit-formats',
			'window.citekitSourceTypeFields = ' . wp_json_encode( $this->manager->source_type_fields() ) . ';'
			. 'window.citekitRoleLabels = ' . wp_json_encode( $this->manager->role_labels() ) . ';'
			. 'window.citekitFieldLabelsByType = ' . wp_json_encode( $this->manager->field_labels_by_type() ) . ';',
			'before'
		);

		if ( CiteKit_Modules::on( 'references' ) && CiteKit_Manager::licensed() && current_user_can( CiteKit_Roles::POST_STYLE ) ) {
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

	public function render_block_glossary( array $atts ): string {
		if ( ! class_exists( 'CiteKit_Glossary' ) ) return '';

		$sc_atts = [
			'view'  => ( ( $atts['view']  ?? '' ) === 'toc' )     ? 'toc'     : 'terms',
			'group' => ( ( $atts['group'] ?? '' ) === 'concept' ) ? 'concept' : 'alphabetical',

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

	public function render_block_reference_set( array $atts ): string {
		if ( ! class_exists( 'CiteKit_Reference_Sets' ) ) return '';
		return CiteKit_Reference_Sets::instance()->render( [
			'id'    => (string) ( $atts['set'] ?? '' ),
			'style' => (string) ( $atts['style'] ?? '' ),
			'sort'  => (string) ( $atts['sort'] ?? '' ),
			'group' => (string) ( $atts['group'] ?? '' ),
		] );
	}

	public function reference_set_editor_data(): void {
		if ( ! class_exists( 'CiteKit_Reference_Sets' ) ) return;
		wp_add_inline_script(
			'citekit-block-reference-set-editor',
			'window.CiteKitRefSetBlock = ' . wp_json_encode( [
				'sets'    => CiteKit_Reference_Sets::instance()->block_options(),
				'styles'  => $this->manager->style_options_for_panel(),
				'premium' => CiteKit_Manager::licensed(),
				'admin'   => admin_url( 'admin.php?page=' . CiteKit_Reference_Sets::PAGE ),
			] ) . ';',
			'before'
		);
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
						? wp_strip_all_tags( html_entity_decode( $style_m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) )
						: ( isset( $marker_m[1] ) ? wp_strip_all_tags( html_entity_decode( $marker_m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : 'dashed' );
					if ( $style === '' ) $style = 'dashed';

					$is_underline = in_array( $style, [ 'dashed', 'dotted' ], true );

					if ( $is_underline ) {
						$term       = isset( $term_m[1] ) ? wp_kses_post( html_entity_decode( $term_m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) )
						             : ( isset( $text_m[1] ) ? wp_kses_post( html_entity_decode( $text_m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '' );
						$definition = isset( $def_m[1] )  ? wp_kses_post( html_entity_decode( $def_m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) )
						             : ( isset( $tip_m[1] ) ? wp_kses_post( html_entity_decode( $tip_m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) )  : '' );

						if ( $term === '' ) $term = wp_kses_post( $inner_text );
						if ( $term === '' ) return '';

						return $this->manager->sc_tooltip(
							[ 'style' => $style, 'tip' => $term, 'glossary' => $glossary ],
							$definition
						);
					}

					$popup = isset( $tip_m[1] ) ? wp_kses_post( html_entity_decode( $tip_m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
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
					$text = isset( $fn_m[1] ) ? wp_kses_post( html_entity_decode( $fn_m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
					if ( $text === '' ) return '';
					return $this->manager->sc_footnote( [], $text );
				},
				$html
			);
		}

		return $html;
	}

	public function register_rest_routes(): void {
		register_rest_route( 'citekit/v1', '/references', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'rest_get_references' ],
			'permission_callback' => function () {
				return current_user_can( CiteKit_Roles::CITE ) && CiteKit_Manager::licensed();
			},
			'args' => [
				'search' => [ 'type' => 'string',  'sanitize_callback' => 'sanitize_text_field' ],
				'limit'  => [ 'type' => 'integer', 'default' => 50, 'sanitize_callback' => 'absint' ],
			],
		] );
		// Any citation id, not only generated ones ("who-2024" and the like).
		register_rest_route( 'citekit/v1', '/references/(?P<uuid>[^/]+)', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'rest_get_single_reference' ],
			'permission_callback' => function () {
				return current_user_can( CiteKit_Roles::CITE );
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
				"SELECT uuid, author, title, year, url, source_type, journal, journal_abbrev, volume, issue, pages, publisher, place, editor, creators, edition, doi, model, prompt, accessed, issued, number, genre, version, isbn, issn, pmid, language
				 FROM `$t` WHERE ( author LIKE %s OR title LIKE %s OR uuid LIKE %s )
				 ORDER BY author, title LIMIT %d",
				$like, $like, $like, $limit
			), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT uuid, author, title, year, url, source_type, journal, journal_abbrev, volume, issue, pages, publisher, place, editor, creators, edition, doi, model, prompt, accessed, issued, number, genre, version, isbn, issn, pmid, language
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
			"SELECT * FROM `$t` WHERE uuid = %s", $uuid
		), ARRAY_A );
		if ( ! $row ) {
			return new WP_REST_Response( null, 404 );
		}
		return new WP_REST_Response( $this->redact_for_user( $this->format_ref_row( $row ) ), 200 );
	}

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
		] + $this->full_detail( $r );
	}

	/**
	 * Fields the citation form also edits, present when the row was read in full:
	 * the remaining columns, the person/organization type of authors and editors,
	 * and the other contributor roles as "Family, Given; …" text.
	 */
	private function full_detail( array $r ): array {
		if ( ! array_key_exists( 'creators', $r ) ) return [];
		$out = [];
		foreach ( [ 'journal_abbrev', 'version', 'number', 'genre', 'issued', 'isbn', 'issn', 'pmid', 'language' ] as $k ) {
			$out[ $k ] = (string) ( $r[ $k ] ?? '' );
		}
		$list = json_decode( (string) ( $r['creators'] ?? '' ), true );
		$list = is_array( $list ) ? $list : [];
		foreach ( [ 'author', 'editor' ] as $role ) {
			$types = [];
			foreach ( $list as $c ) {
				if ( is_array( $c ) && ( $c['role'] ?? 'author' ) === $role && ! empty( $c['type'] ) ) $types[] = $c['type'];
			}
			$types = array_unique( $types );
			$out[ $role . '_type' ] = count( $types ) === 1 ? (string) reset( $types ) : '';
		}
		if ( class_exists( 'CiteKit_Reference_Schema' ) ) {
			$out += CiteKit_Reference_Schema::role_strings( (string) ( $r['creators'] ?? '' ) );
		}
		return $out;
	}
}

