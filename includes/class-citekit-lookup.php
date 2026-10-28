<?php
/**
 * CiteKit_Lookup — server-side metadata resolution for the "Add source" flow.
 *
 * Ported from the CiteKit.com front-end tools (CKFT_Citation_Formatter) so the
 * WordPress plugin is self-contained: it no longer needs the citekit.com tools
 * plugin present to resolve a source from a URL, DOI, ISBN, PubMed ID, or a
 * title search.
 *
 * Every handler returns a normalized metadata array (the "meta" shape the
 * add-source drawer maps into reference fields):
 *   [ title, authors[], year, publisher, journal, volume, issue, pages,
 *     doi, url, type, (bookTitle|city|site_name) ]
 *
 * Endpoints (logged-in only; capability: edit_posts; nonce: citekit_lookup):
 *   citekit_lookup_url     — scrape a webpage, or fetch YouTube oEmbed
 *   citekit_lookup_doi     — Crossref
 *   citekit_lookup_isbn    — Open Library, falling back to Google Books
 *   citekit_lookup_pubmed  — NCBI E-utilities
 *   citekit_lookup_search  — Crossref title/keyword search (returns a list)
 *
 * Fixed third-party APIs are called with wp_remote_get; user-supplied page
 * URLs are fetched with wp_safe_remote_get so they cannot reach loopback or
 * private-network hosts. Output is never trusted beyond the fields we read.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Lookup {

	const NONCE = 'citekit_lookup';

	public function __construct() {
		$map = [
			'citekit_lookup_url'    => 'ajax_url',
			'citekit_lookup_doi'    => 'ajax_doi',
			'citekit_lookup_isbn'   => 'ajax_isbn',
			'citekit_lookup_pubmed' => 'ajax_pubmed',
			'citekit_lookup_search' => 'ajax_search',
		];
		foreach ( $map as $action => $method ) {
			add_action( 'wp_ajax_' . $action, [ $this, $method ] );
		}
	}

	/**
	 * Shared preamble: verify nonce + capability. Dies with a JSON error if the
	 * caller isn't a logged-in editor with a valid nonce.
	 */
	private function guard(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => 'You are not allowed to do this.' ] );
		}
	}

	/* ================================================================
	 * URL  (webpage scrape, or YouTube oEmbed)
	 * ================================================================ */
	public function ajax_url(): void {
		$this->guard();
		$url = esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) );
		if ( ! $url || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			wp_send_json_error( [ 'message' => 'Please enter a valid URL.' ] );
		}

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( preg_match( '/(^|\.)(youtube\.com|youtu\.be)$/', $host ) ) {
			$this->lookup_youtube( $url );
			return;
		}

		// wp_safe_remote_get() refuses loopback, private and link-local hosts
		// (and non-standard ports), so a writer cannot use the lookup to read
		// internal services or cloud metadata. TLS is verified as normal.
		$response = wp_safe_remote_get( $url, self::fetch_args( 12, 'CiteKit/1.0 (citation metadata scraper)' ) );
		if ( is_wp_error( $response ) ) {
			wp_send_json_error( [ 'message' => 'Could not reach that URL.' ] );
		}
		$html = wp_remote_retrieve_body( $response );
		if ( empty( $html ) ) {
			wp_send_json_error( [ 'message' => 'Empty response from URL.' ] );
		}
		wp_send_json_success( $this->extract_metadata( $html, $url ) );
	}

	private function lookup_youtube( string $url ): void {
		$r = wp_remote_get(
			'https://www.youtube.com/oembed?url=' . rawurlencode( $url ) . '&format=json',
			[ 'timeout' => 10, 'user-agent' => 'Mozilla/5.0 (compatible; CiteKit/1.0)' ]
		);
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
			wp_send_json_error( [ 'message' => 'Could not fetch YouTube metadata. The video may be private or unavailable.' ] );
		}
		$data = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( empty( $data['title'] ) ) {
			wp_send_json_error( [ 'message' => 'Video not found or title unavailable.' ] );
		}
		$year = '';
		$page = wp_safe_remote_get( $url, self::fetch_args( 10, 'Mozilla/5.0 (compatible; CiteKit/1.0)' ) );
		if ( ! is_wp_error( $page ) ) {
			$body = wp_remote_retrieve_body( $page );
			if ( preg_match( '/"publishDate"\s*:\s*"(\d{4})-/', $body, $m ) ) {
				$year = $m[1];
			} elseif ( preg_match( '/"uploadDate"\s*:\s*"(\d{4})-/', $body, $m ) ) {
				$year = $m[1];
			}
		}
		wp_send_json_success( [
			'title'     => $data['title'],
			'authors'   => [ ! empty( $data['author_name'] ) ? $data['author_name'] : '' ],
			'year'      => $year,
			'publisher' => 'YouTube',
			'url'       => $url,
			'type'      => 'webpage',
			'site_name' => 'YouTube',
		] );
	}

	/** Request arguments for fetching a user-supplied page. */
	private static function fetch_args( int $timeout, string $user_agent ): array {
		return [
			'timeout'             => $timeout,
			'redirection'         => 3,
			'user-agent'          => $user_agent,
			'limit_response_size' => 2 * MB_IN_BYTES, // metadata lives in <head>
		];
	}

	private function extract_metadata( string $html, string $url ): array {
		$meta = [
			'title'   => '', 'authors' => [], 'year' => '', 'date' => '', 'publisher' => '',
			'journal' => '', 'volume'  => '', 'issue' => '', 'pages' => '', 'doi' => '',
			'url'     => $url, 'site_name' => '', 'type' => 'webpage',
		];

		libxml_use_internal_errors( true );
		$doc = new DOMDocument();
		$doc->loadHTML( mb_convert_encoding( $html, 'HTML-ENTITIES', 'UTF-8' ), LIBXML_NOWARNING );
		libxml_clear_errors();
		$xpath = new DOMXPath( $doc );

		$get    = function ( $a, $v ) use ( $xpath ) {
			$n = $xpath->query( "//meta[@{$a}='{$v}']" )->item( 0 );
			return $n ? trim( $n->getAttribute( 'content' ) ) : '';
		};
		$getAll = function ( $a, $v ) use ( $xpath ) {
			$out = [];
			foreach ( $xpath->query( "//meta[@{$a}='{$v}']" ) as $n ) {
				$x = trim( $n->getAttribute( 'content' ) );
				if ( $x ) $out[] = $x;
			}
			return $out;
		};

		$valid_author = function ( $a ) {
			$a = trim( $a );
			if ( ! $a ) return false;
			if ( strlen( $a ) > 80 || strlen( $a ) < 2 ) return false;
			if ( preg_match( '#^https?://#i', $a ) ) return false;
			if ( preg_match( '#^www\.#i', $a ) ) return false;
			if ( preg_match( '#\.(com|org|net|edu|gov|io|co)\b#i', $a ) ) return false;
			if ( substr_count( $a, '/' ) > 0 ) return false;
			return true;
		};
		$clean_authors = function ( array $authors ) use ( $valid_author ) {
			return array_values( array_filter( $authors, $valid_author ) );
		};

		foreach ( $xpath->query( '//script[@type="application/ld+json"]' ) as $s ) {
			$json = json_decode( trim( $s->textContent ), true );
			if ( ! $json ) continue;
			$items = isset( $json['@graph'] ) ? $json['@graph'] : [ $json ];
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) continue;
				$t = $item['@type'] ?? '';
				if ( is_array( $t ) ) $t = $t[0] ?? '';
				if ( ! in_array( $t, [ 'Article', 'NewsArticle', 'BlogPosting', 'ScholarlyArticle', 'TechArticle', 'WebPage', 'Report' ], true ) ) continue;
				if ( ! empty( $item['headline'] ) )                     $meta['title'] = $item['headline'];
				if ( ! empty( $item['name'] ) && ! $meta['title'] )     $meta['title'] = $item['name'];
				if ( ! empty( $item['author'] ) ) {
					$la = ( is_array( $item['author'] ) && isset( $item['author'][0] ) ) ? $item['author'] : [ $item['author'] ];
					foreach ( $la as $a ) {
						$name = is_string( $a ) ? $a : ( $a['name'] ?? '' );
						if ( $valid_author( $name ) ) $meta['authors'][] = $name;
					}
				}
				$d = $item['datePublished'] ?? $item['dateCreated'] ?? '';
				if ( $d ) {
					$meta['date'] = $d;
					$ts = strtotime( $d );
					if ( $ts ) $meta['year'] = date( 'Y', $ts );
				}
				if ( ! empty( $item['publisher'] ) ) {
					$p = $item['publisher'];
					$meta['publisher'] = is_string( $p ) ? $p : ( $p['name'] ?? '' );
				}
				break;
			}
		}

		if ( ! $meta['title'] )        $meta['title']   = $get( 'name', 'citation_title' );
		if ( empty( $meta['authors'] ) ) $meta['authors'] = $clean_authors( $getAll( 'name', 'citation_author' ) );
		if ( ! $meta['journal'] )      $meta['journal'] = $get( 'name', 'citation_journal_title' );
		if ( ! $meta['doi'] )          $meta['doi']     = $get( 'name', 'citation_doi' );
		$fp = $get( 'name', 'citation_firstpage' );
		$lp = $get( 'name', 'citation_lastpage' );
		if ( $fp && ! $meta['pages'] ) $meta['pages'] = $lp ? "$fp-$lp" : $fp;
		$cd = $get( 'name', 'citation_publication_date' ) ?: $get( 'name', 'citation_date' );
		if ( $cd && ! $meta['year'] ) {
			$ts = strtotime( $cd );
			if ( $ts ) { $meta['year'] = date( 'Y', $ts ); $meta['date'] = $cd; }
		}
		if ( $meta['journal'] ) $meta['type'] = 'journal';

		if ( ! $meta['title'] )        $meta['title']     = $get( 'property', 'og:title' );
		if ( ! $meta['site_name'] )    $meta['site_name'] = $get( 'property', 'og:site_name' );
		if ( empty( $meta['authors'] ) ) {
			$og_author = $get( 'property', 'article:author' );
			if ( $valid_author( $og_author ) ) $meta['authors'] = [ $og_author ];
		}
		if ( ! $meta['date'] ) {
			$d = $get( 'property', 'article:published_time' );
			if ( $d ) { $meta['date'] = $d; $ts = strtotime( $d ); if ( $ts ) $meta['year'] = date( 'Y', $ts ); }
		}

		if ( ! $meta['title'] )        $meta['title']   = $get( 'name', 'DC.title' ) ?: $get( 'name', 'dc.title' );
		if ( empty( $meta['authors'] ) ) $meta['authors'] = $clean_authors( array_merge( $getAll( 'name', 'DC.creator' ), $getAll( 'name', 'dc.creator' ) ) );

		if ( ! $meta['title'] ) {
			$t = $xpath->query( '//title' )->item( 0 );
			$meta['title'] = $t ? trim( $t->textContent ) : '';
		}
		if ( empty( $meta['authors'] ) ) {
			$a = $get( 'name', 'author' );
			if ( $a ) $meta['authors'] = $clean_authors( array_map( 'trim', explode( ',', $a ) ) );
		}
		if ( ! $meta['publisher'] ) $meta['publisher'] = $meta['site_name'];

		return $meta;
	}

	/* ================================================================
	 * DOI  (Crossref)
	 * ================================================================ */
	public function ajax_doi(): void {
		$this->guard();
		$doi = preg_replace( '#^https?://(dx\.)?doi\.org/#', '', trim( sanitize_text_field( wp_unslash( $_POST['doi'] ?? '' ) ) ) );
		if ( empty( $doi ) ) {
			wp_send_json_error( [ 'message' => 'Please enter a DOI.' ] );
		}
		$r = wp_remote_get( 'https://api.crossref.org/works/' . rawurlencode( $doi ), [
			'timeout'    => 15,
			'user-agent' => 'CiteKit/1.0 (mailto:hello@citekit.com)',
		] );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( [ 'message' => 'Could not reach CrossRef.' ] );
		}
		$code = wp_remote_retrieve_response_code( $r );
		if ( 404 === $code ) wp_send_json_error( [ 'message' => 'DOI not found.' ] );
		if ( 200 !== $code ) wp_send_json_error( [ 'message' => 'CrossRef error (HTTP ' . $code . ').' ] );

		$work = json_decode( wp_remote_retrieve_body( $r ), true )['message'] ?? [];
		$meta = [
			'title'     => $work['title'][0] ?? '',
			'authors'   => [],
			'year'      => '',
			'publisher' => $work['publisher'] ?? '',
			'journal'   => $work['container-title'][0] ?? '',
			'volume'    => $work['volume'] ?? '',
			'issue'     => $work['issue'] ?? '',
			'pages'     => $work['page'] ?? '',
			'doi'       => $doi,
			'url'       => 'https://doi.org/' . $doi,
			'type'      => 'journal',
		];
		foreach ( ( $work['author'] ?? [] ) as $a ) {
			$n = trim( ( $a['family'] ?? '' ) . ', ' . ( $a['given'] ?? '' ), ', ' );
			if ( $n ) $meta['authors'][] = $n;
		}
		$dp = $work['published-print']['date-parts'][0]
			?? $work['published-online']['date-parts'][0]
			?? $work['created']['date-parts'][0]
			?? [];
		if ( ! empty( $dp[0] ) ) $meta['year'] = (string) $dp[0];

		$cr = $work['type'] ?? '';
		if ( in_array( $cr, [ 'book', 'monograph', 'edited-book' ], true ) ) {
			$meta['type'] = 'book';
		} elseif ( in_array( $cr, [ 'book-chapter', 'book-section' ], true ) ) {
			$meta['type']      = 'chapter';
			$meta['bookTitle'] = $work['container-title'][0] ?? '';
			$meta['journal']   = '';
		}
		wp_send_json_success( $meta );
	}

	/* ================================================================
	 * ISBN  (Open Library, then Google Books)
	 * ================================================================ */
	public function ajax_isbn(): void {
		$this->guard();
		$isbn = preg_replace( '/[^0-9Xx]/', '', sanitize_text_field( wp_unslash( $_POST['isbn'] ?? '' ) ) );
		if ( empty( $isbn ) ) {
			wp_send_json_error( [ 'message' => 'Please enter an ISBN.' ] );
		}

		$r = wp_remote_get( 'https://openlibrary.org/isbn/' . $isbn . '.json', [
			'timeout'    => 10,
			'user-agent' => 'CiteKit/1.0',
		] );
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
			$gb = wp_remote_get( 'https://www.googleapis.com/books/v1/volumes?q=isbn:' . $isbn, [ 'timeout' => 10 ] );
			if ( is_wp_error( $gb ) || 200 !== wp_remote_retrieve_response_code( $gb ) ) {
				wp_send_json_error( [ 'message' => 'ISBN not found.' ] );
			}
			$d = json_decode( wp_remote_retrieve_body( $gb ), true );
			if ( empty( $d['items'][0] ) ) {
				wp_send_json_error( [ 'message' => 'ISBN not found.' ] );
			}
			$v = $d['items'][0]['volumeInfo'] ?? [];
			wp_send_json_success( [
				'title'     => $v['title'] ?? '',
				'authors'   => $v['authors'] ?? [],
				'year'      => substr( $v['publishedDate'] ?? '', 0, 4 ),
				'publisher' => $v['publisher'] ?? '',
				'type'      => 'book',
				'url'       => $v['infoLink'] ?? '',
			] );
		}

		$book    = json_decode( wp_remote_retrieve_body( $r ), true );
		$authors = [];
		foreach ( ( $book['authors'] ?? [] ) as $a ) {
			$key = $a['key'] ?? '';
			if ( $key ) {
				$ar = wp_remote_get( 'https://openlibrary.org' . $key . '.json', [ 'timeout' => 5 ] );
				if ( ! is_wp_error( $ar ) && 200 === wp_remote_retrieve_response_code( $ar ) ) {
					$ad = json_decode( wp_remote_retrieve_body( $ar ), true );
					if ( ! empty( $ad['name'] ) ) $authors[] = $ad['name'];
				}
			}
		}
		$year = '';
		if ( ! empty( $book['publish_date'] ) && preg_match( '/(\d{4})/', $book['publish_date'], $m ) ) {
			$year = $m[1];
		}
		wp_send_json_success( [
			'title'     => $book['title'] ?? '',
			'authors'   => $authors,
			'year'      => $year,
			'publisher' => $book['publishers'][0] ?? '',
			'city'      => $book['publish_places'][0] ?? '',
			'type'      => 'book',
			'url'       => '',
		] );
	}

	/* ================================================================
	 * PubMed  (NCBI E-utilities)
	 * ================================================================ */
	public function ajax_pubmed(): void {
		$this->guard();
		$pmid = preg_replace( '/[^0-9]/', '', sanitize_text_field( wp_unslash( $_POST['pmid'] ?? '' ) ) );
		if ( empty( $pmid ) ) {
			wp_send_json_error( [ 'message' => 'Please enter a PubMed ID.' ] );
		}
		$r = wp_remote_get(
			'https://eutils.ncbi.nlm.nih.gov/entrez/eutils/esummary.fcgi?db=pubmed&id=' . $pmid . '&retmode=json',
			[ 'timeout' => 10, 'user-agent' => 'CiteKit/1.0' ]
		);
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
			wp_send_json_error( [ 'message' => 'Could not reach PubMed.' ] );
		}
		$data = json_decode( wp_remote_retrieve_body( $r ), true );
		$art  = $data['result'][ $pmid ] ?? null;
		if ( ! $art || ! empty( $art['error'] ) ) {
			wp_send_json_error( [ 'message' => 'PubMed ID not found.' ] );
		}
		$authors = [];
		foreach ( ( $art['authors'] ?? [] ) as $a ) {
			if ( ! empty( $a['name'] ) ) $authors[] = $a['name'];
		}
		$year = '';
		if ( ! empty( $art['pubdate'] ) && preg_match( '/(\d{4})/', $art['pubdate'], $m ) ) {
			$year = $m[1];
		}
		$doi = '';
		foreach ( ( $art['articleids'] ?? [] ) as $aid ) {
			if ( ( $aid['idtype'] ?? '' ) === 'doi' ) { $doi = $aid['value'] ?? ''; break; }
		}
		wp_send_json_success( [
			'title'     => $art['title'] ?? '',
			'authors'   => $authors,
			'year'      => $year,
			'journal'   => $art['fulljournalname'] ?? $art['source'] ?? '',
			'volume'    => $art['volume'] ?? '',
			'issue'     => $art['issue'] ?? '',
			'pages'     => $art['pages'] ?? '',
			'doi'       => $doi,
			'url'       => 'https://pubmed.ncbi.nlm.nih.gov/' . $pmid . '/',
			'type'      => 'journal',
		] );
	}

	/* ================================================================
	 * Title / keyword search  (Crossref) — returns a list of matches
	 * ================================================================ */
	public function ajax_search(): void {
		$this->guard();
		$q = sanitize_text_field( wp_unslash( $_POST['query'] ?? '' ) );
		if ( strlen( $q ) < 3 ) {
			wp_send_json_error( [ 'message' => 'Search query too short.' ] );
		}
		$r = wp_remote_get(
			'https://api.crossref.org/works?query=' . rawurlencode( $q ) . '&rows=5&sort=relevance',
			[ 'timeout' => 15, 'user-agent' => 'CiteKit/1.0 (mailto:hello@citekit.com)' ]
		);
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
			wp_send_json_error( [ 'message' => 'Search failed.' ] );
		}
		$items = json_decode( wp_remote_retrieve_body( $r ), true )['message']['items'] ?? [];
		$out   = [];
		foreach ( $items as $w ) {
			$authors = [];
			foreach ( ( $w['author'] ?? [] ) as $a ) {
				$n = trim( ( $a['family'] ?? '' ) . ', ' . ( $a['given'] ?? '' ), ', ' );
				if ( $n ) $authors[] = $n;
			}
			$dp  = $w['published-print']['date-parts'][0]
				?? $w['published-online']['date-parts'][0]
				?? $w['created']['date-parts'][0]
				?? [];
			$doi = $w['DOI'] ?? '';
			$out[] = [
				'title'   => $w['title'][0] ?? '',
				'authors' => $authors,
				'year'    => ! empty( $dp[0] ) ? (string) $dp[0] : '',
				'journal' => $w['container-title'][0] ?? '',
				'volume'  => $w['volume'] ?? '',
				'issue'   => $w['issue'] ?? '',
				'pages'   => $w['page'] ?? '',
				'doi'     => $doi,
				'url'     => $doi ? 'https://doi.org/' . $doi : '',
				'type'    => 'journal',
			];
		}
		wp_send_json_success( $out );
	}
}
