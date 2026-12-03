# Changelog

All notable changes to Scout Social Review.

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
