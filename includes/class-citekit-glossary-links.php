<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CiteKit_Glossary_Links {
	const ALWAYS_SKIP = [ 'script', 'style', 'textarea', 'button', 'select', 'option', 'svg', 'math', 'iframe', 'noscript', 'template', 'label' ];
	const VOID        = [ 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr' ];
	const HEADINGS    = [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ];

	private static ?self $instance = null;

	private static ?array $index = null;

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', [ $this, 'register' ], 20 );
		add_filter( 'the_content', [ $this, 'resolve_links' ], 12 );
		if ( CiteKit_Modules::on( 'glossary' ) ) {
			add_filter( 'the_content', [ $this, 'autolink' ], 13 );
		}
	}

	public function register(): void {
		add_shortcode( 'term', [ $this, 'sc_term' ] );
	}

	public static function config(): array {
		$cfg = [
			'enabled'    => '1' === get_option( 'citekit_glossary_autolink', '0' ),
			'post_types' => [ 'post', 'page' ],
			'exclude'    => [],
			'elements'   => array_merge( self::HEADINGS, [ 'a', 'code', 'pre' ] ),
			'case'       => false,
			'limit'      => 0,

			'skip_glossary' => 0,
		];
		return (array) apply_filters( 'citekit_glossary_autolink_config', $cfg );
	}

	public static function link_attrs( array $t, string $extra_class = '' ): string {
		$glossary = CiteKit_Glossary::instance();
		$set      = $glossary->licensed_set( (int) $t['glossary_id'] );
		if ( ! $set ) {
			return 'class="ck-term ck-term--missing"';
		}
		$glossary->enqueue_front();
		return 'class="ck-term' . ( $extra_class ? ' ' . esc_attr( $extra_class ) : '' ) . '"'
			. ' href="' . esc_url( CiteKit_Glossary_Pages::term_url( $t, $set ) ) . '"'
			. ' data-ck-term="' . (int) $t['id'] . '"'
			. ' data-ck-def="' . esc_attr( CiteKit_Glossary_Pages::summary( $t['definition'], 300 ) ) . '"';
	}

	public function sc_term( $atts, $content = '' ): string {
		$a        = shortcode_atts( [ 'slug' => '', 'glossary' => 0, 'id' => 0 ], $atts, 'term' );
		$glossary = CiteKit_Glossary::instance();
		$text     = '' !== trim( (string) $content ) ? do_shortcode( (string) $content ) : '';

		if ( (int) $a['id'] > 0 ) {
			$t = $glossary->get( (int) $a['id'] );
		} else {
			$set = (int) $a['glossary'] > 0 ? $glossary->licensed_set( (int) $a['glossary'] ) : $glossary->default_set();
			$t   = $set && '' !== $a['slug'] ? $glossary->get_by_slug( sanitize_title( $a['slug'] ), $set['id'] ) : null;
		}
		if ( ! $t || ! $glossary->licensed_set( (int) $t['glossary_id'] ) ) {
			return '' !== $text ? $text : esc_html( (string) $a['slug'] );
		}
		if ( '' === $text ) {
			$text = esc_html( $t['term'] );
		}
		return '<a ' . self::link_attrs( $t ) . '>' . $text . '</a>';
	}

	public function resolve_links( $content ) {
		if ( ! is_string( $content ) || ( false === strpos( $content, 'data-ck-term=' ) && false === strpos( $content, 'data-ck-glossary=' ) ) ) {
			return $content;
		}
		$glossary = CiteKit_Glossary::instance();

		$content = (string) preg_replace_callback(
			'#<a\b[^>]*\bdata-ck-term="(\d+)"[^>]*>#i',
			static function ( $m ) use ( $glossary ) {
				$t = $glossary->get( (int) $m[1] );
				return $t ? '<a ' . self::link_attrs( $t ) . '>' : '<a class="ck-term ck-term--missing">';
			},
			$content
		);

		return (string) preg_replace_callback(
			'#(<span\b[^>]*\bdata-ck-glossary="(\d+)"[^>]*>)(.*?)(</span>)#is',
			static function ( $m ) use ( $glossary ) {
				$t   = $glossary->get( (int) $m[2] );
				$set = $t ? $glossary->licensed_set( (int) $t['glossary_id'] ) : null;
				if ( ! $t || ! $set || false !== stripos( $m[3], '<a ' ) ) {
					return $m[0];
				}
				return $m[1] . '<a class="ck-tooltip-link" href="' . esc_url( CiteKit_Glossary_Pages::term_url( $t, $set ) ) . '">' . $m[3] . '</a>' . $m[4];
			},
			$content
		);
	}

	public function autolink( $content ) {
		if ( ! is_string( $content ) || '' === $content || is_admin() || is_feed() || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$cfg  = self::config();
		$post = get_post();
		if ( empty( $cfg['enabled'] ) || ! self::applies_to( $post, $cfg ) ) {
			return $content;
		}

		$host = $post instanceof WP_Post ? CiteKit_Glossary::instance()->set_by_page( (int) $post->ID ) : null;
		if ( $host ) {
			$cfg['skip_glossary'] = $host['id'];
		}
		$res = self::process( $content, $cfg, false );
		if ( $res['linked'] ) {
			CiteKit_Glossary::instance()->enqueue_front();
		}
		return $res['html'];
	}

	public static function applies_to( $post, array $cfg ): bool {
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		if ( ! in_array( $post->post_type, (array) $cfg['post_types'], true ) ) {
			return false;
		}
		return ! in_array( (int) $post->ID, array_map( 'intval', (array) $cfg['exclude'] ), true );
	}

	public static function flush_index(): void {
		self::$index = null;
	}

	private static function build_index(): array {
		if ( null !== self::$index ) {
			return self::$index;
		}
		$glossary = CiteKit_Glossary::instance();
		$idx      = [ 'variants' => [], 'norm' => [] ];
		foreach ( $glossary->licensed_sets() as $set ) {
			foreach ( $glossary->get_all( 'term', $set['id'] ) as $t ) {
				foreach ( array_merge( [ $t['term'] ], $t['aliases'] ) as $v ) {
					$v = trim( $v );
					$n = $glossary->norm_term( $v );
					if ( '' === $n || isset( $idx['norm'][ $n ] ) ) {
						continue;
					}
					$idx['norm'][ $n ]     = $t;
					$idx['variants'][ $v ] = $t;
				}
			}
		}
		self::$index = $idx;
		return $idx;
	}

	private static function patterns( bool $case ): array {
		$vs = array_keys( self::build_index()['variants'] );
		usort( $vs, static function ( $a, $b ) {
			return strlen( $b ) - strlen( $a );
		} );
		$space = '(?:\s|&nbsp;|&#160;|\x{00A0})+';
		$alts  = [];
		foreach ( $vs as $v ) {
			$parts  = preg_split( '/\s+/u', htmlspecialchars( $v, ENT_NOQUOTES, 'UTF-8' ) );
			$alts[] = implode( $space, array_map( static function ( $p ) {
				return preg_quote( $p, '/' );
			}, $parts ) );
		}
		$out = [];
		foreach ( array_chunk( $alts, 150 ) as $chunk ) {
			$out[] = '/(?<![\p{L}\p{N}_])(?:' . implode( '|', $chunk ) . ')(?![\p{L}\p{N}_])/u' . ( $case ? '' : 'i' );
		}
		return $out;
	}

	private static function lookup( string $match, bool $case ): ?array {
		$idx  = self::build_index();
		$text = html_entity_decode( str_replace( '&nbsp;', ' ', $match ), ENT_QUOTES, 'UTF-8' );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', str_replace( "\xC2\xA0", ' ', $text ) ) );
		if ( $case ) {
			return $idx['variants'][ $text ] ?? null;
		}
		return $idx['norm'][ CiteKit_Glossary::instance()->norm_term( $text ) ] ?? null;
	}

	private static function is_excluded_tag( string $name, string $tag, array $elements ): bool {
		if ( in_array( $name, self::ALWAYS_SKIP, true ) || in_array( $name, $elements, true ) ) {
			return true;
		}

		return (bool) preg_match( '/\b(?:data-ck-term|data-ck-popup|data-ck-glossary|data-no-glossary)\b|class="[^"]*\b(?:ck-tooltip|ck-cite|ck-term|ck-bibliography|ck-footnote)/i', $tag );
	}

	public static function process( string $html, array $cfg, bool $dry ): array {
		$result = [ 'html' => $html, 'linked' => [], 'mentions' => [] ];
		if ( ! self::build_index()['variants'] ) {
			return $result;
		}
		$case     = ! empty( $cfg['case'] );
		$skip_gid = (int) ( $cfg['skip_glossary'] ?? 0 );
		$limit    = max( 0, (int) ( $cfg['limit'] ?? 0 ) );
		$elements = array_map( 'strtolower', (array) ( $cfg['elements'] ?? [] ) );
		$patterns = self::patterns( $case );

		$done = [];
		if ( preg_match_all( '/data-ck-(?:term|glossary)="(\d+)"/', $html, $m ) ) {
			foreach ( $m[1] as $id ) {
				$done[ (int) $id ] = true;
			}
		}

		$tokens = preg_split( '/(<!--.*?-->|<[^>]+>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $tokens ) {
			return $result;
		}
		$stack = [];

		$count = 0;
		$out   = '';

		foreach ( $tokens as $tok ) {
			if ( '' === $tok ) {
				continue;
			}
			if ( '<' === $tok[0] ) {
				$out .= $tok;
				if ( 0 === strpos( $tok, '<!--' ) || 0 === strpos( $tok, '<!' ) || 0 === strpos( $tok, '<?' ) ) {
					continue;
				}
				if ( preg_match( '#^</\s*([a-z0-9:-]+)#i', $tok, $mm ) ) {
					$name = strtolower( $mm[1] );
					for ( $i = count( $stack ) - 1; $i >= 0; $i-- ) {
						if ( $stack[ $i ][0] === $name ) {
							array_splice( $stack, $i );
							break;
						}
					}
					continue;
				}
				if ( preg_match( '#^<\s*([a-z0-9:-]+)#i', $tok, $mm ) ) {
					$name = strtolower( $mm[1] );
					if ( in_array( $name, self::VOID, true ) || '/>' === substr( $tok, -2 ) ) {
						continue;
					}
					$parent  = $stack ? $stack[ count( $stack ) - 1 ][1] : false;
					$stack[] = [ $name, $parent || self::is_excluded_tag( $name, $tok, $elements ) ];
				}
				continue;
			}

			$excluded = $stack && $stack[ count( $stack ) - 1 ][1];
			if ( $excluded || '' === trim( $tok ) ) {
				$out .= $tok;
				continue;
			}

			$hits = [];
			foreach ( $patterns as $p ) {
				if ( preg_match_all( $p, $tok, $pm, PREG_OFFSET_CAPTURE ) ) {
					foreach ( $pm[0] as $hit ) {
						$hits[] = [ $hit[1], strlen( $hit[0] ), $hit[0] ];
					}
				}
			}
			if ( ! $hits ) {
				$out .= $tok;
				continue;
			}

			usort( $hits, static function ( $a, $b ) {
				return $a[0] === $b[0] ? $b[1] - $a[1] : $a[0] - $b[0];
			} );

			$pos = 0;
			$new = '';
			foreach ( $hits as $h ) {
				if ( $h[0] < $pos ) {
					continue;
				}
				$t = self::lookup( $h[2], $case );
				if ( ! $t || ( $skip_gid && (int) $t['glossary_id'] === $skip_gid ) ) {
					continue;
				}
				$tid                        = (int) $t['id'];
				$result['mentions'][ $tid ] = ( $result['mentions'][ $tid ] ?? 0 ) + 1;
				if ( $dry || isset( $done[ $tid ] ) || ( $limit && $count >= $limit ) ) {
					continue;
				}
				$new .= substr( $tok, $pos, $h[0] - $pos ) . '<a ' . self::link_attrs( $t, 'ck-term--auto' ) . '>' . $h[2] . '</a>';
				$pos  = $h[0] + $h[1];

				$done[ $tid ]       = true;
				$result['linked'][] = $tid;
				$count++;
			}
			$out .= $new . substr( $tok, $pos );
		}

		if ( ! $dry ) {
			$result['html'] = $out;
		}
		return $result;
	}
}
