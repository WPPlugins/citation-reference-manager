<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Reference_Schema {
	const SCHEMA_VERSION = '1.0';

	/** Contributor roles beyond author and editor (films, broadcasts, podcasts, music, audiobooks). */
	const EXTRA_ROLES = [ 'director', 'producer', 'performer', 'host', 'narrator', 'composer', 'writer' ];

	const ROLES = [ 'author', 'editor', 'director', 'producer', 'performer', 'host', 'narrator', 'composer', 'writer' ];

	/** CSL 1.0.2 name variable for each role. */
	const ROLE_TO_CSL = [
		'author'    => 'author',
		'editor'    => 'editor',
		'director'  => 'director',
		'producer'  => 'producer',
		'performer' => 'performer',
		'host'      => 'host',
		'narrator'  => 'narrator',
		'composer'  => 'composer',
		'writer'    => 'script-writer',
	];

	const FIELDS = [
		'id', 'type', 'author', 'author_type', 'editor', 'editor_type', 'title', 'container', 'publisher', 'place',
		'year', 'date', 'accessed', 'volume', 'issue', 'pages', 'edition', 'number',
		'genre', 'version', 'doi', 'isbn', 'issn', 'pmid', 'url', 'language', 'note',
		'director', 'director_type', 'producer', 'producer_type', 'performer', 'performer_type', 'host', 'host_type',
		'narrator', 'narrator_type', 'composer', 'composer_type', 'writer', 'writer_type',
	];

	const CITE_ATTRS = [
		'id', 'type', 'author', 'author_type', 'editor', 'editor_type', 'title', 'container', 'publisher', 'place',
		'year', 'date', 'accessed', 'volume', 'issue', 'pages', 'edition', 'number',
		'genre', 'version', 'doi', 'isbn', 'pmid', 'url', 'language',
		'director', 'director_type', 'producer', 'producer_type', 'performer', 'performer_type', 'host', 'host_type',
		'narrator', 'narrator_type', 'composer', 'composer_type', 'writer', 'writer_type',
	];

	const TYPE_TO_STORAGE = [
		'web'      => 'webpage',
		'journal'  => 'journal-article',
		'book'     => 'book',
		'chapter'  => 'chapter',
		'report'   => 'report',
		'news'     => 'news',
		'thesis'   => 'thesis',
		'dataset'  => 'dataset',
		'standard' => 'standard',
		'ai'       => 'ai',
		'video'    => 'video',
		'social'   => 'social',
		'wiki'     => 'wiki',
		'code'     => 'code',
		'film'      => 'film',
		'tv'        => 'tv-episode',
		'podcast'   => 'podcast-episode',
		'music'     => 'music',
		'audiobook' => 'audiobook',
	];

	const STORAGE_TO_TYPE = [
		'webpage'         => 'web',
		'journal-article' => 'journal',
		'book'            => 'book',
		'chapter'         => 'chapter',
		'report'          => 'report',
		'news'            => 'news',
		'thesis'          => 'thesis',
		'dataset'         => 'dataset',
		'standard'        => 'standard',
		'ai'              => 'ai',
		'video'           => 'video',
		'social'          => 'social',
		'wiki'            => 'wiki',
		'code'            => 'code',
		'film'            => 'film',
		'tv-episode'      => 'tv',
		'podcast-episode' => 'podcast',
		'music'           => 'music',
		'audiobook'       => 'audiobook',
	];

	const TYPE_TO_CSL = [
		'web'      => 'webpage',
		'journal'  => 'article-journal',
		'book'     => 'book',
		'chapter'  => 'chapter',
		'report'   => 'report',
		'news'     => 'article-newspaper',
		'thesis'   => 'thesis',
		'dataset'  => 'dataset',
		'standard' => 'standard',
		'ai'       => 'webpage',
		'video'    => 'motion_picture',
		'social'   => 'post',
		'wiki'     => 'entry-encyclopedia',
		'code'     => 'software',
		'film'      => 'motion_picture',
		'tv'        => 'broadcast',
		'podcast'   => 'broadcast',
		'music'     => 'song',
		'audiobook' => 'book',
	];

	const CSL_TO_TYPE = [
		'webpage'           => 'web',
		'post-weblog'       => 'web',
		'article-journal'   => 'journal',
		'article'           => 'journal',
		'paper-conference'  => 'journal',
		'book'              => 'book',
		'chapter'           => 'chapter',
		'report'            => 'report',
		'article-newspaper' => 'news',
		'article-magazine'  => 'news',
		'thesis'            => 'thesis',
		'dataset'           => 'dataset',
		'standard'          => 'standard',
		'motion_picture'    => 'film',
		'broadcast'         => 'tv',
		'song'              => 'music',
		'post'              => 'social',
		'entry-encyclopedia' => 'wiki',
		'entry'             => 'wiki',
		'software'          => 'code',
	];

	const FIELD_TO_COLUMN = [
		'container' => 'journal',
		'date'      => 'issued',
	];

	const ALIASES = [
		'authors'           => 'author',
		'editors'           => 'editor',
		'container-title'   => 'container',
		'container_title'   => 'container',
		'containertitle'    => 'container',
		'journal'           => 'container',
		'journal_title'     => 'container',
		'journaltitle'      => 'container',
		'book_title'        => 'container',
		'booktitle'         => 'container',
		'publisher_place'   => 'place',
		'publisher-place'   => 'place',
		'address'           => 'place',
		'page'              => 'pages',
		'access_date'       => 'accessed',
		'accessed_date'     => 'accessed',
		'urldate'           => 'accessed',
		'doi'               => 'doi',
		'pmid'              => 'pmid',
		'isbn'              => 'isbn',
		'issn'              => 'issn',
		'url'               => 'url',
		'lang'              => 'language',
		'season'            => 'volume',
		'episode'           => 'number',
		'album'             => 'container',
		'series'            => 'container',
		'show'              => 'container',
		'network'           => 'publisher',
		'studio'            => 'publisher',
		'label'             => 'publisher',
		'artist'            => 'performer',
		'screenwriter'      => 'writer',
		'script_writer'     => 'writer',
		'script-writer'     => 'writer',
		'artist_type'       => 'performer_type',
		'screenwriter_type' => 'writer_type',
		'directors'         => 'director',
		'producers'         => 'producer',
		'performers'        => 'performer',
		'hosts'             => 'host',
		'narrators'         => 'narrator',
		'composers'         => 'composer',
		'writers'           => 'writer',
	];

	const AMBIGUOUS = [
		'creator'        => [ 'author', 'publisher' ],
		'publication'    => [ 'container', 'publisher' ],
		'published'      => [ 'year', 'date' ],
		'website'        => [ 'url', 'container' ],
		'source'         => [ 'container', 'url' ],
		'date_published' => [ 'date', 'year' ],
	];

	const MINIMUMS = [
		'web'      => [ 'title', 'url' ],
		'journal'  => [ 'title', 'container' ],
		'book'     => [ 'title' ],
		'chapter'  => [ 'title', 'container' ],
		'report'   => [ 'title' ],
		'news'     => [ 'title', 'container' ],
		'thesis'   => [ 'title', 'publisher' ],
		'dataset'  => [ 'title' ],
		'standard' => [ 'title' ],
		'ai'       => [ 'title' ],
		'video'    => [ 'title', 'url' ],
		'social'   => [ 'title', 'url' ],
		'wiki'     => [ 'title', 'url' ],
		'code'     => [ 'title', 'url' ],
		'film'      => [ 'title' ],
		'tv'        => [ 'title', 'container' ],
		'podcast'   => [ 'title', 'container' ],
		'music'     => [ 'title' ],
		'audiobook' => [ 'title' ],
	];

	const RECOMMENDED = [
		'web'      => [ 'author', 'year', 'accessed' ],
		'journal'  => [ 'author', 'year', 'volume', 'pages', 'doi' ],
		'book'     => [ 'author', 'year', 'publisher' ],
		'chapter'  => [ 'author', 'year', 'publisher', 'pages' ],
		'report'   => [ 'author', 'year', 'publisher' ],
		'news'     => [ 'author', 'date', 'url' ],
		'thesis'   => [ 'author', 'year', 'genre' ],
		'dataset'  => [ 'author', 'year', 'publisher' ],
		'standard' => [ 'year', 'number' ],
		'ai'       => [ 'author', 'year', 'version' ],
		'video'    => [ 'author', 'date', 'container' ],
		'social'   => [ 'author', 'date', 'container' ],
		'wiki'     => [ 'container', 'version', 'accessed' ],
		'code'     => [ 'author', 'container', 'version' ],
		'film'      => [ 'director', 'year', 'publisher' ],
		'tv'        => [ 'number', 'date', 'publisher' ],
		'podcast'   => [ 'host', 'number', 'date' ],
		'music'     => [ 'performer', 'container', 'year' ],
		'audiobook' => [ 'author', 'narrator', 'publisher', 'year' ],
	];

	public static function normalize( array $raw, string $channel = 'shortcode' ): array {
		$errors = []; $warnings = []; $info = [];
		$ref = [];

		$resolved = [];
		foreach ( $raw as $key => $value ) {
			$k = strtolower( trim( (string) $key ) );
			if ( $k === '' ) continue;

			if ( isset( self::AMBIGUOUS[ $k ] ) ) {
				$errors[] = self::issue( 'AMBIGUOUS_FIELD', $k,
					sprintf( 'Ambiguous attribute "%s". Use %s.', $k, self::or_list( self::AMBIGUOUS[ $k ] ) ) );
				continue;
			}

			$canon = $k;
			if ( ! in_array( $k, self::FIELDS, true ) ) {
				if ( isset( self::ALIASES[ $k ] ) ) {
					$canon = self::ALIASES[ $k ];
					$info[] = self::issue( 'ALIAS_NORMALIZED', $k, sprintf( '"%s" read as %s.', $k, $canon ) );
				} else {
					$errors[] = self::issue( 'UNKNOWN_FIELD', $k, self::did_you_mean( $k ) );
					continue;
				}
			}

			$v = is_array( $value ) ? $value : trim( (string) $value );
			if ( $v === '' || $v === [] ) continue;

			if ( isset( $resolved[ $canon ] ) && $canon !== $k ) continue;
			$resolved[ $canon ] = $v;
		}

		$type = strtolower( (string) ( $resolved['type'] ?? '' ) );
		if ( $type === '' ) {
			$type = 'web';
			$info[] = self::issue( 'TYPE_DEFAULTED', 'type', 'No type given; treated as web.' );
		} elseif ( isset( self::STORAGE_TO_TYPE[ $type ] ) && ! isset( self::TYPE_TO_STORAGE[ $type ] ) ) {
			$info[] = self::issue( 'ALIAS_NORMALIZED', 'type', sprintf( 'Type "%s" read as %s.', $type, self::STORAGE_TO_TYPE[ $type ] ) );
			$type = self::STORAGE_TO_TYPE[ $type ];
		} elseif ( ! isset( self::TYPE_TO_STORAGE[ $type ] ) ) {
			$errors[] = self::issue( 'INVALID_TYPE', 'type', sprintf( 'Unknown source type "%s".', $type ) );
			$type = 'web';
		}
		$ref['type'] = $type;

		foreach ( array_map( static fn( $r ) => $r . '_type', self::ROLES ) as $key ) {
			if ( ! isset( $resolved[ $key ] ) || trim( (string) $resolved[ $key ] ) === '' ) continue;
			foreach ( explode( ';', (string) $resolved[ $key ] ) as $tok ) {
				$tok = strtolower( trim( $tok ) );
				if ( $tok === '' || $tok === 'person' || $tok === 'organization' ) continue;
				$errors[] = self::issue(
					'INVALID_TYPE', $key,
					sprintf( 'Unknown creator type "%s". Use person or organization.', $tok )
				);
			}
		}

		foreach ( self::ROLES as $role ) {
			if ( ! isset( $resolved[ $role ] ) ) continue;

			$declared = self::type_tokens( (string) ( $resolved[ $role . '_type' ] ?? '' ) );
			$strict   = ( $channel === 'shortcode' ) && ! $declared;

			$parsed = self::parse_contributors( $resolved[ $role ], $strict );
			foreach ( $parsed['errors'] as $e ) {
				$errors[] = self::issue( 'AMBIGUOUS_CONTRIBUTOR', $role, $e );
			}
			if ( ! $parsed['names'] ) continue;

			$names = $parsed['names'];

			if ( $declared ) {
				if ( count( $declared ) > count( $names ) ) {
					$errors[] = self::issue(
						'TYPE_COUNT_MISMATCH', $role . '_type',
						sprintf( '%s_type lists more entries than %s does.', $role, $role )
					);
				}
				foreach ( $names as $i => $n ) {
					$tok = $declared[ $i ] ?? '';
					if ( $tok === 'organization' ) {
						$whole = ! empty( $n['literal'] )
							? $n['literal']
							: trim( ( $n['family'] ?? '' ) . ( ! empty( $n['given'] ) ? ', ' . $n['given'] : '' ) );
						$names[ $i ] = [ 'literal' => $whole ];
					} elseif ( $tok === 'person' && ! empty( $n['literal'] ) ) {
						$words  = preg_split( '/\s+/', trim( $n['literal'] ) );
						$family = array_pop( $words );
						$p      = [ 'family' => $family ];
						if ( $words ) $p['given'] = implode( ' ', $words );
						$names[ $i ] = $p;
						if ( $words ) {
							$warnings[] = self::issue(
								'INFERRED_FAMILY_NAME', $role,
								sprintf( 'Read "%s" as the family name in "%s". Write it as "Family, Given" to be certain.', $family, $n['literal'] )
							);
						}
					}
				}
			}

			$ref[ $role ] = $names;
		}

		$dates = self::normalize_dates(
			(string) ( $resolved['year'] ?? '' ),
			(string) ( $resolved['date'] ?? '' ),
			(string) ( $resolved['accessed'] ?? '' )
		);
		$errors   = array_merge( $errors, $dates['errors'] );
		$warnings = array_merge( $warnings, $dates['warnings'] );
		if ( $dates['issued'] )   $ref['issued']   = $dates['issued'];
		if ( $dates['accessed'] ) $ref['accessed'] = $dates['accessed'];

		$ids = [];
		foreach ( [ 'doi', 'pmid', 'isbn', 'issn' ] as $idk ) {
			if ( ! isset( $resolved[ $idk ] ) ) continue;
			$res = self::normalize_identifier( $idk, (string) $resolved[ $idk ] );
			if ( $res['error'] ) {
				$errors[] = self::issue( 'INVALID_' . strtoupper( $idk ), $idk, $res['error'] );
				continue;
			}
			if ( $res['info'] ) $info[] = self::issue( 'IDENTIFIER_NORMALIZED', $idk, $res['info'] );
			if ( $res['value'] !== '' ) $ids[ $idk ] = $res['value'];
		}
		$ref['identifiers'] = $ids;

		if ( isset( $resolved['url'] ) ) {
			$u = self::normalize_url( (string) $resolved['url'] );
			if ( $u === '' ) {
				$errors[] = self::issue( 'INVALID_URL', 'url', 'That URL could not be read.' );
			} else {
				if ( $u !== trim( (string) $resolved['url'] ) ) {
					$info[] = self::issue( 'URL_NORMALIZED', 'url', 'URL normalized.' );
				}
				$ref['url'] = $u;
			}
		}

		foreach ( [ 'id', 'title', 'container', 'publisher', 'place', 'volume', 'issue',
			'pages', 'edition', 'number', 'genre', 'version', 'language', 'note' ] as $f ) {
			if ( isset( $resolved[ $f ] ) && is_string( $resolved[ $f ] ) && $resolved[ $f ] !== '' ) {
				$ref[ $f ] = $resolved[ $f ];
			}
		}

		foreach ( ( self::MINIMUMS[ $type ] ?? [ 'title' ] ) as $need ) {
			if ( self::field_empty( $ref, $need ) ) {
				$errors[] = self::issue( 'MISSING_FIELD', $need,
					sprintf( 'A %s reference needs %s.', $type, $need ) );
			}
		}
		foreach ( ( self::RECOMMENDED[ $type ] ?? [] ) as $want ) {
			if ( self::field_empty( $ref, $want ) ) {
				$warnings[] = self::issue( 'INCOMPLETE', $want, sprintf( 'No %s given.', $want ) );
			}
		}

		$ref['schema_version'] = self::SCHEMA_VERSION;

		return [
			'reference' => $ref,
			'errors'    => $errors,
			'warnings'  => $warnings,
			'info'      => $info,
			'channel'   => $channel,
		];
	}

	private static function field_empty( array $ref, string $field ): bool {
		switch ( $field ) {
			case 'year':
			case 'date':     return empty( $ref['issued']['year'] );
			case 'accessed': return empty( $ref['accessed'] );
			case 'author':
			case 'editor':
			case 'director':
			case 'producer':
			case 'performer':
			case 'host':
			case 'narrator':
			case 'composer':
			case 'writer':   return empty( $ref[ $field ] );
			case 'doi':
			case 'isbn':
			case 'issn':
			case 'pmid':     return empty( $ref['identifiers'][ $field ] );
			default:         return ! isset( $ref[ $field ] ) || $ref[ $field ] === '';
		}
	}

	private static function issue( string $code, string $field, string $message ): array {
		return [ 'code' => $code, 'field' => $field, 'message' => $message ];
	}

	private static function or_list( array $items ): string {
		$q = array_map( static fn( $i ) => $i . '=""', $items );
		$last = array_pop( $q );
		return $q ? implode( ', ', $q ) . ' or ' . $last : $last;
	}

	private static function did_you_mean( string $key ): string {
		$best = ''; $best_score = 0;
		foreach ( self::FIELDS as $f ) {
			similar_text( $key, $f, $pct );
			if ( $pct > $best_score ) { $best_score = $pct; $best = $f; }
		}
		$msg = sprintf( 'Unknown attribute "%s".', $key );
		if ( $best_score >= 55 ) $msg .= sprintf( ' Did you mean %s=""?', $best );
		return $msg;
	}

	public static function type_tokens( string $raw ): array {
		if ( trim( $raw ) === '' ) return [];
		$out = [];
		foreach ( explode( ';', $raw ) as $i => $tok ) {
			$tok = strtolower( trim( $tok ) );
			if ( $tok === 'person' || $tok === 'organization' ) $out[ $i ] = $tok;
		}
		return $out;
	}

	/**
	 * Rebuilds the contributor list from author and editor strings, keeping any person/organization
	 * types already recorded. Other roles (director, host, …) are kept as they were unless $roles
	 * supplies new text for them ("Family, Given; Organization").
	 */
	public static function rebuild_creators( string $author, string $editor, string $previous = '', ?array $roles = null ): string {
		$prev = self::creators_from_json( $previous );
		$out  = [];

		foreach ( [ 'author' => $author, 'editor' => $editor ] as $role => $raw ) {
			$names = self::parse_contributors( $raw )['names'];
			if ( ! $names ) continue;

			$was    = $prev[ $role ] ?? [];
			$carry  = $was && count( $was ) === count( $names );

			foreach ( $names as $i => $n ) {
				if ( ! $carry ) {
					$out[] = [
						'role' => $role,
						'name' => self::contributors_to_string( [ $n ] ),
					];
					continue;
				}

				$was_org = ! empty( $was[ $i ]['literal'] );
				if ( $was_org ) {
					$whole = ! empty( $n['literal'] )
						? $n['literal']
						: trim( ( $n['family'] ?? '' ) . ( ! empty( $n['given'] ) ? ', ' . $n['given'] : '' ) );
					$out[] = [ 'role' => $role, 'type' => 'organization', 'name' => $whole ];
					continue;
				}

				if ( ! empty( $n['literal'] ) ) {
					$bits   = array_map( 'trim', explode( ',', (string) $n['literal'] ) );
					$family = array_shift( $bits );
					$given  = array_shift( $bits ) ?? '';
					$entry  = [ 'role' => $role, 'type' => 'person', 'family' => $family ];
					if ( $given !== '' ) $entry['given'] = $given;
					$out[] = $entry;
					continue;
				}

				$entry = [ 'role' => $role, 'type' => 'person', 'family' => (string) ( $n['family'] ?? '' ) ];
				if ( ! empty( $n['given'] )  ) $entry['given']  = $n['given'];
				if ( ! empty( $n['suffix'] ) ) $entry['suffix'] = $n['suffix'];
				$out[] = $entry;
			}
		}

		$out = array_merge( $out, self::other_role_entries( $previous, $roles ) );
		return $out ? (string) wp_json_encode( $out ) : '';
	}

	/**
	 * Entries for the roles beyond author and editor: rebuilt from $roles where given,
	 * otherwise carried over unchanged from the stored list.
	 */
	public static function other_role_entries( string $previous, ?array $roles = null ): array {
		$out  = [];
		$prev = json_decode( trim( $previous ), true );
		$prev = is_array( $prev ) ? $prev : [];
		foreach ( self::EXTRA_ROLES as $role ) {
			if ( $roles !== null && array_key_exists( $role, $roles ) ) {
				foreach ( self::parse_contributors( (string) $roles[ $role ] )['names'] as $n ) {
					$out[] = self::entry_for( $role, $n );
				}
				continue;
			}
			foreach ( $prev as $c ) {
				if ( is_array( $c ) && ( $c['role'] ?? '' ) === $role ) $out[] = $c;
			}
		}
		return $out;
	}

	private static function entry_for( string $role, array $n ): array {
		if ( ! empty( $n['literal'] ) ) {
			return [ 'role' => $role, 'type' => 'organization', 'name' => (string) $n['literal'] ];
		}
		$e = [ 'role' => $role, 'type' => 'person', 'family' => (string) ( $n['family'] ?? '' ) ];
		if ( ! empty( $n['given'] ) )  $e['given']  = $n['given'];
		if ( ! empty( $n['suffix'] ) ) $e['suffix'] = $n['suffix'];
		return $e;
	}

	/** The extra roles as editable "Family, Given; …" strings, for forms. */
	public static function role_strings( string $creators_json ): array {
		$c   = self::creators_from_json( $creators_json );
		$out = [];
		foreach ( self::EXTRA_ROLES as $role ) {
			$out[ $role ] = self::contributors_to_string( $c[ $role ] ?? [] );
		}
		return $out;
	}

	public static function creators_to_json( array $ref ): string {
		$out = [];
		foreach ( self::ROLES as $role ) {
			foreach ( (array) ( $ref[ $role ] ?? [] ) as $n ) {
				if ( ! is_array( $n ) ) continue;
				$entry = [ 'role' => $role ];

				if ( ! empty( $n['literal'] ) ) {
					$entry['type'] = 'organization';
					$entry['name'] = (string) $n['literal'];
				} else {
					$family = trim( (string) ( $n['family'] ?? '' ) );
					$given  = trim( (string) ( $n['given']  ?? '' ) );
					$suffix = trim( (string) ( $n['suffix'] ?? '' ) );
					if ( $family === '' && $given === '' ) continue;

					$entry['type']   = 'person';
					$entry['family'] = $family;
					if ( $given  !== '' ) $entry['given']  = $given;
					if ( $suffix !== '' ) $entry['suffix'] = $suffix;
				}
				$out[] = $entry;
			}
		}
		return $out ? (string) wp_json_encode( $out ) : '';
	}

	public static function creators_from_json( string $raw ): array {
		$raw = trim( $raw );
		if ( $raw === '' ) return [];

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) return [];

		$out = array_fill_keys( self::ROLES, [] );
		foreach ( $data as $c ) {
			if ( ! is_array( $c ) ) continue;
			$role = (string) ( $c['role'] ?? 'author' );
			if ( ! in_array( $role, self::ROLES, true ) ) $role = 'author';
			$type = strtolower( (string) ( $c['type'] ?? '' ) );
			$name = trim( (string) ( $c['name'] ?? '' ) );

			if ( $type === 'organization' ) {
				if ( $name !== '' ) $out[ $role ][] = [ 'literal' => $name ];
				continue;
			}

			$family = trim( (string) ( $c['family'] ?? '' ) );
			$given  = trim( (string) ( $c['given']  ?? '' ) );
			$suffix = trim( (string) ( $c['suffix'] ?? '' ) );

			if ( $family === '' && $given === '' ) {
				if ( $name === '' ) continue;
				$parsed = self::parse_contributors( $name )['names'];
				foreach ( $parsed as $n ) $out[ $role ][] = $n;
				continue;
			}

			$n = [ 'family' => $family ];
			if ( $given  !== '' ) $n['given']  = $given;
			if ( $suffix !== '' ) $n['suffix'] = $suffix;
			$out[ $role ][] = $n;
		}
		return $out;
	}

	public static function parse_contributors( $raw, bool $strict = false ): array {
		if ( is_array( $raw ) ) {
			$out = [];
			foreach ( $raw as $n ) {
				if ( ! is_array( $n ) ) continue;
				$out[] = array_filter( [
					'family'  => trim( (string) ( $n['family']  ?? '' ) ),
					'given'   => trim( (string) ( $n['given']   ?? '' ) ),
					'suffix'  => trim( (string) ( $n['suffix']  ?? '' ) ),
					'literal' => trim( (string) ( $n['literal'] ?? '' ) ),
				], static fn( $v ) => $v !== '' );
			}
			return [ 'names' => array_values( array_filter( $out ) ), 'errors' => [] ];
		}

		$raw = trim( (string) $raw );
		if ( $raw === '' ) return [ 'names' => [], 'errors' => [] ];

		$names = []; $errors = [];

		$parts = preg_split( '/(?<!\\\\);/', $raw );
		foreach ( $parts as $part ) {
			$part = trim( str_replace( '\\;', ';', $part ) );
			if ( $part === '' ) continue;

			if ( stripos( $part, 'literal:' ) === 0 ) {
				$lit = trim( substr( $part, 8 ) );
				if ( $lit !== '' ) $names[] = [ 'literal' => $lit ];
				continue;
			}

			if ( strpos( $part, ',' ) !== false ) {
				$bits   = array_map( 'trim', explode( ',', $part ) );
				$family = array_shift( $bits );
				$given  = array_shift( $bits ) ?? '';
				$suffix = implode( ', ', array_filter( $bits ) );
				$n = [ 'family' => $family ];
				if ( $given  !== '' ) $n['given']  = $given;
				if ( $suffix !== '' ) $n['suffix'] = $suffix;
				$names[] = $n;
				continue;
			}

			if ( preg_match( '/\s/', $part ) ) {
				if ( $strict ) {
					$errors[] = sprintf(
						'Ambiguous contributor "%s". Add author_type="organization", or write it as "Family, Given" for a person.',
						$part
					);
					continue;
				}
				$names[] = [ 'literal' => $part ];
				continue;
			}
			$names[] = [ 'family' => $part ];
		}
		return [ 'names' => $names, 'errors' => $errors ];
	}

	public static function contributors_to_string( array $names ): string {
		$out = [];
		foreach ( $names as $n ) {
			if ( ! empty( $n['literal'] ) ) { $out[] = str_replace( ';', '\\;', $n['literal'] ); continue; }
			$s = (string) ( $n['family'] ?? '' );
			if ( ! empty( $n['given'] ) )  $s .= ', ' . $n['given'];
			if ( ! empty( $n['suffix'] ) ) $s .= ', ' . $n['suffix'];
			$s = trim( $s, ', ' );
			if ( $s !== '' ) $out[] = str_replace( ';', '\\;', $s );
		}
		return implode( '; ', $out );
	}

	public static function normalize_dates( string $year, string $date, string $accessed ): array {
		$errors = []; $warnings = [];
		$issued = []; $acc = [];

		if ( $date !== '' ) {
			$p = self::parse_date_string( $date );
			if ( ! $p ) $errors[] = self::issue( 'INVALID_DATE', 'date', sprintf( '"%s" is not a valid date.', $date ) );
			else        $issued = $p;
		}

		if ( $year !== '' ) {
			if ( ! preg_match( '/^\d{3,4}$/', trim( $year ) ) ) {
				$errors[] = self::issue( 'INVALID_DATE', 'year', sprintf( '"%s" is not a valid year.', $year ) );
			} elseif ( $issued ) {
				if ( (int) $issued['year'] !== (int) $year ) {
					$errors[] = self::issue( 'DATE_CONFLICT', 'year',
						sprintf( 'year="%s" contradicts date="%s".', $year, $date ) );
				}
			} else {
				$issued = [ 'year' => (int) $year ];
			}
		}

		if ( $accessed !== '' ) {
			$p = self::parse_date_string( $accessed );
			if ( ! $p ) $errors[] = self::issue( 'INVALID_DATE', 'accessed', sprintf( '"%s" is not a valid date.', $accessed ) );
			else        $acc = $p;
		}

		return [ 'issued' => $issued, 'accessed' => $acc, 'errors' => $errors, 'warnings' => $warnings ];
	}

	public static function parse_date_string( string $s ): array {
		$s = trim( $s );
		if ( ! preg_match( '/^(\d{3,4})(?:-(\d{1,2}))?(?:-(\d{1,2}))?$/', $s, $m ) ) return [];
		$out = [ 'year' => (int) $m[1] ];
		if ( isset( $m[2] ) && $m[2] !== '' ) {
			$mo = (int) $m[2];
			if ( $mo < 1 || $mo > 12 ) return [];
			$out['month'] = $mo;
		}
		if ( isset( $m[3] ) && $m[3] !== '' ) {
			$d = (int) $m[3];
			if ( $d < 1 || $d > 31 ) return [];
			if ( isset( $out['month'] ) && ! checkdate( $out['month'], $d, $out['year'] ) ) return [];
			$out['day'] = $d;
		}
		return $out;
	}

	public static function date_to_string( array $d ): string {
		if ( empty( $d['year'] ) ) return '';
		$s = str_pad( (string) $d['year'], 4, '0', STR_PAD_LEFT );
		if ( ! empty( $d['month'] ) ) {
			$s .= '-' . str_pad( (string) $d['month'], 2, '0', STR_PAD_LEFT );
			if ( ! empty( $d['day'] ) ) $s .= '-' . str_pad( (string) $d['day'], 2, '0', STR_PAD_LEFT );
		}
		return $s;
	}

	public static function normalize_identifier( string $kind, string $value ): array {
		$v = trim( $value );
		$info = ''; $error = '';
		if ( $v === '' ) return [ 'value' => '', 'info' => '', 'error' => '' ];

		switch ( $kind ) {
			case 'doi':
				$clean = preg_replace( '#^(https?://(dx\.)?doi\.org/|doi:)#i', '', $v );
				$clean = trim( (string) $clean );
				if ( $clean !== $v ) $info = 'DOI resolver prefix removed.';

				if ( ! preg_match( '#^10\.\d{4,9}/\S+$#', $clean ) ) {
					return [ 'value' => '', 'info' => '', 'error' => sprintf( '"%s" is not a valid DOI.', $v ) ];
				}
				return [ 'value' => $clean, 'info' => $info, 'error' => '' ];

			case 'pmid':
				$clean = preg_replace( '/\D+/', '', $v );
				if ( $clean === '' ) return [ 'value' => '', 'info' => '', 'error' => sprintf( '"%s" is not a valid PubMed ID.', $v ) ];
				if ( $clean !== $v ) $info = 'PubMed ID reduced to digits.';
				return [ 'value' => $clean, 'info' => $info, 'error' => '' ];

			case 'isbn':
				$clean = strtoupper( (string) preg_replace( '/[^0-9Xx]/', '', $v ) );
				if ( ! in_array( strlen( $clean ), [ 10, 13 ], true ) || ! self::isbn_valid( $clean ) ) {
					return [ 'value' => '', 'info' => '', 'error' => sprintf( '"%s" is not a valid ISBN.', $v ) ];
				}
				if ( $clean !== $v ) $info = 'ISBN normalized.';
				return [ 'value' => $clean, 'info' => $info, 'error' => '' ];

			case 'issn':
				$clean = strtoupper( (string) preg_replace( '/[^0-9Xx]/', '', $v ) );
				if ( strlen( $clean ) !== 8 ) {
					return [ 'value' => '', 'info' => '', 'error' => sprintf( '"%s" is not a valid ISSN.', $v ) ];
				}
				$formatted = substr( $clean, 0, 4 ) . '-' . substr( $clean, 4 );
				if ( $formatted !== $v ) $info = 'ISSN normalized.';
				return [ 'value' => $formatted, 'info' => $info, 'error' => '' ];
		}
		return [ 'value' => $v, 'info' => '', 'error' => '' ];
	}

	private static function isbn_valid( string $isbn ): bool {
		if ( strlen( $isbn ) === 10 ) {
			$sum = 0;
			for ( $i = 0; $i < 10; $i++ ) {
				$c = $isbn[ $i ];
				$d = ( $c === 'X' ) ? 10 : (int) $c;
				if ( $c === 'X' && $i !== 9 ) return false;
				$sum += $d * ( 10 - $i );
			}
			return $sum % 11 === 0;
		}
		if ( strlen( $isbn ) === 13 ) {
			if ( strpos( $isbn, 'X' ) !== false ) return false;
			$sum = 0;
			for ( $i = 0; $i < 13; $i++ ) {
				$sum += ( (int) $isbn[ $i ] ) * ( $i % 2 === 0 ? 1 : 3 );
			}
			return $sum % 10 === 0;
		}
		return false;
	}

	public static function normalize_url( string $url ): string {
		$url = trim( $url );
		if ( $url === '' ) return '';
		if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $url ) ) $url = 'https://' . $url;
		$p = wp_parse_url( $url );
		if ( ! $p || empty( $p['host'] ) ) return '';
		$scheme = strtolower( $p['scheme'] ?? 'https' );
		$host   = strtolower( $p['host'] );
		$out    = $scheme . '://' . $host;
		if ( ! empty( $p['port'] ) ) {
			$default = ( $scheme === 'https' && (int) $p['port'] === 443 ) || ( $scheme === 'http' && (int) $p['port'] === 80 );
			if ( ! $default ) $out .= ':' . (int) $p['port'];
		}
		$out .= $p['path'] ?? '';
		if ( ! empty( $p['query'] ) )    $out .= '?' . $p['query'];
		if ( ! empty( $p['fragment'] ) ) $out .= '#' . $p['fragment'];
		return $out;
	}

	public static function strong_identifiers( array $ref ): array {
		$ids = $ref['identifiers'] ?? [];
		$out = [];
		if ( ! empty( $ids['doi'] ) )  $out['doi']  = $ids['doi'];
		if ( ! empty( $ids['pmid'] ) ) $out['pmid'] = $ids['pmid'];
		if ( ! empty( $ids['isbn'] ) ) $out['isbn'] = $ids['isbn'];
		return $out;
	}

	public static function duplicate_key( array $ref ): array {
		foreach ( self::strong_identifiers( $ref ) as $kind => $value ) {
			return [ $kind, $value ];
		}
		return [ '', '' ];
	}

	public static function to_storage( array $ref ): array {
		$type = (string) ( $ref['type'] ?? 'web' );
		$row  = [
			'source_type' => self::TYPE_TO_STORAGE[ $type ] ?? 'webpage',
			'author'      => self::contributors_to_string( $ref['author'] ?? [] ),
			'editor'      => self::contributors_to_string( $ref['editor'] ?? [] ),
			'creators'    => self::creators_to_json( $ref ),
			'title'       => (string) ( $ref['title'] ?? '' ),
			'journal'     => (string) ( $ref['container'] ?? '' ),

			'publisher'   => (string) ( $ref['publisher'] ?? '' ),
			'place'       => (string) ( $ref['place'] ?? '' ),
			'year'        => isset( $ref['issued']['year'] ) ? (string) $ref['issued']['year'] : '',
			'issued'      => self::date_to_string( $ref['issued'] ?? [] ),
			'accessed'    => self::date_to_string( $ref['accessed'] ?? [] ),
			'volume'      => (string) ( $ref['volume'] ?? '' ),
			'issue'       => (string) ( $ref['issue'] ?? '' ),
			'pages'       => (string) ( $ref['pages'] ?? '' ),
			'edition'     => (string) ( $ref['edition'] ?? '' ),
			'number'      => (string) ( $ref['number'] ?? '' ),
			'genre'       => (string) ( $ref['genre'] ?? '' ),
			'version'     => (string) ( $ref['version'] ?? '' ),
			'doi'         => (string) ( $ref['identifiers']['doi']  ?? '' ),
			'isbn'        => (string) ( $ref['identifiers']['isbn'] ?? '' ),
			'issn'        => (string) ( $ref['identifiers']['issn'] ?? '' ),
			'pmid'        => (string) ( $ref['identifiers']['pmid'] ?? '' ),
			'url'         => (string) ( $ref['url'] ?? '' ),
			'language'    => (string) ( $ref['language'] ?? '' ),
			'note'        => (string) ( $ref['note'] ?? '' ),
		];
		if ( ! empty( $ref['id'] ) ) $row['uuid'] = (string) $ref['id'];

		if ( $type === 'ai' ) $row['model'] = (string) ( $ref['version'] ?? '' );
		return $row;
	}

	public static function from_storage( $row ): array {
		$r = (object) $row;
		$g = static fn( $k ) => isset( $r->$k ) ? trim( (string) $r->$k ) : '';

		$type = self::STORAGE_TO_TYPE[ $g( 'source_type' ) ] ?? 'web';

		$issued = $g( 'issued' ) !== '' ? self::parse_date_string( $g( 'issued' ) ) : [];
		if ( ! $issued && $g( 'year' ) !== '' ) $issued = [ 'year' => (int) $g( 'year' ) ];

		$version = $g( 'version' );
		if ( $version === '' && $type === 'ai' ) $version = $g( 'model' );

		$creators = self::creators_from_json( $g( 'creators' ) );

		$ref = [
			'schema_version' => self::SCHEMA_VERSION,
			'id'             => $g( 'uuid' ),
			'type'           => $type,
			'title'          => $g( 'title' ),
			'author'         => $creators ? $creators['author'] : self::parse_contributors( $g( 'author' ) )['names'],
			'editor'         => $creators ? $creators['editor'] : self::parse_contributors( $g( 'editor' ) )['names'],
			'container'      => $g( 'journal' ),
			'publisher'      => $g( 'publisher' ),
			'place'          => $g( 'place' ),
			'issued'         => $issued,
			'accessed'       => $g( 'accessed' ) !== '' ? self::parse_date_string( $g( 'accessed' ) ) : [],
			'volume'         => $g( 'volume' ),
			'issue'          => $g( 'issue' ),
			'pages'          => $g( 'pages' ),
			'edition'        => $g( 'edition' ),
			'number'         => $g( 'number' ),
			'genre'          => $g( 'genre' ),
			'version'        => $version,
			'identifiers'    => array_filter( [
				'doi'  => $g( 'doi' ),
				'isbn' => $g( 'isbn' ),
				'issn' => $g( 'issn' ),
				'pmid' => $g( 'pmid' ),
			] ),
			'url'            => $g( 'url' ),
			'language'       => $g( 'language' ),
			'note'           => $g( 'note' ),
		];
		foreach ( self::EXTRA_ROLES as $role ) {
			if ( ! empty( $creators[ $role ] ) ) $ref[ $role ] = $creators[ $role ];
		}
		return array_filter( $ref, static fn( $v ) => $v !== '' && $v !== [] );
	}

	public static function to_csl( array $ref ): array {
		$type = (string) ( $ref['type'] ?? 'web' );
		$item = [
			'id'   => (string) ( $ref['id'] ?? '' ),
			'type' => self::TYPE_TO_CSL[ $type ] ?? 'webpage',
		];
		$map = [
			'title'     => 'title',
			'container' => 'container-title',
			'publisher' => 'publisher',
			'place'     => 'publisher-place',
			'volume'    => 'volume',
			'issue'     => 'issue',
			'pages'     => 'page',
			'edition'   => 'edition',
			'number'    => 'number',
			'genre'     => 'genre',
			'version'   => 'version',
			'url'       => 'URL',
			'language'  => 'language',
			'note'      => 'note',
		];
		foreach ( $map as $ck => $csl ) {
			if ( ! empty( $ref[ $ck ] ) ) $item[ $csl ] = $ref[ $ck ];
		}
		foreach ( [ 'doi' => 'DOI', 'isbn' => 'ISBN', 'issn' => 'ISSN', 'pmid' => 'PMID' ] as $ck => $csl ) {
			if ( ! empty( $ref['identifiers'][ $ck ] ) ) $item[ $csl ] = $ref['identifiers'][ $ck ];
		}
		foreach ( self::ROLE_TO_CSL as $role => $csl_role ) {
			if ( empty( $ref[ $role ] ) ) continue;
			$item[ $csl_role ] = array_map( static function ( $n ) {
				if ( ! empty( $n['literal'] ) ) return [ 'literal' => $n['literal'] ];
				$o = [ 'family' => $n['family'] ?? '' ];
				if ( ! empty( $n['given'] ) )  $o['given']  = $n['given'];
				if ( ! empty( $n['suffix'] ) ) $o['suffix'] = $n['suffix'];
				return $o;
			}, $ref[ $role ] );
		}
		foreach ( [ 'issued' => 'issued', 'accessed' => 'accessed' ] as $ck => $csl ) {
			if ( empty( $ref[ $ck ]['year'] ) ) continue;
			$parts = [ (int) $ref[ $ck ]['year'] ];
			if ( ! empty( $ref[ $ck ]['month'] ) ) $parts[] = (int) $ref[ $ck ]['month'];
			if ( ! empty( $ref[ $ck ]['day'] ) )   $parts[] = (int) $ref[ $ck ]['day'];
			$item[ $csl ] = [ 'date-parts' => [ $parts ] ];
		}

		if ( $type === 'ai' && empty( $item['genre'] ) ) $item['genre'] = 'Large language model';
		if ( $type === 'audiobook' ) {
			$item['medium'] = ! empty( $item['genre'] ) ? $item['genre'] : 'Audiobook';
			unset( $item['genre'] );
		}
		if ( $type === 'podcast' && empty( $item['genre'] ) ) $item['genre'] = 'Podcast episode';
		return $item;
	}

	public static function from_csl( array $item ): array {
		$raw = [
			'id'        => $item['id'] ?? '',
			'type'      => self::CSL_TO_TYPE[ $item['type'] ?? '' ] ?? 'web',
			'title'     => $item['title'] ?? '',
			'container' => $item['container-title'] ?? '',
			'publisher' => $item['publisher'] ?? '',
			'place'     => $item['publisher-place'] ?? '',
			'volume'    => $item['volume'] ?? '',
			'issue'     => $item['issue'] ?? '',
			'pages'     => $item['page'] ?? '',
			'edition'   => $item['edition'] ?? '',
			'number'    => $item['number'] ?? '',
			'genre'     => $item['genre'] ?? '',
			'version'   => $item['version'] ?? '',
			'doi'       => $item['DOI'] ?? '',
			'isbn'      => $item['ISBN'] ?? '',
			'issn'      => $item['ISSN'] ?? '',
			'pmid'      => $item['PMID'] ?? '',
			'url'       => $item['URL'] ?? '',
			'language'  => $item['language'] ?? '',
			'author'    => $item['author'] ?? [],
			'editor'    => $item['editor'] ?? [],
		];
		foreach ( self::ROLE_TO_CSL as $role => $csl_role ) {
			if ( in_array( $role, [ 'author', 'editor' ], true ) ) continue;
			if ( ! empty( $item[ $csl_role ] ) && is_array( $item[ $csl_role ] ) ) $raw[ $role ] = $item[ $csl_role ];
		}
		$csl_type = (string) ( $item['type'] ?? '' );
		// A motion picture on a platform (YouTube, Vimeo) is an online video, not a film.
		if ( $csl_type === 'motion_picture' && ! empty( $item['URL'] ) && ! empty( $item['container-title'] ) ) $raw['type'] = 'video';
		if ( $csl_type === 'broadcast' && stripos( (string) ( $item['genre'] ?? '' ), 'podcast' ) !== false ) $raw['type'] = 'podcast';
		if ( $csl_type === 'book' && ( ! empty( $item['narrator'] ) || stripos( (string) ( $item['medium'] ?? '' ), 'audio' ) !== false ) ) {
			$raw['type']  = 'audiobook';
			$raw['genre'] = (string) ( $item['medium'] ?? 'Audiobook' );
		}
		foreach ( [ 'issued' => 'date', 'accessed' => 'accessed' ] as $csl => $ck ) {
			$parts = $item[ $csl ]['date-parts'][0] ?? null;
			if ( is_array( $parts ) && ! empty( $parts[0] ) ) {
				$s = (string) (int) $parts[0];
				if ( ! empty( $parts[1] ) ) $s .= '-' . str_pad( (string) (int) $parts[1], 2, '0', STR_PAD_LEFT );
				if ( ! empty( $parts[2] ) ) $s .= '-' . str_pad( (string) (int) $parts[2], 2, '0', STR_PAD_LEFT );
				$raw[ $ck ] = $s;
			} elseif ( ! empty( $item[ $csl ]['literal'] ) && $csl === 'issued' ) {
				if ( preg_match( '/(\d{4})/', (string) $item[ $csl ]['literal'], $m ) ) $raw['year'] = $m[1];
			}
		}

		if ( $raw['type'] === 'web' && $raw['version'] !== '' ) $raw['type'] = 'ai';
		return array_filter( $raw, static fn( $v ) => $v !== '' && $v !== [] );
	}
}
