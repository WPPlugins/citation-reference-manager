<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/trait-citekit-publishing.php';

final class CiteKit_Extension {
	use CiteKit_Publishing;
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
	const TYPES           = [ 'journal', 'book', 'chapter', 'news', 'report', 'web', 'thesis', 'dataset', 'standard', 'ai', 'video', 'social', 'wiki', 'code', 'film', 'tv', 'podcast', 'music', 'audiobook' ];

	private CiteKit_Manager $manager;

	public function __construct( CiteKit_Manager $manager ) {
		$this->manager = $manager;
		add_action( 'init', [ $this, 'pub_install' ], 7 );
		add_action( 'citekit_pub_cleanup_chunks', [ $this, 'pub_cleanup_chunks' ] );
		add_action( 'init', static function () { if ( ! wp_next_scheduled('citekit_pub_cleanup_chunks') ) wp_schedule_event(time()+3600,'hourly','citekit_pub_cleanup_chunks'); }, 8 );
		add_action( 'admin_post_citekit_pub_generate', [ $this, 'pub_generate' ] );
		add_action( 'admin_post_citekit_pub_revoke', [ $this, 'pub_revoke' ] );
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
		return (string) apply_filters( 'citekit_extension_capability', CiteKit_Roles::EXTENSION );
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
			'label'     => sanitize_text_field( $label ) ?: 'CiteKit integration',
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
		$headers[] = 'X-CiteKit-Publishing-Key';
		$headers[] = 'Idempotency-Key';
		return $headers;
	}

	public function register_routes(): void {
		register_rest_route( self::REST_NS, '/publications/media/(?P<slot>[0-9]{1,3})', [
			'methods'=>'POST','callback'=>[$this,'pub_stage_media'],'permission_callback'=>[$this,'pub_auth'],
		] );
		register_rest_route( self::REST_NS, '/publications/types', [
            'methods' => 'GET', 'callback' => [ $this, 'pub_types' ], 'permission_callback' => [ $this, 'pub_auth' ],
        ] );
        register_rest_route( self::REST_NS, '/publications', [
			'methods' => 'POST',
			'callback' => [ $this, 'pub_receive' ],
			'permission_callback' => [ $this, 'pub_auth' ],
		] );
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
			return new WP_Error( 'citekit_invalid_key', 'This connection is not valid. Generate a new WordPress connection key.', [ 'status' => 401 ] );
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
			$this->import_warnings = [];
			$result = $this->process_item( is_array( $item ) ? $item : [] );
			if ( $this->import_warnings ) $result['warnings'] = array_values( array_unique( $this->import_warnings ) );
			$results[] = $result;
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
		$errors   = array_merge( $this->import_errors, array_map( static fn( $e ) => $e['message'], $result['errors'] ) );
		if ( $this->import_errors ) return [ 'id' => $id, 'status' => 'invalid', 'message' => implode( ' ', array_slice( $this->import_errors, 0, 3 ) ) ];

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

	/** Map the protocol 1 canonical reference into the existing library schema. */
	private function to_attrs( array $r ): array {
		$this->import_warnings = [];
		$this->import_errors = [];
		$this->undeclared = [];
		$s = static fn( $v, int $max ) => is_scalar( $v ) ? mb_substr( trim( (string) $v ), 0, $max ) : '';
		$type = $s( $r['type'] ?? 'web', 32 );
		if ( $type !== '' && ! isset( CiteKit_Reference_Schema::TYPE_TO_STORAGE[ $type ] ) && ! isset( CiteKit_Reference_Schema::STORAGE_TO_TYPE[ $type ] ) ) $this->import_errors[] = 'Unsupported reference type.';
		// The library's normalizer handles storage aliases and rejects unknown types.
		$attrs = [ 'type' => $type ];
		$fields = [
			'title' => 1000, 'container' => 500, 'publisher' => 500, 'place' => 255,
			'issued' => 10, 'accessed' => 10, 'volume' => 50, 'issue' => 50, 'pages' => 50,
			'edition' => 50, 'number' => 100, 'genre' => 160, 'version' => 100,
			'doi' => 255, 'pmid' => 20, 'isbn' => 30, 'issn' => 20, 'url' => 2048,
			'language' => 20, 'note' => 10000,
		];
		foreach ( $fields as $field => $max ) {
			$value = $r[ $field ] ?? '';
			if ( ! is_scalar( $value ) ) {
				if ( $value !== null ) $this->import_warnings[] = 'Ignored non-text field: ' . $field . '.';
				continue;
			}
			$value = trim( (string) $value );
			if ( $value === '' ) continue;
			if ( mb_strlen( $value ) > $max ) {
				$this->import_warnings[] = 'Field exceeds the receiving library limit: ' . $field . '.';
				// Never truncate an identifier or date into a different identifier/date.
				if ( in_array( $field, [ 'doi', 'pmid', 'isbn', 'issn', 'issued', 'accessed', 'url' ], true ) ) {
					$this->import_errors[] = 'Field is too long: ' . $field . '.';
					continue;
				}
			}
			$attrs[ $field === 'issued' ? 'date' : $field ] = $s( $value, $max );
		}
		foreach ( [ 'pmcid', 'arxiv', 'tags' ] as $field ) {
			if ( ! empty( $r[ $field ] ) ) $this->import_warnings[] = 'Not imported by this protocol: ' . $field . '.';
		}
		$creators = is_array( $r['creators'] ?? null ) ? $r['creators'] : [];
		if ( count( $creators ) > 100 ) $this->import_errors[] = 'Send at most 100 creators.';
		foreach ( array_slice( $creators, 0, 100 ) as $c ) {
			if ( ! is_array( $c ) ) continue;
			$role = $s( $c['role'] ?? 'author', 32 ) ?: 'author';
			$role = [ 'script-writer' => 'writer', 'screenwriter' => 'writer', 'artist' => 'performer' ][ $role ] ?? $role;
			if ( ! in_array( $role, CiteKit_Reference_Schema::ROLES, true ) ) {
				$this->import_errors[] = 'Unsupported creator role: ' . sanitize_text_field( $role ) . '.';
				continue;
			}
			$kind = $s( $c['type'] ?? '', 32 );
			$family = sanitize_text_field( $s( $c['family'] ?? '', 300 ) );
			$given = sanitize_text_field( $s( $c['given'] ?? '', 300 ) );
			$name = sanitize_text_field( $s( $c['name'] ?? '', 300 ) );
			$suffix = sanitize_text_field( $s( $c['suffix'] ?? '', 300 ) );
			if ( $kind === 'organization' ) {
				$literal = $name !== '' ? $name : trim( $given . ' ' . $family );
				if ( $literal === '' ) continue;
				$entry = [ 'literal' => $literal ];
			} elseif ( $family !== '' ) {
				$entry = array_filter( [ 'family' => $family, 'given' => $given, 'suffix' => $suffix ], static fn( $v ) => $v !== '' );
			} elseif ( $name !== '' ) {
				// Preserve the older clients' undeclared name representation.
				$entry = CiteKit_Reference_Schema::parse_contributors( $name )['names'][0] ?? [ 'literal' => $name ];
				if ( $kind === '' && strpos( $name, ',' ) === false ) $this->undeclared[ $role ][ count( $attrs[ $role ] ?? [] ) ] = $name;
				if ( $kind === 'person' && ! empty( $entry['literal'] ) ) {
					$words = preg_split( '/\s+/', $entry['literal'] );
					$entry = [ 'family' => array_pop( $words ), 'given' => implode( ' ', $words ) ];
				}
			} else {
				continue;
			}
			$attrs[ $role ][] = $entry;
		}
		return $attrs;
	}

	private array $undeclared = [];
	private array $import_warnings = [];
	private array $import_errors = [];

	private function storage_row( array $ref ): array {
		$row = CiteKit_Reference_Schema::to_storage( $ref );
		$creators = json_decode( (string) ( $row['creators'] ?? '' ), true );
		if ( $this->undeclared && is_array( $creators ) ) {
			$indices = [];
			foreach ( $creators as $k => $c ) {
				$role = $c['role'] ?? 'author';
				$i = $indices[ $role ] ?? 0;
				$indices[ $role ] = $i + 1;
				if ( isset( $this->undeclared[ $role ][ $i ] ) ) {
					$creators[ $k ] = [ 'role' => $role, 'name' => $this->undeclared[ $role ][ $i ] ];
				}
			}
			$row['creators'] = (string) wp_json_encode( array_values( $creators ) );
		}
		$row['author'] = $this->fit( (string) ( $row['author'] ?? '' ), 255 );
		$row['editor'] = $this->fit( (string) ( $row['editor'] ?? '' ), 500 );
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
		foreach ( $creators['author'] ?? [] as $c ) {
			$authors[] = ! empty( $c['family'] ) ? trim( $c['family'] . ( ! empty( $c['given'] ) ? ', ' . $c['given'] : '' ) ) : (string) ( $c['literal'] ?? '' );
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
			'Integrations - CiteKit',
			$parent === 'profile.php' ? 'CiteKit Integrations' : 'Integrations',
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
		if ( ! current_user_can( self::capability() ) ) wp_die( 'You can\'t connect CiteKit integrations.' );
		check_admin_referer( 'citekit_ext_generate' );
		$label = sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) );
		[ , $key ] = self::create_key( get_current_user_id(), $label );

		update_user_meta( get_current_user_id(), self::NEW_CODE_META, self::connection_code( $key ) );
		wp_safe_redirect( $this->page_url( [ 'generated' => 1 ] ) );
		exit;
	}

	public function handle_revoke(): void {
		if ( ! current_user_can( self::capability() ) ) wp_die( 'You can\'t manage CiteKit connections.' );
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
			<h1>Integrations</h1>
			<p class="citekit-ext-lead">Extend your CiteKit workflow from research and writing to web publication.</p>
			<div class="citekit-ext-integrations">
				<section class="citekit-ext-card">
					<div class="citekit-ext-card-heading">
						<!-- Extension by boxicons. Source: https://www.svgrepo.com/svg/333938/extension/ . License: CC Attribution — https://www.svgrepo.com/page/licensing/#CC%20Attribution . Author/source: https://github.com/atisawd/boxicons . SVG Repo Mixer Tools. Adapted: standalone inline SVG, currentColor. -->
						<svg class="citekit-ext-integration-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M19 10V7c0-1.103-.897-2-2-2h-3c0-1.654-1.346-3-3-3S8 3.346 8 5H5c-1.103 0-2 .897-2 2v3.881l.659.239C4.461 11.41 5 12.166 5 13s-.539 1.59-1.341 1.88L3 15.119V19c0 1.103.897 2 2 2h3.881l.239-.659C9.41 19.539 10.166 19 11 19s1.59.539 1.88 1.341l.239.659H17c1.103 0 2-.897 2-2v-3c1.654 0 3-1.346 3-3s-1.346-3-3-3zm0 4h-2l-.003 5h-2.545c-.711-1.22-2.022-2-3.452-2s-2.741.78-3.452 2H5v-2.548C6.22 15.741 7 14.43 7 13s-.78-2.741-2-3.452V7h5V5a1 1 0 0 1 2 0v2h5v5h2a1 1 0 0 1 0 2z"/></svg>
						<div><p class="citekit-ext-platform">Research</p><h2>CiteKit - Reference Manager</h2><p class="citekit-ext-description">Capture, organize and manage sources while browsing. Transfer references directly to your WordPress Reference Library.</p></div>
					</div>
					<div class="citekit-ext-links">
						<a class="citekit-ext-external" href="https://addons.mozilla.org/en-US/firefox/addon/citekit-citation-generator/" target="_blank" rel="noopener noreferrer">Install for Firefox Browser <span class="dashicons dashicons-external" aria-hidden="true"></span><span class="screen-reader-text"> (opens in a new tab)</span></a>
						<span class="citekit-ext-unavailable" role="link" aria-disabled="true">Install for Chrome Browser</span>
					</div>
					<p class="citekit-ext-note">Use a browser connection key to send references to WordPress. In the extension, open Settings → WordPress site.</p>
				</section>
				<section class="citekit-ext-card">
					<div class="citekit-ext-card-heading">
						<svg class="citekit-ext-integration-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M7 3h12l6 6v20H7zM19 3v6h6M11 14h10M11 19h10M11 24h7"/></svg>
						<div><p class="citekit-ext-platform">Writing &amp; Publishing</p><h2>CiteKit Citations Bibliography WordPress Publisher</h2><p class="citekit-ext-description">Manage references, insert citations and generate bibliographies while writing. Submit referenced publications directly to WordPress from LibreOffice Writer or Google Docs.</p></div>
					</div>
					<div class="citekit-ext-links">
						<a class="citekit-ext-external" href="https://workspace.google.com/marketplace/app/citekit/396195860061" target="_blank" rel="noopener noreferrer">Install for Google Docs <span class="dashicons dashicons-external" aria-hidden="true"></span><span class="screen-reader-text"> (opens in a new tab)</span></a>
						<a class="citekit-ext-external" href="https://extensions.libreoffice.org/en/extensions/show/99928" target="_blank" rel="noopener noreferrer">Install for LibreOffice Writer <span class="dashicons dashicons-external" aria-hidden="true"></span><span class="screen-reader-text"> (opens in a new tab)</span></a>
					</div>
					<p class="citekit-ext-note">No key required for document writing. To publish from LibreOffice Writer or Google Docs to WordPress, use a CiteKit publishing key.</p>
				</section>
				<section class="citekit-ext-card citekit-ext-cloud">
					<div class="citekit-ext-card-heading">
						<svg class="citekit-ext-integration-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 25a7 7 0 1 1 .5-14 9 9 0 0 1 17.4 3A5.6 5.6 0 0 1 25 25Z"/></svg>
						<div><p class="citekit-ext-platform">Workspace &amp; synchronization</p><h2>CiteKit Cloud</h2><p class="citekit-ext-description">Access and manage your reference libraries across browsers and word processors. Web Sync will connect your libraries to WordPress publishing sites.</p></div>
					</div>
					<div class="citekit-ext-links"><span class="citekit-ext-unavailable" role="link" aria-disabled="true">Open CiteKit Cloud</span></div>
				</section>
			</div>
			<h2 class="citekit-ext-manage-heading">Manage connections</h2>

			<?php if ( ! $https_ok ) : ?>
				<div class="notice notice-error"><p><strong>This site doesn't use HTTPS.</strong> Use HTTPS for production integrations. Publishing keys require a secure connection.</p><p><?php echo CiteKit_AI_Help::link( 'https' ); ?></p></div>
			<?php endif; ?>

			<?php if ( isset( $_GET['revoked'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Connection revoked. All integrations using this key can no longer send references.</p></div>
			<?php endif; ?>

			<?php if ( $new_code !== '' ) : ?>
				<div class="citekit-ext-code">
					<h2>Your browser connection key</h2>
					<p>Paste this into Firefox or Chrome to authorize reference transfers to this site. The key is shown only once. Treat it like a password and do not share it with other people.</p>
					<label for="citekit-ext-code" class="screen-reader-text">WordPress connection key</label>
					<textarea id="citekit-ext-code" readonly rows="3" onclick="this.select()"><?php echo esc_textarea( $new_code ); ?></textarea>
					<p><button type="button" class="button button-primary" id="citekit-ext-copy">Copy key</button></p>
				</div>
				<script>
				( function () {
					var btn = document.getElementById( 'citekit-ext-copy' );
					var ta = document.getElementById( 'citekit-ext-code' );
					btn.addEventListener( 'click', function () {
						ta.select();
						( navigator.clipboard ? navigator.clipboard.writeText( ta.value ) : Promise.reject() )
							.catch( function () { document.execCommand( 'copy' ); } )
							.then( function () { btn.textContent = 'Copied'; setTimeout( function () { btn.textContent = 'Copy key'; }, 1600 ); } );
					} );
				} )();
				</script>
			<?php endif; ?>

			<div class="citekit-ext-connections-panel">
			<h2>Browser extensions · Send references to WordPress</h2>
			<p>Generate a browser connection key for Chrome or Firefox. Paste it into the extension under Settings → WordPress site to send saved references to this library. Use a separate key for each browser.</p>
			<p class="description">This key only transfers references. CiteKit Cloud uses a separate workspace key. To submit a document, use the publishing section below.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="citekit-ext-form">
				<input type="hidden" name="action" value="citekit_ext_generate">
				<?php wp_nonce_field( 'citekit_ext_generate' ); ?>
				<label for="citekit-ext-label">Browser name</label>
				<input type="text" id="citekit-ext-label" name="label" class="regular-text" maxlength="80" placeholder="e.g. Firefox Browser">
				<?php submit_button( 'Generate browser key', 'primary', 'submit', false ); ?>
				<p class="description">References are added as <?php echo esc_html( wp_get_current_user()->display_name ); ?>.</p>
			</form>

			<h2><?php echo $is_admin ? 'Browser connections' : 'Your connections'; ?></h2>
			<?php if ( ! $rows ) : ?>
				<p>No integrations are connected yet.</p>
			<?php else : ?>
				<div class="citekit-ext-table-wrap">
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
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Revoke this connection? Every integration using this key will need a new key.');">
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
				</div>
			<?php endif; ?>
			</div>
			<?php $this->pub_render_panel(); ?>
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
			.citekit-ext h2 { margin-top: 24px; }
			.citekit-pub-panel { margin-top: 16px; }
			.citekit-ext .citekit-ext-form .regular-text { width: min(70%, 680px); max-width: 680px; }
			.citekit-ext .citekit-ext-card h2 { font-weight: 700; }
			.citekit-ext-integrations { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; width: 100%; max-width: none; margin: 18px 0; }
			.citekit-ext-card { box-sizing: border-box; min-width: 0; padding: 22px; background: var(--ck-surface, #fff); border: 1px solid var(--ck-border-2, #dcdcde); border-radius: var(--ck-radius-md, 6px); }
			.citekit-ext-card .citekit-ext-platform { margin: 0 0 4px; font-size: 12px; font-weight: 600; color: var(--ck-text-2, #50575e); }
			.citekit-ext-card h2 { margin: 0 0 6px; color: var(--ck-heading, #1d2327); font-size: 17px; line-height: 1.4; }
			.citekit-ext-card li { margin-bottom: 8px; }
			.citekit-ext-card-heading { display: flex; gap: 16px; align-items: flex-start; margin-bottom: 16px; }
			.citekit-ext-card-heading > div { flex: 1; min-width: 0; }
			.citekit-ext-description { margin: 0; color: var(--ck-text-2, #50575e); font-size: 14px; }
			.citekit-ext-integration-icon { width: 38px; height: 38px; flex: 0 0 38px; color: var(--ck-heading, #1d2327); margin-top: 3px; }
			.citekit-ext-publisher-icon { display: inline-flex; align-items: center; flex: 0 0 auto; color: var(--ck-heading, #1d2327); margin-top: 3px; }
			.citekit-ext-publisher-icon svg { width: 30px; height: 34px; }
			.citekit-ext-publisher-icon svg.citekit-ext-arrow { width: 18px; height: 18px; }
			.citekit-ext-publisher-icon .dashicons { width: 32px; height: 32px; font-size: 32px; }
			.citekit-ext-links { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; border-top: 1px solid var(--ck-border-2, #dcdcde); padding-top: 15px; }
			.citekit-ext .citekit-ext-external, .citekit-ext .citekit-ext-unavailable { display: inline-flex; align-items: center; justify-content: center; gap: 8px; box-sizing: border-box; border: 1px solid transparent; border-radius: 999px; padding: 8px 22px; min-height: 36px; font-size: 13px; font-weight: 500; line-height: 1.4; text-decoration: none; max-width: 100%; }
			.citekit-ext .citekit-ext-external, .citekit-ext .citekit-ext-external:visited { background: #111; color: #fff; border-color: #111; }
			.citekit-ext .citekit-ext-external:hover { background: #333; color: #fff; border-color: #333; }
			.citekit-ext a.citekit-ext-external, .citekit-ext a.citekit-ext-external:visited, .citekit-ext a.citekit-ext-external:hover, .citekit-ext a.citekit-ext-external:focus, .citekit-ext a.citekit-ext-external:active, .citekit-ext a.citekit-ext-external span { color: #fff !important; }
            .citekit-ext .button-primary, .citekit-ext .button-primary:hover, .citekit-ext .button-primary:focus { color: #fff !important; }
            .citekit-ext .citekit-ext-external:focus-visible { outline: 2px solid #2271b1; outline-offset: 3px; }
			.citekit-ext-external .dashicons { width: 15px; height: 15px; font-size: 15px; }
			.citekit-ext-unavailable { background: #e2e4e7; color: #50575e; cursor: default; }
			.citekit-ext-note { margin: 12px 0 0; color: var(--ck-text-2, #50575e); font-size: 13px; }
			.citekit-ext-setup { margin-top: 12px; color: var(--ck-text-2, #50575e); }
			.citekit-ext-setup summary { cursor: pointer; font-weight: 600; }
			.citekit-ext-cloud { background: #e9eaeb; border-color: #d0d2d5; color: #646970; }
			.citekit-ext-cloud h2, .citekit-ext-cloud .citekit-ext-platform, .citekit-ext-cloud .citekit-ext-description, .citekit-ext-cloud .citekit-ext-integration-icon { color: #646970; }
			.citekit-ext-cloud .citekit-ext-links { border-color: #d0d2d5; }
			.citekit-ext-cloud .citekit-ext-unavailable { background: #d5d7da; color: #50575e; }
			.citekit-ext-manage-heading { padding-top: 18px; border-top: 1px solid var(--ck-border-2, #dcdcde); }
			.citekit-ext-code, .citekit-ext-form, .citekit-ext-table, .citekit-ext-connections-panel { box-sizing: border-box; width: 100%; max-width: none; }
			.citekit-ext-connections-panel { background: var(--ck-surface, #fff); border: 1px solid var(--ck-border-2, #dcdcde); border-radius: var(--ck-radius-md, 6px); padding: 22px; }
			.citekit-ext-connections-panel > h2:first-child { margin-top: 0; }
			.citekit-ext-table-wrap { width: 100%; overflow-x: auto; }
			@media (max-width: 782px) { .citekit-ext-card, .citekit-ext-connections-panel { padding: 16px; } .citekit-ext-card-heading { gap: 12px; } .citekit-ext-form .regular-text { width: 100%; margin-bottom: 8px; } }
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
