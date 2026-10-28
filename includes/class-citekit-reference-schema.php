<?php
/**
 * CiteKit Reference Schema v1 — the canonical reference layer.
 *
 * One vocabulary between every CiteKit interface: the [cite] shortcode, the
 * Reference Library, imports (BibTeX / RIS / CSL-JSON), exports, and the
 * renderers all normalize into the same reference object. Adapters translate
 * *into* this layer; they do not each carry their own reference model.
 *
 *   RAW INPUT → alias resolution → field validation → type validation →
 *   name normalization → date normalization → identifier normalization →
 *   canonical reference → storage row → renderer
 *
 * Naming note: CiteKit_Schema and CiteKit_CSL are the premium citation-schema
 * renderer classes. This is a different thing (the reference data model), lives
 * in the free tier because [cite] ingestion depends on it, and is therefore
 * named CiteKit_Reference_Schema.
 *
 * Storage note: the canonical vocabulary is the *public* vocabulary. It maps
 * onto the existing citekit_citations columns rather than renaming them —
 * canonical `container` reads and writes the long-standing `journal` column,
 * and canonical type `web` stores as the existing `webpage` slug. Existing
 * references keep working untouched.
 *
 * @package CiteKit
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Reference_Schema {

	const SCHEMA_VERSION = '1.0';

	/** Canonical bibliographic fields (v1). */
	const FIELDS = [
		'id', 'type', 'author', 'author_type', 'editor', 'editor_type', 'title', 'container', 'publisher', 'place',
		'year', 'date', 'accessed', 'volume', 'issue', 'pages', 'edition', 'number',
		'genre', 'version', 'doi', 'isbn', 'issn', 'pmid', 'url', 'language', 'note',
	];

	/** Attributes [cite] officially accepts (issn/note/journal are not taught). */
	const CITE_ATTRS = [
		'id', 'type', 'author', 'author_type', 'editor', 'editor_type', 'title', 'container', 'publisher', 'place',
		'year', 'date', 'accessed', 'volume', 'issue', 'pages', 'edition', 'number',
		'genre', 'version', 'doi', 'isbn', 'pmid', 'url', 'language',
	];

	/**
	 * Public canonical type  =>  stored source_type slug.
	 * `ai` is CiteKit-specific (no CSL equivalent) and is kept from 4.1.0.
	 */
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
	];

	/** Stored slug => canonical type (includes legacy slugs typed directly). */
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
	];

	/** Canonical type => CSL item type. */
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
	];

	/** CSL item type => canonical type. */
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
		'motion_picture'    => 'video',
		'broadcast'         => 'video',
		'post'              => 'social',
		'entry-encyclopedia' => 'wiki',
		'entry'             => 'wiki',
		'software'          => 'code',
	];

	/** Canonical field => storage column (only where the names differ). */
	const FIELD_TO_COLUMN = [
		'container' => 'journal',
		'date'      => 'issued',
	];

	/** Safe ingestion aliases (import normalization, not documentation). */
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
	];

	/** Ambiguous incoming names: refuse rather than guess. */
	const AMBIGUOUS = [
		'creator'        => [ 'author', 'publisher' ],
		'publication'    => [ 'container', 'publisher' ],
		'published'      => [ 'year', 'date' ],
		'website'        => [ 'url', 'container' ],
		'source'         => [ 'container', 'url' ],
		'date_published' => [ 'date', 'year' ],
	];

	/** Minimum fields by canonical type (bibliographic completeness ≠ validity). */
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
	];

	/** Recommended-but-optional fields, surfaced as warnings. */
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
	];

	/* ================================================================
	 * NORMALIZATION PIPELINE
	 * ================================================================ */

	/**
	 * Normalize raw input (any channel) into a canonical reference.
	 *
	 * @param array  $raw     Field => value, in any accepted vocabulary.
	 * @param string $channel 'shortcode' | 'csl' | 'bibtex' | 'ris' | 'library'
	 * @return array {
	 *     @type array $reference Canonical reference (empty on fatal error).
	 *     @type array $errors    Blocking problems (each: code, field, message).
	 *     @type array $warnings  Non-blocking problems.
	 *     @type array $info      Normalizations applied.
	 * }
	 */
	public static function normalize( array $raw, string $channel = 'shortcode' ): array {
		$errors = []; $warnings = []; $info = [];
		$ref = [];

		/* -- 1. Alias resolution + unknown-field detection -------------- */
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
			// An explicit canonical name always beats a value arriving via alias.
			if ( isset( $resolved[ $canon ] ) && $canon !== $k ) continue;
			$resolved[ $canon ] = $v;
		}

		/* -- 2. Type validation ---------------------------------------- */
		$type = strtolower( (string) ( $resolved['type'] ?? '' ) );
		if ( $type === '' ) {
			$type = 'web';
			$info[] = self::issue( 'TYPE_DEFAULTED', 'type', 'No type given; treated as web.' );
		} elseif ( isset( self::STORAGE_TO_TYPE[ $type ] ) && ! isset( self::TYPE_TO_STORAGE[ $type ] ) ) {
			// A stored slug (e.g. journal-article) used directly.
			$info[] = self::issue( 'ALIAS_NORMALIZED', 'type', sprintf( 'Type "%s" read as %s.', $type, self::STORAGE_TO_TYPE[ $type ] ) );
			$type = self::STORAGE_TO_TYPE[ $type ];
		} elseif ( ! isset( self::TYPE_TO_STORAGE[ $type ] ) ) {
			$errors[] = self::issue( 'INVALID_TYPE', 'type', sprintf( 'Unknown source type "%s".', $type ) );
			$type = 'web';
		}
		$ref['type'] = $type;

		/* -- 3a. Creator types ------------------------------------------ */
		foreach ( [ 'author_type', 'editor_type' ] as $key ) {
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

		/* -- 3. Contributors ------------------------------------------- */
		foreach ( [ 'author', 'editor' ] as $role ) {
			if ( ! isset( $resolved[ $role ] ) ) continue;

			// author_type="organization" answers the exact question the strict
			// ambiguity check exists to ask, so a declared list disarms it.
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
						// Keep the whole name intact — including any comma the
						// parser read as a family/given split.
						$whole = ! empty( $n['literal'] )
							? $n['literal']
							: trim( ( $n['family'] ?? '' ) . ( ! empty( $n['given'] ) ? ', ' . $n['given'] : '' ) );
						$names[ $i ] = [ 'literal' => $whole ];
					} elseif ( $tok === 'person' && ! empty( $n['literal'] ) ) {
						// Declared a person but written without a comma: take
						// the last word as the family name. Safe only because
						// the type is declared — this is not a guess about
						// whether it is a person, only about where it splits.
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

		/* -- 4. Dates --------------------------------------------------- */
		$dates = self::normalize_dates(
			(string) ( $resolved['year'] ?? '' ),
			(string) ( $resolved['date'] ?? '' ),
			(string) ( $resolved['accessed'] ?? '' )
		);
		$errors   = array_merge( $errors, $dates['errors'] );
		$warnings = array_merge( $warnings, $dates['warnings'] );
		if ( $dates['issued'] )   $ref['issued']   = $dates['issued'];
		if ( $dates['accessed'] ) $ref['accessed'] = $dates['accessed'];

		/* -- 5. Identifiers --------------------------------------------- */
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

		/* -- 6. Plain string fields ------------------------------------- */
		foreach ( [ 'id', 'title', 'container', 'publisher', 'place', 'volume', 'issue',
			'pages', 'edition', 'number', 'genre', 'version', 'language', 'note' ] as $f ) {
			if ( isset( $resolved[ $f ] ) && is_string( $resolved[ $f ] ) && $resolved[ $f ] !== '' ) {
				$ref[ $f ] = $resolved[ $f ];
			}
		}

		/* -- 7. Type-specific completeness ------------------------------ */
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
			case 'editor':   return empty( $ref[ $field ] );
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

	/** Suggest a canonical field for an unrecognised attribute. */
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

	/* ================================================================
	 * CONTRIBUTORS
	 * ================================================================
	 * ";" separates contributors, "," separates family/given(/suffix),
	 * "literal:" marks an organization, "\;" escapes a literal semicolon.
	 * A multi-word name with no comma and no literal: is ambiguous.
	 */
	/* ================================================================
	 * CREATORS  — the canonical credited list
	 * ================================================================
	 * One JSON document holds every creator with its own role and type:
	 *
	 *   [ { "role":"author", "type":"organization", "name":"Acme Institute" },
	 *     { "role":"author", "type":"person", "family":"James", "given":"Jordan" } ]
	 *
	 * `type` is declared, never guessed. An entry with no type is
	 * unclassified, which is not the same as person: unclassified falls back
	 * to the comma rule, so records written before this column existed render
	 * exactly as they always did.
	 *
	 * The flat author/editor columns remain as a display copy for the Library
	 * list, sorting and search. Every writer regenerates them from here.
	 */

	/**
	 * Split an author_type="…" / editor_type="…" attribute into index-keyed
	 * tokens. Only person and organization are recognised; an empty slot means
	 * "not declared" and leaves that creator to the comma rule.
	 */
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
	 * Rebuild the canonical list after a writer changed the flat author/editor
	 * strings without supplying types.
	 *
	 * The metabox, the Library form and the inline endpoints all edit plain
	 * text. Leaving `creators` untouched would let the two disagree; discarding
	 * it would silently un-type a record every time someone fixed a typo. So the
	 * list is rebuilt from the new text, and a previously declared type is
	 * carried over when the creator count is unchanged — an edit in place keeps
	 * its classification, adding or removing a creator drops back to
	 * unclassified for the affected role.
	 */
	public static function rebuild_creators( string $author, string $editor, string $previous = '' ): string {
		$prev = self::creators_from_json( $previous );
		$out  = [];

		foreach ( [ 'author' => $author, 'editor' => $editor ] as $role => $raw ) {
			$names = self::parse_contributors( $raw )['names'];
			if ( ! $names ) continue;

			$was    = $prev[ $role ] ?? [];
			$carry  = $was && count( $was ) === count( $names );

			foreach ( $names as $i => $n ) {
				// Only a previously declared type is carried forward. Without
				// one the entry is stored untyped — the comma rule still
				// decides how it renders, but a guess is never recorded as
				// though someone had answered the question.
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

		return $out ? (string) wp_json_encode( $out ) : '';
	}

	/** Build the canonical creator list from normalized author/editor arrays. */
	public static function creators_to_json( array $ref ): string {
		$out = [];
		foreach ( [ 'author', 'editor' ] as $role ) {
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
					// A name split into parts is a person by construction.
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

	/**
	 * Read the canonical list back into per-role name arrays in the CSL shape
	 * the renderers consume. Returns [] when the column is empty or unusable,
	 * so callers fall back to parsing the flat string.
	 */
	public static function creators_from_json( string $raw ): array {
		$raw = trim( $raw );
		if ( $raw === '' ) return [];

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) return [];

		$out = [ 'author' => [], 'editor' => [] ];
		foreach ( $data as $c ) {
			if ( ! is_array( $c ) ) continue;
			$role = ( ( $c['role'] ?? 'author' ) === 'editor' ) ? 'editor' : 'author';
			$type = strtolower( (string) ( $c['type'] ?? '' ) );
			$name = trim( (string) ( $c['name'] ?? '' ) );

			if ( $type === 'organization' ) {
				if ( $name !== '' ) $out[ $role ][] = [ 'literal' => $name ];
				continue;
			}

			$family = trim( (string) ( $c['family'] ?? '' ) );
			$given  = trim( (string) ( $c['given']  ?? '' ) );
			$suffix = trim( (string) ( $c['suffix'] ?? '' ) );

			// Unclassified with only a bare name: hand it to the comma rule
			// rather than inventing a split.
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
			// Already structured (e.g. from CSL) — pass through, trimmed.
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
		// Split on unescaped semicolons, then restore escaped ones.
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

			// No comma: a single token is family-only. A multi-word name is
			// ambiguous in hand-authored input, but stored/imported strings have
			// already lost any literal: marker, so there we read it as an
			// organization rather than rejecting our own data.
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

	/** Canonical contributor array → the library's "Family, Given; …" string. */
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

	/* ================================================================
	 * DATES
	 * ================================================================ */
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

	/** Accepts YYYY, YYYY-MM, YYYY-MM-DD. Returns [year, month?, day?] or []. */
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

	/** Structured date → the compact string stored in the DB. */
	public static function date_to_string( array $d ): string {
		if ( empty( $d['year'] ) ) return '';
		$s = str_pad( (string) $d['year'], 4, '0', STR_PAD_LEFT );
		if ( ! empty( $d['month'] ) ) {
			$s .= '-' . str_pad( (string) $d['month'], 2, '0', STR_PAD_LEFT );
			if ( ! empty( $d['day'] ) ) $s .= '-' . str_pad( (string) $d['day'], 2, '0', STR_PAD_LEFT );
		}
		return $s;
	}

	/* ================================================================
	 * IDENTIFIERS
	 * ================================================================ */
	public static function normalize_identifier( string $kind, string $value ): array {
		$v = trim( $value );
		$info = ''; $error = '';
		if ( $v === '' ) return [ 'value' => '', 'info' => '', 'error' => '' ];

		switch ( $kind ) {
			case 'doi':
				$clean = preg_replace( '#^(https?://(dx\.)?doi\.org/|doi:)#i', '', $v );
				$clean = trim( (string) $clean );
				if ( $clean !== $v ) $info = 'DOI resolver prefix removed.';
				// Case is preserved: DOI equivalence is case-insensitive only for
				// Basic Latin, so we compare with a key rather than rewriting.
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

	/** Conservative URL normalization: scheme/host case, default port only. */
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

	/* ----------------------------------------------------------------
	 * DUPLICATE CUTOFF  (v1 contract)
	 * ----------------------------------------------------------------
	 * CiteKit v1 performs DETERMINISTIC duplicate detection only. A record
	 * is treated as an existing reference when, after normalization, it
	 * matches on:
	 *
	 *   1. the CiteKit reference id
	 *   2. DOI
	 *   3. PMID
	 *   4. ISBN
	 *
	 * v1 does NOT automatically deduplicate on title similarity, author
	 * similarity, year, container title, fuzzy text or semantic comparison.
	 * Such records are distinct references. Collapsing two genuinely
	 * different works is far more damaging than keeping an occasional
	 * duplicate, and fuzzy matching would require a resolution UI to be
	 * safe at all.
	 *
	 * Deliberately excluded from the cutoff:
	 *   ISSN — identifies the journal, not the article; two different papers
	 *          in one journal share it.
	 *   URL  — the same work legitimately lives at different URLs, and one
	 *          URL's content can change. Publisher landing pages would
	 *          collapse unrelated articles.
	 *
	 * Fuzzy matching belongs in a future EXPLICIT "Find possible duplicates"
	 * operation the user runs deliberately, never in a save-time code path.
	 */

	/** Strong identifiers, in precedence order. */
	public static function strong_identifiers( array $ref ): array {
		$ids = $ref['identifiers'] ?? [];
		$out = [];
		if ( ! empty( $ids['doi'] ) )  $out['doi']  = $ids['doi'];
		if ( ! empty( $ids['pmid'] ) ) $out['pmid'] = $ids['pmid'];
		if ( ! empty( $ids['isbn'] ) ) $out['isbn'] = $ids['isbn'];
		return $out;
	}

	/** Highest-precedence strong identifier, or ['', '']. */
	public static function duplicate_key( array $ref ): array {
		foreach ( self::strong_identifiers( $ref ) as $kind => $value ) {
			return [ $kind, $value ];
		}
		return [ '', '' ];
	}

	/* ================================================================
	 * STORAGE ADAPTER  (canonical ⇄ citekit_citations row)
	 * ================================================================ */
	public static function to_storage( array $ref ): array {
		$type = (string) ( $ref['type'] ?? 'web' );
		$row  = [
			'source_type' => self::TYPE_TO_STORAGE[ $type ] ?? 'webpage',
			'author'      => self::contributors_to_string( $ref['author'] ?? [] ),
			'editor'      => self::contributors_to_string( $ref['editor'] ?? [] ),
			'creators'    => self::creators_to_json( $ref ),
			'title'       => (string) ( $ref['title'] ?? '' ),
			'journal'     => (string) ( $ref['container'] ?? '' ),   // canonical container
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
		// AI keeps its 4.1.0 field: canonical `version` is the model name.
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

		// creators is the source of truth; author/editor are its display copy.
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
		return array_filter( $ref, static fn( $v ) => $v !== '' && $v !== [] );
	}

	/* ================================================================
	 * CSL ADAPTER  (canonical ⇄ CSL-JSON)
	 * ================================================================ */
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
		foreach ( [ 'author', 'editor' ] as $role ) {
			if ( empty( $ref[ $role ] ) ) continue;
			$item[ $role ] = array_map( static function ( $n ) {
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
		// AI has no CSL type; genre carries the distinction.
		if ( $type === 'ai' && empty( $item['genre'] ) ) $item['genre'] = 'Large language model';
		return $item;
	}

	/** CSL-JSON item → raw field array ready for normalize(). */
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
		// A CSL webpage carrying a version is an AI source round-tripping home.
		if ( $raw['type'] === 'web' && $raw['version'] !== '' ) $raw['type'] = 'ai';
		return array_filter( $raw, static fn( $v ) => $v !== '' && $v !== [] );
	}
}
