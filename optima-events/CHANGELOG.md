# Changelog

## 0.14.4.0 (2026-12-09)

- Events moves under the Optima menu, in Content, when Optima Build is on (Joy, 2026-12-09, rule 9). Its own top-level menu goes away; its screens keep their addresses and show as a small row under Events. Import events sits in Optima tools, Data. Without Optima Build, the Events menu stays as it was.
- Optima admin kit 1.11.0.0 (Joy, 2026-12-09): each group's screens open with one line on what is in that group; Spam protection and Accessibility sit under Site health, Privacy and terms under Content, Change log and the law approvals in the Inbox; Events sit under Content and Members and Partners under People, with their own small row of screens; Optima tools opens on Updates, with its screens under Keep it updated, Set up and Data; a calmer look (white cards on the light canvas, fewer borders, status as a colored dot and a word).
- Optima admin kit 1.11.0.0, Messages (Joy, 2026-12-15): the notices printed above an Optima screen (other plugins', Optima Core's staging notice, WordPress's own) sit in one closed "Messages (N)" fold under the title, with a red dot and "1 needs a look" when one is an error. A success notice from what was just done, and anything the screen prints itself, stay in view.
- Optima admin kit 1.11.0.0, the Recon look (Sean via Joy, 2026-12-15): every Optima screen opens with one white header strip like Recon's (the group as a small mono eyebrow beside the official Optima logo, a bold title and one lede; the client's name, when the versions were last checked and the Find box on the right; the tab row along its foot), replacing the navy band. White cards with a hairline and a soft shadow, mono labels and column heads, and status pills (green good, gold caution, red fix). WordPress stays WordPress: its sidebar, admin bar and stock screens are untouched, and inside Optima screens its fields, checkboxes, selects and button shapes are WordPress's own (only the primary button is azure). The kit no longer loads web fonts; it names them.

## 0.14.3.14 (2026-12-02)

- Optima admin kit 1.9.0.0: the Build menu item is now Optima tools, under an "Optima team" label that only operators see (it takes the sidebar's own colors). On the Optima tools screens, their screens are a list on the left instead of a row of tabs; narrow screens keep the row. A white-label site reads "Web team" and "Build tools".

## 0.14.3.13 (2026-11-23)

- The admin menu icon is now Optima's tilted arrow (the logo's arrow), replacing a lightning bolt that was never Optima's mark.

## 0.14.3.12 (2026-11-20)

- The ticket QR image no longer calls imagedestroy(), which PHP 8.5 deprecates; the image frees itself.
- Shared admin kit: the four Optima Law screens are filed in the menu (three under Content, form entries under Build).

## 0.14.3.11 (2026-11-12)

- Deleting the plugin now also clears its hourly reminder job and cached lookups.
- With a full wipe asked for first (purge_on_uninstall in the optima_events setting, or OPTIMA_PURGE_ON_UNINSTALL set to true in wp-config.php), deleting the plugin also drops the sign-up (RSVP) and volunteer tables, which hold visitors' names, emails and phone numbers. Without it they stay, as before. Events, sessions, speakers and vendors always stay.
- Event and topic structured data is now encoded so no text inside it can close the script tag early.
- Updates install only from the Optima Plugins release downloads (https://github.com/optimadigitalmedia/Optima-Plugins/releases/download/). A release listed at any other address is skipped, and an update of an Optima plugin from any other address is refused with an error.
- Every download is checked against the sha256 published in the version list before WordPress unpacks it. A mismatch deletes the file, stops the install with an error and writes a line to the PHP error log.
- A release listed without a sha256 (one published before checksums were recorded) still installs as before, with a line in the PHP error log saying no checksum was checked.
- Automatic updates run only for a package from the Optima Plugins releases.
- The GitHub API fallback reads each asset's digest as its sha256, so the check works on that path too.

## 0.14.3.10 (2026-11-05)

- Optima admin kit 1.8.0.0 (dashboard release 3): grids use auto-fit, so three cards never leave an empty fourth column; Optima list screens wear the kit head; a screen that is part of another tab lights that tab; one 3px focus ring; green, gold, grey and red dots each mean one thing; tab rows on phones scroll with a fade on the edge that has more; a collapsed For developers box; facts typed on Details show read-only elsewhere (rule 45).

## 0.14.3.9 (2026-11-05)

- Labels (rule 44): every screen's title is its sidebar word (Overview, Sign-ups, Volunteers, Import, Settings, Topics).
- Optima admin kit 1.7.0.0, one nav (plugin-first rule 49): the WordPress sidebar is the only group navigation. A screen is a slim top bar (the client's logo and name, a Find box that opens the WordPress Command Palette, the Optima mark), the title with its group as the eyebrow, the lede, and one row of tabs. The hero band and the row of groups are gone. The Optima menu has eight items; People sits after Overview and holds the profiles and Cards.

## 0.14.3.8 (2026-11-04)

- Shared updater: release channels. A site on the stable channel (the default) sees only normal releases, exactly as before. A site on the test channel (Optima Build, Build, Updates, Release channel, or `OPTIMA_HUB_CHANNEL` in wp-config) also sees test releases (GitHub pre-releases) and takes the newest version from either. Without Optima Build a site is always on stable. This release goes out as a normal release so every site gets the channel-aware updater; test releases start with a later release.

## 0.14.3.7 (2026-11-04)

- Shared admin kit 1.6.0.0 (the Optima menu now has seven items: Overview, Your business, Content, Search and AI, Site health, Inbox, Build). This plugin's own menu is not part of it and keeps its one row of tabs. Screens opened from a button now have a page title (no PHP notice).

## 0.14.3.6 (2026-11-04)

- Optima admin footer: no personal email address. It reads "Built and looked after by Optima Digital" with a Request a change link (shared admin kit 1.5.1.5).

## 0.14.3.5 (2026-11-04)

- Optima layer revision 5: visitor-facing styles now use the `--optima-*` design variables Optima Build 0.7.9.5 prints from the theme's DESIGN.md, so this feature dresses in each site's brand (plugin-first rule 7). Same look on sites without DESIGN.md.

## 0.14.3.4 (2026-10-31)

- Optima release of upstream 0.14.3.
- **The Plugins screen shows auto-updates as on.** The updater now reports the newest release even when the plugin is already on it, so WordPress lists Optima plugins as up to date and shows "Auto-updates enabled" instead of a blank column and an "Auto-updates Disabled" count. Optima plugins were already updating themselves; only the label was wrong.
- Optima layer revision 4: the port now carries the Optima-only work itself: editable pages in Optima Core, site-font widgets, full changelog history.

## 0.14.1.3 (2026-10-28)

- Optima release of upstream 0.14.1.
- Optima layer revision 3: the Optima admin screens use IBM Plex Sans for body text (Optima design system v2, October 2026), replacing Nunito Sans.

## 0.14.1.2 (2026-10-27)

- Optima release of upstream 0.14.1.
- Optima layer revision 2: the section nav styled on plain WordPress screens (the kit stylesheet gets its own handle, so the theme's admin stylesheet no longer replaces it), and icon chips on feature cards.
