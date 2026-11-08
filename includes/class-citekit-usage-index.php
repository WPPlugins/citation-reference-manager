<?php
/**
 * Which posts cite which references, kept as rows ( post_id, ref_uuid ) and updated whenever a
 * post is saved, so finding and counting the posts that cite a reference is an indexed lookup
 * instead of a search through the content of every post.
 *
 * The index holds every post that cites anything, whatever its status or type; status and type
 * are read from wp_posts when it is queried, so publishing, trashing or restoring a post needs
 * no change here. Citations are read from post content by the same parser as everywhere else.
 *
 * On sites that already have posts it is built once, in the background, a batch at a time.
 * Until that build has finished it answers nothing (ready() is false) and CiteKit searches
 * post content as before. Once a day the index is checked against the posts again, for
 * changes made without WordPress knowing (imports and direct database edits).
 */

defined( 'ABSPATH' ) || exit;

class CiteKit_Usage_Index {

	const TABLE    = 'citekit_citation_usage';
	const STATE    = 'citekit_usage_index';
	const SCHEMA   = 1;
	const BATCH    = 200;
	const HOOK_RUN = 'citekit_usage_index_batch';
	const HOOK_DAY = 'citekit_usage_index_daily';

	/** Post types that never hold citations of their own. */
	const SKIP_TYPES = [ 'revision', 'nav_menu_item', 'attachment', 'customize_changeset', 'oembed_cache', 'wp_global_styles' ];

	/** @var callable(string):array */
	private $ids_of;
	private ?array $state = null;

	public function __construct( callable $ids_of ) {
		$this->ids_of = $ids_of;
		add_action( self::HOOK_RUN, [ $this, 'run_batch' ] );
		add_action( self::HOOK_DAY, [ $this, 'start_check' ] );
		add_action( 'admin_init', [ $this, 'maybe_install' ], 6 );
		add_action( 'citekit_ref_renamed', [ $this, 'rename' ], 10, 2 );
	}

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/* ---------------------------------------------------------------- State */

	private function state(): array {
		if ( null === $this->state ) {
			$s = get_option( self::STATE );
			$this->state = is_array( $s ) ? $s : [];
		}
		return $this->state;
	}

	private function save_state( array $s ): void {
		$this->state = $s;
		update_option( self::STATE, $s, false );
	}

	/** Whether the index is complete and can answer for every post. */
	public function ready(): bool {
		$s = $this->state();
		return (int) ( $s['schema'] ?? 0 ) === self::SCHEMA && ( $s['status'] ?? '' ) === 'ready';
	}

	/** Creates the table on first use (or after a schema change) and starts the first build. */
	public function maybe_install(): void {
		$s = $this->state();
		if ( (int) ( $s['schema'] ?? 0 ) === self::SCHEMA ) {
			$this->keep_scheduled();
			return;
		}
		$this->install();
	}

	public function install(): void {
		global $wpdb;
		$t       = self::table();
		$charset = (string) $wpdb->charset;
		// Citation ids are matched exactly, as the post content parser matches them.
		$col = ( 'utf8mb4' === $charset || 'utf8' === $charset )
			? "VARCHAR(150) CHARACTER SET {$charset} COLLATE {$charset}_bin NOT NULL"
			: 'VARCHAR(150) BINARY NOT NULL';
		$sql = "CREATE TABLE `$t` (
			post_id  BIGINT UNSIGNED NOT NULL,
			ref_uuid $col,
			PRIMARY KEY  (post_id,ref_uuid),
			KEY ref_uuid (ref_uuid)
		) {$wpdb->get_charset_collate()};";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) return;
		$this->restart();
	}

	/** Builds the index again from the posts, in the background. */
	public function restart(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM `' . self::table() . '`' );
		$this->save_state( [ 'schema' => self::SCHEMA, 'status' => 'building', 'cursor' => 0, 'started' => time() ] );
		$this->schedule_batch( 0 );
		$this->keep_scheduled();
	}

	private function keep_scheduled(): void {
		if ( ! function_exists( 'wp_next_scheduled' ) ) return;
		if ( ! wp_next_scheduled( self::HOOK_DAY ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::HOOK_DAY );
		}
		$s = $this->state();
		if ( ( $s['status'] ?? '' ) === 'building' || isset( $s['check'] ) ) {
			if ( ! wp_next_scheduled( self::HOOK_RUN ) ) $this->schedule_batch( 30 );
		}
	}

	private function schedule_batch( int $delay ): void {
		if ( function_exists( 'wp_schedule_single_event' ) ) {
			wp_schedule_single_event( time() + max( 1, $delay ), self::HOOK_RUN );
		}
	}

	public static function unschedule(): void {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( self::HOOK_RUN );
			wp_clear_scheduled_hook( self::HOOK_DAY );
		}
	}

	/* ---------------------------------------------------------------- Keeping it current */

	/** The references a post is indexed as citing. */
	public function ids_for_post( int $post_id ): array {
		global $wpdb;
		return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare(
			'SELECT ref_uuid FROM `' . self::table() . '` WHERE post_id = %d', $post_id
		) ) );
	}

	/**
	 * Brings one post's rows in line with its content. Returns the references it cited before
	 * and after, so callers recount only what changed.
	 *
	 * @return array{before:string[],after:string[]}
	 */
	public function sync_post( int $post_id, string $content, string $post_type ): array {
		if ( $post_id <= 0 || in_array( $post_type, self::SKIP_TYPES, true ) ) return [ 'before' => [], 'after' => [] ];
		$after  = array_values( array_unique( array_map( 'strval', (array) call_user_func( $this->ids_of, $content ) ) ) );
		$after  = array_values( array_filter( $after, static fn( $u ) => $u !== '' && strlen( $u ) <= 150 ) );
		$before = $this->ids_for_post( $post_id );
		$gone   = array_diff( $before, $after );
		$new    = array_diff( $after, $before );
		global $wpdb;
		$t = self::table();
		foreach ( array_chunk( array_values( $gone ), 200 ) as $chunk ) {
			$ph = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM `$t` WHERE post_id = %d AND ref_uuid IN ($ph)", array_merge( [ $post_id ], $chunk ) ) );
		}
		foreach ( array_chunk( array_values( $new ), 200 ) as $chunk ) {
			$values = implode( ',', array_fill( 0, count( $chunk ), '(%d,%s)' ) );
			$args   = [];
			foreach ( $chunk as $u ) { $args[] = $post_id; $args[] = $u; }
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `$t` (post_id, ref_uuid) VALUES $values", $args ) );
		}
		return [ 'before' => $before, 'after' => $after ];
	}

	/** A post deleted for good. Returns the references it cited. */
	public function remove_post( int $post_id ): array {
		$before = $this->ids_for_post( $post_id );
		if ( $before ) {
			global $wpdb;
			$wpdb->delete( self::table(), [ 'post_id' => $post_id ], [ '%d' ] );
		}
		return $before;
	}

	/** A reference's citation id changed, and every post that cited it was rewritten. */
	public function rename( $old, $new ): void {
		$old = (string) $old;
		$new = (string) $new;
		if ( $old === '' || $new === '' || $old === $new ) return;
		global $wpdb;
		$t = self::table();
		$wpdb->query( $wpdb->prepare( "UPDATE IGNORE `$t` SET ref_uuid = %s WHERE ref_uuid = %s", $new, $old ) );
		// A post that already cited the new id as well keeps one row for it.
		$wpdb->query( $wpdb->prepare( "DELETE FROM `$t` WHERE ref_uuid = %s", $old ) );
	}

	/* ---------------------------------------------------------------- Building and checking */

	/** Starts the daily check: every post that cites anything is read again, a batch at a time. */
	public function start_check(): void {
		$s = $this->state();
		if ( (int) ( $s['schema'] ?? 0 ) !== self::SCHEMA ) return;
		if ( ( $s['status'] ?? '' ) !== 'ready' ) {
			$this->schedule_batch( 1 );
			return;
		}
		$s['check'] = 0;
		$this->save_state( $s );
		$this->schedule_batch( 1 );
	}

	/**
	 * One batch of the first build or of the daily check. Returns true while there is more to do.
	 * Also run directly (one batch) when an administrator opens the Reference Library, so a site
	 * whose scheduled tasks don't run still finishes the build.
	 */
	public function run_batch(): bool {
		$s = $this->state();
		if ( (int) ( $s['schema'] ?? 0 ) !== self::SCHEMA ) return false;
		$building = ( $s['status'] ?? '' ) === 'building';
		if ( ! $building && ! isset( $s['check'] ) ) return false;
		$key    = $building ? 'cursor' : 'check';
		$cursor = (int) ( $s[ $key ] ?? 0 );

		global $wpdb;
		$skip = "'" . implode( "','", array_map( 'esc_sql', self::SKIP_TYPES ) ) . "'";
		$rows = (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT ID, post_type, post_content FROM {$wpdb->posts}
			  WHERE ID > %d AND post_type NOT IN($skip) AND post_status <> 'auto-draft'
			    AND ( post_content LIKE '%%[cite %%' OR post_content LIKE '%%ck-cite-token%%' OR post_content LIKE '%%\"citationId\":%%' )
			  ORDER BY ID ASC LIMIT %d",
			$cursor, self::BATCH
		) );
		foreach ( $rows as $r ) {
			$this->sync_post( (int) $r->ID, (string) $r->post_content, (string) $r->post_type );
			$cursor = (int) $r->ID;
		}

		if ( count( $rows ) >= self::BATCH ) {
			$s[ $key ] = $cursor;
			$this->save_state( $s );
			$this->schedule_batch( 5 );
			return true;
		}

		// Finished: drop rows for posts that are gone or no longer cite anything.
		$this->drop_stale_rows();
		unset( $s['check'], $s['cursor'] );
		$s['status']  = 'ready';
		$s['checked'] = time();
		$this->save_state( $s );
		do_action( 'citekit_usage_index_ready' );
		return false;
	}

	private function drop_stale_rows(): void {
		global $wpdb;
		$t = self::table();
		$wpdb->query( "DELETE u FROM `$t` u LEFT JOIN {$wpdb->posts} p ON p.ID = u.post_id WHERE p.ID IS NULL" );
		$ids = (array) $wpdb->get_col(
			"SELECT DISTINCT u.post_id FROM `$t` u JOIN {$wpdb->posts} p ON p.ID = u.post_id
			  WHERE NOT ( p.post_content LIKE '%[cite %' OR p.post_content LIKE '%ck-cite-token%' OR p.post_content LIKE '%\"citationId\":%' )"
		);
		foreach ( array_chunk( array_map( 'intval', $ids ), 500 ) as $chunk ) {
			$wpdb->query( "DELETE FROM `$t` WHERE post_id IN(" . implode( ',', $chunk ) . ')' );
		}
	}

	/* ---------------------------------------------------------------- Answers */

	/**
	 * Posts citing a reference, with their title, status and type.
	 *
	 * @param string $where SQL condition on p (wp_posts), already escaped.
	 */
	public function citing( string $uuid, string $where ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT p.ID, p.post_title, p.post_status, p.post_type FROM `" . self::table() . "` u
			   JOIN {$wpdb->posts} p ON p.ID = u.post_id
			  WHERE u.ref_uuid = %s AND {$where}
			  ORDER BY p.ID",
			$uuid
		) );
	}

	public function count_citing( string $uuid, string $where ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM `" . self::table() . "` u JOIN {$wpdb->posts} p ON p.ID = u.post_id
			  WHERE u.ref_uuid = %s AND {$where}",
			$uuid
		) );
	}

	/** Published-post counts per reference. @return array<string,int> */
	public function published_counts( string $where ): array {
		global $wpdb;
		$out = [];
		foreach ( (array) $wpdb->get_results(
			"SELECT u.ref_uuid, COUNT(*) AS n FROM `" . self::table() . "` u JOIN {$wpdb->posts} p ON p.ID = u.post_id
			  WHERE {$where} GROUP BY u.ref_uuid", ARRAY_A ) as $r ) {
			$out[ (string) $r['ref_uuid'] ] = (int) $r['n'];
		}
		return $out;
	}

	/** References cited by any post matching $where, with the author of the first such post. @return array<string,int> */
	public function cited_with_first_author( string $where ): array {
		global $wpdb;
		$t   = self::table();
		$out = [];
		foreach ( (array) $wpdb->get_results(
			"SELECT u.ref_uuid, MIN(p.ID) AS first_id FROM `$t` u JOIN {$wpdb->posts} p ON p.ID = u.post_id
			  WHERE {$where} GROUP BY u.ref_uuid", ARRAY_A ) as $r ) {
			$out[ (string) $r['ref_uuid'] ] = (int) $r['first_id'];
		}
		if ( ! $out ) return [];
		$authors = [];
		foreach ( array_chunk( array_values( array_unique( $out ) ), 500 ) as $chunk ) {
			foreach ( (array) $wpdb->get_results( "SELECT ID, post_author FROM {$wpdb->posts} WHERE ID IN(" . implode( ',', array_map( 'intval', $chunk ) ) . ')', ARRAY_A ) as $p ) {
				$authors[ (int) $p['ID'] ] = (int) $p['post_author'];
			}
		}
		foreach ( $out as $u => $pid ) $out[ $u ] = $authors[ $pid ] ?? 0;
		return $out;
	}

	/** Distinct posts matching $where that cite anything. @return int[] */
	public function posts( string $where ): array {
		global $wpdb;
		return array_map( 'intval', (array) $wpdb->get_col(
			"SELECT DISTINCT u.post_id FROM `" . self::table() . "` u JOIN {$wpdb->posts} p ON p.ID = u.post_id WHERE {$where} ORDER BY u.post_id"
		) );
	}
}
