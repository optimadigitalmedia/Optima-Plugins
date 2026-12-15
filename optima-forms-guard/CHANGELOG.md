# Changelog

## 0.3.7.4 (2026-12-09)

- Spam protection sits under Site health. It still shows only when Optima Core is not on, so a site never has two Spam protection screens.
- Optima admin kit 1.11.0.0 (Joy, 2026-12-09): each group's screens open with one line on what is in that group; Spam protection and Accessibility sit under Site health, Privacy and terms under Content, Change log and the law approvals in the Inbox; Events sit under Content and Members and Partners under People, with their own small row of screens; Optima tools opens on Updates, with its screens under Keep it updated, Set up and Data; a calmer look (white cards on the light canvas, fewer borders, status as a colored dot and a word).
- Optima admin kit 1.11.0.0, Messages (Joy, 2026-12-15): the notices printed above an Optima screen (other plugins', Optima Core's staging notice, WordPress's own) sit in one closed "Messages (N)" fold under the title, with a red dot and "1 needs a look" when one is an error. A success notice from what was just done, and anything the screen prints itself, stay in view.
- Optima admin kit 1.11.0.0, the Recon look (Sean via Joy, 2026-12-15): every Optima screen opens with one white header strip like Recon's (the group as a small mono eyebrow beside the official Optima logo, a bold title and one lede; the client's name, when the versions were last checked and the Find box on the right; the tab row along its foot), replacing the navy band. White cards with a hairline and a soft shadow, mono labels and column heads, and status pills (green good, gold caution, red fix). WordPress stays WordPress: its sidebar, admin bar and stock screens are untouched, and inside Optima screens its fields, checkboxes, selects and button shapes are WordPress's own (only the primary button is azure). The kit no longer loads web fonts; it names them.

## 0.3.7.3 (2026-12-02)

- Optima admin kit 1.9.0.0: the Build menu item is now Optima tools, under an "Optima team" label that only operators see (it takes the sidebar's own colors). On the Optima tools screens, their screens are a list on the left instead of a row of tabs; narrow screens keep the row. A white-label site reads "Web team" and "Build tools".

## 0.3.7.2 (2026-11-23)

- New, optional and off by default: Cloudflare Turnstile as an extra check on Gravity Forms. Set `OPTIMA_TURNSTILE_SITE_KEY` and `OPTIMA_TURNSTILE_SECRET` in wp-config.php to turn it on.
- Cloudflare's script loads deferred, only on pages with a form. Visitors see a box to tick only when Cloudflare is unsure.
- A missing or failed answer sends the entry to the form's Spam folder, like the wording check. It never stops a form with an error. If Cloudflare can't be reached, the entry goes through.
- The check passes the visitor's real address from Optima Core.
- Spam protection screen shows whether Turnstile is on and how to turn it on.
- visitor-data.json lists what Turnstile sends to Cloudflare and notes that it is a functional security check, not tracking, so it runs without cookie consent.

## 0.3.7.1 (2026-11-20)

- Ships visitor-data.json, so Optima Core's privacy draft says plainly that Forms Guard keeps no visitor information: only a monthly count of blocked submissions for 13 months, with spam left in Gravity Forms' own Spam folder.
- Shared admin kit: the four Optima Law screens are filed in the menu (three under Content, form entries under Build).

## 0.3.7.0 (2026-11-19)

- Ported from upstream 0.3.3 to 0.3.7. The List-field check from 0.3.7 already shipped in 0.3.2.7, so it is unchanged here.
- **Website fields take "www.example.com".** Gravity Forms refused any address without https:// ("Please enter a valid Website URL"), which real visitors never type. Forms Guard now adds https:// before Gravity Forms checks the field, so www.example.com and example.com both go through. An address that already has a scheme, or text that is not an address, is left alone.
- **Fix: a visitor's own website no longer marks the entry as spam.** The link check from 0.3.2.4 read every field, so a firm that filled in a "Current website" field would have landed in Spam. Website fields are now left out of that check; links typed in the message still count.
- The plugin now defines `OPTIMA_FORMS_GUARD_VERSION`, like the other Optima plugins.
- Not carried: upstream's admin kit relabels and warning rewording, its updater address move and its visitor-data file. This plugin keeps the Optima admin kit 1.8.0.0 and the checksum updater from 0.3.2.8 unchanged.

## 0.3.2.8 (2026-11-12)

- Updates install only from the Optima Plugins release downloads (https://github.com/optimadigitalmedia/Optima-Plugins/releases/download/). A release listed at any other address is skipped, and an update of an Optima plugin from any other address is refused with an error.
- Every download is checked against the sha256 published in the version list before WordPress unpacks it. A mismatch deletes the file, stops the install with an error and writes a line to the PHP error log.
- A release listed without a sha256 (one published before checksums were recorded) still installs as before, with a line in the PHP error log saying no checksum was checked.
- Automatic updates run only for a package from the Optima Plugins releases.
- The GitHub API fallback reads each asset's digest as its sha256, so the check works on that path too.

## 0.3.2.7 (2026-11-12)

- **Refuses List answers that carry hidden code.** Gravity Forms 3.1.2 and earlier has a reported critical flaw (CVE-2026-103039, rated 9.8): a List field headed for a Post Custom Field is handed to PHP's unserialize, which can run code on the site if another plugin or theme supplies a way to use it. Forms Guard now checks every List field before Gravity Forms saves anything, and refuses a submission whose answer is serialized PHP (an object, a class or an array in PHP's storage format). Nobody types that into a List field, so real visitors lose nothing. A refusal adds to the monthly blocked count. The real fix is to update Gravity Forms (3.2.2 is out), and this keeps a site safe until it has. Turn it off with the `optima_forms_guard_block_serialized` filter.
- Security release ahead of the next full plugin round: only this check changes. Carried from upstream 0.3.7; the next round brings the rest of 0.3.3 to 0.3.7.

## 0.3.2.6 (2026-11-05)

- Now carries the Optima admin kit 1.8.0.0. Search and AI, Spam protection on a site without Optima Core shows the guard's status and what it blocked; with Core the address opens Core's Spam protection tab. Listed as Spam protection for forms in the catalog.

## 0.3.2.5 (2026-11-04)

- Shared updater: release channels. A site on the stable channel (the default) sees only normal releases, exactly as before. A site on the test channel (Optima Build, Build, Updates, Release channel, or `OPTIMA_HUB_CHANNEL` in wp-config) also sees test releases (GitHub pre-releases) and takes the newest version from either. Without Optima Build a site is always on stable. This release goes out as a normal release so every site gets the channel-aware updater; test releases start with a later release.

## 0.3.2.4 (2026-10-31)

- Optima release of upstream 0.3.2.
- **Catches "add your site to Google" spam.** Forms Guard now reads the message too. An entry that links to another website (email addresses are fine) or uses a known pitch ("search index", "backlink" and a few more) is marked as spam: the visitor sees the normal confirmation, no notification goes out, and the entry waits in the form's Spam folder in case a real person was caught. It counts toward the monthly blocked total. Turn it off with `optima_forms_guard_content_check`; change the phrases with `optima_forms_guard_spam_phrases`.
- **Refuses files sent to hidden upload fields.** A reported critical Gravity Forms flaw (CVE-2026-84434, reported 9.8) lets a stranger upload a file that runs code through any File Upload field whose Visibility is Hidden. Gravity Forms has no fix yet. Optima Forms Guard now drops any file sent to a File Upload field set to Hidden or Administrative, on a normal submit and on drag-and-drop uploads (those get a 403). A visitor never sees those fields, so real visitors lose nothing. Logged-in staff who can edit entries are let through. Each refusal adds to the monthly blocked count. Turn it off with the `optima_forms_guard_block_hidden_uploads` filter.
- **Names the fields to fix.** Site admins see a red notice listing each form and field, with a link to the form and what to change (set Visibility to Visible, or delete the field). `Optima_Forms_Guard::upload_check()` gives Optima Build the same answer as a Site health row; `Optima_Forms_Guard::hidden_uploads()` returns the list.
- **The Plugins screen shows auto-updates as on.** The updater now reports the newest release even when the plugin is already on it, so WordPress lists Optima plugins as up to date and shows "Auto-updates enabled" instead of a blank column and an "Auto-updates Disabled" count. Optima plugins were already updating themselves; only the label was wrong.
- Optima layer revision 4: the port now carries the Optima-only work itself: editable pages in Optima Core, site-font widgets, full changelog history.

## 0.2.0.2 (2026-10-27)

- Optima release of upstream 0.2.0.
- Optima layer revision 2: the section nav styled on plain WordPress screens (the kit stylesheet gets its own handle, so the theme's admin stylesheet no longer replaces it), and icon chips on feature cards.
