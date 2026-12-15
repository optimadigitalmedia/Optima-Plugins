# Changelog

## 0.1.17.2 (2026-12-09)

- Optima admin kit 1.11.0.0 (Joy, 2026-12-09): each group's screens open with one line on what is in that group; Spam protection and Accessibility sit under Site health, Privacy and terms under Content, Change log and the law approvals in the Inbox; Events sit under Content and Members and Partners under People, with their own small row of screens; Optima tools opens on Updates, with its screens under Keep it updated, Set up and Data; a calmer look (white cards on the light canvas, fewer borders, status as a colored dot and a word).
- Optima admin kit 1.11.0.0, Messages (Joy, 2026-12-15): the notices printed above an Optima screen (other plugins', Optima Core's staging notice, WordPress's own) sit in one closed "Messages (N)" fold under the title, with a red dot and "1 needs a look" when one is an error. A success notice from what was just done, and anything the screen prints itself, stay in view.
- Optima admin kit 1.11.0.0, the Recon look (Sean via Joy, 2026-12-15): every Optima screen opens with one white header strip like Recon's (the group as a small mono eyebrow beside the official Optima logo, a bold title and one lede; the client's name, when the versions were last checked and the Find box on the right; the tab row along its foot), replacing the navy band. White cards with a hairline and a soft shadow, mono labels and column heads, and status pills (green good, gold caution, red fix). WordPress stays WordPress: its sidebar, admin bar and stock screens are untouched, and inside Optima screens its fields, checkboxes, selects and button shapes are WordPress's own (only the primary button is azure). The kit no longer loads web fonts; it names them.

## 0.1.17.1 (2026-12-02)

- Optima admin kit 1.9.0.0: the Build menu item is now Optima tools, under an "Optima team" label that only operators see (it takes the sidebar's own colors). On the Optima tools screens, their screens are a list on the left instead of a row of tabs; narrow screens keep the row. A white-label site reads "Web team" and "Build tools".

## 0.1.17.0 (2026-11-23)

Brought in from 0.1.10 to 0.1.17:
- **Optima Law's wording is the results disclaimer when Law prints it next to case results.** With Optima Law active and its results line set to show "Next to case results", every result, the grid's opening line and the single-result view print Law's firm-wide wording through the `optima_results_disclaimer` filter. The Disclaimer box on Case results says so and points to Law's Disclaimers screen (Content, Disclaimers).
- **The Disclaimer card follows the wording the site prints.** When Optima Law is in charge, the card reads "Not approved" until the firm approves that wording in Optima Law, then names the approver and date, with a link to Disclaimers. Without Optima Law, or with its results place unticked, the card and the "Wording approved by" box work exactly as before.
- New `optima_results_law_disclaimer` filter to turn the handoff off or on.
- The firm's threshold, the Florida consent date, each result's own approval, the law-site fields (role, gross or net, venue, after the result, consent date) and the state presets are unchanged and still decide what shows.
- **Result cards read the theme's DESIGN.md.** When the theme does not set `--optima-results-*`, cards use the DESIGN.md surface, line, accent and medium corner (`--optima-surface`, `--optima-line`, `--optima-accent`, `--optima-radius-md`) that Optima Build prints. Sites that set the plugin's own variables, or have no DESIGN.md, look exactly the same.

## 0.1.10.5 (2026-11-20)

- Deleting the plugin keeps the firm-approved disclaimer wording and its approval record (with the rest of the Results setting) unless a full wipe is set: OPTIMA_PURGE_ON_UNINSTALL in wp-config.php or purge_on_uninstall in the setting.
- Shared admin kit: the four Optima Law screens are filed in the menu (three under Content, form entries under Build).

## 0.1.10.4 (2026-11-13)

- The practice-results slot for practice pages: the results tagged with the page's practice area, newest first, the disclaimer before the first figure, then "See all {practice} results" linking to the results page filtered to that area. The results page is set under Case results (Results page), or found at /case-results/ or /results/.
- The bio-results slot for bio pages: the results that name the attorney, with the disclaimer first.
- Each card links its practice area to the practice page when the site has one, and the attorney's name to the person's one bio.
- Three layouts a theme can pick (variant grid, ledger or feature), on the slots and as [optima_results variant="..."].
- [optima_results attorney="12"] shows only the results that name that People profile (its ID or address name).
- One order everywhere: the result's year, newest first, then its date, then the date it was added. The grid, the slots, the Case results list and the WordPress list all use it.

## 0.1.10.3 (2026-11-13)

- New facts on every result, on the existing edit screen and saved with the result: the attorney's role (lead trial counsel, co-counsel or another role), whether the amount is gross or net, the venue (county or parish, and state), what happened after the result (reduced, remitted, appealed, not collected, default or uncontested, plus a short note) and the client's consent date. The card prints the gross or net label, the role and anything that happened after the result beside the amount, and the venue with the date under it. The consent date stays on file and never prints. Results saved before this release show exactly as before until these fields are filled in.
- Florida rule set: a result cannot be approved or shown on the site without the client's consent date. Ticking "Approved by the firm" without the date saves it for review with a notice that says why, and the results lists read "Needs the client's consent date (Florida)". An approved Florida result saved earlier without a consent date stops showing until the date is added. Other states are unchanged.
- Four more state rule sets: Louisiana, District of Columbia, Maryland and South Carolina. Their starting wording is a placeholder marked [VERIFY: counsel] (no state wording is written for them here), and the Disclaimer card reads "Not approved" until counsel's wording is saved with an approver's name.
- A new "Wording approved by" box under the disclaimer records who approved the wording and when, for that state and that exact text. Changing the state or the wording needs a new save with the name. Wording still marked [VERIFY: counsel] never counts as approved.
- The disclaimer now prints before the first amount: once above the results grid, and inside a single result ([optima_result id="12"]) right under the headline. Every card in the grid still carries its own line, so each result, Louisiana included, has the disclaimer with it. The disclaimer prints at body size in the text's own full-contrast color, from the design tokens.

## 0.1.10.2 (2026-11-12)

- The firm's publishing threshold now holds on the site, not only in the dashboard: an approved result under the line no longer shows in the results grid or as a single result. A threshold of 0 or an empty box still means every approved result may show.
- A result whose amount has no figure in it (for example "Confidential settlement") shows once the firm approves it, since there is no number to compare. The dashboard now labels each result Yes, "No, not shown on the site" or "No amount to check", so the list matches what visitors see.
- A result limit (limit="6") now counts only results the site may show, newest result date first.
- The results stylesheet now loads in the page head on Elementor pages, Elementor templates and synced patterns that use the shortcode. Anywhere else it prints right beside the results with a few layout rules, so the grid never jumps when the page loads.
- Updates install only from the Optima Plugins release downloads (https://github.com/optimadigitalmedia/Optima-Plugins/releases/download/). A release listed at any other address is skipped, and an update of an Optima plugin from any other address is refused with an error.
- Every download is checked against the sha256 published in the version list before WordPress unpacks it. A mismatch deletes the file, stops the install with an error and writes a line to the PHP error log.
- A release listed without a sha256 (one published before checksums were recorded) still installs as before, with a line in the PHP error log saying no checksum was checked.
- Automatic updates run only for a package from the Optima Plugins releases.
- The GitHub API fallback reads each asset's digest as its sha256, so the check works on that path too.

## 0.1.10.1 (2026-11-05)

- Optima admin kit 1.8.0.0 (dashboard release 3): grids use auto-fit, so three cards never leave an empty fourth column; Optima list screens wear the kit head; a screen that is part of another tab lights that tab; one 3px focus ring; green, gold, grey and red dots each mean one thing; tab rows on phones scroll with a fade on the edge that has more; a collapsed For developers box; facts typed on Details show read-only elsewhere (rule 45).
- One Case results tab with the results list on top (amount, type, year, attorney, above threshold, firm approval); Amount, Year and Above threshold columns on the WordPress list; a publishing threshold setting (default 1000000) that labels results and changes nothing on the site.

## 0.1.10.0 (2026-11-05)

- A result names its attorney from People (rule 47): a select on the editor, an Attorney column on the list, a filter by profile (?optima_attorney=<id>). The card prints "Attorney: <name>" linked to the profile page while it is published; a removed profile names nobody. Results without an attorney do not change.
- Labels (rule 44): the settings screen is named Case results, as the sidebar says.
- Optima admin kit 1.7.0.0, one nav (plugin-first rule 49): the WordPress sidebar is the only group navigation. A screen is a slim top bar (the client's logo and name, a Find box that opens the WordPress Command Palette, the Optima mark), the title with its group as the eyebrow, the lede, and one row of tabs. The hero band and the row of groups are gone. The Optima menu has eight items; People sits after Overview and holds the profiles and Cards.

## 0.1.9.8 (2026-11-04)

- Shared updater: release channels. A site on the stable channel (the default) sees only normal releases, exactly as before. A site on the test channel (Optima Build, Build, Updates, Release channel, or `OPTIMA_HUB_CHANNEL` in wp-config) also sees test releases (GitHub pre-releases) and takes the newest version from either. Without Optima Build a site is always on stable. This release goes out as a normal release so every site gets the channel-aware updater; test releases start with a later release.

## 0.1.9.7 (2026-11-04)

- Optima menu, seven items (shared admin kit 1.6.0.0): Overview, Your business, Content, Search and AI, Site health, Inbox, Build. Each screen's group comes from its address, so a label change never moves it; every screen keeps its address. The eyebrow on each screen names its group, the word the sidebar shows. Screens opened from a button now have a page title (no PHP notice).

## 0.1.9.6 (2026-11-04)

- Optima admin footer: no personal email address. It reads "Built and looked after by Optima Digital" with a Request a change link (shared admin kit 1.5.1.5).

## 0.1.9.5 (2026-11-04)

- Optima layer revision 5: visitor-facing styles now use the `--optima-*` design variables Optima Build 0.7.9.5 prints from the theme's DESIGN.md, so this feature dresses in each site's brand (plugin-first rule 7). Same look on sites without DESIGN.md.

## 0.1.9.4 (2026-10-31)

- Optima release of upstream 0.1.9.
- **The Plugins screen shows auto-updates as on.** The updater now reports the newest release even when the plugin is already on it, so WordPress lists Optima plugins as up to date and shows "Auto-updates enabled" instead of a blank column and an "Auto-updates Disabled" count. Optima plugins were already updating themselves; only the label was wrong.
- Optima layer revision 4: the port now carries the Optima-only work itself: editable pages in Optima Core, site-font widgets, full changelog history.

## 0.1.7.3 (2026-10-28)

- Optima release of upstream 0.1.7.
- Optima layer revision 3: the Optima admin screens use IBM Plex Sans for body text (Optima design system v2, October 2026), replacing Nunito Sans.

## 0.1.7.2 (2026-10-27)

- Optima release of upstream 0.1.7.
- Optima layer revision 2: the section nav styled on plain WordPress screens (the kit stylesheet gets its own handle, so the theme's admin stylesheet no longer replaces it), and icon chips on feature cards.
