<?php
/**
 * CiteKit $ commands: the parser.
 *
 * The same parser as assets/js/syntax-parser.js, for content converted when a
 * post is saved outside the block editor. Both are tested against
 * tests/syntax-fixtures.json, so change them together.
 *
 * Offsets count characters (Unicode code points).
 */

defined( 'ABSPATH' ) || exit;

final class CiteKit_Syntax_Parser {

	const WITH_ARG  = [ 'cite', 'note', 'tooltip', 'term', 'glossary', 'refs' ];
	const NO_ARG    = [ 'footnotes', 'bibliography' ];
	const ESCAPABLE = '\\()$:,`';

	public static function names(): array {
		return array_merge( self::WITH_ARG, self::NO_ARG );
	}

	private static function is_word_char( string $c ): bool {
		return '' !== $c && (bool) preg_match( '/^[\p{L}\p{N}_]$/u', $c );
	}

	private static function is_name_char( string $c ): bool {
		return '' !== $c && (bool) preg_match( '/^[a-z]$/', $c );
	}

	private static function escapable( string $c ): bool {
		return '' !== $c && false !== strpos( self::ESCAPABLE, $c );
	}

	private static function suggest( string $name ): string {
		if ( strlen( $name ) < 3 ) return '';
		$best  = '';
		$score = 3;
		foreach ( self::names() as $n ) {
			$d = levenshtein( $name, $n );
			if ( $d < $score ) {
				$score = $d;
				$best  = $n;
			}
		}
		return $best;
	}

	public static function unescape( string $s ): string {
		$chars = self::chars( $s );
		$out   = '';
		$n     = count( $chars );
		for ( $i = 0; $i < $n; $i++ ) {
			if ( '\\' === $chars[ $i ] && $i + 1 < $n && self::escapable( $chars[ $i + 1 ] ) ) {
				$out .= $chars[ $i + 1 ];
				$i++;
			} else {
				$out .= $chars[ $i ];
			}
		}
		return $out;
	}

	private static function chars( string $s ): array {
		if ( '' === $s ) return [];
		$c = preg_split( '//u', $s, -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $c ) ? $c : str_split( $s );
	}

	private static function slice( array $chars, int $from, ?int $to = null ): string {
		return implode( '', array_slice( $chars, $from, null === $to ? null : $to - $from ) );
	}

	private static function match_paren( array $chars, int $open ): int {
		$depth = 0;
		$n     = count( $chars );
		for ( $i = $open; $i < $n; $i++ ) {
			$c = $chars[ $i ];
			if ( '\\' === $c && $i + 1 < $n && self::escapable( $chars[ $i + 1 ] ) ) {
				$i++;
				continue;
			}
			if ( '(' === $c ) {
				$depth++;
			} elseif ( ')' === $c ) {
				$depth--;
				if ( 0 === $depth ) return $i;
			}
		}
		return -1;
	}

	private static function split_tooltip( array $chars ): ?array {
		$depth = 0;
		$n     = count( $chars );
		for ( $i = 0; $i < $n; $i++ ) {
			$c = $chars[ $i ];
			if ( '\\' === $c && $i + 1 < $n && self::escapable( $chars[ $i + 1 ] ) ) {
				$i++;
				continue;
			}
			if ( '(' === $c ) {
				$depth++;
			} elseif ( ')' === $c ) {
				$depth = max( 0, $depth - 1 );
			} elseif ( ':' === $c && 0 === $depth ) {
				return [ self::slice( $chars, 0, $i ), self::slice( $chars, $i + 1 ) ];
			}
		}
		return null;
	}

	/**
	 * Parses text into commands, problems and escapes; see syntax-parser.js for the shape.
	 */
	public static function parse( string $text ): array {
		$chars = self::chars( $text );
		$res   = [ 'commands' => [], 'problems' => [], 'escapes' => [] ];
		$n     = count( $chars );
		$i     = 0;
		$code  = false;

		while ( $i < $n ) {
			$c = $chars[ $i ];

			if ( '`' === $c && ! ( $i > 0 && '\\' === $chars[ $i - 1 ] ) ) {
				$code = ! $code;
				$i++;
				continue;
			}
			if ( $code || '$' !== $c ) {
				$i++;
				continue;
			}

			$bs = 0;
			$k  = $i - 1;
			while ( $k >= 0 && '\\' === $chars[ $k ] ) {
				$bs++;
				$k--;
			}
			$prev = $k >= 0 ? $chars[ $k ] : '';

			$j    = $i + 1;
			$name = '';
			while ( $j < $n && self::is_name_char( $chars[ $j ] ) ) {
				$name .= $chars[ $j ];
				$j++;
			}
			$next = $j < $n ? $chars[ $j ] : '';
			if ( '' === $name || self::is_word_char( $next ) ) {
				$i++;
				continue;
			}
			$known = in_array( $name, self::names(), true );

			if ( 1 === $bs % 2 ) {
				if ( $known ) $res['escapes'][] = [ 'start' => $i - 1, 'end' => $i + 1, 'name' => $name ];
				$i = $j;
				continue;
			}
			if ( self::is_word_char( $prev ) ) {
				$i = $j;
				continue;
			}

			if ( in_array( $name, self::NO_ARG, true ) ) {
				if ( '(' === $next ) {
					$end  = self::match_paren( $chars, $j );
					$stop = -1 === $end ? $j : $end + 1;
					$res['problems'][] = [ 'kind' => 'no-arg', 'name' => $name, 'start' => $i, 'end' => $stop, 'raw' => self::slice( $chars, $i, $stop ) ];
					$i = $stop;
					continue;
				}
				$res['commands'][] = [ 'name' => $name, 'start' => $i, 'end' => $j, 'raw' => self::slice( $chars, $i, $j ), 'arg' => '' ];
				$i = $j;
				continue;
			}

			if ( '(' !== $next ) {
				$i = $j;
				continue;
			}

			$close = self::match_paren( $chars, $j );
			if ( ! in_array( $name, self::WITH_ARG, true ) ) {
				$s = self::suggest( $name );
				if ( '' !== $s ) {
					$e = -1 === $close ? $j + 1 : $close + 1;
					$res['problems'][] = [ 'kind' => 'unknown', 'name' => $name, 'start' => $i, 'end' => $e, 'raw' => self::slice( $chars, $i, $e ), 'suggestion' => $s ];
					$i = $e;
					continue;
				}
				$i = $j;
				continue;
			}
			if ( -1 === $close ) {
				$res['problems'][] = [ 'kind' => 'unclosed', 'name' => $name, 'start' => $i, 'end' => $n, 'raw' => self::slice( $chars, $i ) ];
				break;
			}

			$inner   = array_slice( $chars, $j + 1, $close - $j - 1 );
			$raw     = self::slice( $chars, $i, $close + 1 );
			$cmd     = [ 'name' => $name, 'start' => $i, 'end' => $close + 1, 'raw' => $raw, 'arg' => trim( self::unescape( implode( '', $inner ) ) ) ];
			$problem = '';

			if ( 'tooltip' === $name ) {
				$parts = self::split_tooltip( $inner );
				if ( null === $parts ) {
					$problem = 'tooltip-colon';
				} else {
					$cmd['term']       = trim( self::unescape( $parts[0] ) );
					$cmd['definition'] = trim( self::unescape( $parts[1] ) );
					if ( '' === $cmd['term'] || '' === $cmd['definition'] ) $problem = 'tooltip-colon';
				}
			} elseif ( '' === $cmd['arg'] ) {
				$problem = 'empty';
			} elseif ( 'cite' === $name && preg_match( '/(^|[^\\\\]),/u', implode( '', $inner ) ) ) {
				$problem = 'one-id';
			}

			if ( '' !== $problem ) {
				$res['problems'][] = [ 'kind' => $problem, 'name' => $name, 'start' => $cmd['start'], 'end' => $cmd['end'], 'raw' => $raw ];
			} else {
				$res['commands'][] = $cmd;
			}
			$i = $close + 1;
		}
		return $res;
	}

	/** Keeps $commands inside converted text from ever being converted: a word joiner goes after the $. */
	public static function defuse( string $text ): string {
		return (string) preg_replace( '/\$(?=(' . implode( '|', self::names() ) . ')\b)/u', "\$\u{2060}", $text );
	}
}
