/**
 * CiteKit $ commands: the parser.
 *
 * Finds $cite(…), $note(…), $tooltip(…), $term(…), $glossary(…), $refs(…),
 * $footnotes and $bibliography in a piece of plain text. It only reads text;
 * turning a command into a CiteKit element is up to the caller.
 *
 * includes/class-citekit-syntax-parser.php is the same parser in PHP. Both are
 * tested against tests/syntax-fixtures.json, so change them together.
 *
 * Offsets count characters (Unicode code points), not bytes or UTF-16 units.
 */
( function ( root, factory ) {
	if ( typeof module === 'object' && module.exports ) {
		module.exports = factory();
	} else {
		root.CiteKitSyntaxParser = factory();
	}
}( typeof self !== 'undefined' ? self : this, function () {
	'use strict';

	var WITH_ARG = { cite: 1, note: 1, tooltip: 1, term: 1, glossary: 1, refs: 1 };
	var NO_ARG   = { footnotes: 1, bibliography: 1 };
	var NAMES    = Object.keys( WITH_ARG ).concat( Object.keys( NO_ARG ) );
	var ESCAPABLE = '\\()$:,`';

	function isWordChar( c ) {
		return !! c && /[\p{L}\p{N}_]/u.test( c );
	}
	function isNameChar( c ) {
		return !! c && /[a-z]/.test( c );
	}

	/** Edit distance, for "did you mean" on misspelt names. */
	function distance( a, b ) {
		var d = [], i, j;
		for ( i = 0; i <= a.length; i++ ) { d[ i ] = [ i ]; }
		for ( j = 0; j <= b.length; j++ ) { d[ 0 ][ j ] = j; }
		for ( i = 1; i <= a.length; i++ ) {
			for ( j = 1; j <= b.length; j++ ) {
				d[ i ][ j ] = Math.min( d[ i - 1 ][ j ] + 1, d[ i ][ j - 1 ] + 1, d[ i - 1 ][ j - 1 ] + ( a[ i - 1 ] === b[ j - 1 ] ? 0 : 1 ) );
			}
		}
		return d[ a.length ][ b.length ];
	}
	function suggest( name ) {
		var best = '', score = 3;
		NAMES.forEach( function ( n ) {
			var s = distance( name, n );
			if ( s < score ) { score = s; best = n; }
		} );
		return name.length >= 3 ? best : '';
	}

	/** Removes escaping backslashes: \( \) \: \, \$ \\ \` become the character itself. */
	function unescape( s ) {
		var out = '', i;
		for ( i = 0; i < s.length; i++ ) {
			if ( s[ i ] === '\\' && i + 1 < s.length && ESCAPABLE.indexOf( s[ i + 1 ] ) !== -1 ) {
				out += s[ i + 1 ];
				i++;
			} else {
				out += s[ i ];
			}
		}
		return out;
	}

	/**
	 * Splits a tooltip argument at its first colon that isn't escaped and isn't
	 * inside parentheses. Returns null when there is no such colon.
	 */
	function splitTooltip( chars ) {
		var depth = 0, i;
		for ( i = 0; i < chars.length; i++ ) {
			var c = chars[ i ];
			if ( c === '\\' && i + 1 < chars.length && ESCAPABLE.indexOf( chars[ i + 1 ] ) !== -1 ) { i++; continue; }
			if ( c === '(' ) depth++;
			else if ( c === ')' ) depth = Math.max( 0, depth - 1 );
			else if ( c === ':' && depth === 0 ) {
				return [ chars.slice( 0, i ).join( '' ), chars.slice( i + 1 ).join( '' ) ];
			}
		}
		return null;
	}

	/**
	 * Parses text into commands and problems.
	 *
	 * Returns { commands: [...], problems: [...], escapes: [...] }:
	 *   command: { name, start, end, raw, arg, term?, definition? }  (arg/term/definition unescaped)
	 *   problem: { kind, name, start, end, raw, suggestion? }
	 *            kinds: unclosed, empty, tooltip-colon, no-arg, unknown, one-id
	 *   escape:  { start, end, name }  a \$ in front of a command name, to be kept as text.
	 */
	function parse( text ) {
		var chars = Array.from( String( text == null ? '' : text ) );
		var res = { commands: [], problems: [], escapes: [] };
		var n = chars.length, i = 0, inCode = false;

		while ( i < n ) {
			var c = chars[ i ];

			// Text between backticks is code, as in Markdown or text pasted from a doc.
			if ( c === '`' && ! ( i > 0 && chars[ i - 1 ] === '\\' ) ) { inCode = ! inCode; i++; continue; }
			if ( inCode || c !== '$' ) { i++; continue; }

			// Count the backslashes in front: an odd number escapes the $.
			var bs = 0, k = i - 1;
			while ( k >= 0 && chars[ k ] === '\\' ) { bs++; k--; }
			var prev = k >= 0 ? chars[ k ] : '';

			// A name follows the $ directly.
			var j = i + 1, name = '';
			while ( j < n && isNameChar( chars[ j ] ) ) { name += chars[ j ]; j++; }
			// "$cite2" or "$citeX" is a different word, not a command.
			if ( ! name || isWordChar( chars[ j ] ) ) { i++; continue; }
			var known = WITH_ARG[ name ] || NO_ARG[ name ];

			if ( bs % 2 === 1 ) {
				if ( known ) res.escapes.push( { start: i - 1, end: i + 1, name: name } );
				i = j; continue;
			}
			// "US$cite(…)" or "a$note(…)": a $ joined to a word isn't a command.
			if ( isWordChar( prev ) ) { i = j; continue; }

			if ( NO_ARG[ name ] ) {
				if ( chars[ j ] === '(' ) {
					var endNa = matchParen( chars, j );
					var stop = endNa === -1 ? j : endNa + 1;
					res.problems.push( { kind: 'no-arg', name: name, start: i, end: stop, raw: chars.slice( i, stop ).join( '' ) } );
					i = stop; continue;
				}
				if ( isWordChar( chars[ j ] ) ) { i = j; continue; }
				res.commands.push( { name: name, start: i, end: j, raw: chars.slice( i, j ).join( '' ), arg: '' } );
				i = j; continue;
			}

			if ( chars[ j ] !== '(' ) { i = j; continue; }

			var close = matchParen( chars, j );
			if ( ! WITH_ARG[ name ] ) {
				var s = suggest( name );
				if ( s ) {
					var e = close === -1 ? j + 1 : close + 1;
					res.problems.push( { kind: 'unknown', name: name, start: i, end: e, raw: chars.slice( i, e ).join( '' ), suggestion: s } );
					i = e; continue;
				}
				i = j; continue;
			}
			if ( close === -1 ) {
				res.problems.push( { kind: 'unclosed', name: name, start: i, end: n, raw: chars.slice( i ).join( '' ) } );
				break;
			}

			var inner = chars.slice( j + 1, close );
			var raw = chars.slice( i, close + 1 ).join( '' );
			var cmd = { name: name, start: i, end: close + 1, raw: raw, arg: unescape( inner.join( '' ) ).trim() };
			var problem = null;

			if ( name === 'tooltip' ) {
				var parts = splitTooltip( inner );
				if ( ! parts ) {
					problem = 'tooltip-colon';
				} else {
					cmd.term = unescape( parts[ 0 ] ).trim();
					cmd.definition = unescape( parts[ 1 ] ).trim();
					if ( ! cmd.term || ! cmd.definition ) problem = 'tooltip-colon';
				}
			} else if ( ! cmd.arg ) {
				problem = 'empty';
			} else if ( name === 'cite' && /(^|[^\\]),/.test( inner.join( '' ) ) ) {
				problem = 'one-id';
			}

			if ( problem ) {
				res.problems.push( { kind: problem, name: name, start: cmd.start, end: cmd.end, raw: raw } );
			} else {
				res.commands.push( cmd );
			}
			i = close + 1;
		}
		return res;
	}

	/** Index of the ")" that closes the "(" at index open, or -1. Escaped parentheses don't count. */
	function matchParen( chars, open ) {
		var depth = 0, i;
		for ( i = open; i < chars.length; i++ ) {
			var c = chars[ i ];
			if ( c === '\\' && i + 1 < chars.length && ESCAPABLE.indexOf( chars[ i + 1 ] ) !== -1 ) { i++; continue; }
			if ( c === '(' ) depth++;
			else if ( c === ')' ) { depth--; if ( depth === 0 ) return i; }
		}
		return -1;
	}

	/**
	 * Text that is kept as text inside a converted element (a note or a tooltip):
	 * a $ in front of a command name gets an invisible word joiner after it, so
	 * the command is shown as typed and never converted later.
	 */
	function defuse( text ) {
		return String( text ).replace( new RegExp( '\\$(?=(' + NAMES.join( '|' ) + ')\\b)', 'g' ), '$⁠' );
	}

	return {
		parse: parse,
		defuse: defuse,
		unescape: unescape,
		names: NAMES.slice(),
		withArg: Object.keys( WITH_ARG ),
		noArg: Object.keys( NO_ARG ),
	};
} ) );
