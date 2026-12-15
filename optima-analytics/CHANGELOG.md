# Changelog

## 0.1.24.3 (2026-12-09)

- Optima admin kit 1.11.0.0 (Joy, 2026-12-09): each group's screens open with one line on what is in that group; Spam protection and Accessibility sit under Site health, Privacy and terms under Content, Change log and the law approvals in the Inbox; Events sit under Content and Members and Partners under People, with their own small row of screens; Optima tools opens on Updates, with its screens under Keep it updated, Set up and Data; a calmer look (white cards on the light canvas, fewer borders, status as a colored dot and a word).
- Optima admin kit 1.11.0.0, Messages (Joy, 2026-12-15): the notices printed above an Optima screen (other plugins', Optima Core's staging notice, WordPress's own) sit in one closed "Messages (N)" fold under the title, with a red dot and "1 needs a look" when one is an error. A success notice from what was just done, and anything the screen prints itself, stay in view.
- Optima admin kit 1.11.0.0, the Recon look (Sean via Joy, 2026-12-15): every Optima screen opens with one white header strip like Recon's (the group as a small mono eyebrow beside the official Optima logo, a bold title and one lede; the client's name, when the versions were last checked and the Find box on the right; the tab row along its foot), replacing the navy band. White cards with a hairline and a soft shadow, mono labels and column heads, and status pills (green good, gold caution, red fix). WordPress stays WordPress: its sidebar, admin bar and stock screens are untouched, and inside Optima screens its fields, checkboxes, selects and button shapes are WordPress's own (only the primary button is azure). The kit no longer loads web fonts; it names them.

## 0.1.24.2 (2026-12-07)

- Ad personalization (remarketing) is always off. Consent mode now denies ad_personalization in the default and in the cookie notice's answer, and the consent script sets allow_ad_personalization_signals to false before Tag Manager loads. Ad measurement is unchanged: ad_storage and ad_user_data still follow the site's ad setting and the visitor's choice. Before this, a site with ad signals on granted personalization, so a Google Ads tag in the container added visitors to remarketing lists, against the notice ("never use it for ads"). A setting inside the container cannot fix it: the Google tag's first request on each page goes out before a container tag's gtag() call is processed (checked on a live site, 2026-12-07).

## 0.1.24.1 (2026-12-02)

- Optima admin kit 1.9.0.0: the Build menu item is now Optima tools, under an "Optima team" label that only operators see (it takes the sidebar's own colors). On the Optima tools screens, their screens are a list on the left instead of a row of tabs; narrow screens keep the row. A white-label site reads "Web team" and "Build tools".

## 0.1.24.0 (2026-11-23)

Brought in from 0.1.15 to 0.1.24:
- Tracking stays off on a staging copy at every hosting provider Optima Core lists (WP Engine, Kinsta, Flywheel, Pantheon and Cloudways), not only WP Engine. Without Optima Core it keeps the WP Engine pair. Local and private addresses are treated as before. Live sites see no change.

## 0.1.15.11 (2026-11-20)

- Ships visitor-data.json, so Optima Core's privacy draft lists what goes to Google (page views, marked taps, form sends by form number only), the optima_consent cookie (180 days), the five-minute optima_form_submit cookie, and Google's own cookies.
- The cookie notice dresses only from the theme's --optima-* design variables (rule 7), with the browser's neutral system colors as the fallback; its own hard-coded colors, radius and brand-color lookup are gone.
- The cookie notice never takes focus on page load (WCAG 2.2). Focus moves into it only when the visitor opens it from Privacy choices, and goes back to that link when they answer or press Escape.
- Shared admin kit: the four Optima Law screens are filed in the menu (three under Content, form entries under Build).

## 0.1.15.10 (2026-11-12)

- Clicks now report the seven standard event names (rule 50): call_click, text_click, email_click, form_submit, booking_click, directions_click, chat_start, each with location and method. People's team_call and team_email links report as call_click and email_click from the team card.
- Gravity Forms confirmations send form_submit once per submission with the form ID only: on gform_confirmation_loaded for AJAX forms, from a hidden marker for forms that reload, and from a five-minute form-ID cookie for forms that redirect.
- Phone, text and email links no longer send their number or address to the dataLayer; link_url goes out for web links only.
- New opt-in for sites whose Tag Manager still listens for the old names: define OPTIMA_ANALYTICS_LEGACY_EVENTS as true (or the optima_analytics_legacy_events filter) and each click also sends its old name. Off by default; the Analytics screen shows its state and README.md lists the old-to-new map.
- Updates install only from the Optima Plugins release downloads (https://github.com/optimadigitalmedia/Optima-Plugins/releases/download/). A release listed at any other address is skipped, and an update of an Optima plugin from any other address is refused with an error.
- Every download is checked against the sha256 published in the version list before WordPress unpacks it. A mismatch deletes the file, stops the install with an error and writes a line to the PHP error log.
- A release listed without a sha256 (one published before checksums were recorded) still installs as before, with a line in the PHP error log saying no checksum was checked.
- Automatic updates run only for a package from the Optima Plugins releases.
- The GitHub API fallback reads each asset's digest as its sha256, so the check works on that path too.

## 0.1.15.9 (2026-11-05)

- Optima admin kit 1.8.0.0 (dashboard release 3): grids use auto-fit, so three cards never leave an empty fourth column; Optima list screens wear the kit head; a screen that is part of another tab lights that tab; one 3px focus ring; green, gold, grey and red dots each mean one thing; tab rows on phones scroll with a fade on the edge that has more; a collapsed For developers box; facts typed on Details show read-only elsewhere (rule 45).
- Space above the consent heading; event names in For developers.

## 0.1.15.8 (2026-11-05)

- Optima admin kit 1.7.0.0, one nav (plugin-first rule 49): the WordPress sidebar is the only group navigation. A screen is a slim top bar (the client's logo and name, a Find box that opens the WordPress Command Palette, the Optima mark), the title with its group as the eyebrow, the lede, and one row of tabs. The hero band and the row of groups are gone. The Optima menu has eight items; People sits after Overview and holds the profiles and Cards.

## 0.1.15.7 (2026-11-04)

- Shared updater: release channels. A site on the stable channel (the default) sees only normal releases, exactly as before. A site on the test channel (Optima Build, Build, Updates, Release channel, or `OPTIMA_HUB_CHANNEL` in wp-config) also sees test releases (GitHub pre-releases) and takes the newest version from either. Without Optima Build a site is always on stable. This release goes out as a normal release so every site gets the channel-aware updater; test releases start with a later release.

## 0.1.15.6 (2026-11-04)

- Optima menu, seven items (shared admin kit 1.6.0.0): Overview, Your business, Content, Search and AI, Site health, Inbox, Build. Each screen's group comes from its address, so a label change never moves it; every screen keeps its address. The eyebrow on each screen names its group, the word the sidebar shows. Screens opened from a button now have a page title (no PHP notice).

## 0.1.15.5 (2026-11-04)

- Optima admin footer: no personal email address. It reads "Built and looked after by Optima Digital" with a Request a change link (shared admin kit 1.5.1.5).

## 0.1.15.4 (2026-10-31)

- Optima release of upstream 0.1.15.
- **The cookie notice is readable on every site.** The notice now carries its own colors: light by default, dark when the page sets `data-theme="dark"`, and the OK button in the site's brand color from Optima Build 0.7.8, with dark text when that color is too light for white.
- **The Plugins screen shows auto-updates as on.** The updater now reports the newest release even when the plugin is already on it, so WordPress lists Optima plugins as up to date and shows "Auto-updates enabled" instead of a blank column and an "Auto-updates Disabled" count. Optima plugins were already updating themselves; only the label was wrong.
- Optima layer revision 4: the port now carries the Optima-only work itself: editable pages in Optima Core, site-font widgets, full changelog history.

## 0.1.13.3 (2026-10-28)

- Optima release of upstream 0.1.13.
- Optima layer revision 3: the Optima admin screens use IBM Plex Sans for body text (Optima design system v2, October 2026), replacing Nunito Sans.
- The cookie notice takes its font from the site (`font-family: inherit`) instead of naming Nunito Sans, so it matches whatever theme it sits on.

## 0.1.13.2 (2026-10-27)

- Optima release of upstream 0.1.13.
- Optima layer revision 2: the section nav styled on plain WordPress screens (the kit stylesheet gets its own handle, so the theme's admin stylesheet no longer replaces it), and icon chips on feature cards.
