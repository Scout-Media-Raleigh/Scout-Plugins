# Changelog

All notable changes to Scout Social Center (Scout Social Review before 0.2.0).

## 0.2.0 (2026-12-03)

Step 2 of the spec (`docs/social-review-spec.md`): the client's plan, requests and files, and the
client view as a dashboard they click through (Joy, 2026-12-03: "make it more dashboard-y... make
it click through able, just make it clear what they need to do"), with a calendar and the monthly
report on it (Joy, 2026-12-03: "a calendar view... by week, by month or one by one", "and then
the reports are on there too"), stacked on a phone and with a sidebar on a laptop (Joy,
2026-12-03: "a mobile version since it stacks well... with a sidebar"), in Scout's own look
(Joy, 2026-12-03: "can we mkae this look a bit prettier... more scout-y"), living on Scout's
own site with one address per client and a sign-in that logs who did what (Joy, 2026-12-03: "so
this will live on scout's site and each client will have a / client - name whatever slug.. and a
password to get in....but it should be they have to write thier name on it with the password so
we can log who requested or made the chagnes...." and "lets do the link plus emailed code...").

- **Renamed to the Social center, on Scout's site, one address per client: `/social/<address>/`.**
  Scout adds each client (name, address, logo, campaign goals, a sign-in switch that starts off)
  under Social center setup. Every post, plan, request and sent file carries its client
  (`_ss_client`), every query on them is narrowed to the client whose page is open, and anything
  read by its id is checked, so nothing crosses between clients. Reports are kept per client
  (`scout_social_reports__<address>`). The 0.1.0 page at `/social-review/` was never released, so
  nothing redirects. `SCOUT_SOCIAL_BASE` changes the `social` part.
- **Sign in with the link plus an emailed code.** Each person is added by name and email. On the
  link they type their email, get "123456 is your Social center code" by email, and type it in.
  The code is 6 digits, works once, for 15 minutes, with 5 tries; one email can ask once a minute
  and 5 times an hour, one network 30 times an hour. Only hashes are stored. The screen reads the
  same for any email and any address, so it never shows who is on a list. A cookie on that
  client's address only (`scout_social_center`, HttpOnly, SameSite Strict, signed for that
  client) keeps them signed in for 90 days after their last visit. "Signed in as Name (email).
  Sign out" on Home and in the sidebar. **Sign them out** and **Remove** on the setup screen. The
  per-reviewer `?k=` links from 0.1.0 are gone.
- **Every action is logged under the person's name and email:** answers, plan answers, photo
  asks, requests, "how's it going" and sent files, on the item, in To do and in Scout's email.
- **Home opens on what needs them.** "Hi Name." and "5 things need you. It takes about 3
  minutes.", then a Needs you card listing each post, plan and photo ask in date order with
  Start with the first one, then the calendar, the month's report and three tiles: Your plans,
  Ask us for a post, Send us photos. One column on a phone. Rows and tiles click through to one
  screen each, with Back, "1 of 5" and Skip for now.
- **On a laptop, a sidebar (from 1000px):** Home, Calendar, Monthly report, Plans, Ask for a post
  and Send photos, with a count where something waits for them, the business name on top and
  Scout's number at the bottom. The current part is marked with a bar and `aria-current`. Calendar
  gets its own screen with bigger days. Home goes to two columns from 1240px. The page shell is now
  a sidebar `nav` beside the `main`; on a phone the sidebar stays hidden and nothing changes.
- **The Scout look.** Hanken Grotesk and Geist Mono, served from the plugin (`assets/fonts/`,
  SIL Open Font License 1.1) so the page still asks no other site for anything; the admin screens
  keep the WordPress system fonts. One cerulean welcome band on Home with the date, the greeting
  and a white Start button. Small mono labels above each part's title. Report numbers as tiles,
  a fixed colored dot per network beside its name, top posts numbered 01 to 05, and Scout's note
  under the bolt. The bolt and Scout's name hide on white-label sites (`SCOUT_HUB_BRAND` false).
- **Your calendar:** Week, Month or One by one, with arrows from 30 days back to the last thing
  planned. Each post shows its picture, time and status; planned ideas show on days without a
  post yet. The month grid marks each day with a shape per status and a legend in words; tapping
  a day lists it underneath. A phone starts on Week, a wider screen on Month, and the browser
  remembers the last view picked.
- **How your posts did:** monthly reports, imported with posts and plans (the `report` list): times
  seen; likes, comments and shares; actions on Google; new followers; link clicks; posts. The
  newest shows on Home with three numbers and the change from the month before in words; its own
  screen adds Scout's note, what each number counts, each network, the top posts with links, and
  the months before. A change shows only where the import gives the month before, so a network
  that joined partway through never looks like a jump. The last 12 months stay; setup lists them
  with Remove this report.
- **Posts:** Yes, post it; Ask for a change (note required); Don't post it (reason optional).
  After each answer the next item opens with a note saying what happens next and an Undo button.
  Posts already past their day leave the queue; Scout picks a new day.
- **Month plans:** import a plan per month (a goal sentence and a row per planned post). They say
  Yes, looks good or Ask for a change. A plan still being made shows as "We're still making it"
  and asks nothing. A plan nobody answers by its date: we keep going, and each post still needs
  its own yes.
- **Photo asks:** a planned post can name the photo it needs from them. They send photos or say
  they don't have one.
- **Send us photos and videos:** picked from the phone, sent one at a time with a progress bar,
  checked by what is inside, up to 200 MB or the host's limit. Two questions travel with them:
  are there people in them, and is everyone OK being posted. **Location is taken out of every
  photo and video when it arrives.** Files leave the site 90 days after they arrive.
- **Ask us for a post:** a box, optional photos, and a list of what they asked for with where
  each one stands and Ask how it's going (once a day).
- **Scout hears about it:** each answer, request and upload is a To do row for operators
  ("Social center: {client}") and goes out in one email per client per batch (10 minutes after
  the last answer), naming the client and the person with their email, to
  team@scoutraleigh.com on Scout sites or the admin email on white-label sites
  (`SCOUT_SOCIAL_NOTIFY` to change it). Preview answers send no email.
- **Social center setup** opens on the Clients list (name, address, people, sign-in, new) with
  Add a client and the Help number. Each client's screen opens on New from the client (Done,
  Mark all done), then their requests (status and a word back), photos and videos they sent
  (view, download, remove), Copy notes for the client repo, month plans, monthly reports, People
  and sign-in, campaign goals, import posts, plans and reports, client name and logo, Remove
  every post and plan and Remove this client.
- **Help on every screen:** "Stuck? Call or text us at" the help number (Scout's number on Scout
  sites; set per site under Help number).
- Deleting the plugin now also removes clients, people, plans, every client's reports, requests,
  sent files and the activity list.

## 0.1.0 (2026-12-03)

Step 1 of the Social review spec (`docs/social-review-spec.md`), approved by Joy on 2026-12-03.

- **The review page, `/social-review/`.** One link per reviewer, no password. Posts show as cards
  that read like a sentence ("Goes on Instagram on Friday, December 12 at 6:00 pm."), with the
  whole picture at its own shape (stories and reels in a tall phone frame), never cropped, the
  full caption, the campaign and a review-by date that turns to "Late." when it passes. Approve,
  Ask for changes with a required note, or Don't post this with an optional reason (Joy's
  "deny", 2026-12-03). List, Calendar and Campaigns views, with Approve all inside a campaign
  after a yes. On a phone the calendar fits the whole week, each post a dot and a status mark.
- **What a reviewer sees:** the next 60 days and the last 30 (Joy, 2026-12-03).
- **Private links.** Only a hash of each link is kept. The first visit swaps the link for a
  cookie set only on the page's own address. Making a new link signs out every browser that used
  the old one. Links stay off until Scout turns them on for the site, so nothing reaches a
  client before Joy says the work is ready.
- **Safe behind a page cache.** The page is the same small shell for everyone; posts arrive by a
  POST after the link checks out, so a cached copy never shows one person's posts to another.
- **Social review setup** under Scout → Scout tools (operators only): change requests first,
  reviewers and their links, campaign goal lines, Import posts (.json, or .zip with pictures),
  and Remove every post.
- **Pictures** are copied into `uploads/scout-social/` under random names and removed with their
  post 30 days after it goes out, by a daily check.
- Not yet: the Vista Social sync (step 2); reminder emails from team@, To do and Home counts and
  Site log lines (step 3).
