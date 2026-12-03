# Docs

Specs for the Scout Build hub and its Site log. Each plugin's own README stays in its plugin folder.

## What's here
- `site-build-hub-spec.md`: the spec for the Site Build hub, the one dashboard screen that shows
  and switches a site's Scout features. Drafted 2026-10-12.
- `site-log-spec.md`: the spec for the Site log, one line on the site for every change made to it,
  written by the plugins that make the change. Approved 2026-11-04.
- `social-review-spec.md`: the spec for the Social center (first called Social review), a
  private page on a client's site where they say yes to the social posts and plans we made for
  them, send photos and ask for posts. Drafted 2026-11-24; Joy said go on step 1 on 2026-12-03
  (`scout-social`); step 2 and the dashboard client view are 0.2.0.
- Each site's one-time Site log history file is kept in Scout's private ops folder, not here,
  because it holds a client site's update history. `tools/tests/site-log.php` checks the import
  against a made-up sample, `tools/tests/site-log-sample.json`.

## Who owns it
Joy and Sean at Scout Media.

## Boss doc
`README.md` at the repo root for how the plugins fit together, `RELEASING.md` for releases, and
`scout-build/README.md` for how the hub and the import work today. Where a spec here and the
shipped plugin disagree, the plugin's README and CHANGELOG describe what is true.

Keep this README current: a change to this folder's structure updates this file in the same pull
request (Scout Repo Standard rule 25).
