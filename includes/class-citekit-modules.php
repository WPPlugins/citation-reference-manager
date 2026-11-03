<?php
/**
 * Which parts of CiteKit are switched on.
 *
 * A module that is off loads none of its classes, hooks, editor controls, admin screens,
 * save-time processing or scheduled jobs. Shortcodes and blocks already in published posts
 * keep rendering whatever is switched off, and nothing is deleted: turning a module back on
 * brings back its settings and data as they were.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CiteKit_Modules {

	const OPTION         = 'citekit_modules';
	const CHOICE_PENDING = 'citekit_modules_choice_pending';
	const SAVE_ACTION    = 'citekit_save_modules';
	const NONCE          = 'citekit_modules';

	/** @var array<string,bool>|null */
	private static $state = null;

	/**
	 * Every module, in display order, without its wording, so whether a module is on can be
	 * worked out as the plugin loads, before translations are available. Pro modules are
	 * available only with an active licence. `markers` find published content that uses the
	 * module, for the warning before switching it off.
	 */
	public static function spec(): array {
		return [
			'footnotes' => [ 'requires' => [], 'pro' => false, 'markers' => [ '[footnote', 'wp:citekit/footnotes' ] ],
			'tooltips' => [ 'requires' => [], 'pro' => false, 'markers' => [ '[tooltip' ] ],
			'references' => [ 'requires' => [], 'pro' => false, 'markers' => [ '[cite', '[bibliography', 'wp:citekit/bibliography' ] ],
			'sets' => [ 'requires' => [ 'references' ], 'pro' => false, 'markers' => [ '[reference_set', 'wp:citekit/reference-set' ] ],
			'glossary' => [ 'requires' => [], 'pro' => false, 'markers' => [ '[glossary', '[term', 'wp:citekit/glossary', 'data-ck-term=' ] ],
			'extension' => [ 'requires' => [ 'references' ], 'pro' => false, 'markers' => [] ],
			'schema' => [ 'requires' => [ 'references' ], 'pro' => true, 'markers' => [] ],
			'cpt' => [ 'requires' => [ 'references' ], 'pro' => true, 'markers' => [] ],
			'styles' => [ 'requires' => [ 'references' ], 'pro' => true, 'markers' => [] ],
		];
	}

	/** Every module with its name and descriptions, for the Modules screen. Call from init or later. */
	public static function definitions(): array {
		$labels = [
			'footnotes' => [
				'name'     => __( 'Footnotes', 'citation-reference-manager' ),
				'desc'     => __( 'Numbered notes written in the post, with a list at the end and links back to the text.', 'citation-reference-manager' ),
				'off'      => __( 'The footnote button and the Footnotes block leave the editor. Footnotes already in posts keep showing.', 'citation-reference-manager' ),
			],
			'tooltips' => [
				'name'     => __( 'Tooltips', 'citation-reference-manager' ),
				'desc'     => __( 'Explanations that open when a reader hovers over or taps a word.', 'citation-reference-manager' ),
				'off'      => __( 'The tooltip button leaves the editor. Tooltips already in posts keep showing.', 'citation-reference-manager' ),
			],
			'references' => [
				'name'     => __( 'References', 'citation-reference-manager' ),
				'desc'     => __( 'The Reference Library, citations, bibliographies and citation styles, with DOI, ISBN and PubMed lookup, import and export, and link checking.', 'citation-reference-manager' ),
				'off'      => __( 'The Library, the cite button, the Bibliography block and the citation style panel leave WordPress, and saving a post no longer updates citations. Citations and bibliographies already in posts keep showing. Your references stay in the database.', 'citation-reference-manager' ),
			],
			'sets' => [
				'name'     => __( 'Reference Sets', 'citation-reference-manager' ),
				'desc'     => __( 'Named lists of references from your library, such as your publications or a reading list, shown anywhere with a shortcode or block.', 'citation-reference-manager' ),
				'off'      => __( 'The Reference Sets screen and the Reference Set block leave WordPress. Sets already on pages keep showing. Your sets are kept.', 'citation-reference-manager' ),
			],
			'glossary' => [
				'name'     => __( 'Glossary', 'citation-reference-manager' ),
				'desc'     => __( 'Glossary terms with their own pages, linked from your posts by hand or automatically.', 'citation-reference-manager' ),
				'off'      => __( 'The Glossary screens and editor controls go, and terms are no longer linked automatically. Glossaries, term links and term pages already published keep working. Your terms stay in the database.', 'citation-reference-manager' ),
			],
			'extension' => [
				'name'     => __( 'Browser extension', 'citation-reference-manager' ),
				'desc'     => __( 'Lets the CiteKit browser extension save sources straight into your Reference Library.', 'citation-reference-manager' ),
				'off'      => __( 'The extension can no longer connect to this site. Its connections are kept, so it reconnects when you turn this back on.', 'citation-reference-manager' ),
			],
			'schema' => [
				'name'     => __( 'Article schema', 'citation-reference-manager' ),
				'desc'     => __( 'Adds structured data describing each article and the sources it cites.', 'citation-reference-manager' ),
				'off'      => __( 'Posts stop including this structured data in their page head. Your schema settings are kept.', 'citation-reference-manager' ),
			],
			'cpt' => [
				'name'     => __( 'Custom post types', 'citation-reference-manager' ),
				'desc'     => __( 'Cite sources in custom post types as well as posts and pages.', 'citation-reference-manager' ),
				'off'      => __( 'Only posts and pages can cite sources. Citations already in custom post types keep showing. Your post type choices are kept.', 'citation-reference-manager' ),
			],
			'styles' => [
				'name'     => __( 'Citation Style Builder', 'citation-reference-manager' ),
				'desc'     => __( 'Design your own citation styles alongside the built-in ones.', 'citation-reference-manager' ),
				'off'      => __( 'The Citation Style Builder screen goes. Your custom styles are kept.', 'citation-reference-manager' ),
			],
		];
		$out = [];
		foreach ( self::spec() as $id => $spec ) {
			$out[ $id ] = ( $labels[ $id ] ?? [] ) + $spec;
		}
		return $out;
	}

	/** Preset name => modules switched on. Anything not listed is switched off. */
	public static function presets(): array {
		return [
			'footnotes' => [ 'footnotes' ],
			'complete'  => array_keys( self::spec() ),
		];
	}

	public static function licensed(): bool {
		return function_exists( 'citekit_license_active' ) ? (bool) citekit_license_active() : false;
	}

	/** Whether the module can be used here at all: Pro modules need an active licence. */
	public static function available( string $id ): bool {
		$defs = self::spec();
		if ( ! isset( $defs[ $id ] ) ) {
			return false;
		}
		return ! $defs[ $id ]['pro'] || self::licensed();
	}

	/** The switches as chosen, with every module present. Sites from before modules have everything on. */
	public static function chosen(): array {
		$saved = get_option( self::OPTION, null );
		$out   = [];
		foreach ( array_keys( self::spec() ) as $id ) {
			$out[ $id ] = is_array( $saved ) && array_key_exists( $id, $saved ) ? (bool) $saved[ $id ] : true;
		}
		return $out;
	}

	/** Whether a module is running: switched on, available, and everything it needs is running too. */
	public static function on( string $id ): bool {
		if ( null === self::$state ) {
			self::$state = self::resolve( self::chosen() );
		}
		return ! empty( self::$state[ $id ] );
	}

	/** Applies availability and requirements to a set of switches. */
	public static function resolve( array $chosen ): array {
		$defs = self::spec();
		$out  = [];
		foreach ( $defs as $id => $def ) {
			$out[ $id ] = ! empty( $chosen[ $id ] ) && self::available( $id );
		}
		foreach ( $defs as $id => $def ) {
			foreach ( $def['requires'] as $need ) {
				if ( empty( $out[ $need ] ) ) {
					$out[ $id ] = false;
				}
			}
		}
		return $out;
	}

	/**
	 * Stores a new set of switches. A module switched on brings on what it needs; a module
	 * switched off takes with it what depends on it. Returns the switches as stored.
	 */
	public static function save( array $chosen ): array {
		$defs = self::spec();
		$next = [];
		foreach ( array_keys( $defs ) as $id ) {
			$next[ $id ] = ! empty( $chosen[ $id ] );
		}
		foreach ( $defs as $id => $def ) {
			if ( $next[ $id ] ) {
				foreach ( $def['requires'] as $need ) {
					$next[ $need ] = true;
				}
			}
		}
		// A Pro module the licence doesn't cover keeps its earlier switch, so it comes back as it was.
		$before = self::chosen();
		foreach ( $defs as $id => $def ) {
			if ( ! self::available( $id ) ) {
				$next[ $id ] = $before[ $id ];
			}
		}
		$was = self::resolve( $before );
		update_option( self::OPTION, $next, true );
		self::$state = self::resolve( $next );
		delete_option( self::CHOICE_PENDING );

		foreach ( self::$state as $id => $now ) {
			if ( $now !== $was[ $id ] ) {
				do_action( $now ? 'citekit_module_enabled' : 'citekit_module_disabled', $id );
			}
		}
		return $next;
	}

	public static function apply_preset( string $preset ): array {
		$presets = self::presets();
		if ( ! isset( $presets[ $preset ] ) ) {
			return self::chosen();
		}
		$chosen = array_fill_keys( array_keys( self::spec() ), false );
		foreach ( $presets[ $preset ] as $id ) {
			$chosen[ $id ] = true;
		}
		return self::save( $chosen );
	}

	/** The preset the current switches match, or '' when they match neither. */
	public static function current_preset(): string {
		$state = self::resolve( self::chosen() );
		foreach ( self::presets() as $name => $ids ) {
			$want = self::resolve( array_fill_keys( $ids, true ) );
			if ( $want === $state ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * On activation. A site that already used CiteKit keeps everything switched on; a new site
	 * is asked once how it wants to use CiteKit.
	 */
	public static function on_activate( bool $existing_site ): void {
		if ( null !== get_option( self::OPTION, null ) ) {
			return;
		}
		update_option( self::OPTION, array_fill_keys( array_keys( self::spec() ), true ), true );
		if ( ! $existing_site ) {
			update_option( self::CHOICE_PENDING, '1', false );
		}
	}

	/** Sites updated without reactivating have no stored switches yet: store everything on. */
	public static function maybe_migrate(): void {
		if ( null === get_option( self::OPTION, null ) ) {
			update_option( self::OPTION, array_fill_keys( array_keys( self::spec() ), true ), true );
		}
	}

	public static function choice_pending(): bool {
		return '1' === get_option( self::CHOICE_PENDING, '' );
	}

	/** Published posts that contain a module's shortcodes or blocks. Runs only when someone asks. */
	public static function published_using( string $id ): int {
		$defs = self::spec();
		if ( empty( $defs[ $id ]['markers'] ) ) {
			return 0;
		}
		global $wpdb;
		$like = [];
		$args = [];
		foreach ( $defs[ $id ]['markers'] as $m ) {
			$like[] = 'post_content LIKE %s';
			$args[] = '%' . $wpdb->esc_like( $m ) . '%';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type NOT IN ('revision','attachment') AND ( " . implode( ' OR ', $like ) . ' )',
			$args
		) );
	}

	/** Forgets the cached state, for tests and after a licence change. */
	public static function reset(): void {
		self::$state = null;
	}
}
