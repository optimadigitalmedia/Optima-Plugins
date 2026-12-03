# Optima Social Center

One private page per partner firm for its social posts. A person at the firm
opens their own link and can:

1. See every post we're working on for them.
2. Answer each one: **Yes, post it**, **No, something needs to change**, or
   **Don't post this one at all**.
3. Ask for a post, with pictures or files.
4. Check on something they asked for, and ask us about it.
5. Read how last month's posts did.

Add-on (catalog tier `addon`, job `social`). Its screen files inside the
Optima menu under **Content → Social**, for operators only.

## Rules that are built in

- **Nothing reaches a firm until that firm is turned on.** Before that its
  people cannot open their links, and every email goes to Optima's own
  address, marked as not sent to the firm.
- **An approval belongs to one exact version.** The words and the art are
  kept as one checksum. Any change makes a new version, the old yes no longer
  counts, and the firm is asked again. An answer names the version that was
  on screen; if it changed in the meantime the answer is refused.
- **Nothing approves itself.** Not a time limit, not an email, not a bulk
  button. An unanswered post has no yes, and the routine must never schedule
  one.
- **A second look on every post, or only on some.** A firm with people on
  step 2 chooses: step 2 looks at every post, or only at posts marked for a
  second look (a post about one named attorney, a result, an announcement).
  An unmarked post is ready after step 1 says yes, and step 2's people never
  see it. A post is marked on the firm's screen under Posts, or by the routine.
  Marked after step 1 said yes, it goes back to waiting, at step 2, and the
  first yes stands. Every mark and unmark is a line in the approval record.
- **Every answer carries a name.** Each person has their own link. The
  approval record keeps who, when, which version and its checksum, is only
  ever added to, and can be downloaded per firm. It is not deleted with the
  plugin (see `uninstall.php`). How long a firm must keep it is the firm's
  call under its state bar's rules.
- **No firm name in code, file names or addresses.** A firm's name lives only
  in the site's database.
- **Private pages** are never indexed, never cached and send no referrer. A
  link can be turned off or replaced in one click.
- **One email a day at most** per person, with one button that only opens the
  page. Some email programs open every link to check it, so an email can
  never be a yes.
- **Results follow the firm's line.** A request that names a result under the
  amount set for the firm is flagged and never drafted.

## The page

`/social/<private link>` (the first part is a setting). It renders by itself,
without the theme's header, menu or footer, and dresses from the theme's
DESIGN.md through the `--optima-*` variables. Because it renders without the
theme, it loads the DESIGN.md fonts itself (plugin-first rule 8). The top band
always shows the official Optima logo file (the ring and arrow with the name,
`assets/optima-logo-white-text.svg`), never the name typed as text, and every
email opens with the same logo (`assets/logo-fullcolor-lightbg@2x.png`). Both
files are copies of the design system's own. A white-label site shows its own
name instead, or its own image through the `optima_social_logo` and
`optima_social_mail_logo` filters.

One question per screen. Phone: one column. Desktop from 1000px: the post on
the left and the answer on the right.

## Private links and the code

A link is a 12-character public id plus a 32-character signature made from
that id, the link's version and the site's key. Making a new link raises the
version, which ends the old one and forgets every remembered device.

With the code on (the default), the first time a link opens on a device the
page emails a six-digit code to the person's own address: kept only as a
keyed hash, good for 15 minutes and five tries, three sends an hour. A device
that passes gets one cookie (`optima_social_device`, 180 days); the site keeps
only its hash.

A signed-in operator who opens a link sees a **preview**: read-only on a real
firm, fully working on the sample firm.

**Decided 2026-12-03 (spec decision D2):** a firm gets in with a private link per
person plus the emailed code on a new device. No shared firm password and no
sign-in accounts: every answer has to carry one person's name, and a firm never
has a password to forget. The code stays on for every firm.

## Operators: Optima → Content → Social

The screen opens on what waits on us, then the firms. A firm's view:

| Part | What it holds |
|---|---|
| People and their private links | Name, own email, approval step (1 or 2), the link to copy, turn off or replace, and "Send today's email" |
| The email each person gets | Today's email, as it would be sent |
| Posts | Where each one stands, its version and the firm's note |
| Requests | What was asked, files, flags, and the one sentence the firm sees |
| Approval record | The latest lines, and a download of the whole record |
| More options | Name, the firm's id in the scheduling tool, hours per step, the results line, the Recon address, the on switch, remove |

Site-wide options (More options on the first screen): the page address, our
email address, the code switch, the hour the daily email may go from, how long
files are kept, the largest file, and the routine's key.

### On a staging copy

Optima Core's staging guard holds every email that is not for the web team, so on a
staging copy no firm gets the daily email or the code. That is the guard doing its
job. Try the page there with the sample firm, or open a real firm's link as a
preview while signed in. Firm emails start when the hub runs on a live site and
the firm is switched on.

## The routine

The site never holds a key to the scheduling tool. A scheduled routine that
does hold one calls four addresses under `/wp-json/optima-social/v1/sync/`,
with the key from the Social screen as `Authorization: Bearer <key>` (or
`X-Optima-Social-Key` where a host drops that header).

| Call | What it does |
|---|---|
| `GET firms` | The firms that are set up: `ref` (the firm's id in the scheduling tool), `on`, `steps`, `floor`, `second` (`all`: step 2 looks at every post; `some`: only at posts sent with `second` true) |
| `POST posts` `{ref, posts[]}` | Posts, new or changed. Each: `ext` (its id in the scheduling tool), `title`, `caption`, `when` (Y-m-d), `channels[]`, `ready`, `posted`, `posted_on`, `review_by`, `request`, `second` (true marks the post for a second look; left out, the post keeps the mark it has), `metrics[]` (`channel`, `n`, `unit` people or views), `media[]` (`url` over https or `data` as base64, with `name`; send `sum` to reuse a copy already here). Returns each post's `state`, `version` and `event` |
| `GET changes?ref=&since=` | Posts and requests changed since a time: each post's `state`, `version`, `hash`, `note`, `answers`, change files, `second` and `alarm`; each request with its files, flags (`hold`, `below`) and questions. Pass the reply's `now` as the next `since` |
| `POST requests` `{ref, requests[]}` | What was done about a request: `state` (new, working, closed), `say`, `desk` (a Desk task exists), `answered` |

The routine schedules a post only when its `state` here is `approved` at the
`version` it holds. A post reported as posted without that is marked as an
alarm and goes to the top of the Inbox.

## Files

Pictures (jpg, png, gif, webp, heic), PDFs and Word files, up to the size set
(15 MB by default), checked by content as well as by name. They live under
`uploads/optima-social/` with long random names, never in the media library,
and are shown only through signed addresses that stop working after a few
hours. On a server that ignores `.htaccess` the folder is still unlisted and
the names cannot be guessed. Files are removed a set number of days (30 by
default) after their post goes out.

## Code

| File | What it holds |
|---|---|
| `includes/class-optima-social-flow.php` | The steps a post takes, as plain functions (tested without WordPress) |
| `includes/class-optima-social-access.php` | Links, the code, device memory and limits |
| `includes/class-optima-social-store.php` | Firms, people, posts, requests and the approval record |
| `includes/class-optima-social-files.php` | The private file folder and signed addresses |
| `includes/class-optima-social-view.php` | What one person sees, shaped for the page |
| `includes/class-optima-social-page.php` | The page's address and shell |
| `includes/class-optima-social-api.php` | What the page talks to |
| `includes/class-optima-social-sync.php` | The routine's calls |
| `includes/class-optima-social-mail.php` | The daily email and the code email |
| `includes/class-optima-social-admin.php` | Optima → Content → Social |
| `includes/class-optima-social-inbox.php` | The `social` kind on Optima's Inbox |
| `includes/class-optima-social-sample.php` | The sample firm |
| `assets/social.css`, `assets/social.js` | The page |
