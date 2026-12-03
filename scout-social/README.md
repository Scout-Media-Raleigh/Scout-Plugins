# Scout Social Center

A private page for each client on the site that runs the plugin (Scout's own), at
**`/social/<address>/`**, where they say yes to the social posts and month plans Scout made for
them, see them on a calendar, read how last month went, send photos and videos, and ask for posts.
Each person on the client's list signs in with the link plus a 6-digit code emailed to them, so
every answer, request and photo is logged under their name and email. It opens on what needs
them, like a small dashboard, and every row clicks through to one clear choice. Built for a busy
owner on a phone: one link, no password to remember, plain words.

Comes with **The Whole System**. Spec and build order: [`docs/social-review-spec.md`](../docs/social-review-spec.md).
Vista Social stays the engine: posts are scheduled and published there, and its numbers fill the
monthly report. For now Scout imports posts, plans and reports by file; the live sync is a later step.

## What the reviewer sees

- **Signing in.** Two short steps. "Sign in to see your posts.": they type their email and press
  **Send me a code**. "Check your email.": they type the 6 numbers and press **Sign in**. The page
  says the same thing whether or not the email is on the list, so it never tells anyone who is.
  **Send a new code** and **Use a different email** sit under the box, with "Nothing came? Check
  your spam folder." and the help number. After that the phone stays signed in.
- **Who is signed in.** "Signed in as Sam Rivera (sam@example.com). Sign out" sits on
  Home on a phone and at the bottom of the sidebar on a laptop.
- **Home.** "Hi Name." and how much is waiting: "5 things need you. It takes about 3 minutes."
  A **Needs you** card lists each post, plan and photo ask in date order, with **Start with the
  first one**. Then **Your calendar**, **How your posts did in {month}**, and three tiles: **Your
  plans**, **Ask us for a post** and **Send us photos**, each with a one-line status. On a phone
  it is one column in that order.
- **On a laptop, a sidebar (from 1000px wide).** The left side holds the business name and
  **Home**, **Calendar**, **Monthly report**, **Plans**, **Ask for a post** and **Send photos**,
  with a count beside each part that has something waiting for them, and Scout's phone number at
  the bottom. The part they are in is marked with a bar and read aloud as the current page. The
  sidebar replaces Back on those parts; a post, plan or photo ask opened from one keeps Back and
  keeps its part marked. From 1240px Home splits into two columns: Needs you and the calendar,
  then the report and tiles beside them.
- **The Scout look.** Hanken Grotesk for words and Geist Mono for small labels and numbers, the
  same fonts as Scout's own site, served from the plugin. Home opens on one cerulean welcome band
  with today's date, "Hi Name.", how much is waiting and **Start with the first one** in white.
  Each part opens with a small label above its title ("MONTHLY REPORT"). The report shows its
  numbers as tiles, a colored dot beside each network's name (Facebook, Google, Instagram and
  LinkedIn each keep their own color; the name is always written beside it), the top posts
  numbered 01, 02, 03, and Scout's note under the bolt as **A note from Scout**. On a white-label
  site (`SCOUT_HUB_BRAND` false) the bolt and Scout's name never show; the note reads **Our note**.
  Words never sit on the bolt, and the bolt in the band hides on a phone, so every line keeps its
  contrast.
- **Your calendar.** Three ways to see it: **Week** (seven days, each post with its picture, time
  and status), **Month** (a grid with a mark on each day that has something, a legend in words,
  and the tapped day's posts under it) and **One by one** (everything from today on, by date).
  Planned ideas from a month plan show on days that have no post yet, marked as ideas; one that
  needs a photo from them says so. Arrows move a week or a month, from 30 days back to the last
  thing planned. Every post opens. A phone starts on Week, a wider screen on Month, and the page
  remembers the last view picked on that device. On a laptop, **Calendar** in the sidebar opens it
  on its own screen with bigger days.
- **How your posts did.** The newest monthly report on Home: three big numbers (times seen;
  likes, comments and shares; new followers, or what that month has) with the change from the
  month before in words ("About 1.8 times as many as October"). **See the full report** opens the
  month: Scout's note, every number with one sentence on what it counts, each network, the top
  posts with links, and arrows to the months before.
- **A post.** "Here's a post for Instagram. It goes out on Friday, December 4." The whole picture
  at its own shape, never cropped, and the words with it. **Yes, post it**, **Ask for a change**
  (a note is required) or **Don't post it** (a reason is optional). A bar on top says "1 of 5",
  with **Back** and **Skip for now**.
- **A month plan.** "Here's our plan for January." The goal in a full sentence, then one row per
  planned post with its day and idea. **Yes, looks good** or **Ask for a change**. Saying yes to a
  plan says yes to the ideas; each finished post still waits for its own yes.
- **A photo ask.** When a planned post needs a picture from them: "For a post on Friday, January
  29, we need a photo of a winter wedding." **Send photos** or **I don't have one**.
- **Sending photos and videos.** Pick from the phone, then two questions: are there people in
  them, and is everyone OK being posted (a parent says yes for kids). "What are they from?" is
  optional. A progress bar shows while they send.
- **Ask us for a post.** A box, optional photos, and a list of what they asked for with where each
  one stands ("We got it.", "We're working on it.", "Ready.", "Posted.", "We'll call you about
  this one.") and **Ask how it's going** once a day.
- After each answer the next thing that needs them opens (or home, when nothing does) with a
  short note on top saying what happens next and an **Undo** button. Undo works until they move
  on, and up to an hour later on the site's side. The phone's back button goes
  back one screen and never leaves the page mid-send.
- A call or text line with the help number is on every screen. Status is always a word and a
  shape, never color alone. Every target is at least 44px.

## Who can open it

- **One link per client, one list of people per client.** Scout adds each person by name and
  email on the client's setup screen. Everyone at that client uses the same link,
  `/social/<address>/`, and signs in as themselves.
- **The code.** 6 digits, sent by email, good for 15 minutes and for one sign-in. Five wrong tries
  and it stops working. One email address can ask for a new code once a minute and 5 times an
  hour, and one network can make 30 tries an hour. Only a hash of the code is stored.
- **Staying signed in.** A cookie set only on that client's address keeps them signed in for 90
  days after their last visit. It is signed for that client, so it never opens another client's
  page. **Sign them out** on the setup screen ends every session that person has; **Remove**
  takes them off the list.
- **Sign-in starts off for a new client.** Until an operator turns it on, only Scout can open the
  page. Turn it on when the work is ready to show.
- **Scout's operators** who are signed in see any client's page as a preview. Their answers change
  the page and show in To do, and send no email.
- Anyone else, on any address, sees the same sign-in screen, and no code is ever sent for an
  email or an address that is not on a list.
- Every answer, request, photo and "how's it going" carries the person's name and email, on the
  item itself, in To do and in Scout's email.

## Setup (operators only)

**Scout → Scout tools → Social center setup.** It opens on the **Clients** list: each client's
name, address, how many people, whether sign-in is on, and how much is new. **Add a client** takes
the name as they say it and an optional address (made from the name when left blank). **Help
number** is the one phone line every client page shows.

Each client opens its own screen, "Social center: {name}", which opens on what needs doing (Site
Standard rule 39):

1. **New from the client:** every answer, request and upload since the last check, with **Done**
   and **Mark all done**. Each one is also a row in **To do** for operators.
2. **Their requests:** set where each one stands and add a word they will see.
3. **Photos and videos they sent:** view, download or remove each one, with their people answer
   and what it is from. Copy them into the client's files; they leave the site 90 days after
   they arrive.
4. **Copy notes for the client repo:** their words, dated, ready for the client repo's inputs or
   critique log (content playbook 2.2).
5. **Month plans**, **Monthly reports** (each month's totals, with **Remove this report**),
   **People and sign-in** (their link with **Copy the link**, each person with when they last
   opened it, **Sign them out** and **Remove**, **Add person**, and **Turn sign-in on/off**),
   **Campaign goals**, **Import posts, plans and reports**, **Client name and logo**, **Remove
   every post and plan**, **Remove this client**, and **Where this shows**.

Nothing on these screens sends anything to a client. Scout sends the link when the work is ready
to show.

The screen is filed under Scout tools by its name (Site Standard rule 40).

### Email

**Sign-in codes** go from the site to the person who asked: "123456 is your Social center code",
with their first name, the client's name, how long it works, and "Didn't ask for it? You can
ignore this email." Codes only arrive if the site's email is set up to send (Scout Core's Email
screen); test it before turning sign-in on.

**To Scout:** one email per batch of client activity, sent 10 minutes after the last answer so a
run of answers arrives together, one email per client. It names the client, lists each answer
with the person's name, email and words, and links to that client's setup screen. It goes to `team@scoutraleigh.com` on Scout-branded sites and to the site's
admin email on white-label sites. Set `SCOUT_SOCIAL_NOTIFY` in `wp-config.php`, or use the
`scout_social_notify_to` filter, to send it somewhere else. Preview answers send no email.

### Import format

Upload `posts.json`, or a `.zip` with `posts.json` at the top and the pictures beside it. It can
hold posts, month plans, monthly reports or any mix.

```json
{
  "campaigns": [
    { "name": "Holiday parties", "goal": "Fill the open December Saturdays." }
  ],
  "posts": [
    {
      "id": "holiday-01",
      "network": "instagram",
      "type": "post",
      "caption": "Your team earned a night out.\n#HolidayParty",
      "media": ["holiday-01.jpg"],
      "post_at": "2026-12-12T18:00",
      "timezone": "America/Chicago",
      "review_by": "2026-12-05",
      "campaign": "Holiday parties"
    }
  ],
  "plan": [
    {
      "month": "2027-01",
      "goal": "The goal is to help engaged couples find their date with us.",
      "status": "ready",
      "review_by": "2026-12-11",
      "posts": [
        { "date": "2027-01-08", "what": "The ballroom empty, then full", "photo": "ballroom.webp", "network": "instagram" },
        { "date": "2027-01-29", "what": "A winter wedding", "need": "a winter wedding" }
      ]
    }
  ],
  "report": [
    {
      "month": "2026-11",
      "totals": { "views": 8400, "engagement": 160, "actions": 610, "followers": 14, "posts": 6 },
      "before": { "engagement": 90 },
      "networks": [
        { "network": "instagram", "views": 5200, "engagement": 110, "followers": 9, "before": { "views": 2300, "engagement": 41 } },
        { "network": "google", "views": 1300, "actions": 610 }
      ],
      "top": [
        { "network": "instagram", "date": "2026-11-18", "words": "Thanksgiving at our place", "views": 820, "engagement": 14, "img": "tg-carousel.jpg", "link": "https://www.instagram.com/p/example/" }
      ],
      "note": "Your Thanksgiving posts were seen more than anything else this month."
    }
  ]
}
```

Posts:

- `id`: the post's Vista id, or any short id of your own. Import the same id again to update it.
  If someone had answered it, it goes back to them marked as changed.
- `network`: `instagram`, `facebook`, `google`, `linkedin`, `tiktok`, `youtube`, `pinterest`,
  `threads` or `x`. `type`: `post`, `story`, `reel`, `video` or `carousel`.
- `media`: file names from the zip, or `https://` links. JPG, PNG, WebP, GIF, MP4, MOV or WebM,
  under 100 MB each.
- `post_at`: the local time in `timezone` (the site's time zone when left out).
- `review_by`: optional. Left out, it is 5 days before the post goes out.
- `campaign`: optional. Goals can also be typed on the setup screen.

Plans:

- `month`: `YYYY-MM`. One plan per month; import the same month again to update it.
- `goal`: one full sentence. `status`: `ready` (they are asked) or `planning` (shown as "We're
  still making it", not asked). `note`: optional, shown while planning.
- `review_by`: optional. Left out, it is 20 days before the month starts.
- `posts`: one row per planned post. `date`, `what` (a short idea, no full stop), and optional
  `photo` (a picture from the zip or a link), `network`, and `need` (what photo you need from
  them, which turns the row into a photo ask).

Reports:

- `month`: `YYYY-MM`. One report per month; import the same month again to replace it. The last
  12 months stay.
- `totals`: whole numbers, any of `views` (times seen), `reach` (different people; only a
  figure the network gives for the whole month, never daily reach added up), `engagement` (likes,
  comments, shares and saves), `actions` (calls, directions, website visits and messages from a
  Google listing; never mixed into engagement), `clicks` (link clicks), `followers` (the change
  in the month: last count minus last month's last count) and `posts`.
- `before`: the same numbers for the month before. The page says the change in words only where
  `before` has the number, so leave a number out when a network joined partway through last month.
- `networks`: optional. One row per network with its own numbers and its own `before`.
- `top`: optional, up to 5. `network`, `date`, `words` (the start of the caption), `views`,
  `engagement`, `img` (a picture from the zip or a link; left out, the row shows without one)
  and `link` (`https://` only).
- `note`: optional. One or two full sentences from Scout, shown first.
- Scout's routine builds the report from Vista Social's numbers so the math is the same every
  month. The page says the numbers come from each network's own counts.

## Photos and videos they send

- Each file is checked by what is inside it, not its name: JPG, PNG, WebP, GIF, MP4, MOV or WebM,
  up to 200 MB or the host's upload limit, whichever is smaller. 80 files an hour per reviewer.
- **Location is taken out when it arrives.** Photos lose their EXIF, XMP and text blocks (JPEGs
  are turned upright first). Videos have their GPS location written over with zeros.
- They are kept in `uploads/scout-social/in/` under random names, with an empty `index.php` and an
  Apache deny rule. On hosts that serve files without reading `.htaccess` (Nginx), the random
  names are what keep them private, so never link to that folder. Scout downloads them through
  the setup screen, which checks the operator.
- Unsent drafts leave after a day. Sent files leave 90 days after they arrive.
- Phones: iPhone Safari turns HEIC photos into JPEG when they are picked here, so location
  stripping works. A HEIC file sent from a computer is refused and counted as "didn't send".

## Where the data lives

- Clients are the `scout_social_clients` option (address, name, logo, sign-in switch, campaign
  goals). People are the `scout_social_reviewers` option, each with their client. Every post,
  plan, request and sent file carries its client in `_ss_client`, and the client's page only ever
  reads its own.
- Sign-in codes and the request counters are short-lived transients holding hashes, never the
  code or an IP address.
- Posts, plans, requests and sent files are private items (`scout_social_post`,
  `scout_social_plan`, `scout_social_ask`, `scout_social_file`): no screen of their own, no
  address, never in search or the sitemap. Scout Core's Change log is paused while they are
  written.
- Activity for To do and the email is the `scout_social_events` option, capped at 400 lines.
- Monthly reports are one option per client, `scout_social_reports__<address>`, the last 12 months, with any top-post
  pictures in `uploads/scout-social/`. They hold the business's own totals, nothing about a visitor.
- The calendar view a reviewer picks is kept in their own browser (`localStorage`), never sent.
- A daily check removes posts with their pictures 30 days after they go out, plans 30 days after
  their month ends, and requests, sent files and finished activity after 90 days.
- **Remove this client** removes that client's posts, plans, reports, requests, sent files,
  people and activity. Deleting the plugin removes everything, for every client.
- Hook: `scout_social_answered( $post_id, $what, $note, $who )` fires after each answer to a post.

## What this feature needs from the theme

- **Nothing.** The page stands alone: it loads no theme and no tracking, and asks no other site
  for anything. Its two brand fonts, Hanken Grotesk and Geist Mono, ship inside the plugin
  (`assets/fonts/`, SIL Open Font License). It uses Scout's Dashboard design branch
  (`tools/admin-kit/DESIGN.md`), with the tokens read from this plugin's copy of the admin kit, and the business name and logo (Scout Core's Business info and
  DESIGN.md logo, else the custom logo, else the site icon).
- **Where it lands:** one address per client, `/social/<address>/`. Nothing is added to other
  pages. A site can change the first part with `SCOUT_SOCIAL_BASE` in `wp-config.php`.

<!-- visitor-data:start -->
## Visitor data

| What | Where it is kept | How long | Shared with |
|---|---|---|---|
| Each person's name and email, typed in by Scout, which client they belong to, and when they last opened the page (When Scout adds a person on a client's Social center setup screen) | The database of the site that runs the Social center (Scout's own), in the scout_social_reviewers option | Until Scout removes the person or the client | Nobody. The site emails each person their own sign-in codes and nothing else |
| Sign-in codes and request counts: a hash of each 6-digit code, how many tries are left, and a count of requests per email address and per network, kept as hashes (When someone types an email or a code on the sign-in screen) | The site's database, as short-lived entries | A code for 15 minutes or until it is used. The counts for 1 hour | Nobody |
| Each answer to a post or a month plan (yes, a change, don't post it, or no photo), the person's note, their name and email, and the time (When a person answers a post or plan) | This site's database, with the post or plan it answers, and in the Social center's activity list | With the post until it leaves the page, 30 days after it goes out. A plan leaves 30 days after its month ends. The line in the activity list leaves 90 days after the answer, once Scout marks it done | Scout's team: one email per batch of answers, and a row in the site's To do list for Scout's operators |
| Requests for a post: the words the person types, their name and email, the time, Scout's status and any word Scout adds back (When a person asks for a post or asks how a request is going) | This site's database | 90 days after it was asked | Scout's team, by email and in To do |
| Photos and videos a person sends, with their name and email, their answers about whether there are people in them and whether everyone is OK being posted, and what the photos are from (When a person sends photos or videos) | A private folder on the site (uploads/scout-social/in) under random file names. Location data is taken out of every photo and video when it arrives | 90 days after it arrives, then deleted from the site. Scout copies the ones it needs into the client's own files first | Scout's team. Photos with people who are not cleared are never posted with those people in them |

| Cookie | Why | How long |
|---|---|---|
| `scout_social_center` | Keeps a person signed in to their client's Social center after they type the emailed code. Set only on that client's address (/social/<address>/), never on the rest of the site, and signed so it opens no other client's page | 90 days after their last visit, or until Scout signs them out or removes them |

Only the people Scout adds to a client's list can sign in, and each signs in as themselves with a code sent to their own email, so every answer is logged under their name. The sign-in screen looks the same for every email and every address, so it never shows who is on a list. The page loads no tracking, no analytics and no fonts from other sites, and Google is told not to list it. It remembers which calendar view a person picked (Week, Month or One by one) in their own browser; that choice is never sent to the site. Monthly reports hold the business's own totals from each network, nothing about any visitor.

Source: `visitor-data.json`. Edit that file, then run `php tools/visitor-data.php`.
<!-- visitor-data:end -->

## Who owns it

Joy and Sean at Scout Media.
