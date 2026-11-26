<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Glossary {
	private const TABLE      = 'citekit_glossary';
	// Glossary sets and old term addresses used to have tables of their own; they now live in options.
	private const TABLE_SETS = 'citekit_glossaries';
	private const TABLE_SLUG = 'citekit_glossary_slugs';
	private const OPT_SETS   = 'citekit_glossary_sets';
	private const OPT_SLUGS  = 'citekit_glossary_slug_history';
	private const DB_VERSION = '3.0';
	private const PAGE       = 'citekit-glossary';
	private const LIST_DELIM = '|';

	private const KEYS = [ 'term', 'slug', 'definition', 'aliases', 'concept', 'related', 'examples', 'url' ];

	private static ?self $instance = null;
	private string $hook = '';

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// Glossaries already in posts keep rendering when the Glossary module is off.
		add_shortcode( 'glossary', [ $this, 'sc_glossary' ] );
		if ( ! CiteKit_Modules::on( 'glossary' ) ) {
			return;
		}

		add_action( 'init',                  [ $this, 'maybe_install' ], 5 );
		add_action( 'admin_menu',            [ $this, 'add_menu' ], 20 );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );

		add_action( 'admin_post_citekit_glossary_save',   [ $this, 'handle_save' ] );
		add_action( 'admin_post_citekit_glossary_delete', [ $this, 'handle_delete' ] );
		add_action( 'admin_post_citekit_glossary_import', [ $this, 'handle_import' ] );
		add_action( 'admin_post_citekit_glossary_export', [ $this, 'handle_export' ] );

		add_action( 'wp_ajax_citekit_glossary_link',   [ $this, 'ajax_link' ] );
		add_action( 'wp_ajax_citekit_glossary_lookup', [ $this, 'ajax_lookup' ] );
	}

	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	public function terms_table(): string {
		return $this->table();
	}

	/** Stored glossary sets, keyed by id. */
	private function stored_sets(): array {
		$v = get_option( self::OPT_SETS, [] );
		return is_array( $v ) ? $v : [];
	}

	private function store_sets( array $sets ): bool {
		ksort( $sets );
		return update_option( self::OPT_SETS, $sets, true ) || get_option( self::OPT_SETS ) === $sets;
	}

	/** Old term addresses: [ glossary id => [ slug => term id, or 0 for a removed term ] ]. */
	/* ------------------------------------------------------------------
	 * Old term addresses ("slug history") for every glossary live in one
	 * option row. Every change to it is a locked read-modify-write of that
	 * row, so two glossaries changing at the same time can't overwrite each
	 * other's addresses.
	 *
	 * Batch mode (used by the sheet sync, inside its transaction): the row is
	 * locked when the batch opens, changes are kept in memory, written once
	 * before COMMIT, and hooks are held back until the commit has succeeded.
	 * ------------------------------------------------------------------ */
	private ?array $batch = null;

	private static function is_sqlite(): bool {
		global $wpdb;
		return ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) || ( class_exists( 'WP_SQLite_DB' ) && $wpdb instanceof WP_SQLite_DB );
	}

	/**
	 * Whether every given table can roll back. Fails closed: an engine that can't be
	 * determined counts as unsupported. SQLite is transactional throughout. Sites on an
	 * engine CiteKit doesn't recognise can opt in with the citekit_glossary_sync_transactional
	 * filter (arguments: false, table name, engine name or null).
	 */
	public static function db_transactional( array $tables ): bool {
		global $wpdb;
		if ( self::is_sqlite() ) return true;
		foreach ( $tables as $t ) {
			$wpdb->last_error = '';
			$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( '' !== $wpdb->last_error || null === $engine ) {
				// Hosts that restrict information_schema still answer SHOW TABLE STATUS.
				$wpdb->last_error = '';
				$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $t ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$engine = ( '' === $wpdb->last_error && is_array( $status ) ) ? ( $status['Engine'] ?? null ) : null;
			}
			if ( null === $engine || 'innodb' !== strtolower( (string) $engine ) ) {
				if ( ! apply_filters( 'citekit_glossary_sync_transactional', false, $t, $engine ) ) return false;
			}
		}
		return true;
	}

	/** Makes sure the history row exists, so it can be locked. */
	private function ensure_slug_row(): bool {
		global $wpdb;
		return false !== $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::OPT_SLUGS, serialize( [] ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Reads the history row straight from the database; locks it when asked. Null if the read failed. */
	private function read_slug_row( bool $lock ): ?array {
		global $wpdb;
		$wpdb->last_error = '';
		$sql = $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPT_SLUGS );
		if ( $lock && ! self::is_sqlite() ) $sql .= ' FOR UPDATE'; // SQLite locks the whole database on write instead.
		$raw = $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		if ( '' !== $wpdb->last_error ) return null;
		if ( null === $raw ) return [];
		$v = maybe_unserialize( $raw );
		return is_array( $v ) ? $v : null;
	}

	private function write_slug_row( array $map ): bool {
		global $wpdb;
		$done = $wpdb->query( $wpdb->prepare(
			"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)",
			self::OPT_SLUGS, maybe_serialize( $map )
		) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return false !== $done;
	}

	private function forget_slug_cache(): void {
		wp_cache_delete( self::OPT_SLUGS, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
	}

	/**
	 * Applies $change (by reference) to the history map. In a batch it changes the batch's copy;
	 * otherwise it locks the row, re-reads it, applies the change and writes it back in its own
	 * transaction. Returns false when the history could not be read or saved.
	 */
	private function update_slug_map( callable $change ): bool {
		if ( null !== $this->batch ) {
			$change( $this->batch['map'] );
			$this->batch['map_changed'] = true;
			return true;
		}
		global $wpdb;
		if ( ! $this->ensure_slug_row() ) return false;
		$tx = self::db_transactional( [ $wpdb->options ] );
		if ( $tx && false === $wpdb->query( 'START TRANSACTION' ) ) return false; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$map = $this->read_slug_row( $tx );
		$ok  = null !== $map;
		if ( $ok ) {
			$change( $map );
			$ok = $this->write_slug_row( $map );
		}
		if ( $tx ) {
			$end = $wpdb->query( $ok ? 'COMMIT' : 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $ok && false === $end ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$ok = false;
			}
		}
		$this->forget_slug_cache();
		return $ok;
	}

	/**
	 * Opens a batch inside the caller's transaction: locks and reads the history row. A failed
	 * read stops the batch — writing back a history that wasn't read would erase every
	 * glossary's old addresses.
	 */
	public function begin_batch(): bool {
		$this->batch = null;
		if ( ! $this->ensure_slug_row() ) return false;
		$map = $this->read_slug_row( true );
		if ( null === $map ) return false;
		$this->batch = [ 'map' => $map, 'events' => [], 'map_changed' => false ];
		return true;
	}

	/** Writes the batch's history inside the open transaction. False if the write failed. */
	public function write_batch_slugs(): bool {
		if ( ! $this->batch || ! $this->batch['map_changed'] ) return true;
		return $this->write_slug_row( $this->batch['map'] );
	}

	/** After COMMIT: refresh the cached option and fire the held-back hooks, in order. */
	public function commit_batch(): void {
		$b = $this->batch;
		$this->batch = null;
		$this->forget_slug_cache();
		if ( ! $b ) return;
		foreach ( $b['events'] as $ev ) do_action( $ev[0], ...$ev[1] );
	}

	/** After ROLLBACK: drop the held-back hooks; the database is back to its old state. */
	public function abort_batch(): void {
		$this->batch = null;
		$this->forget_slug_cache();
	}

	private function emit( string $hook, ...$args ): void {
		if ( null !== $this->batch ) {
			$this->batch['events'][] = [ $hook, $args ];
			return;
		}
		do_action( $hook, ...$args );
	}

	private function slug_map(): array {
		if ( null !== $this->batch ) return $this->batch['map'];
		$v = get_option( self::OPT_SLUGS, [] );
		return is_array( $v ) ? $v : [];
	}

	/**
	 * A glossary's terms for the sheet sync, read with the error checked: null means the
	 * read failed, which must never be mistaken for an empty glossary.
	 */
	public function get_all_checked( int $gid ): ?array {
		global $wpdb;
		$wpdb->last_error = '';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$this->table()}` WHERE glossary_id=%d ORDER BY term ASC", $gid ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) return null;
		$out = [];
		foreach ( $rows as $r ) $out[ (int) $r['id'] ] = $this->from_row( $r );
		return $out;
	}

	public function current_gid(): int {
		return max( 1, (int) apply_filters( 'citekit_glossary_current', 1 ) );
	}

	public function maybe_install(): void {
		if ( get_option( 'citekit_glossary_db_version' ) === self::DB_VERSION ) {
			if ( ! get_option( 'citekit_glossary_default_set_done' ) ) {
				$this->ensure_default_set();
				update_option( 'citekit_glossary_default_set_done', 1 );
			}
			return;
		}
		$this->create_table();
		if ( ! $this->move_sets_and_slugs_to_options() ) {
			return; // Tried again on the next request; the old tables are kept until the copy is confirmed.
		}
		update_option( 'citekit_glossary_db_version', self::DB_VERSION );
		update_option( 'citekit_glossary_default_set_done', 1 );
	}

	/**
	 * Copies glossary sets and old term addresses from their former tables into options,
	 * checks the copy, and only then drops the old tables.
	 */
	private function move_sets_and_slugs_to_options(): bool {
		global $wpdb;
		$sets_t  = $wpdb->prefix . self::TABLE_SETS;
		$slugs_t = $wpdb->prefix . self::TABLE_SLUG;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$has_sets  = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sets_t ) );
		$has_slugs = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $slugs_t ) );

		if ( $has_sets ) {
			$rows = $wpdb->get_results( "SELECT * FROM `$sets_t` ORDER BY id ASC", ARRAY_A );
			if ( ! is_array( $rows ) ) return false;
			$sets = $this->stored_sets();
			foreach ( $rows as $r ) {
				$id = (int) $r['id'];
				if ( isset( $sets[ $id ] ) ) continue;
				$sets[ $id ] = $this->set_record( $r );
			}
			$this->store_sets( $sets );
			foreach ( $rows as $r ) {
				if ( ! isset( $this->stored_sets()[ (int) $r['id'] ] ) ) return false;
			}
		}
		if ( $has_slugs ) {
			$rows = $wpdb->get_results( "SELECT glossary_id, term_id, slug FROM `$slugs_t` ORDER BY id ASC", ARRAY_A );
			if ( ! is_array( $rows ) ) return false;
			$saved = $this->update_slug_map( static function ( array &$map ) use ( $rows ) {
				foreach ( $rows as $r ) {
					$map[ (int) $r['glossary_id'] ][ (string) $r['slug'] ] = (int) ( $r['term_id'] ?? 0 );
				}
			} );
			if ( ! $saved ) return false;
			$check = $this->slug_map();
			foreach ( $rows as $r ) {
				if ( ! isset( $check[ (int) $r['glossary_id'] ][ (string) $r['slug'] ] ) ) return false;
			}
		}
		if ( $has_sets )  $wpdb->query( "DROP TABLE IF EXISTS `$sets_t`" );
		if ( $has_slugs ) $wpdb->query( "DROP TABLE IF EXISTS `$slugs_t`" );
		// phpcs:enable
		$this->flush_sets();
		$this->ensure_default_set();
		return true;
	}

	/** One set as stored: every setting, with its dates. */
	private function set_record( array $r ): array {
		$now = current_time( 'mysql' );
		return [
			'id'             => (int) $r['id'],
			'name'           => (string) ( $r['name'] ?? '' ),
			'page_id'        => (int) ( $r['page_id'] ?? 0 ),
			'link_mode'      => 'page' === ( $r['link_mode'] ?? '' ) ? 'page' : 'anchor',
			'source_type'    => 'sheets' === ( $r['source_type'] ?? '' ) ? 'sheets' : 'manual',
			'source_config'  => (string) ( $r['source_config'] ?? '' ),
			'sync_status'    => (string) ( $r['sync_status'] ?? '' ),
			'last_synced_at' => isset( $r['last_synced_at'] ) ? (string) $r['last_synced_at'] : '',
			'last_error'     => (string) ( $r['last_error'] ?? '' ),
			'etag'           => (string) ( $r['etag'] ?? '' ),
			'content_hash'   => (string) ( $r['content_hash'] ?? '' ),
			'created_at'     => (string) ( $r['created_at'] ?? $now ),
			'updated_at'     => (string) ( $r['updated_at'] ?? $now ),
		];
	}

	private function create_table(): void {
		global $wpdb;
		$t       = $this->table();
		$charset = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( "CREATE TABLE `$t` (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			glossary_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
			term        VARCHAR(255) NOT NULL,
			slug        VARCHAR(200) NOT NULL,
			definition  TEXT NOT NULL,
			aliases     TEXT DEFAULT NULL,
			concept     VARCHAR(200) DEFAULT NULL,
			related     TEXT DEFAULT NULL,
			examples    TEXT DEFAULT NULL,
			url         VARCHAR(2048) DEFAULT NULL,
			meta        LONGTEXT DEFAULT NULL,
			created_at  DATETIME NOT NULL,
			updated_at  DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY glossary_slug (glossary_id,slug),
			KEY concept (concept)
		) $charset;" );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $wpdb->get_var( "SHOW INDEX FROM `$t` WHERE Key_name = 'slug'" ) ) {
			$wpdb->query( "ALTER TABLE `$t` DROP INDEX `slug`" );
		}
		// phpcs:enable
	}

	private function ensure_default_set(): void {
		if ( $this->stored_sets() ) {
			return;
		}
		$this->store_sets( [ 1 => $this->set_record( [
			'id'      => 1,
			'name'    => __( 'Glossary', 'reference-manager' ),
			'page_id' => $this->detect_glossary_page(),
		] ) ] );
		$this->flush_sets();
	}

	private function detect_glossary_page(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var(
			"SELECT ID FROM {$wpdb->posts}
			  WHERE post_type = 'page' AND post_status = 'publish'
			    AND ( post_content LIKE '%[glossary%' OR post_content LIKE '%<!-- wp:citekit/glossary%' )
			  ORDER BY ID ASC LIMIT 1"
		);
	}

	public static function uninstall( bool $drop_table ): void {
		global $wpdb;
		if ( $drop_table ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . self::TABLE . '`' );
			$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . self::TABLE_SETS . '`' );
			$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . self::TABLE_SLUG . '`' );
			$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . 'citekit_glossary_usage`' );
			delete_option( self::OPT_SETS );
			delete_option( self::OPT_SLUGS );
		}
		delete_option( 'citekit_glossary_db_version' );
	}

	public function get_all( string $orderby = 'term', int $gid = 0 ): array {
		global $wpdb;
		$gid  = $gid > 0 ? $gid : $this->current_gid();
		$col  = in_array( $orderby, [ 'term', 'concept', 'updated_at' ], true ) ? $orderby : 'term';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$this->table()}` WHERE glossary_id=%d ORDER BY `$col` ASC, term ASC", $gid ), ARRAY_A ) ?: [];
		$out  = [];
		foreach ( $rows as $r ) {
			$out[ (int) $r['id'] ] = $this->from_row( $r );
		}
		return $out;
	}

	public function get( int $id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$this->table()}` WHERE id=%d", $id ), ARRAY_A );
		return $r ? $this->from_row( $r ) : null;
	}

	public function get_by_slug( string $slug, int $gid = 0 ): ?array {
		global $wpdb;
		$gid = $gid > 0 ? $gid : $this->current_gid();
		$r   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$this->table()}` WHERE glossary_id=%d AND slug=%s", $gid, $slug ), ARRAY_A );
		return $r ? $this->from_row( $r ) : null;
	}

	public function find_by_term( string $term, int $gid = 0 ): ?array {
		$norm = $this->norm_term( $term );
		if ( $norm === '' ) return null;
		$gid = $gid > 0 ? $gid : $this->current_gid();

		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `{$this->table()}` WHERE glossary_id=%d AND LOWER(TRIM(term))=%s LIMIT 1", $gid, $norm
		), ARRAY_A );
		if ( $r ) return $this->from_row( $r );

		$by_slug = $this->get_by_slug( sanitize_title( $term ), $gid );
		if ( $by_slug ) return $by_slug;

		foreach ( $this->get_all( 'term', $gid ) as $e ) {
			foreach ( $e['aliases'] as $alias ) {
				if ( $this->norm_term( $alias ) === $norm ) return $e;
			}
		}
		return null;
	}

	const OPTION_TOOLTIP_GID = 'citekit_glossary_tooltip_gid';

	public function set_name( int $gid ): string {
		$set = $this->set( $gid );
		return $set ? (string) $set['name'] : 'Glossary';
	}

	public function tooltip_gid(): int {
		$sets = $this->sets();
		$gid  = (int) get_option( self::OPTION_TOOLTIP_GID, 0 );
		if ( $gid > 0 && isset( $sets[ $gid ] ) ) {
			return $gid;
		}
		$first = $sets ? (int) reset( $sets )['id'] : 1;
		return $first > 0 ? $first : 1;
	}

	public function find_by_term_anywhere( string $term, int $prefer_gid = 0 ): ?array {
		$prefer_gid = $prefer_gid > 0 ? $prefer_gid : $this->current_gid();
		$hit        = $this->find_by_term( $term, $prefer_gid );
		if ( $hit ) {
			return $hit;
		}
		foreach ( array_keys( $this->sets() ) as $gid ) {
			if ( $gid === $prefer_gid ) {
				continue;
			}
			$hit = $this->find_by_term( $term, $gid );
			if ( $hit ) {
				return $hit;
			}
		}
		return null;
	}

	public function save( array $entry ) {
		$raw_gid  = isset( $entry['glossary_id'] ) ? (int) $entry['glossary_id'] : 0;
		$raw_meta = isset( $entry['meta'] ) && is_array( $entry['meta'] ) ? $entry['meta'] : null;
		$entry    = $this->normalize( $entry );
		if ( is_wp_error( $entry ) ) return $entry;

		global $wpdb;
		$id   = (int) ( $entry['id'] ?? 0 );
		$now  = current_time( 'mysql' );
		$old  = $id ? $this->get( $id ) : null;
		$gid  = $old ? (int) $old['glossary_id'] : (int) ( $raw_gid ?? 0 );
		$gid  = $gid > 0 ? $gid : $this->current_gid();

		$owner = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$this->table()}` WHERE glossary_id=%d AND slug=%s", $gid, $entry['slug'] ) );
		if ( $owner && (int) $owner !== $id ) {
			return new WP_Error( 'citekit_glossary_slug', sprintf( 'The slug "%s" is already used by another term in this glossary.', $entry['slug'] ) );
		}

		$data = [
			'glossary_id' => $gid,
			'term'       => $entry['term'],
			'slug'       => $entry['slug'],
			'definition' => $entry['definition'],
			'aliases'    => $entry['aliases']  ? wp_json_encode( $entry['aliases'] )  : null,
			'concept'    => $entry['concept'] !== '' ? $entry['concept'] : null,
			'related'    => $entry['related']  ? wp_json_encode( $entry['related'] )  : null,
			'examples'   => $entry['examples'] ? wp_json_encode( $entry['examples'] ) : null,
			'url'        => $entry['url'] !== '' ? $entry['url'] : null,
			'updated_at' => $now,
		];

		if ( $raw_meta !== null ) {
			$data['meta'] = $raw_meta ? wp_json_encode( $raw_meta ) : null;
		}

		if ( $id ) {
			$ok = $wpdb->update( $this->table(), $data, [ 'id' => $id ] );
			if ( $ok !== false && $old && $old['slug'] !== $entry['slug'] ) {
				$this->record_slug( $gid, $id, $old['slug'] );

			}
			if ( $ok !== false ) $this->emit( 'citekit_glossary_term_saved', $id, $gid );
			return $ok === false ? new WP_Error( 'citekit_glossary_db', 'Could not update the glossary term.' ) : $id;
		}
		$data['created_at'] = $now;
		$ok = $wpdb->insert( $this->table(), $data );
		if ( $ok === false ) return new WP_Error( 'citekit_glossary_db', 'Could not save the glossary term.' );
		$new_id = (int) $wpdb->insert_id;
		$this->emit( 'citekit_glossary_term_saved', $new_id, $gid );
		return $new_id;
	}

	public function delete( int $id ): bool {
		global $wpdb;
		$t = $this->get( $id );
		if ( ! $t ) return false;
		$ok = (bool) $wpdb->delete( $this->table(), [ 'id' => $id ] );
		if ( $ok ) {
			$gid_t = (int) $t['glossary_id'];
			$slug  = (string) $t['slug'];
			$this->update_slug_map( static function ( array &$map ) use ( $gid_t, $slug, $id ) {
				if ( '' !== $slug ) $map[ $gid_t ][ $slug ] = 0;
				// Older addresses of this term now lead to "removed" too.
				foreach ( $map as $g => $slugs ) {
					foreach ( (array) $slugs as $sl => $tid ) {
						if ( (int) $tid === $id ) $map[ $g ][ $sl ] = 0;
					}
				}
			} );
			$this->emit( 'citekit_glossary_term_deleted', $id, (int) $t['glossary_id'] );
		}
		return $ok;
	}

	private ?array $sets_cache = null;

	public function flush_sets(): void {
		$this->sets_cache = null;
	}

	public function sets(): array {
		if ( $this->sets_cache !== null ) return $this->sets_cache;
		$rows = $this->stored_sets();
		ksort( $rows );
		$out  = [];
		foreach ( $rows as $r ) {
			$cfg = json_decode( (string) ( $r['source_config'] ?? '' ), true );
			$out[ (int) $r['id'] ] = [
				'id'             => (int) $r['id'],
				'name'           => (string) $r['name'],
				'page_id'        => (int) ( $r['page_id'] ?? 0 ),
				'link_mode'      => 'page' === ( $r['link_mode'] ?? '' ) ? 'page' : 'anchor',
				'source_type'    => 'sheets' === ( $r['source_type'] ?? '' ) ? 'sheets' : 'manual',
				'source_config'  => is_array( $cfg ) ? $cfg : [],
				'sync_status'    => (string) ( $r['sync_status'] ?? '' ),
				'last_synced_at' => (string) ( $r['last_synced_at'] ?? '' ),
				'last_error'     => (string) ( $r['last_error'] ?? '' ),
				'etag'           => (string) ( $r['etag'] ?? '' ),
				'content_hash'   => (string) ( $r['content_hash'] ?? '' ),
			];
		}
		$this->sets_cache = $out;
		return $out;
	}

	public function licensed_sets(): array {
		$all = $this->sets();
		if ( count( $all ) <= 1 || (bool) apply_filters( 'citekit_glossary_multi', false ) ) {
			return $all;
		}
		$first = reset( $all );
		return [ $first['id'] => $first ];
	}

	public function set( int $id ): ?array {
		$all = $this->sets();
		return $all[ $id ] ?? null;
	}

	public function licensed_set( int $id ): ?array {
		$all = $this->licensed_sets();
		return $all[ $id ] ?? null;
	}

	public function default_set(): ?array {
		$all = $this->licensed_sets();
		return $all ? reset( $all ) : null;
	}

	public function set_by_page( int $page_id ): ?array {
		if ( $page_id <= 0 ) return null;
		foreach ( $this->licensed_sets() as $g ) {
			if ( $g['page_id'] === $page_id ) return $g;
		}
		return null;
	}

	public function is_locked( array $g ): bool {
		return 'manual' !== $g['source_type'] && (bool) apply_filters( 'citekit_glossary_sync_enabled', false );
	}

	public function save_set( array $data ) {
		$id  = (int) ( $data['id'] ?? 0 );
		$row = [];
		if ( array_key_exists( 'name', $data ) ) {
			$row['name'] = sanitize_text_field( (string) $data['name'] );
			if ( '' === $row['name'] ) {
				return new WP_Error( 'citekit_glossary_name', 'Give the glossary a name.' );
			}
		}
		if ( array_key_exists( 'page_id', $data ) )   $row['page_id']   = max( 0, (int) $data['page_id'] );
		if ( array_key_exists( 'link_mode', $data ) ) $row['link_mode'] = 'page' === $data['link_mode'] ? 'page' : 'anchor';
		if ( array_key_exists( 'source_type', $data ) ) $row['source_type'] = 'sheets' === $data['source_type'] ? 'sheets' : 'manual';
		if ( array_key_exists( 'source_config', $data ) ) $row['source_config'] = wp_json_encode( (array) $data['source_config'] );
		foreach ( [ 'sync_status', 'last_synced_at', 'last_error', 'etag', 'content_hash' ] as $k ) {
			if ( array_key_exists( $k, $data ) ) $row[ $k ] = null === $data[ $k ] ? null : (string) $data[ $k ];
		}
		$row['updated_at'] = current_time( 'mysql' );

		$sets = $this->stored_sets();
		if ( $id ) {
			if ( ! isset( $sets[ $id ] ) ) {
				$ok = false;
			} else {
				foreach ( $row as $k => $v ) $sets[ $id ][ $k ] = null === $v ? '' : $v;
				$ok = $this->store_sets( $sets );
			}
		} else {
			if ( ! isset( $row['name'] ) ) {
				return new WP_Error( 'citekit_glossary_name', 'Give the glossary a name.' );
			}
			$id = $sets ? max( array_keys( $sets ) ) + 1 : 1;
			$row['id']         = $id;
			$row['created_at'] = $row['updated_at'];
			$sets[ $id ] = $this->set_record( $row );
			$ok = $this->store_sets( $sets );
		}
		$this->flush_sets();
		if ( false === $ok ) return new WP_Error( 'citekit_glossary_db', 'The glossary could not be saved.' );
		do_action( 'citekit_glossary_set_saved', $id );
		return $id;
	}

	public function delete_set( int $id ): bool {
		if ( $id <= 1 ) return false;
		global $wpdb;
		$sets = $this->stored_sets();
		if ( ! isset( $sets[ $id ] ) ) return false;
		$wpdb->delete( $this->table(), [ 'glossary_id' => $id ] );
		$this->update_slug_map( static function ( array &$map ) use ( $id ) { unset( $map[ $id ] ); } );
		unset( $sets[ $id ] );
		$ok = $this->store_sets( $sets );
		$this->flush_sets();
		return $ok;
	}

	/** Remembers an old address: it leads to the term, or (with no term) to "removed". */
	public function record_slug( int $gid, ?int $term_id, string $slug ): void {
		if ( '' === $slug ) return;
		$this->update_slug_map( static function ( array &$map ) use ( $gid, $term_id, $slug ) { $map[ $gid ][ $slug ] = (int) $term_id; } );
	}

	public function forget_slug( int $gid, string $slug ): void {
		if ( ! isset( $this->slug_map()[ $gid ][ $slug ] ) ) return;
		$this->update_slug_map( static function ( array &$map ) use ( $gid, $slug ) { unset( $map[ $gid ][ $slug ] ); } );
	}

	public function slug_history( int $gid, string $slug ): ?array {
		$map = $this->slug_map();
		if ( ! isset( $map[ $gid ][ $slug ] ) ) return null;
		$tid = (int) $map[ $gid ][ $slug ];
		if ( $tid > 0 ) {
			$term = $this->get( $tid );
			if ( $term ) return [ 'term' => $term ];
		}
		return [ 'removed' => true ];
	}

	private function from_row( array $r ): array {
		$meta = json_decode( (string) ( $r['meta'] ?? '' ), true );
		return [
			'id'          => (int) $r['id'],
			'glossary_id' => (int) ( $r['glossary_id'] ?? 1 ),
			'meta'        => is_array( $meta ) ? $meta : [],
			'term'       => (string) $r['term'],
			'slug'       => (string) $r['slug'],
			'definition' => (string) $r['definition'],
			'aliases'    => $this->json_list( $r['aliases'] ),
			'concept'    => (string) ( $r['concept'] ?? '' ),
			'related'    => $this->json_list( $r['related'] ),
			'examples'   => $this->json_list( $r['examples'] ),
			'url'        => (string) ( $r['url'] ?? '' ),
			'created_at' => (string) $r['created_at'],
			'updated_at' => (string) $r['updated_at'],
		];
	}

	private function json_list( $v ): array {
		if ( ! is_string( $v ) || $v === '' ) return [];
		$d = json_decode( $v, true );
		return is_array( $d ) ? array_values( array_map( 'strval', $d ) ) : [];
	}

	private $usage_map = null;

	/** Counts posts using each glossary term, read in one pass and kept for the request. */
	public function tooltip_usage( int $id ): int {
		if ( null === $this->usage_map ) {
			global $wpdb;
			$this->usage_map = [];
			$last = 0;
			do {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$rows = $wpdb->get_results( $wpdb->prepare(
					"SELECT ID, post_content FROM {$wpdb->posts}
					  WHERE ID > %d AND post_status NOT IN('trash','auto-draft','inherit')
					    AND post_content LIKE %s
					  ORDER BY ID ASC LIMIT 200",
					$last,
					'%data-glossary="%'
				) );
				foreach ( (array) $rows as $r ) {
					$last = (int) $r->ID;
					if ( preg_match_all( '/data-glossary="(\d+)"/', (string) $r->post_content, $m ) ) {
						foreach ( array_unique( $m[1] ) as $gid ) {
							$this->usage_map[ (int) $gid ] = ( $this->usage_map[ (int) $gid ] ?? 0 ) + 1;
						}
					}
				}
			} while ( $rows && count( $rows ) === 200 );
		}
		return (int) ( $this->usage_map[ $id ] ?? 0 );
	}

	public function normalize( array $raw ) {
		$in = [];
		foreach ( $raw as $k => $v ) {
			$in[ strtolower( trim( (string) $k ) ) ] = $v;
		}

		$term = $this->clean_text( $in['term'] ?? '' );
		$def  = $this->clean_text( $in['definition'] ?? '', true );

		if ( $term === '' ) return new WP_Error( 'citekit_glossary_term', 'A term is required.' );
		if ( $def  === '' ) return new WP_Error( 'citekit_glossary_definition', sprintf( 'A definition is required for "%s".', $term ) );

		$slug = sanitize_title( (string) ( $in['slug'] ?? '' ) );
		if ( $slug === '' ) $slug = sanitize_title( $term );
		if ( $slug === '' ) $slug = 'term-' . substr( md5( $term ), 0, 8 );

		$examples = $this->to_list( $in['examples'] ?? [] );
		if ( isset( $in['example'] ) ) {
			$examples = array_merge( $this->to_list( $in['example'] ), $examples );
		}

		$url = trim( (string) ( $in['url'] ?? '' ) );
		if ( $url !== '' ) {
			$url = preg_match( '#^(https?:)?//#i', $url ) ? esc_url_raw( $url ) : sanitize_text_field( $url );
		}

		$entry = [
			'term'       => $term,
			'slug'       => $slug,
			'definition' => $def,
			'aliases'    => $this->to_list( $in['aliases'] ?? [] ),
			'concept'    => sanitize_text_field( (string) ( $in['concept'] ?? '' ) ),
			'related'    => array_values( array_unique( array_filter( array_map( 'sanitize_title', $this->to_list( $in['related'] ?? [] ) ) ) ) ),
			'examples'   => array_values( array_unique( $examples ) ),
			'url'        => $url,
		];
		if ( ! empty( $in['id'] ) ) $entry['id'] = (int) $in['id'];
		return $entry;
	}

	private function to_list( $v ): array {
		if ( is_array( $v ) ) {
			$items = $v;
		} else {
			$s = trim( (string) $v );
			if ( $s === '' ) return [];
			$delim = strpos( $s, self::LIST_DELIM ) !== false ? self::LIST_DELIM : ',';
			$items = explode( $delim, $s );
		}
		$out = [];
		foreach ( $items as $i ) {
			$i = $this->clean_text( is_scalar( $i ) ? (string) $i : '' );
			if ( $i !== '' ) $out[] = $i;
		}
		return $out;
	}

	private function clean_text( $v, bool $multiline = false ): string {
		$s = is_scalar( $v ) ? (string) $v : '';
		$s = $multiline ? sanitize_textarea_field( $s ) : sanitize_text_field( $s );
		return trim( preg_replace( '/[ \t]+/', ' ', $s ) );
	}

	public function norm_term( string $term ): string {
		return strtolower( trim( preg_replace( '/\s+/', ' ', $term ) ) );
	}

	public function parse( string $content, string $format ) {
		$content = $this->strip_bom( $content );
		switch ( $format ) {
			case 'json': return $this->parse_json( $content );
			case 'csv':  return $this->parse_csv( $content );
			case 'txt':  return $this->parse_txt( $content );
		}
		return new WP_Error( 'citekit_glossary_format', 'Unsupported glossary format. Use .json, .csv, or .txt.' );
	}

	public function detect_format( string $filename, string $content ): string {
		$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		if ( in_array( $ext, [ 'json', 'csv', 'txt' ], true ) ) return $ext;
		$c = ltrim( $this->strip_bom( $content ) );
		if ( $c !== '' && ( $c[0] === '{' || $c[0] === '[' ) ) return 'json';
		if ( preg_match( '/^\s*term\s*:/im', $c ) ) return 'txt';
		return 'csv';
	}

	private function parse_json( string $content ) {
		$data = json_decode( $content, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'citekit_glossary_parse', 'The JSON file could not be parsed: ' . json_last_error_msg() );
		}

		if ( isset( $data['terms'] ) && is_array( $data['terms'] ) ) {
			$list = $data['terms'];
		} elseif ( isset( $data['term'] ) ) {
			$list = [ $data ];
		} else {
			$list = $data;
		}
		$out = [];
		foreach ( $list as $i => $item ) {
			$out[] = is_array( $item ) ? $item : [ '_invalid' => 'Entry ' . ( (int) $i + 1 ) . ' is not an object.' ];
		}
		return $out;
	}

	private function parse_csv( string $content ) {
		$lines = $this->csv_rows( $content );
		if ( count( $lines ) < 1 ) return new WP_Error( 'citekit_glossary_parse', 'The CSV file is empty.' );

		$header = array_map( function ( $h ) { return strtolower( trim( (string) $h ) ); }, array_shift( $lines ) );
		if ( ! in_array( 'term', $header, true ) ) {
			return new WP_Error( 'citekit_glossary_parse', 'The CSV header must include a "term" column (and a "definition" column).' );
		}

		$out = [];
		foreach ( $lines as $n => $cols ) {
			if ( count( array_filter( $cols, function ( $c ) { return trim( (string) $c ) !== ''; } ) ) === 0 ) continue;
			$row = [];
			foreach ( $header as $i => $key ) {
				if ( $key === '' ) continue;
				$val = isset( $cols[ $i ] ) ? (string) $cols[ $i ] : '';
				if ( in_array( $key, [ 'aliases', 'related', 'examples', 'example' ], true ) ) {
					$val = $val === '' ? [] : array_map( 'trim', explode( self::LIST_DELIM, $val ) );
				}
				$row[ $key ] = $val;
			}
			$row['_line'] = $n + 2;

			$out[] = $row;
		}
		return $out;
	}

	private function csv_rows( string $content ): array {
		$rows = [];
		$fh   = fopen( 'php://temp', 'r+' );
		fwrite( $fh, $content );
		rewind( $fh );
		while ( ( $r = fgetcsv( $fh, 0, ',', '"', '\\' ) ) !== false ) {
			if ( $r === [ null ] ) continue;
			$rows[] = $r;
		}
		fclose( $fh );
		return $rows;
	}

	private function parse_txt( string $content ) {
		$blocks = preg_split( '/(?:\R[ \t]*){2,}|\R-{3,}\R/', str_replace( "\r\n", "\n", $content ) );
		$out    = [];
		$known  = [ 'term', 'slug', 'definition', 'aliases', 'concept', 'related', 'example', 'examples', 'url' ];

		foreach ( $blocks as $bi => $block ) {
			if ( trim( $block ) === '' ) continue;
			$entry = [];
			$last  = null;
			foreach ( preg_split( '/\R/', $block ) as $line ) {
				if ( preg_match( '/^\s*([A-Za-z][A-Za-z ]*?)\s*:\s?(.*)$/', $line, $m ) && in_array( strtolower( $m[1] ), $known, true ) ) {
					$key = strtolower( $m[1] );
					$val = rtrim( $m[2] );
					if ( $key === 'example' || $key === 'examples' ) {
						$entry['examples'][] = $val;

						$last = null;
					} elseif ( in_array( $key, [ 'aliases', 'related' ], true ) ) {
						$entry[ $key ] = array_map( 'trim', explode( strpos( $val, self::LIST_DELIM ) !== false ? self::LIST_DELIM : ',', $val ) );
						$last = null;
					} else {
						$entry[ $key ] = $val;
						$last = $key;
					}
				} elseif ( $last !== null && trim( $line ) !== '' ) {
					$entry[ $last ] .= ' ' . trim( $line );

				}
			}
			if ( ! $entry ) continue;
			$entry['_block'] = $bi + 1;
			$out[] = $entry;
		}
		if ( ! $out ) return new WP_Error( 'citekit_glossary_parse', 'No "Term:" blocks were found in the text file.' );
		return $out;
	}

	private function strip_bom( string $s ): string {
		return strpos( $s, "\xEF\xBB\xBF" ) === 0 ? substr( $s, 3 ) : $s;
	}

	public function serialize( array $entries, string $format ): string {
		$entries = array_values( array_map( [ $this, 'public_entry' ], $entries ) );
		switch ( $format ) {
			case 'csv': return $this->to_csv( $entries );
			case 'txt': return $this->to_txt( $entries );
			default:    return (string) wp_json_encode( [ 'terms' => $entries ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
	}

	private function public_entry( array $e ): array {
		$out = [];
		foreach ( self::KEYS as $k ) {
			$v = $e[ $k ] ?? ( in_array( $k, [ 'aliases', 'related', 'examples' ], true ) ? [] : '' );
			if ( $k === 'term' || $k === 'definition' || $k === 'slug' || ( is_array( $v ) ? $v : $v !== '' ) ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	private function to_csv( array $entries ): string {
		$cols = [ 'term', 'slug', 'definition', 'aliases', 'concept', 'related', 'examples', 'url' ];
		$fh   = fopen( 'php://temp', 'r+' );
		fputcsv( $fh, $cols, ',', '"', '\\' );
		foreach ( $entries as $e ) {
			$row = [];
			foreach ( $cols as $c ) {
				$v = $e[ $c ] ?? '';
				$row[] = is_array( $v ) ? implode( self::LIST_DELIM, $v ) : (string) $v;
			}
			fputcsv( $fh, $row, ',', '"', '\\' );
		}
		rewind( $fh );
		$csv = stream_get_contents( $fh );
		fclose( $fh );
		return (string) $csv;
	}

	private function to_txt( array $entries ): string {
		$blocks = [];
		foreach ( $entries as $e ) {
			$lines = [ 'Term: ' . $e['term'], 'Slug: ' . $e['slug'], 'Definition: ' . $e['definition'] ];
			if ( ! empty( $e['aliases'] ) )  $lines[] = 'Aliases: ' . implode( ', ', $e['aliases'] );
			if ( ! empty( $e['concept'] ) )  $lines[] = 'Concept: ' . $e['concept'];
			if ( ! empty( $e['related'] ) )  $lines[] = 'Related: ' . implode( ', ', $e['related'] );
			foreach ( $e['examples'] ?? [] as $ex ) $lines[] = 'Example: ' . $ex;
			if ( ! empty( $e['url'] ) )      $lines[] = 'URL: ' . $e['url'];
			$blocks[] = implode( "\n", $lines );
		}
		return implode( "\n\n", $blocks ) . "\n";
	}

	public function validate_rows( array $raws, array $known_slugs = [] ): array {
		$entries  = [];
		$rejected = [];
		$warnings = [];
		$seen     = [];

		foreach ( $raws as $i => $raw ) {
			$where = isset( $raw['_line'] ) ? 'Line ' . $raw['_line']
				: ( isset( $raw['_block'] ) ? 'Block ' . $raw['_block'] : 'Entry ' . ( (int) $i + 1 ) );

			if ( isset( $raw['_invalid'] ) ) {
				$rejected[] = [ 'where' => $where, 'message' => (string) $raw['_invalid'] ];
				continue;
			}

			$pinned = false;
			foreach ( $raw as $k => $v ) {
				if ( 'slug' === strtolower( trim( (string) $k ) ) && is_scalar( $v ) && '' !== trim( (string) $v ) ) {
					$pinned = true;
				}
			}
			unset( $raw['_line'], $raw['_block'], $raw['id'] );

			$entry = $this->normalize( $raw );
			if ( is_wp_error( $entry ) ) {
				$rejected[] = [ 'where' => $where, 'message' => $entry->get_error_message() ];
				continue;
			}
			if ( isset( $seen[ $entry['slug'] ] ) ) {
				$rejected[] = [
					'where'   => $where,
					/* translators: 1: the slug, 2: where it was first used */
					'message' => sprintf( __( 'Duplicate slug "%1$s" (already used at %2$s).', 'reference-manager' ), $entry['slug'], $seen[ $entry['slug'] ] ),
				];
				continue;
			}

			$seen[ $entry['slug'] ] = $where;
			$entry['_where']        = $where;
			$entry['_pinned']       = $pinned;
			$entries[]              = $entry;
		}

		$all = array_flip( array_merge( array_keys( $seen ), $known_slugs ) );
		foreach ( $entries as $e ) {
			foreach ( $e['related'] as $rs ) {
				if ( ! isset( $all[ $rs ] ) ) {
					$warnings[] = [
						'where'   => $e['_where'],
						/* translators: 1: the related slug, 2: the term */
						'message' => sprintf( __( 'Related term "%1$s" on "%2$s" does not exist.', 'reference-manager' ), $rs, $e['term'] ),
					];
				}
			}
		}

		return [ 'entries' => $entries, 'rejected' => $rejected, 'warnings' => $warnings ];
	}

	public function import( array $raws, string $on_existing = 'update' ): array {
		$report = [ 'created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => [] ];

		foreach ( $raws as $i => $raw ) {
			$where = isset( $raw['_line'] ) ? 'line ' . $raw['_line'] : ( isset( $raw['_block'] ) ? 'block ' . $raw['_block'] : 'entry ' . ( $i + 1 ) );
			if ( isset( $raw['_invalid'] ) ) {
				$report['errors'][] = ucfirst( $where ) . ': ' . $raw['_invalid'];
				continue;
			}
			unset( $raw['_line'], $raw['_block'], $raw['id'] );

			$entry = $this->normalize( $raw );
			if ( is_wp_error( $entry ) ) {
				$report['errors'][] = ucfirst( $where ) . ': ' . $entry->get_error_message();
				continue;
			}

			$existing = $this->get_by_slug( $entry['slug'] );
			if ( $existing ) {
				if ( $on_existing === 'skip' ) { $report['skipped']++; continue; }
				$entry['id'] = $existing['id'];
			}

			$res = $this->save( $entry );
			if ( is_wp_error( $res ) ) {
				$report['errors'][] = ucfirst( $where ) . ': ' . $res->get_error_message();
				continue;
			}
			$existing ? $report['updated']++ : $report['created']++;
		}
		return $report;
	}

	public function add_menu(): void {
		$this->hook = (string) add_submenu_page(
			'citekit-library', 'Glossary', 'Glossary', CiteKit_Roles::EDIT_GLOSSARY, self::PAGE, [ $this, 'render_page' ]
		);
	}

	private static function asset_version( string $rel ) {
		$path = plugin_dir_path( dirname( __FILE__ ) ) . ltrim( $rel, '/' );
		$time = file_exists( $path ) ? filemtime( $path ) : false;
		return $time ? (string) $time : CiteKit_Manager::VERSION;
	}

	public function enqueue( string $hook ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$page   = isset( $_GET['page'] ) ? sanitize_key( (string) $_GET['page'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_glossary = ( $hook === $this->hook )
			|| ( 0 === strpos( $page, 'citekit-glossary' ) )
			|| ( $screen && false !== strpos( (string) $screen->id, 'citekit-glossary' ) );
		if ( ! $is_glossary ) return;
		wp_enqueue_style(
			'citekit-glossary',
			plugins_url( 'assets/css/glossary.css', dirname( __DIR__ ) . '/citation-reference-manager.php' ),
			[ 'citekit-admin-fonts', 'citekit-admin' ],

			self::asset_version( 'assets/css/glossary.css' )
		);
	}

	private function page_url( array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => self::PAGE ], $args ), admin_url( 'admin.php' ) );
	}

	private function redirect( array $args ): void {
		wp_safe_redirect( $this->page_url( $args ) );
		exit;
	}

	public function handle_save(): void {
		if ( ! current_user_can( CiteKit_Roles::EDIT_GLOSSARY ) ) wp_die( 'Not allowed.' );
		check_admin_referer( 'citekit_glossary_save' );

		$raw = [
			'id'         => (int) ( $_POST['id'] ?? 0 ),
			'term'       => wp_unslash( $_POST['term'] ?? '' ),
			'slug'       => wp_unslash( $_POST['slug'] ?? '' ),
			'definition' => wp_unslash( $_POST['definition'] ?? '' ),
			'aliases'    => wp_unslash( $_POST['aliases'] ?? '' ),
			'concept'    => wp_unslash( $_POST['concept'] ?? '' ),
			'related'    => wp_unslash( $_POST['related'] ?? '' ),
			'examples'   => preg_split( '/\R/', (string) wp_unslash( $_POST['examples'] ?? '' ) ),
			'url'        => wp_unslash( $_POST['url'] ?? '' ),
		];
		$raw['glossary_id'] = $this->current_gid();

		$raw = (array) apply_filters( 'citekit_glossary_admin_save', $raw );
		$res = $this->save( $raw );
		if ( is_wp_error( $res ) ) {
			set_transient( 'citekit_glossary_notice_' . get_current_user_id(), [ 'type' => 'error', 'text' => $res->get_error_message() ], 60 );
			$this->redirect( $raw['id'] ? [ 'edit' => $raw['id'] ] : [ 'new' => 1 ] );
		}
		set_transient( 'citekit_glossary_notice_' . get_current_user_id(), [ 'type' => 'success', 'text' => $raw['id'] ? 'Glossary term updated.' : 'Glossary term added.' ], 60 );
		$this->redirect( [] );
	}

	public function handle_delete(): void {
		if ( ! current_user_can( CiteKit_Roles::EDIT_GLOSSARY ) ) wp_die( 'Not allowed.' );
		check_admin_referer( 'citekit_glossary_delete' );
		$id = (int) ( $_POST['id'] ?? 0 );
		if ( $id ) $this->delete( $id );
		set_transient( 'citekit_glossary_notice_' . get_current_user_id(), [ 'type' => 'success', 'text' => 'Glossary term deleted. Tooltips that linked to it keep working as plain tooltips.' ], 60 );
		$this->redirect( [] );
	}

	public function handle_import(): void {
		if ( ! current_user_can( CiteKit_Roles::EDIT_GLOSSARY ) ) wp_die( 'Not allowed.' );
		check_admin_referer( 'citekit_glossary_import' );

		$mode    = ( $_POST['on_existing'] ?? 'update' ) === 'skip' ? 'skip' : 'update';
		$content = '';
		$name    = '';

		if ( ! empty( $_FILES['glossary_file']['tmp_name'] ) && is_uploaded_file( $_FILES['glossary_file']['tmp_name'] ) ) {
			$content = (string) file_get_contents( $_FILES['glossary_file']['tmp_name'] );
			$name    = (string) $_FILES['glossary_file']['name'];
		} elseif ( ! empty( $_POST['glossary_text'] ) ) {
			$content = (string) wp_unslash( $_POST['glossary_text'] );
			$name    = 'pasted.' . ( in_array( $_POST['paste_format'] ?? '', [ 'json', 'csv', 'txt' ], true ) ? $_POST['paste_format'] : '' );
		}

		if ( trim( $content ) === '' ) {
			set_transient( 'citekit_glossary_notice_' . get_current_user_id(), [ 'type' => 'error', 'text' => 'Choose a glossary file or paste glossary text to import.' ], 60 );
			$this->redirect( [ 'import' => 1 ] );
		}

		$format = $this->detect_format( $name, $content );
		$raws   = $this->parse( $content, $format );
		if ( is_wp_error( $raws ) ) {
			set_transient( 'citekit_glossary_notice_' . get_current_user_id(), [ 'type' => 'error', 'text' => $raws->get_error_message() ], 60 );
			$this->redirect( [ 'import' => 1 ] );
		}

		$report = $this->import( $raws, $mode );
		$text   = sprintf( 'Import finished (%s): %d added, %d updated, %d skipped.', strtoupper( $format ), $report['created'], $report['updated'], $report['skipped'] );
		set_transient( 'citekit_glossary_notice_' . get_current_user_id(), [
			'type'   => $report['errors'] ? 'warning' : 'success',
			'text'   => $text,
			'errors' => $report['errors'],
		], 60 );
		$this->redirect( $report['errors'] ? [ 'import' => 1 ] : [] );
	}

	public function handle_export(): void {
		if ( ! current_user_can( CiteKit_Roles::EDIT_GLOSSARY ) ) wp_die( 'Not allowed.' );
		check_admin_referer( 'citekit_glossary_export' );
		$format = in_array( $_GET['format'] ?? '', [ 'json', 'csv', 'txt' ], true ) ? $_GET['format'] : 'json';
		$mime   = [ 'json' => 'application/json', 'csv' => 'text/csv', 'txt' => 'text/plain' ][ $format ];
		nocache_headers();
		header( 'Content-Type: ' . $mime . '; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="glossary.' . $format . '"' );
		echo $this->serialize( $this->get_all(), $format ); // phpcs:ignore WordPress.Security.EscapeOutput -- file download
		exit;
	}

	public function render_page(): void {
		if ( ! current_user_can( CiteKit_Roles::EDIT_GLOSSARY ) ) return;

		$notice = get_transient( 'citekit_glossary_notice_' . get_current_user_id() );
		if ( $notice ) delete_transient( 'citekit_glossary_notice_' . get_current_user_id() );

		$editing = null;
		$view    = 'list';
		if ( ! empty( $_GET['edit'] ) )   { $editing = $this->get( (int) $_GET['edit'] ); $view = $editing ? 'form' : 'list'; }
		if ( ! empty( $_GET['new'] ) )    { $view = 'form'; }
		if ( ! empty( $_GET['import'] ) ) { $view = 'import'; }

		$gid      = $this->current_gid();
		$entries  = $this->get_all( 'term', $gid );
		$by_slug  = [];
		foreach ( $entries as $e ) $by_slug[ $e['slug'] ] = $e;
		$concepts = array_values( array_unique( array_filter( array_map( function ( $e ) { return $e['concept']; }, $entries ) ) ) );
		sort( $concepts );
		?>
		<div class="wrap ck-glossary-page">
			<?php CiteKit_Manager::masthead(); ?>
			<div class="ck-page-header">
				<div>
					<h1 class="ck-page-title">Glossary</h1>
					<p class="ck-page-description">Structured terminology alongside your references. A glossary term is a definition your site reuses — technical terms, abbreviations, named frameworks, industry vocabulary — kept consistent across content and importable from JSON, CSV, or TXT.</p>
				</div>
				<div class="ck-page-actions">
					<a class="ck-button" href="<?php echo esc_url( $this->page_url( [ 'import' => 1 ] ) ); ?>">Import Glossary</a>
					<a class="ck-button ck-button--primary" href="<?php echo esc_url( $this->page_url( [ 'new' => 1 ] ) ); ?>">+ Add term</a>
				</div>
			</div>

			<?php

			do_action( 'citekit_glossary_admin_after_header', $gid );
			?>

			<?php if ( $notice ) : ?>
				<div class="ck-notice ck-notice--<?php echo esc_attr( $notice['type'] ); ?>">
					<div>
						<?php echo esc_html( $notice['text'] ); ?>
						<?php if ( ! empty( $notice['errors'] ) ) : ?>
							<ul class="ck-notice__list">
								<?php foreach ( $notice['errors'] as $err ) : ?><li><?php echo esc_html( $err ); ?></li><?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $view === 'form' ) : $this->render_form( $editing, $concepts, $entries ); ?>
			<?php elseif ( $view === 'import' ) : $this->render_import(); ?>
			<?php else : $this->render_list( $entries, $by_slug ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_list( array $entries, array $by_slug ): void {
		$export_nonce = wp_create_nonce( 'citekit_glossary_export' );
		$export = function ( string $f ) use ( $export_nonce ) {
			return admin_url( 'admin-post.php?action=citekit_glossary_export&format=' . $f . '&_wpnonce=' . $export_nonce );
		};
		?>
		<div class="ck-card">
			<div class="ck-card__header">
				<div class="ck-card__title-row">
					<div>
						<h2 class="ck-card__title"><?php echo count( $entries ); ?> <?php echo count( $entries ) === 1 ? 'term' : 'terms'; ?></h2>
						<p class="ck-card__description">Sorted alphabetically. Terms created from tooltips appear here like any other and can be enriched with aliases, examples, a concept, and related terms.</p>
					</div>
					<?php if ( $entries ) : ?>
					<div class="ck-export">
						<span class="ck-export__label">Export</span>
						<a class="ck-button ck-button--quiet" href="<?php echo esc_url( $export( 'json' ) ); ?>">JSON</a>
						<a class="ck-button ck-button--quiet" href="<?php echo esc_url( $export( 'csv' ) ); ?>">CSV</a>
						<a class="ck-button ck-button--quiet" href="<?php echo esc_url( $export( 'txt' ) ); ?>">TXT</a>
					</div>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( ! $entries ) : ?>
				<div class="ck-card__body ck-empty">
					<p class="ck-empty__title">No glossary terms yet.</p>
					<p>Add a term by hand, import a glossary file, or turn on <strong>Add to Glossary</strong> on any tooltip in the post editor.</p>
					<p class="ck-empty__actions">
						<a class="ck-button ck-button--primary" href="<?php echo esc_url( $this->page_url( [ 'new' => 1 ] ) ); ?>">+ Add term</a>
						<a class="ck-button" href="<?php echo esc_url( $this->page_url( [ 'import' => 1 ] ) ); ?>">Import Glossary</a>
					</p>
				</div>
			<?php else : ?>
				<div class="ck-term-table">
					<div class="ck-term-row ck-term-row--head">
						<div>Term</div><div>Definition</div><div>Concept</div><div>Used in</div><div></div>
					</div>
					<?php foreach ( $entries as $e ) : $uses = $this->tooltip_usage( $e['id'] ); ?>
					<div class="ck-term-row">
						<div class="ck-term-cell">
							<a class="ck-term__name" href="<?php echo esc_url( $this->page_url( [ 'edit' => $e['id'] ] ) ); ?>"><?php echo esc_html( $e['term'] ); ?></a>
							<code class="ck-term__slug"><?php echo esc_html( $e['slug'] ); ?></code>
							<?php if ( $e['aliases'] ) : ?><span class="ck-term__aliases">also: <?php echo esc_html( implode( ', ', $e['aliases'] ) ); ?></span><?php endif; ?>
						</div>
						<div class="ck-term-cell ck-term__definition">
							<?php echo esc_html( $e['definition'] ); ?>
							<?php if ( $e['related'] ) : ?>
								<div class="ck-term__related">Related:
									<?php foreach ( $e['related'] as $rs ) :
										if ( isset( $by_slug[ $rs ] ) ) : ?>
											<a href="<?php echo esc_url( $this->page_url( [ 'edit' => $by_slug[ $rs ]['id'] ] ) ); ?>"><?php echo esc_html( $by_slug[ $rs ]['term'] ); ?></a>
										<?php else : ?>
											<span class="ck-term__missing" title="No glossary term has this slug yet"><?php echo esc_html( $rs ); ?></span>
										<?php endif;
									endforeach; ?>
								</div>
							<?php endif; ?>
						</div>
						<div class="ck-term-cell"><?php echo $e['concept'] !== '' ? '<span class="ck-badge">' . esc_html( $e['concept'] ) . '</span>' : '<span class="ck-muted">—</span>'; ?></div>
						<div class="ck-term-cell"><?php echo $uses ? esc_html( $uses . ( $uses === 1 ? ' tooltip' : ' tooltips' ) ) : '<span class="ck-muted">—</span>'; ?></div>
						<div class="ck-term-cell ck-term-actions">
							<a class="ck-button ck-button--quiet" href="<?php echo esc_url( $this->page_url( [ 'edit' => $e['id'] ] ) ); ?>">Edit</a>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Delete this glossary term? Tooltips linked to it will keep working as plain tooltips.');">
								<?php wp_nonce_field( 'citekit_glossary_delete' ); ?>
								<input type="hidden" name="action" value="citekit_glossary_delete">
								<input type="hidden" name="id" value="<?php echo (int) $e['id']; ?>">
								<button type="submit" class="ck-button ck-button--quiet ck-button--danger">Delete</button>
							</form>
						</div>
					</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>

		<div class="ck-card ck-card--help">
			<div class="ck-card__body">
				<h3 class="ck-help__title">Display a glossary in content</h3>
				<p>Use <code>[glossary]</code> to list every term alphabetically, <code>[glossary group="concept"]</code> to group terms by concept, or <code>[glossary concept="reference-management"]</code> to show one concept only. Each term gets an anchor (<code>#slug</code>) so the <code>url</code> field can point at it.</p>
				<?php if ( class_exists( 'CiteKit_Glossary_Schema' ) ) : ?>
					<p>Structured data: schema.org <code>DefinedTermSet</code> / <code>DefinedTerm</code> JSON-LD is emitted for the glossary page and for linked tooltips — configure it under <a href="<?php echo esc_url( admin_url( 'admin.php?page=citekit-settings' ) ); ?>">Settings → Glossary Structured Data</a>.</p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	private function render_form( ?array $e, array $concepts, array $entries ): void {
		$is_edit = (bool) $e;
		$e = $e ?: [ 'id' => 0, 'term' => '', 'slug' => '', 'definition' => '', 'aliases' => [], 'concept' => '', 'related' => [], 'examples' => [], 'url' => '' ];
		$uses = $is_edit ? $this->tooltip_usage( $e['id'] ) : 0;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ck-card ck-form-card">
			<?php wp_nonce_field( 'citekit_glossary_save' ); ?>
			<input type="hidden" name="action" value="citekit_glossary_save">
			<input type="hidden" name="id" value="<?php echo (int) $e['id']; ?>">
			<div class="ck-card__header">
				<div class="ck-card__title-row">
					<div>
						<h2 class="ck-card__title"><?php echo $is_edit ? 'Edit term' : 'Add term'; ?></h2>
						<p class="ck-card__description">Term and Definition are required. Everything else is optional.</p>
					</div>
					<?php if ( $uses ) : ?><span class="ck-badge ck-badge--info">Used in <?php echo (int) $uses; ?> <?php echo $uses === 1 ? 'tooltip' : 'tooltips'; ?></span><?php endif; ?>
				</div>
			</div>
			<div class="ck-card__body">
				<div class="ck-form-grid">
					<div class="ck-field">
						<label class="ck-label" for="ck-term">Term <span class="ck-label__req">required</span></label>
						<input class="ck-input" id="ck-term" name="term" required value="<?php echo esc_attr( $e['term'] ); ?>" placeholder="e.g. Open access">
					</div>
					<div class="ck-field">
						<label class="ck-label" for="ck-slug">Slug <span class="ck-label__hint">generated from the term if blank</span></label>
						<input class="ck-input ck-input--mono" id="ck-slug" name="slug" value="<?php echo esc_attr( $e['slug'] ); ?>" placeholder="open-access">
					</div>
				</div>
				<div class="ck-field">
					<label class="ck-label" for="ck-definition">Definition <span class="ck-label__req">required</span></label>
					<textarea class="ck-textarea" id="ck-definition" name="definition" rows="4" required placeholder="A clear, reusable definition of the term."><?php echo esc_textarea( $e['definition'] ); ?></textarea>
				</div>
				<div class="ck-form-grid">
					<div class="ck-field">
						<label class="ck-label" for="ck-aliases">Aliases <span class="ck-label__hint">comma-separated</span></label>
						<input class="ck-input" id="ck-aliases" name="aliases" value="<?php echo esc_attr( implode( ', ', $e['aliases'] ) ); ?>" placeholder="OA, open-access publishing">
					</div>
					<div class="ck-field">
						<label class="ck-label" for="ck-concept">Concept <span class="ck-label__hint">groups terms into a broader category</span></label>
						<input class="ck-input" id="ck-concept" name="concept" list="ck-concepts" value="<?php echo esc_attr( $e['concept'] ); ?>" placeholder="e.g. publishing">
						<datalist id="ck-concepts"><?php foreach ( $concepts as $c ) : ?><option value="<?php echo esc_attr( $c ); ?>"><?php endforeach; ?></datalist>
					</div>
				</div>
				<div class="ck-form-grid">
					<div class="ck-field">
						<label class="ck-label" for="ck-related">Related Terms <span class="ck-label__hint">slugs, comma-separated</span></label>
						<input class="ck-input ck-input--mono" id="ck-related" name="related" list="ck-slugs" value="<?php echo esc_attr( implode( ', ', $e['related'] ) ); ?>" placeholder="reference, citation">
						<datalist id="ck-slugs"><?php foreach ( $entries as $x ) : if ( $x['id'] !== $e['id'] ) : ?><option value="<?php echo esc_attr( $x['slug'] ); ?>"><?php echo esc_html( $x['term'] ); ?></option><?php endif; endforeach; ?></datalist>
					</div>
					<div class="ck-field">
						<label class="ck-label" for="ck-url">URL <span class="ck-label__hint">where the term is explained, e.g. /glossary/#open-access</span></label>
						<input class="ck-input ck-input--mono" id="ck-url" name="url" value="<?php echo esc_attr( $e['url'] ); ?>" placeholder="/glossary/#open-access">
					</div>
				</div>
				<div class="ck-field">
					<label class="ck-label" for="ck-examples">Examples <span class="ck-label__hint">one per line</span></label>
					<textarea class="ck-textarea" id="ck-examples" name="examples" rows="3" placeholder="Usage examples that show the term in a sentence."><?php echo esc_textarea( implode( "\n", $e['examples'] ) ); ?></textarea>
				</div>
				<?php

				do_action( 'citekit_glossary_admin_form_fields', $e, $is_edit );
				?>
				<div class="ck-form-footer">
					<a class="ck-button" href="<?php echo esc_url( $this->page_url() ); ?>">Cancel</a>
					<button type="submit" class="ck-button ck-button--primary"><?php echo $is_edit ? 'Save term' : 'Add term'; ?></button>
				</div>
			</div>
		</form>
		<?php
	}

	private function render_import(): void {
		?>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ck-card ck-form-card">
			<?php wp_nonce_field( 'citekit_glossary_import' ); ?>
			<input type="hidden" name="action" value="citekit_glossary_import">
			<div class="ck-card__header">
				<h2 class="ck-card__title">Import Glossary</h2>
				<p class="ck-card__description">Upload <code>glossary.json</code>, <code>glossary.csv</code>, or <code>glossary.txt</code>. All three normalize into the same glossary terms. Records missing a term or definition are reported and skipped; nothing partial is written.</p>
			</div>
			<div class="ck-card__body">
				<div class="ck-field">
					<label class="ck-label" for="ck-file">Glossary file</label>
					<input type="file" id="ck-file" name="glossary_file" accept=".json,.csv,.txt,application/json,text/csv,text/plain">
				</div>
				<div class="ck-field">
					<label class="ck-label" for="ck-paste">Or paste glossary text <span class="ck-label__hint">format is detected; pick it below if detection guesses wrong</span></label>
					<textarea class="ck-textarea ck-textarea--mono" id="ck-paste" name="glossary_text" rows="8" placeholder='Term: Citation&#10;Definition: A reference to a source within published content.&#10;&#10;Or paste JSON or CSV — see the examples below.'></textarea>
					<div class="ck-inline-options">
						<label><input type="radio" name="paste_format" value="" checked> Detect</label>
						<label><input type="radio" name="paste_format" value="json"> JSON</label>
						<label><input type="radio" name="paste_format" value="csv"> CSV</label>
						<label><input type="radio" name="paste_format" value="txt"> TXT</label>
					</div>
				</div>
				<div class="ck-field">
					<span class="ck-label">If a term already exists <span class="ck-label__hint">matched by slug</span></span>
					<div class="ck-inline-options">
						<label><input type="radio" name="on_existing" value="update" checked> Update it with the imported values</label>
						<label><input type="radio" name="on_existing" value="skip"> Skip it, keep mine</label>
					</div>
				</div>

				<details class="ck-format-help" open>
					<summary>What each format looks like</summary>
					<div class="ck-format-help__grid">
						<div>
							<h4>JSON</h4>
<pre>{
  "terms": [
    {
      "term": "Reference Set",
      "slug": "reference-set",
      "definition": "A collection of references associated with a particular article.",
      "aliases": ["source set"],
      "concept": "reference-management",
      "related": ["reference", "citation"],
      "examples": ["The references used in one article form a Reference Set."],
      "url": "/glossary/#reference-set"
    }
  ]
}</pre>
						</div>
						<div>
							<h4>CSV</h4>
<pre>term,slug,definition,aliases,concept,related,example,url
Reference Set,reference-set,"A collection of references associated with a particular article.","source set",reference-management,"reference|citation","The references used in one article form a Reference Set.","/glossary/#reference-set"</pre>
							<p>List values (aliases, related, examples) use <code>|</code> between items.</p>
						</div>
						<div>
							<h4>TXT</h4>
<pre>Term: Reference Set
Slug: reference-set
Definition: A collection of references associated with a particular article.
Aliases: source set
Concept: reference-management
Related: reference, citation
Example: The references used in one article form a Reference Set.
URL: /glossary/#reference-set

Term: Citation
Definition: A reference to a source within published content.</pre>
							<p>One term per block, blank line between blocks. <code>Example:</code> may repeat.</p>
						</div>
					</div>
					<p class="ck-format-help__note"><strong>Required:</strong> term, definition. <strong>Optional:</strong> slug, aliases, concept, related, example/examples, url.</p>
				</details>

				<div class="ck-form-footer">
					<a class="ck-button" href="<?php echo esc_url( $this->page_url() ); ?>">Cancel</a>
					<button type="submit" class="ck-button ck-button--primary">Import</button>
				</div>
			</div>
		</form>
		<?php
	}

	private function ajax_guard(): void {
		check_ajax_referer( 'citekit_box_nonce', 'nonce' );
		if ( ! current_user_can( CiteKit_Roles::USE_GLOSSARY ) ) {
			wp_send_json_error( [ 'message' => 'Not allowed.' ], 403 );
		}
	}

	public function ajax_link(): void {
		$this->ajax_guard();

		$id   = (int) ( $_POST['id'] ?? 0 );
		$term = sanitize_text_field( wp_unslash( $_POST['term'] ?? '' ) );
		$def  = wp_kses_post( wp_unslash( $_POST['definition'] ?? '' ) );
		$sync = ! empty( $_POST['sync'] );
		$def_plain = trim( wp_strip_all_tags( $def ) );

		$can_edit = current_user_can( CiteKit_Roles::EDIT_GLOSSARY );

		if ( $id ) {
			$e = $this->get( $id );
			if ( $e ) {
				if ( $sync && $can_edit && $def_plain !== '' && $def_plain !== $e['definition'] ) {
					$e['definition'] = $def_plain;
					$res = $this->save( $e );
					if ( is_wp_error( $res ) ) wp_send_json_error( [ 'message' => $res->get_error_message() ] );
					$e = $this->get( $id );
				}
				wp_send_json_success( [ 'id' => $e['id'], 'term' => $e['term'], 'slug' => $e['slug'], 'definition' => $e['definition'], 'created' => false ] );
			}

		}

		if ( $term === '' ) wp_send_json_error( [ 'message' => 'Add a term before adding it to the glossary.' ] );

		$target = $this->tooltip_gid();
		$match  = $this->find_by_term_anywhere( $term, $target );
		if ( $match ) {
			if ( $sync && $can_edit && $def_plain !== '' && $def_plain !== $match['definition'] ) {
				$match['definition'] = $def_plain;
				$res = $this->save( $match );
				if ( is_wp_error( $res ) ) wp_send_json_error( [ 'message' => $res->get_error_message() ] );
				$match = $this->get( $match['id'] );
			}
			wp_send_json_success( [ 'id' => $match['id'], 'term' => $match['term'], 'slug' => $match['slug'], 'definition' => $match['definition'], 'created' => false, 'glossary_id' => (int) $match['glossary_id'], 'glossary' => $this->set_name( (int) $match['glossary_id'] ) ] );
		}

		if ( $def_plain === '' ) wp_send_json_error( [ 'message' => 'Add a definition before adding this term to the glossary.' ] );

		$res = $this->save( [ 'term' => $term, 'definition' => $def_plain, 'glossary_id' => $target ] );
		if ( is_wp_error( $res ) ) wp_send_json_error( [ 'message' => $res->get_error_message() ] );
		$e = $this->get( (int) $res );
		wp_send_json_success( [ 'id' => $e['id'], 'term' => $e['term'], 'slug' => $e['slug'], 'definition' => $e['definition'], 'created' => true, 'glossary_id' => (int) $e['glossary_id'], 'glossary' => $this->set_name( (int) $e['glossary_id'] ) ] );
	}

	public function ajax_lookup(): void {
		$this->ajax_guard();
		$id = (int) ( $_POST['id'] ?? 0 );
		$e  = $id ? $this->get( $id ) : null;
		if ( ! $e ) wp_send_json_error( [ 'message' => 'Glossary term not found.' ] );
		wp_send_json_success( [ 'id' => $e['id'], 'term' => $e['term'], 'slug' => $e['slug'], 'definition' => $e['definition'], 'edit_url' => $this->page_url( [ 'edit' => $e['id'] ] ) ] );
	}

	public function sc_glossary( $atts ): string {
		$a = shortcode_atts( [
			'view'     => 'terms',
			'group'    => 'alphabetical',
			'concept'  => '',
			'examples' => '1',
			'glossary' => 0,
			'search'   => '1',
			'nav'      => '1',
		], $atts );

		$view  = strtolower( trim( (string) $a['view'] ) ) === 'toc' ? 'toc' : 'terms';
		$group = strtolower( trim( (string) $a['group'] ) ) === 'concept' ? 'concept' : 'alphabetical';
		$only  = trim( (string) $a['concept'] );

		$set = (int) $a['glossary'] > 0 ? $this->licensed_set( (int) $a['glossary'] ) : $this->default_set();
		if ( ! $set ) return '';

		$entries = $this->get_all( 'term', $set['id'] );
		if ( $only !== '' ) {
			$entries = array_filter( $entries, function ( $e ) use ( $only ) { return $e['concept'] === $only; } );
		}
		if ( ! $entries ) return '';

		$by_slug = [];
		foreach ( $entries as $e ) $by_slug[ $e['slug'] ] = $e;

		$show_examples = ! in_array( strtolower( (string) $a['examples'] ), [ '0', 'false', 'no' ], true );

		do_action( 'citekit_glossary_rendered', array_values( $entries ), $a );

		$pages = CiteKit_Glossary_Pages::has_term_pages( $set );

		$render_term = function ( array $e ) use ( $by_slug, $show_examples, $set, $pages ) {
			$match = $this->norm_term( $e['term'] . ' ' . implode( ' ', $e['aliases'] ) . ' ' . $e['definition'] );
			$h  = '<div class="ck-glossary__term" id="' . esc_attr( $e['slug'] ) . '"'
				. ' data-ck-match="' . esc_attr( $match ) . '"'
				. ' data-ck-concept="' . esc_attr( sanitize_title( $e['concept'] ) ) . '">';
			$name = esc_html( $e['term'] );
			if ( $pages ) {
				$name = '<a href="' . esc_url( CiteKit_Glossary_Pages::term_url( $e, $set ) ) . '">' . $name . '</a>';
			}
			$h .= '<dt class="ck-glossary__name">' . $name;
			if ( $e['aliases'] ) $h .= ' <span class="ck-glossary__aliases">(' . esc_html( implode( ', ', $e['aliases'] ) ) . ')</span>';
			$h .= '</dt><dd class="ck-glossary__definition">' . $this->definition_html( $e );
			if ( $show_examples && $e['examples'] ) {
				$h .= '<ul class="ck-glossary__examples">';
				foreach ( $e['examples'] as $ex ) $h .= '<li>' . esc_html( $ex ) . '</li>';
				$h .= '</ul>';
			}
			$links = [];
			foreach ( $e['related'] as $rs ) {
				if ( ! isset( $by_slug[ $rs ] ) ) continue;
				$href    = $pages ? CiteKit_Glossary_Pages::term_url( $by_slug[ $rs ], $set ) : '#' . $rs;
				$links[] = '<a href="' . esc_url( $href ) . '">' . esc_html( $by_slug[ $rs ]['term'] ) . '</a>';
			}
			if ( $links ) $h .= '<p class="ck-glossary__related">See also: ' . implode( ', ', $links ) . '</p>';
			return $h . '</dd></div>';
		};

		$groups = [];
		if ( $group === 'concept' ) {
			foreach ( $entries as $e ) $groups[ $e['concept'] ][] = $e;
			ksort( $groups );
			if ( isset( $groups[''] ) ) { $rest = $groups['']; unset( $groups[''] ); $groups[''] = $rest; }
		}

		$this->enqueue_front();

		$out = '<div class="ck-glossary ck-glossary--' . esc_attr( $view ) . '" data-ck-glossary="' . (int) $set['id'] . '">';

		if ( $view !== 'toc' && ! in_array( strtolower( (string) $a['search'] ), [ '0', 'false', 'no' ], true ) ) {
			$out .= $this->render_search( $entries, $set, $only === '' );
		}
		if ( $view !== 'toc' && $group !== 'concept' && ! in_array( strtolower( (string) $a['nav'] ), [ '0', 'false', 'no' ], true ) ) {
			$out .= $this->render_az( $entries );
		}

		if ( $view === 'toc' ) {
			$links = [];
			if ( $group === 'concept' ) {
				foreach ( $groups as $concept => $list ) {
					$label   = $concept !== '' ? $this->concept_label( (string) $concept ) : 'Other terms';
					$links[] = '<li class="ck-glossary__toc-item"><a href="#' . esc_attr( $this->concept_anchor( (string) $concept ) ) . '">'
						. esc_html( $label ) . '</a></li>';
				}
			} else {
				foreach ( $entries as $e ) {
					$links[] = '<li class="ck-glossary__toc-item"><a href="#' . esc_attr( $e['slug'] ) . '">'
						. esc_html( $e['term'] ) . '</a></li>';
				}
			}
			$label = $group === 'concept' ? 'Glossary concepts' : 'Glossary terms';
			$out  .= '<nav class="ck-glossary__toc" aria-label="' . esc_attr( $label ) . '"><ul class="ck-glossary__toc-list">'
				. implode( '', $links ) . '</ul></nav>';

			return $out . '</div>';
		}

		if ( $group === 'concept' ) {
			foreach ( $groups as $concept => $list ) {
				$out .= '<section class="ck-glossary__group" id="' . esc_attr( $this->concept_anchor( (string) $concept ) ) . '">';
				$out .= '<h3 class="ck-glossary__group-title">' . esc_html( $concept !== '' ? $this->concept_label( $concept ) : 'Other terms' ) . '</h3><dl>';
				foreach ( $list as $e ) $out .= $render_term( $e );
				$out .= '</dl></section>';
			}
		} else {
			$out .= '<dl>';
			foreach ( $entries as $e ) $out .= $render_term( $e );
			$out .= '</dl>';
		}

		return $out . '</div>';
	}

	public function enqueue_front(): void {
		// Glossary lists and terms are styled by the shared CiteKit stylesheet.
		if ( class_exists( 'CiteKit_Manager' ) ) CiteKit_Manager::instance()->front_assets();
		$dir = plugin_dir_path( dirname( __FILE__ ) );
		$url = plugin_dir_url( dirname( __FILE__ ) );
		if ( file_exists( $dir . 'assets/css/glossary-front.css' ) ) {
			wp_enqueue_style( 'citekit-glossary-front', $url . 'assets/css/glossary-front.css', [], self::asset_version( 'assets/css/glossary-front.css' ) );
		}
		if ( file_exists( $dir . 'assets/js/glossary-front.js' ) ) {
			wp_enqueue_script( 'citekit-glossary-front', $url . 'assets/js/glossary-front.js', [], CiteKit_Manager::VERSION, true );
		}
	}

	public function definition_html( array $e, string $context = 'list' ): string {
		return (string) apply_filters( 'citekit_glossary_definition_html', esc_html( $e['definition'] ), $e, $context );
	}

	private function render_search( array $entries, array $set, bool $with_concepts ): string {
		$uid      = 'ck-gloss-' . (int) $set['id'];
		$concepts = [];
		foreach ( $entries as $e ) {
			if ( '' !== $e['concept'] ) $concepts[ sanitize_title( $e['concept'] ) ] = $this->concept_label( $e['concept'] );
		}
		natcasesort( $concepts );

		$h  = '<div class="ck-glossary__search" data-ck-search>';
		$h .= '<label class="ck-glossary__search-label" for="' . esc_attr( $uid ) . '-q">' . esc_html__( 'Search terms', 'reference-manager' ) . '</label>';
		$h .= '<input type="search" class="ck-glossary__search-input" id="' . esc_attr( $uid ) . '-q" data-ck-search-input autocomplete="off" placeholder="' . esc_attr__( 'Search this glossary', 'reference-manager' ) . '">';
		if ( $with_concepts && $concepts ) {
			$h .= '<label class="ck-glossary__search-label" for="' . esc_attr( $uid ) . '-c">' . esc_html__( 'Concept', 'reference-manager' ) . '</label>';
			$h .= '<select class="ck-glossary__search-select" id="' . esc_attr( $uid ) . '-c" data-ck-search-concept><option value="">' . esc_html__( 'All concepts', 'reference-manager' ) . '</option>';
			foreach ( $concepts as $slug => $label ) {
				$h .= '<option value="' . esc_attr( $slug ) . '">' . esc_html( $label ) . '</option>';
			}
			$h .= '</select>';
		}
		$h .= '<p class="ck-glossary__search-count" data-ck-search-count role="status"></p>';
		return $h . '</div>';
	}

	private function render_az( array $entries ): string {
		$have = [];
		foreach ( $entries as $e ) {
			$c = strtoupper( substr( remove_accents( $e['term'] ), 0, 1 ) );
			$have[ preg_match( '/[A-Z]/', $c ) ? $c : '#' ] = true;
		}
		$letters = range( 'A', 'Z' );
		if ( isset( $have['#'] ) ) $letters[] = '#';

		$h = '<nav class="ck-glossary__az" aria-label="' . esc_attr__( 'Jump to letter', 'reference-manager' ) . '"><ul>';
		foreach ( $letters as $l ) {
			$h .= isset( $have[ $l ] )
				? '<li><a href="#" data-ck-letter="' . esc_attr( $l ) . '">' . esc_html( $l ) . '</a></li>'
				: '<li><span aria-disabled="true">' . esc_html( $l ) . '</span></li>';
		}
		return $h . '</ul></nav>';
	}

	public function concept_anchor( string $concept ): string {
		$slug = sanitize_title( $concept );
		return 'ck-concept-' . ( $slug !== '' ? $slug : 'other' );
	}

	public function concept_label( string $slug ): string {
		return ucwords( str_replace( [ '-', '_' ], ' ', $slug ) );
	}
}
