=== Reference Manager with Footnotes, Citations, Bibliographies, Tooltips and Glossary ===
Contributors: writerspress, freemius
Tags: footnotes, citations, bibliography, google docs, glossary
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 4.7.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add sources from DOI, ISBN, PubMed, YouTube and more, then publish citations, footnotes, bibliographies, tooltips and glossaries.

== Description ==

[Documentation](https://citekit.com/docs/reference-manager-for-wordpress/) | [Live Demo](https://citekit.com/reference-manager-for-wordpress/demo/) | [Shortcodes & Blocks Reference](https://citekit.com/wordpress-shortcode-reference-sheet/) | [Changelog](https://citekit.com/changelog/reference-manager-for-wordpress/) | [Support](https://citekit.com/support/)

Add and maintain sources in WordPress from DOI, ISBN, PubMed, YouTube and more, then publish citations, footnotes and bibliographies from your reference library. Add tooltips and glossaries to define and connect terminology across your content.

CiteKit keeps the source information behind your published content in WordPress, so references can be checked, corrected and used to generate citations, bibliographies and citation metadata throughout the site.

**🧩 Simple footnotes when that's all you need. Complete reference management when you need more.**

Activate what you need. Disable what you don't. Under CiteKit → Modules, switch on Footnotes, Tooltips, References (the Reference Library, citations, bibliographies and citation styles), Reference Sets, Glossary and Integrations one by one, or pick a preset: **Footnotes only** for numbered footnotes with no library, styles or bibliographies to set up, or **Complete toolkit** for everything. A module that is switched off loads none of its code, editor controls, admin screens or scheduled jobs. Its data is kept, content already published with it keeps showing, and switching it back on brings it back as it was.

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

* **Reference Library** — keep source records in one library across your WordPress site. Search and filter references, see which published posts use them and which are cited only in drafts, and clean out empty references nothing cites in one click. Edit any reference right in the library, including ones no post cites yet, and the change shows in every post that cites it.
* **Cite while you write** — paste a DOI, ISBN, PubMed ID or link from the post editor's Cite button and click **Add & cite**: the source is looked up, saved to your Reference Library and cited at your cursor in one step, with no library to set up first. **Add to library** saves it for later instead.
* **Source lookup, pasting and manual entry** — look up sources using URLs and YouTube links, DOIs, ISBNs, PubMed IDs, or title search; paste a reference written in APA, MLA, Chicago, Harvard, IEEE, Vancouver or ABNT style and have it split into its details; or enter one by hand. Every detail can be reviewed and edited before the reference is saved.
* **Source types for online publishing** — web pages, journal articles, books and chapters, reports, news, theses, datasets and standards, plus videos, social posts, wiki articles and code repositories, films, TV episodes, podcast episodes, music recordings and audiobooks. Each records what identifies the exact version cited, from a DOI to a wiki revision id to a commit, or a series, season and episode.
* **Reference import and export** — import existing references from BibTeX, RIS, or CSL-JSON and export CiteKit references back into those formats for use in other reference-management and publishing systems. References already in your library are recognised by DOI, PubMed ID or ISBN and skipped, so importing twice doesn't create duplicates.
* **Multiple citation styles** — publish references using APA, MLA, Chicago Author-Date, Chicago Notes-Bibliography, Harvard, IEEE, Vancouver, AMA, Nature, or Web-Native. Author-date styles cite as (Smith, 2024) in the text; numbered styles cite as [1] or a superscript number. Choose one style for the whole site; each style uses its standard bibliography heading unless you set your own.
* **Extended and custom citation styles** — connect your site in Settings under Bibliography to browse thousands of Citation Style Language (CSL) styles, or upload your own independent `.csl` file (up to 200 KB), such as a publisher or institutional house style. Preview formatted references, select the style language, and save your citation style selection automatically. Extended and custom styles are available in Free and Premium through the CiteKit citation service, with up to 50 renders per day in Free and 1,000 in Premium. The 10 built-in styles work locally without these limits.
* **Reference Sets** — make named, reusable groups of references from your library, such as My Publications, Selected Publications, a course reading list or a project's sources, and show one anywhere with `[reference_set id="my-publications"]` or the Reference Set block. Order a set by hand or by newest, oldest, title or author, and group it by year or source type. A reference can be in any number of sets, and editing it in the library updates every set it's in.
* **Reference reuse** — cite the same source from multiple posts while maintaining one underlying source record instead of duplicating its metadata throughout the site.
* **Structured creators** — record each author or editor as a person or an organization, so institutional names are published whole and personal names are inverted or initialised as the citation style requires. Films, broadcasts, podcasts, recordings and audiobooks also record directors, writers, producers, performers, hosts, composers and narrators.
* **CiteBox** — every source a post cites, listed under the editor as it will appear in the bibliography, with missing details flagged. Open any of them to fill in or correct its details, or rename its citation ID across every post that uses it. Works in the block editor, the classic editor, Divi and other page builders.
* **Roles and permissions** — choose what each role can do in every module, from adding footnotes and citing sources to opening the Reference Library, editing other people's references, looking after Reference Sets and editing the glossary. Authors can fix the references they added and own the Reference Sets they make; Editors can look after everything.
* **Citation link checker** — check the URLs attached to references and see which still work, which are dead, which sites wouldn't answer the check, and which are still unchecked. Checks run a few links at a time and pick up where they stopped.
* **Portable references and citations** — content created outside WordPress can carry structured source data with it, allowing CiteKit to reconstruct and reuse the corresponding Reference Library records when the content is published.

**✍️ CiteKit Reference Manager for WordPress also includes additional publishing features:**

* **Citations** — insert inline citations connected to structured references throughout WordPress content.
* **Bibliographies** — generate formatted, backlinked bibliographies from the references cited in a post, with configurable headings and citation styles.
* **Footnotes** — add numbered footnotes with hover and keyboard previews, notes that open in the text on phones, and a complete numbered footnote list that prints in full. Footnotes in TablePress tables and other embedded content join the same numbering and list, and every part of a footnote can be restyled with CSS custom properties.
* **Footnotes from other plugins** — show footnotes written for the footnotes plugin `((Note))`, Footnotes Made Easy or Easy Footnotes as CiteKit footnotes, without changing your posts.
* **Tooltips** — add inline definitions, explanations, and asides using dashed or dotted terms or superscript symbols, with the explanatory content displayed on hover.
* **Glossary** — maintain a separate structured terminology library containing terms, definitions, aliases, concepts, related terms, examples, and URLs; import and export glossary data; promote tooltip definitions into reusable glossary terms; and publish a glossary or an index of it. Glossary terms are published with schema.org DefinedTermSet data.
* **Glossary term pages** — give every term its own URL under the glossary page, with a definition, aliases, related terms, examples and source links. Renamed terms redirect from their old URL, removed terms redirect to the glossary page, and addresses that never existed return a proper 404.
* **Glossary SEO** — per-term titles, meta descriptions, canonical URLs, Open Graph tags and schema.org DefinedTerm data, with sitemap entries for every term. Works with WordPress core sitemaps, Yoast SEO and Rank Math.
* **Glossary auto-linking** — optional: switch it on and the first mention of a term in your content links to its glossary entry, skipping headings, existing links and code. Links are added as the page renders, so switching it off puts everything back.
* **Glossary search and A–Z** — filter a long glossary as you type and jump to a letter, without leaving the page.
* **Linked tooltips** — a tooltip linked to a glossary term shows the term's current definition, so editing the term once updates every tooltip linked to it.
* **Editor toolbar** — Cite, Tooltip and Footnote buttons on the Paragraph block toolbar. In headings, lists, quotes and tables, use the `[cite]`, `[tooltip]` and `[footnote]` shortcodes.
* **Writing with $ commands** — type `$cite(id)`, `$note(text)`, `$tooltip(term:definition)`, `$term(id)`, `$refs(id)`, `$glossary(id)`, `$footnotes` or `$bibliography` as you write, or paste a draft that uses them, and CiteKit turns each one into the citation, footnote, tooltip or block it stands for. A command whose ID isn't found is left as you typed it.

== Google Docs publishing and integrations ==

CiteKit Citations Bibliography WordPress Publisher combines document authoring and Publisher commands in the V6 Google Docs add-on. Publisher mode can send new posts or pages with structured citations, footnotes and supported images to an HTTPS WordPress site. Enable the References and Integrations modules on the destination.

1. Open CiteKit → Integrations (or your profile's CiteKit Integrations screen if you are not an administrator).
2. Under Generate a CiteKit publishing key, name the connection and select the permitted operations. Copy the key when it appears; it is displayed only once and expires in 90 days.
3. In the add-on's Publisher tab, choose Submit to WordPress and enter the site URL and publishing key. No Application Password or WordPress username is required.
4. Select the post type, status and title, preview the submission, and confirm. Start with a draft. The requested CSL style must be supported on the receiving site. Free sites use their site-wide style; authorized Premium users may select a supported per-post style.

Publishing keys authorize only publication creation and explicitly permitted reference imports or media uploads. Immediate publication requires an explicit permission and a WordPress account with publishing rights. Existing posts cannot be replaced through this endpoint. Revoke unused keys in Integrations. Browser extension connection keys remain separate and continue to authorize reference transfers only.

Your site retains imported reference records; matching site records remain authoritative. Reference sets and glossary terms must already exist on the destination. CiteKit-managed document citations and supported native Google Docs footnotes (text, links and CiteKit citations) are converted during publication; unsupported document elements must be converted manually. Images are transferred in 256 KiB chunks with integrity checks and temporary, scoped storage; incomplete chunks expire after one hour and are removed by scheduled cleanup. If a submission fails after partial import, check WordPress before retrying. The add-on transfers content and source metadata only when the user confirms submission. CiteKit Cloud is not required.

== ⭐ CiteKit Premium ==

* **Multi-style switching** — give any post, or any one bibliography, its own citation style instead of one style for the whole site.
* **Reference Tags** — label references with tags such as My Publication, Methods or Project Alpha, right in the Reference Library's details panel; filter the library by tag, rename or delete a tag everywhere at once, and add `tags="…"` to `[cite]` shortcodes you import. Tags travel in CiteKit's CSL-JSON export and as keywords in BibTeX and RIS. If Premium lapses, your tags are kept and come back when you renew.
* **In-post reference search** — search your Reference Library and insert a predefined reference right from the post editor.
* **Custom post type support** — use CiteKit on all posts, pages, and custom post types.
* **Publish to enabled custom post types** — submit referenced publications from Google Docs to enabled custom post types, subject to publishing key permissions and WordPress user capabilities.
* **Citation schema** — publish schema.org / JSON-LD data for the sources a post cites, switched on per post, so search engines and other tools can read the citation metadata.
* **Rich footnotes & tooltips** — a native rich footnote and tooltip editor: add formatting, links, lists, images, alt text, and captions directly in WordPress, without writing custom markup.
* **Glossary sync from Google Sheets** — keep the glossary in a sheet and let the site follow it on a schedule. Every sync is all or nothing: a broken row never takes the live glossary down, and you get the line number that caused it.
* **Multiple glossaries** — run more than one glossary, each with its own page, URLs, sync source and structured data — a glossary per brand, per section, or per language.
* **Glossary term control** — formatted definitions and images on term pages, a per-term SEO title and description, auto-linking rules per post type, and a report of which posts use which terms.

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

**CiteKit Citator (api.citekit.com)** — only if you connect the site under **Settings → More styles** and choose a style from the CSL style repository. Connecting sends one request signed with the site's Freemius installation key; the key itself is not sent, only the Freemius install ID and the site's address, and CiteKit checks them with Freemius. After that, each bibliography or reference list in a More style sends the bibliographic details of its references (title, authors, date, publication, identifiers and similar fields) to `api.citekit.com` to be formatted, in the background, when the list is new or one of its references changes. For a post's bibliography the request also lists which of those references each citation in the post names, in order, so the in-text citations can be formatted too. You can also upload your own .csl style file; it is kept on your site and sent with each of those requests so it can be applied. No post content, visitor data or user data is sent. The built-in citation styles never contact this service. Disconnect at any time under **Settings → More styles**.
[Terms of service](https://citekit.com/terms/) · [Privacy policy](https://citekit.com/privacy/)

**GitHub** — only when you choose **load the full list** under **Settings → More styles**, your site requests the public list of style files in the Citation Style Language repository from `api.github.com`, so you can search the styles by ID. Nothing about your site is sent.
[Terms of service](https://docs.github.com/en/site-policy/github-terms/github-terms-of-service) · [Privacy statement](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement)

**Freemius** — the plugin's licensing and update service. It is contacted for licence checks, updates and, if you choose to buy, checkout. It also handles the optional opt-in; if you skip the opt-in, no account data is shared.
[Terms of service](https://freemius.com/terms/) · [Privacy policy](https://freemius.com/privacy/)

The optional linked CiteKit badge is disabled until enabled in Settings. If an approved Freemius referral URL is saved, the badge uses a site-local redirect to that URL. Publishers are responsible for clearly disclosing their affiliate relationship to readers where required. Referral and campaign parameters are sent only when a reader follows the link. Existing logo preferences do not enable linked badges automatically.


== Screenshots ==

1. The Reference Library, with a reference's details open in the side panel.
2. Citations, a hover tooltip and footnotes in a published post.
3. The footnotes list and bibliography, shown in the Web-Native style.
4. Inserting a citation from the paragraph toolbar in the block editor.
5. CiteBox below the editor, with one source open for editing.
6. Pasting a formatted reference into Add source fills in its details.
7. Glossary terms with their definitions and concepts.
8. Custom post types, and the option to delete all citation data on uninstall.
9. Extended citation styles and custom CSL uploads, with a formatted preview and language selection.
