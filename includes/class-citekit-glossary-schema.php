<?php
/**
 * CiteKit — Glossary Structured Data.
 *
 * Emits schema.org JSON-LD for the Glossary:
 *
 *   - A page that renders [glossary] gets a DefinedTermSet whose
 *     hasDefinedTerm lists every rendered term as a DefinedTerm.
 *   - A singular post/page containing tooltips that were added to the
 *     Glossary (data-ck-glossary) gets a DefinedTerm for each linked term,
 *     each pointing at the site's glossary page via inDefinedTermSet.
 *
 * DefinedTerm @id = {glossary page URL}#{slug} — the same anchor the
 * [glossary] shortcode gives each term, so the identifier resolves to the
 * visible definition.
 *
 * Free, like the Glossary feature itself: loaded unconditionally, outside the
 * licence gate.
 *
 * @package CiteKit
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Glossary_Schema {

	const OPTION_ENABLED = 'citekit_glossary_schema';
	const OPTION_PAGE    = 'citekit_glossary_page';

	private static ?self $instance = null;

	/** @var array<int,array> terms rendered by [glossary] on this request, keyed by id */
	private array $rendered = [];
	/** @var array{group:string,concept:string}|null atts of the last [glossary] render */
	private ?array $rendered_atts = null;

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'citekit_glossary_rendered', [ $this, 'collect' ], 10, 2 );
		add_action( 'wp_footer',                 [ $this, 'render' ], 20 );
		add_action( 'admin_init',                [ $this, 'register_settings' ] );
		add_action( 'citekit_settings_cards',    [ $this, 'render_card' ] );
	}

	/* ------------------------------------------------------------------ */
	/* Settings                                                            */
	/* ------------------------------------------------------------------ */

	public function register_settings(): void {
		register_setting( 'citekit_settings', self::OPTION_ENABLED, [
			'type'              => 'string',
			'sanitize_callback' => function ( $v ) { return $v === '1' ? '1' : '0'; },
			'default'           => '1',
		] );
		register_setting( 'citekit_settings', self::OPTION_PAGE, [
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'default'           => 0,
		] );
	}

	private function enabled(): bool {
		return get_option( self::OPTION_ENABLED, '1' ) === '1';
	}

	/** URL of the page that hosts [glossary]; falls back to the current page when unset. */
	private function set_url(): string {
		$page_id = (int) get_option( self::OPTION_PAGE, 0 );
		if ( $page_id && get_post_status( $page_id ) === 'publish' ) {
			return (string) get_permalink( $page_id );
		}
		return '';
	}

	public function render_card(): void {
		$enabled = $this->enabled();
		$page_id = (int) get_option( self::OPTION_PAGE, 0 );
		$pages   = get_pages( [ 'post_status' => 'publish', 'sort_column' => 'post_title' ] );
		?>
		<div class="ck-settings-card" style="margin-top:16px">
			<div class="ck-settings-card-header">
				<div class="ck-settings-card-title">Glossary Structured Data</div>
				<div class="ck-settings-card-desc">Output schema.org <code>DefinedTermSet</code> / <code>DefinedTerm</code> JSON-LD for your glossary — on the page that shows <code>[glossary]</code>, and for tooltips that were added to the Glossary in articles.</div>
			</div>
			<div class="ck-settings-card-body">
				<div class="ck-setting-row">
					<label class="ck-setting-label" for="<?php echo esc_attr( self::OPTION_ENABLED ); ?>">DefinedTerm schema</label>
					<div class="ck-setting-control">
						<select name="<?php echo esc_attr( self::OPTION_ENABLED ); ?>" id="<?php echo esc_attr( self::OPTION_ENABLED ); ?>" class="ck-settings-select">
							<option value="1" <?php selected( $enabled ); ?>>On</option>
							<option value="0" <?php selected( ! $enabled ); ?>>Off</option>
						</select>
					</div>
				</div>
				<div class="ck-setting-row">
					<label class="ck-setting-label" for="<?php echo esc_attr( self::OPTION_PAGE ); ?>">Glossary page</label>
					<div class="ck-setting-control">
						<select name="<?php echo esc_attr( self::OPTION_PAGE ); ?>" id="<?php echo esc_attr( self::OPTION_PAGE ); ?>" class="ck-settings-select">
							<option value="0" <?php selected( $page_id, 0 ); ?>>— Not set —</option>
							<?php foreach ( $pages as $p ) : ?>
								<option value="<?php echo (int) $p->ID; ?>" <?php selected( $page_id, (int) $p->ID ); ?>><?php echo esc_html( $p->post_title ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="ck-setting-hint">The page that contains <code>[glossary]</code>. Terms linked from articles point at it (<code>inDefinedTermSet</code>) and get stable identifiers of the form <code>{page}#{slug}</code>. Leave unset to describe terms only on the page where they are rendered.</p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Collection                                                          */
	/* ------------------------------------------------------------------ */

	/** Called by CiteKit_Glossary::sc_glossary() with the entries it rendered. */
	public function collect( array $entries, array $atts ): void {
		foreach ( $entries as $e ) {
			$this->rendered[ (int) $e['id'] ] = $e;
		}
		$this->rendered_atts = [ 'group' => (string) ( $atts['group'] ?? '' ), 'concept' => (string) ( $atts['concept'] ?? '' ) ];
	}

	/** Ids of glossary terms linked from tooltips in the current singular post. */
	private function linked_ids_in_post(): array {
		if ( ! is_singular() ) return [];
		$post = get_post();
		if ( ! $post instanceof WP_Post ) return [];
		if ( ! preg_match_all( '/data-glossary="(\d+)"/', $post->post_content, $m ) ) return [];
		return array_values( array_unique( array_map( 'intval', $m[1] ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* Output                                                              */
	/* ------------------------------------------------------------------ */

	public function render(): void {
		if ( ! $this->enabled() || is_admin() || is_feed() ) return;

		$glossary = CiteKit_Glossary::instance();
		$set_url  = $this->set_url();
		$here     = is_singular() ? (string) get_permalink() : '';

		if ( $this->rendered ) {
			// A glossary page: describe the whole set that was rendered here.
			$base = $set_url !== '' ? $set_url : $here;
			echo $this->script( $this->term_set( array_values( $this->rendered ), $base, $this->rendered_atts ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON-LD
			return;
		}

		$ids = $this->linked_ids_in_post();
		if ( ! $ids ) return;

		$terms = [];
		foreach ( $ids as $id ) {
			$e = $glossary->get( $id );
			if ( $e ) $terms[] = $this->term( $e, $set_url !== '' ? $set_url : $here, $set_url !== '' ? $set_url : null );
		}
		if ( ! $terms ) return;

		$graph = [ '@context' => 'https://schema.org', '@graph' => $terms ];
		echo $this->script( $graph ); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON-LD
	}

	/** Public for the harness / other modules: build a DefinedTermSet graph for a list of entries. */
	public function term_set( array $entries, string $base_url, ?array $atts = null ): array {
		$name = get_bloginfo( 'name' ) . ' Glossary';
		if ( $atts && $atts['concept'] !== '' ) {
			$name .= ' — ' . ucwords( str_replace( [ '-', '_' ], ' ', $atts['concept'] ) );
		}
		$set = [
			'@context'       => 'https://schema.org',
			'@type'          => 'DefinedTermSet',
			'@id'            => $base_url !== '' ? $base_url . '#glossary' : null,
			'name'           => $name,
			'url'            => $base_url !== '' ? $base_url : null,
			'hasDefinedTerm' => [],
		];
		foreach ( $entries as $e ) {
			$set['hasDefinedTerm'][] = $this->term( $e, $base_url, null, true );
		}
		return array_filter( $set, function ( $v ) { return $v !== null && $v !== ''; } );
	}

	/**
	 * One DefinedTerm.
	 *
	 * @param array       $e         canonical glossary entry
	 * @param string      $base_url  page whose #slug anchors identify the term
	 * @param string|null $set_url   when given, adds inDefinedTermSet (article context)
	 * @param bool        $nested    inside a DefinedTermSet → no @context
	 */
	public function term( array $e, string $base_url, ?string $set_url = null, bool $nested = false ): array {
		$id = $base_url !== '' ? $base_url . '#' . $e['slug'] : null;

		$url = $e['url'] !== '' ? $e['url'] : $id;
		if ( $url && ! preg_match( '#^https?://#i', $url ) ) {
			$url = home_url( $url ); // relative "/glossary/#slug" → absolute
		}

		$t = [
			'@type'         => 'DefinedTerm',
			'@id'           => $id,
			'name'          => $e['term'],
			'description'   => $e['definition'],
			'termCode'      => $e['slug'],
			'alternateName' => $e['aliases'] ? ( count( $e['aliases'] ) === 1 ? $e['aliases'][0] : $e['aliases'] ) : null,
			'url'           => $url,
		];
		if ( $set_url !== null && $set_url !== '' ) {
			$t['inDefinedTermSet'] = [ '@type' => 'DefinedTermSet', '@id' => $set_url . '#glossary', 'url' => $set_url ];
		}
		if ( $e['concept'] !== '' ) {
			// Concept as a keyword: DefinedTerm has no dedicated category property.
			$t['keywords'] = $e['concept'];
		}
		if ( $e['examples'] ) {
			$t['disambiguatingDescription'] = implode( ' ', $e['examples'] );
		}
		if ( $e['related'] && $base_url !== '' ) {
			// Related terms are on-site anchors, not sameAs — expose them via `mentions`.
			$t['mentions'] = array_map( function ( $slug ) use ( $base_url ) {
				return [ '@type' => 'DefinedTerm', '@id' => $base_url . '#' . $slug ];
			}, $e['related'] );
		}
		if ( ! $nested ) $t = [ '@context' => 'https://schema.org' ] + $t;

		return array_filter( $t, function ( $v ) { return $v !== null && $v !== '' && $v !== []; } );
	}

	private function script( array $graph ): string {
		return "\n<script type=\"application/ld+json\">"
			. wp_json_encode( $graph, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
			. "</script>\n";
	}
}
