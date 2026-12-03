# Social center (first called Social review): spec (2026-11-24, step 1 approved 2026-12-03)

A private page on each client's own website where the client looks over the social posts we made
for them and approves them, or asks for changes, before they go out. Built for busy owners on a
phone: one link, no password, plain words, three buttons.

Status: Joy said go on step 1 on 2026-12-03. Step 1 ships as `scout-social` 0.1.0, tested on a
local install with every Scout plugin. The same day Joy widened the goal to a social center (see
below), then asked for step 2 to show the client's social plan for the next few months, with
approvals, notes, uploads and requests (see "Step 2"). Step 2 and the dashboard client view are
built as `scout-social` 0.2.0, named the **Social center** at `/social-center/`, tested on a local
install and not released (merging to `main` releases it to every client site).

## Why

- Vista Social's own approval pages are hard for clients to read: they can't tell what they're
  looking at, where it posts, or when (Joy, 2026-11-24).
- Sean wants it client facing, easy to reach, and on the client's own site, with each brand kept
  separate for owners with more than one business (Sean, 2026-11-24).
- Review requests now live in texts and emails, so nobody can see at a glance what is waiting.

## Decisions made (Joy and Sean, 2026-11-24)

| Question | Answer |
|---|---|
| Where posts are made | **Vista Social is the source.** Every post is drafted and scheduled there. Nothing is typed twice. |
| What the client can do | **Approve only.** Approve, or Request changes with a note. Clients never edit captions. |
| How posts reach the site | **Scout's tools sync on a schedule.** No Vista API plan needed. The API is a later upgrade. |
| Plan | **Comes with The Whole System** (catalog tier `whole`). |
| Campaigns | **Posts are approved one by one.** A campaign is a folder, with an "Approve all" button. |
| Pilot | **The first client to pilot it.** One site per brand, so a multi-brand owner gets one page per brand. |
| Reminder emails (Joy, 2026-12-03) | **From Scout, team@scoutraleigh.com, in Scout's branding.** The ask comes from us, and replies land in our inbox. |
| How far reviewers see (Joy, 2026-12-03) | **The next 60 days, plus the last 30.** Older posts leave the page, which matches pictures being deleted 30 days after a post goes out. |
| Client view (Joy, 2026-12-03) | **A dashboard they click through, clear about what needs them.** First "dummy proof it" (one question per screen), then, the same day, "make it more dashboard-y... make it click through able, just make it clear what they need to do". See "Client view" below. It replaces the client-facing parts of "What the client sees" and step 2's four-part switch. Campaigns and Approve all stay on Scout's side only. |

## The plugin

- Slug `scout-social`, name **Social center** (Social review until 0.2.0). Its own plugin and
  release, self-updating like the others. Requires `scout-build` (for To do, the Site log and the keys).
- Catalog: tier `whole`, summary "See the social posts we made for you, and approve them before
  they go out."
- Dashboard: lives in **To do** (it is waiting on a person). Home shows "3 posts waiting on you"
  when there are any. Operators get a **Social center setup** screen under Scout tools for
  settings and reviewers.

## Client view: a dashboard they click through (Joy, 2026-12-03, built in 0.2.0)

How we got here, in Joy's words the same day:

1. On the step 2 mockup: "can we rethink this and dummy proof it... it needs to be extremely
   child friendly/old person friendly", then "the client view of it". That became a one
   question per screen flow (mockup v2), and Joy said "that looks pretty good".
2. While it was being built: "we can make this a bit less dummy proof... make it more
   dashboard-y... make it click through able, just make it clear what they need to do".

**The rule it became:** open on what needs them, make every row and tile clickable, and keep one
clear choice per screen once they click in. The page is a small dashboard first and a guided flow
second. Scout's side (To do, emails, the operator screen, the sync) does not change.

**Home.** Their business name at the top, "Hi Pat.", and what needs them with a time ("5 things
need you. It takes about 3 minutes."). A **Needs you** card lists each waiting post, plan and photo
ask in date order (picture, what it is, when it goes out) with **Start with the first one**. Under
it, four tiles, two across on a computer and one across on a phone:

- **Your posts:** "8 posts coming up. 5 need you."
- **Your plans:** "January needs you. February: we're still making it."
- **Ask us for a post:** "Tell us what to post about." or how many they asked for.
- **Send us photos:** "Originals from your phone are best." or how many they sent.

When nothing waits, the Needs you card says so with a check, and the tiles stay.

**Clicking in.** Each row opens one screen with **Back**, "1 of 5" and **Skip for now**:

- **A post:** "Here's a post for Instagram. It goes out on Friday, December 4." The picture,
  whole, and "The words with it". "Can we post it?" **Yes, post it**, **Ask for a change** (opens
  a box, a note is required) or **Don't post it** (opens a box, a reason is optional).
- **A month's plan:** "Here's our plan for January." The goal sentence and a row per planned post
  (picture or "Photo needed", day, idea), with "Send us a photo for this one" on rows that need
  one. "You'll still see each post before it goes out." **Yes, looks good** or **Ask for a
  change**.
- **A photo we need:** "Can you send us a photo? For a post on Friday, January 29, we need a photo
  of a winter wedding." **Send photos** or **I don't have one**.
- After every answer the next thing that needs them opens, with a note on top saying what happens
  next ("Thank you. We'll post it on Friday, December 4.") and **Undo**. When nothing is left it
  goes home.

**Your posts** lists every post from the last 30 days to the next 60 with a word and a mark ("Needs
you", "✓ You said yes", "We're changing it", "✗ Not posting"); an answered post shows what they
said and "Changed your mind? Call or text us." **Your plans** shows each month with its state.

**Send us photos:** choose photos, see them, then "Are there people in them?" (No people / Yes,
there are people). If yes: "Is everyone OK being posted online? If there are kids, a parent has
to say yes." (Yes, everyone is OK / No, or I'm not sure). Then "What are they from?" (can skip). A
progress bar shows while they send. "Not sure" keeps the photos and marks the people in them not
to be posted. A file that is not a photo or video is left out with a note, and one over the
host's limit says "One of those is too big to send here. Call or text us and we'll help you send
it."

**Ask us for a post:** one box, "What should we post about?", with the date in their own words
("Our Valentine's dinner, before February 14"), optional photos, then the list of what they asked
for with where each stands and **Ask how it's going** (once a day). No date picker and no channel
checkboxes: Scout picks where it goes and asks by phone or text if anything is unclear.

**Rules for every screen:**

1. Open on what needs them. Every row and tile is a button to its own screen.
2. One clear choice per screen once they click in, the main one first and filled.
3. Words say what happens: "Yes, post it", "Send us photos". No "approve", "upload", "request",
   "campaign", "files", "submit" or Vista words.
4. 17px body, big rows and buttons (44px or more), no uppercase labels.
5. **Back** at the top and "Stuck? Call or text us" with the help number at the foot of every
   screen. The phone's own back button goes back one screen and never leaves the page mid-send.
6. Every new screen starts at the top, with its heading focused for screen readers.
7. Text boxes carry "Tip: tap the microphone on your keyboard to talk instead of type." An empty
   Send gets a calm nudge, never a red error. Typing is kept if they go back.
8. Status is a word and a mark (✓, ✗), never color alone.

**Gone from the client's view:** List, Calendar and Campaigns, the filter, Approve all, step 2's
Plan, Posts, Requests and Files switch, date pickers, checkboxes, drop-downs and the link box.
Campaigns and Approve all stay on Scout's side only.

**Build note.** Step 1 (0.1.0) was never released, so its client page (`review.js`,
`review.css`) was replaced by `center.js` and `center.css` before the first release, and no
client ever sees the old one. The server side stays: storage, the import, the private link and
cookie, and the answer endpoint, with new actions for plan answers, photo asks, requests, uploads
and undo.

## Calendar and monthly report (Joy, 2026-12-03, built in 0.2.0)

Joy's words the same day: "can we make it more like a dashboard, that also shows a calendar view
or somethign? by week, by month or one by one... something?", "and then the reports are on there
too...", "we hafe access to vistasocial so...", "how would a professional do it... and what shoudl
we do with our vista social plugin with this".

**How the pros split it.** Agencies keep one tool as the engine (scheduling, publishing,
approvals, analytics) and give the client one branded place that reads from it. For Scout that is:

- **Vista Social is the engine and the source of truth.** Posts are made, scheduled and published
  there, and its numbers are the report's numbers. Answers on the Social center go back to Vista's
  approval step (the sync, below), so nobody approves twice.
- **The Social center is the client's front door,** on their own site: what needs them, the
  calendar, the month's report, plans, photos with the consent questions, and requests. Vista's
  own Shared Calendar can collect approvals with no login, but it shows Vista's brand and has no
  requests, photo consent or plain-word report, so it stays Scout's internal tool.

**Calendar.** Week, Month or One by one on Home. Posts with picture, time and status; planned ideas
from the month plan on days with no post yet; a mark per status with a legend in words (never
colour alone). A phone starts on Week, a wider screen on Month; the browser remembers the pick.

**Monthly report.** Scout imports one report per month (the `report` list in the import file),
built from Vista by `Scout-Internal/ops/tools/vista-report.py` so the math is the same each month:

- Times seen is impressions added up by day. Daily reach is never added up (the same person counts
  again each day).
- New followers is last count minus last month's last count. Followers are never added up.
- Google's listing actions (calls, directions, website visits, messages) stay their own number,
  never mixed into likes, comments and shares.
- The change from last month shows only where every network in that number had a full month
  before, so a network that joined partway through never reads as a jump.
- Clients with Recon get a link to their Recon report as well; the Social center report covers
  social only.

## Phone stacks, laptop gets a sidebar (Joy, 2026-12-03, built in 0.2.0)

Joy, after approving the calendar and report version: "can we do this as a mobile version since it
stacks well, but for hte desktop version be more like a dashbaord with a sidebar?"

- **Phone and tablet (under 1000px):** unchanged. One column, home tiles and Back to move around.
- **Laptop (1000px and up):** a white sidebar on the left with the business name, then Home,
  Calendar, Monthly report, Plans, Ask for a post and Send photos, then Scout's number at the
  bottom. A count shows beside each part with something waiting (Home counts everything; Plans and
  Send photos count their own). The current part has a bar and `aria-current="page"`, so it is
  never shown by colour alone. The sidebar stays in view as the page scrolls.
- **Back:** the sidebar replaces Back on the parts themselves. A post, plan or photo ask opened
  from a part keeps Back, "1 of 5" and Skip for now, and the sidebar keeps that part marked.
- **Calendar** gets its own screen from the sidebar, with bigger days. Home keeps its calendar.
- **Home** splits into two columns from 1240px, when there is room beside the sidebar.
- Help moves into the sidebar, so it is still on every screen. The talk-to-type tip is hidden on
  a laptop, since it is about a phone keyboard.

## The Scout look (Joy, 2026-12-03, built in 0.2.0)

Joy, after approving the sidebar: "can we mkae this look a bit prettier... more scout-y"

- **Fonts:** Hanken Grotesk for words, Geist Mono for small labels and numbers, as on Scout's own
  site. The dashboard rules keep system fonts in wp-admin (`tools/admin-kit/DESIGN.md` §4); the
  Social center is a page the client opens on their phone, outside wp-admin, so it uses the brand
  fonts. Both files ship inside the plugin (Latin only, SIL Open Font License 1.1), so the page
  still asks no other site for anything. Admin screens are unchanged.
- **Home:** one cerulean welcome band (the deep fill, `--sh-accent-fill`, so white text passes
  AA) with today's date as a small label, "Hi Name.", how much is waiting and a white **Start with
  the first one** button. A faint bolt sits on the right of the band. Words never sit on the bolt,
  and it hides on a phone. When nothing waits, the band says so with a tick and no button.
- **Labels:** each part opens with a small cerulean mono label above its title (CALENDAR,
  MONTHLY REPORT, PLANS, SEND PHOTOS, ASK FOR A POST). Card counts read "10 THINGS" in mono.
- **Report:** numbers as tiles with the label on top; a colored dot beside each network's name
  (Facebook cerulean, Google teal, Instagram coral, LinkedIn violet, others a gray ring), always
  with the name written next to it; top posts numbered 01, 02, 03; and Scout's note under the
  bolt as **A note from Scout**.
- **White-label sites** (`SCOUT_HUB_BRAND` false): no bolt and no Scout name anywhere on the page;
  the note reads **Our note**. Everything else is the same.

## Lives on Scout's site; sign in with the link plus an emailed code (Joy, 2026-12-03, built in 0.2.0)

Joy's direction, verbatim: "so this will live on scout's site and each client will have a /
client - name whatever slug.. and a password to get in....but it should be they have to write
thier name on it with the password so we can log who requested or made the chagnes...." Offered
a shared password with a name box, or the link plus an emailed code, Joy picked the code: "lets
do the link plus emailed code... it's perfeft".

- **One site, one address per client.** The plugin runs on Scout's site. Each client is added on
  Social center setup with a name, an address (`/social/<address>/`), a logo and campaign goals.
  Everything they see or send carries their client, and their page only ever reads their own.
- **People, not passwords.** Scout adds each person at the client by name and email. They open
  the client's link, type their email, and type the 6-digit code we email them. Nobody has a
  password to forget or share, and a shared link alone opens nothing.
- **Logged under their name.** Every answer, request, photo and "how's it going" carries the
  person's name and email, on the item, in To do and in Scout's email.
- **Safe by default.** The code works once, for 15 minutes, with 5 tries, and new codes are
  limited per email and per network. The sign-in screen reads the same for any email and any
  address. The phone stays signed in for 90 days after the last visit, on that client's address
  only. Scout can sign a person out or remove them. Sign-in starts off for every new client and
  goes on when the work is ready to show.
- **Needs before launch:** the site has to send email reliably, or codes land in spam (a question
  for Sean in Scout's private records). Photos and videos land on Scout's site, so its storage
  limit matters.
- **Supersedes** the per-reviewer `?k=` links under Access below.

## What the client sees

(Step 1 as first built. The client-facing parts are replaced by "Client view" above.)

Address: `/social-review/` on their own site. Opens from a private link (see Access).

**Top of the page:** "4 posts are waiting on you. Please look them over by Friday, December 5."
A toggle for **List · Calendar · Campaigns** and a filter that starts on **Waiting on you**
(other choices: Approved, Changes asked, Not posting, Posted, Everything). When nothing is
waiting, it opens on Everything.

**Each post is a card that reads like a sentence:**

- "Goes on **Instagram** on **Friday, December 12 at 6:00 pm**."
- The picture or video, shown whole at its own shape, with stories and reels in a tall phone
  frame. Nothing is cropped. (Changed in the build, 2026-12-03: fixed square and wide frames
  shrank tall 4:5 feed posts.)
- The caption in full, with hashtags and links as they will appear.
- "Please review by **Friday, December 5**." Red when it's late, with the word "Late" beside it.
- The campaign it belongs to.
- Three buttons: **Approve**, **Ask for changes** and **Don't post this**. Ask for changes opens a
  box: "What should we change?" A note is required. Don't post this (Joy's "deny", 2026-12-03)
  asks "Why not? (optional)". In Vista both send-backs are a rejection with the note.
- After a choice, the card says what happened in words: "You approved this on Dec 3. It will
  post Dec 12." or "You asked for changes on Dec 3. We'll send a new version."

**Views:**

- **List (default):** sorted by review-by date, most urgent first. This is where approving happens.
- **Calendar:** a month grid with each post on its go-live day, a small picture and the network.
  Tapping one opens its card. For spotting gaps and clashes.
- **Campaigns:** one folder per campaign with its dates, a one-line goal ("Fill December
  Saturdays"), and "4 of 6 approved". **Approve all** asks first: "Approve all 4 waiting posts in
  Holiday parties?" Posts with no campaign go in **Everyday posts**, so nothing is ever lost.

**Plain-language rules for the page:** no Vista words (no "workflow", "publication", "queue").
Status is a word plus a shape, never color alone. Built for every screen, fast especially on a
phone. Follows the Dashboard design branch (`tools/admin-kit/DESIGN.md`) for spacing and type,
with the client's own logo at the top.

## Access

(0.1.0. Replaced in 0.2.0 by the link plus an emailed code, above.)

- **Private link per reviewer:** `/social-review/?k=<token>`. The first visit swaps the token for
  a cookie, so the address bar stops showing it. No password, no WordPress login.
- Each reviewer has a name and email, set by operators. Every answer records who gave it and when.
- Operators can make a new link (the old one stops working) or remove a reviewer.
- Logged-in owners and staff with the right role see the same page from To do.
- The page is `noindex`, sends `X-Robots-Tag: noindex`, is left out of the sitemap and search,
  and shows nothing at all without a valid link (a plain "This link has expired. Ask Scout for a
  new one." page).
- Images are stored in `uploads/scout-social/` under random names and deleted 30 days after the
  post goes out.

## How posts get there (sync)

Each site is matched to its own Vista profiles (set on the operator screen, never in this repo).

1. **To the site.** A Scout routine reads that site's Vista posts that are in review or scheduled,
   from today forward, and sends them to `scout-social/v1/sync` with the site's key (Bearer, made
   on the operator screen, stored encrypted like the hub keys). Per post: Vista id, network,
   type, caption, media, post date and time zone, review-by date, campaign tag, campaign note.
2. **Back to Vista.** The same routine reads `scout-social/v1/answers` and applies each one in
   Vista: Approve approves the post; Ask for changes rejects it with the client's note as the
   comment and leaves an internal note for whoever made it.
3. **Edits after approval.** If a post changes in Vista after the client approved it, the site
   sees a different caption or media and puts it back to **Waiting on you**, with "We updated this
   post. Please look again."
4. **Timing.** Every 3 hours from 8 am to 8 pm in the site's time zone, plus on demand ("Sync
   now"). The page says "Last updated 2:00 pm" so nobody wonders.

**Campaigns come from Vista tags:** a tag that starts with `Campaign:` is the campaign name
("Campaign: Holiday parties"). **Review-by** is 5 days before the post date, unless the post
carries a `Review by: 2026-12-05` tag.

**Checked against Scout's Vista tools (2026-12-03).** Reading posts returns the caption, media,
post time and time zone, network, tags and the review step, so all of the above can be read.
Two things in the first draft cannot: a post's internal note and Vista calendar notes have no
read tool, so review-by moved from the internal note to a tag, and the campaign's one-line goal
is typed on the operator screen until a readable home is found (a Vista idea is the first thing
to try in step 2). Approving or rejecting takes the post's id, the decision and an optional
note, which is everything step 2 needs.

**Vista review steps.** Scout's tools approve one review step at a time. A post whose Vista
workflow has two steps (Joy, then the client) would only move to the next step. Set the client's
profiles so the client is the only review step, or the last one, before the pilot.

## Safe defaults

- **A post nobody answered does not go out.** It stays in review in Vista. Two days before the
  review-by date and on the day, the reviewer gets one reminder email. Once it's late, the post
  shows on Scout Desk as overdue so Joy or Sean decide what to do.
- **Nothing reaches a client until Joy turns it on for that site.** Reviewer emails, reminders and
  links stay off per site until an operator switches them on (CLAUDE.md, "Client contact waits
  for Joy's go").
- Every approval and change request writes a Site log line (kind `social`), so the monthly
  update and the Sheet see it.
- The routine never publishes, deletes or reschedules anything in Vista. It only approves or
  rejects what is already in review.

## Social center (Joy, 2026-12-03)

Joy's direction, verbatim: "specializing for our specific clients, social media center, wehre
they can request social posts for things, requesting whatever we ahve access to, a blog,
instagram, facebook and whatever, and hten an area where we display all posts that we are
creating and it just being pushed throught eh plugin, and hten they can approve, deny, give
edits, upload files, etc.... and then ask for updates... and then idk..w hatever else we should
do for interaction, maybe we do a reports file for them too based on vista social and what that
looks like...."

Proposed shape (PROPOSED, waiting on Joy): one private page per client on the same link, in five
stops.

1. **Review** (built, 0.1.0): approve, ask for changes, don't post this.
2. **Ask Scout:** request a post (what it's for, the date, where it goes, picked from only the
   channels Scout runs for that client, as connected in Scout's Vista, plus the blog where the
   plan has one), upload files, and ask for an update on any post or request. Each request shows
   Got it, Working on it, Ready for you, Posted. New requests email team@. Each request is
   checked against the client's plan, and work outside it goes to Joy before anyone builds it.
3. **Vista sync** (the sync below): requests become Vista ideas and uploads go to the Vista media
   library, as well as posts and answers.
4. **Results** (built in 0.2.0 as the monthly report, imported by file until the sync): a short
   monthly report from Vista's numbers in plain words (what went out, how many times it was seen,
   the top posts, Scout's note). Clients with Recon also get a link to their Recon report.
5. **Blog:** blog drafts on the client's own site show in the same list to approve, with a
   preview link.

Uploads (proposed): pictures, video and PDF only, checked by content, kept out of the public
media library, location data stripped from photos, removed after 90 days.

## Step 2: plan, requests and files (Joy, 2026-12-03, PROPOSED)

Joy's direction, verbatim: "Make sure we start with the scout playbook / I want to be able to
showcase on their site their social media plan for the next few months for them to be able to
approve and add input on and even upload files to add to their files to help us figure it out /
And they can even in put requests for things"

**Trigger (platform map: build inside real client work).** The pilot client's plan calls for a
quarterly social package, the first one due mid December. That package is the first plan this
page shows. Clickable mockup for Joy, with the pilot's real photos: Scout-Internal
`ops/social-review/README.md`.

**One private page, four parts** (replaced for the client by "Client view" above; the plan, requests and files below stay). The same link and cookie as step 1. A switch at the top:
**Plan · Posts · Requests · Files**, each with a count of what waits on the client. Posts is the
step 1 review. Inside Posts, the List, Calendar and Campaigns choice becomes a "Show as" menu so
there is never a switch inside a switch. The top line names what needs them first: "Your January
and February plans are ready for you. Please look them over by Friday, December 11."

**Plan.** The next three months, one box per month:

- The month's goal as one sentence, and a count ("5 posts: 4 on Instagram and Facebook, 1 on
  Google").
- Each planned post on its own row: the date, where it goes, what it's about in one line, the
  photo we plan to use (whole, never cropped), or "Photo needed" with a question ("Do you have
  photos from a winter wedding? Send us a few.").
- Per row: **Add a note** and **Send photos** (opens Files with that post picked).
- Per month: **Approve January's plan** or **Ask for changes** (a note is required). Approving a
  month says yes to the ideas. Each finished post still gets its own yes under Posts before it
  goes out.
- A month still in the works shows "Still planning", the idea so far, the date it will be ready,
  and **Add your ideas**.
- A plan nobody answers by its date: we keep going, and every post still waits for its own yes.
  (PROPOSED, Joy to confirm.)

**Requests.** "Ask us for a post": what it's for (required), when (optional), where (at least one,
from only the channels Scout runs for that client, plus their blog when the plan has blog posts),
and photos or files (optional). Each request shows Got it, Working on it, Ready for you, Posted,
Scout's latest word on it, and **Ask for an update**. Every request is checked against the
client's plan; one that needs more than the plan covers shows "We'll call you about this one" and
goes to Joy before anyone builds it (Scout's project manager loop, step 3).

**Files.** "Send us photos, videos or files", originals with no filters. The form asks:

- **Is anyone in them?** If yes: who, and a box that must be checked: "Everyone in them is OK
  being on our social. For anyone under 18, a parent said yes." (Content playbook Part 4, item 5.)
  Photos of people without the box checked are never sent.
- **What are they for?** Anything, a month, a planned post or a request.
- **Too big to upload?** A Google Drive or Dropbox link instead (phone videos often pass the
  host's upload limit).
- "What you've sent" lists each file with who sent it, when, what it's for and the consent answer.

**Where client words go (the playbook loop).** Every note, change request and request is a
source: the operator screen has **Copy notes for the client repo**, which gives dated, verbatim
lines for the client's inputs or critique log, and the claims gate runs before any fact from them
is used (content playbook 2.2; Part 4, item 13: the client's corrections win over ours).

**Where the plan comes from.** Written in the client repo beside the client's post sets (Site
Standard: content starts in the client repo) and loaded with **Import plan** on the operator
screen, the same way step 1 imports posts. Vista ideas can feed it in the Vista sync stop.

**Scout's side.** Every approval, change request, note, request, update ask and upload adds a row
to **To do** (key `inbox`, a `scout_hub_inbox` row: "The client asked for changes to February's plan")
and emails team@ in Scout's branding. Import plan, reviewers and settings stay under Scout tools
(Site Standard rules 39 and 40).

**Storage and visitor data (Site Standard rule 24).** Plan months and requests are private post
types; notes are post meta with who and when. Uploads go to the private `uploads/scout-social/`
folder under random names, are type-checked by content, lose their location data, and leave the
page after 90 days. `visitor-data.json` lists notes, requests, uploads, who sent them, the consent
answer and how long each is kept.

**Plain-language and design rules.** Same as step 1: no Vista words, status as a word plus a
shape, the Dashboard branch, the client's logo at the top at its own shape (wide wordmarks
included). Utility headings ("Your requests", "What you've sent") are fine; each part opens on a
full-sentence line.

**Step 2 picks (proposed on the Scout Desk card 2026-12-03, built that way in 0.2.0; Joy can
still change them before the first release):** the page is the **Social center** at
`/social-center/` (`/social/` could clash with a venue's social events page); uploads are copied
to the client's files with Scout by the sync routine, then leave the site 90 days after they
arrive; a plan nobody answers by its date: we keep going, and each post still needs its own yes.

## Build order

1. **Page with sample posts** (no sync): the three views, the card, the buttons, the access link.
   Joy reviews it with real holiday posts loaded by hand. Done 2026-12-03 (0.1.0).
2. **Plan, requests and files** (step 2 above), on the same page, with the dashboard client view,
   the calendar and the monthly report. Built 2026-12-03 (0.2.0), tested on a local install, not
   released.
3. **Sync endpoints and keys**, then the Scout routine (listed in `Scout-Internal/ops/routines.md`).
4. **Reminders, To do and Home counts, Site log lines.**
5. **Pilot** on one client's staging site, then live.
6. **Later:** Vista API instead of the routine, if the plan is worth it.

## Open

- The pilot client's plan, reviewers and Vista review steps: questions for Sean, in Scout's
  private questions doc. The pilot site has a staging install now.
- Step 2's sync runs as a Scout routine. Each site's sync key is saved as a network secret on the
  routine's environment, never in a repo. One run covers every site, so the cost stays at one
  run per slot, not one per site.
