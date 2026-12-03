# Changelog

## 0.1.0.0 (2026-12-03)

First release. One private page per partner firm for its social posts, built from the approved mockup and the Social Center spec (build steps 2, 4 and 5; the routine's side of step 3 is ready for the routine to call).

- **The private page (`/social/<private link>`).** Renders by itself, without the theme's header or menu, dressed from the theme's DESIGN.md. One question per screen, 18px type, buttons at least 44px tall, a way back on every screen. Phone: one column. Desktop from 1000px: the post on the left, the answer on the right. Never indexed, never cached, no referrer.
- **The real Optima logo, always.** The top band of the page and the top of every email show the official logo file (the ring and arrow with the name). The name is never typed as text in its place.
- **The start screen leads.** It says how many posts wait for this person and by when, with one button to start. Under it, the four steps every post takes (we're writing, waiting for your yes, ready to go out, posted this month) with how many posts are at each.
- **Yes, a change, or don't post.** Each post is its own screen: the picture, the words people will read, where and when it goes out, and three buttons that are sentences. A change needs a note and can carry a file. Every answer gets its own screen with "I made a mistake. Undo that." Nothing is approved in bulk, and an email never approves anything.
- **An approval belongs to one exact version.** The words and the art are kept as one checksum. New words or new art make a new version, the old yes no longer counts (and the record says so), and the firm is asked again. An answer names the version that was on screen; if the post changed in the meantime the answer is refused and the page shows the new one.
- **Approval order per firm.** One or two steps, each with its own people and time to answer. Step 2 looks after step 1 says yes. A time limit sets the look-by date and the reminder; a post never approves itself.
- **Ask for a post.** Three questions (what, a picture or file, when), then a read-back before sending. When a file is added the page asks whether a client is in it: no, yes with written permission, or yes and not sure. "Not sure" holds the files until we check. A request that names a result under the firm's line is flagged and never drafted.
- **Things you asked us for.** Each request with one sentence on where it stands and "Ask us about this one".
- **How last month's posts did.** One sentence, one chart: how many people saw each post, per place, with the source and dates. No totals for the firm and no row of big numbers. Posts on the Google listing say plainly that Google does not count them. A link to Recon where the firm has it.
- **Private links, no password.** Each person has their own link, so every answer carries a name. Nothing in a link names the firm or the person. A link can be turned off or replaced in one click. The first time a link opens on a new device the page can email a six-digit code (on by default; a switch under More options); the device is then remembered for 180 days with one cookie.
- **Nothing reaches a firm until it is turned on.** A new firm starts off: its people cannot open their links and every email comes to Optima instead, marked as not sent to the firm. Turning a firm on takes a ticked box.
- **One email a day at most** per person: what is waiting, when something new is waiting or a look-by date is tomorrow. One button, which only opens the page.
- **Files.** Pictures, PDFs and Word files up to 15 MB, checked by content as well as name, kept under random names in a private folder and shown only through signed addresses that stop working after a few hours. Removed 30 days after the post goes out; the approval record stays.
- **Operators: Optima → Content → Social.** Opens on what waits on us (plugin-first rule 52), then the firms. A firm's view has its people and links, posts, requests, the approval record with a download, the email each person gets, and its settings and on switch under More options. A signed-in operator who opens a link sees a preview that saves nothing.
- **Inbox.** `Optima_Social_Inbox::kinds()` returns one kind, `social`: new requests, questions, changes asked for, posts a firm said not to run, and any post that went out without the firm's yes.
- **The routine's side (`optima-social/v1/sync/...`).** The site never holds a key to the scheduling tool. A scheduled routine sends posts in and reads answers, requests and questions out, with one key made on the Social screen, shown once and kept only as a keyed hash.
- **A sample firm** with made-up posts, requests and numbers, so every button can be pressed before a real firm is set up. It can't be turned on and only ever emails Optima.
- **Site log.** Every answer and every request adds a line when Optima Core is there to keep it.
- Tests: `tools/tests/social-flow.php`, `tools/tests/social-inbox.php`.
