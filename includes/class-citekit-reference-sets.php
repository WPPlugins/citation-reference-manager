<?php
/**
 * Reference Sets: named, reusable groups of references from the Reference Library, shown
 * anywhere with [reference_set] or the Reference Set block. A set stores only reference ids
 * and how to show them; titles, authors and every other detail come from the library, so an
 * edit there shows in every set.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Reference_Sets {

	const OPTION = 'citekit_reference_sets';
	const PAGE   = 'citekit-reference-sets';

	const SORTS = [
		'custom'     => 'Custom order',
		'year_desc'  => 'Newest first',
		'year_asc'   => 'Oldest first',
		'title_asc'  => 'Title A–Z',
		'title_desc' => 'Title Z–A',
		'author_asc' => 'Author A–Z',
	];

	const GROUPS = [
		'none' => 'None',
		'year' => 'Year',
		'type' => 'Source type',
	];

	private const TYPE_HEADINGS = [
		'journal-article' => 'Journal articles',
		'book'            => 'Books',
		'chapter'         => 'Book chapters',
		'report'          => 'Reports',
		'thesis'          => 'Theses',
		'dataset'         => 'Datasets',
		'standard'        => 'Standards',
		'news'            => 'News articles',
		'webpage'         => 'Web pages',
		'wiki'            => 'Wiki articles',
		'social'          => 'Social posts',
		'video'           => 'Videos',
		'film'            => 'Films',
		'tv-episode'      => 'TV episodes',
		'podcast-episode' => 'Podcast episodes',
		'music'           => 'Music recordings',
		'audiobook'       => 'Audiobooks',
		'code'            => 'Code repositories',
		'ai'              => 'AI sources',
	];

	private static ?self $instance = null;
	private CiteKit_Manager $manager;
	private ?array $cache = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self( CiteKit_Manager::instance() );
		}
		return self::$instance;
	}

	private function __construct( CiteKit_Manager $manager ) {
		$this->manager = $manager;

		// Sets already on pages keep rendering whichever modules are on.
		add_shortcode( 'reference_set', [ $this, 'shortcode' ] );

		// A renamed reference keeps its place in every set; a deleted one leaves them.
		add_action( 'citekit_ref_renamed', [ $this, 'on_reference_renamed' ], 10, 2 );
		add_action( 'citekit_ref_deleted', [ $this, 'on_reference_deleted' ] );
		// A deleted user's sets go to whoever their posts went to, or are left without an owner.
		add_action( 'deleted_user', [ $this, 'on_user_deleted' ], 10, 2 );

		if ( ! CiteKit_Modules::on( 'sets' ) ) {
			return;
		}
		add_action( 'admin_menu',            [ $this, 'add_menu' ], 20 );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
		add_action( 'admin_post_citekit_refset_save',      [ $this, 'handle_save' ] );
		add_action( 'admin_post_citekit_refset_delete',    [ $this, 'handle_delete' ] );
		add_action( 'admin_post_citekit_refset_duplicate', [ $this, 'handle_duplicate' ] );
		add_action( 'wp_ajax_citekit_refset_search',       [ $this, 'ajax_search' ] );
	}

	/* ------------------------------------------------------------------ Storage */

	/** Every set, keyed by id, in the order they were created. */
	public function all(): array {
		if ( null === $this->cache ) {
			$v = get_option( self::OPTION, [] );
			$this->cache = [];
			if ( is_array( $v ) ) {
				foreach ( $v as $id => $set ) {
					if ( is_array( $set ) && (int) $id > 0 ) $this->cache[ (int) $id ] = $this->normalize( $set, (int) $id );
				}
			}
		}
		return $this->cache;
	}

	private function store( array $sets ): void {
		ksort( $sets );
		update_option( self::OPTION, $sets, false );
		$this->cache = null;
	}

	/** A set by its number or its slug. */
	public function get( $key ): ?array {
		$key = trim( (string) $key );
		if ( '' === $key ) return null;
		$sets = $this->all();
		if ( ctype_digit( $key ) ) return $sets[ (int) $key ] ?? null;
		$slug = sanitize_title( $key );
		foreach ( $sets as $set ) {
			if ( $set['slug'] === $slug ) return $set;
		}
		return null;
	}

	private function normalize( array $s, int $id ): array {
		$ids = [];
		foreach ( (array) ( $s['reference_ids'] ?? [] ) as $u ) {
			$u = trim( (string) $u );
			if ( '' !== $u && strlen( $u ) <= 150 && ! in_array( $u, $ids, true ) ) $ids[] = $u;
		}
		$sort  = (string) ( $s['sort_mode'] ?? 'custom' );
		$group = (string) ( $s['group_by'] ?? 'none' );
		return [
			'id'             => $id,
			'name'           => (string) ( $s['name'] ?? '' ),
			'slug'           => (string) ( $s['slug'] ?? '' ),
			'description'    => (string) ( $s['description'] ?? '' ),
			'reference_ids'  => $ids,
			'sort_mode'      => isset( self::SORTS[ $sort ] ) ? $sort : 'custom',
			'group_by'       => isset( self::GROUPS[ $group ] ) ? $group : 'none',
			'citation_style' => sanitize_key( (string) ( $s['citation_style'] ?? '' ) ),
			'owner'          => max( 0, (int) ( $s['owner'] ?? 0 ) ),
			'created_at'     => (string) ( $s['created_at'] ?? '' ),
			'updated_at'     => (string) ( $s['updated_at'] ?? '' ),
		];
	}

	/**
	 * Creates a set (no id) or updates one. The order of reference_ids is the custom order.
	 *
	 * @return int|WP_Error The set's id.
	 */
	public function save( array $data ) {
		$sets = $this->all();
		$id   = (int) ( $data['id'] ?? 0 );
		if ( $id && ! isset( $sets[ $id ] ) ) {
			return new WP_Error( 'citekit_refset_missing', 'That reference set no longer exists.' );
		}
		$name = trim( sanitize_text_field( (string) ( $data['name'] ?? '' ) ) );
		if ( '' === $name ) {
			return new WP_Error( 'citekit_refset_name', 'Give the set a name.' );
		}
		if ( ! $id ) {
			$id = $sets ? max( array_keys( $sets ) ) + 1 : 1;
		}
		$now  = gmdate( 'c' );
		$prev = $sets[ $id ] ?? null;
		// A new set belongs to whoever made it; an existing one keeps its owner unless it is handed on.
		$owner = array_key_exists( 'owner', $data ) && null !== $data['owner'] ? (int) $data['owner'] : (int) ( $prev['owner'] ?? get_current_user_id() );
		$slug = sanitize_title( (string) ( $data['slug'] ?? '' ) );
		if ( '' === $slug ) $slug = sanitize_title( $name );
		$set  = $this->normalize( [
			'name'           => $name,
			'slug'           => $this->unique_slug( $slug, $id ),
			'description'    => sanitize_textarea_field( (string) ( $data['description'] ?? '' ) ),
			'reference_ids'  => array_map( 'sanitize_text_field', (array) ( $data['reference_ids'] ?? [] ) ),
			'sort_mode'      => (string) ( $data['sort_mode'] ?? 'custom' ),
			'group_by'       => (string) ( $data['group_by'] ?? 'none' ),
			'citation_style' => (string) ( $data['citation_style'] ?? '' ),
			'owner'          => $owner,
			'created_at'     => $prev['created_at'] ?? $now,
			'updated_at'     => $now,
		], $id );
		$sets[ $id ] = $set;
		$this->store( $sets );
		return $id;
	}

	/** Deletes a set. The references in it stay in the library. */
	public function delete( int $id ): bool {
		$sets = $this->all();
		if ( ! isset( $sets[ $id ] ) ) return false;
		unset( $sets[ $id ] );
		$this->store( $sets );
		return true;
	}

	/** @return int|WP_Error The new set's id. */
	public function duplicate( int $id ) {
		$set = $this->all()[ $id ] ?? null;
		if ( ! $set ) return new WP_Error( 'citekit_refset_missing', 'That reference set no longer exists.' );
		$copy         = $set;
		$copy['id']   = 0;
		$copy['name'] = $set['name'] . ' Copy';
		$copy['slug'] = '';
		$copy['owner'] = get_current_user_id();
		return $this->save( $copy );
	}

	private function unique_slug( string $slug, int $id ): string {
		if ( '' === $slug ) $slug = 'set';
		// A slug made of digits would read as a set number in [reference_set id="…"].
		if ( ctype_digit( $slug ) ) $slug = 'set-' . $slug;
		$taken = [];
		foreach ( $this->all() as $other ) {
			if ( $other['id'] !== $id ) $taken[ $other['slug'] ] = true;
		}
		$base = $slug;
		$n    = 2;
		while ( isset( $taken[ $slug ] ) ) $slug = $base . '-' . $n++;
		return $slug;
	}

	public function on_user_deleted( $id, $reassign = null ): void {
		$id = (int) $id;
		if ( $id <= 0 ) return;
		$sets    = $this->all();
		$changed = false;
		foreach ( $sets as $k => $set ) {
			if ( $set['owner'] !== $id ) continue;
			$sets[ $k ]['owner'] = (int) $reassign > 0 ? (int) $reassign : 0;
			$changed = true;
		}
		if ( $changed ) $this->store( $sets );
	}

	/* ------------------------------------------------------------- Permissions */

	/** Whether the current user can open the Reference Sets screen. */
	public static function can_use(): bool {
		return current_user_can( CiteKit_Roles::CREATE_SETS ) || current_user_can( CiteKit_Roles::EDIT_SETS );
	}

	/** Whether the current user can change or delete a set: any set, or one they made. */
	public function can_edit( array $set ): bool {
		if ( current_user_can( CiteKit_Roles::EDIT_SETS ) ) return true;
		$me = get_current_user_id();
		return $me > 0 && $set['owner'] === $me && current_user_can( CiteKit_Roles::CREATE_SETS );
	}

	/** Who made a set, for the list. */
	public function owner_name( array $set ): string {
		if ( $set['owner'] <= 0 ) return '';
		$u = get_userdata( $set['owner'] );
		return $u ? (string) $u->display_name : '';
	}

	/** People a set can be handed to: anyone who can create sets, plus its current owner. */
	private function owner_choices( int $current ): array {
		$out = [];
		$users = get_users( [ 'capability' => [ 'edit_posts' ], 'fields' => [ 'ID', 'display_name' ], 'orderby' => 'display_name', 'number' => 500 ] );
		foreach ( (array) $users as $u ) {
			$uid = (int) $u->ID;
			if ( $uid === $current || user_can( $uid, CiteKit_Roles::CREATE_SETS ) ) $out[ $uid ] = (string) $u->display_name;
		}
		if ( $current > 0 && ! isset( $out[ $current ] ) ) {
			$cu = get_userdata( $current );
			if ( $cu ) $out[ $current ] = (string) $cu->display_name;
		}
		return $out;
	}

	/** Every reference id that belongs to at least one set. */
	public function member_ids(): array {
		$ids = [];
		foreach ( $this->all() as $set ) {
			foreach ( $set['reference_ids'] as $u ) $ids[ $u ] = true;
		}
		return $ids;
	}

	public function on_reference_renamed( $old, $new ): void {
		$old = (string) $old; $new = (string) $new;
		if ( '' === $old || '' === $new || $old === $new ) return;
		$sets    = $this->all();
		$changed = false;
		foreach ( $sets as $id => $set ) {
			$pos = array_search( $old, $set['reference_ids'], true );
			if ( false === $pos ) continue;
			$ids = $set['reference_ids'];
			if ( in_array( $new, $ids, true ) ) {
				unset( $ids[ $pos ] );
			} else {
				$ids[ $pos ] = $new;
			}
			$sets[ $id ]['reference_ids'] = array_values( $ids );
			$changed = true;
		}
		if ( $changed ) $this->store( $sets );
	}

	public function on_reference_deleted( $uuid ): void {
		$uuid    = (string) $uuid;
		$sets    = $this->all();
		$changed = false;
		foreach ( $sets as $id => $set ) {
			if ( ! in_array( $uuid, $set['reference_ids'], true ) ) continue;
			$sets[ $id ]['reference_ids'] = array_values( array_diff( $set['reference_ids'], [ $uuid ] ) );
			$changed = true;
		}
		if ( $changed ) $this->store( $sets );
	}

	/* ---------------------------------------------------------------- Rendering */

	/**
	 * [reference_set id="my-publications"]
	 * Optional: title, description, style, sort, group, open="0".
	 */
	public function shortcode( $atts ): string {
		$atts = shortcode_atts( [
			'id'          => '',
			'title'       => null,
			'description' => null,
			'style'       => '',
			'sort'        => '',
			'group'       => '',
			'open'        => '1',
		], (array) $atts, 'reference_set' );
		return $this->render( $atts );
	}

	/** Shared by the shortcode and the block. */
	public function render( array $a ): string {
		$set = $this->get( $a['id'] ?? '' );
		if ( ! $set ) return '';

		$sort  = (string) ( $a['sort'] ?? '' );
		$group = (string) ( $a['group'] ?? '' );
		$style = trim( (string) ( $a['style'] ?? '' ) );
		$sort  = isset( self::SORTS[ $sort ] ) ? $sort : $set['sort_mode'];
		$group = isset( self::GROUPS[ $group ] ) ? $group : $set['group_by'];
		if ( '' === $style ) $style = $set['citation_style'];

		$found = $this->manager->references_by_ids( $set['reference_ids'] );
		$rows  = [];
		foreach ( $set['reference_ids'] as $u ) {
			if ( isset( $found[ $u ] ) ) $rows[] = $found[ $u ];
		}
		if ( ! $rows ) return '';

		$list_style = $this->manager->list_style( $style );
		$rows       = $this->sort_rows( $rows, $sort, $list_style );
		$groups     = $this->group_rows( $rows, $group, $sort );

		$title = isset( $a['title'] ) && null !== $a['title'] ? trim( (string) $a['title'] ) : $set['name'];
		$desc  = isset( $a['description'] ) && null !== $a['description'] ? trim( (string) $a['description'] ) : $set['description'];
		$open  = ! in_array( strtolower( (string) ( $a['open'] ?? '1' ) ), [ '0', 'false', 'no', 'closed' ], true );

		return $this->manager->render_reference_list( $title !== '' ? $title : $set['name'], $desc, $groups, $style, $open, 'ck-reference-set--' . sanitize_html_class( $set['slug'] ) );
	}

	/**
	 * Sorts library rows. Sources without the field being sorted on (no year, title or
	 * author) go last, in either direction; ties keep the set's own order.
	 */
	public function sort_rows( array $rows, string $sort, string $style ): array {
		if ( 'custom' === $sort || ! isset( self::SORTS[ $sort ] ) ) return array_values( $rows );
		$keyed = [];
		foreach ( array_values( $rows ) as $i => $r ) {
			$keyed[] = [ 'i' => $i, 'r' => $r, 'f' => $this->manager->list_sort_fields( $r, $style ) ];
		}
		usort( $keyed, static function ( $a, $b ) use ( $sort ) {
			$fa = $a['f']; $fb = $b['f'];
			switch ( $sort ) {
				case 'year_desc':
				case 'year_asc':
					$ea = '' === $fa['year']; $eb = '' === $fb['year'];
					if ( $ea !== $eb ) return $ea ? 1 : -1;
					$c = 'year_asc' === $sort ? strcmp( $fa['year'], $fb['year'] ) : strcmp( $fb['year'], $fa['year'] );
					if ( $c ) return $c;
					$c = strcmp( $fa['author'], $fb['author'] ) ?: strcmp( $fa['title'], $fb['title'] );
					break;
				case 'title_asc':
				case 'title_desc':
					$ea = '' === $fa['title']; $eb = '' === $fb['title'];
					if ( $ea !== $eb ) return $ea ? 1 : -1;
					$c = 'title_asc' === $sort ? strnatcmp( $fa['title'], $fb['title'] ) : strnatcmp( $fb['title'], $fa['title'] );
					break;
				default: // author_asc
					$ea = '' === $fa['author']; $eb = '' === $fb['author'];
					if ( $ea !== $eb ) return $ea ? 1 : -1;
					$c = strcmp( $fa['author'], $fb['author'] ) ?: strcmp( $fb['year'], $fa['year'] ) ?: strnatcmp( $fa['title'], $fb['title'] );
			}
			return $c ?: $a['i'] <=> $b['i'];
		} );
		return array_column( $keyed, 'r' );
	}

	/**
	 * Splits sorted rows under headings. Years run newest first unless the set sorts
	 * oldest first, with sources that have no year last; source types follow a fixed order.
	 *
	 * @return array<int, array{heading:string, rows:array}>
	 */
	public function group_rows( array $rows, string $group, string $sort ): array {
		if ( 'year' !== $group && 'type' !== $group ) return [ [ 'heading' => '', 'rows' => array_values( $rows ) ] ];
		$buckets = [];
		foreach ( $rows as $r ) {
			if ( 'year' === $group ) {
				$f   = $this->manager->list_sort_fields( $r, '' );
				$key = '' !== $f['year'] ? $f['year'] : '';
			} else {
				$key = (string) ( $r->source_type ?? '' ) ?: 'webpage';
			}
			$buckets[ $key ][] = $r;
		}
		$keys = array_keys( $buckets );
		if ( 'year' === $group ) {
			usort( $keys, static function ( $a, $b ) use ( $sort ) {
				$a = (string) $a; $b = (string) $b;
				if ( '' === $a || '' === $b ) return '' === $a ? ( '' === $b ? 0 : 1 ) : -1;
				return 'year_asc' === $sort ? strcmp( $a, $b ) : strcmp( $b, $a );
			} );
		} else {
			$order = array_flip( array_keys( self::TYPE_HEADINGS ) );
			usort( $keys, static function ( $a, $b ) use ( $order ) {
				return ( $order[ $a ] ?? 99 ) <=> ( $order[ $b ] ?? 99 ) ?: strcmp( (string) $a, (string) $b );
			} );
		}
		$labels = $this->manager->source_type_labels();
		$out    = [];
		foreach ( $keys as $k ) {
			$k = (string) $k;
			if ( 'year' === $group ) {
				$heading = '' !== $k ? $k : __( 'No date', 'citation-reference-manager' );
			} else {
				$heading = self::TYPE_HEADINGS[ $k ] ?? ( $labels[ $k ] ?? ucfirst( $k ) );
			}
			$out[] = [ 'heading' => $heading, 'rows' => $buckets[ $k ] ];
		}
		return $out;
	}

	/* -------------------------------------------------------------------- Admin */

	public function add_menu(): void {
		$cap = current_user_can( CiteKit_Roles::EDIT_SETS ) ? CiteKit_Roles::EDIT_SETS : CiteKit_Roles::CREATE_SETS;
		add_submenu_page( 'citekit-library', 'Reference Sets', 'Reference Sets', $cap, self::PAGE, [ $this, 'render_page' ] );
	}

	private static function asset_version( string $rel ) {
		$path = plugin_dir_path( __DIR__ ) . ltrim( $rel, '/' );
		return file_exists( $path ) ? (string) filemtime( $path ) : CiteKit_Manager::VERSION;
	}

	public function enqueue( string $hook ): void {
		if ( ! str_contains( $hook, self::PAGE ) ) return;
		$base = plugin_dir_url( __DIR__ );
		wp_enqueue_style( 'citekit-reference-sets', $base . 'assets/css/reference-sets.css', [ 'citekit-admin-fonts' ], self::asset_version( 'assets/css/reference-sets.css' ) );
		wp_enqueue_script( 'citekit-reference-sets', $base . 'assets/js/reference-sets.js', [], self::asset_version( 'assets/js/reference-sets.js' ), true );
		wp_localize_script( 'citekit-reference-sets', 'citekitRefSets', [
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'citekit_refset_search' ),
		] );
	}

	private function page_url( array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => self::PAGE ], $args ), admin_url( 'admin.php' ) );
	}

	private function notice( string $type, string $text ): void {
		set_transient( 'citekit_refset_notice_' . get_current_user_id(), [ 'type' => $type, 'text' => $text ], 60 );
	}

	private function finish( array $args ): void {
		wp_safe_redirect( $this->page_url( $args ) );
		exit;
	}

	public function handle_save(): void {
		check_admin_referer( 'citekit_refset_save' );
		$id   = (int) ( $_POST['id'] ?? 0 );
		$prev = $id ? ( $this->all()[ $id ] ?? null ) : null;
		$ok   = $prev ? $this->can_edit( $prev ) : ( $id ? self::can_use() : current_user_can( CiteKit_Roles::CREATE_SETS ) );
		if ( ! $ok ) wp_die( esc_html__( 'You are not allowed to edit this reference set.', 'citation-reference-manager' ), 403 );
		// Handing a set to someone else is for people who can edit every set.
		$owner = null;
		if ( isset( $_POST['owner'] ) && current_user_can( CiteKit_Roles::EDIT_SETS ) ) {
			$owner = max( 0, (int) $_POST['owner'] );
			if ( $owner && ! get_userdata( $owner ) ) $owner = null;
		}
		$res = $this->save( [
			'owner'          => $owner,
			'id'             => $id,
			'name'           => wp_unslash( $_POST['name'] ?? '' ),
			'slug'           => wp_unslash( $_POST['slug'] ?? '' ),
			'description'    => wp_unslash( $_POST['description'] ?? '' ),
			'reference_ids'  => array_map( 'wp_unslash', (array) ( $_POST['reference_ids'] ?? [] ) ),
			'sort_mode'      => sanitize_key( wp_unslash( $_POST['sort_mode'] ?? 'custom' ) ),
			'group_by'       => sanitize_key( wp_unslash( $_POST['group_by'] ?? 'none' ) ),
			'citation_style' => sanitize_key( wp_unslash( $_POST['citation_style'] ?? '' ) ),
		] );
		if ( is_wp_error( $res ) ) {
			$this->notice( 'error', $res->get_error_message() );
			$this->finish( $id ? [ 'edit' => $id ] : [ 'new' => 1 ] );
		}
		$this->notice( 'success', $id ? 'Reference set saved.' : 'Reference set created.' );
		$this->finish( [ 'edit' => $res ] );
	}

	public function handle_delete(): void {
		$id = (int) ( $_GET['id'] ?? 0 );
		check_admin_referer( 'citekit_refset_delete_' . $id );
		$set = $this->all()[ $id ] ?? null;
		if ( $set && ! $this->can_edit( $set ) ) wp_die( esc_html__( 'You are not allowed to delete this reference set.', 'citation-reference-manager' ), 403 );
		if ( $set && $this->delete( $id ) ) {
			$this->notice( 'success', sprintf( '“%s” deleted. Its references are still in your library.', $set['name'] ) );
		}
		$this->finish( [] );
	}

	public function handle_duplicate(): void {
		if ( ! current_user_can( CiteKit_Roles::CREATE_SETS ) ) wp_die( esc_html__( 'You are not allowed to edit reference sets.', 'citation-reference-manager' ), 403 );
		$id = (int) ( $_GET['id'] ?? 0 );
		check_admin_referer( 'citekit_refset_duplicate_' . $id );
		$res = $this->duplicate( $id );
		if ( is_wp_error( $res ) ) {
			$this->notice( 'error', $res->get_error_message() );
			$this->finish( [] );
		}
		$this->notice( 'success', 'Reference set duplicated.' );
		$this->finish( [ 'edit' => $res ] );
	}

	/** Library search for the set editor: title, author, DOI, PubMed ID, ISBN, link or citation id. */
	public function ajax_search(): void {
		check_ajax_referer( 'citekit_refset_search', 'nonce' );
		if ( ! self::can_use() ) wp_send_json_error( null, 403 );
		global $wpdb;
		$t = $wpdb->prefix . 'citekit_citations';
		$q    = trim( sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) ) );
		$tag  = class_exists( 'CiteKit_Tags' ) && CiteKit_Tags::editable() ? CiteKit_Tags::slug( sanitize_text_field( wp_unslash( $_POST['tag'] ?? '' ) ) ) : '';
		$tags = class_exists( 'CiteKit_Tags' ) && CiteKit_Tags::editable() && $this->has_tags_column();
		$where = [];
		$args  = [];
		if ( '' !== $q ) {
			$like  = '%' . $wpdb->esc_like( $q ) . '%';
			$cols  = [ 'title', 'author', 'doi', 'pmid', 'isbn', 'url', 'uuid' ];
			$parts = array_map( static fn( $c ) => "$c LIKE %s", $cols );
			$args  = array_fill( 0, count( $cols ), $like );
			if ( $tags ) {
				// Typing a tag's name finds the references that have it.
				$parts[] = 'tags LIKE %s';
				$args[]  = '%,' . $wpdb->esc_like( CiteKit_Tags::slug( $q ) ) . '%';
			}
			$where[] = '( ' . implode( ' OR ', $parts ) . ' )';
		}
		if ( '' !== $tag && $tags ) {
			$where[] = 'tags LIKE %s';
			$args[]  = '%,' . $wpdb->esc_like( $tag ) . ',%';
		}
		$sql  = "SELECT uuid, title, author, year, issued, source_type, doi FROM `$t`" . ( $where ? ' WHERE ' . implode( ' AND ', $where ) : '' ) . ' ORDER BY title LIMIT ' . ( '' !== $tag ? 500 : 40 );
		$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql );
		$out = [];
		foreach ( (array) $rows as $r ) $out[] = $this->picker_item( $r );
		wp_send_json_success( [ 'items' => $out ] );
	}

	private function has_tags_column(): bool {
		return version_compare( (string) get_option( 'citekit_db_version', '0' ), '4.5.0', '>=' );
	}

	private function picker_item( $r ): array {
		$labels = $this->manager->source_type_labels();
		$type   = (string) ( $r->source_type ?? '' );
		$year   = '';
		foreach ( [ 'issued', 'year' ] as $k ) {
			if ( ! empty( $r->$k ) && preg_match( '/\d{4}/', (string) $r->$k, $m ) ) { $year = $m[0]; break; }
		}
		return [
			'id'     => (string) $r->uuid,
			'title'  => trim( (string) ( $r->title ?? '' ) ),
			'author' => trim( (string) ( $r->author ?? '' ) ),
			'year'   => $year,
			'type'   => $labels[ $type ] ?? '',
			'doi'    => trim( (string) ( $r->doi ?? '' ) ),
		];
	}

	public function render_page(): void {
		if ( ! self::can_use() ) return;
		$key    = 'citekit_refset_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( $notice ) delete_transient( $key );

		$editing = null;
		$view    = 'list';
		if ( ! empty( $_GET['edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$editing = $this->all()[ (int) $_GET['edit'] ] ?? null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $editing && ! $this->can_edit( $editing ) ) {
				$notice  = [ 'type' => 'warning', 'text' => sprintf( '“%s” was made by someone else, so you can use it in your posts but not change it.', $editing['name'] ) ];
				$editing = null;
			}
			$view    = $editing ? 'form' : 'list';
		}
		$can_create = current_user_can( CiteKit_Roles::CREATE_SETS );
		if ( ! empty( $_GET['new'] ) && $can_create ) $view = 'form'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'list' === $view && 'shortcode' === sanitize_key( (string) ( $_GET['tab'] ?? '' ) ) ) $view = 'shortcode'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap ck-sets-page">
			<?php CiteKit_Manager::masthead(); ?>
			<div class="ck-page-header">
				<div>
					<h1 class="ck-page-title"><?php echo 'form' === $view ? esc_html( $editing ? $editing['name'] : 'Add Reference Set' ) : 'Reference Sets'; ?></h1>
					<p class="ck-page-description">Reference Sets are reusable groups of references from your library. Use them for publication lists, reading lists, project sources and other curated reference collections.</p>
				</div>
				<div class="ck-page-actions">
					<?php if ( 'form' === $view ) : ?>
						<a class="ck-button" href="<?php echo esc_url( $this->page_url() ); ?>">All sets</a>
					<?php elseif ( $can_create ) : ?>
						<a class="ck-button ck-button--primary" href="<?php echo esc_url( $this->page_url( [ 'new' => 1 ] ) ); ?>">
							<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M8 3v10M3 8h10"/></svg>
							Add Reference Set
						</a>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( $notice ) : ?>
				<div class="ck-notice ck-notice--<?php echo esc_attr( $notice['type'] ); ?>" role="status"><?php echo esc_html( $notice['text'] ); ?></div>
			<?php endif; ?>

			<?php if ( 'form' !== $view ) : ?>
				<nav class="ck-tabs" aria-label="Reference Sets">
					<a class="ck-tab<?php echo 'list' === $view ? ' is-on' : ''; ?>" href="<?php echo esc_url( $this->page_url() ); ?>"<?php echo 'list' === $view ? ' aria-current="page"' : ''; ?>>
						<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="M4 5.5h12M4 10h12M4 14.5h8"/></svg>Sets
					</a>
					<a class="ck-tab<?php echo 'shortcode' === $view ? ' is-on' : ''; ?>" href="<?php echo esc_url( $this->page_url( [ 'tab' => 'shortcode' ] ) ); ?>"<?php echo 'shortcode' === $view ? ' aria-current="page"' : ''; ?>>
						<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7.5 4H5v12h2.5M12.5 4H15v12h-2.5"/></svg>Shortcode attributes
					</a>
				</nav>
			<?php endif; ?>

			<?php
			if ( 'form' === $view ) {
				$this->render_form( $editing );
			} elseif ( 'shortcode' === $view ) {
				$this->render_attributes();
			} else {
				$this->render_list();
			}
			?>
		</div>
		<?php
	}

	/** Everything [reference_set] accepts, with its values and an example of each. */
	public function attributes(): array {
		$styles = [];
		foreach ( $this->manager->style_options_for_panel() as $o ) {
			if ( '' !== $o['value'] ) $styles[] = $o['value'];
		}
		$sets = $this->all();
		$eg   = $sets ? reset( $sets )['slug'] : 'my-publications';
		return [
			[ 'id', true, 'Which set to show: its shortcode ID, or its number.', 'The shortcode ID shown beside each set', 'id="' . $eg . '"' ],
			[ 'title', false, 'The heading above the list.', 'Any text. Without it, the set\'s name', 'title="Selected publications"' ],
			[ 'description', false, 'The line under the heading. description="" shows none.', 'Any text. Without it, the set\'s description', 'description="Peer-reviewed articles, newest first."' ],
			[ 'sort', false, 'The order of the list on this page, instead of the set\'s own.', implode( ' · ', array_keys( self::SORTS ) ), 'sort="year_desc"' ],
			[ 'group', false, 'Headings to group the list under, instead of the set\'s own.', implode( ' · ', array_keys( self::GROUPS ) ), 'group="year"' ],
			[ 'style', false, 'The citation style for this list (CiteKit Premium).', implode( ' · ', $styles ), 'style="apa"' ],
			[ 'open', false, 'Whether the list starts open. open="0" shows only its heading until a reader opens it.', '1 (the default) · 0', 'open="0"' ],
		];
	}

	private function render_attributes(): void {
		$sets = $this->all();
		$eg   = $sets ? reset( $sets )['slug'] : 'my-publications';
		$copy = static function ( string $text ): string {
			return '<span class="ck-code-copy"><code>' . esc_html( $text ) . '</code>'
			     . '<button type="button" class="ck-copy" data-copy="' . esc_attr( $text ) . '" aria-label="' . esc_attr( 'Copy ' . $text ) . '"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5.5" y="5.5" width="8" height="8" rx="1.5"/><path d="M10.5 5.5V3.5a1 1 0 0 0-1-1h-6a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2"/></svg></button></span>';
		};
		$labels = [
			'custom' => 'your own order', 'year_desc' => 'newest first', 'year_asc' => 'oldest first',
			'title_asc' => 'title A–Z', 'title_desc' => 'title Z–A', 'author_asc' => 'author A–Z',
			'none' => 'no headings', 'year' => 'by year', 'type' => 'by source type',
		];
		?>
		<div class="ck-card">
			<table class="ck-sets-table ck-attr-table">
				<thead><tr><th scope="col">Attribute</th><th scope="col">What it does</th><th scope="col">Values</th><th scope="col">Example</th></tr></thead>
				<tbody>
				<?php foreach ( $this->attributes() as [ $name, $required, $what, $values, $example ] ) : ?>
					<tr>
						<td><code class="ck-attr"><?php echo esc_html( $name ); ?></code><?php echo $required ? ' <span class="ck-req-tag">Required</span>' : ''; ?></td>
						<td><?php echo esc_html( $what ); ?></td>
						<td class="ck-attr-values">
							<?php
							if ( in_array( $name, [ 'sort', 'group' ], true ) ) {
								$keys = 'sort' === $name ? array_keys( self::SORTS ) : array_keys( self::GROUPS );
								echo '<ul>';
								foreach ( $keys as $k ) echo '<li><code>' . esc_html( $k ) . '</code> ' . esc_html( $labels[ $k ] ?? '' ) . '</li>';
								echo '</ul>';
							} else {
								echo esc_html( $values );
							}
							?>
						</td>
						<td><?php echo $copy( '[reference_set id="' . $eg . '"' . ( 'id' !== $name ? ' ' . $example : '' ) . ']' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $copy ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<div class="ck-card ck-attr-eg">
			<div class="ck-card__header"><h2 class="ck-card__title">Putting them together</h2></div>
			<div class="ck-card__body">
				<p>A publication list, newest first under each year, with its own heading:</p>
				<?php echo $copy( '[reference_set id="' . $eg . '" sort="year_desc" group="year" title="Publications"]' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $copy ?>
				<p>The same set as a reading list, alphabetical by author, starting closed:</p>
				<?php echo $copy( '[reference_set id="' . $eg . '" sort="author_asc" group="none" title="Further reading" description="" open="0"]' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $copy ?>
				<p>In the block editor, the <strong>Reference Set</strong> block has the same choices in its settings.</p>
			</div>
		</div>
		<?php
	}

	private function shortcode_for( array $set ): string {
		return '[reference_set id="' . $set['slug'] . '"]';
	}

	private function render_list(): void {
		$sets = $this->all();
		?>
		<div class="ck-card">
			<?php if ( ! $sets ) : ?>
				<div class="ck-card__body ck-empty">
					<span class="ck-empty__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6.5h11M4 11.5h11M4 16.5h7"/><path d="M18 14v6M15 17h6"/></svg></span>
					<p class="ck-empty__title">No reference sets yet</p>
					<p>Pick references from your library, choose how they're ordered, and show the list on any page with a shortcode or the Reference Set block.</p>
					<?php if ( current_user_can( CiteKit_Roles::CREATE_SETS ) ) : ?>
					<p class="ck-empty__actions"><a class="ck-button ck-button--primary" href="<?php echo esc_url( $this->page_url( [ 'new' => 1 ] ) ); ?>">Add Reference Set</a></p>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<table class="ck-sets-table">
					<thead>
						<tr>
							<th scope="col">Set</th>
							<th scope="col" class="ck-num">References</th>
							<th scope="col">Sort</th>
							<th scope="col">Made by</th>
							<th scope="col">Shortcode</th>
							<th scope="col"><span class="screen-reader-text">Actions</span></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $sets as $set ) :
						$edit = $this->page_url( [ 'edit' => $set['id'] ] );
						$dup  = wp_nonce_url( admin_url( 'admin-post.php?action=citekit_refset_duplicate&id=' . $set['id'] ), 'citekit_refset_duplicate_' . $set['id'] );
						$del  = wp_nonce_url( admin_url( 'admin-post.php?action=citekit_refset_delete&id=' . $set['id'] ), 'citekit_refset_delete_' . $set['id'] );
						$n    = count( $set['reference_ids'] );
						$mine = $this->can_edit( $set );
						$who  = $this->owner_name( $set );
						?>
						<tr>
							<td>
								<?php if ( $mine ) : ?>
									<a class="ck-set-name" href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( $set['name'] ); ?></a>
								<?php else : ?>
									<span class="ck-set-name"><?php echo esc_html( $set['name'] ); ?></span>
								<?php endif; ?>
								<?php if ( '' !== $set['description'] ) : ?><p class="ck-set-desc"><?php echo esc_html( $set['description'] ); ?></p><?php endif; ?>
							</td>
							<td class="ck-num"><?php echo esc_html( number_format_i18n( $n ) ); ?></td>
							<td><?php echo esc_html( self::SORTS[ $set['sort_mode'] ] ); ?><?php echo 'none' !== $set['group_by'] ? esc_html( ', by ' . strtolower( self::GROUPS[ $set['group_by'] ] ) ) : ''; ?></td>
							<td><?php echo '' !== $who ? esc_html( $set['owner'] === get_current_user_id() ? 'You' : $who ) : 'No one recorded'; ?></td>
							<td>
								<span class="ck-code-copy">
									<code><?php echo esc_html( $this->shortcode_for( $set ) ); ?></code>
									<button type="button" class="ck-copy" data-copy="<?php echo esc_attr( $this->shortcode_for( $set ) ); ?>" aria-label="<?php echo esc_attr( sprintf( 'Copy the shortcode for %s', $set['name'] ) ); ?>">
										<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5.5" y="5.5" width="8" height="8" rx="1.5"/><path d="M10.5 5.5V3.5a1 1 0 0 0-1-1h-6a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2"/></svg>
									</button>
								</span>
							</td>
							<td class="ck-row-actions">
								<?php if ( $mine ) : ?><a href="<?php echo esc_url( $edit ); ?>">Edit</a><?php endif; ?>
								<?php if ( current_user_can( CiteKit_Roles::CREATE_SETS ) ) : ?><a href="<?php echo esc_url( $dup ); ?>">Duplicate</a><?php endif; ?>
								<?php if ( $mine ) : ?><a class="ck-danger" href="<?php echo esc_url( $del ); ?>" data-confirm="<?php echo esc_attr( sprintf( 'Delete “%s”? Its references stay in your library.', $set['name'] ) ); ?>">Delete</a><?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_form( ?array $set ): void {
		$set = $set ?? $this->normalize( [], 0 );
		$found   = $this->manager->references_by_ids( $set['reference_ids'] );
		$missing = count( array_diff( $set['reference_ids'], array_keys( $found ) ) );
		$premium = CiteKit_Manager::licensed();
		$styles  = $this->manager->style_options_for_panel();
		?>
		<?php if ( $missing ) : ?>
			<div class="ck-notice ck-notice--warning" role="status">
				<?php echo esc_html( sprintf( _n( '%d reference in this set no longer exists in the Reference Library. Saving the set removes it.', '%d references in this set no longer exist in the Reference Library. Saving the set removes them.', $missing, 'citation-reference-manager' ), $missing ) ); ?>
			</div>
		<?php endif; ?>
		<form class="ck-set-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="citekit_refset_save">
			<input type="hidden" name="id" value="<?php echo esc_attr( $set['id'] ); ?>">
			<?php wp_nonce_field( 'citekit_refset_save' ); ?>

			<div class="ck-set-grid">
				<div class="ck-card">
					<div class="ck-card__header">
						<h2 class="ck-card__title" id="ck-set-refs-h">References <span class="ck-count" data-set-count><?php echo esc_html( count( $found ) ); ?></span></h2>
					</div>
					<div class="ck-card__body">
						<ol class="ck-set-refs" data-set-refs aria-labelledby="ck-set-refs-h">
							<?php foreach ( $set['reference_ids'] as $u ) :
								if ( ! isset( $found[ $u ] ) ) continue;
								$it = $this->picker_item( $found[ $u ] );
								$this->selected_row( $it );
							endforeach; ?>
						</ol>
						<p class="ck-set-empty" data-set-empty<?php echo $found ? ' hidden' : ''; ?>>No references in this set yet. Find them in your library below.</p>
						<p class="ck-set-order-note" data-order-note<?php echo 'custom' === $set['sort_mode'] ? ' hidden' : ''; ?>>The list is shown in <strong data-order-name><?php echo esc_html( self::SORTS[ $set['sort_mode'] ] ); ?></strong> order. Choose <strong>Custom order</strong> to arrange it yourself.</p>

						<div class="ck-set-find">
							<label class="ck-label" for="ck-set-search">Add from your library</label>
							<div class="ck-search">
								<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="7" cy="7" r="4.5"/><path d="M10.5 10.5 14 14"/></svg>
								<input id="ck-set-search" class="ck-input" type="search" autocomplete="off" placeholder="Search by title, author, DOI, PubMed ID, ISBN, link or citation ID" data-set-search>
							</div>
							<?php $tag_defs = class_exists( 'CiteKit_Tags' ) && CiteKit_Tags::editable() ? CiteKit_Tags::instance()->definitions() : []; ?>
							<?php if ( $tag_defs ) : ?>
								<label class="screen-reader-text" for="ck-set-tag">Filter by tag</label>
								<select id="ck-set-tag" class="ck-input ck-set-tagfilter" data-set-tag>
									<option value="">Filter by tag</option>
									<?php foreach ( $tag_defs as $slug => $label ) : ?>
										<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							<?php endif; ?>
							<ul class="ck-set-results" data-set-results aria-live="polite"></ul>
						</div>
					</div>
				</div>

				<div class="ck-card ck-set-side">
					<div class="ck-card__body">
						<div class="ck-field">
							<label class="ck-label" for="ck-set-name">Set name <span class="ck-req" aria-hidden="true">*</span></label>
							<input id="ck-set-name" class="ck-input" type="text" name="name" required value="<?php echo esc_attr( $set['name'] ); ?>" placeholder="My Publications">
						</div>
						<div class="ck-field">
							<label class="ck-label" for="ck-set-desc">Description</label>
							<textarea id="ck-set-desc" class="ck-input ck-textarea" name="description" rows="3"><?php echo esc_textarea( $set['description'] ); ?></textarea>
							<p class="ck-help">Shown above the list.</p>
						</div>
						<div class="ck-field">
							<label class="ck-label" for="ck-set-sort">Sort</label>
							<select id="ck-set-sort" class="ck-input" name="sort_mode" data-set-sort>
								<?php foreach ( self::SORTS as $k => $label ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $set['sort_mode'], $k ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="ck-help">Sources without a year, title or author go last.</p>
						</div>
						<div class="ck-field">
							<label class="ck-label" for="ck-set-group">Group by</label>
							<select id="ck-set-group" class="ck-input" name="group_by">
								<?php foreach ( self::GROUPS as $k => $label ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $set['group_by'], $k ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="ck-field">
							<label class="ck-label" for="ck-set-style">Citation style</label>
							<?php if ( $premium ) : ?>
								<select id="ck-set-style" class="ck-input" name="citation_style">
									<?php foreach ( $styles as $o ) : ?>
										<option value="<?php echo esc_attr( $o['value'] ); ?>" <?php selected( $set['citation_style'], $o['value'] ); ?>><?php echo esc_html( '' === $o['value'] ? 'Use site citation style' : $o['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
							<?php else : ?>
								<select id="ck-set-style" class="ck-input" disabled><option><?php echo esc_html( $styles[0]['label'] ?? 'Site default' ); ?></option></select>
								<input type="hidden" name="citation_style" value="<?php echo esc_attr( $set['citation_style'] ); ?>">
								<p class="ck-help">Sets use the site's citation style. CiteKit Premium lets a set use its own.</p>
							<?php endif; ?>
						</div>
						<?php if ( $set['id'] && current_user_can( CiteKit_Roles::EDIT_SETS ) ) : ?>
							<div class="ck-field">
								<label class="ck-label" for="ck-set-owner">Made by</label>
								<select id="ck-set-owner" class="ck-input" name="owner">
									<option value="0" <?php selected( $set['owner'], 0 ); ?>>No one</option>
									<?php foreach ( $this->owner_choices( $set['owner'] ) as $uid => $uname ) : ?>
										<option value="<?php echo esc_attr( $uid ); ?>" <?php selected( $set['owner'], $uid ); ?>><?php echo esc_html( $uname ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="ck-help">Whoever made a set can keep editing it. Choose someone else to hand it over.</p>
							</div>
						<?php endif; ?>
						<div class="ck-field">
							<label class="ck-label" for="ck-set-slug">Shortcode ID</label>
							<input id="ck-set-slug" class="ck-input ck-input--mono" type="text" name="slug" value="<?php echo esc_attr( $set['slug'] ); ?>" placeholder="made from the name">
						</div>
						<?php if ( $set['id'] ) : ?>
							<div class="ck-field">
								<span class="ck-label">Show it on a page</span>
								<span class="ck-code-copy ck-code-copy--block">
									<code><?php echo esc_html( $this->shortcode_for( $set ) ); ?></code>
									<button type="button" class="ck-copy" data-copy="<?php echo esc_attr( $this->shortcode_for( $set ) ); ?>" aria-label="Copy the shortcode">
										<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5.5" y="5.5" width="8" height="8" rx="1.5"/><path d="M10.5 5.5V3.5a1 1 0 0 0-1-1h-6a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2"/></svg>
									</button>
								</span>
								<p class="ck-help">Or add the <strong>Reference Set</strong> block and choose this set.</p>
							</div>
						<?php endif; ?>
					</div>
					<div class="ck-form-footer">
						<button type="submit" class="ck-button ck-button--primary"><?php echo $set['id'] ? 'Save set' : 'Create set'; ?></button>
					</div>
				</div>
			</div>
		</form>
		<template data-set-row-tpl><?php $this->selected_row( [ 'id' => '', 'title' => '', 'author' => '', 'year' => '', 'type' => '', 'doi' => '' ] ); ?></template>
		<?php
	}

	private function selected_row( array $it ): void {
		$meta = trim( implode( ' · ', array_filter( [ $it['author'], $it['year'], $it['type'] ] ) ) );
		?>
		<li class="ck-set-ref" draggable="true" data-id="<?php echo esc_attr( $it['id'] ); ?>">
			<span class="ck-drag" aria-hidden="true"><svg viewBox="0 0 16 16" fill="currentColor"><circle cx="6" cy="4" r="1.2"/><circle cx="10" cy="4" r="1.2"/><circle cx="6" cy="8" r="1.2"/><circle cx="10" cy="8" r="1.2"/><circle cx="6" cy="12" r="1.2"/><circle cx="10" cy="12" r="1.2"/></svg></span>
			<input type="hidden" name="reference_ids[]" value="<?php echo esc_attr( $it['id'] ); ?>">
			<span class="ck-set-ref__text">
				<span class="ck-set-ref__title" data-f="title"><?php echo esc_html( '' !== $it['title'] ? $it['title'] : 'Untitled reference' ); ?></span>
				<span class="ck-set-ref__meta"><span data-f="meta"><?php echo esc_html( $meta ); ?></span> <code data-f="id"><?php echo esc_html( $it['id'] ); ?></code></span>
			</span>
			<span class="ck-set-ref__acts">
				<button type="button" class="ck-icon-btn" data-move="up" aria-label="Move up"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10l4-4 4 4"/></svg></button>
				<button type="button" class="ck-icon-btn" data-move="down" aria-label="Move down"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6l4 4 4-4"/></svg></button>
				<button type="button" class="ck-icon-btn ck-icon-btn--x" data-remove aria-label="Remove from set"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 4l8 8M12 4l-8 8"/></svg></button>
			</span>
		</li>
		<?php
	}

	/** Set names for the block's picker. */
	public function block_options(): array {
		$out = [];
		foreach ( $this->all() as $set ) {
			$out[] = [ 'value' => $set['slug'], 'label' => $set['name'], 'count' => count( $set['reference_ids'] ) ];
		}
		return $out;
	}
}
