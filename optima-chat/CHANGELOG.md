# Changelog

## 0.3.8.0 (2026-12-09)

- Renamed: Chat settings and Unanswered chat questions. Chat keeps What visitors see first in view; the look, where it sends people, how long it keeps chats and the AI connection fold under More settings.
- Optima admin kit 1.11.0.0 (Joy, 2026-12-09): each group's screens open with one line on what is in that group; Spam protection and Accessibility sit under Site health, Privacy and terms under Content, Change log and the law approvals in the Inbox; Events sit under Content and Members and Partners under People, with their own small row of screens; Optima tools opens on Updates, with its screens under Keep it updated, Set up and Data; a calmer look (white cards on the light canvas, fewer borders, status as a colored dot and a word).
- Optima admin kit 1.11.0.0, Messages (Joy, 2026-12-15): the notices printed above an Optima screen (other plugins', Optima Core's staging notice, WordPress's own) sit in one closed "Messages (N)" fold under the title, with a red dot and "1 needs a look" when one is an error. A success notice from what was just done, and anything the screen prints itself, stay in view.
- Optima admin kit 1.11.0.0, the Recon look (Sean via Joy, 2026-12-15): every Optima screen opens with one white header strip like Recon's (the group as a small mono eyebrow beside the official Optima logo, a bold title and one lede; the client's name, when the versions were last checked and the Find box on the right; the tab row along its foot), replacing the navy band. White cards with a hairline and a soft shadow, mono labels and column heads, and status pills (green good, gold caution, red fix). WordPress stays WordPress: its sidebar, admin bar and stock screens are untouched, and inside Optima screens its fields, checkboxes, selects and button shapes are WordPress's own (only the primary button is azure). The kit no longer loads web fonts; it names them.

## 0.3.7.1 (2026-12-02)

- Optima admin kit 1.9.0.0: the Build menu item is now Optima tools, under an "Optima team" label that only operators see (it takes the sidebar's own colors). On the Optima tools screens, their screens are a list on the left instead of a row of tabs; narrow screens keep the row. A white-label site reads "Web team" and "Build tools".

## 0.3.7.0 (2026-11-23)

Brought in from 0.2.4 to 0.3.7:
- "Email new questions to" is an optional override. When it is blank, new chats go to the site's admin email (or the site's shared notice address once Optima Core has one). Before, a field saved blank sent nothing. An address already saved here keeps working.
- The booking link is never empty: when the booking page is missing or was removed, the chat's booking link and the Booking page placeholder use the Contact page.
- The chat's message limit now count each visitor by their real address behind Cloudflare (Optima Core's `optima_client_ip()`), instead of Cloudflare's server address. Without Optima Core it works as before.

## 0.2.4.12 (2026-11-20)

- Ships visitor-data.json, so Optima Core's privacy draft lists what the chat keeps: contact details and conversations (90 days by default, deleted with the plugin), the law-firm short form, questions sent to the AI server, the hashed IP limit kept 10 minutes, the analytics events, and the two tab-only browser storage items.
- Shared admin kit: the four Optima Law screens are filed in the menu (three under Content, form entries under Build).

## 0.2.4.11 (2026-11-12)

- The chat opens on a disclosure line, shown before the visitor types and saved with every conversation. The wording is a setting; the starting wording is marked for the firm to approve.
- On a law-firm site the chat stays off the site until an operator saves the disclosure once, and the Chat screen opens on that to-do.
- That wait is gone again in this release: a law-firm site's chat shows as soon as it is switched on, because the fixed line below is always there.
- Law-firm sites: the chat window always opens on one fixed line, "AI assistant, not a lawyer. It can't give legal advice. Please don't share confidential details here." It is one constant in the plugin (placeholder wording until counsel approves it), so no setting can remove or change it. Wording the firm approves, saved by an operator, shows under it, never in place of it. The fixed line is saved with every lead.
- Law-firm sites: AI answers are off by default, even with the AI server connected. The chat collects only, until an operator ticks "Give AI answers on this site" on the Chat screen, which carries a plain warning that a chatbot answering legal questions is the firm's responsibility (Florida Bar Ethics Opinion 24-1) and records who turned it on and when. Other sites keep AI answers whenever the server is connected.
- Law-firm sites: the chat asks only for a name, a phone number and a short description (up to 500 characters). No email, no other fields, no files, and with AI answers off no free-text box. The server enforces it too: a phone number is required, and the email, the transcript, the page's query string and any other field the browser sends are dropped.
- The chat never opens by itself. The greeting card that popped up a few seconds after the page loaded (once per visit, on by default) is retired on every site, with its setting; nothing ever opened the panel on a timer, on scroll or on leaving the page.
- Faster pages: on load a site gets only the chat button (printed by the plugin, at its final size) with a small stylesheet (chat-button.css) and a small loader (chat-loader.js). chat.js and chat.css load on the first tap, click or key press on the button, then the panel opens and focus moves into it. The widget's settings ride in a data attribute, so there is no inline script; nothing per visitor is in the page and the chat takes no nonce, so cached pages stay correct. chat_start still goes out once, on the first open in a visit.
- Saved conversations are deleted after 90 days by a daily job (a site can keep them only with a written reason), are reachable from WordPress's Export and Erase Personal Data tools by email, and are deleted with the plugin.
- Events now follow rule 50: chat_start on the first open in a visit, booking_click for the booking link, form_submit when a visitor sends their details. Older names go out only with old event names turned on.
- Updates install only from the Optima Plugins release downloads (https://github.com/optimadigitalmedia/Optima-Plugins/releases/download/). A release listed at any other address is skipped, and an update of an Optima plugin from any other address is refused with an error.
- Every download is checked against the sha256 published in the version list before WordPress unpacks it. A mismatch deletes the file, stops the install with an error and writes a line to the PHP error log.
- A release listed without a sha256 (one published before checksums were recorded) still installs as before, with a line in the PHP error log saying no checksum was checked.
- Automatic updates run only for a package from the Optima Plugins releases.
- The GitHub API fallback reads each asset's digest as its sha256, so the check works on that path too.

## 0.2.4.10 (2026-11-05)

- Optima admin kit 1.8.0.0 (dashboard release 3): grids use auto-fit, so three cards never leave an empty fourth column; Optima list screens wear the kit head; a screen that is part of another tab lights that tab; one 3px focus ring; green, gold, grey and red dots each mean one thing; tab rows on phones scroll with a fade on the edge that has more; a collapsed For developers box; facts typed on Details show read-only elsewhere (rule 45).
- AI connection shows Connected or Not connected; the key belongs in wp-config.php (a saved key keeps working until removed). Chat questions show the day asked, No contact left, and Question for older entries. Labels and 24px switch targets.

## 0.2.4.9 (2026-11-05)

- Labels (rule 44): the settings screen is named Chat, as the sidebar says.
- Optima admin kit 1.7.0.0, one nav (plugin-first rule 49): the WordPress sidebar is the only group navigation. A screen is a slim top bar (the client's logo and name, a Find box that opens the WordPress Command Palette, the Optima mark), the title with its group as the eyebrow, the lede, and one row of tabs. The hero band and the row of groups are gone. The Optima menu has eight items; People sits after Overview and holds the profiles and Cards.

## 0.2.4.8 (2026-11-04)

- Shared updater: release channels. A site on the stable channel (the default) sees only normal releases, exactly as before. A site on the test channel (Optima Build, Build, Updates, Release channel, or `OPTIMA_HUB_CHANNEL` in wp-config) also sees test releases (GitHub pre-releases) and takes the newest version from either. Without Optima Build a site is always on stable. This release goes out as a normal release so every site gets the channel-aware updater; test releases start with a later release.

## 0.2.4.7 (2026-11-04)

- Optima menu, seven items (shared admin kit 1.6.0.0): Overview, Your business, Content, Search and AI, Site health, Inbox, Build. Each screen's group comes from its address, so a label change never moves it; every screen keeps its address. The eyebrow on each screen names its group, the word the sidebar shows. Screens opened from a button now have a page title (no PHP notice).

## 0.2.4.6 (2026-11-04)

- Optima admin footer: no personal email address. It reads "Built and looked after by Optima Digital" with a Request a change link (shared admin kit 1.5.1.5).

## 0.2.4.5 (2026-11-04)

- Optima layer revision 5: visitor-facing styles now use the `--optima-*` design variables Optima Build 0.7.9.5 prints from the theme's DESIGN.md, so this feature dresses in each site's brand (plugin-first rule 7). Same look on sites without DESIGN.md.

## 0.2.4.4 (2026-10-31)

- Optima release of upstream 0.2.4.
- **The Plugins screen shows auto-updates as on.** The updater now reports the newest release even when the plugin is already on it, so WordPress lists Optima plugins as up to date and shows "Auto-updates enabled" instead of a blank column and an "Auto-updates Disabled" count. Optima plugins were already updating themselves; only the label was wrong.
- Optima layer revision 4: the port now carries the Optima-only work itself: editable pages in Optima Core, site-font widgets, full changelog history.

## 0.2.2.3 (2026-10-28)

- Optima release of upstream 0.2.2.
- Optima layer revision 3: the Optima admin screens use IBM Plex Sans for body text (Optima design system v2, October 2026), replacing Nunito Sans.
- The chat widget takes its font from the site (`font-family: inherit`) instead of naming Nunito Sans.

## 0.2.2.2 (2026-10-27)

- Optima release of upstream 0.2.2.
- Optima layer revision 2: the section nav styled on plain WordPress screens (the kit stylesheet gets its own handle, so the theme's admin stylesheet no longer replaces it), and icon chips on feature cards.
