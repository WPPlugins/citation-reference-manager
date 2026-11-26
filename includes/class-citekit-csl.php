<?php
/**
 * CiteKit reference row  ->  CSL-JSON-style item.
 *
 * This is the data contract the schema renderer runs against. It parses the
 * flat author/editor strings into structured name objects ({family, given})
 * and the year into a structured issued date, and maps CiteKit's columns onto
 * CSL variable names. Keeping this mapping in one place means the renderer
 * never touches raw columns, and it's the seam for CSL-JSON import/export later.
 *
 * @package CiteKit
 */

defined( 'ABSPATH' ) || exit;

final class CiteKit_CSL {
	public static function to_csl( $r ): array {
		$r = (object) $r;
		$g = static fn( $k ) => isset( $r->$k ) ? (string) $r->$k : '';

		$creators = class_exists( 'CiteKit_Reference_Schema' )
			? CiteKit_Reference_Schema::creators_from_json( $g( 'creators' ) )
			: [];

		$item = [
			'id'              => $g( 'uuid' ),
			'type'            => self::map_type( $g( 'source_type' ) ),
			'title'           => $g( 'title' ),
			'container-title' => $g( 'journal' ),
			'volume'          => $g( 'volume' ),
			'issue'           => $g( 'issue' ),
			'page'            => $g( 'pages' ),
			'publisher'       => $g( 'publisher' ),
			'publisher-place' => $g( 'place' ),
			'edition'         => $g( 'edition' ),
			'DOI'             => $g( 'doi' ),
			'URL'             => $g( 'url' ),
			'author'          => $creators ? $creators['author'] : self::parse_names( $g( 'author' ) ),
			'editor'          => $creators ? $creators['editor'] : self::parse_names( $g( 'editor' ) ),
			'issued'          => self::issued( $g( 'date' ), $g( 'year' ) ),
			'accessed'        => self::full_date( $g( 'accessed' ) ),
		];

		// Film, TV, podcast, music and audiobook: contributor roles, episode number and format.
		if ( $creators && class_exists( 'CiteKit_Reference_Schema' ) ) {
			foreach ( CiteKit_Reference_Schema::EXTRA_ROLES as $role ) {
				if ( ! empty( $creators[ $role ] ) ) {
					$item[ CiteKit_Reference_Schema::ROLE_TO_CSL[ $role ] ] = $creators[ $role ];
				}
			}
		}
		if ( in_array( $g( 'source_type' ), [ 'film', 'tv-episode', 'podcast-episode', 'music', 'audiobook' ], true ) ) {
			$item['number']  = $g( 'number' );
			$item['version'] = $g( 'version' );
			$item[ $g( 'source_type' ) === 'audiobook' ? 'medium' : 'genre' ] = $g( 'genre' );
		}
		return $item;
	}

	public static function parse_names( string $raw ): array {
		$raw = trim( $raw );
		if ( $raw === '' ) {
			return [];
		}

		if ( ! class_exists( 'CiteKit_Reference_Schema' ) ) {
			return [ [ 'family' => '', 'given' => '', 'literal' => $raw ] ];
		}

		$names = CiteKit_Reference_Schema::parse_contributors( $raw, false )['names'];

		$out = [];
		foreach ( $names as $n ) {
			$out[] = [
				'family'  => (string) ( $n['family']  ?? '' ),
				'given'   => (string) ( $n['given']   ?? '' ),
				'literal' => (string) ( $n['literal'] ?? '' ),
			];
		}

		return $out;
	}

	/** The publication date: the full date when it agrees with the year (or there is no year), otherwise the year. */
	private static function issued( string $date, string $year ): array {
		$full = self::full_date( $date );
		$y    = self::parse_date( $year );
		if ( $full && ( ! $y || $full['date-parts'][0][0] === $y['date-parts'][0][0] ) ) return $full;
		return $y ?: $full;
	}

	/**
	 * A date as CSL date-parts, keeping month and day when given: "2024-03-12", "2024-03", "2024/03/12",
	 * "12 March 2024", "March 2024". Anything without a recognisable year gives [].
	 */
	public static function full_date( string $raw ): array {
		$raw = trim( $raw );
		if ( $raw === '' ) return [];
		if ( preg_match( '/^(\d{4})(?:[-\/.](\d{1,2})(?:[-\/.](\d{1,2}))?)?(?:[T\s].*)?$/', $raw, $m ) ) {
			$parts = [ (int) $m[1] ];
			if ( ! empty( $m[2] ) && (int) $m[2] >= 1 && (int) $m[2] <= 12 ) {
				$parts[] = (int) $m[2];
				if ( ! empty( $m[3] ) && (int) $m[3] >= 1 && (int) $m[3] <= 31 ) $parts[] = (int) $m[3];
			}
			return [ 'date-parts' => [ $parts ] ];
		}
		if ( preg_match( '/[a-z]/i', $raw ) && preg_match( '/\b\d{4}\b/', $raw ) ) {
			$d = date_parse( $raw );
			if ( empty( $d['error_count'] ) && ! empty( $d['year'] ) ) {
				$parts = [ (int) $d['year'] ];
				if ( ! empty( $d['month'] ) ) {
					$parts[] = (int) $d['month'];
					if ( ! empty( $d['day'] ) && preg_match( '/(?<!\d)\d{1,2}(?!\d)/', $raw ) ) $parts[] = (int) $d['day'];
				}
				return [ 'date-parts' => [ $parts ] ];
			}
		}
		return self::parse_date( $raw );
	}

	public static function parse_date( string $year ): array {
		$year = trim( $year );
		if ( $year === '' || ! preg_match( '/\d{3,4}/', $year, $m ) ) {
			return [];
		}
		return [ 'date-parts' => [ [ (int) $m[0] ] ] ];
	}

	private static function map_type( string $t ): string {
		$map = [
			'webpage'         => 'webpage',
			'journal-article' => 'article-journal',
			'book'            => 'book',
			'chapter'         => 'chapter',
			'report'          => 'report',
			'news'            => 'article-newspaper',
			'thesis'          => 'thesis',
			'video'           => 'motion_picture',
			'social'          => 'post',
			'wiki'            => 'entry-encyclopedia',
			'code'            => 'software',
			'film'            => 'motion_picture',
			'tv-episode'      => 'broadcast',
			'podcast-episode' => 'broadcast',
			'music'           => 'song',
			'audiobook'       => 'book',
		];
		return $map[ $t ] ?? 'document';
	}
}
