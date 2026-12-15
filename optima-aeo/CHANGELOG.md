# Changelog

## 0.2.14.2 (2026-12-09)

- Optima admin kit 1.11.0.0 (Joy, 2026-12-09): each group's screens open with one line on what is in that group; Spam protection and Accessibility sit under Site health, Privacy and terms under Content, Change log and the law approvals in the Inbox; Events sit under Content and Members and Partners under People, with their own small row of screens; Optima tools opens on Updates, with its screens under Keep it updated, Set up and Data; a calmer look (white cards on the light canvas, fewer borders, status as a colored dot and a word).
- Optima admin kit 1.11.0.0, Messages (Joy, 2026-12-15): the notices printed above an Optima screen (other plugins', Optima Core's staging notice, WordPress's own) sit in one closed "Messages (N)" fold under the title, with a red dot and "1 needs a look" when one is an error. A success notice from what was just done, and anything the screen prints itself, stay in view.
- Optima admin kit 1.11.0.0, the Recon look (Sean via Joy, 2026-12-15): every Optima screen opens with one white header strip like Recon's (the group as a small mono eyebrow beside the official Optima logo, a bold title and one lede; the client's name, when the versions were last checked and the Find box on the right; the tab row along its foot), replacing the navy band. White cards with a hairline and a soft shadow, mono labels and column heads, and status pills (green good, gold caution, red fix). WordPress stays WordPress: its sidebar, admin bar and stock screens are untouched, and inside Optima screens its fields, checkboxes, selects and button shapes are WordPress's own (only the primary button is azure). The kit no longer loads web fonts; it names them.

## 0.2.14.1 (2026-12-02)

- Optima admin kit 1.9.0.0: the Build menu item is now Optima tools, under an "Optima team" label that only operators see (it takes the sidebar's own colors). On the Optima tools screens, their screens are a list on the left instead of a row of tabs; narrow screens keep the row. A white-label site reads "Web team" and "Build tools".

## 0.2.14.0 (2026-11-23)

Brought in from 0.2.4 to 0.2.14:
- **One FAQ system in the schema.** With Optima Core active, a page's questions and answers now go into Core's schema graph (the `optima_schema_graph` filter) instead of a second FAQPage block in the footer. On a page Core already describes as an FAQ page (the FAQ hub or an editable page), the questions join Core's FAQPage, skipping any it already asks, so a page never carries two FAQPage entries. The FAQ entry also carries the page's name, its about and isPartOf links, and its published and last-changed dates. Without Optima Core, or when a theme writes its own head, the separate block prints exactly as before, still encoded with JSON_HEX_TAG. The answers visitors see do not change.
- **Page titles as plain text in the schema.** The FAQ entry's name is the title as typed, so an apostrophe or quote no longer reaches Google as an HTML entity (`New Year&#8217;s Eve`). A password-protected page uses Optima Core's private title instead of its own.
- **Every staging address Optima Core knows counts as staging.** The check that keeps robots.txt, /llms.txt and IndexNow off staging copies now reads Optima Core's list of hosting staging addresses (WP Engine, Kinsta, Flywheel, Pantheon and Cloudways) instead of its own shorter list. Without Optima Core it keeps the WP Engine pair. Local and private addresses are treated as before. Live sites see no change.
- **Plain labels.** "Guide for AI tools" is now "AI guide page", and its links read "View the AI guide page" and "View search engine rules". Same setting, same links.
- The /llms.txt rebuild (final addresses only, current descriptions, leftover pages left out) is unchanged.

## 0.2.4.12 (2026-11-20)

- Shared admin kit: the four Optima Law screens are filed in the menu (three under Content, form entries under Build).

## 0.2.4.11 (2026-11-13)

- **/llms.txt describes each page with its current words.** The line after a link now comes from the page's SEO description, then the homepage description on the home page, then the theme's description for that address (optima-setup.json), and only then the excerpt or the opening of the page's own text. An excerpt carried over from an old site is no longer used when a current description exists.
- **Leftover pages are never listed.** A page kept as a 404 (404, 404-2, page-not-found), a copy whose address ends in -2 or -copy, a second page called home that is not the front page, and a page under a trashed parent are left out of every list. The `optima_aeo_llms_leftover` filter can change that.
- **Real pages first.** With no pages ticked, the list is the home page, then the pages in the site's menus (the main menu first, in menu order), then every other top-level page by page order and title, each followed by its children. Pages that are left out are dropped before the list is cut to 30, so a leftover can no longer push a real page off the list or show ahead of one.
- The "Pages to list" help line says how the automatic list is built and what is left out.

## 0.2.4.10 (2026-11-12)

- **/llms.txt lists only final addresses.** A page or post is listed only when it is published, public, has no password, is not hidden from search (its own switch or the theme's seo section), does not name another page as its canonical, and has no stored redirect in Optima Redirects. Pages such as an old contact or results address that forward elsewhere drop out. Only saved settings are read; no web requests are made when the guide is built.
- The same check covers the "Questions answered on this site" list. A theme that forwards a page on its own can drop or change an address with the new `optima_aeo_llms_url` filter.
- **Safer FAQ schema output.** The FAQPage JSON-LD is encoded with `JSON_HEX_TAG`, so a `<` or `>` in a question or answer can never close the script tag early.
- The "Pages to list" help line now says password-protected and forwarded pages are left out too.
- Updates install only from the Optima Plugins release downloads (https://github.com/optimadigitalmedia/Optima-Plugins/releases/download/). A release listed at any other address is skipped, and an update of an Optima plugin from any other address is refused with an error.
- Every download is checked against the sha256 published in the version list before WordPress unpacks it. A mismatch deletes the file, stops the install with an error and writes a line to the PHP error log.
- A release listed without a sha256 (one published before checksums were recorded) still installs as before, with a line in the PHP error log saying no checksum was checked.
- Automatic updates run only for a package from the Optima Plugins releases.
- The GitHub API fallback reads each asset's digest as its sha256, so the check works on that path too.

## 0.2.4.9 (2026-11-05)

- Optima admin kit 1.8.0.0 (dashboard release 3): grids use auto-fit, so three cards never leave an empty fourth column; Optima list screens wear the kit head; a screen that is part of another tab lights that tab; one 3px focus ring; green, gold, grey and red dots each mean one thing; tab rows on phones scroll with a fade on the edge that has more; a collapsed For developers box; facts typed on Details show read-only elsewhere (rule 45).
- No box inside the settings card; the shortcode note in For developers; no Questions box on a person's profile.

## 0.2.4.8 (2026-11-05)

- Optima admin kit 1.7.0.0, one nav (plugin-first rule 49): the WordPress sidebar is the only group navigation. A screen is a slim top bar (the client's logo and name, a Find box that opens the WordPress Command Palette, the Optima mark), the title with its group as the eyebrow, the lede, and one row of tabs. The hero band and the row of groups are gone. The Optima menu has eight items; People sits after Overview and holds the profiles and Cards.

## 0.2.4.7 (2026-11-04)

- Shared updater: release channels. A site on the stable channel (the default) sees only normal releases, exactly as before. A site on the test channel (Optima Build, Build, Updates, Release channel, or `OPTIMA_HUB_CHANNEL` in wp-config) also sees test releases (GitHub pre-releases) and takes the newest version from either. Without Optima Build a site is always on stable. This release goes out as a normal release so every site gets the channel-aware updater; test releases start with a later release.

## 0.2.4.6 (2026-11-04)

- Optima menu, seven items (shared admin kit 1.6.0.0): Overview, Your business, Content, Search and AI, Site health, Inbox, Build. Each screen's group comes from its address, so a label change never moves it; every screen keeps its address. The eyebrow on each screen names its group, the word the sidebar shows. Screens opened from a button now have a page title (no PHP notice).

## 0.2.4.5 (2026-11-04)

- Optima admin footer: no personal email address. It reads "Built and looked after by Optima Digital" with a Request a change link (shared admin kit 1.5.1.5).

## 0.2.4.4 (2026-10-31)

- Optima release of upstream 0.2.4.
- **The Plugins screen shows auto-updates as on.** The updater now reports the newest release even when the plugin is already on it, so WordPress lists Optima plugins as up to date and shows "Auto-updates enabled" instead of a blank column and an "Auto-updates Disabled" count. Optima plugins were already updating themselves; only the label was wrong.
- Optima layer revision 4: the port now carries the Optima-only work itself: editable pages in Optima Core, site-font widgets, full changelog history.

## 0.2.2.3 (2026-10-28)

- Optima release of upstream 0.2.2.
- Optima layer revision 3: the Optima admin screens use IBM Plex Sans for body text (Optima design system v2, October 2026), replacing Nunito Sans.

## 0.2.2.2 (2026-10-27)

- Optima release of upstream 0.2.2.
- Optima layer revision 2: the section nav styled on plain WordPress screens (the kit stylesheet gets its own handle, so the theme's admin stylesheet no longer replaces it), and icon chips on feature cards.
