<?php
/**
 * Citation formatting for CiteKit_Manager: reference-list entries for every style,
 * author-date in-text citations, Chicago notes, and the name, date and link helpers they share.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

trait CiteKit_Formatting {

	private function format_entry( stdClass $r, string $style, string $uuid = '' ): string {
		// A More style formats here only while its Citator render is on its way: use the fallback.
		if ( ! in_array( $style, self::STYLES, true ) ) {
			$style = class_exists( 'CiteKit_Citator' ) ? CiteKit_Citator::fallback_style() : self::DEFAULT_STYLE;
		}
		$type = isset( $r->source_type ) && $r->source_type ? $r->source_type : 'webpage';

		if ( $type === 'ai' && $style === 'web-native' ) {
			// Web-Native treats an AI source like any web page. The model stays in the record and in
			// the other styles; Web-Native, like web-native.csl, doesn't print it.
			$c = clone $r;
			$c->version = '';
			$out = '<span class="ck-bib-entry ck-bib-web-native ck-bib-type-ai">' . $this->fmt_web_native( $c, 'ai' ) . '</span>';
			return apply_filters( 'citekit_format_entry', $out, $r, $style, $uuid );
		}
		if ( $type === 'ai' ) {
			$out = '<span class="ck-bib-entry ck-bib-' . esc_attr( $style ) . ' ck-bib-type-ai">'
			     . $this->format_ai_entry( $r, $style ) . '</span>';
			return apply_filters( 'citekit_format_entry', $out, $r, $style, $uuid );
		}

		$out   = '';
		$real  = $type;
		// Web-Native leaves a missing title out; the other styles need something in its place.
		if ( $style !== 'web-native' ) $r = $this->titled( $r );
		$proxy = $this->is_media_type( $type ) && ! in_array( $style, [ 'apa', 'mla', 'web-native' ], true );
		$orig  = $r;
		if ( $proxy ) [ $r, $type ] = $this->media_proxy( $r, $type );
		switch ( $style ) {
			case 'apa':        $out = $this->fmt_apa( $r, $type ); break;
			case 'mla':        $out = $this->fmt_mla( $r, $type ); break;
			case 'chicago-ad': $out = $this->fmt_chicago_ad( $r, $type ); break;
			case 'chicago-nb': $out = $this->fmt_chicago_nb( $r, $type ); break;
			case 'harvard':    $out = $this->fmt_harvard( $r, $type ); break;
			case 'ieee':       $out = $this->fmt_ieee( $r, $type ); break;
			case 'vancouver':  $out = $this->fmt_vancouver( $r, $type ); break;
			case 'ama':        $out = $this->fmt_ama( $r, $type ); break;
			case 'nature':     $out = $this->fmt_nature( $r, $type ); break;
			case 'web-native': $out = $this->fmt_web_native( $r, $type ); break;
			default:           $out = $this->fmt_apa( $r, $type );
		}
		if ( $proxy ) $out = $this->mark_media_kind( $out, $orig, $real );

		$out = '<span class="ck-bib-entry ck-bib-' . esc_attr( $style ) . ' ck-bib-type-' . esc_attr( $real ) . '">' . $out . '</span>';

		return apply_filters( 'citekit_format_entry', $out, $orig, $style, $uuid );
	}

	private function format_ai_entry( stdClass $r, string $style ): string {
		$company = esc_html( trim( (string) ( $r->author ?? '' ) ) );
		$tool    = esc_html( trim( (string) ( $r->title  ?? '' ) ) );
		$model   = esc_html( trim( (string) ( $r->model  ?? '' ) ) );
		$year    = esc_html( trim( (string) ( $r->year   ?? '' ) ) );
		$url_raw = trim( (string) ( $r->url ?? '' ) );
		$url     = preg_match( '#^https?://#i', $url_raw ) ? $this->link_html( $url_raw ) : esc_html( $url_raw );
		$prompt  = esc_html( trim( (string) ( $r->prompt ?? '' ) ) );
		$acc_raw = trim( (string) ( $r->accessed ?? '' ) );
		$ts      = $acc_raw !== '' ? strtotime( $acc_raw ) : false;

		$tool_model = $tool . ( $model !== '' ? ' (' . $model . ')' : '' );

		$acc = $this->dparts( $r, 'accessed' );
		if ( ! $acc['y'] && $ts ) {
			$acc = [ 'y' => (int) gmdate( 'Y', $ts ), 'm' => (int) gmdate( 'n', $ts ), 'd' => (int) gmdate( 'j', $ts ) ];
		}
		$long = $this->fmt_date( $acc, 'chicago' );
		$dmy  = $this->fmt_date( $acc, 'harvard' );
		$vanc = $this->fmt_date( $acc, 'vancouver' );
		$mla  = $this->fmt_date( $acc, 'mla' );

		switch ( $style ) {
			case 'mla':
				$s = '';
				if ( $prompt !== '' ) $s .= '&ldquo;' . $prompt . '&rdquo; prompt. ';
				$s .= $tool;
				if ( $model   !== '' ) $s .= ', ' . $model;
				if ( $company !== '' ) $s .= ', ' . $company;
				if ( $mla     !== '' ) $s .= ', ' . $mla;
				elseif ( $year !== '' ) $s .= ', ' . $year;
				if ( $url     !== '' ) $s .= ', ' . $url;
				return $s . '.';

			case 'chicago-ad':
				$s  = $company !== '' ? $company . '. ' : '';
				$s .= ( $year !== '' ? $year : 'n.d.' ) . '. ';
				$s .= '<em>' . $tool_model . '</em>. Large language model. ';
				return $s . $url . ( $url !== '' ? '.' : '' );

			case 'chicago-nb':
				$s  = $company !== '' ? $company . ', ' : '';
				$s .= '<em>' . $tool_model . '</em>, large language model';
				if ( $long !== '' ) $s .= ', accessed ' . $long;
				if ( $url  !== '' ) $s .= ', ' . $url;
				return $s . '.';

			case 'harvard':
				$s  = $company !== '' ? $company . ' ' : '';
				$s .= '(' . ( $year !== '' ? $year : 'no date' ) . ') ';
				$s .= '<em>' . $tool_model . '</em> [Large language model]. Available at: ' . $url;
				if ( $dmy !== '' ) $s .= ' (Accessed: ' . $dmy . ')';
				return $s . '.';

			case 'ieee':
				$s  = $company !== '' ? $company . ', ' : '';
				$s .= '&ldquo;' . $tool_model . ',&rdquo;';
				if ( $year !== '' ) $s .= ' ' . $year;
				return $s . '. [Online]. Available: ' . $url;

			case 'vancouver':
				$s  = $company !== '' ? $company . '. ' : '';
				$s .= $tool_model . ' [large language model]. ';
				if ( $year !== '' ) $s .= $year;
				if ( $vanc !== '' ) $s .= ' [cited ' . $vanc . ']';
				if ( $year !== '' || $vanc !== '' ) $s .= '. ';
				return $s . 'Available from: ' . $url;

			case 'nature':
				$s  = $company !== '' ? $company . '. ' : '';
				$s .= $tool_model . '. ';
				if ( $url !== '' ) $s .= $url . ' ';
				return $s . '(' . ( $year !== '' ? $year : 'n.d.' ) . ').';

			case 'ama':
				$s  = $company !== '' ? $company . '. ' : '';
				$s .= $tool_model . '. Large language model. ';
				if ( $long !== '' ) $s .= 'Accessed ' . $long . '. ';
				return $s . $url;

			case 'web-native':
				return $this->sentences( [
					$tool_model,
					preg_match( '#^https?://#i', $url_raw ) ? $url : '',
					$company,
					$year !== '' ? 'Published: ' . $year : '',
					$long !== '' ? 'Accessed: ' . $long : '',
				], false );

			case 'apa':
			default:
				$s  = $company !== '' ? $company . '. ' : '';
				$s .= '(' . ( $year !== '' ? $year : 'n.d.' ) . '). ';
				$s .= '<em>' . $tool_model . '</em> [Large language model]. ';
				return $s . $url;
		}
	}

	private function mb_cut( string $str, int $start, ?int $len = null ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return $len === null ? mb_substr( $str, $start ) : mb_substr( $str, $start, $len );
		}
		return $len === null ? substr( $str, $start ) : substr( $str, $start, $len );
	}

	private function mb_upper( string $str ): string {
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $str ) : strtoupper( $str );
	}

	private function initial_of( string $word ): string {
		return $this->mb_upper( $this->mb_cut( $word, 0, 1 ) );
	}

	private function looks_like_organization( string $name ): bool {
		if ( strpos( $name, ',' ) !== false ) return false;
		return (bool) preg_match( '/\s/', $name );
	}

	/** Styles whose bibliography is alphabetical and unnumbered. */
	private function is_alphabetical_style( string $style ): bool {
		return in_array( $style, self::AUTHOR_DATE_STYLES, true ) || $style === 'chicago-nb';
	}

	/**
	 * Creator names for one role as "Family, Given" strings (organizations whole).
	 */
	private function name_parts( stdClass $r, string $role = 'author' ): array {
		$creators = ( ! empty( $r->creators ) && class_exists( 'CiteKit_Reference_Schema' ) )
			? CiteKit_Reference_Schema::creators_from_json( (string) $r->creators )
			: [];
		if ( $creators ) {
			$out = [];
			foreach ( $creators[ $role ] ?? [] as $n ) {
				if ( ! empty( $n['literal'] ) ) { $out[] = [ 'name' => (string) $n['literal'], 'org' => true ]; continue; }
				$name = trim( (string) ( $n['family'] ?? '' ) );
				if ( ! empty( $n['given'] ) ) $name .= ', ' . $n['given'];
				if ( $name !== '' ) $out[] = [ 'name' => $name, 'org' => false ];
			}
			if ( $out ) return $out;
		}
		if ( $role !== 'author' && $role !== 'editor' ) return [];
		$raw = trim( (string) ( $role === 'editor' ? ( $r->editor ?? '' ) : ( $r->author ?? '' ) ) );
		if ( $raw === '' ) return [];
		$out = [];
		foreach ( array_filter( array_map( 'trim', preg_split( '/\s*;\s*/', $raw ) ) ) as $part ) {
			$out[] = [ 'name' => $part, 'org' => $this->looks_like_organization( $part ) ];
		}
		return $out;
	}

	/** Surnames (or organization names) used in author-date citations and for sorting. */
	private function citation_surnames( stdClass $r ): array {
		$parts = $this->name_parts( $r, 'author' );
		if ( ! $parts ) $parts = $this->name_parts( $r, 'editor' );
		if ( ! $parts ) $parts = $this->media_lead_parts( $r );
		$out = [];
		foreach ( $parts as $p ) {
			$name = trim( $p['name'] );
			if ( $p['org'] ) { $out[] = $name; continue; }
			if ( strpos( $name, ',' ) !== false ) {
				$out[] = trim( strstr( $name, ',', true ) );
			} else {
				$bits  = preg_split( '/\s+/', $name );
				$out[] = (string) end( $bits );
			}
		}
		return array_values( array_filter( $out, 'strlen' ) );
	}

	private function source_year( stdClass $r ): string {
		foreach ( [ 'issued', 'year' ] as $k ) {
			if ( ! empty( $r->$k ) && preg_match( '/\d{4}/', (string) $r->$k, $m ) ) return $m[0];
		}
		return '';
	}

	private function is_standalone_work( string $type ): bool {
		return ! in_array( $type, [ 'journal-article', 'chapter', 'news', 'social', 'wiki', 'tv-episode', 'podcast-episode', 'music' ], true );
	}

	/* ------------- Film, TV, podcast, music and audiobook sources ------------- */

	/**
	 * A reference with no title is named by what identifies it: its address, DOI or ISBN,
	 * so styles that are built around the title don't print empty quotation marks.
	 */
	private function titled( stdClass $r ): stdClass {
		if ( trim( (string) ( $r->title ?? '' ) ) !== '' ) return $r;
		$c = clone $r;
		$url = trim( (string) ( $r->url ?? '' ) );
		if ( $url !== '' && preg_match( '#^https?://#i', $url ) ) {
			$c->title = rtrim( (string) preg_replace( '#^https?://(www\.)?#i', '', $url ), '/' );
		} elseif ( trim( (string) ( $r->doi ?? '' ) ) !== '' ) {
			$c->title = 'DOI ' . $this->clean_doi( (string) $r->doi );
		} elseif ( trim( (string) ( $r->isbn ?? '' ) ) !== '' ) {
			$c->title = 'ISBN ' . trim( (string) $r->isbn );
		} else {
			$c->title = __( 'Untitled', 'citation-reference-manager' );
		}
		return $c;
	}

	private function is_media_type( string $type ): bool {
		return in_array( $type, [ 'film', 'tv-episode', 'podcast-episode', 'music', 'audiobook' ], true );
	}

	/**
	 * The contributors who stand in for an author, by type, as [ role => name parts ]:
	 * film the director, TV the writer and director, podcast the host, music the performer
	 * (or composer). A producer stands in when none of those is given.
	 */
	private function media_lead_groups( stdClass $r, string $type = '' ): array {
		$type  = $type !== '' ? $type : (string) ( $r->source_type ?? '' );
		$order = [
			'film'            => [ [ 'director' ], [ 'producer' ] ],
			'tv-episode'      => [ [ 'writer', 'director' ], [ 'producer' ] ],
			'podcast-episode' => [ [ 'host' ], [ 'producer' ] ],
			'music'           => [ [ 'performer' ], [ 'composer' ], [ 'producer' ] ],
		];
		foreach ( $order[ $type ] ?? [] as $roles ) {
			$out = [];
			foreach ( $roles as $role ) {
				$parts = $this->name_parts( $r, $role );
				if ( $parts ) $out[ $role ] = $parts;
			}
			if ( $out ) return $out;
		}
		return [];
	}

	private function media_lead_parts( stdClass $r ): array {
		$out = [];
		foreach ( $this->media_lead_groups( $r ) as $parts ) {
			foreach ( $parts as $p ) {
				if ( ! in_array( $p, $out, true ) ) $out[] = $p;
			}
		}
		return $out;
	}

	private function role_word( string $role, int $count, bool $cap = false ): string {
		$words = [
			'director'  => [ 'director', 'directors' ],
			'producer'  => [ 'producer', 'producers' ],
			'performer' => [ 'performer', 'performers' ],
			'host'      => [ 'host', 'hosts' ],
			'narrator'  => [ 'narrator', 'narrators' ],
			'composer'  => [ 'composer', 'composers' ],
			'writer'    => [ 'writer', 'writers' ],
			'editor'    => [ 'editor', 'editors' ],
		];
		$w = $words[ $role ][ $count > 1 ? 1 : 0 ] ?? $role;
		return $cap ? ucfirst( $w ) : $w;
	}

	/** Season and episode as "Season 2, Episode 5" (or lower case for running text). */
	private function season_episode( stdClass $r, string $type, bool $lower = false ): string {
		$g     = static fn( $k ) => trim( (string) ( $r->$k ?? '' ) );
		$bits  = [];
		if ( $type === 'tv-episode' && $g( 'volume' ) !== '' ) $bits[] = ( $lower ? 'season ' : 'Season ' ) . esc_html( $g( 'volume' ) );
		if ( in_array( $type, [ 'tv-episode', 'podcast-episode' ], true ) && $g( 'number' ) !== '' ) $bits[] = ( $lower ? 'episode ' : 'Episode ' ) . esc_html( $g( 'number' ) );
		return implode( ', ', $bits );
	}

	/** The kind of recording a music entry is: its format if given, a song when it sits on an album, otherwise an album. */
	private function music_kind( stdClass $r ): string {
		$genre = trim( (string) ( $r->genre ?? '' ) );
		if ( $genre !== '' ) return $genre;
		return trim( (string) ( $r->journal ?? '' ) ) !== '' ? 'Song' : 'Album';
	}

	/**
	 * For the styles without their own media rules: the same reference laid out as the nearest
	 * existing type, with the lead contributors as authors and season and episode in the container.
	 * Film and audiobook read as books; episodes and songs as items in a dated series.
	 */
	private function media_proxy( stdClass $r, string $type ): array {
		$p = clone $r;
		if ( ! $this->name_parts( $r, 'author' ) ) {
			$lead = $this->media_lead_groups( $r, $type );
			if ( $lead ) {
				$list = json_decode( (string) ( $r->creators ?? '' ), true );
				$list = is_array( $list ) ? $list : [];
				foreach ( $lead as $role => $unused ) {
					foreach ( $list as $c ) {
						if ( is_array( $c ) && ( $c['role'] ?? '' ) === $role ) $list[] = [ 'role' => 'author' ] + $c;
					}
				}
				$p->creators = wp_json_encode( $list );
			}
		}
		if ( in_array( $type, [ 'tv-episode', 'podcast-episode' ], true ) ) {
			$p->journal = implode( ', ', array_filter( [ trim( (string) ( $r->journal ?? '' ) ), html_entity_decode( $this->season_episode( $r, $type, true ), ENT_QUOTES, 'UTF-8' ) ] ) );
			$p->volume  = '';
			$p->number  = '';
		}
		$as_book = in_array( $type, [ 'film', 'audiobook' ], true ) || ( $type === 'music' && trim( (string) ( $r->journal ?? '' ) ) === '' );
		return [ $p, $as_book ? 'book' : 'news' ];
	}

	/** The kind of media source, as the bracketed description after a title: Film, TV episode, Podcast episode, Song, Album, Audiobook. */
	private function media_kind( stdClass $r, string $type ): string {
		switch ( $type ) {
			case 'film':            return 'Film';
			case 'tv-episode':      return 'TV episode';
			case 'podcast-episode': return 'Podcast episode';
			case 'music':           return $this->music_kind( $r );
			default:
				$g = trim( (string) ( $r->genre ?? '' ) );
				return $g !== '' ? $g : 'Audiobook';
		}
	}

	/**
	 * Adds the bracketed kind of source straight after the title in an entry laid out as its
	 * nearest type, outside the italics or quotation marks: <em>Title</em> [Film], “Title” [TV episode].
	 */
	private function mark_media_kind( string $html, stdClass $r, string $type ): string {
		$t = esc_html( trim( (string) ( $r->title ?? '' ) ) );
		if ( $t === '' ) return $html;
		$tag = ' [' . esc_html( $this->media_kind( $r, $type ) ) . ']';
		$q   = preg_quote( $t, '#' );
		$patterns = [
			'#<em>' . $q . '</em>#'                         => '<em>' . $t . '</em>' . $tag,
			'#&ldquo;' . $q . '([.,]?)&rdquo;#'            => '&ldquo;' . $t . '&rdquo;' . $tag . '$1',
			'#&lsquo;' . $q . '([.,]?)&rsquo;#'            => '&lsquo;' . $t . '&rsquo;' . $tag . '$1',
			'#(?<=\. )' . $q . '(?=[.,\s])#'               => $t . $tag,
			'#^' . $q . '(?=[.,\s])#'                       => $t . $tag,
		];
		foreach ( $patterns as $re => $with ) {
			$with = str_replace( '\\', '\\\\', $with );
			$new  = preg_replace( $re, $with, $html, 1, $n );
			if ( $n ) return $new;
		}
		return $html;
	}

	/** The names a style puts first, after its substitutions for missing or repeated authors. */
	private function lead_names( stdClass $r, string $style ): array {
		$names = $this->citation_surnames( $r );
		$type  = (string) ( $r->source_type ?? 'webpage' );
		$pub   = trim( (string) ( $r->publisher ?? '' ) );
		$site  = trim( (string) ( $r->journal ?? '' ) );
		if ( $style === 'mla' && count( $names ) === 1 && strcasecmp( $names[0], $pub ) === 0 ) {
			$names = [];
		} elseif ( $style === 'mla' && in_array( $type, [ 'film', 'tv-episode' ], true ) && ! $this->name_parts( $r, 'author' ) && ! $this->name_parts( $r, 'editor' ) ) {
			$names = [];
		} elseif ( ! $names && $style === 'harvard' && in_array( $type, [ 'webpage', 'social', 'video' ], true ) && $site !== '' ) {
			$names = [ $site ];
		} elseif ( ! $names && in_array( $style, [ 'harvard', 'apa' ], true ) && in_array( $type, [ 'code', 'dataset', 'report', 'standard' ], true ) && $pub !== '' ) {
			$names = [ $pub ];
		}
		return $names;
	}

	private function sort_key( stdClass $r, string $style = '' ): string {
		$names = $this->lead_names( $r, $style );
		$lead  = $names ? implode( ' ', $names ) : preg_replace( '/^(the|a|an)\s+/i', '', trim( (string) ( $r->title ?? '' ) ) );
		$key   = function_exists( 'remove_accents' ) ? remove_accents( $lead ) : $lead;
		$year  = $this->source_year( $r );
		return strtolower( $key ) . "\x01" . ( $year !== '' ? $year : '9999' ) . "\x01" . strtolower( (string) ( $r->title ?? '' ) );
	}

	/**
	 * In-text citation for author-date styles, without the parentheses:
	 * APA "Klein et al., 2014", Harvard "Klein et al., 2014", Chicago "Klein et al. 2014", MLA "Klein et al.".
	 */
	private function author_date_marker( stdClass $r, string $style ): string {
		$names = array_map( 'esc_html', $this->lead_names( $r, $style ) );
		$n     = count( $names );

		if ( $n === 0 ) {
			$title = esc_html( trim( (string) ( $r->title ?? '' ) ) );
			$type   = (string) ( $r->source_type ?? 'webpage' );
			$quoted = $style === 'chicago-ad'
				? in_array( $type, [ 'journal-article', 'chapter', 'news', 'social', 'wiki', 'webpage', 'video', 'thesis', 'tv-episode', 'podcast-episode', 'music' ], true )
				: ! $this->is_standalone_work( $type );
			if ( ! $quoted ) {
				$who = '<em>' . $title . '</em>';
			} else {
				// APA and Harvard follow the title with a comma, which goes inside the quotation marks.
				$comma = in_array( $style, [ 'apa', 'harvard' ], true ) ? ',' : '';
				$year  = esc_html( $this->year_label( $r, $style === 'harvard' ? 'no date' : 'n.d.' ) );
				if ( $style === 'mla' ) return '&ldquo;' . $title . '&rdquo;';
				return '&ldquo;' . $title . $comma . '&rdquo; ' . $year;
			}
		} elseif ( $n === 1 ) {
			$who = $names[0];
		} elseif ( $n === 2 ) {
			$who = $names[0] . ( $style === 'apa' ? ' &amp; ' : ' and ' ) . $names[1];
		} elseif ( $n === 3 && $style === 'harvard' ) {
			$who = $names[0] . ', ' . $names[1] . ' and ' . $names[2];
		} elseif ( $n === 3 && $style === 'chicago-ad' ) {
			$who = $names[0] . ', ' . $names[1] . ', and ' . $names[2];
		} else {
			$who = $names[0] . ' et al.';
		}

		if ( $style === 'mla' ) {
			// Two or more cited works by the same author(s): add a short title so the reader can tell them apart.
			if ( $n > 0 && in_array( (string) ( $r->uuid ?? '' ), $this->post_mla_shared(), true ) ) {
				$short = esc_html( trim( (string) preg_replace( '/\s*[:?!].*$/su', '', trim( (string) ( $r->title ?? '' ) ) ) ) );
				$type   = (string) ( $r->source_type ?? 'webpage' );
				$quoted = in_array( $type, [ 'journal-article', 'chapter', 'news', 'social', 'wiki', 'video', 'tv-episode', 'podcast-episode', 'music' ], true )
					|| ( $type === 'webpage' && trim( (string) ( $r->journal ?? '' ) ) !== '' );
				$who   .= ', ' . ( $quoted ? '&ldquo;' . $short . '&rdquo;' : '<em>' . $short . '</em>' );
			}
			return $who;
		}

		$year = esc_html( $this->year_label( $r, $style === 'harvard' ? 'no date' : 'n.d.' ) );
		return $who . ( $style === 'chicago-ad' ? ' ' : ', ' ) . $year;
	}

	/**
	 * Joins citations placed side by side into one parenthetical:
	 * "(Klein et al., 2014)(Smith, 2020)" becomes "(Klein et al., 2014; Smith, 2020)".
	 * Each source keeps its own link.
	 */
	public function merge_author_date_cites( $content ) {
		if ( ! is_string( $content ) ) return $content;
		// A citation that isn't published takes the space before it along.
		if ( strpos( $content, '<!--ck-cite-hidden-->' ) !== false ) {
			$content = preg_replace( '/(?:<!--ck-cite-hidden-->)+/', '<!--ck-cite-hidden-->', $content );
			$content = preg_replace( '/(?:[ \t]|&nbsp;)*<!--ck-cite-hidden-->(?=[.,;:!?)\]]|\s|<\/|$)/', '', $content );
			$content = str_replace( '<!--ck-cite-hidden-->', '', $content );
		}
		if ( strpos( $content, 'ck-cite--author-date' ) !== false ) {
			$content = preg_replace(
				'#\)</span>[ \t]*<span class="ck-cite ck-cite--author-date"([^>]*)>\(#',
				'; </span><span class="ck-cite ck-cite--author-date"$1>',
				$content
			);
		}
		// AMA: superscript numbers side by side read as 1,2.
		if ( strpos( $content, 'ck-cite--sup' ) !== false ) {
			$content = preg_replace(
				'#</a></sup></span>(?=<span class="ck-cite ck-cite--sup")#',
				'</a>,</sup></span>',
				$content
			);
		}
		return $content;
	}

	/** Chicago shortened note for a source already cited in full: "Smith and Doe, “Source Management.”" */
	private function format_short_note( stdClass $r ): string {
		$r      = $this->titled( $r );
		$type   = (string) ( $r->source_type ?: 'webpage' );
		if ( $this->is_media_type( $type ) ) [ $r, $type ] = $this->media_proxy( $r, $type );
		$names  = array_map( 'esc_html', $this->citation_surnames( $r ) );
		$n      = count( $names );
		$who    = $n === 0 ? '' : ( $n === 1 ? $names[0] : ( $n === 2 ? $names[0] . ' and ' . $names[1] : ( $n === 3 ? $names[0] . ', ' . $names[1] . ', and ' . $names[2] : $names[0] . ' et al.' ) ) );
		$short  = trim( (string) preg_replace( '/\s*[:?!].*$/su', '', trim( (string) ( $r->title ?? '' ) ) ) );
		$words  = preg_split( '/\s+/u', $short );
		if ( count( $words ) > 4 ) {
			// Keep the key words: up to four, stopping before the first "for", "of", "in" and the like.
			if ( preg_match( '/^(a|an|the)$/i', $words[0] ) ) array_shift( $words );
			$keep = [];
			foreach ( array_slice( $words, 0, 4 ) as $i => $w ) {
				if ( $i > 0 && preg_match( '/^(a|an|the|of|for|in|on|to|and|or|with|from|by|at)$/i', $w ) ) break;
				$keep[] = $w;
			}
			$short = implode( ' ', $keep );
		}
		$short  = esc_html( $short );
		$quoted = in_array( $type, [ 'journal-article', 'chapter', 'news', 'social', 'wiki', 'webpage', 'video', 'thesis' ], true );
		if ( $quoted ) {
			return ( $who !== '' ? $who . ', ' : '' ) . '&ldquo;' . $short . '.&rdquo;';
		}
		return ( $who !== '' ? $who . ', ' : '' ) . '<em>' . $short . '</em>.';
	}

	private function apa_date( stdClass $r, string $type ): string {
		$dated = in_array( $type, [ 'webpage', 'news', 'social', 'video', 'wiki', 'tv-episode', 'podcast-episode' ], true );
		$raw   = trim( (string) ( $r->issued ?? '' ) );
		if ( $dated && preg_match( '/^(\d{4})-(\d{1,2})(?:-(\d{1,2}))?/', $raw, $m ) && (int) $m[2] >= 1 && (int) $m[2] <= 12 ) {
			return $this->year_label( $r, 'n.d.' ) . ', ' . $this->fmt_date( $this->dparts( $r, 'issued' ), 'chicago', false );
		}
		return $this->year_label( $r, 'n.d.' );
	}

	private function ordinal_edition( string $ed ): string {
		$ed = trim( $ed );
		if ( ! preg_match( '/^\d+$/', $ed ) ) return $ed;
		$n = (int) $ed;
		$suffix = ( $n % 100 >= 11 && $n % 100 <= 13 ) ? 'th' : ( [ 'th', 'st', 'nd', 'rd' ][ $n % 10 ] ?? 'th' );
		return $n . $suffix;
	}

	/**
	 * APA 7th edition reference entry.
	 */
	private function fmt_apa( stdClass $r, string $type ): string {
		if ( $this->is_media_type( $type ) ) return $this->fmt_apa_media( $r, $type );
		$g         = static fn( $k ) => trim( (string) ( $r->$k ?? '' ) );
		$title_raw = $g( 'title' );
		$title     = esc_html( $title_raw );
		$journal   = $g( 'journal' );
		$publisher = $g( 'publisher' );
		$version   = $g( 'version' );
		if ( $version !== '' && stripos( $title_raw, $version ) !== false ) $version = '';

		$paren   = '';
		$bracket = '';
		switch ( $type ) {
			case 'book':
			case 'chapter':
				if ( $g( 'edition' ) !== '' ) $paren = '(' . esc_html( $this->ordinal_edition( $g( 'edition' ) ) ) . ' ed.)';
				break;
			case 'report':
			case 'standard':
				if ( $g( 'number' ) !== '' ) $paren = '(' . ( $type === 'report' && preg_match( '/^[\d.\-]+$/', $g( 'number' ) ) ? 'Report No. ' : '' ) . esc_html( $g( 'number' ) ) . ')';
				break;
			case 'dataset':
				if ( $version !== '' ) $paren = '(Version ' . esc_html( $version ) . ')';
				$bracket = '[Data set]';
				break;
			case 'code':
				if ( $version !== '' ) $paren = '(Version ' . esc_html( $version ) . ')';
				$bracket = '[Computer software]';
				break;
			case 'video':
				$bracket = '[Video]';
				break;
			case 'thesis':
				$bracket = '[' . esc_html( $g( 'genre' ) !== '' ? $g( 'genre' ) : 'Thesis' ) . ( $publisher !== '' ? ', ' . esc_html( $publisher ) : '' ) . ']';
				$publisher = '';
				break;
		}
		if ( $type === 'chapter' && $g( 'pages' ) !== '' ) $paren = '';

		$title_el = ( $this->is_standalone_work( $type ) ? '<em>' . $title . '</em>' : $title )
		          . ( $paren !== '' ? ' ' . $paren : '' )
		          . ( $bracket !== '' ? ' ' . $bracket : '' );

		$who = $this->nm_list( $this->name_parts( $r, 'author' ), 'apa' );
		if ( $who === '' && $publisher !== '' && in_array( $type, [ 'code', 'dataset', 'report', 'standard' ], true ) && ! $this->name_parts( $r, 'editor' ) ) {
			$who = esc_html( $publisher );
		}
		if ( $who === '' && $type !== 'chapter' ) {
			$eds = $this->name_parts( $r, 'editor' );
			if ( $eds ) {
				$who = $this->nm_list( $eds, 'apa' ) . ' (' . ( count( $eds ) > 1 ? 'Eds.' : 'Ed.' ) . ')';
			}
		}
		$who_plain = html_entity_decode( wp_strip_all_tags( $who ), ENT_QUOTES, 'UTF-8' );
		$same_as_author = static fn( $name ) => $name !== '' && strcasecmp( rtrim( $name, '.' ), rtrim( $who_plain, '.' ) ) === 0;

		$date  = '(' . esc_html( $this->apa_date( $r, $type ) ) . ')';
		$parts = $who !== '' ? [ $who, $date, $title_el ] : [ $title_el, $date ];

		switch ( $type ) {
			case 'journal-article':
				if ( $journal !== '' ) {
					$src = '<em>' . esc_html( $journal );
					if ( $g( 'volume' ) !== '' ) $src .= ', ' . esc_html( $g( 'volume' ) );
					$src .= '</em>';
					if ( $g( 'issue' ) !== '' ) $src .= '(' . esc_html( $g( 'issue' ) ) . ')';
					if ( $g( 'pages' ) !== '' ) $src .= ', ' . esc_html( $g( 'pages' ) );
					$parts[] = $src;
				}
				break;
			case 'chapter':
				$in  = 'In ';
				$eds = $this->name_parts( $r, 'editor' );
				if ( $eds ) $in .= $this->nm_list( $eds, 'apa-in' ) . ' (' . ( count( $eds ) > 1 ? 'Eds.' : 'Ed.' ) . '), ';
				$in .= $journal !== '' ? '<em>' . esc_html( $journal ) . '</em>' : '';
				$pp  = [];
				if ( $g( 'edition' ) !== '' ) $pp[] = esc_html( $this->ordinal_edition( $g( 'edition' ) ) ) . ' ed.';
				if ( $g( 'pages' ) !== '' )   $pp[] = 'pp. ' . esc_html( $g( 'pages' ) );
				if ( $pp ) $in .= ' (' . implode( ', ', $pp ) . ')';
				if ( trim( $in ) !== 'In' ) $parts[] = rtrim( $in, ', ' );
				if ( $publisher !== '' ) $parts[] = esc_html( $publisher );
				break;
			case 'news':
				if ( $journal !== '' ) $parts[] = '<em>' . esc_html( $journal ) . '</em>';
				break;
			case 'wiki':
				if ( $journal !== '' ) $parts[] = 'In <em>' . esc_html( $journal ) . '</em>';
				break;
			case 'webpage':
			case 'social':
			case 'video':
				if ( $journal !== '' && ! $same_as_author( $journal ) ) $parts[] = esc_html( $journal );
				break;
			case 'code':
				$by = $publisher !== '' ? $publisher : $journal;
				if ( $by !== '' && ! $same_as_author( $by ) ) $parts[] = esc_html( $by );
				break;
			default:
				if ( $publisher !== '' && ! $same_as_author( $publisher ) ) $parts[] = esc_html( $publisher );
		}

		$out = $this->sentences( $parts );
		$url = $this->doi_or_url( $this->src( $r ) );
		return $url !== '' ? $out . ' ' . $url : $out;
	}

	/* ------------------------------------------------------------------
	 * Shared pieces for the formal styles (MLA, Chicago, Harvard, IEEE,
	 * Vancouver, AMA). Every value is escaped here, once.
	 * ------------------------------------------------------------------ */

	private array $year_suffix  = [];
	private array $suffix_cache = [];
	private ?string $mla_prev_names = null;

	/** Sources in the current post whose MLA author names are shared with another cited source. */
	private function post_mla_shared(): array {
		global $post, $wpdb;
		if ( ! $post ) return [];
		$key = 'mla|' . (int) $post->ID . '|' . md5( (string) $post->post_content );
		if ( isset( $this->suffix_cache[ $key ] ) ) return $this->suffix_cache[ $key ];

		$t      = $wpdb->prefix . self::TABLE;
		$groups = [];
		$ids = $this->extract_ids( (string) $post->post_content );
		$this->prime_refs( $ids );
		foreach ( $ids as $u ) {
			$r = $this->ref_row( (string) $u );
			if ( ! $r ) continue;
			$names = $this->lead_names( $r, 'mla' );
			if ( $names ) $groups[ strtolower( implode( '|', $names ) ) ][] = $u;
		}
		$shared = [];
		foreach ( $groups as $members ) {
			if ( count( $members ) > 1 ) $shared = array_merge( $shared, $members );
		}
		return $this->suffix_cache[ $key ] = $shared;
	}

	/** [family, given] from "Family, Given" or "Given Family". */
	private function nm_split( string $name ): array {
		$name = trim( $name );
		if ( strpos( $name, ',' ) !== false ) {
			$bits = array_map( 'trim', explode( ',', $name, 2 ) );
			return [ $bits[0], $bits[1] ?? '' ];
		}
		$bits = preg_split( '/\s+/', $name );
		if ( count( $bits ) < 2 ) return [ $name, '' ];
		$family = array_pop( $bits );
		return [ $family, implode( ' ', $bits ) ];
	}

	private function nm_initials( string $given, string $join, bool $dots ): string {
		$out = [];
		foreach ( preg_split( '/\s+/', trim( $given ) ) as $word ) {
			if ( $word === '' ) continue;
			$ini = [];
			foreach ( explode( '-', $word ) as $piece ) {
				$piece = trim( $piece, '.' );
				if ( $piece === '' ) continue;
				$ini[] = $this->initial_of( $piece ) . ( $dots ? '.' : '' );
			}
			$out[] = implode( $dots ? '-' : '', $ini );
		}
		return implode( $join, $out );
	}

	private function nm_format( array $p, string $form ): string {
		if ( ! empty( $p['org'] ) ) return trim( $p['name'] );
		[ $family, $given ] = $this->nm_split( $p['name'] );
		switch ( $form ) {
			case 'inverted':
				return $given !== '' ? $family . ', ' . $given : $family;
			case 'harvard':
				$i = $this->nm_initials( $given, '', true );
				return $i !== '' ? $family . ', ' . $i : $family;
			case 'ieee':
				return trim( $this->nm_initials( $given, ' ', true ) . ' ' . $family );
			case 'apa':
				$i = $this->nm_initials( $given, ' ', true );
				return $i !== '' ? $family . ', ' . $i : $family;
			case 'vancouver':
				return trim( $family . ' ' . $this->nm_initials( $given, '', false ) );
			case 'natural':
			default:
				return trim( $given . ' ' . $family );
		}
	}

	/** A style's list of names, escaped. */
	private function nm_list( array $parts, string $style ): string {
		$n = count( $parts );
		if ( $n === 0 ) return '';
		$f = function ( $p, $form ) { return esc_html( $this->nm_format( $p, $form ) ); };
		$and = static function ( array $l, string $before_last ) {
			if ( count( $l ) === 1 ) return $l[0];
			$last = array_pop( $l );
			return implode( ', ', $l ) . $before_last . $last;
		};

		switch ( $style ) {
			case 'apa':
				$l = array_map( function ( $p ) use ( $f ) { return $f( $p, 'apa' ); }, $parts );
				if ( $n > 20 ) return implode( ', ', array_slice( $l, 0, 19 ) ) . ', . . . ' . end( $l );
				return $and( $l, ', &amp; ' );
			case 'apa-in':
				$l = array_map( function ( $p ) use ( $f ) { return $f( $p, 'ieee' ); }, $parts );
				if ( $n === 2 ) return $l[0] . ' &amp; ' . $l[1];
				return $and( $l, ', &amp; ' );
			case 'web-native':
				return implode( ', ', array_map( function ( $p ) use ( $f ) { return $f( $p, 'natural' ); }, $parts ) );
			case 'mla':
				if ( $n === 1 ) return $f( $parts[0], 'inverted' );
				if ( $n === 2 ) return $f( $parts[0], 'inverted' ) . ', and ' . $f( $parts[1], 'natural' );
				return $f( $parts[0], 'inverted' ) . ', et al.';
			case 'chicago':
				$use = $n > 10 ? array_slice( $parts, 0, 7 ) : $parts;
				$l   = [];
				foreach ( $use as $i => $p ) $l[] = $f( $p, $i === 0 ? 'inverted' : 'natural' );
				if ( $n > 10 ) return implode( ', ', $l ) . ', et al.';
				return $and( $l, ', and ' );
			case 'harvard':
				$l = array_map( function ( $p ) use ( $f ) { return $f( $p, 'harvard' ); }, $parts );
				if ( $n >= 4 ) return $l[0] . ' et al.';
				return $and( $l, ' and ' );
			case 'ieee':
				$l = array_map( function ( $p ) use ( $f ) { return $f( $p, 'ieee' ); }, $parts );
				if ( $n > 6 ) return $l[0] . ' et al.';
				if ( $n === 2 ) return $l[0] . ' and ' . $l[1];
				return $and( $l, ', and ' );
			case 'vancouver':
			case 'ama':
				$l = array_map( function ( $p ) use ( $f ) { return $f( $p, 'vancouver' ); }, $parts );
				if ( $n > 6 ) return implode( ', ', array_slice( $l, 0, $style === 'ama' ? 3 : 6 ) ) . ', et al';
				return implode( ', ', $l );
			case 'nature':
				$l = array_map( function ( $p ) use ( $f ) { return $f( $p, 'apa' ); }, $parts );
				if ( $n > 5 ) return $l[0] . ' et al.';
				return $and( $l, ' &amp; ' );
			case 'note':
				$l = array_map( function ( $p ) use ( $f ) { return $f( $p, 'natural' ); }, $parts );
				if ( $n > 3 ) return $l[0] . ' et al.';
				if ( $n === 2 ) return $l[0] . ' and ' . $l[1];
				return $and( $l, ', and ' );
			case 'natural':
			default:
				$l = array_map( function ( $p ) use ( $f ) { return $f( $p, 'natural' ); }, $parts );
				if ( $n === 2 ) return $l[0] . ' and ' . $l[1];
				return $and( $l, ', and ' );
		}
	}

	/** Everything a formatter needs from a reference row, escaped. */
	private function src( stdClass $r ): array {
		$g       = static fn( $k ) => trim( (string) ( $r->$k ?? '' ) );
		$version = $g( 'version' );
		if ( $version !== '' && stripos( $g( 'title' ), $version ) !== false ) $version = '';

		$doi = $this->clean_doi( $g( 'doi' ) );
		$url = $g( 'url' );
		if ( ! preg_match( '#^https?://#i', $url ) ) $url = '';

		return [
			'title'   => esc_html( $g( 'title' ) ),
			'cont'    => esc_html( $g( 'journal' ) ),
			'abbr'    => esc_html( $g( 'journal_abbrev' ) !== '' ? $g( 'journal_abbrev' ) : $g( 'journal' ) ),
			'vol'     => esc_html( $g( 'volume' ) ),
			'iss'     => esc_html( $g( 'issue' ) ),
			'pages'   => esc_html( $g( 'pages' ) ),
			'pub'     => esc_html( $g( 'publisher' ) ),
			'place'   => esc_html( $g( 'place' ) ),
			'ed'      => esc_html( $g( 'edition' ) !== '' ? $this->ordinal_edition( $g( 'edition' ) ) : '' ),
			'num'     => esc_html( $g( 'number' ) ),
			'genre'   => esc_html( $g( 'genre' ) ),
			'ver'     => esc_html( $version ),
			'doi'     => (string) $doi,
			'url'     => $url,
			'authors' => $this->name_parts( $r, 'author' ),
			'editors' => $this->name_parts( $r, 'editor' ),
			'd'       => $this->dparts( $r, 'issued' ),
			'acc'     => $this->dparts( $r, 'accessed' ),
			'y'       => $this->year_label( $r, '' ),
		];
	}

	/** ['y' => int, 'm' => int, 'd' => int] — zero for parts that aren't known. */
	private function dparts( stdClass $r, string $field ): array {
		$raw = trim( (string) ( $r->$field ?? '' ) );
		if ( $raw === '' && $field === 'issued' ) $raw = trim( (string) ( $r->year ?? '' ) );
		$out = [ 'y' => 0, 'm' => 0, 'd' => 0 ];
		if ( preg_match( '/^(\d{4})(?:-(\d{1,2})(?:-(\d{1,2}))?)?/', $raw, $m ) ) {
			$out['y'] = (int) $m[1];
			$mo = isset( $m[2] ) ? (int) $m[2] : 0;
			if ( $mo >= 1 && $mo <= 12 ) {
				$out['m'] = $mo;
				$d = isset( $m[3] ) ? (int) $m[3] : 0;
				if ( $d >= 1 && checkdate( $mo, $d, $out['y'] ) ) $out['d'] = $d;
			}
		} elseif ( preg_match( '/\b(\d{4})\b/', $raw, $m ) ) {
			$out['y'] = (int) $m[1];
		}
		return $out;
	}

	/**
	 * A date in the form a style uses. Forms: mla "15 Jan. 2024", chicago "January 15, 2024",
	 * harvard "15 January 2024", ieee "Jan. 15, 2024", vancouver "2024 Jan 15".
	 */
	private function fmt_date( array $d, string $form, bool $with_year = true ): string {
		if ( ! $d['y'] ) return '';
		$full = [ 1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' ];
		$mla  = [ 1 => 'Jan.', 'Feb.', 'Mar.', 'Apr.', 'May', 'June', 'July', 'Aug.', 'Sept.', 'Oct.', 'Nov.', 'Dec.' ];
		$ieee = [ 1 => 'Jan.', 'Feb.', 'Mar.', 'Apr.', 'May', 'Jun.', 'Jul.', 'Aug.', 'Sep.', 'Oct.', 'Nov.', 'Dec.' ];
		$nlm  = [ 1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' ];
		$y = $with_year ? (string) $d['y'] : '';
		$m = $d['m'];
		$day = $d['d'];
		switch ( $form ) {
			case 'mla':
				if ( ! $m ) return $y;
				return trim( ( $day ? $day . ' ' : '' ) . $mla[ $m ] . ' ' . $y );
			case 'harvard':
				if ( ! $m ) return $y;
				return trim( ( $day ? $day . ' ' : '' ) . $full[ $m ] . ' ' . $y );
			case 'ieee':
				if ( ! $m ) return $y;
				return trim( $ieee[ $m ] . ( $day ? ' ' . $day . ( $y !== '' ? ',' : '' ) : '' ) . ' ' . $y );
			case 'vancouver':
				return trim( $y . ( $m ? ' ' . $nlm[ $m ] . ( $day ? ' ' . $day : '' ) : '' ) );
			case 'chicago':
			default:
				if ( ! $m ) return $y;
				return trim( $full[ $m ] . ( $day ? ' ' . $day . ( $y !== '' ? ',' : '' ) : '' ) . ' ' . $y );
		}
	}

	/** Year with any 2020a/2020b letter; $nd when there's no year. */
	private function year_label( stdClass $r, string $nd = 'n.d.' ): string {
		$y   = $this->source_year( $r );
		$suf = $this->year_suffix[ (string) ( $r->uuid ?? '' ) ] ?? '';
		if ( $y === '' ) return $nd === '' ? '' : ( $suf !== '' ? $nd . '-' . $suf : $nd );
		return $y . $suf;
	}

	/**
	 * Letters for works by the same authors in the same year (Smith 2020a, 2020b),
	 * worked out over every source cited in the current post.
	 */
	private function post_suffixes(): array {
		global $post, $wpdb;
		if ( ! $post ) return [];
		$key = (int) $post->ID . '|' . md5( (string) $post->post_content );
		if ( isset( $this->suffix_cache[ $key ] ) ) return $this->suffix_cache[ $key ];

		$t      = $wpdb->prefix . self::TABLE;
		$groups = [];
		$ids = $this->extract_ids( (string) $post->post_content );
		$this->prime_refs( $ids );
		foreach ( $ids as $u ) {
			$r = $this->ref_row( (string) $u );
			if ( ! $r ) continue;
			$names = $this->citation_surnames( $r );
			if ( ! $names ) continue;
			$k = strtolower( implode( '|', $names ) ) . '#' . ( $this->source_year( $r ) ?: 'nd' );
			$groups[ $k ][ $u ] = strtolower( (string) ( $r->title ?? '' ) );
		}
		$map = [];
		foreach ( $groups as $members ) {
			if ( count( $members ) < 2 ) continue;
			asort( $members );
			$i = 0;
			foreach ( array_keys( $members ) as $u ) $map[ $u ] = chr( 97 + $i++ );
		}
		return $this->suffix_cache[ $key ] = $map;
	}

	private function link_html( string $url, string $display = '' ): string {
		if ( $url === '' ) return '';
		return '<a class="ck-reference__url" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">'
		     . esc_html( $display !== '' ? $display : $url ) . '</a>';
	}

	private function doi_or_url( array $s, bool $mla = false ): string {
		if ( $s['doi'] !== '' ) return $this->link_html( 'https://doi.org/' . $s['doi'] );
		if ( $s['url'] !== '' ) return $this->link_html( $s['url'], $mla ? preg_replace( '#^https?://#i', '', $s['url'] ) : '' );
		return '';
	}

	private function url_or_doi( array $s ): string {
		if ( $s['url'] !== '' ) return $this->link_html( $s['url'] );
		if ( $s['doi'] !== '' ) return $this->link_html( 'https://doi.org/' . $s['doi'] );
		return '';
	}

	private function ends_terminal( string $html ): bool {
		$plain = rtrim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
		return (bool) preg_match( '/[.?!][”"’]*$/u', $plain );
	}

	/** Joins parts as sentences, adding a period where one is missing (and after the last part unless $final is false). */
	private function sentences( array $parts, bool $final = true ): string {
		$parts = array_values( array_filter( array_map( static fn( $p ) => trim( (string) $p ), $parts ), 'strlen' ) );
		$out   = '';
		foreach ( $parts as $i => $p ) {
			$last = $i === count( $parts ) - 1;
			$out .= ( $out !== '' ? ' ' : '' ) . $p . ( ( $last && ! $final ) || $this->ends_terminal( $p ) ? '' : '.' );
		}
		return $out;
	}

	/** A DOI without any "https://doi.org/" or "doi:" prefix, or '' if it isn't one. */
	private function clean_doi( string $doi ): string {
		$doi = preg_replace( '#^(?:https?://)?(?:dx\.)?doi\.org/#i', '', trim( $doi ) );
		$doi = preg_replace( '#^doi:\s*#i', '', (string) $doi );
		return preg_match( '#^10\.\d{4,9}/\S+$#', (string) $doi ) ? (string) $doi : '';
	}

	/** “Title.” / “Title,” with the punctuation inside the quotes unless the title already ends in ? or !. */
	private function quoted( string $title, string $punct ): string {
		$plain = html_entity_decode( $title, ENT_QUOTES, 'UTF-8' );
		$end   = preg_match( '/[.?!]$/u', $plain ) ? '' : $punct;
		return '&ldquo;' . $title . $end . '&rdquo;';
	}

	private function single_org_matches( array $parts, string $name ): bool {
		return count( $parts ) === 1 && ! empty( $parts[0]['org'] ) && $name !== ''
			&& strcasecmp( esc_html( trim( $parts[0]['name'] ) ), $name ) === 0;
	}

	/* ------------------------------ MLA 9 ------------------------------ */

	private function fmt_mla( stdClass $r, string $type ): string {
		if ( $this->is_media_type( $type ) ) return $this->fmt_mla_media( $r, $type );
		$s     = $this->src( $r );
		$parts = [];

		// A run of works by the same author(s) repeats the names only on the first entry; later ones use "---".
		$names = '';
		$role  = '';
		if ( $s['authors'] && ! $this->single_org_matches( $s['authors'], $s['pub'] ) ) {
			$names = $this->nm_list( $s['authors'], 'mla' );
		} elseif ( ! $s['authors'] && $s['editors'] && $type !== 'chapter' ) {
			$names = $this->nm_list( $s['editors'], 'mla' );
			$role  = count( $s['editors'] ) > 1 ? ', editors' : ', editor';
		}
		if ( $names !== '' ) {
			$repeat = $this->mla_prev_names !== null && $names === $this->mla_prev_names;
			$parts[] = ( $repeat ? '---' : $names ) . $role;
		}
		$this->mla_prev_names = $names !== '' ? $names : null;

		$quoted = in_array( $type, [ 'journal-article', 'chapter', 'news', 'social', 'wiki', 'video' ], true )
			|| ( $type === 'webpage' && $s['cont'] !== '' );
		$parts[] = $quoted ? $this->quoted( $s['title'], '.' ) : '<em>' . $s['title'] . '</em>';

		if ( $type === 'thesis' ) {
			$parts[] = $this->fmt_date( $s['d'], 'mla' );
			$parts[] = implode( ', ', array_filter( [ $s['pub'], $s['genre'] !== '' ? $s['genre'] : 'Thesis' ] ) );
			$parts[] = $this->doi_or_url( $s, true );
			return $this->sentences( $parts );
		}

		$c = [];
		if ( $type === 'chapter' ) {
			if ( $s['cont'] !== '' ) $c[] = '<em>' . $s['cont'] . '</em>';
			if ( $s['editors'] )     $c[] = 'edited by ' . $this->nm_list( $s['editors'], 'natural' );
		} elseif ( $s['cont'] !== '' && in_array( $type, [ 'journal-article', 'news', 'social', 'wiki', 'video', 'webpage', 'code' ], true ) ) {
			$c[] = '<em>' . $s['cont'] . '</em>';
		}
		if ( $s['ed'] !== '' && in_array( $type, [ 'book', 'chapter' ], true ) ) $c[] = $s['ed'] . ' ed.';
		if ( $s['ver'] !== '' && in_array( $type, [ 'code', 'dataset' ], true ) ) $c[] = 'version ' . $s['ver'];
		if ( $s['vol'] !== '' ) $c[] = 'vol. ' . $s['vol'];
		if ( $s['iss'] !== '' ) $c[] = 'no. ' . $s['iss'];
		if ( $s['num'] !== '' && in_array( $type, [ 'report', 'standard', 'social' ], true ) ) $c[] = 'no. ' . $s['num'];
		if ( $s['pub'] !== '' && ! in_array( $type, [ 'journal-article', 'news' ], true ) && strcasecmp( $s['pub'], $s['cont'] ) !== 0 ) {
			$c[] = $s['pub'];
		}
		$date = $this->fmt_date( $s['d'], 'mla' );
		if ( $date !== '' ) $c[] = $date;
		if ( $s['pages'] !== '' ) $c[] = ( preg_match( '/[-–]/u', html_entity_decode( $s['pages'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ? 'pp. ' : 'p. ' ) . $s['pages'];
		$loc = $this->doi_or_url( $s, true );
		if ( $loc !== '' ) $c[] = $loc;
		$parts[] = implode( ', ', $c );

		if ( $date === '' && $s['acc']['y'] && $loc !== '' ) {
			$parts[] = 'Accessed ' . $this->fmt_date( $s['acc'], 'mla' );
		}
		return $this->sentences( $parts );
	}

	/* ---------------------- Chicago 17 (both systems) ---------------------- */

	private function fmt_chicago_ad( stdClass $r, string $type ): string {
		return $this->fmt_chicago( $r, $type, true );
	}

	private function fmt_chicago_nb( stdClass $r, string $type ): string {
		return $this->fmt_chicago( $r, $type, false );
	}

	private function fmt_chicago( stdClass $r, string $type, bool $ad ): string {
		$s     = $this->src( $r );
		$parts = [];
		$year  = $s['y'] !== '' ? $s['y'] : ( $ad ? 'n.d.' : '' );

		$who = '';
		if ( $s['authors'] ) {
			$who = $this->nm_list( $s['authors'], 'chicago' );
		} elseif ( $s['editors'] && $type !== 'chapter' ) {
			$who = $this->nm_list( $s['editors'], 'chicago' ) . ( count( $s['editors'] ) > 1 ? ', eds.' : ', ed.' );
		}

		$quoted   = in_array( $type, [ 'journal-article', 'chapter', 'news', 'social', 'wiki', 'webpage', 'video', 'thesis' ], true );
		$title_el = $quoted ? $this->quoted( $s['title'], '.' ) : '<em>' . $s['title'] . '</em>';

		if ( $who !== '' ) {
			$parts[] = $who;
			if ( $ad ) $parts[] = $year;
			$parts[] = $title_el;
		} else {
			$parts[] = $title_el;
			if ( $ad ) $parts[] = $year;
		}

		$month_day = $this->fmt_date( $s['d'], 'chicago', ! $ad );
		if ( $ad && $s['d']['m'] === 0 ) $month_day = '';
		$pub_line = static function ( $place, $pub, $tail ) {
			$p = $place !== '' && $pub !== '' ? $place . ': ' . $pub : ( $pub !== '' ? $pub : $place );
			return implode( ', ', array_filter( [ $p, $tail ] ) );
		};

		switch ( $type ) {
			case 'journal-article':
				$src = $s['cont'] !== '' ? '<em>' . $s['cont'] . '</em>' : '';
				if ( $s['vol'] !== '' ) $src .= ' ' . $s['vol'];
				if ( $ad ) {
					if ( $s['iss'] !== '' ) $src .= ' (' . $s['iss'] . ')';
				} else {
					if ( $s['iss'] !== '' ) $src .= ', no. ' . $s['iss'];
					if ( $year !== '' )     $src .= ' (' . $year . ')';
				}
				if ( $s['pages'] !== '' ) $src .= ': ' . $s['pages'];
				$parts[] = trim( $src );
				break;
			case 'chapter':
				$in = 'In ' . ( $s['cont'] !== '' ? '<em>' . $s['cont'] . '</em>' : '' );
				if ( $s['editors'] )      $in .= ', edited by ' . $this->nm_list( $s['editors'], 'natural' );
				if ( $s['pages'] !== '' ) $in .= ', ' . $s['pages'];
				$parts[] = $in;
				if ( $s['ed'] !== '' ) $parts[] = $s['ed'] . ' ed';
				$parts[] = $pub_line( $s['place'], $s['pub'], $ad ? '' : $year );
				break;
			case 'news':
				$parts[] = implode( ', ', array_filter( [ $s['cont'] !== '' ? '<em>' . $s['cont'] . '</em>' : '', $month_day ] ) );
				break;
			case 'webpage':
			case 'social':
			case 'wiki':
			case 'video':
				$site = $s['cont'];
				if ( $type === 'video' ) $site = $site !== '' ? $site . ' video' : 'Video';
				$parts[] = implode( ', ', array_filter( [ $site, $month_day ] ) );
				if ( $s['d']['y'] === 0 && $s['acc']['y'] ) $parts[] = 'Accessed ' . $this->fmt_date( $s['acc'], 'chicago' );
				break;
			case 'thesis':
				$parts[] = implode( ', ', array_filter( [ $s['genre'] !== '' ? $s['genre'] : 'Thesis', $s['pub'], $ad ? '' : $year ] ) );
				break;
			default:
				if ( $s['ed'] !== '' )  $parts[] = $s['ed'] . ' ed';
				if ( $s['ver'] !== '' ) $parts[] = 'Version ' . $s['ver'];
				if ( $s['num'] !== '' && in_array( $type, [ 'report', 'standard' ], true ) ) $parts[] = $s['num'];
				$by = $s['pub'] !== '' ? $s['pub'] : ( $type === 'code' ? $s['cont'] : '' );
				$parts[] = $pub_line( $s['place'], $by, $ad ? '' : $year );
		}

		$parts[] = $this->doi_or_url( $s );
		return $this->sentences( $parts );
	}

	/* ------------------- Harvard (Cite Them Right) ------------------- */

	private function fmt_harvard( stdClass $r, string $type ): string {
		$s    = $this->src( $r );
		$year = '(' . ( $s['y'] !== '' ? $s['y'] : 'no date' ) . ')';

		$who = '';
		if ( $s['authors'] ) {
			$who = $this->nm_list( $s['authors'], 'harvard' );
		} elseif ( $s['editors'] && $type !== 'chapter' ) {
			$who = $this->nm_list( $s['editors'], 'harvard' ) . ( count( $s['editors'] ) > 1 ? ' (eds.)' : ' (ed.)' );
		} elseif ( in_array( $type, [ 'webpage', 'social', 'video' ], true ) && $s['cont'] !== '' ) {
			$who = $s['cont'];
		} elseif ( in_array( $type, [ 'code', 'dataset', 'report', 'standard' ], true ) && $s['pub'] !== '' ) {
			$who = $s['pub'];
			$s['authors'] = [ [ 'name' => html_entity_decode( $s['pub'], ENT_QUOTES, 'UTF-8' ), 'org' => true ] ];
		}

		$quoted   = in_array( $type, [ 'journal-article', 'chapter', 'news', 'social', 'wiki' ], true );
		$title_el = $quoted ? '&lsquo;' . $s['title'] . '&rsquo;' : '<em>' . $s['title'] . '</em>';
		$desc     = '';
		switch ( $type ) {
			case 'video':   $desc = ' [Video]'; break;
			case 'dataset': $desc = ( $s['ver'] !== '' ? ' (Version ' . $s['ver'] . ')' : '' ) . ' [Dataset]'; break;
			case 'code':    $desc = ( $s['ver'] !== '' ? ' (Version ' . $s['ver'] . ')' : '' ) . ' [Computer program]'; break;
		}
		$head = $who !== '' ? $who . ' ' . $year . ' ' . $title_el . $desc : $title_el . $desc . ' ' . $year;

		$pub_line = static function ( $place, $pub ) {
			return $place !== '' && $pub !== '' ? $place . ': ' . $pub : ( $pub !== '' ? $pub : $place );
		};
		$parts = [];
		switch ( $type ) {
			case 'journal-article':
				$src = $s['cont'] !== '' ? ', <em>' . $s['cont'] . '</em>' : '';
				if ( $s['vol'] !== '' ) $src .= ', ' . $s['vol'];
				if ( $s['iss'] !== '' ) $src .= '(' . $s['iss'] . ')';
				if ( $s['pages'] !== '' ) $src .= ( preg_match( '/[-–]/u', html_entity_decode( $s['pages'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ? ', pp. ' : ', p. ' ) . $s['pages'];
				$parts[] = $head . $src;
				break;
			case 'chapter':
				$in = $head . ', in ';
				if ( $s['editors'] ) $in .= $this->nm_list( $s['editors'], 'harvard' ) . ( count( $s['editors'] ) > 1 ? ' (eds.) ' : ' (ed.) ' );
				$in .= $s['cont'] !== '' ? '<em>' . $s['cont'] . '</em>' : '';
				$parts[] = $in;
				if ( $s['ed'] !== '' ) $parts[] = $s['ed'] . ' edn';
				$parts[] = implode( ', ', array_filter( [ $pub_line( $s['place'], $s['pub'] ), $s['pages'] !== '' ? 'pp. ' . $s['pages'] : '' ] ) );
				break;
			case 'news':
				$parts[] = $head . implode( ', ', array_merge( [ '' ], array_filter( [
					$s['cont'] !== '' ? '<em>' . $s['cont'] . '</em>' : '',
					$this->fmt_date( $s['d'], 'harvard', false ),
					$s['pages'] !== '' ? 'p. ' . $s['pages'] : '',
				] ) ) );
				break;
			case 'social':
				$parts[] = $head . ( $s['cont'] !== '' ? ' [' . $s['cont'] . ']' : '' ) . ( $s['d']['m'] ? ' ' . $this->fmt_date( $s['d'], 'harvard', false ) : '' );
				break;
			case 'wiki':
				$parts[] = $head;
				if ( $s['cont'] !== '' ) $parts[] = '<em>' . $s['cont'] . '</em>';
				break;
			case 'webpage':
			case 'video':
				$parts[] = $head;
				break;
			case 'thesis':
				$parts[] = $head;
				$parts[] = $s['genre'] !== '' ? $s['genre'] : 'Thesis';
				$parts[] = $s['pub'];
				break;
			default:
				$parts[] = $head;
				if ( $s['ed'] !== '' ) $parts[] = $s['ed'] . ' edn';
				if ( $s['num'] !== '' && in_array( $type, [ 'report', 'standard' ], true ) ) $parts[] = $s['num'];
				$by = $s['pub'] !== '' ? $s['pub'] : ( $type === 'code' ? $s['cont'] : '' );
				if ( ! $this->single_org_matches( $s['authors'], $by ) ) $parts[] = $pub_line( $s['place'], $by );
		}

		$out = $this->sentences( $parts );
		if ( $s['doi'] !== '' ) {
			$out .= ' Available at: ' . $this->link_html( 'https://doi.org/' . $s['doi'] ) . '.';
		} elseif ( $s['url'] !== '' ) {
			$out .= ' Available at: ' . $this->link_html( $s['url'] );
			$out .= $s['acc']['y'] ? ' (Accessed: ' . $this->fmt_date( $s['acc'], 'harvard' ) . ').' : '.';
		}
		return $out;
	}

	/* ------------------------------ IEEE ------------------------------ */

	private function fmt_ieee( stdClass $r, string $type ): string {
		$s   = $this->src( $r );
		$who = '';
		if ( $s['authors'] ) {
			$who = $this->nm_list( $s['authors'], 'ieee' );
		} elseif ( $s['editors'] && $type !== 'chapter' ) {
			$who = $this->nm_list( $s['editors'], 'ieee' ) . ( count( $s['editors'] ) > 1 ? ', Eds.' : ', Ed.' );
		}

		$italic = in_array( $type, [ 'book', 'standard', 'code' ], true );
		$t_el   = $italic ? '<em>' . $s['title'] . '</em>' : $this->quoted( $s['title'], ',' );
		$date   = $this->fmt_date( $s['d'], 'ieee' );
		$year   = $s['d']['y'] ? (string) $s['d']['y'] : '';
		$pub    = static fn( $place, $p ) => $place !== '' && $p !== '' ? $place . ': ' . $p : ( $p !== '' ? $p : $place );

		$rest   = [];
		$online = '';
		switch ( $type ) {
			case 'journal-article':
				if ( $s['abbr'] !== '' )  $rest[] = '<em>' . $s['abbr'] . '</em>';
				if ( $s['vol'] !== '' )   $rest[] = 'vol. ' . $s['vol'];
				if ( $s['iss'] !== '' )   $rest[] = 'no. ' . $s['iss'];
				if ( $s['pages'] !== '' ) $rest[] = ( preg_match( '/[-–]/u', html_entity_decode( $s['pages'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ? 'pp. ' : 'p. ' ) . $s['pages'];
				if ( $date !== '' )       $rest[] = $s['d']['m'] ? $this->fmt_date( [ 'y' => $s['d']['y'], 'm' => $s['d']['m'], 'd' => 0 ], 'ieee' ) : $year;
				if ( $s['doi'] !== '' )   $rest[] = 'doi: ' . $this->link_html( 'https://doi.org/' . $s['doi'], $s['doi'] );
				elseif ( $s['url'] !== '' ) $online = '[Online]. Available: ' . $this->link_html( $s['url'] );
				break;
			case 'book':
				$b = [];
				if ( $s['ed'] !== '' ) $b[] = $s['ed'] . ' ed';
				$line = $pub( $s['place'], $s['pub'] );
				$tail = implode( ', ', array_filter( [ $line, $year ] ) );
				$out  = ( $who !== '' ? $who . ', ' : '' ) . $t_el . ( $b ? ', ' . implode( ', ', $b ) . '.' : '' ) . ( $tail !== '' ? ( $b ? ' ' : '. ' ) . $tail : '' );
				$out  = $this->sentences( [ $out ] );
				$loc  = $this->doi_or_url( $s );
				return $loc !== '' ? $out . ' [Online]. Available: ' . $loc : $out;
			case 'chapter':
				$in = 'in ' . ( $s['cont'] !== '' ? '<em>' . $s['cont'] . '</em>' : '' );
				if ( $s['ed'] !== '' ) $in .= ', ' . $s['ed'] . ' ed.';
				if ( $s['editors'] ) $in .= ', ' . $this->nm_list( $s['editors'], 'ieee' ) . ( count( $s['editors'] ) > 1 ? ', Eds.' : ', Ed.' );
				$tail = implode( ', ', array_filter( [ $pub( $s['place'], $s['pub'] ), $year, $s['pages'] !== '' ? 'pp. ' . $s['pages'] : '' ] ) );
				$out  = $this->sentences( [ ( $who !== '' ? $who . ', ' : '' ) . $t_el . ' ' . $in, $tail ] );
				$loc  = $this->doi_or_url( $s );
				return $loc !== '' ? $out . ' [Online]. Available: ' . $loc : $out;
			case 'report':
				$rest = array_filter( [ $s['pub'], $s['place'], $s['num'] !== '' ? 'Rep. ' . $s['num'] : '', $date ] );
				break;
			case 'thesis':
				$rest = array_filter( [ $s['genre'] !== '' ? $s['genre'] : 'Thesis', $s['pub'], $s['place'], $year ] );
				break;
			case 'standard':
				$rest = array_filter( [ $s['num'], $year ] );
				break;
			case 'news':
				$rest = array_filter( [ $s['cont'] !== '' ? '<em>' . $s['cont'] . '</em>' : '', $date ] );
				break;
			case 'code':
				$rest = array_filter( [ $s['ver'] !== '' ? 'ver. ' . $s['ver'] : '', $s['pub'] !== '' ? $s['pub'] : $s['cont'], $year ] );
				break;
			case 'dataset':
				$rest = array_filter( [ $s['ver'] !== '' ? 'ver. ' . $s['ver'] : '', $s['pub'], $year ] );
				break;
			default:
				$rest = array_filter( [ $s['cont'], $date ] );
		}

		if ( $type !== 'journal-article' ) {
			$loc = $this->doi_or_url( $s );
			if ( $loc !== '' ) {
				$acc    = $s['acc']['y'] ? 'Accessed: ' . $this->fmt_date( $s['acc'], 'ieee' ) . '. ' : '';
				$label  = $type === 'video' ? '[Online Video]' : '[Online]';
				$online = $acc . $label . '. Available: ' . $loc;
			}
		}

		$head = $who !== '' ? $who . ', ' : '';
		if ( ! $italic && ! $rest ) $t_el = $this->quoted( $s['title'], '.' );
		if ( $italic ) {
			$body = $head . $t_el . ( $rest ? ', ' . implode( ', ', $rest ) : '' );
		} else {
			$body = $head . $t_el . ( $rest ? ' ' . implode( ', ', $rest ) : '' );
		}
		$body = $this->sentences( [ $body ] );
		return $online !== '' ? $body . ' ' . $online : $body;
	}

	/* ------------------- Vancouver (Citing Medicine) ------------------- */

	private function fmt_vancouver( stdClass $r, string $type ): string {
		$s     = $this->src( $r );
		$parts = [];
		if ( $s['authors'] ) {
			$parts[] = $this->nm_list( $s['authors'], 'vancouver' );
		} elseif ( $s['editors'] && $type !== 'chapter' ) {
			$parts[] = $this->nm_list( $s['editors'], 'vancouver' ) . ( count( $s['editors'] ) > 1 ? ', editors' : ', editor' );
		}

		$online = $s['url'] !== '' || $s['doi'] !== '';
		$medium = [
			'video'   => 'video on the Internet',
			'dataset' => 'dataset on the Internet',
			'code'    => 'computer program on the Internet',
		];
		$cited  = $s['acc']['y'] ? ' [cited ' . $this->fmt_date( $s['acc'], 'vancouver' ) . ']' : '';
		$date   = $this->fmt_date( $s['d'], 'vancouver' );
		$where  = static fn( $place, $pub ) => $place !== '' && $pub !== '' ? $place . ': ' . $pub : ( $pub !== '' ? $pub : $place );

		switch ( $type ) {
			case 'journal-article':
				$parts[] = $s['title'];
				if ( $s['abbr'] !== '' ) $parts[] = $s['abbr'];
				$loc = $date;
				if ( $s['vol'] !== '' )   $loc .= ';' . $s['vol'];
				if ( $s['iss'] !== '' )   $loc .= '(' . $s['iss'] . ')';
				if ( $s['pages'] !== '' ) $loc .= ':' . $s['pages'];
				$parts[] = $loc;
				break;
			case 'book':
				$parts[] = $s['title'];
				if ( $s['ed'] !== '' ) $parts[] = $s['ed'] . ' ed';
				$parts[] = implode( '; ', array_filter( [ $where( $s['place'], $s['pub'] ), $s['d']['y'] ? (string) $s['d']['y'] : '' ] ) );
				break;
			case 'chapter':
				$parts[] = $s['title'];
				$in = 'In: ' . ( $s['editors'] ? $this->nm_list( $s['editors'], 'vancouver' ) . ( count( $s['editors'] ) > 1 ? ', editors. ' : ', editor. ' ) : '' ) . $s['cont'];
				$parts[] = $in;
				if ( $s['ed'] !== '' ) $parts[] = $s['ed'] . ' ed';
				$parts[] = implode( '; ', array_filter( [ $where( $s['place'], $s['pub'] ), $s['d']['y'] ? (string) $s['d']['y'] : '' ] ) );
				if ( $s['pages'] !== '' ) $parts[] = 'p. ' . $s['pages'];
				break;
			case 'thesis':
				$parts[] = $s['title'] . ' [' . ( $s['genre'] !== '' ? $s['genre'] : 'thesis' ) . ']';
				$parts[] = implode( '; ', array_filter( [ $where( $s['place'], $s['pub'] ), $s['d']['y'] ? (string) $s['d']['y'] : '' ] ) );
				break;
			default:
				$label = $online ? ' [' . ( $medium[ $type ] ?? 'Internet' ) . ']' : '';
				$parts[] = $s['title'] . $label;
				if ( $s['ver'] !== '' ) $parts[] = 'Version ' . $s['ver'];
				$web  = in_array( $type, [ 'webpage', 'news', 'social', 'wiki', 'video' ], true );
				$by   = $web ? ( $s['cont'] !== '' ? $s['cont'] : $s['pub'] ) : ( $s['pub'] !== '' ? $s['pub'] : $s['cont'] );
				$when = $date !== '' ? $date . ( $online ? $cited : '' ) : ( $online && $cited !== '' ? '[date unknown; ' . ltrim( substr( $cited, 2 ) ) : '' );
				$parts[] = implode( '; ', array_filter( [ $where( $s['place'], $by ), $when ] ) );
				if ( $s['num'] !== '' && in_array( $type, [ 'report', 'standard' ], true ) ) $parts[] = ( $type === 'report' ? 'Report No.: ' : '' ) . $s['num'];
		}

		$out = $this->sentences( $parts );
		if ( $s['doi'] !== '' ) {
			$out .= ' doi:' . $this->link_html( 'https://doi.org/' . $s['doi'], $s['doi'] );
		} elseif ( $s['url'] !== '' ) {
			$out .= ' Available from: ' . $this->link_html( $s['url'] );
		}
		return $out;
	}

	/* ------------------------------ AMA 11 ------------------------------ */

	private function fmt_ama( stdClass $r, string $type ): string {
		$s     = $this->src( $r );
		$parts = [];
		if ( $s['authors'] ) {
			$parts[] = $this->nm_list( $s['authors'], 'ama' );
		} elseif ( $s['editors'] && $type !== 'chapter' ) {
			$parts[] = $this->nm_list( $s['editors'], 'ama' ) . ( count( $s['editors'] ) > 1 ? ', eds' : ', ed' );
		}
		$year = $s['d']['y'] ? (string) $s['d']['y'] : '';
		$full = $this->fmt_date( $s['d'], 'chicago' );

		switch ( $type ) {
			case 'journal-article':
				$parts[] = $s['title'];
				if ( $s['abbr'] !== '' ) $parts[] = '<em>' . $s['abbr'] . '</em>';
				$loc = $year;
				if ( $s['vol'] !== '' )   $loc .= ';' . $s['vol'];
				if ( $s['iss'] !== '' )   $loc .= '(' . $s['iss'] . ')';
				if ( $s['pages'] !== '' ) $loc .= ':' . $s['pages'];
				$parts[] = $loc;
				break;
			case 'chapter':
				$parts[] = $s['title'];
				$parts[] = 'In: ' . ( $s['editors'] ? $this->nm_list( $s['editors'], 'ama' ) . ( count( $s['editors'] ) > 1 ? ', eds. ' : ', ed. ' ) : '' ) . ( $s['cont'] !== '' ? '<em>' . $s['cont'] . '</em>' : '' );
				if ( $s['ed'] !== '' ) $parts[] = $s['ed'] . ' ed';
				$parts[] = implode( '; ', array_filter( [ $s['pub'], $year . ( $s['pages'] !== '' ? ':' . $s['pages'] : '' ) ] ) );
				break;
			case 'webpage':
			case 'social':
			case 'wiki':
			case 'video':
			case 'news':
				$parts[] = $s['title'];
				if ( $s['cont'] !== '' ) $parts[] = $type === 'news' ? '<em>' . $s['cont'] . '</em>' : $s['cont'];
				if ( $full !== '' ) $parts[] = 'Published ' . $full;
				break;
			case 'thesis':
				$parts[] = '<em>' . $s['title'] . '</em>';
				$parts[] = $s['genre'] !== '' ? $s['genre'] : 'Thesis';
				$parts[] = implode( '; ', array_filter( [ $s['pub'], $year ] ) );
				break;
			default:
				$parts[] = '<em>' . $s['title'] . '</em>';
				if ( $s['ed'] !== '' )  $parts[] = $s['ed'] . ' ed';
				if ( $s['ver'] !== '' ) $parts[] = 'Version ' . $s['ver'];
				if ( $s['num'] !== '' && in_array( $type, [ 'report', 'standard' ], true ) ) $parts[] = $s['num'];
				$by = $s['pub'] !== '' ? $s['pub'] : ( $type === 'code' ? $s['cont'] : '' );
				$parts[] = implode( '; ', array_filter( [ $by, $year ] ) );
		}

		if ( $s['doi'] !== '' ) {
			return $this->sentences( $parts ) . ' doi:' . $this->link_html( 'https://doi.org/' . $s['doi'], $s['doi'] );
		}
		if ( $s['url'] !== '' ) {
			if ( $s['acc']['y'] ) $parts[] = 'Accessed ' . $this->fmt_date( $s['acc'], 'chicago' );
			return $this->sentences( $parts ) . ' ' . $this->link_html( $s['url'] );
		}
		return $this->sentences( $parts );
	}

	/* ------------------------------ Nature ------------------------------ */

	private function fmt_nature( stdClass $r, string $type ): string {
		$s     = $this->src( $r );
		$parts = [];
		$lead  = '';
		if ( $s['authors'] ) {
			$parts[] = $this->nm_list( $s['authors'], 'nature' );
		} elseif ( $s['editors'] && $type !== 'chapter' ) {
			// "Smith, J. (ed.) Title …" — no period after the editor note.
			$lead = $this->nm_list( $s['editors'], 'nature' ) . ( count( $s['editors'] ) > 1 ? ' (eds) ' : ' (ed.) ' );
		}
		$year = $s['d']['y'] ? (string) $s['d']['y'] : 'n.d.';
		$link = $this->doi_or_url( $s );
		$facts = static function ( array $bits, string $year ) {
			$bits = array_filter( $bits, 'strlen' );
			$bits[] = $year;
			return '(' . implode( ', ', $bits ) . ')';
		};

		switch ( $type ) {
			case 'journal-article':
				$parts[] = $s['title'];
				$src = $s['abbr'] !== '' ? '<em>' . $s['abbr'] . '</em>' : '';
				if ( $s['vol'] !== '' )   $src .= ' <b>' . $s['vol'] . '</b>';
				if ( $s['pages'] !== '' ) $src .= ( $s['vol'] !== '' ? ', ' : ' ' ) . $s['pages'];
				$src = trim( $src ) . ' (' . $year . ')';
				$out = $lead . $this->sentences( $parts ) . ' ' . $src . '.';
				return $link !== '' ? $out . ' ' . $link : $out;
			case 'book':
			case 'report':
			case 'standard':
				$t = '<em>' . $s['title'] . '</em>';
				if ( $s['ed'] !== '' ) $t .= ' ' . $s['ed'] . ' edn';
				$by = $s['pub'];
				$t .= ' ' . $facts( [ $s['num'] !== '' && $type !== 'book' ? $s['num'] : '', $by ], $year );
				$parts[] = $t;
				break;
			case 'chapter':
				$in = 'in ' . ( $s['cont'] !== '' ? '<em>' . $s['cont'] . '</em>' : '' );
				if ( $s['editors'] ) $in .= ' (' . ( count( $s['editors'] ) > 1 ? 'eds ' : 'ed. ' ) . $this->nm_list( $s['editors'], 'nature' ) . ')';
				if ( $s['pages'] !== '' ) $in .= ' ' . $s['pages'];
				$in .= ' ' . $facts( [ $s['pub'] ], $year );
				$out = trim( ( $parts ? $parts[0] . ' ' : '' ) . $in ) . '.';
				return $link !== '' ? $out . ' ' . $link : $out;
			case 'thesis':
				$parts[] = $s['title'];
				$parts[] = implode( ', ', array_filter( [ $s['genre'] !== '' ? $s['genre'] : 'Thesis', $s['pub'] ] ) ) . ' (' . $year . ')';
				break;
			default:
				// Web pages, news, video, social posts, datasets, software: Title. Site URL (year).
				$parts[] = $s['title'] . ( $s['ver'] !== '' ? ', version ' . $s['ver'] : '' );
				$where = in_array( $type, [ 'dataset', 'code' ], true ) ? ( $s['pub'] !== '' ? $s['pub'] : $s['cont'] ) : ( $s['cont'] !== '' ? $s['cont'] : $s['pub'] );
				$tail  = trim( implode( ' ', array_filter( [ $where, $link ] ) ) . ' (' . $year . ')' );
				return $lead . $this->sentences( $parts ) . ' ' . $tail . '.';
		}

		$out = $lead . $this->sentences( $parts );
		return $link !== '' ? $out . ' ' . $link : $out;
	}

	/* ------------------- Chicago notes (footnote form) ------------------- */

	private function format_note_entry( stdClass $r ): string {
		$r     = $this->titled( $r );
		$type  = $r->source_type ?: 'webpage';
		if ( $this->is_media_type( $type ) ) {
			[ $p, $as ] = $this->media_proxy( $r, $type );
			return $this->mark_media_kind( $this->format_note_entry_as( $p, $as ), $r, $type );
		}
		return $this->format_note_entry_as( $r, $type );
	}

	private function format_note_entry_as( stdClass $r, string $type ): string {
		$s     = $this->src( $r );
		$who   = $s['authors'] ? $this->nm_list( $s['authors'], 'note' ) : ( $s['editors'] && $type !== 'chapter' ? $this->nm_list( $s['editors'], 'note' ) . ', ' . ( count( $s['editors'] ) > 1 ? 'eds.' : 'ed.' ) : '' );
		$year  = $s['d']['y'] ? (string) $s['d']['y'] : '';
		$date  = $this->fmt_date( $s['d'], 'chicago' );
		$facts = static function ( $place, $pub, $yr ) {
			$p = $place !== '' && $pub !== '' ? $place . ': ' . $pub : ( $pub !== '' ? $pub : $place );
			$b = implode( ', ', array_filter( [ $p, $yr ] ) );
			return $b !== '' ? '(' . $b . ')' : '';
		};
		$quoted = in_array( $type, [ 'journal-article', 'chapter', 'news', 'social', 'wiki', 'webpage', 'video', 'thesis' ], true );
		$t_el   = $quoted ? $this->quoted( $s['title'], ',' ) : '<em>' . $s['title'] . '</em>';

		$seg = [];
		if ( $who !== '' ) $seg[] = $who;
		switch ( $type ) {
			case 'journal-article':
				$src = $s['cont'] !== '' ? '<em>' . $s['cont'] . '</em>' : '';
				if ( $s['vol'] !== '' ) $src .= ' ' . $s['vol'];
				if ( $s['iss'] !== '' ) $src .= ', no. ' . $s['iss'];
				if ( $year !== '' )     $src .= ' (' . $year . ')';
				if ( $s['pages'] !== '' ) $src .= ': ' . $s['pages'];
				$body = $t_el . ' ' . trim( $src );
				break;
			case 'chapter':
				$body = $t_el . ' in ' . ( $s['cont'] !== '' ? '<em>' . $s['cont'] . '</em>' : '' );
				if ( $s['editors'] ) $body .= ', ed. ' . $this->nm_list( $s['editors'], 'note' );
				$f = $facts( $s['place'], $s['pub'], $year );
				if ( $f !== '' ) $body .= ' ' . $f;
				if ( $s['pages'] !== '' ) $body .= ', ' . $s['pages'];
				break;
			case 'news':
			case 'webpage':
			case 'social':
			case 'wiki':
			case 'video':
				$site = $type === 'news' && $s['cont'] !== '' ? '<em>' . $s['cont'] . '</em>' : $s['cont'];
				if ( $type === 'video' ) $site = $site !== '' ? $site . ' video' : 'video';
				$body = $t_el . ' ' . implode( ', ', array_filter( [ $site, $date ] ) );
				break;
			case 'thesis':
				$body = $t_el . ' ' . implode( ', ', array_filter( [ $s['genre'] !== '' ? $s['genre'] : 'thesis', $s['pub'], $year ] ) );
				break;
			default:
				$body = $t_el;
				if ( $s['ed'] !== '' )  $body .= ', ' . $s['ed'] . ' ed.';
				if ( $s['ver'] !== '' ) $body .= ', version ' . $s['ver'];
				$by = $s['pub'] !== '' ? $s['pub'] : ( $type === 'code' ? $s['cont'] : '' );
				$f  = $facts( $s['place'], $by, $year );
				if ( $f !== '' ) $body .= ' ' . $f;
		}
		$seg[] = rtrim( $body, ' ,' );
		$loc   = $this->doi_or_url( $s );
		if ( $loc !== '' ) $seg[] = $loc;

		$out = '';
		foreach ( $seg as $piece ) {
			if ( $out !== '' ) {
				$prev = html_entity_decode( wp_strip_all_tags( $out ), ENT_QUOTES, 'UTF-8' );
				$out .= preg_match( '/,”$/u', $prev ) ? ' ' : ', ';
			}
			$out .= $piece;
		}
		$plain = html_entity_decode( wp_strip_all_tags( $out ), ENT_QUOTES, 'UTF-8' );
		if ( preg_match( '/,”$/u', $plain ) ) {
			$out = preg_replace( '/,&rdquo;$/', '.&rdquo;', $out );
		}
		return $this->ends_terminal( $out ) ? $out : $out . '.';
	}

	/**
	 * Web-Native: Title. URL. Authors. Platform or publisher. Published: date. Accessed: date.
	 * Fields with no value are left out together with their labels.
	 */
	private function fmt_web_native( stdClass $r, string $type ): string {
		$s = $this->src( $r );

		// Creators, in the order web-native.csl gives them: authors, editors (a chapter's editors
		// go with its book instead), then every other recorded role, each labelled.
		$group = function ( array $parts, string $role ): string {
			if ( ! $parts ) return '';
			$names = $this->nm_list( $parts, 'web-native' );
			if ( $role === 'author' ) return $names;
			// The style always writes "(composer)", even for several.
			$word = $role === 'composer' ? 'composer' : $this->role_word( $role, count( $parts ) );
			return $names . ' (' . $word . ')';
		};
		$creators = [ $group( $s['authors'], 'author' ) ];
		if ( $type !== 'chapter' ) $creators[] = $group( $s['editors'], 'editor' );
		foreach ( [ 'director', 'writer', 'producer', 'performer', 'host', 'composer', 'narrator' ] as $role ) {
			$creators[] = $group( $this->name_parts( $r, $role ), $role );
		}
		$creators = implode( ', ', array_filter( $creators, 'strlen' ) );

		// Platform or publisher. An organization that is both author and publisher is named once,
		// and a version already in the title isn't repeated.
		$pub = $this->single_org_matches( $s['authors'], $s['pub'] ) ? '' : $s['pub'];
		$cont = $s['cont'];
		switch ( $type ) {
			case 'tv-episode':
			case 'podcast-episode':
				$platform = implode( ', ', array_filter( [
					$cont,
					$s['vol'] !== '' ? 'Season ' . $s['vol'] : '',
					$s['num'] !== '' ? 'Episode ' . $s['num'] : '',
					$pub,
				] ) );
				break;
			case 'code':
			case 'dataset':
				$platform = implode( ', ', array_filter( [ $pub, $s['ver'] !== '' ? 'Version ' . $s['ver'] : '' ] ) );
				break;
			case 'music':
				$platform = implode( ', ', array_filter( [ $cont, $pub ] ) );
				break;
			case 'chapter':
				$platform = implode( ', ', array_filter( [ $cont, $group( $s['editors'], 'editor' ), $pub ] ) );
				break;
			case 'webpage':
			case 'ai':
			case 'journal-article':
			case 'news':
				$platform = $cont !== '' ? $cont : $pub;
				break;
			default:
				$platform = $pub !== '' ? $pub : $cont;
		}

		$published = $this->fmt_date( $s['d'], 'chicago' );
		$accessed  = $this->fmt_date( $s['acc'], 'chicago' );

		return $this->sentences( [
			$s['title'],
			$this->url_or_doi( $s ),
			$creators,
			$platform,
			$published !== '' ? 'Published: ' . $published : '',
			$accessed !== '' ? 'Accessed: ' . $accessed : '',
		], false );
	}

	/** One APA contributor group: "Nolan, C. (Director)", "Coen, J., &amp; Coen, E. (Directors)". */
	private function apa_role_group( array $parts, string $role, bool $label = true, string $form = 'apa' ): string {
		$list = $this->nm_list( $parts, $form );
		if ( ! $label ) return $list;
		return $list . ' (' . $this->role_word( $role, count( $parts ), true ) . ')';
	}

	private function apa_join_groups( array $groups ): string {
		$n = count( $groups );
		if ( $n <= 1 ) return (string) ( $groups[0] ?? '' );
		if ( $n === 2 ) return $groups[0] . ', &amp; ' . $groups[1];
		$last = array_pop( $groups );
		return implode( ', ', $groups ) . ', &amp; ' . $last;
	}

	/**
	 * APA 7 for film, TV episodes, podcast episodes, music and audiobooks:
	 *   Nolan, C. (Director). (2023). <em>Oppenheimer</em> [Film]. Universal Pictures.
	 *   Writer, W. (Writer), &amp; Director, D. (Director). (2019, May 5). Title (Season 2, Episode 5) [TV series episode]. In P. Producer (Producer), <em>Series</em>. Network.
	 *   Host, H. (Host). (2025, March 12). Title (No. 7) [Audio podcast episode]. In <em>Podcast</em>. Publisher. URL
	 *   Artist, A. (2020). Title [Song]. On <em>Album</em>. Label.
	 *   Author, A. (2018). <em>Title</em> (N. Narrator, Narr.) [Audiobook]. Publisher.
	 */
	private function fmt_apa_media( stdClass $r, string $type ): string {
		$g     = static fn( $k ) => trim( (string) ( $r->$k ?? '' ) );
		$title = esc_html( $g( 'title' ) );
		$cont  = $g( 'journal' );
		$pub   = $g( 'publisher' );

		// Creators: an author when there is one, otherwise the contributors APA credits for the type.
		$authors = $this->name_parts( $r, 'author' );
		if ( $authors ) {
			$who = $this->nm_list( $authors, 'apa' );
		} else {
			$groups = [];
			$label  = $type !== 'music';
			foreach ( $this->media_lead_groups( $r, $type ) as $role => $parts ) {
				$groups[] = $this->apa_role_group( $parts, $role, $label || $role === 'producer' );
			}
			$who = $this->apa_join_groups( $groups );
		}
		$who_plain = html_entity_decode( wp_strip_all_tags( $who ), ENT_QUOTES, 'UTF-8' );

		$paren = [];
		switch ( $type ) {
			case 'film':
				$title_el = '<em>' . $title . '</em>';
				$bracket  = '[Film]';
				break;
			case 'tv-episode':
				$title_el = $title;
				$se       = $this->season_episode( $r, $type );
				if ( $se !== '' ) $paren[] = $se;
				$bracket  = '[TV series episode]';
				break;
			case 'podcast-episode':
				$title_el = $title;
				if ( $g( 'number' ) !== '' ) $paren[] = 'No. ' . esc_html( $g( 'number' ) );
				$bracket  = '[Audio podcast episode]';
				break;
			case 'music':
				$kind     = $this->music_kind( $r );
				$title_el = $cont !== '' ? $title : '<em>' . $title . '</em>';
				// A recording credited to its author (a composer, say) names the performer in the bracket.
				$performers = $authors ? $this->name_parts( $r, 'performer' ) : [];
				$bracket    = '[' . esc_html( $kind ) . ( $performers ? ' recorded by ' . $this->nm_list( $performers, 'note' ) : '' ) . ']';
				break;
			default: // audiobook
				$title_el = '<em>' . $title . '</em>';
				if ( $g( 'edition' ) !== '' ) $paren[] = esc_html( $this->ordinal_edition( $g( 'edition' ) ) ) . ' ed.';
				$narr = $this->name_parts( $r, 'narrator' );
				if ( $narr ) $paren[] = $this->nm_list( $narr, 'apa-in' ) . ', Narr.';
				$bracket = '[' . esc_html( $g( 'genre' ) !== '' ? $g( 'genre' ) : 'Audiobook' ) . ']';
		}
		if ( $paren ) $title_el .= ' (' . implode( '; ', $paren ) . ')';
		$title_el .= ' ' . $bracket;

		$date  = '(' . esc_html( $this->apa_date( $r, $type ) ) . ')';
		$parts = $who !== '' ? [ $who, $date, $title_el ] : [ $title_el, $date ];

		if ( $type === 'tv-episode' && $cont !== '' ) {
			$in    = 'In ';
			$prods = ( $who !== '' && isset( $this->media_lead_groups( $r, $type )['producer'] ) ) ? [] : $this->name_parts( $r, 'producer' );
			if ( $prods ) $in .= $this->apa_role_group( $prods, 'producer', true, 'apa-in' ) . ', ';
			$parts[] = $in . '<em>' . esc_html( $cont ) . '</em>';
		} elseif ( $type === 'podcast-episode' && $cont !== '' ) {
			$parts[] = 'In <em>' . esc_html( $cont ) . '</em>';
		} elseif ( $type === 'music' && $cont !== '' ) {
			$parts[] = 'On <em>' . esc_html( $cont ) . '</em>';
		}
		if ( $pub !== '' && strcasecmp( rtrim( $pub, '.' ), rtrim( $who_plain, '.' ) ) !== 0 ) $parts[] = esc_html( $pub );

		$out = $this->sentences( $parts );
		$url = $this->doi_or_url( $this->src( $r ) );
		return $url !== '' ? $out . ' ' . $url : $out;
	}

	/**
	 * MLA 9 for film, TV episodes, podcast episodes, music and audiobooks:
	 *   <em>Oppenheimer</em>. Directed by Christopher Nolan, Universal Pictures, 2023.
	 *   “Title.” <em>Series</em>, directed by D. Director, season 2, episode 5, Network, 25 Apr. 2023.
	 *   Rivera, Alexandra, host. “Title.” <em>Podcast</em>, episode 7, Publisher, 12 Mar. 2025, URL.
	 *   Artist. “Song.” <em>Album</em>, Label, 2020.
	 *   Author. <em>Title</em>. Narrated by N. Narrator, audiobook ed., Publisher, 2018.
	 */
	private function fmt_mla_media( stdClass $r, string $type ): string {
		$s     = $this->src( $r );
		$parts = [];

		// Who comes first: the author, or the host of a podcast, or the performer of a recording.
		$lead_role = '';
		$lead      = $s['authors'];
		if ( ! $lead && $type === 'podcast-episode' ) { $lead = $this->name_parts( $r, 'host' ); $lead_role = 'host'; }
		if ( ! $lead && $type === 'music' ) {
			$lead = $this->name_parts( $r, 'performer' );
			if ( ! $lead ) { $lead = $this->name_parts( $r, 'composer' ); $lead_role = $lead ? 'composer' : ''; }
		}
		$names = $lead ? $this->nm_list( $lead, 'mla' ) . ( $lead_role !== '' ? ', ' . $this->role_word( $lead_role, count( $lead ) ) : '' ) : '';
		if ( $names !== '' ) {
			$repeat  = $this->mla_prev_names !== null && $names === $this->mla_prev_names;
			$parts[] = $repeat ? '---' : $names;
		}
		$this->mla_prev_names = $names !== '' ? $names : null;

		$in_container = in_array( $type, [ 'tv-episode', 'podcast-episode' ], true ) || ( $type === 'music' && $s['cont'] !== '' );
		$parts[] = $in_container ? $this->quoted( $s['title'], '.' ) : '<em>' . $s['title'] . '</em>';

		$c = [];
		if ( $in_container && $s['cont'] !== '' ) $c[] = '<em>' . $s['cont'] . '</em>';
		$by = [];
		$credit = [
			'film'            => [ 'director' => 'directed by', 'writer' => 'written by' ],
			'tv-episode'      => [ 'writer' => 'written by', 'director' => 'directed by' ],
			'podcast-episode' => $lead_role === 'host' ? [] : [ 'host' => 'hosted by' ],
			'music'           => $s['authors'] || $lead_role === 'composer' ? [ 'performer' => 'performed by' ] : [],
			'audiobook'       => [ 'narrator' => 'narrated by' ],
		];
		foreach ( $credit[ $type ] as $role => $phrase ) {
			$p = $this->name_parts( $r, $role );
			if ( $p ) $by[] = $phrase . ' ' . $this->nm_list( $p, 'natural' );
		}
		if ( $by ) {
			// With nothing before it in the container, the first credit starts a sentence.
			if ( ! $c ) $by[0] = ucfirst( $by[0] );
			$c[] = implode( ', ', $by );
		}
		if ( $type === 'audiobook' ) {
			// One version element: "audiobook ed.", or "2nd audiobook ed."
			$c[] = ( $s['ed'] !== '' ? $s['ed'] . ' ' : '' ) . ( $s['genre'] !== '' ? strtolower( $s['genre'] ) : 'audiobook' ) . ' ed.';
			if ( ! $by && count( $c ) === 1 ) $c[0] = ucfirst( $c[0] );
		}
		$se = $this->season_episode( $r, $type, true );
		if ( $se !== '' ) $c[] = $se;
		if ( $s['pub'] !== '' && strcasecmp( $s['pub'], $s['cont'] ) !== 0 && ! $this->single_org_matches( $s['authors'], $s['pub'] ) ) {
			$c[] = $s['pub'];
		}
		$date = $this->fmt_date( $s['d'], 'mla' );
		if ( $date !== '' ) $c[] = $date;
		$loc = $this->doi_or_url( $s, true );
		if ( $loc !== '' ) $c[] = $loc;
		if ( $c ) {
			if ( ! $in_container || $s['cont'] === '' ) $c[0] = ucfirst( $c[0] );
			$parts[] = implode( ', ', $c );
		}

		if ( $date === '' && $s['acc']['y'] && $loc !== '' ) {
			$parts[] = 'Accessed ' . $this->fmt_date( $s['acc'], 'mla' );
		}
		return $this->sentences( $parts );
	}
}
