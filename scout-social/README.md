# Scout Social Review

A private page on the client's own site, **`/social-review/`**, where they look over the social
posts Scout made for them and approve each one, or ask for changes, before it goes out. Built for
a busy owner on a phone: one link, no password, plain words, three buttons.

Comes with **The Whole System**. Spec and build order: [`docs/social-review-spec.md`](../docs/social-review-spec.md).
This is step 1: the page, the private links and an import. The Vista Social sync is step 2.

## What the reviewer sees

- A line at the top: "4 posts are waiting on you. Please look them over by Friday, December 5."
- **List** (the default, where approving happens), **Calendar** (a month grid for spotting gaps)
  and **Campaigns** (one folder per campaign, "4 of 6 approved", and Approve all after a yes).
  Posts outside a campaign sit in **Everyday posts**.
- Each post reads like a sentence: "Goes on **Instagram** on **Friday, December 12 at 6:00 pm**."
  The picture shows whole, at its own shape, and stories and reels sit in a tall phone frame.
  Nothing is cropped, so they approve exactly what will post.
- **Approve**, **Ask for changes** with a required note, or **Don't post this** with an optional
  reason. The card then says what happened: "You approved this on Dec 3. It will post Dec 12."
- A post changed after someone answered it comes back as "We updated this post. Please look again."
- The next 60 days and the last 30. Status is always a word and a shape, never color alone.

## Who can open it

- **Reviewers:** each one has a private link, `/social-review/?k=<key>`, made on Social review
  setup. Only a hash of the key is stored, so a lost link is replaced, never shown again. The
  first visit swaps the key for a cookie set only on `/social-review/`, and the key drops out of
  the address bar. **Make a new link** signs out every browser that used the old one.
- **Links start off.** Until an operator turns reviewer links on for the site, only Scout can
  open the page. Turn them on when Joy says the work is ready to show.
- **Scout's operators** who are signed in see the page as a preview. Their answers are saved
  under their own name.
- Anyone else gets "This link has expired. Ask Scout for a new one." and nothing else.

## Setup (operators only)

**Scout → Scout tools → Social review setup.** It opens on what needs doing: change requests
first, then reviewers and the on switch, campaign goal lines, **Import posts** and **Remove every
post** (for clearing samples). The screen is filed under Scout tools by its name (Site Standard
rule 40).

### Import format

Upload `posts.json`, or a `.zip` with `posts.json` at the top and the pictures beside it.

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
  ]
}
```

- `id`: the post's Vista id, or any short id of your own. Import the same id again to update it.
- `network`: `instagram`, `facebook`, `google`, `linkedin`, `tiktok`, `youtube`, `pinterest`,
  `threads` or `x`. `type`: `post`, `story`, `reel`, `video` or `carousel`.
- `media`: file names from the zip, or `https://` links. JPG, PNG, WebP, GIF, MP4, MOV or WebM,
  under 100 MB each.
- `post_at`: the local time in `timezone` (the site's time zone when left out).
- `review_by`: optional. Left out, it is 5 days before the post goes out.
- `campaign`: optional. Goals can also be typed on the setup screen.

## Where the data lives

- Posts are private `scout_social_post` items: no screen of their own, no address, never in
  search or the sitemap. Scout Core's Change log is paused while they are written.
- Pictures are copied into `uploads/scout-social/` under random names.
- A daily check removes posts, with their pictures, 30 days after they go out.
- Deleting the plugin removes every post, picture, reviewer and setting.
- Hook: `scout_social_answered( $post_id, $what, $note, $who )` fires after each answer.

## What this feature needs from the theme

- **Nothing.** The page stands alone: it loads no theme, no tracking and no web fonts. It uses
  Scout's Dashboard design branch (`tools/admin-kit/DESIGN.md`), with the tokens read from this
  plugin's copy of the admin kit, and the business name and logo (Scout Core's Business info and
  DESIGN.md logo, else the custom logo, else the site icon).
- **Where it lands:** its own address, `/social-review/`. Nothing is added to other pages.

<!-- visitor-data:start -->
## Visitor data

| What | Where it is kept | How long | Shared with |
|---|---|---|---|
| Each reviewer's name and email, typed in by Scout, and when they last opened the page (When Scout adds a reviewer on Social review setup) | This site's database (the scout_social_reviewers option) | Until Scout removes the reviewer | Nobody. Step 2 sends answers to Scout's own Vista Social account, never the email address |
| Each answer: approve or ask for changes, the reviewer's note, their name and the time (When a reviewer presses Approve or sends a change request) | This site's database, with the post it answers | Until the post leaves the page, 30 days after it goes out | Scout's team. From step 2 the answer and note are passed to the post in Scout's Vista Social account |

| Cookie | Why | How long |
|---|---|---|
| `scout_social_review` | Keeps a reviewer signed in to the review page after they open their private link, so the link can drop out of the address bar. Set only on /social-review/, never on the rest of the site | 180 days, or until Scout makes the reviewer a new link |

Only the people Scout gives a private link to ever see the review page. It loads no tracking, no analytics and no fonts from other sites, and Google is told not to list it.

Source: `visitor-data.json`. Edit that file, then run `php tools/visitor-data.php`.
<!-- visitor-data:end -->

## Who owns it

Joy and Sean at Scout Media.
