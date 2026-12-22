
( function () {
	'use strict';

	var DRAWER = null;
	var OPTS   = {};
	var BUILT  = false;

	function cfg() { return window.citekitAddSource || {}; }

	function esc( s ) {
		return String( s == null ? '' : s )
			.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' ).replace( /'/g, '&#39;' );
	}

	function genId() {
		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace( /[xy]/g, function ( c ) {
			var r = Math.random() * 16 | 0;
			return ( c === 'x' ? r : ( r & 0x3 | 0x8 ) ).toString( 16 );
		} );
	}

	/* ------------------------------------------------------------------
	 * Pasted references: a formatted citation (APA, MLA, Chicago, Harvard,
	 * IEEE, Vancouver…) or a bare link, DOI, ISBN or PMID, read into fields.
	 * ------------------------------------------------------------------ */
	var PasteParse = ( function () {
		var MONTHS = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';
		var ORG = /\b(organi[sz]ation|association|institute|institution|university|college|agency|department|ministry|society|council|foundation|commission|committee|centre|center|office|bureau|board|service|government|group|inc\.?|ltd\.?|llc|corporation|company|press|library|libraries|museum|network|project|program(?:me)?|team|alliance|federation|union|authority|trust|bank|fund|nations|who|unesco|unicef|oecd|nasa|cdc|nih|bbc|reuters)\b/i;
		var LOWER_PARTICLES = /^(van|von|de|der|den|del|della|da|di|du|la|le|st\.?|ter|ten|bin|ibn|al|el)$/i;

		function clean( s ) {
			return String( s || '' )
				.replace( /[   ]/g, ' ' )
				.replace( /[‐‑‒–—−]/g, function ( c ) { return c === '—' ? '—' : '–'; } )
				.replace( /\s+/g, ' ' )
				.trim();
		}
		function trimP( s ) { return String( s || '' ).replace( /^[\s.,;:]+|[\s.,;:]+$/g, '' ).trim(); }
		function stripTrailingDot( s ) {
			s = String( s || '' ).trim();
			// Keep a final dot that ends an initial or abbreviation ("J. A.", "Inc.", "et al.").
			if ( /(\b[A-Z]|\bInc|\bLtd|\bCo|\bal|\bed|\beds|\bJr|\bSr)\.$/.test( s ) ) return s;
			return s.replace( /[.,;:]+$/, '' ).trim();
		}
		function pages( s ) { return String( s || '' ).replace( /\s*[-–]+\s*/, '–' ); }

		/* Identifiers, removed from the text once read. */
		function takeIds( text, out ) {
			var m;
			m = /(?:https?:\/\/(?:dx\.)?doi\.org\/|\bdoi:\s*|\bDOI:?\s*)?\b(10\.\d{4,9}\/[^\s"<>]+)/i.exec( text );
			if ( m ) {
				out.doi = m[1].replace( /[.,;)\]]+$/, '' );
				text = text.replace( m[0], ' ' );
			}
			m = /\b(?:PMID:?\s*)(\d{5,9})\b/i.exec( text );
			if ( m ) { out.pmid = m[1]; text = text.replace( m[0], ' ' ); }
			m = /\bISBN(?:-1[03])?:?\s*((?:97[89][\s-]?)?(?:\d[\s-]?){9}[\dXx])\b/.exec( text );
			if ( m ) { out.isbn = m[1].replace( /[\s-]/g, '' ); text = text.replace( m[0], ' ' ); }
			m = /\bISSN:?\s*(\d{4}-?\d{3}[\dXx])\b/.exec( text );
			if ( m ) { out.issn = m[1]; text = text.replace( m[0], ' ' ); }
			// Access dates: "Retrieved March 3, 2024, from", "Accessed 3 March 2024", "[Accessed 3 March 2024]", "(accessed …)".
			m = new RegExp( '[\\[(]?\\b(?:retrieved|accessed|viewed|consultado|acesso em|abgerufen am)(?: on)?:?\\s*((?:\\d{1,2}\\s+)?(?:' + MONTHS + ')\\.?\\s+(?:\\d{1,2},?\\s+)?\\d{4}|\\d{4}-\\d{2}-\\d{2}|\\d{1,2}[/.]\\d{1,2}[/.]\\d{2,4})[\\])]?,?(?:\\s*from)?', 'i' ).exec( text );
			if ( m ) { out.accessed = isoDate( m[1] ) || m[1]; text = text.replace( m[0], ' ' ); }
			text = text.replace( /\bAvailable (?:at|from):?/i, ' ' ).replace( /\bRetrieved from\b/i, ' ' );
			m = /\b(https?:\/\/[^\s<>"]+|www\.[^\s<>"]+\.[a-z]{2,}[^\s<>"]*)/i.exec( text );
			if ( m ) {
				out.url = m[1].replace( /[.,;)\]>]+$/, '' );
				if ( ! /^https?:/i.test( out.url ) ) out.url = 'https://' + out.url;
				text = text.replace( m[0], ' ' );
			}
			if ( out.doi && ! out.url ) out.url = 'https://doi.org/' + out.doi;
			return clean( text.replace( /<\s*>|\[\s*\]|\(\s*\)/g, ' ' ) );
		}

		function isoDate( s ) {
			var d = new Date( String( s ).replace( /(\d)(st|nd|rd|th)\b/, '$1' ) );
			if ( isNaN( d.getTime() ) ) return '';
			var mm = String( d.getMonth() + 1 ), dd = String( d.getDate() );
			return d.getFullYear() + '-' + ( mm.length < 2 ? '0' : '' ) + mm + '-' + ( dd.length < 2 ? '0' : '' ) + dd;
		}

		/* Names, returned as "Family, Given; Family, Given" with the author type. */
		function isInitials( t ) { return /^(?:[A-ZÀ-Þ](?:[a-z]?\.)?[\s-]*){1,4}$/.test( t.trim() ) && /[A-Z]/.test( t ); }
		function isGiven( t ) {
			t = t.trim();
			return isInitials( t ) || /^[A-ZÀ-Þ][a-zß-ÿ'’-]+(?:\s+(?:[A-ZÀ-Þ]\.|[A-ZÀ-Þ][a-zß-ÿ'’-]+))*$/.test( t );
		}
		function direct( name ) {
			// "John A. Smith", "J. A. Smith", "Ludwig van Beethoven" → "Smith, John A."
			var parts = name.trim().split( /\s+/ );
			if ( parts.length < 2 ) return name.trim();
			var i = parts.length - 1;
			while ( i > 1 && LOWER_PARTICLES.test( parts[ i - 1 ] ) ) i--;
			if ( /^(Jr\.?|Sr\.?|II|III|IV)$/i.test( parts[ parts.length - 1 ] ) && parts.length > 2 ) {
				return parts.slice( i - 1, parts.length - 1 ).join( ' ' ) + ', ' + parts.slice( 0, i - 1 ).join( ' ' ) + ', ' + parts[ parts.length - 1 ];
			}
			return parts.slice( i ).join( ' ' ) + ', ' + parts.slice( 0, i ).join( ' ' );
		}
		function vancouver( name ) {
			var m = /^(.+?)\s+([A-Z]{1,4})$/.exec( name.trim() );
			if ( ! m ) return name.trim();
			return m[1] + ', ' + m[2].split( '' ).join( '. ' ) + '.';
		}
		function names( raw ) {
			var s = clean( raw ).replace( /\(\s*(?:eds?|editors?|comp|trans)\.?\s*\)/ig, '' )
				.replace( /,?\s*\bet al\.?/i, '' ).replace( /\s*\.\.\.\s*/g, ', ' );
			s = stripTrailingDot( s ).replace( /,\s*$/, '' );
			if ( ! s ) return { author: '', type: '' };
			if ( ! /,|;|\s&\s|\band\b/.test( s ) && ( ORG.test( s ) || s.split( /\s+/ ).some( function ( w ) { return /^[a-z]/.test( w ) && ! LOWER_PARTICLES.test( w ); } ) ) ) return { author: s, type: 'organization' };
			if ( ! /[,;&]|\band\b/.test( s ) && s.split( /\s+/ ).length > 4 ) return { author: s, type: 'organization' };

			var list;
			if ( s.indexOf( ';' ) !== -1 ) {
				list = s.split( /\s*;\s*/ ).map( function ( n ) {
					n = n.replace( /^(?:and|&)\s+/i, '' );
					return n.indexOf( ',' ) !== -1 ? n : direct( n );
				} );
			} else {
				var parts = s.replace( /,?\s*(?:&|\band\b)\s*/g, ', ' ).split( /\s*,\s*/ ).filter( Boolean );
				// Vancouver: "Smith JA, Doe B"
				if ( parts.every( function ( p ) { return /^[\wÀ-ɏ'’ -]+\s[A-Z]{1,4}$/.test( p ); } ) ) {
					list = parts.map( vancouver );
				} else {
					list = [];
					for ( var i = 0; i < parts.length; i++ ) {
						var p = parts[ i ], next = parts[ i + 1 ];
						var looksFamily = ! isInitials( p ) && p.split( /\s+/ ).length <= 3;
						if ( next !== undefined && looksFamily && isGiven( next ) && ( isInitials( next ) || i === 0 || ! /\s/.test( p ) ) ) {
							// "Smith, J. A." / "Smith, John" — inverted.
							if ( /\s/.test( next ) && ! isInitials( next ) && list.length && i > 0 ) { list.push( direct( p ) ); continue; }
							list.push( p + ', ' + next );
							i++;
						} else if ( /^(Jr\.?|Sr\.?|II|III|IV)$/i.test( p ) && list.length ) {
							list[ list.length - 1 ] += ', ' + p;
						} else {
							list.push( /\s/.test( p ) ? direct( p ) : p );
						}
					}
				}
			}
			list = list.map( function ( n ) {
				n = n.replace( /^[\s,;]+|[\s,;]+$/g, '' ).replace( /\s+/g, ' ' );
				if ( ! /(?:^|[\s.-])[A-ZÀ-Þ]\.$/.test( n ) ) n = n.replace( /\.+$/, '' );
				// ABNT and some databases write the family name in capitals: SILVA, João → Silva, João.
				return n.replace( /^([A-ZÀ-Þ][A-ZÀ-Þ'’ -]+)(?=,)/, function ( f ) {
					return f.length > 2 ? f.toLowerCase().replace( /(^|[\s'’-])(\S)/g, function ( a, b, c ) { return b + c.toUpperCase(); } ) : f;
				} );
			} ).filter( Boolean );
			var person = list.some( function ( n ) { return n.indexOf( ',' ) !== -1; } );
			return { author: list.join( '; ' ), type: person ? 'person' : ( list.length === 1 && ORG.test( list[0] ) ? 'organization' : '' ) };
		}

		/* Volume, issue, pages and the container name in front of them. */
		function locators( s, out ) {
			var m, rx = [
				// vol. 12, no. 3, pp. 45–67  |  vol. 12, no. 3 (2020): 45–67
				/,?\s*\b(?:vol(?:ume)?\.?|v\.)\s*(\w+)(?:,?\s*(?:no|nr|iss(?:ue)?|n)\.?\s*(\w+))?(?:\s*\((\d{4})[^)]*\))?(?:\s*:\s*(\w*\d+(?:[–-]\w*\d+)?))?/i,
				// 2020;12(3):45–67
				/\s*(\d{4})[^;]*;\s*(\w+)(?:\s*\((\w+)\))?(?::\s*(\w*\d+(?:[–-]\w*\d+)?))?/,
				// 12, no. 3 (2020): 45–67
				/\s+(\d+),?\s*no\.\s*(\w+)(?:\s*\((?:[^)]*?)(\d{4})\))?(?::\s*(\w*\d+(?:[–-]\w*\d+)?))?/i,
				// 12(3), 45–67  |  12 (3): 45–67  |  12(3), Article e123
				/,?\s+(\d+)\s*\(([\w–/-]+)\)(?:[,:]\s*(?:pp?\.?\s*|article\s+)?(\w*\d+(?:[–-]\w*\d+)?))?/i,
				// 12: 45–67
				/,?\s+(\d+):\s*(\w*\d+[–-]\w*\d+)/
			];
			for ( var k = 0; k < rx.length; k++ ) {
				m = rx[ k ].exec( s );
				if ( ! m ) continue;
				var before = s.slice( 0, m.index );
				if ( k === 0 ) { out.volume = m[1]; if ( m[2] ) out.issue = m[2]; if ( m[3] && ! out.year ) out.year = m[3]; if ( m[4] ) out.pages = pages( m[4] ); }
				else if ( k === 1 ) { if ( ! out.year ) out.year = m[1]; out.volume = m[2]; if ( m[3] ) out.issue = m[3]; if ( m[4] ) out.pages = pages( m[4] ); }
				else if ( k === 2 ) { out.volume = m[1]; out.issue = m[2]; if ( m[3] && ! out.year ) out.year = m[3]; if ( m[4] ) out.pages = pages( m[4] ); }
				else if ( k === 3 ) { out.volume = m[1]; out.issue = m[2]; if ( m[3] ) out.pages = pages( m[3] ); }
				else { out.volume = m[1]; out.pages = pages( m[2] ); }
				var after = s.slice( m.index + m[0].length );
				if ( ! out.pages ) {
					var pm = /\b(?:pp?\.\s*)(\w*\d+(?:\s*[–-]\s*\w*\d+)?)/i.exec( after );
					if ( pm ) { out.pages = pages( pm[1] ); after = after.replace( pm[0], '' ); }
				}
				if ( ! out.year ) { var ym = /\b(1[5-9]\d\d|20\d\d)\b/.exec( after ); if ( ym ) out.year = ym[1]; }
				return trimP( before.replace( /^In:?\s+/i, '' ) );
			}
			return null;
		}

		function publisherFrom( s, out ) {
			// "New York: Penguin Books" | "Penguin Books" | "London, UK: Routledge"
			s = trimP( s.replace( /\bpp?\.\s*\w*\d+(?:\s*[–-]\s*\w*\d+)?/gi, '' ).replace( /\b(1[5-9]\d\d|20\d\d)\b/g, '' ).replace( /(?:,\s*){2,}/g, ', ' ) );
			if ( ! s ) return;
			var m = /^([^:]{2,40}):\s*(.+)$/.exec( s );
			if ( m && ! /\d/.test( m[1] ) ) { out.place = trimP( m[1] ); out.publisher = trimP( m[2] ); }
			else out.publisher = trimP( sentences( s )[0] || s );
		}

		/* Sentence split that doesn't break on initials, abbreviations or a colon subtitle. */
		function sentences( s ) {
			// Split after ". ", "? ", "! " (a closing quote may sit between); a question or exclamation mark stays with its sentence.
			var out = [], cur = '', toks = s.split( /([.?!]["”’']?\s+)/ );
			for ( var i = 0; i < toks.length; i++ ) {
				cur += toks[ i ];
				if ( /^[.?!]["”’']?\s+$/.test( toks[ i ] ) ) {
					var prev = cur.slice( 0, -toks[ i ].length );
					var nxt  = toks[ i + 1 ] || '';
					var dot  = toks[ i ].charAt( 0 ) === '.';
					if ( dot && ! /["”’']/.test( toks[ i ] ) && ( /(?:^|[\s.(-])[A-ZÀ-Þ]$/.test( prev ) || /\b(?:ed|edn|eds|vol|no|pp|p|Inc|Ltd|Co|Jr|Sr|St|Dr|Mr|Mrs|Ms|al|Rev|trans|comp|Univ|Dept|e\.g|i\.e|cf|vs)$/i.test( prev ) ) ) continue;
					if ( /^[a-z]/.test( nxt ) ) continue;
					out.push( dot ? cur.trim() : cur.replace( /\s+$/, '' ) ); cur = '';
				}
			}
			if ( cur.trim() ) out.push( cur.trim() );
			return out.map( function ( x ) { return /[?!]["”’']?$/.test( x ) ? x : stripTrailingDot( x ); } ).filter( Boolean );
		}

		function parse( input ) {
			var raw = clean( input );
			var out = {};
			if ( ! raw ) return { kind: 'empty', fields: out };

			// Several references pasted: read the first.
			var lines = String( input ).split( /\n\s*\n|\n(?=\s*(?:\[\d+\]|\d+\.)\s)/ ).map( clean ).filter( Boolean );
			var many  = lines.length > 1;
			if ( many ) raw = lines[0];
			raw = raw.replace( /^(?:\[\d+\]|\d+[.)])\s+/, '' );

			// A bare identifier: let the matching lookup do the work.
			var bare = raw.replace( /^(?:doi:|isbn:?|pmid:?)\s*/i, '' );
			if ( /^(?:https?:\/\/(?:dx\.)?doi\.org\/)?10\.\d{4,9}\/\S+$/i.test( bare ) ) return { kind: 'doi', value: bare.replace( /^https?:\/\/(?:dx\.)?doi\.org\//i, '' ), fields: out };
			if ( /^(?:97[89][\s-]?)?(?:\d[\s-]?){9}[\dXx]$/.test( bare ) && /^isbn/i.test( raw ) || /^97[89][\s-]?(?:\d[\s-]?){9}[\dXx]$/.test( bare ) ) return { kind: 'isbn', value: bare.replace( /[\s-]/g, '' ), fields: out };
			if ( /^pmid:?\s*\d{5,9}$/i.test( raw ) ) return { kind: 'pubmed', value: bare, fields: out };
			if ( /^(?:https?:\/\/|www\.)\S+$/i.test( raw ) ) return { kind: 'url', value: /^www\./i.test( raw ) ? 'https://' + raw : raw, fields: out };

			var text = takeIds( raw, out );

			if ( /\b(?:doctoral dissertation|ph\.?\s?d\.? (?:thesis|dissertation)|master'?s thesis|dissertation|thesis)\b/i.test( text ) ) out.source_type = 'thesis';
			else if ( /\b(?:technical report|report no\.|working paper|white paper)\b/i.test( text ) ) out.source_type = 'report';
			var diss = /\[((?:doctoral dissertation|master'?s thesis|ph\.?\s?d\.? (?:thesis|dissertation)|dissertation|thesis))(?:,\s*([^\]]+))?\]/i.exec( text );
			if ( diss ) {
				out.source_type = 'thesis';
				out.genre = diss[1].replace( /^./, function ( c ) { return c.toUpperCase(); } );
				if ( diss[2] ) out.publisher = trimP( diss[2] );
				text = clean( text.replace( diss[0], ' ' ) );
			}
			var bracket = /\[(?:video|podcast|audio|film|motion picture|television series|tv series|tweet|post|image|infographic|blog post|data ?set|computer software|large language model)[^\]]*\]/i.exec( text );
			if ( bracket ) {
				var b = bracket[0].toLowerCase();
				out.source_type = /video|film|motion/.test( b ) ? 'video' : /tweet|post/.test( b ) && ! /blog/.test( b ) ? 'social' : /data/.test( b ) ? 'dataset' : /software/.test( b ) ? 'code' : /language model/.test( b ) ? 'ai' : out.source_type;
				text = clean( text.replace( bracket[0], ' ' ) );
			}

			var authorsRaw = '', title = '', rest = '', m;

			// APA / Harvard: Authors (2020[, Month d]). Title. Rest
			m = /^(.*?)\s*\((\d{4}[a-z]?|n\.\s?d\.?|in press|forthcoming)(?:,\s*([^)]+))?\)\.?\s*(.*)$/i.exec( text );
			if ( m && m[1] && m[1].length < 400 && ! /[“”"]/.test( m[1] ) && ! /\s'[^']{3,}'/.test( m[1] ) ) {
				authorsRaw = m[1];
				out.year = /^\d/.test( m[2] ) ? m[2].slice( 0, 4 ) : '';
				if ( m[3] ) { var iso = isoDate( m[3] + ' ' + out.year ); if ( iso && /\d/.test( m[3] ) ) out.issued = iso; }
				rest = m[4];
				var q = /^[“"‘']([^”"’]+?)[,.]?[”"’'][,.]?\s*(.*)$/.exec( rest );
				if ( q ) { title = q[1]; rest = q[2]; }
				else {
					var parts = sentences( rest );
					title = parts.shift() || '';
					rest = parts.join( '. ' );
				}
			} else if ( ( m = /^(.*?)[,.]?\s*[“"‘]([^”"’]{3,}?)[,.]?[”"’][,.]?\s*(.*)$/.exec( text ) ) || ( m = /^(.*?[a-z.])[,.]?\s+'([^']{3,}?)[,.]?'[,.]?\s*(.*)$/.exec( text ) ) ) {
				// MLA / Chicago / IEEE / Harvard: Authors. "Title." Rest
				authorsRaw = m[1];
				title = m[2];
				rest = m[3];
				var yb = /^(.*?)[.,]?\s+(1[5-9]\d\d|20\d\d)[a-z]?\.?$/.exec( authorsRaw ); // Chicago author-date: Authors. 2020.
				if ( yb ) { authorsRaw = yb[1]; out.year = yb[2]; }
			} else if ( ( m = /^((?:[A-ZÀ-Þ][\wÀ-ɏ'’-]+(?:[ -][A-ZÀ-Þ][\wÀ-ɏ'’-]+)* [A-Z]{1,4},\s*)*[A-ZÀ-Þ][\wÀ-ɏ'’-]+(?:[ -][A-ZÀ-Þ][\wÀ-ɏ'’-]+)* [A-Z]{1,4}(?:,? et al)?)\.\s+(.*)$/.exec( text ) ) ) {
				// Vancouver: Smith JA, Doe B. Title. Journal. 2020;29(3):45–67.
				authorsRaw = m[1];
				var vs = sentences( m[2] );
				title = vs.shift() || '';
				rest = vs.join( '. ' );
			} else {
				// Chicago author-date / plain: Authors. [Year.] Title. Rest
				var segs = sentences( text );
				var ieee = segs.length ? /^((?:(?:[A-Z\u00c0-\u00de]\.(?:-[A-Z\u00c0-\u00de]\.)?\s*)+[A-Z\u00c0-\u00de][\w\u00c0-\u024f'\u2019-]+(?:,?\s+and\s+|,\s*))+)(.{4,})$/.exec( segs[0] ) : null;
				if ( ieee ) {
					authorsRaw = ieee[1];
					title = ieee[2];
					rest = segs.slice( 1 ).join( '. ' );
				} else if ( segs.length >= 2 ) {
					authorsRaw = segs.shift();
					if ( /^(1[5-9]\d\d|20\d\d)[a-z]?$/.test( segs[0] ) ) out.year = segs.shift().slice( 0, 4 );
					title = segs.shift() || '';
					rest = segs.join( '. ' );
				} else {
					title = text;
				}
			}

			// A title in an author slot ("Title. (2020). Site") means there was no author.
			if ( authorsRaw && authorsRaw.split( /\s+/ ).length > 12 && ! /[,;&]/.test( authorsRaw ) ) { title = title || authorsRaw; authorsRaw = ''; }

			var who = names( authorsRaw );
			out.author = who.author;
			if ( who.type ) out.author_type = who.type;

			// Edition in or after the title: "(2nd ed.)"
			var ed = /\s*\((\d+(?:st|nd|rd|th)|[a-z]+)\s+(?:edition|edn|ed)\.?[^)]*\)/i.exec( title ) || /^\s*(\d+(?:st|nd|rd|th))\s+(?:edition|edn|ed)\.?/i.exec( rest );
			if ( ed ) { out.edition = ed[1]; title = title.replace( ed[0], '' ); rest = rest.replace( ed[0], '' ); }
			out.title = stripTrailingDot( title ).replace( /^[“"‘']|[”"’']$/g, '' ).trim();
			// A quotation inside the title that lost its closing mark at the split: Teaching with "Dr. House."
			if ( ( out.title.match( /["“”]/g ) || [] ).length % 2 ) out.title = out.title.replace( /[.,]+$/, '' ) + ( /“/.test( out.title ) ? '”' : '"' );

			rest = clean( rest );
			// Chapter: In E. Editor (Ed.), Book title (pp. 1–20). Publisher.
			var ch = /^In:?\s+(.*?)\s*\((?:eds?|editors?)\.?\)[,.]?\s*(.*)$/i.exec( rest ) || /^In:?\s+(.+?),\s*(?:edited by|ed\.|eds\.)\s+(.*)$/i.exec( rest );
			if ( ch ) {
				out.source_type = 'chapter';
				var book, after;
				if ( /\((?:eds?|editors?)/i.test( ch[0].slice( 0, ch[0].indexOf( ch[2] ) ) ) ) {
					out.editor = names( ch[1] ).author; book = ch[2];
				} else {
					book = ch[1];
					var eb = /^(.*?)[,.]\s+(.*)$/.exec( ch[2] ) || [ '', ch[2], '' ];
					out.editor = names( eb[1] ).author; book = book; ch[2] = eb[2];
				}
				var pp = /\(?\s*pp?\.?\s*(\w*\d+\s*[–-]\s*\w*\d+)\s*\)?/i.exec( book + ' ' + ( ch[2] || '' ) );
				if ( pp ) out.pages = pages( pp[1] );
				after = ( book + '. ' + ( /\((?:eds?|editors?)/i.test( ch[0] ) ? '' : ch[2] ) );
				var bs = sentences( after.replace( pp ? pp[0] : '', '' ) );
				out.journal = trimP( bs.shift() || '' );
				publisherFrom( bs.join( '. ' ), out );
			} else if ( rest ) {
				var container = locators( rest, out );
				if ( container !== null ) {
					var cs = sentences( container );
					out.journal = trimP( cs.length ? cs[ cs.length - 1 ] : container );
					if ( ! out.source_type ) out.source_type = /\b(?:times|post|news|herald|guardian|journal of commerce|tribune|gazette|daily|weekly|magazine)\b/i.test( out.journal ) && ! out.volume ? 'news' : 'journal-article';
				} else {
					var rs = sentences( rest );
					var yr = /\b(1[5-9]\d\d|20\d\d)\b/.exec( rest );
					if ( ! out.year && yr ) out.year = yr[1];
					var bookish = out.isbn || out.edition || /\b(press|books?|publish(?:ing|ers?)|verlag|editora|éditions|university|routledge|wiley|springer|elsevier|penguin|harper|random house|macmillan|oxford|cambridge|sage)\b/i.test( rest );
					if ( out.source_type === 'thesis' || out.source_type === 'report' ) {
						var inst = rs.filter( function ( x ) { return ! /thesis|dissertation|report/i.test( x ); } );
						if ( ! out.publisher ) publisherFrom( inst.join( '. ' ), out );
					} else if ( bookish && ! out.url || bookish && out.isbn ) {
						out.source_type = out.source_type || 'book';
						publisherFrom( rs.join( '. ' ), out );
					} else if ( out.url ) {
						out.source_type = out.source_type || 'webpage';
						var dm = new RegExp( ',?\\s*(?:(\\d{1,2})\\s+(' + MONTHS + ')\\.?|(' + MONTHS + ')\\.?\\s+(\\d{1,2}))(?:,?\\s+(\\d{4}))?', 'i' ).exec( rest );
						if ( dm && ! out.issued ) {
							var dy = dm[5] || out.year;
							var di = dy ? isoDate( ( dm[1] || dm[4] ) + ' ' + ( dm[2] || dm[3] ) + ' ' + dy ) : '';
							if ( di ) out.issued = di;
							if ( dy && ! out.year ) out.year = dy;
						}
						var site = trimP( ( rs[0] || '' ).replace( dm ? dm[0].replace( /\.$/, '' ) : '\u0000', '' ).replace( /\b(1[5-9]\d\d|20\d\d)\b.*$/, '' ).replace( /,\s*$/, '' ) );
						site = trimP( site.replace( /^(?:in|last modified|modified|updated|published|posted)\b:?\s*/i, '' ) );
						if ( site && site.length < 120 && ! /^(?:last modified|updated|published|posted)$/i.test( site ) ) {
							if ( /\b(?:times|post|news|herald|guardian|tribune|gazette|daily|weekly|magazine|journal|telegraph|chronicle|observer|globe|star|independent|economist|atlantic|wired|reuters|associated press)\b/i.test( site ) && out.source_type === 'webpage' ) {
								out.source_type = 'news'; out.journal = site;
							} else if ( /wikipedia|wiki\b/i.test( site + ' ' + ( out.url || '' ) ) && out.source_type === 'webpage' ) {
								out.source_type = 'wiki'; out.journal = site;
							} else out.publisher = site;
						}
					} else if ( rs.length ) {
						out.source_type = out.source_type || 'book';
						publisherFrom( rs.join( '. ' ), out );
					}
				}
			}
			if ( ! out.year ) { var y2 = /\b(1[5-9]\d\d|20\d\d)\b/.exec( text.replace( out.title || '\u0000', '' ) ); if ( y2 ) out.year = y2[1]; }
			if ( ! out.source_type ) out.source_type = out.url ? 'webpage' : 'book';
			if ( out.source_type === 'ai' ) {
				if ( out.author && ! out.author_type ) out.author_type = 'organization';
				var ver = /\s*\(([^)]*version[^)]*)\)/i.exec( out.title || '' );
				if ( ver ) { out.version = ver[1].replace( /\s*version\s*/i, '' ).trim(); out.title = out.title.replace( ver[0], '' ).trim(); }
			}
			if ( out.source_type === 'journal-article' && ! out.journal ) out.source_type = out.url ? 'webpage' : 'book';

			Object.keys( out ).forEach( function ( k ) { if ( typeof out[ k ] === 'string' ) out[ k ] = out[ k ].trim(); if ( out[ k ] === '' ) delete out[ k ]; } );
			var found = [ 'author', 'title', 'year', 'journal', 'publisher' ].filter( function ( k ) { return out[ k ]; } ).length;
			return { kind: found >= 2 || ( out.title && out.title !== raw ) ? 'reference' : 'unknown', fields: out, many: many };
		}

		return { parse: parse, names: names };
	} )();

	var FIELDS_BY_TYPE = {
		'webpage':         [],
		'journal-article': [ 'journal', 'journal_abbrev', 'volume', 'issue', 'pages', 'doi' ],
		'book':            [ 'editor', 'editor_type', 'publisher', 'place', 'edition' ],
		'chapter':         [ 'editor', 'editor_type', 'journal', 'publisher', 'place', 'pages', 'edition' ],
		'report':          [ 'publisher', 'place' ],
		'news':            [ 'journal' ],
		'thesis':          [ 'publisher', 'place' ],
		'ai':              [ 'model', 'prompt', 'accessed' ]
	};
	var ROLES = [ 'director', 'producer', 'performer', 'host', 'narrator', 'composer', 'writer' ];
	var ROLE_LABELS = {
		director: 'Director(s)', producer: 'Producer(s)', performer: 'Performer(s)', host: 'Host(s)',
		narrator: 'Narrator(s)', composer: 'Composer(s)', writer: 'Writer(s)'
	};
	// The server's lists win, so new source types and their fields appear without editing this file.
	function fieldsByType() {
		var srv = cfg().sourceTypeFields || {};
		var out = {};
		Object.keys( FIELDS_BY_TYPE ).forEach( function ( k ) { out[ k ] = FIELDS_BY_TYPE[ k ]; } );
		Object.keys( srv ).forEach( function ( k ) {
			var list = ( srv[ k ] || [] ).slice();
			if ( list.indexOf( 'editor' ) !== -1 && list.indexOf( 'editor_type' ) === -1 ) list.splice( list.indexOf( 'editor' ) + 1, 0, 'editor_type' );
			out[ k ] = list;
		} );
		return out;
	}
	function roleLabel( k ) { return ( cfg().roleLabels || {} )[ k ] || ROLE_LABELS[ k ] || k; }
	function typeLabel( type, k ) {
		var by = ( cfg().fieldLabelsByType || {} )[ type ] || {};
		return by[ k ] || ( ROLES.indexOf( k ) !== -1 ? roleLabel( k ) : EXTRA_LABELS[ k ] ) || k;
	}

	var EXTRA_LABELS = {
		journal:        'Journal / Container',
		journal_abbrev: 'Journal abbreviation',
		volume:         'Volume',
		issue:          'Issue',
		pages:          'Pages',
		publisher:      'Publisher',
		place:          'Place',
		editor:         'Editor(s)',
		editor_type:    'Editor type',
		edition:        'Edition',
		doi:            'DOI',
		model:          'Model',
		prompt:         'Prompt',
		version:        'Version / revision',
		number:         'Number',
		genre:          'Genre / format',
		accessed:       'Date accessed'
	};

	var TYPE_OPTIONS = [
		[ 'webpage',         'Web page' ],
		[ 'journal-article', 'Journal article' ],
		[ 'book',            'Book' ],
		[ 'chapter',         'Book chapter' ],
		[ 'report',          'Report' ],
		[ 'news',            'News article' ],
		[ 'thesis',          'Thesis' ],
		[ 'ai',              'AI / LLM' ],
		[ 'dataset',         'Dataset' ],
		[ 'standard',        'Standard' ],
		[ 'video',           'Video' ],
		[ 'social',          'Social post' ],
		[ 'wiki',            'Wiki article' ],
		[ 'code',            'Code repository' ]
	];
	function typeOptions() {
		var srv = cfg().sourceTypeLabels;
		if ( ! srv ) return TYPE_OPTIONS;
		return Object.keys( srv ).map( function ( k ) { return [ k, srv[ k ] ]; } );
	}

	function metaToFields( m ) {
		m = m || {};
		var t = m.type || 'webpage';
		var source_type =
			t === 'journal' ? 'journal-article' :
			t === 'book'    ? 'book' :
			t === 'chapter' ? 'chapter' :
			t === 'report'  ? 'report' :
			t === 'thesis'  ? 'thesis' :
			t === 'dataset' ? 'dataset' :
			t === 'news'    ? 'news' : 'webpage';

		var authors = ( m.authors || [] ).filter( function ( a ) { return a && String( a ).trim(); } );

		return {
			source_type:    source_type,
			author:         authors.join( '; ' ),
			author_type:    m.author_type || '',
			issued:         m.issued || '',
			isbn:           m.isbn || '',
			issn:           m.issn || '',
			pmid:           m.pmid || '',
			language:       m.language || '',
			title:          m.title || '',
			year:           m.year ? String( m.year ) : '',
			url:            m.url || '',
			journal:        m.journal || m.bookTitle || '',
			journal_abbrev: m.journal_abbrev || '',
			volume:         m.volume || '',
			issue:          m.issue || '',
			pages:          m.pages || '',
			publisher:      m.publisher || m.site_name || '',
			place:          m.city || m.place || '',
			editor:         '',
			editor_type:    '',
			edition:        '',
			doi:            m.doi || '',
			version:        m.version || '',
			number:         m.number || '',
			genre:          m.genre || ''
		};
	}

	function build() {
		if ( BUILT ) return;
		BUILT = true;

		var scrim = document.createElement( 'div' );
		scrim.className = 'ck-as-scrim';
		scrim.addEventListener( 'click', close );

		var wrap = document.createElement( 'aside' );
		wrap.className = 'ck-as-drawer';
		wrap.setAttribute( 'role', 'dialog' );
		wrap.setAttribute( 'aria-label', 'Add source' );
		wrap.setAttribute( 'aria-modal', 'true' );

		var TYPE_SELECT =
			'<option value="">Not specified</option>' +
			'<option value="person">Person</option>' +
			'<option value="organization">Organization</option>';

		var extraHtml = Object.keys( EXTRA_LABELS ).concat( ROLES ).map( function ( k ) {

			var control = ( k === 'editor_type' )
				? '<select class="ck-as-inp" data-field="' + k + '">' + TYPE_SELECT + '</select>'
				: '<input type="text" class="ck-as-inp" data-field="' + k + '">';
			return '<div class="ck-as-field ck-as-x" data-field-wrap="' + k + '" hidden>' +
				'<label>' + esc( EXTRA_LABELS[ k ] || roleLabel( k ) ) + '</label>' +
				control +
			'</div>';
		} ).join( '' );

		var typeOpts = typeOptions().map( function ( o ) {
			return '<option value="' + esc( o[0] ) + '">' + esc( o[1] ) + '</option>';
		} ).join( '' );

		var presets = [
			[ 'ChatGPT',    'OpenAI',        'https://chat.openai.com',       'GPT-4' ],
			[ 'Claude',     'Anthropic',     'https://claude.ai',             'Claude' ],
			[ 'Gemini',     'Google',        'https://gemini.google.com',     'Gemini' ],
			[ 'Copilot',    'Microsoft',     'https://copilot.microsoft.com', 'Copilot' ],
			[ 'Perplexity', 'Perplexity AI', 'https://www.perplexity.ai',     'Perplexity' ],
			[ 'Grok',       'xAI',           'https://grok.com',              'Grok' ]
		].map( function ( p, i ) {
			return '<button type="button" class="ck-as-preset' + ( i === 0 ? ' on' : '' ) + '"' +
				' data-tool="' + esc( p[0] ) + '" data-company="' + esc( p[1] ) + '"' +
				' data-url="' + esc( p[2] ) + '" data-model="' + esc( p[3] ) + '">' + esc( p[0] ) + '</button>';
		} ).join( '' );

		wrap.innerHTML =
			'<div class="ck-as-head">' +
				'<div class="ck-as-title" id="ck-as-title">Add source</div>' +
				'<button type="button" class="ck-as-x-btn" data-as="close" aria-label="Close">\u2715</button>' +
			'</div>' +
			'<div class="ck-as-body">' +
				'<div class="ck-as-tabs" role="tablist">' +
					'<button class="ck-as-tab on" data-tab="paste">Paste</button>' +
					'<button class="ck-as-tab" data-tab="url">URL</button>' +
					'<button class="ck-as-tab" data-tab="doi">DOI</button>' +
					'<button class="ck-as-tab" data-tab="isbn">ISBN</button>' +
					'<button class="ck-as-tab" data-tab="pubmed">PubMed</button>' +
					'<button class="ck-as-tab" data-tab="search">Search</button>' +
					'<button class="ck-as-tab" data-tab="ai">AI</button>' +
					'<button class="ck-as-tab" data-tab="manual">Manual</button>' +
					'<button class="ck-as-tab" data-tab="existing" data-existing-tab hidden>Existing ID</button>' +
				'</div>' +

				'<div class="ck-as-pane" data-pane="paste">' +
					'<label class="ck-as-lbl" for="ck-as-paste">Paste a reference, link, DOI or ISBN</label>' +
					'<textarea id="ck-as-paste" class="ck-as-inp ck-as-paste" data-paste-input rows="4" placeholder="Smith, J. (2020). Sleep and memory in adults. Journal of Sleep Research, 29(3), 45\u201367. https://doi.org/10.1111/jsr.12345"></textarea>' +
					'<div class="ck-as-paste-foot">' +
						'<span class="ck-as-hint">APA, MLA, Chicago, Harvard, IEEE or Vancouver. The details fill in below for you to check.</span>' +
						'<button type="button" class="ck-as-btn ck-as-btn-dark" data-paste-read>Fill in details</button>' +
					'</div>' +
				'</div>' +
				'<div class="ck-as-pane" data-pane="url" hidden>' +
					'<label class="ck-as-lbl">Webpage or YouTube URL</label>' +
					'<div class="ck-as-row"><input type="url" class="ck-as-inp" data-lookup-input="url" placeholder="https://\u2026 or youtube.com/watch?v=\u2026">' +
					'<button type="button" class="ck-as-btn ck-as-btn-dark" data-lookup="url">Fetch</button></div>' +
				'</div>' +
				'<div class="ck-as-pane" data-pane="doi" hidden>' +
					'<label class="ck-as-lbl">DOI</label>' +
					'<div class="ck-as-row"><input type="text" class="ck-as-inp" data-lookup-input="doi" placeholder="10.1037/0033-295X.84.2.191">' +
					'<button type="button" class="ck-as-btn ck-as-btn-dark" data-lookup="doi">Look up</button></div>' +
				'</div>' +
				'<div class="ck-as-pane" data-pane="isbn" hidden>' +
					'<label class="ck-as-lbl">ISBN</label>' +
					'<div class="ck-as-row"><input type="text" class="ck-as-inp" data-lookup-input="isbn" placeholder="978-0-374-53557-1">' +
					'<button type="button" class="ck-as-btn ck-as-btn-dark" data-lookup="isbn">Look up</button></div>' +
				'</div>' +
				'<div class="ck-as-pane" data-pane="pubmed" hidden>' +
					'<label class="ck-as-lbl">PubMed ID</label>' +
					'<div class="ck-as-row"><input type="text" class="ck-as-inp" data-lookup-input="pubmed" placeholder="33483767">' +
					'<button type="button" class="ck-as-btn ck-as-btn-dark" data-lookup="pubmed">Look up</button></div>' +
				'</div>' +
				'<div class="ck-as-pane" data-pane="search" hidden>' +
					'<label class="ck-as-lbl">Search by title or keywords</label>' +
					'<div class="ck-as-row"><input type="text" class="ck-as-inp" data-lookup-input="search" placeholder="e.g. Thinking, Fast and Slow \u2014 Kahneman">' +
					'<button type="button" class="ck-as-btn ck-as-btn-dark" data-lookup="search">Search</button></div>' +
					'<div class="ck-as-results" data-results></div>' +
				'</div>' +
				'<div class="ck-as-pane" data-pane="ai" hidden>' +
					'<label class="ck-as-lbl">Cite an AI tool</label>' +
					'<div class="ck-as-presets">' + presets + '</div>' +
					'<div class="ck-as-airow">' +
						'<div class="ck-as-field"><label>AI tool</label><input type="text" class="ck-as-inp" data-ai="tool" value="ChatGPT"></div>' +
						'<div class="ck-as-field"><label>Model</label><input type="text" class="ck-as-inp" data-ai="model" value="GPT-4"></div>' +
					'</div>' +
					'<div class="ck-as-airow">' +
						'<div class="ck-as-field"><label>Company / publisher</label><input type="text" class="ck-as-inp" data-ai="company" value="OpenAI"></div>' +
						'<div class="ck-as-field"><label>Date used</label><input type="text" class="ck-as-inp" data-ai="date" placeholder="YYYY-MM-DD"></div>' +
					'</div>' +
					'<div class="ck-as-field"><label>URL <span class="ck-as-opt">(optional)</span></label><input type="url" class="ck-as-inp" data-ai="url" value="https://chat.openai.com"></div>' +
					'<div class="ck-as-field"><label>Prompt <span class="ck-as-opt">(optional)</span></label><input type="text" class="ck-as-inp" data-ai="prompt"></div>' +
					'<button type="button" class="ck-as-btn ck-as-btn-dark" data-ai-use>Use this AI source</button>' +
				'</div>' +
				'<div class="ck-as-pane" data-pane="existing" hidden>' +
					'<label class="ck-as-lbl">Cite a saved Citation ID</label>' +
					'<div class="ck-as-row"><input class="ck-as-inp" data-existing-id placeholder="e.g. smith-2024" autocomplete="off">' +
					'<button type="button" class="ck-as-btn ck-as-btn-dark" data-existing-cite>Cite this ID</button></div>' +
					'<p class="ck-as-hint">Uses the saved reference without creating or overwriting it. To rename an ID, edit the reference in the Library; existing citations are updated.</p>' +
				'</div>' +
				'<div class="ck-as-pane" data-pane="manual" hidden>' +
					'<p class="ck-as-hint">Enter the source details in the fields below, then add it.</p>' +
				'</div>' +

				'<div class="ck-as-status" data-status></div>' +

				'<div class="ck-as-review" data-review>' +
					'<div class="ck-as-review-h">Details</div>' +
					'<div class="ck-as-field"><label>Custom Citation ID <span class="ck-as-opt">(optional)</span></label><input type="text" class="ck-as-inp" data-custom-id placeholder="Automatically generated" autocomplete="off"><div class="ck-as-hint">Letters, numbers, dots, dashes, underscores or colons. Change a saved ID in the Library.</div></div>' +
					'<div class="ck-as-field"><label>Source type</label><select class="ck-as-inp" data-field="source_type">' + typeOpts + '</select></div>' +
					'<div class="ck-as-field"><label>Author(s) <span class="ck-as-opt">(semicolon-separated: Smith, J.; Doe, A.)</span></label><input type="text" class="ck-as-inp" data-field="author"></div>' +
					'<div class="ck-as-field"><label>Author type <span class="ck-as-opt">(a comma marks a person: Smith, Jane)</span></label>' +
					'<select class="ck-as-inp" data-field="author_type">' +
					'<option value="">Not specified</option>' +
					'<option value="person">Person</option>' +
					'<option value="organization">Organization</option>' +
					'</select></div>' +
					'<div class="ck-as-field"><label>Title</label><input type="text" class="ck-as-inp" data-field="title"></div>' +
					'<div class="ck-as-row2">' +
						'<div class="ck-as-field"><label>Year</label><input type="text" class="ck-as-inp" data-field="year"></div>' +
						'<div class="ck-as-field"><label>URL</label><input type="text" class="ck-as-inp" data-field="url"></div>' +
					'</div>' +
					extraHtml +
				'</div>' +
			'</div>' +
			'<div class="ck-as-foot">' +
				'<button type="button" class="ck-as-btn ck-as-btn-ghost" data-as="close">Cancel</button>' +
				'<span class="ck-as-foot-r">' +
					'<button type="button" class="ck-as-btn ck-as-btn-secondary" data-commit="save">Add to library</button>' +
					'<button type="button" class="ck-as-btn ck-as-btn-primary" data-commit="cite" data-cite-btn>Add &amp; cite</button>' +
				'</span>' +
			'</div>';

		document.body.appendChild( scrim );
		document.body.appendChild( wrap );
		DRAWER = { scrim: scrim, wrap: wrap };

		wrap.addEventListener( 'click', onClick );
		wrap.addEventListener( 'change', onChange );
		// Pasting into the box reads it straight away.
		wrap.addEventListener( 'paste', function ( e ) {
			if ( e.target.closest( '[data-paste-input]' ) ) setTimeout( readPaste, 0 );
		} );
		wrap.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' && ( e.ctrlKey || e.metaKey ) && e.target.closest( '[data-paste-input]' ) ) { e.preventDefault(); readPaste(); return; }
			if ( e.key === 'Enter' ) {
				var li = e.target.closest( '[data-lookup-input]' );
				if ( li ) { e.preventDefault(); doLookup( li.getAttribute( 'data-lookup-input' ) ); }
				if ( e.target.closest( '[data-existing-id]' ) ) { e.preventDefault(); citeExistingId(); }
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && wrap.classList.contains( 'open' ) ) close();
		} );
	}

	function q( sel ) { return DRAWER.wrap.querySelector( sel ); }
	function qa( sel ) { return Array.prototype.slice.call( DRAWER.wrap.querySelectorAll( sel ) ); }

	function setField( k, v ) {
		var el = q( '[data-field="' + k + '"]' );
		if ( el ) el.value = ( v == null ? '' : v );
	}
	function getField( k ) {
		var el = q( '[data-field="' + k + '"]' );
		return el ? String( el.value || '' ).trim() : '';
	}

	function applyTypeVisibility() {
		var type = getField( 'source_type' ) || 'webpage';
		var keep = fieldsByType()[ type ] || [];
		qa( '[data-field-wrap]' ).forEach( function ( w ) {
			var k = w.getAttribute( 'data-field-wrap' );
			w.hidden = keep.indexOf( k ) === -1;
			var lab = w.querySelector( 'label' );
			if ( lab ) lab.textContent = typeLabel( type, k );
		} );
	}

	// Details a lookup found that the form has no field for. They are saved with the reference.
	var CARRY = {};

	function fillReview( f ) {
		f = f || {};
		CARRY = {};
		[ 'issued', 'isbn', 'issn', 'pmid', 'language' ].forEach( function ( k ) { if ( f[ k ] ) CARRY[ k ] = String( f[ k ] ); } );
		[ 'source_type', 'author', 'author_type', 'title', 'year', 'url',
		  'journal', 'journal_abbrev', 'volume', 'issue', 'pages',
		  'publisher', 'place', 'editor', 'editor_type', 'edition', 'doi',
		  'model', 'prompt', 'accessed', 'version', 'number', 'genre' ].concat( ROLES ).forEach( function ( k ) {
			setField( k, f[ k ] || ( k === 'source_type' ? 'webpage' : '' ) );
		} );
		applyTypeVisibility();
	}

	function gather() {
		var year = getField( 'year' );
		var out = {
			id:             ( q( '[data-custom-id]' ) ? q( '[data-custom-id]' ).value.trim() : '' ),
			// A full date is kept only while it still agrees with the year in the form.
			issued:         ( CARRY.issued && year && CARRY.issued.indexOf( year ) === 0 ) ? CARRY.issued : '',
			isbn:           CARRY.isbn || '',
			issn:           CARRY.issn || '',
			pmid:           CARRY.pmid || '',
			language:       CARRY.language || '',
			source_type:    getField( 'source_type' ) || 'webpage',
			author:         getField( 'author' ),
			author_type:    getField( 'author_type' ),
			title:          getField( 'title' ),
			year:           getField( 'year' ),
			url:            getField( 'url' ),
			journal:        getField( 'journal' ),
			journal_abbrev: getField( 'journal_abbrev' ),
			volume:         getField( 'volume' ),
			issue:          getField( 'issue' ),
			pages:          getField( 'pages' ),
			publisher:      getField( 'publisher' ),
			place:          getField( 'place' ),
			editor:         getField( 'editor' ),
			editor_type:    getField( 'editor_type' ),
			edition:        getField( 'edition' ),
			doi:            getField( 'doi' ),
			model:          getField( 'model' ),
			prompt:         getField( 'prompt' ),
			accessed:       getField( 'accessed' ),
			version:        getField( 'version' ),
			number:         getField( 'number' ),
			genre:          getField( 'genre' )
		};
		// Contributor roles go only when the selected type shows them.
		var keep = fieldsByType()[ out.source_type ] || [];
		ROLES.forEach( function ( r ) { if ( keep.indexOf( r ) !== -1 ) out[ r ] = getField( r ); } );
		return out;
	}

	function status( msg, isErr ) {
		var s = q( '[data-status]' );
		if ( ! s ) return;
		s.textContent = msg || '';
		s.className = 'ck-as-status' + ( isErr ? ' is-err' : '' ) + ( msg ? ' show' : '' );
		if ( isErr && msg && window.CiteKitAIHelp ) window.CiteKitAIHelp.append( s, 'lookup', msg );
	}

	function activateTab( name ) {
		qa( '.ck-as-tab' ).forEach( function ( t ) { t.classList.toggle( 'on', t.getAttribute( 'data-tab' ) === name ); } );
		qa( '.ck-as-pane' ).forEach( function ( p ) { p.hidden = p.getAttribute( 'data-pane' ) !== name; } );
		var existing = name === 'existing';
		var review = q( '[data-review]' ); if ( review ) review.hidden = existing;
		qa( '[data-commit]' ).forEach( function ( b ) { b.hidden = existing; } );
		var focusable = q( '.ck-as-pane[data-pane="' + name + '"] [data-lookup-input], .ck-as-pane[data-pane="' + name + '"] [data-paste-input]' );
		if ( focusable ) focusable.focus();
	}

	function ajaxAction( action, params ) {
		var body = new URLSearchParams();
		body.set( 'action', action );
		body.set( 'nonce', cfg().lookup_nonce || '' );
		Object.keys( params || {} ).forEach( function ( k ) { body.set( k, params[ k ] ); } );
		return window.fetch( cfg().ajax_url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		} ).then( function ( r ) { return r.json(); } );
	}

	function typeName( k ) {
		var o = typeOptions().filter( function ( t ) { return t[0] === k; } )[0];
		return o ? o[1].toLowerCase() : 'source';
	}
	function articleFor( w ) { return ( /^[aeiou]/i.test( w ) ? 'an ' : 'a ' ) + w; }

	function readPaste() {
		var box = q( '[data-paste-input]' );
		var txt = box ? String( box.value || '' ) : '';
		if ( ! txt.trim() ) { status( 'Paste a reference first.', true ); return; }
		var r = PasteParse.parse( txt );
		if ( r.kind === 'doi' || r.kind === 'isbn' || r.kind === 'pubmed' || r.kind === 'url' ) {
			var inp = q( '[data-lookup-input="' + r.kind + '"]' );
			if ( inp ) inp.value = r.value;
			doLookup( r.kind );
			return;
		}
		if ( r.kind !== 'reference' ) {
			status( 'That doesn\u2019t look like a reference. Try the URL or DOI tab, or fill in the details below.', true );
			return;
		}
		var f = r.fields;
		var note = r.many ? ' Only the first reference was read.' : '';
		fillReview( f );
		status( 'Read as ' + articleFor( typeName( f.source_type ) ) + '. Check the details below.' + note );
		if ( ! f.doi ) return;
		// A DOI in the reference: fill any gaps from the DOI record.
		var btn = q( '[data-paste-read]' );
		if ( btn ) btn.disabled = true;
		ajaxAction( 'citekit_lookup_doi', { doi: f.doi } ).then( function ( j ) {
			if ( ! j || ! j.success ) return;
			var d = metaToFields( j.data ), merged = {};
			Object.keys( f ).forEach( function ( k ) { merged[ k ] = f[ k ]; } );
			Object.keys( d ).forEach( function ( k ) { if ( d[ k ] && ! merged[ k ] ) merged[ k ] = d[ k ]; } );
			fillReview( merged );
			status( 'Read as ' + articleFor( typeName( merged.source_type ) ) + ', with missing details added from its DOI. Check them below.' + note );
		} ).catch( function () {} ).then( function () { if ( btn ) btn.disabled = false; } );
	}

	function doLookup( kind ) {
		var input = q( '[data-lookup-input="' + kind + '"]' );
		var val   = input ? String( input.value || '' ).trim() : '';
		if ( ! val ) { status( 'Enter a value first.', true ); return; }

		if ( kind === 'search' ) { doSearch( val ); return; }

		var actionMap = { url: 'citekit_lookup_url', doi: 'citekit_lookup_doi', isbn: 'citekit_lookup_isbn', pubmed: 'citekit_lookup_pubmed' };
		var paramMap  = { url: 'url', doi: 'doi', isbn: 'isbn', pubmed: 'pmid' };
		var p = {}; p[ paramMap[ kind ] ] = val;

		status( 'Fetching\u2026' );
		var btn = q( '[data-lookup="' + kind + '"]' );
		if ( btn ) btn.disabled = true;

		ajaxAction( actionMap[ kind ], p ).then( function ( j ) {
			if ( j && j.success ) {
				fillReview( metaToFields( j.data ) );
				status( ( j.data && j.data.notice ) || 'Found \u2014 review the details below.' );
			} else {
				status( ( j && j.data && j.data.message ) || 'Lookup failed.', true );
			}
		} ).catch( function () {
			status( 'Lookup failed \u2014 network error.', true );
		} ).then( function () {
			if ( btn ) btn.disabled = false;
		} );
	}

	function doSearch( qy ) {
		var box = q( '[data-results]' );
		if ( box ) box.innerHTML = '<div class="ck-as-hint">Searching\u2026</div>';
		status( '' );
		ajaxAction( 'citekit_lookup_search', { query: qy } ).then( function ( j ) {
			if ( ! j || ! j.success ) {
				if ( box ) box.innerHTML = '<div class="ck-as-hint">' + esc( ( j && j.data && j.data.message ) || 'Search failed.' ) + '</div>';
				return;
			}
			var items = j.data || [];
			if ( ! items.length ) { if ( box ) box.innerHTML = '<div class="ck-as-hint">No matches found.</div>'; return; }
			SEARCH_ITEMS = items;
			box.innerHTML = items.map( function ( r, i ) {
				var meta = ( ( r.authors || [] ).join( '; ' ) ) + ( r.year ? ' \u00b7 ' + r.year : '' ) + ( r.journal ? ' \u00b7 ' + r.journal : '' );
				return '<button type="button" class="ck-as-result" data-pick="' + i + '">' +
					'<span class="ck-as-result-t">' + esc( r.title || 'Untitled' ) + '</span>' +
					'<span class="ck-as-result-m">' + esc( meta ) + '</span></button>';
			} ).join( '' );
		} ).catch( function () {
			if ( box ) box.innerHTML = '<div class="ck-as-hint">Search failed \u2014 network error.</div>';
		} );
	}
	var SEARCH_ITEMS = [];

	function applyPreset( btn ) {
		qa( '.ck-as-preset' ).forEach( function ( b ) { b.classList.remove( 'on' ); } );
		btn.classList.add( 'on' );
		var set = function ( k, v ) { var el = q( '[data-ai="' + k + '"]' ); if ( el ) el.value = v; };
		set( 'tool', btn.getAttribute( 'data-tool' ) );
		set( 'company', btn.getAttribute( 'data-company' ) );
		set( 'url', btn.getAttribute( 'data-url' ) );
		set( 'model', btn.getAttribute( 'data-model' ) );
	}

	function useAi() {
		var get = function ( k ) { var el = q( '[data-ai="' + k + '"]' ); return el ? String( el.value || '' ).trim() : ''; };
		var tool = get( 'tool' ), model = get( 'model' ), company = get( 'company' );
		if ( ! tool && ! company ) { status( 'Enter the AI tool and company first.', true ); return; }
		var yr = '';
		var dm = /^(\d{4})/.exec( get( 'date' ) );
		if ( dm ) yr = dm[1];

		fillReview( {
			source_type: 'ai',
			author:      company,
			author_type: 'organization',
			title:       tool,
			model:       model,
			year:        yr,
			accessed:    get( 'date' ),
			url:         get( 'url' ),
			prompt:      get( 'prompt' )
		} );
		status( 'AI source ready \u2014 review the details below.' );
	}

	function commit( which ) {
		var f = gather();
		if ( ! f.title && ! f.author ) { status( 'Add a title or author first.', true ); return; }
		var finish = function () {
			if ( which === 'cite' && typeof OPTS.onCite === 'function' ) OPTS.onCite( f );
			else if ( typeof OPTS.onSave === 'function' ) OPTS.onSave( f );
			close();
		};
		if ( ! f.id ) { finish(); return; }
		// A custom ID must never overwrite an unrelated saved reference.
		var body = new URLSearchParams();
		body.set( 'action', 'citekit_check_citation_id' );
		body.set( 'nonce', cfg().box_nonce || '' );
		body.set( 'id', f.id );
		body.set( 'current', '' );
		status( 'Checking Citation ID…' );
		window.fetch( cfg().ajax_url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( d ) {
				if ( ! d || ! d.success ) { status( 'Could not validate this ID. Please try again.', true ); return; }
				var problem = d.data && d.data.status;
				if ( problem === 'taken' ) { status( 'That Citation ID already exists. Use Existing ID to cite it, or choose another.', true ); return; }
				if ( problem ) { status( 'Invalid Citation ID. Use letters, numbers, dots, dashes, underscores or colons.', true ); return; }
				finish();
			} ).catch( function () { status( 'Could not validate this ID. Please try again.', true ); } );
	}

	function citeExistingId() {
		var field = q( '[data-existing-id]' );
		var id = field ? field.value.trim() : '';
		if ( ! id || ! /^[A-Za-z0-9][A-Za-z0-9._:-]*$/.test( id ) ) { status( 'Enter a valid saved Citation ID.', true ); return; }
		if ( typeof OPTS.onExisting !== 'function' ) return;
		status( 'Finding saved reference…' );
		var root = window.wpApiSettings && window.wpApiSettings.root ? window.wpApiSettings.root : '/wp-json/';
		var request = window.wp && window.wp.apiFetch
			? window.wp.apiFetch( { path: '/citekit/v1/references/' + encodeURIComponent( id ) } )
			: window.fetch( root + 'citekit/v1/references/' + encodeURIComponent( id ), { credentials: 'same-origin', headers: { 'X-WP-Nonce': window.wpApiSettings ? window.wpApiSettings.nonce : '' } } ).then( function ( r ) { if ( ! r.ok ) throw new Error( 'Not found' ); return r.json(); } );
		request.then( function ( ref ) {
			if ( ! ref || ! ref.uuid ) { status( 'No saved reference has that ID.', true ); return; }
			OPTS.onExisting( ref );
			close();
		} ).catch( function () { status( 'No saved reference has that ID, or it could not be loaded.', true ); } );
	}

	function saveToLibrary( f, cb ) {
		var uuid = f.id || f.uuid || genId();
		var body = new URLSearchParams();
		body.set( 'action', 'citekit_save_citation' );
		body.set( 'nonce', cfg().box_nonce || '' );
		body.set( 'uuid', uuid );
		[ 'author', 'author_type', 'title', 'year', 'url', 'source_type', 'journal', 'journal_abbrev',
		  'volume', 'issue', 'pages', 'publisher', 'place', 'editor', 'editor_type', 'edition', 'doi',
		  'model', 'prompt', 'accessed', 'version', 'number', 'genre',
		  'issued', 'isbn', 'issn', 'pmid', 'language' ].forEach( function ( k ) {
			body.set( k, f[ k ] || '' );
		} );
		ROLES.forEach( function ( r ) { if ( typeof f[ r ] === 'string' ) body.set( r, f[ r ] ); } );
		window.fetch( cfg().ajax_url, {
			method: 'POST', credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString()
		} ).then( function ( r ) { return r.json(); } )
		  .then( function ( d ) { if ( cb ) cb( d && d.success ? uuid : false, d ); } )
		  .catch( function () { if ( cb ) cb( false ); } );
	}

	function onClick( e ) {
		var t;
		if ( ( t = e.target.closest( '[data-as="close"]' ) ) ) { close(); return; }
		if ( ( t = e.target.closest( '.ck-as-tab' ) ) ) { activateTab( t.getAttribute( 'data-tab' ) ); return; }
		if ( ( t = e.target.closest( '[data-lookup]' ) ) ) { doLookup( t.getAttribute( 'data-lookup' ) ); return; }
		if ( ( t = e.target.closest( '[data-paste-read]' ) ) ) { readPaste(); return; }
		if ( ( t = e.target.closest( '.ck-as-preset' ) ) ) { applyPreset( t ); return; }
		if ( ( t = e.target.closest( '[data-ai-use]' ) ) ) { useAi(); return; }
		if ( ( t = e.target.closest( '[data-pick]' ) ) ) {
			var it = SEARCH_ITEMS[ +t.getAttribute( 'data-pick' ) ];
			if ( it ) { fillReview( metaToFields( it ) ); status( 'Selected \u2014 review the details below.' ); }
			return;
		}
		if ( ( t = e.target.closest( '[data-existing-cite]' ) ) ) { citeExistingId(); return; }
		if ( ( t = e.target.closest( '[data-commit]' ) ) ) { commit( t.getAttribute( 'data-commit' ) ); return; }
	}

	function onChange( e ) {
		if ( e.target.closest( '[data-field="source_type"]' ) ) applyTypeVisibility();
		// Retitling or repointing the reference makes it a different source: drop what the lookup found for the old one.
		if ( e.target.closest( '[data-field="title"], [data-field="url"], [data-field="doi"]' ) ) CARRY = {};
	}

	function open( opts ) {
		build();
		OPTS = opts || {};

		q( '[data-status]' ).textContent = '';
		q( '[data-status]' ).className = 'ck-as-status';
		q( '[data-results]' ).innerHTML = '';
		SEARCH_ITEMS = [];
		qa( '[data-lookup-input], [data-paste-input], [data-existing-id], [data-custom-id]' ).forEach( function ( i ) { i.value = ''; } );
		fillReview( {} );
		var existingTab = q( '[data-existing-tab]' );
		if ( existingTab ) existingTab.hidden = !( OPTS.context === 'editor' && typeof OPTS.onExisting === 'function' );
		activateTab( OPTS.tab || 'paste' );

		q( '#ck-as-title' ).textContent = OPTS.title || 'Add source';
		var citeBtn = q( '[data-cite-btn]' );
		if ( citeBtn ) citeBtn.style.display = ( OPTS.context === 'editor' && typeof OPTS.onCite === 'function' ) ? '' : 'none';
		var saveBtn = q( '[data-commit="save"]' );
		if ( saveBtn ) saveBtn.classList.toggle( 'ck-as-btn-primary', ! ( OPTS.context === 'editor' && typeof OPTS.onCite === 'function' ) );

		DRAWER.scrim.classList.add( 'open' );
		DRAWER.wrap.classList.add( 'open' );
	}

	function close() {
		if ( ! DRAWER ) return;
		DRAWER.scrim.classList.remove( 'open' );
		DRAWER.wrap.classList.remove( 'open' );
	}

	window.CiteKitAddSource = { open: open, close: close, saveToLibrary: saveToLibrary, parse: PasteParse.parse };
} )();
