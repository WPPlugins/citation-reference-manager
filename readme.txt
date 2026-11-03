=== Reference Manager for WordPress with Footnotes, Citations, Bibliographies, Tooltips and Glossary ===
Contributors: writerspress, freemius
Tags: footnotes, citations, bibliographies, tooltips, glossary
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 4.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add sources from DOI, ISBN, PubMed, YouTube and more, then publish citations, footnotes, bibliographies, tooltips and glossaries.

== Description ==

[Documentation](https://citekit.com/docs/reference-manager-for-wordpress/) | [Live Demo](https://citekit.com/reference-manager-for-wordpress/demo/) | [Shortcodes & Blocks Reference](https://citekit.com/wordpress-shortcode-reference-sheet/) | [Changelog](https://citekit.com/changelog/reference-manager-for-wordpress/) | [Support](https://citekit.com/support/)

Add and maintain sources in WordPress from DOI, ISBN, PubMed, YouTube and more, then publish citations, footnotes and bibliographies from your reference library. Add tooltips and glossaries to define and connect terminology across your content.

CiteKit keeps the source information behind your published content in WordPress, so references can be checked, corrected and used to generate citations, bibliographies and citation metadata throughout the site.

**🧩 Simple footnotes when that's all you need. Complete reference management when you need more.**

Activate what you need. Disable what you don't. Under CiteKit → Modules, switch on Footnotes, Tooltips, References (the Reference Library, citations, bibliographies and citation styles), Reference Sets, Glossary and the Browser extension one by one, or pick a preset: **Footnotes only** for numbered footnotes with no library, styles or bibliographies to set up, or **Complete toolkit** for everything. A module that is switched off loads none of its code, editor controls, admin screens or scheduled jobs. Its data is kept, content already published with it keeps showing, and switching it back on brings it back as it was.

**🎯 Built for content that cites its sources:**

* Research and academic blogs
* Health, medical, and nutrition sites citing studies and clinical guidelines
* Legal, policy, and government-focused publishers
* Finance and business analysis
* Product reviews and comparison sites
* Independent publishers and journalists
* AI-assisted content teams that need real, verifiable sources
* Agencies managing citations across many client sites

**📚 It includes:**

* **Reference Library** — keep source records in one library across your WordPress site. Search and filter references, see which published posts use them and which are cited only in drafts, and clean out empty references nothing cites in one click.
* **Source lookup, pasting and manual entry** — look up sources using URLs and YouTube links, DOIs, ISBNs, PubMed IDs, or title search; paste a reference written in APA, MLA, Chicago, Harvard, IEEE, Vancouver or ABNT style and have it split into its details; or enter one by hand. Every detail can be reviewed and edited before the reference is saved.
* **Source types for online publishing** — web pages, journal articles, books and chapters, reports, news, theses, datasets and standards, plus videos, social posts, wiki articles and code repositories, films, TV episodes, podcast episodes, music recordings and audiobooks. Each records what identifies the exact version cited, from a DOI to a wiki revision id to a commit, or a series, season and episode.
* **Reference import and export** — import existing references from BibTeX, RIS, or CSL-JSON and export CiteKit references back into those formats for use in other reference-management and publishing systems. References already in your library are recognised by DOI, PubMed ID or ISBN and skipped, so importing twice doesn't create duplicates.
* **Multiple citation styles** — publish references using APA, MLA, Chicago Author-Date, Chicago Notes-Bibliography, Harvard, IEEE, Vancouver, AMA, Nature, or Web-Native. Author-date styles cite as (Smith, 2024) in the text; numbered styles cite as [1] or a superscript number. Choose one style for the whole site; each style uses its standard bibliography heading unless you set your own.
* **Reference Sets** — make named, reusable groups of references from your library, such as My Publications, Selected Publications, a course reading list or a project's sources, and show one anywhere with `[reference_set id="my-publications"]` or the Reference Set block. Order a set by hand or by newest, oldest, title or author, and group it by year or source type. A reference can be in any number of sets, and editing it in the library updates every set it's in.
* **Reference reuse** — cite the same source from multiple posts while maintaining one underlying source record instead of duplicating its metadata throughout the site.
* **Structured creators** — record each author or editor as a person or an organization, so institutional names are published whole and personal names are inverted or initialised as the citation style requires. Films, broadcasts, podcasts, recordings and audiobooks also record directors, writers, producers, performers, hosts, composers and narrators.
* **CiteBox** — every source a post cites, listed under the editor as it will appear in the bibliography, with missing details flagged. Open any of them to fill in or correct its details, or rename its citation ID across every post that uses it. Works in the block editor, the classic editor, Divi and other page builders.
* **Citation link checker** — check the URLs attached to references and see which still work, which are dead, which sites wouldn't answer the check, and which are still unchecked. Checks run a few links at a time and pick up where they stopped.
* **Portable references and citations** — content created outside WordPress can carry structured source data with it, allowing CiteKit to reconstruct and reuse the corresponding Reference Library records when the content is published.

**✍️ CiteKit Reference Manager for WordPress also includes additional publishing features:**

* **Citations** — insert inline citations connected to structured references throughout WordPress content.
* **Bibliographies** — generate formatted, backlinked bibliographies from the references cited in a post, with configurable headings and citation styles.
* **Footnotes** — add numbered footnotes with hover previews and publish a complete numbered footnote list.
* **Tooltips** — add inline definitions, explanations, and asides using dashed or dotted terms or superscript symbols, with the explanatory content displayed on hover.
* **Glossary** — maintain a separate structured terminology library containing terms, definitions, aliases, concepts, related terms, examples, and URLs; import and export glossary data; promote tooltip definitions into reusable glossary terms; and publish a glossary or an index of it. Glossary terms are published with schema.org DefinedTermSet data.
* **Glossary term pages** — give every term its own URL under the glossary page, with a definition, aliases, related terms, examples and source links. Renamed terms redirect from their old URL, removed terms redirect to the glossary page, and addresses that never existed return a proper 404.
* **Glossary SEO** — per-term titles, meta descriptions, canonical URLs, Open Graph tags and schema.org DefinedTerm data, with sitemap entries for every term. Works with WordPress core sitemaps, Yoast SEO and Rank Math.
* **Glossary auto-linking** — optional: switch it on and the first mention of a term in your content links to its glossary entry, skipping headings, existing links and code. Links are added as the page renders, so switching it off puts everything back.
* **Glossary search and A–Z** — filter a long glossary as you type and jump to a letter, without leaving the page.
* **Linked tooltips** — a tooltip linked to a glossary term shows the term's current definition, so editing the term once updates every tooltip linked to it.

== ⭐ CiteKit Premium ==

* **Custom Citation Style Builder** — build your own in-text and bibliography formats (author order, punctuation, italics, separators) with a live preview, applied site-wide, per post type, or per post.
* **Multi-style switching** — give any post, or any one bibliography, its own citation style instead of one style for the whole site.
* **Global reference editing** — edit a reference in your Reference Library and the change propagates to every post that cites it.
* **Reference Tags** — label references with tags such as My Publication, Methods or Project Alpha, right in the Reference Library's details panel; filter the library by tag, rename or delete a tag everywhere at once, and add `tags="…"` to `[cite]` shortcodes you import. Tags travel in CiteKit's CSL-JSON export and as keywords in BibTeX and RIS. If Premium lapses, your tags are kept and come back when you renew.
* **In-post reference search** — search your Reference Library and insert a predefined reference right from the post editor.
* **Custom post type support** — use CiteKit on all posts, pages, and custom post types, and apply a custom-built citation style per post.
* **Citation schema** — publish schema.org / JSON-LD data for the sources a post cites, switched on per post, so search engines and other tools can read the citation metadata.
* **Rich footnotes & tooltips** — a native rich footnote and tooltip editor: add formatting, links, lists, images, alt text, and captions directly in WordPress, without writing custom markup.
* **Glossary sync from Google Sheets** — keep the glossary in a sheet and let the site follow it on a schedule. Every sync is all or nothing: a broken row never takes the live glossary down, and you get the line number that caused it.
* **Multiple glossaries** — run more than one glossary, each with its own page, URLs, sync source and structured data — a glossary per brand, per section, or per language.
* **Glossary term control** — formatted definitions and images on term pages, a per-term SEO title and description, auto-linking rules per post type, and a report of which posts use which terms.

== 🧱 CiteKit Blocks & Formats ==

Four blocks in the CiteKit category of the block inserter:

**Bibliography by CiteKit** — the formatted, backlinked bibliography for the current post.

**Reference Set** — one of your Reference Sets, such as a publication list or reading list, with its own sort and grouping.

**Footnotes by CiteKit** — the numbered footnote list collected from earlier in the post, with hover previews and integration with the rest of the plugin.

**Glossary by CiteKit** — publish the site's glossary as a full term list or index.

Three buttons on the Paragraph block toolbar — **Cite**, **Tooltip**, and **Footnote**. In headings, lists, quotes and tables, use the `[cite]`, `[tooltip]` and `[footnote]` shortcodes.

== ⚙️ Try These Free Tools from CiteKit ==

Use CiteKit's free browser tools to find source information, generate citations and bibliographies, check citation links and create citation schema.

* [Bibliography Generator](https://citekit.com/bibliography-generator/)
* [Citation Generator](https://citekit.com/citation-generator/)
* [Citation Link Checker](https://citekit.com/citation-link-checker/)
* [Citation Schema Generator](https://citekit.com/citation-schema-generator/)

== 🔌 External Services ==

CiteKit Reference Manager can look up source details for you instead of making you type them. Each lookup is something you start, in the admin, by pasting a URL, DOI, ISBN or PubMed ID, or by searching. Nothing is sent from the front end of your site, and no personal data or site data is transmitted — only the identifier you entered.

**Crossref** — when you add a source by DOI or by a link that contains one, search by title, or add a web page that states its DOI but not its authors, date or type of work, the DOI or your search text is sent to `api.crossref.org` to retrieve the work's title, authors, journal and publication date.
[Privacy policy](https://www.crossref.org/operations-and-sustainability/privacy/)

**Open Library (Internet Archive)** — when you add a source by ISBN, the ISBN is sent to `openlibrary.org` to retrieve the book's title, authors and publisher.
[API documentation](https://openlibrary.org/developers/api) · [Terms of use](https://archive.org/about/terms)

**Google Books** — when an ISBN is not found at Open Library, the ISBN is sent to `www.googleapis.com/books` as a fallback for the same details.
[Terms of service](https://developers.google.com/books/terms) · [Privacy policy](https://policies.google.com/privacy)

**NCBI E-utilities (PubMed)** — when you add a source by PubMed ID or by a `pubmed.ncbi.nlm.nih.gov` link, the PMID is sent to `eutils.ncbi.nlm.nih.gov` to retrieve the article's title, authors and journal.
[Website and data usage policies](https://www.ncbi.nlm.nih.gov/home/about/policies/)

**YouTube** — when you add a source whose URL is a YouTube video, that URL is sent to YouTube's oEmbed endpoint at `www.youtube.com` to retrieve the video title and channel.
[Terms of service](https://www.youtube.com/t/terms) · [Privacy policy](https://policies.google.com/privacy)

**Web pages you add or check** — when you add a source by URL, your site requests that page directly to read its citation metadata. The link checker does the same for sources already in your library, to report which links no longer resolve. These requests go to whatever address you saved. A `doi.org` or PubMed link is looked up at Crossref or PubMed as described above; for any other address no third party is involved.

**CiteKit.com** — the **What's New with CiteKit** box on the Dashboard, shown to administrators, reads the latest release notes and the five newest blog posts from the public pages of `citekit.com`, at most twice a day. The request sends nothing about your site, its users or its content. Hide the box under **Screen Options** on the Dashboard.
[Privacy policy](https://citekit.com/privacy/)

**Freemius** — the plugin's licensing and update service. It is contacted for licence checks, updates and, if you choose to buy, checkout. It also handles the optional opt-in; if you skip the opt-in, no account data is shared.
[Terms of service](https://freemius.com/terms/) · [Privacy policy](https://freemius.com/privacy/)

== ❓ Frequently Asked Questions ==

= Can I reuse the same reference across multiple posts? =

Yes. The same reference can be reused across multiple posts without duplicating the underlying source metadata.

= What is the difference between a tooltip and a glossary term? =

A tooltip is the contextual presentation of a definition in one article. A glossary term is a reusable structured terminology record for the whole site. Tooltip definitions can be promoted into reusable glossary terms.

= What is the difference between a tooltip and a footnote? =

Tooltips are inline definitions or explanations that appear on hover only. Footnotes are numbered notes that appear both on hover and in a full list at the end of the post. Citations, by contrast, connect claims or passages to external sources represented by CiteKit references. The **Getting Started page** inside your CiteKit admin includes a "What's the difference?" section that explains each feature side-by-side with examples.

= How are footnotes numbered? =

Footnotes are auto-numbered in order of appearance within each post, starting from 1. Numbering is per-post — each post has its own footnote sequence. Footnotes are distinct from citations: citations are marked the way your citation style asks, such as [1] or (Smith, 2024), while footnotes use superscript numbers like ¹. In Chicago Notes-Bibliography, citations become footnotes and share the same numbering.

= What's the difference between the Footnotes by CiteKit block and WordPress's built-in Footnotes block? =

WordPress includes native footnotes for straightforward numbered notes. CiteKit footnotes add hover previews, custom heading control, and integration with CiteKit's other publishing features. If WordPress core footnotes already cover what you need, you can continue using them; CiteKit's footnotes are useful when you want the additional display and publishing workflow features.

= Does each glossary term get its own page? =

Yes. Terms are published as pages under your glossary page — for example /glossary/open-access/ — with their definition, aliases, related terms and sources, plus schema.org DefinedTerm data and a sitemap entry. Rename a term and its old URL redirects to the new one.

= Do glossary terms create posts in my database? =

No. Terms live in CiteKit's own tables and their pages are served by CiteKit, so your posts list, categories and search results stay exactly as they are. Deactivating the plugin removes the term URLs without leaving orphaned posts behind.

= Can the first mention of a term link to the glossary automatically? =

Yes. Turn on auto-linking under Glossary → Settings and the first mention of each term in your content links to it, skipping headings, existing links and code. It is off until you switch it on, and switching it off restores every page exactly as it was — links are added as the page renders, never written into your content. Which post types it runs on, how many mentions to link and which elements to skip are configurable in CiteKit Premium.

= Can I use CiteKit just for footnotes? =

Yes. Choose **Footnotes only** under CiteKit → Modules, or when CiteKit first asks how you'll use it. You get the footnote button, the Footnotes block and the `[footnote]` shortcode, with no Reference Library, citation styles or bibliographies to set up. Switch on References later and everything else is there.

= What happens to my content if I switch a module off? =

It stays exactly as it is. Citations, footnotes, tooltips, bibliographies and glossaries already in your posts keep showing; only the editor controls, admin screens and background work for that module go. Nothing is deleted, and switching the module back on restores its settings. Deleting the plugin is separate: your data is removed only if you chose that under Settings → Data & Privacy.

= Can I list references that aren't cited in a post, like my publications? =

Yes. Under **CiteKit → Reference Sets**, make a set, pick its references from your library and choose how it's ordered and grouped, then show it with `[reference_set id="…"]` or the Reference Set block. `[bibliography]` keeps listing only the sources a post cites.

= Is this a replacement for Zotero or EndNote? =

No. CiteKit is optimised for WordPress publishing workflows, not full academic reference management.

= Which citation styles are included? =

Web-Native, APA, MLA, Chicago Author-Date, Chicago Notes-Bibliography, Harvard, IEEE, Vancouver, AMA and Nature, all in the free version. New sites start with Web-Native. CiteKit Premium lets one post or one bibliography use a different style from the rest of the site, and lets you build your own.

= Is there a limit on references? =

The free version stores up to 500 references; existing references keep working if you reach it. CiteKit Premium removes the limit. Glossary terms don't count towards it.

= Does CiteKit support custom post types? =

Posts and pages are supported in the free version. Custom post type support is available in CiteKit Premium.

== Screenshots ==

1. The Reference Library, with a reference's details open in the side panel.
2. Citations, a hover tooltip and footnotes in a published post.
3. The footnotes list and bibliography, shown in the Web-Native style.
4. Inserting a citation from the paragraph toolbar in the block editor.
5. CiteBox below the editor, with one source open for editing.
6. Pasting a formatted reference into Add source fills in its details.
7. Glossary terms with their definitions and concepts.
8. Custom post types, and the option to delete all citation data on uninstall.
