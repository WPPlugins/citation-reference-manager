<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Extension {
	const PROTOCOL        = 1;
	const REST_NS         = 'citekit/v1';
	const REST_BASE       = '/extension';
	const OPTION          = 'citekit_ext_connections';
	const DB_OPTION       = 'citekit_ext_db_version';
	const DB_VERSION      = '1.1';
	const MAX_BATCH       = 50;
	const ID_RE           = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,35}$/';
	const NEW_CODE_META   = '_citekit_ext_new_code';
	const FAIL_LIMIT      = 25;
	const FAIL_WINDOW     = 900;
	const TYPES           = [ 'journal', 'book', 'chapter', 'news', 'report', 'web' ];

	private CiteKit_Manager $manager;

	public function __construct( CiteKit_Manager $manager ) {
		$this->manager = $manager;
		add_action( 'init',                       [ $this, 'maybe_create_tables' ], 6 );
		add_action( 'rest_api_init',              [ $this, 'register_routes' ] );
		add_filter( 'rest_allowed_cors_headers',  [ $this, 'allow_key_header' ] );
		add_filter( 'wp_insert_post_data',        [ $this, 'rewrite_alias_ids' ], 20, 2 );
		add_action( 'admin_menu',                 [ $this, 'add_menu' ], 20 );
		add_action( 'admin_post_citekit_ext_generate', [ $this, 'handle_generate' ] );
		add_action( 'admin_post_citekit_ext_revoke',   [ $this, 'handle_revoke' ] );
		add_action( 'citekit_ref_deleted',        [ $this, 'forget_reference' ] );
	}

	private static function aliases_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'citekit_ref_aliases';
	}

	private static function links_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'citekit_ref_links';
	}

	private static function refs_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'citekit_citations';
	}

	public function maybe_create_tables(): void {
		if ( get_option( self::DB_OPTION ) === self::DB_VERSION ) return;
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		$a = self::aliases_table();
		$l = self::links_table();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( "CREATE TABLE $a (
  alias varchar(150) NOT NULL,
  uuid varchar(150) NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (alias),
  KEY uuid (uuid)
) $charset;" );
		dbDelta( "CREATE TABLE $l (
  uuid varchar(150) NOT NULL,
  key_id varchar(24) NOT NULL,
  linked_at datetime NOT NULL,
  PRIMARY KEY  (uuid,key_id)
) $charset;" );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $a ) ) && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $l ) ) ) {
			update_option( self::DB_OPTION, self::DB_VERSION );
		}
	}

	public function forget_reference( string $uuid ): void {
		global $wpdb;
		$wpdb->delete( self::aliases_table(), [ 'uuid' => $uuid ] );
		$wpdb->delete( self::links_table(), [ 'uuid' => $uuid ] );
	}

	private static function capability(): string {
		return (string) apply_filters( 'citekit_extension_capability', 'edit_posts' );
	}

	private static function connections(): array {
		$c = get_option( self::OPTION, [] );
		return is_array( $c ) ? $c : [];
	}

	private static function save_connections( array $c ): void {
		update_option( self::OPTION, $c, false );
	}

	private static function hash_secret( string $secret ): string {
		return hash_hmac( 'sha256', $secret, wp_salt( 'auth' ) );
	}

	public static function create_key( int $user_id, string $label ): array {
		$key_id = bin2hex( random_bytes( 6 ) );
		$secret = bin2hex( random_bytes( 32 ) );
		$c = self::connections();
		$c[ $key_id ] = [
			'hash'      => self::hash_secret( $secret ),
			'user_id'   => $user_id,
			'label'     => sanitize_text_field( $label ) ?: 'Browser extension',
			'created'   => gmdate( 'c' ),
			'last_used' => '',
		];
		self::save_connections( $c );
		return [ $key_id, 'ckx_' . $key_id . '_' . $secret ];
	}

	public static function api_base(): string {
		return untrailingslashit( rest_url( self::REST_NS . self::REST_BASE ) );
	}

	public static function connection_code( string $key ): string {
		$api   = self::api_base();
		$parts = wp_parse_url( $api );
		$site  = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		$json  = wp_json_encode( [ 'v' => 1, 'site' => $site, 'api' => $api, 'key' => $key ] );
		return 'citekit1.' . rtrim( strtr( base64_encode( $json ), '+/', '-_' ), '=' );
	}

	public function allow_key_header( array $headers ): array {
		$headers[] = 'X-CiteKit-Key';
		return $headers;
	}

	public function register_routes(): void {
		register_rest_route( self::REST_NS, self::REST_BASE . '/status', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'rest_status' ],
			'permission_callback' => [ $this, 'authenticate' ],
		] );
		register_rest_route( self::REST_NS, self::REST_BASE . '/references', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_references' ],
			'permission_callback' => [ $this, 'authenticate' ],
		] );
	}

	private string $key_id = '';

	private static function client_ip(): string {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	}

	public function authenticate( WP_REST_Request $request ) {
		$fail_key = 'citekit_ext_fail_' . md5( self::client_ip() );
		$fails    = (int) get_transient( $fail_key );
		if ( $fails >= self::FAIL_LIMIT ) {
			return new WP_Error( 'citekit_rate_limited', 'Too many failed connection attempts. Try again later.', [ 'status' => 429 ] );
		}

		$key = trim( (string) $request->get_header( 'x_citekit_key' ) );
		$ok  = false;
		$rec = null;
		if ( preg_match( '/^ckx_([a-f0-9]{12})_([a-f0-9]{64})$/', $key, $m ) ) {
			$c   = self::connections();
			$rec = $c[ $m[1] ] ?? null;
			$ok  = $rec && hash_equals( (string) $rec['hash'], self::hash_secret( $m[2] ) );
		}
		if ( ! $ok ) {
			set_transient( $fail_key, $fails + 1, self::FAIL_WINDOW );
			return new WP_Error( 'citekit_invalid_key', 'This connection is not valid. Generate a new connection code in WordPress.', [ 'status' => 401 ] );
		}

		$user = get_userdata( (int) $rec['user_id'] );
		if ( ! $user ) {
			return new WP_Error( 'citekit_invalid_key', 'The WordPress user for this connection no longer exists.', [ 'status' => 401 ] );
		}
		wp_set_current_user( $user->ID );
		if ( ! user_can( $user, self::capability() ) ) {
			return new WP_Error( 'citekit_forbidden', 'Your WordPress account can\'t add references. Ask an administrator for Author access or higher.', [ 'status' => 403 ] );
		}
		$this->key_id = $m[1];

		if ( empty( $rec['last_used'] ) || strtotime( $rec['last_used'] ) < time() - HOUR_IN_SECONDS ) {
			$c = self::connections();
			if ( isset( $c[ $m[1] ] ) ) {
				$c[ $m[1] ]['last_used'] = gmdate( 'c' );
				self::save_connections( $c );
			}
		}
		return true;
	}

	public function rest_status( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		$user  = wp_get_current_user();
		$roles = wp_roles()->get_names();
		$role  = $user->roles ? translate_user_role( $roles[ $user->roles[0] ] ?? $user->roles[0] ) : '';
		$t     = self::refs_table();
		return new WP_REST_Response( [
			'protocol'   => self::PROTOCOL,
			'site'       => [ 'name' => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES ), 'url' => home_url( '/' ) ],
			'user'       => [ 'name' => $user->display_name, 'role' => $role ],
			'references' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$t` WHERE TRIM(COALESCE(title,'')) <> '' OR TRIM(COALESCE(author,'')) <> ''" ),
		], 200 );
	}

	public function rest_references( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || (int) ( $body['protocol'] ?? 0 ) !== self::PROTOCOL || ! isset( $body['references'] ) || ! is_array( $body['references'] ) ) {
			return new WP_Error( 'citekit_bad_request', 'Expected protocol 1 with a references list.', [ 'status' => 400 ] );
		}
		$items = array_values( $body['references'] );
		if ( count( $items ) > self::MAX_BATCH ) {
			return new WP_Error( 'citekit_too_many', sprintf( 'Send at most %d references per request.', self::MAX_BATCH ), [ 'status' => 413 ] );
		}
		$this->maybe_create_tables();
		$results = [];
		foreach ( $items as $item ) {
			$results[] = $this->process_item( is_array( $item ) ? $item : [] );
		}
		return new WP_REST_Response( [ 'results' => $results ], 200 );
	}

	private function process_item( array $item ): array {
		$id = isset( $item['id'] ) && is_string( $item['id'] ) ? trim( $item['id'] ) : '';
		if ( ! preg_match( self::ID_RE, $id ) ) {
			return [ 'id' => $id, 'status' => 'invalid', 'message' => 'Reference ids use letters, numbers, dots, dashes or underscores, at most 36 characters.' ];
		}
		$aliases = [];
		foreach ( (array) ( $item['aliases'] ?? [] ) as $a ) {
			if ( is_string( $a ) && preg_match( self::ID_RE, $a ) && strcasecmp( $a, $id ) !== 0 ) $aliases[] = $a;
		}
		$aliases = array_slice( array_unique( $aliases ), 0, 20 );

		$incoming = is_array( $item['reference'] ?? null ) ? $item['reference'] : [];
		$result   = CiteKit_Reference_Schema::normalize( $this->to_attrs( $incoming ), 'library' );
		$ref      = $result['reference'];
		$strong   = CiteKit_Reference_Schema::strong_identifiers( $ref );
		$errors   = array_map( static fn( $e ) => $e['message'], $result['errors'] );

		$link_to = isset( $item['link_to'] ) && is_string( $item['link_to'] ) ? trim( $item['link_to'] ) : '';
		if ( $link_to !== '' && ( $row = $this->find_row( $link_to ) ) && ! $this->is_placeholder( $row ) ) {
			$this->record( $row->uuid, array_merge( [ $id ], $aliases ) );
			return [ 'id' => $id, 'status' => 'exists', 'site_id' => $row->uuid, 'match' => 'link', 'message' => 'Linked to the reference on your site.' ];
		}

		$own = $this->find_row( $id );

		[ $match, $kind ] = $this->find_by_strong_identifier( $strong );
		if ( $match && ! $this->is_placeholder( $match ) ) {
			$alias_ids = array_filter( array_merge( [ $id ], $aliases ), function ( $a ) use ( $match ) {
				if ( strcasecmp( $a, $match->uuid ) === 0 ) return false;
				$row = $this->find_row( $a );
				return ! $row || $this->is_placeholder( $row );
			} );
			$this->record( $match->uuid, $alias_ids );
			return [ 'id' => $id, 'status' => 'exists', 'site_id' => $match->uuid, 'match' => $kind, 'message' => sprintf( 'Matched by %s.', strtoupper( $kind ) ) ];
		}

		if ( $own ) {
			if ( $this->is_placeholder( $own ) ) {
				if ( $errors ) return [ 'id' => $id, 'status' => 'invalid', 'message' => implode( ' ', array_slice( $errors, 0, 3 ) ) ];
				if ( ! $this->fill_placeholder( $own->uuid, $ref ) ) {
					return [ 'id' => $id, 'status' => 'invalid', 'message' => 'WordPress couldn\'t save this reference.' ];
				}
				$this->record( $own->uuid, $aliases );
				return [ 'id' => $id, 'status' => 'created', 'site_id' => $own->uuid, 'message' => 'Filled in the reference a post already cites.' ];
			}
			if ( $this->linked_to_key( $own->uuid ) || $this->identifiers_agree( $own, $strong ) ) {
				$this->record( $own->uuid, $aliases );
				return [ 'id' => $id, 'status' => 'exists', 'site_id' => $own->uuid, 'match' => 'id', 'message' => 'Already on your site. WordPress keeps its version.' ];
			}
			return [ 'id' => $id, 'status' => 'conflict', 'match' => 'id', 'site_reference' => $this->site_reference( $own ) ];
		}

		$target = $this->alias_target( $id );
		if ( $target && ( $row = $this->find_row( $target ) ) ) {
			if ( $this->linked_to_key( $row->uuid ) || $this->identifiers_agree( $row, $strong ) ) {
				$this->record( $row->uuid, $aliases );
				return [ 'id' => $id, 'status' => 'exists', 'site_id' => $row->uuid, 'match' => 'alias', 'message' => 'Matched an earlier id of this reference.' ];
			}
			return [ 'id' => $id, 'status' => 'conflict', 'match' => 'alias', 'site_reference' => $this->site_reference( $row ) ];
		}

		if ( $errors ) return [ 'id' => $id, 'status' => 'invalid', 'message' => implode( ' ', array_slice( $errors, 0, 3 ) ) ];
		$row         = $this->storage_row( $ref );
		$row['uuid'] = $id;
		$uuid        = $this->manager->insert_imported_reference( $row );
		if ( $uuid === '' ) {
			return [ 'id' => $id, 'status' => 'invalid', 'message' => 'WordPress couldn\'t save this reference. The reference limit for your plan may have been reached.' ];
		}
		$this->record( $uuid, $aliases );
		$this->manager->refresh_reference_usage( $uuid );
		return [ 'id' => $id, 'status' => 'created', 'site_id' => $uuid ];
	}

	private function to_attrs( array $r ): array {
		$s = static fn( $v, int $max ) => is_scalar( $v ) ? mb_substr( trim( (string) $v ), 0, $max ) : '';
		$type = in_array( $r['type'] ?? '', self::TYPES, true ) ? $r['type'] : 'web';

		$names = [];
		$types = [];
		foreach ( array_slice( is_array( $r['creators'] ?? null ) ? $r['creators'] : [], 0, 100 ) as $c ) {
			if ( ! is_array( $c ) ) continue;
			$kind   = in_array( $c['type'] ?? '', [ 'person', 'organization' ], true ) ? $c['type'] : '';
			$family = $s( $c['family'] ?? '', 200 );
			$given  = $s( $c['given'] ?? '', 200 );
			$name   = $s( $c['name'] ?? '', 300 );
			if ( $kind === 'person' && $family !== '' ) {
				$display = $family . ( $given !== '' ? ', ' . $given : '' );
			} else {
				$display = $name !== '' ? $name : trim( $given . ' ' . $family );
			}
			if ( $display === '' ) continue;
			$names[] = str_replace( ';', '\\;', $display );
			$types[] = $kind;
		}

		$attrs = [
			'type'      => $type,
			'title'     => $s( $r['title'] ?? '', 1000 ),
			'container' => $s( $r['container'] ?? '', 500 ),
			'publisher' => $s( $r['publisher'] ?? '', 300 ),
			'date'      => $s( $r['issued'] ?? '', 10 ),
			'accessed'  => $s( $r['accessed'] ?? '', 10 ),
			'volume'    => $s( $r['volume'] ?? '', 40 ),
			'issue'     => $s( $r['issue'] ?? '', 40 ),
			'pages'     => $s( $r['pages'] ?? '', 40 ),
			'doi'       => $s( $r['doi'] ?? '', 255 ),
			'pmid'      => $s( $r['pmid'] ?? '', 20 ),
			'isbn'      => $s( $r['isbn'] ?? '', 20 ),
			'issn'      => $s( $r['issn'] ?? '', 20 ),
			'url'       => $s( $r['url'] ?? '', 2000 ),
			'language'  => $s( $r['language'] ?? '', 20 ),
		];
		if ( $names ) {
			$attrs['author'] = implode( '; ', $names );
			if ( array_filter( $types ) ) $attrs['author_type'] = implode( ';', $types );
		}
		$this->undeclared = [];
		foreach ( $types as $i => $t ) {
			if ( $t === '' ) $this->undeclared[ $i ] = str_replace( '\\;', ';', $names[ $i ] );
		}
		return array_filter( $attrs, static fn( $v ) => $v !== '' );
	}

	private array $undeclared = [];

	private function storage_row( array $ref ): array {
		$row      = CiteKit_Reference_Schema::to_storage( $ref );
		$creators = json_decode( (string) ( $row['creators'] ?? '' ), true );
		if ( $this->undeclared && is_array( $creators ) ) {
			$i = -1;
			foreach ( $creators as $k => $c ) {
				if ( ( $c['role'] ?? '' ) !== 'author' ) continue;
				$i++;
				if ( isset( $this->undeclared[ $i ] ) && strpos( $this->undeclared[ $i ], ',' ) === false ) {
					$creators[ $k ] = [ 'role' => 'author', 'name' => $this->undeclared[ $i ] ];
				}
			}
			$row['creators'] = (string) wp_json_encode( array_values( $creators ) );
		}
		$row['author'] = $this->fit( (string) ( $row['author'] ?? '' ), 255 );
		return $row;
	}

	private function fit( string $s, int $max ): string {
		return mb_strlen( $s ) > $max ? rtrim( mb_substr( $s, 0, $max - 1 ) ) . '…' : $s;
	}

	private function find_row( string $uuid ) {
		global $wpdb;
		$t = self::refs_table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t` WHERE uuid = %s LIMIT 1", $uuid ) );
	}

	private function is_placeholder( $row ): bool {
		return trim( (string) ( $row->title ?? '' ) ) === '' && trim( (string) ( $row->author ?? '' ) ) === '';
	}

	private function find_by_strong_identifier( array $strong ): array {
		global $wpdb;
		$t = self::refs_table();
		foreach ( $strong as $kind => $value ) {
			if ( $kind === 'doi' ) {
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t` WHERE LOWER(doi) = LOWER(%s) LIMIT 1", $value ) );
			} elseif ( $kind === 'isbn' ) {
				$row = null;
				foreach ( array_unique( [ $value, $this->isbn_other( $value ) ] ) as $v ) {
					if ( $v === '' ) continue;
					$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t` WHERE REPLACE(REPLACE(isbn,'-',''),' ','') = %s LIMIT 1", $v ) );
					if ( $row ) break;
				}
			} else {
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t` WHERE pmid = %s LIMIT 1", $value ) );
			}
			if ( $row ) return [ $row, $kind ];
		}
		return [ null, '' ];
	}

	private function isbn_other( string $isbn ): string {
		$d = strtoupper( preg_replace( '/[^0-9X]/i', '', $isbn ) );
		if ( strlen( $d ) === 10 ) {
			$core = '978' . substr( $d, 0, 9 );
			$sum  = 0;
			for ( $i = 0; $i < 12; $i++ ) $sum += (int) $core[ $i ] * ( $i % 2 ? 3 : 1 );
			return $core . ( ( 10 - $sum % 10 ) % 10 );
		}
		if ( strlen( $d ) === 13 && strpos( $d, '978' ) === 0 ) {
			$core = substr( $d, 3, 9 );
			$sum  = 0;
			for ( $i = 0; $i < 9; $i++ ) $sum += (int) $core[ $i ] * ( 10 - $i );
			$check = ( 11 - $sum % 11 ) % 11;
			return $core . ( $check === 10 ? 'X' : (string) $check );
		}
		return '';
	}

	private function identifiers_agree( $row, array $strong ): bool {
		$stored = array_filter( [
			'doi'  => strtolower( trim( (string) ( $row->doi ?? '' ) ) ),
			'pmid' => trim( (string) ( $row->pmid ?? '' ) ),
			'isbn' => strtoupper( preg_replace( '/[^0-9X]/i', '', (string) ( $row->isbn ?? '' ) ) ),
		] );
		$shared = 0;
		foreach ( $strong as $kind => $value ) {
			if ( ! isset( $stored[ $kind ] ) ) continue;
			$a = $kind === 'doi' ? strtolower( $value ) : strtoupper( preg_replace( '/[^0-9X]/i', '', $value ) );
			$b = $stored[ $kind ];
			if ( $kind === 'isbn' && $a !== $b && $this->isbn_other( $a ) !== $b ) return false;
			if ( $kind !== 'isbn' && $a !== $b ) return false;
			$shared++;
		}
		return $shared > 0;
	}

	private function fill_placeholder( string $uuid, array $ref ): bool {
		global $wpdb;
		$t   = self::refs_table();
		$row = CiteKit_Manager::sanitize_reference_row( $this->storage_row( $ref ) );
		unset( $row['uuid'] );
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM `$t`" );
		if ( $columns ) $row = array_intersect_key( $row, array_flip( $columns ) );
		if ( ! $row ) return false;
		if ( false === $wpdb->update( $t, $row, [ 'uuid' => $uuid ] ) ) return false;
		do_action( 'citekit_ref_changed', $uuid );
		return true;
	}

	private function linked_to_key( string $uuid ): bool {
		global $wpdb;
		$l = self::links_table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM `$l` WHERE uuid = %s AND key_id = %s LIMIT 1", $uuid, $this->key_id ) );
	}

	private function alias_target( string $alias ): string {
		global $wpdb;
		$a = self::aliases_table();
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT uuid FROM `$a` WHERE alias = %s LIMIT 1", $alias ) );
	}

	private function record( string $uuid, array $aliases ): void {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO `' . self::links_table() . '` (uuid, key_id, linked_at) VALUES (%s, %s, %s)', $uuid, $this->key_id, $now ) );
		foreach ( $aliases as $alias ) {
			if ( strcasecmp( $alias, $uuid ) === 0 || ! preg_match( self::ID_RE, $alias ) ) continue;

			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO `' . self::aliases_table() . '` (alias, uuid, created_at) VALUES (%s, %s, %s)', $alias, $uuid, $now ) );
		}
	}

	private function site_reference( $row ): array {
		$authors = [];
		$creators = CiteKit_Reference_Schema::creators_from_json( (string) ( $row->creators ?? '' ) );
		foreach ( $creators as $c ) {
			if ( ( $c['role'] ?? 'author' ) !== 'author' ) continue;
			$authors[] = ! empty( $c['family'] ) ? trim( $c['family'] . ( ! empty( $c['given'] ) ? ', ' . $c['given'] : '' ) ) : (string) ( $c['name'] ?? $c['literal'] ?? '' );
		}
		if ( ! $authors && trim( (string) $row->author ) !== '' ) $authors = array_map( 'trim', explode( ';', (string) $row->author ) );
		return [
			'id'        => (string) $row->uuid,
			'title'     => (string) $row->title,
			'authors'   => array_slice( array_values( array_filter( $authors ) ), 0, 10 ),
			'container' => (string) ( $row->journal ?? '' ),
			'publisher' => (string) ( $row->publisher ?? '' ),
			'issued'    => (string) ( $row->issued ?: $row->year ),
			'doi'       => (string) ( $row->doi ?? '' ),
			'pmid'      => (string) ( $row->pmid ?? '' ),
			'isbn'      => (string) ( $row->isbn ?? '' ),
			'url'       => (string) ( $row->url ?? '' ),
		];
	}

	public function rewrite_alias_ids( array $data, array $postarr ): array {
		if ( empty( $data['post_content'] ) || get_option( self::DB_OPTION ) !== self::DB_VERSION ) return $data;
		$content = wp_unslash( $data['post_content'] );
		if ( strpos( $content, '[cite' ) === false && strpos( $content, 'citationId' ) === false && strpos( $content, 'ck-cite-token' ) === false ) return $data;

		$ids = [];
		foreach ( [ '/\[cite\s+id="([^"]+)"/i', '/"citationId"\s*:\s*"([^"]+)"/', '/data-id="([^"]+)"/' ] as $re ) {
			if ( preg_match_all( $re, $content, $m ) ) $ids = array_merge( $ids, $m[1] );
		}
		$ids = array_values( array_unique( array_filter( $ids, static fn( $i ) => (bool) preg_match( self::ID_RE, $i ) ) ) );
		if ( ! $ids ) return $data;

		global $wpdb;
		$a    = self::aliases_table();
		$t    = self::refs_table();
		$in   = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT alias, uuid FROM `$a` WHERE alias IN ($in)", $ids ) );
		if ( ! $rows ) return $data;

		$map = [];
		foreach ( $rows as $r ) {
			$own = $wpdb->get_row( $wpdb->prepare( "SELECT title, author FROM `$t` WHERE uuid = %s", $r->alias ) );
			if ( $own && ( trim( (string) $own->title ) !== '' || trim( (string) $own->author ) !== '' ) ) continue;
			$map[ $r->alias ] = $r->uuid;
		}
		if ( ! $map ) return $data;

		foreach ( $map as $from => $to ) {
			$q = preg_quote( $from, '/' );
			$content = preg_replace( '/(\[cite\s+id=")' . $q . '(")/i', '${1}' . $to . '${2}', $content );
			$content = preg_replace( '/("citationId"\s*:\s*")' . $q . '(")/', '${1}' . $to . '${2}', $content );
			$content = preg_replace( '/(data-id=")' . $q . '(")/', '${1}' . $to . '${2}', $content );
		}
		$data['post_content'] = wp_slash( $content );
		return $data;
	}

	public function add_menu(): void {
		$parent = current_user_can( 'manage_options' ) ? 'citekit-library' : 'profile.php';
		add_submenu_page(
			$parent,
			'Browser extension – CiteKit',
			$parent === 'profile.php' ? 'CiteKit extension' : 'Browser extension',
			self::capability(),
			'citekit-browser-extension',
			[ $this, 'render_page' ]
		);
	}

	private function page_url( array $args = [] ): string {
		$base = current_user_can( 'manage_options' ) ? 'admin.php' : 'profile.php';
		return add_query_arg( array_merge( [ 'page' => 'citekit-browser-extension' ], $args ), admin_url( $base ) );
	}

	public function handle_generate(): void {
		if ( ! current_user_can( self::capability() ) ) wp_die( 'You can\'t connect a browser extension.' );
		check_admin_referer( 'citekit_ext_generate' );
		$label = sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) );
		[ , $key ] = self::create_key( get_current_user_id(), $label );

		update_user_meta( get_current_user_id(), self::NEW_CODE_META, self::connection_code( $key ) );
		wp_safe_redirect( $this->page_url( [ 'generated' => 1 ] ) );
		exit;
	}

	public function handle_revoke(): void {
		if ( ! current_user_can( self::capability() ) ) wp_die( 'You can\'t manage browser extension connections.' );
		$key_id = sanitize_key( wp_unslash( $_POST['key_id'] ?? '' ) );
		check_admin_referer( 'citekit_ext_revoke_' . $key_id );
		$c = self::connections();
		if ( isset( $c[ $key_id ] ) && ( (int) $c[ $key_id ]['user_id'] === get_current_user_id() || current_user_can( 'manage_options' ) ) ) {
			unset( $c[ $key_id ] );
			self::save_connections( $c );
			global $wpdb;
			$wpdb->delete( self::links_table(), [ 'key_id' => $key_id ] );
		}
		wp_safe_redirect( $this->page_url( [ 'revoked' => 1 ] ) );
		exit;
	}

	public function render_page(): void {
		if ( ! current_user_can( self::capability() ) ) return;
		$user_id  = get_current_user_id();
		$is_admin = current_user_can( 'manage_options' );
		$new_code = (string) get_user_meta( $user_id, self::NEW_CODE_META, true );
		if ( $new_code !== '' ) delete_user_meta( $user_id, self::NEW_CODE_META );

		$api       = self::api_base();
		$scheme    = (string) wp_parse_url( $api, PHP_URL_SCHEME );
		$host      = (string) wp_parse_url( $api, PHP_URL_HOST );
		$local     = (bool) preg_match( '/^(localhost|127\.0\.0\.1|[a-z0-9-]+\.(local|test|localhost))$/i', $host );
		$https_ok  = $scheme === 'https' || $local;

		$rows = array_filter( self::connections(), static fn( $c ) => $is_admin || (int) $c['user_id'] === $user_id );
		uasort( $rows, static fn( $a, $b ) => strcmp( (string) $b['created'], (string) $a['created'] ) );
		$when = static fn( $iso ) => $iso ? esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $iso ) ) ) : 'Never';
		?>
		<div class="wrap citekit-ext">
			<?php CiteKit_Manager::masthead(); ?>
			<h1>Browser extension</h1>
			<p class="citekit-ext-lead">The CiteKit browser extension saves sources while you research. Connect it to send references to this site, then cite them in posts with <code>[cite id="…"]</code>.</p>

			<?php if ( ! $https_ok ) : ?>
				<div class="notice notice-error"><p><strong>This site doesn't use HTTPS.</strong> The extension only connects to sites served over HTTPS, so a connection code from this site won't be accepted.</p></div>
			<?php endif; ?>

			<?php if ( isset( $_GET['revoked'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Connection revoked. The extension using it can no longer send references.</p></div>
			<?php endif; ?>

			<?php if ( $new_code !== '' ) : ?>
				<div class="citekit-ext-code">
					<h2>Your connection code</h2>
					<p>Paste this into the extension: open CiteKit in the browser toolbar, choose Settings, then Connect. The code is shown only once. It works like a password for your account, so don't share it.</p>
					<label for="citekit-ext-code" class="screen-reader-text">Connection code</label>
					<textarea id="citekit-ext-code" readonly rows="3" onclick="this.select()"><?php echo esc_textarea( $new_code ); ?></textarea>
					<p><button type="button" class="button button-primary" id="citekit-ext-copy">Copy code</button></p>
				</div>
				<script>
				( function () {
					var btn = document.getElementById( 'citekit-ext-copy' );
					var ta = document.getElementById( 'citekit-ext-code' );
					btn.addEventListener( 'click', function () {
						ta.select();
						( navigator.clipboard ? navigator.clipboard.writeText( ta.value ) : Promise.reject() )
							.catch( function () { document.execCommand( 'copy' ); } )
							.then( function () { btn.textContent = 'Copied'; setTimeout( function () { btn.textContent = 'Copy code'; }, 1600 ); } );
					} );
				} )();
				</script>
			<?php endif; ?>

			<h2>Connect a browser</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="citekit-ext-form">
				<input type="hidden" name="action" value="citekit_ext_generate">
				<?php wp_nonce_field( 'citekit_ext_generate' ); ?>
				<label for="citekit-ext-label">Name this connection</label>
				<input type="text" id="citekit-ext-label" name="label" class="regular-text" maxlength="80" placeholder="For example: Chrome on my laptop">
				<?php submit_button( 'Generate connection code', 'primary', 'submit', false ); ?>
				<p class="description">Each browser gets its own code, so you can revoke one without disconnecting the others. References are added as <?php echo esc_html( wp_get_current_user()->display_name ); ?>.</p>
			</form>

			<h2><?php echo $is_admin ? 'Connections' : 'Your connections'; ?></h2>
			<?php if ( ! $rows ) : ?>
				<p>No browser is connected yet.</p>
			<?php else : ?>
				<table class="widefat striped citekit-ext-table">
					<thead><tr>
						<th scope="col">Name</th>
						<?php if ( $is_admin ) : ?><th scope="col">User</th><?php endif; ?>
						<th scope="col">Created</th>
						<th scope="col">Last used</th>
						<th scope="col"><span class="screen-reader-text">Actions</span></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $rows as $key_id => $c ) : $u = get_userdata( (int) $c['user_id'] ); ?>
						<tr>
							<td><?php echo esc_html( $c['label'] ); ?></td>
							<?php if ( $is_admin ) : ?><td><?php echo esc_html( $u ? $u->display_name : 'Deleted user' ); ?></td><?php endif; ?>
							<td><?php echo $when( $c['created'] ); ?></td>
							<td><?php echo $when( $c['last_used'] ); ?></td>
							<td class="citekit-ext-actions">
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Revoke this connection? The extension using it will need a new code.');">
									<input type="hidden" name="action" value="citekit_ext_revoke">
									<input type="hidden" name="key_id" value="<?php echo esc_attr( $key_id ); ?>">
									<?php wp_nonce_field( 'citekit_ext_revoke_' . $key_id ); ?>
									<button type="submit" class="button">Revoke</button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<style>
			/* No max-width on the wrap itself — that used to shrink the masthead
			   to 880px on this screen while every other screen ran full bleed.
			   The measure is constrained on the text, not on the page. */
			.citekit-ext .citekit-ext-lead {
				max-width: 78ch;
				margin: 6px 0 0;
				font-size: 14.5px;
				line-height: 1.55;
				color: var(--ck-text-2);
			}
			.citekit-ext h2 { margin-top: 28px; }
			.citekit-ext-code,
			.citekit-ext-form,
			.citekit-ext-table {
				max-width: 900px;
			}
			.citekit-ext-code {
				margin: 18px 0;
				padding: 20px;
				border: 1px solid var(--ck-border-2);
				border-radius: var(--ck-radius-md);
				background: var(--ck-surface);
			}
			.citekit-ext-code h2 { margin-top: 0; }
			.citekit-ext-code textarea {
				width: 100%;
				font-family: var(--ck-mono);
				font-size: 13px;
				line-height: 1.6;
			}
			.citekit-ext-form label {
				display: block;
				margin-bottom: 6px;
				font-size: 13.5px;
				font-weight: 600;
				color: var(--ck-heading);
			}
			.citekit-ext-form .regular-text { margin-right: 6px; max-width: 420px; }
			.citekit-ext-table {
				border: 1px solid var(--ck-border-2);
				border-radius: var(--ck-radius-md);
				overflow: hidden;
			}
			.citekit-ext-table td { vertical-align: middle; font-size: 14px; }
			.citekit-ext-actions { text-align: right; }
		</style>
		<?php
	}
}
