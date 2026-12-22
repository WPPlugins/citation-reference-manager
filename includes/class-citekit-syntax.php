<?php
/**
 * CiteKit $ commands: $cite(id), $note(text), $tooltip(term:definition),
 * $term(id), $glossary(id), $refs(id), $footnotes and $bibliography.
 *
 * They are an authoring shortcut only. In the block editor they are turned into
 * the same citations, footnotes, tooltips and blocks the toolbar inserts
 * (assets/js/syntax.js). Outside the block editor (classic editor, text pasted
 * in another way) they are turned into the existing shortcodes when the post is
 * saved. Nothing reads them when a page is shown.
 *
 * A command whose reference, term, glossary or set can't be found, or that the
 * writer isn't allowed to use, is left exactly as typed.
 */

defined( 'ABSPATH' ) || exit;

final class CiteKit_Syntax {

	const OPT_AUTO = 'citekit_syntax_autoconvert';
	const NOTICE   = 'citekit_syntax_left_';

	/** Which module and permission each command needs. */
	const NEEDS = [
		'cite'         => [ 'references', CiteKit_Roles::CITE ],
		'bibliography' => [ 'references', CiteKit_Roles::CITE ],
		'note'         => [ 'footnotes', CiteKit_Roles::ADD_FOOTNOTES ],
		'footnotes'    => [ 'footnotes', CiteKit_Roles::ADD_FOOTNOTES ],
		'tooltip'      => [ 'tooltips', CiteKit_Roles::ADD_TOOLTIPS ],
		'term'         => [ 'glossary', CiteKit_Roles::USE_GLOSSARY ],
		'glossary'     => [ 'glossary', CiteKit_Roles::USE_GLOSSARY ],
		'refs'         => [ 'sets', CiteKit_Roles::USE_SETS ],
	];

	/** HTML elements whose text is never converted. */
	const SKIP_TAGS = [ 'code', 'pre', 'kbd', 'samp', 'script', 'style', 'textarea', 'a' ];

	private static ?self $instance = null;
	private CiteKit_Manager $manager;

	public static function instance( CiteKit_Manager $manager ): self {
		if ( null === self::$instance ) self::$instance = new self( $manager );
		return self::$instance;
	}

	private function __construct( CiteKit_Manager $manager ) {
		$this->manager = $manager;
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor' ], 20 );
		add_filter( 'wp_insert_post_data', [ $this, 'convert_on_save' ], 20, 2 );
		add_action( 'admin_notices', [ $this, 'notice' ] );
		add_action( 'admin_init', [ $this, 'register_setting' ] );
		add_action( 'citekit_settings_cards', [ $this, 'render_card' ], 8 );
	}

	/** The commands this writer can use on this site. */
	public static function allowed(): array {
		$out = [];
		foreach ( self::NEEDS as $name => [ $module, $perm ] ) {
			if ( CiteKit_Modules::on( $module ) && current_user_can( $perm ) ) $out[] = $name;
		}
		return $out;
	}

	public static function autoconvert(): bool {
		return '1' === (string) get_option( self::OPT_AUTO, '1' );
	}

	/* ---------------------------------------------------------------- Finding things */

	/**
	 * Looks up what commands point at. Each list holds what the writer typed;
	 * the answer maps each one to what was found, or null.
	 */
	public function resolve( array $want ): array {
		$out = [ 'cite' => [], 'term' => [], 'glossary' => [], 'refs' => [] ];

		$ids = array_values( array_unique( array_filter( array_map( 'strval', (array) ( $want['cite'] ?? [] ) ) ) ) );
		if ( $ids ) {
			global $wpdb;
			$t     = $wpdb->prefix . 'citekit_citations';
			$found = [];
			foreach ( array_chunk( array_slice( $ids, 0, 200 ), 100 ) as $chunk ) {
				$ph   = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
				$rows = $wpdb->get_col( $wpdb->prepare( "SELECT uuid FROM `$t` WHERE uuid IN ($ph)", $chunk ) ); // phpcs:ignore WordPress.DB.PreparedSQL
				foreach ( (array) $rows as $u ) $found[ strtolower( (string) $u ) ] = (string) $u;
			}
			foreach ( $ids as $id ) $out['cite'][ $id ] = $found[ strtolower( $id ) ] ?? null;
		}

		if ( class_exists( 'CiteKit_Glossary' ) ) {
			$g = CiteKit_Glossary::instance();
			foreach ( array_slice( array_unique( (array) ( $want['term'] ?? [] ) ), 0, 100 ) as $key ) {
				$key = (string) $key;
				$t   = null;
				if ( ctype_digit( $key ) ) {
					$t = $g->get( (int) $key );
				} else {
					$set = $g->default_set();
					$t   = $set ? $g->get_by_slug( sanitize_title( $key ), (int) $set['id'] ) : null;
				}
				if ( $t && ! $g->licensed_set( (int) $t['glossary_id'] ) ) $t = null;
				$out['term'][ $key ] = $t ? [
					'id'         => (int) $t['id'],
					'term'       => (string) $t['term'],
					'definition' => wp_strip_all_tags( (string) $t['definition'] ),
				] : null;
			}
			foreach ( array_slice( array_unique( (array) ( $want['glossary'] ?? [] ) ), 0, 50 ) as $key ) {
				$key = (string) $key;
				$out['glossary'][ $key ] = $this->glossary_set( $key );
			}
		}

		if ( class_exists( 'CiteKit_Reference_Sets' ) ) {
			$sets = CiteKit_Reference_Sets::instance();
			foreach ( array_slice( array_unique( (array) ( $want['refs'] ?? [] ) ), 0, 50 ) as $key ) {
				$key = (string) $key;
				$set = $sets->get( $key );
				$out['refs'][ $key ] = $set ? [ 'id' => (int) $set['id'], 'slug' => (string) $set['slug'], 'name' => (string) $set['name'] ] : null;
			}
		}
		return $out;
	}

	/** A glossary by number or by name, if this site can show it. */
	private function glossary_set( string $key ): ?array {
		$g = CiteKit_Glossary::instance();
		foreach ( $g->licensed_sets() as $set ) {
			if ( ( ctype_digit( $key ) && (int) $key === (int) $set['id'] ) || sanitize_title( $key ) === sanitize_title( $set['name'] ) ) {
				$default = $g->default_set();
				return [ 'id' => (int) $set['id'], 'name' => (string) $set['name'], 'default' => $default && (int) $default['id'] === (int) $set['id'] ];
			}
		}
		return null;
	}

	public function register_routes(): void {
		register_rest_route( 'citekit/v1', '/syntax/resolve', [
			'methods'             => 'POST',
			'callback'            => function ( WP_REST_Request $r ) {
				$allowed = self::allowed();
				$want    = [];
				foreach ( [ 'cite', 'term', 'glossary', 'refs' ] as $k ) {
					$want[ $k ] = in_array( $k, $allowed, true )
						? array_map( 'sanitize_text_field', array_map( 'strval', (array) $r->get_param( $k ) ) )
						: [];
				}
				return rest_ensure_response( $this->resolve( $want ) );
			},
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' ) && (bool) self::allowed();
			},
		] );
	}

	/* ---------------------------------------------------------------- Block editor */

	public function enqueue_editor(): void {
		$allowed = self::allowed();
		if ( ! $allowed ) return;
		$dir = plugin_dir_path( __DIR__ );
		$url = plugin_dir_url( __DIR__ );
		wp_enqueue_script( 'citekit-syntax-parser', $url . 'assets/js/syntax-parser.js', [], filemtime( $dir . 'assets/js/syntax-parser.js' ), true );
		wp_enqueue_script(
			'citekit-syntax',
			$url . 'assets/js/syntax.js',
			[ 'citekit-syntax-parser', 'wp-blocks', 'wp-element', 'wp-data', 'wp-hooks', 'wp-compose', 'wp-block-editor', 'wp-components', 'wp-api-fetch', 'wp-plugins', 'wp-notices', 'wp-i18n', 'wp-rich-text' ],
			filemtime( $dir . 'assets/js/syntax.js' ),
			true
		);

		$sets = [];
		if ( in_array( 'refs', $allowed, true ) && class_exists( 'CiteKit_Reference_Sets' ) ) {
			foreach ( CiteKit_Reference_Sets::instance()->all() as $set ) {
				$sets[] = [ 'id' => (int) $set['id'], 'slug' => (string) $set['slug'], 'name' => (string) $set['name'] ];
			}
		}
		$glossaries = [];
		if ( in_array( 'glossary', $allowed, true ) && class_exists( 'CiteKit_Glossary' ) ) {
			$g       = CiteKit_Glossary::instance();
			$default = $g->default_set();
			foreach ( $g->licensed_sets() as $set ) {
				$glossaries[] = [ 'id' => (int) $set['id'], 'name' => (string) $set['name'], 'default' => $default && (int) $default['id'] === (int) $set['id'] ];
			}
		}

		wp_add_inline_script( 'citekit-syntax', 'window.CiteKitSyntax = ' . wp_json_encode( [
			'allowed'    => $allowed,
			'auto'       => self::autoconvert(),
			'sets'       => $sets,
			'glossaries' => $glossaries,
		] ) . ';', 'before' );
	}

	/* ---------------------------------------------------------------- Outside the block editor */

	/**
	 * Turns $ commands into shortcodes when a post without blocks is saved:
	 * the classic editor, or content written somewhere else and pasted in.
	 * Posts with blocks are converted in the editor instead.
	 */
	public function convert_on_save( $data, $postarr ) {
		if ( ! is_array( $data ) || empty( $data['post_content'] ) || 'revision' === ( $data['post_type'] ?? '' ) ) return $data;
		// Only a save made by someone editing the post: the classic editor's form, or the editor's REST save.
		$editing = ( isset( $_POST['action'] ) && 'editpost' === $_POST['action'] ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ); // phpcs:ignore WordPress.Security.NonceVerification -- WordPress checks the nonce for both
		if ( ! $editing ) return $data;
		$content = wp_unslash( (string) $data['post_content'] );
		if ( false === strpos( $content, '$' ) || has_blocks( $content ) ) return $data;
		if ( ! in_array( (string) ( $data['post_type'] ?? '' ), $this->manager->supported_post_types(), true ) ) return $data;
		$allowed = self::allowed();
		if ( ! $allowed ) return $data;

		$result = $this->convert_html( $content, $allowed );
		if ( $result['html'] !== $content ) {
			$data['post_content'] = wp_slash( $result['html'] );
		}
		$user = get_current_user_id();
		if ( $user ) {
			if ( $result['left'] ) {
				set_transient( self::NOTICE . $user, array_slice( $result['left'], 0, 20 ), 10 * MINUTE_IN_SECONDS );
			} else {
				delete_transient( self::NOTICE . $user );
			}
		}
		return $data;
	}

	/**
	 * Converts the text of an HTML document (never tags, attributes, code or
	 * links). Returns [ 'html' => string, 'left' => [ [ raw, why ], ... ] ].
	 */
	public function convert_html( string $html, array $allowed ): array {
		$parts = preg_split( '/(<!--.*?-->|<[^>]*>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$skip  = 0;
		$left  = [];
		$found = [ 'cite' => [], 'term' => [], 'glossary' => [], 'refs' => [] ];
		$plans = [];

		// First pass: find every command, so everything is looked up at once.
		foreach ( (array) $parts as $i => $part ) {
			if ( '' === $part ) continue;
			if ( '<' === $part[0] ) {
				if ( preg_match( '#^<(/?)([a-z0-9]+)#i', $part, $m ) && in_array( strtolower( $m[2] ), self::SKIP_TAGS, true ) && '/' !== substr( rtrim( $part, '>' ), -1 ) ) {
					$skip += '/' === $m[1] ? -1 : 1;
					$skip  = max( 0, $skip );
				}
				continue;
			}
			if ( $skip || false === strpos( $part, '$' ) ) continue;
			$parsed      = CiteKit_Syntax_Parser::parse( $part );
			$plans[ $i ] = $parsed;
			foreach ( $parsed['commands'] as $c ) {
				if ( isset( $found[ $c['name'] ] ) ) $found[ $c['name'] ][] = html_entity_decode( $c['arg'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
		if ( ! $plans ) return [ 'html' => $html, 'left' => [] ];

		$resolved = $this->resolve( $found );

		foreach ( $plans as $i => $parsed ) {
			$chars = preg_split( '//u', $parts[ $i ], -1, PREG_SPLIT_NO_EMPTY );
			$edits = [];
			foreach ( $parsed['escapes'] as $e ) {
				$edits[] = [ $e['start'], $e['end'], "\$\u{2060}" ];
			}
			foreach ( $parsed['problems'] as $p ) {
				$left[] = [ $p['raw'], $p['kind'] ];
			}
			foreach ( $parsed['commands'] as $c ) {
				if ( ! in_array( $c['name'], $allowed, true ) ) {
					$left[] = [ $c['raw'], 'not-allowed' ];
					continue;
				}
				$sc = $this->shortcode_for( $c, $resolved );
				if ( null === $sc ) {
					$left[] = [ $c['raw'], 'not-found' ];
					continue;
				}
				$edits[] = [ $c['start'], $c['end'], $sc ];
			}
			usort( $edits, static fn( $a, $b ) => $b[0] <=> $a[0] );
			foreach ( $edits as [ $start, $end, $with ] ) {
				array_splice( $chars, $start, $end - $start, [ $with ] );
			}
			$parts[ $i ] = implode( '', (array) $chars );
		}
		return [ 'html' => implode( '', (array) $parts ), 'left' => $left ];
	}

	/** Text kept inside a shortcode: no nested commands, and no square brackets to start another shortcode. */
	private static function inner( string $text ): string {
		return str_replace( [ '[', ']' ], [ '&#91;', '&#93;' ], CiteKit_Syntax_Parser::defuse( $text ) );
	}

	private static function attr( string $value ): string {
		return str_replace( [ '"', '[', ']' ], [ '&quot;', '&#91;', '&#93;' ], CiteKit_Syntax_Parser::defuse( $value ) );
	}

	/** The shortcode a command becomes, or null when what it points at doesn't exist. */
	private function shortcode_for( array $c, array $resolved ): ?string {
		$key = html_entity_decode( $c['arg'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		switch ( $c['name'] ) {
			case 'cite':
				$id = $resolved['cite'][ $key ] ?? null;
				return $id ? '[cite id="' . self::attr( $id ) . '"]' : null;
			case 'note':
				return '[footnote]' . self::inner( $c['arg'] ) . '[/footnote]';
			case 'tooltip':
				return '[tooltip tip="' . self::attr( $c['term'] ) . '"]' . self::inner( $c['definition'] ) . '[/tooltip]';
			case 'term':
				$t = $resolved['term'][ $key ] ?? null;
				return $t ? '[term id="' . (int) $t['id'] . '"]' : null;
			case 'glossary':
				$g = $resolved['glossary'][ $key ] ?? null;
				if ( ! $g ) return null;
				return $g['default'] ? '[glossary]' : '[glossary glossary="' . (int) $g['id'] . '"]';
			case 'refs':
				$s = $resolved['refs'][ $key ] ?? null;
				return $s ? '[reference_set id="' . self::attr( $s['slug'] ) . '"]' : null;
			case 'bibliography':
				return '[bibliography]';
			case 'footnotes':
				return '[footnotes]';
		}
		return null;
	}

	/** After saving in the classic editor: which commands were left as typed, and why. */
	public function notice(): void {
		$user = get_current_user_id();
		if ( ! $user ) return;
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base ) return;
		$left = get_transient( self::NOTICE . $user );
		if ( ! $left ) return;
		delete_transient( self::NOTICE . $user );
		echo '<div class="notice notice-warning is-dismissible"><p><strong>' . esc_html__( 'Some CiteKit commands were left as typed:', 'citation-reference-manager' ) . '</strong></p><ul style="list-style:disc;margin-left:20px">';
		foreach ( (array) $left as $item ) {
			echo '<li><code>' . esc_html( (string) ( $item[0] ?? '' ) ) . '</code> ' . esc_html( self::why( (string) ( $item[1] ?? '' ) ) ) . '</li>';
		}
		echo '</ul><p>' . CiteKit_AI_Help::link( 'syntax' ) . '</p></div>';
	}

	public static function why( string $kind ): string {
		$why = [
			'not-found'     => __( 'Nothing in your library, glossary or Reference Sets has that ID.', 'citation-reference-manager' ),
			'not-allowed'   => __( 'Your role can\'t add this, or its module is switched off.', 'citation-reference-manager' ),
			'unclosed'      => __( 'The closing ) is missing.', 'citation-reference-manager' ),
			'empty'         => __( 'There is nothing between the parentheses.', 'citation-reference-manager' ),
			'tooltip-colon' => __( 'A tooltip needs the term, a colon, then the definition.', 'citation-reference-manager' ),
			'no-arg'        => __( 'This command takes nothing in parentheses.', 'citation-reference-manager' ),
			'unknown'       => __( 'There is no command with that name.', 'citation-reference-manager' ),
			'one-id'        => __( 'Use one $cite for each reference.', 'citation-reference-manager' ),
		];
		return $why[ $kind ] ?? '';
	}

	/* ---------------------------------------------------------------- Settings */

	public function register_setting(): void {
		register_setting( 'citekit_settings', self::OPT_AUTO, [
			'type'              => 'string',
			'sanitize_callback' => static fn( $v ) => '1' === (string) $v ? '1' : '0',
			'default'           => '1',
		] );
	}

	public function render_card(): void {
		$on = self::autoconvert();
		?>
		<div class="ck-settings-card" id="ck-settings-syntax" style="margin-top:16px">
			<div class="ck-settings-card-header">
				<div class="ck-settings-card-title"><?php esc_html_e( 'Writing with $ commands', 'citation-reference-manager' ); ?></div>
				<div class="ck-settings-card-desc"><?php echo wp_kses( __( 'Type <code>$cite(id)</code>, <code>$note(text)</code>, <code>$tooltip(term:definition)</code>, <code>$term(id)</code>, <code>$refs(id)</code>, <code>$glossary(id)</code>, <code>$footnotes</code> or <code>$bibliography</code> in a post, and CiteKit turns it into a citation, footnote, tooltip or block.', 'citation-reference-manager' ), [ 'code' => [] ] ); ?></div>
			</div>
			<div class="ck-settings-card-body">
				<div class="ck-setting-row">
					<label class="ck-setting-label"><?php esc_html_e( 'As you type', 'citation-reference-manager' ); ?></label>
					<div class="ck-setting-control">
						<label style="display:flex;align-items:center;gap:8px;cursor:pointer">
							<input type="checkbox" name="<?php echo esc_attr( self::OPT_AUTO ); ?>" value="1" <?php checked( $on ); ?>>
							<span><?php esc_html_e( 'Convert a command in the block editor as soon as it\'s complete', 'citation-reference-manager' ); ?></span>
						</label>
						<p class="ck-setting-hint"><?php esc_html_e( 'Off, commands are converted only when you click Convert CiteKit commands on the block toolbar. In the classic editor, commands are always converted when you save.', 'citation-reference-manager' ); ?></p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
