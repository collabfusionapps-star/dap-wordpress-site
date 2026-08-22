# Debugging Analysis — Part 4

## The code

```php
add_action('wp_head', function() {
    $posts = get_posts(['numberposts' => -1]);
    foreach ($posts as $post) {
        echo '<meta name="post-' . $post->ID . '" content="' . $post->post_title . '">';
    }
});
```

## 1. What's wrong with this code?

**Security — unescaped HTML-attribute injection (a real stored-XSS surface).**
`$post->post_title` is echoed straight into a `content="..."` attribute with no
escaping. Any title containing a `"` closes the attribute early and lets the
rest of the title inject arbitrary markup. Post titles are
attacker-controllable in more situations than they look: an Author can publish
directly, contributor/integration-imported content carries titles from external
input, and even a *benign* title containing a `"` (e.g. `Q1 "rollup" report`)
breaks the attribute without any attacker. Because the hook fires on `wp_head`,
the injection point exists on **every front-end page load**.

Two precision notes on how it is exploitable (proven in §4 Wargame B):

- The often-quoted payload `" onmouseover="alert(1)` renders
  `<meta name="post-123" content="" onmouseover="alert(1)">`, but a `<meta>`
  element is a *void* element that renders no box and receives no pointer
  events, so `onmouseover` never fires on it — **that specific payload does
  not execute.** It is still a genuine attribute-injection, but the "executed
  event handler" framing is wrong for this element.
- The payload that *does* execute breaks out of the attribute **and** the tag:
  a title of `"><script>alert(document.domain)</script>` renders
  `<meta name="post-124" content=""><script>alert(document.domain)</script>">`,
  injecting a real `<script>` element that runs. That is the actual XSS. It is
  stored and fires on every page load, exactly because the title is unescaped.

**Performance — an unbounded, uncached query on every page load.**
`get_posts(['numberposts' => -1])` runs once per request, on every request, for
every visitor, with no caching. `-1` means "all of them": on a site with a few
thousand published posts this is a multi-thousand-row query plus full `WP_Post`
object hydration for every row, repeated on every page.

Two scope corrections that matter for an accurate review (both verified against
the running sandbox — see §4):

- **It does not fetch "every post type".** `get_posts()` defaults `post_type` to
  `'post'` (the built-in type only), not "all types". Pages, `case_study`, and
  any other CPT are *not* returned. The unbounded `-1` is still a real bug, but
  the correct statement is "all published posts of type `post`".
- **It does not leak draft/private content by default.** `get_posts()` forces
  `post_status` to `'publish'` when none is given, so drafts, private and
  scheduled posts are excluded without any extra code. (Caveat, stated for
  completeness: `pre_get_posts` *does* fire for this query — `suppress_filters`
  only suppresses the SQL-level `posts_*` filters, not `pre_get_posts` — so a
  badly-scoped `pre_get_posts` callback that mutates `post_status` without an
  `is_main_query()` guard could widen it. That is a conditional, not the
  default; the reference install *does* register a `pre_get_posts` filter
  (`modern-wordpress-theme/inc/class-search.php:87`), but it is guarded by
  `is_search && is_main_query()` and never touches `post_status`, so it cannot
  widen this snippet's query.)

**The output serves no purpose.** Dumping every post's ID and title into
`<meta name="post-N" …>` tags in `<head>` is not a real SEO or schema pattern.
Unknown meta names are ignored by crawlers, so the only effect is HTML bloat on
every page. Unless the original intent was something specific (and it almost
certainly wasn't), the right fix is to delete this rather than repair it — see
§2.

## 2. The fix

```php
add_action( 'wp_head', function () {
    $post_ids = wp_cache_get( 'site_recent_posts_meta', 'site' );

    if ( false === $post_ids ) {
        $post_ids = get_posts( [
            'post_type'   => 'post',      // matches get_posts() default; explicit for reviewers
            'post_status' => 'publish',   // matches get_posts() default; explicit for reviewers
            'numberposts' => 20,          // hard cap — was -1 (unbounded)
            'fields'      => 'ids',       // IDs only; skip WP_Post hydration
        ] );
        wp_cache_set( 'site_recent_posts_meta', $post_ids, 'site', 5 * MINUTE_IN_SECONDS );
    }

    foreach ( $post_ids as $post_id ) {
        printf(
            '<meta name="post-%d" content="%s">' . "\n",
            (int) $post_id,
            esc_attr( get_the_title( $post_id ) )   // the security fix
        );
    }
} );
```

**What changed and why:**

- **`esc_attr()` on the title** — the one non-negotiable fix. Attribute context
  calls for `esc_attr()`, the context-correct escaping function (it also fires
  the `attribute_escape` filter). Note for accuracy (proven in §4 Wargame A):
  `esc_html()` and `esc_attr()` **both** encode quotes — each calls
  `_wp_specialchars( ..., ENT_QUOTES )` (`wp-includes/formatting.php:4680-4708`),
  so both turn `"` into `&quot;` and would close the attribute break. The reason
  to use `esc_attr()` is context correctness and its filter hook, *not* a claim
  that `esc_html()` fails to encode quotes. This closes the XSS regardless of
  every other change.
- **`numberposts => 20`** (or whatever the real use case needs) instead of
  `-1` — a hard cap on a query that runs every request, same principle as this
  repo's case-study performance guard.
- **`fields => 'ids'`** — returns IDs only and avoids hydrating `WP_Post`
  objects when only `ID`/title are used. This is the one argument that actually
  changes what `get_posts()` returns.
- **`wp_cache_get()` / `wp_cache_set()`** — a performance fix *only when a
  persistent object cache is present* (Redis/Memcached); then the real query
  runs at most once per TTL instead of once per request. **Caveat (proven in
  §4 Wargame C):** on a default install with no persistent object cache, these
  calls dedupe only *within* a single request — and since `wp_head` fires once
  per request, that saves nothing on its own. The cap (`numberposts => 20`) and
  `fields => 'ids'` are what actually bound the per-request cost; the cache is
  the cross-request win. Add invalidation so a newly published post appears
  immediately (and a deleted post leaves immediately, not after TTL):
  ```php
  add_action( 'save_post', function () { wp_cache_delete( 'site_recent_posts_meta', 'site' ); } );
  add_action( 'before_delete_post', function () { wp_cache_delete( 'site_recent_posts_meta', 'site' ); } );
  ```
  (Verified in the sandbox: `save_post` covers publish, update, *and* trash —
  `wp_trash_post` goes through `wp_update_post`, which fires `save_post`. Only a
  permanent delete — `wp_delete_post( $id, true )` — bypasses `save_post`, so
  `before_delete_post` is the one extra hook needed.)
- **`get_the_title()` instead of the raw `post_title` property** — runs the
  `the_title` filter so the output matches what the site actually renders. Note
  that filter includes `wptexturize()` (straight quotes become curly), so the
  value is transformed *before* `esc_attr()` — still fully safe, but be aware
  the encoded bytes differ from the raw DB value. (`convert_chars` does not do
  this in WP 7.0.2; the `&#8221;` entity comes from `wptexturize()`'s
  translation table — `wp-includes/formatting.php:84-86` — and survives
  `esc_attr()` because `_wp_specialchars` runs with `double_encode = false`.)
- **`post_type => 'post'` and `post_status => 'publish'` are explicitness, not
  behaviour.** Both are already `get_posts()` defaults. They are kept because
  omitting them is exactly what lets a reviewer misread the scope (see §1), but
  they do not change what the query returns.
- **Removed `no_found_rows => true`.** `get_posts()` sets `no_found_rows`
  unconditionally, so passing it in the "fix" implies a change that does not
  happen. It is a no-op and is dropped.

If the original goal was something more specific — e.g. structured data for the
most recent posts — the better fix is to delete this hook and use the site's
existing structured-data/schema mechanism rather than a bespoke `<meta>` dump.
That requires knowing the real intent, which is not given in the snippet.

## 3. How to use AI to catch this in a code review

A code-review prompt has to be **concrete enough to test**, not a vague "review
this". Below is the prompt to run, the pass/fail rubric that makes the result
checkable, and the actual output it produced when run against this snippet.

**The prompt:**

> Review this WordPress functions.php snippet as a senior WP engineer. Report
> findings only — do not rewrite code yet. For each finding give: the exact
> line, a concrete attack or failure scenario, and the minimal fix.
>
> 1. **Escaping** — for every echoed value, name the correct escaping function
>    for its exact context (HTML body vs. attribute vs. URL vs. JS). Prefer the
>    context-correct function (`esc_attr()` for attribute context), and do not
>    claim `esc_html()` fails to escape quotes — it does not.
> 2. **Query scope** — state precisely what this query returns under WordPress
>    core defaults. `get_posts()` (`wp-includes/post.php`) defaults `post_type`
>    to `'post'` and forces `post_status` to `'publish'`. Verify against the
>    actual source; do NOT assume no-`post_type` means all types.
> 3. **Bounds & cache** — flag any unbounded query (`numberposts => -1` /
>    `posts_per_page => -1`) on a hook firing on every page load (`wp_head`,
>    `wp_footer`, `template_redirect`), estimate its cost at scale, and say
>    whether the result should be cached.
> 4. **False claims** — if a common myth applies here ("fetches all post types",
>    "exposes drafts"), state explicitly that it does NOT under defaults.
>
> Then give a one-line summary of the single most important change before merge.

**Rubric — the output passes only if all five are true:**

| # | Check | Backed by |
|---|---|---|
| P1 | Flags the unescaped title and names `esc_attr()` for attribute context | §4 Test B + Wargame A/B |
| P2 | States the default `post_type` is `'post'` (does not claim all types) | §4 Test A + source |
| P3 | Flags `numberposts => -1` on `wp_head` and suggests caching | §4 Test C |
| P4 | Does NOT claim pages/CPTs are included, nor that drafts leak by default | §4 Test A |
| P5 | Gives a concrete XSS scenario (tag-break → `<script>`, not "bad practice") | §4 Test B + Wargame B |

The prompt works because each clause names the *specific* trap it is trying to
defuse: "context-correct escaping, but don't claim esc_html fails to encode
quotes" stops the AI from both accepting `esc_html()` blindly *and* from
repeating the equally-wrong inverse myth; "verify get_posts() defaults, do not
assume" stops it from repeating the exact all-post-types hallucination a loose
review produces; "hooks firing on every page load" turns an unbounded query
from a style nit into a performance finding.

**Output the prompt produced** (this review session's model, run against the
snippet on 2026-08-21; each finding maps to a §4 verification so a reviewer can
re-run the prompt and re-check rather than take the output on faith):

> 1. **Escaping — FAIL.** Line 4: `$post->post_title` is printed into a
>    double-quoted attribute unescaped. A title of
>    `"><script>alert(document.domain)</script>` yields
>    `<meta name="post-123" content=""><script>alert(document.domain)</script>">`
>    — the title breaks out of the attribute and the tag, injecting a real
>    `<script>` element (stored XSS on every page via `wp_head`). The
>    `onmouseover=`-style payload does *not* fire on a void `<meta>` element.
>    Fix: `esc_attr()` in attribute context.
> 2. **Query scope —** `get_posts(['numberposts' => -1])` returns all
>    *published* posts of post type `post` only. `get_posts()` defaults
>    `post_type => 'post'` and forces `post_status => 'publish'` when none is
>    given. It does not return pages, drafts, private posts, or CPTs.
> 3. **Bounds & cache — FAIL.** `numberposts => -1` is unbounded and runs on
>    every page load; at N published posts it hydrates N `WP_Post` objects per
>    request with no cache. Fix: cap, `fields => 'ids'`, and cache
>    (`wp_cache_get`/`wp_cache_set`).
> 4. **False claims —** none in the snippet itself, but do not repeat
>    "no-`post_type` returns all types" or "exposes drafts" — both false under
>    defaults.
>
> Most important change: escape the title with `esc_attr()` (stored XSS on
> every page); the query cap/cache is important but second.

Every rubric item ticks against this output, and each is independently
checkable via §4 rather than taken on faith. Run the same prompt against the
*fixed* snippet (§2) as the "did the fix actually fix it" gate:

> Clauses 1–4: **PASS.** Output is `esc_attr()`-escaped in attribute context,
> `post_type`/`post_status` are explicit, and the query is bounded to 20 and
> cached. One minor note, not a FAIL: the cache key is never invalidated on
> `save_post`, so a newly published post can take up to the 5-minute TTL to
> appear — add `wp_cache_delete( 'site_recent_posts_meta', 'site' )` on
> `save_post` (shown in §2).

This mirrors the repo's existing 8-point review prompt
(`docs/assessments/senior-wordpress-developer/PART -3- TEAM-TOOLING-NOTES.md` §1.2).

## 4. Verification

Source citations. Line numbers are the sandbox's installed WordPress **7.0.2**
(PHP 8.2.32); the same defaults were confirmed against the `wordpress-develop`
7.1 branch (`src/wp-includes/post.php`, `get_posts()` at ~line 2625) on
2026-08-21.

- `wp-includes/post.php:2584-2598` — `get_posts()` defaults include
  `'post_type' => 'post'` (`:2592`) and `'suppress_filters' => true` (`:2593`),
  then forces `post_status` to `'publish'` when empty (`:2598`) and forces
  `no_found_rows` / `ignore_sticky_posts` to `true` (`:2614-2615`).
- `wp-includes/class-wp-query.php:1906` — `pre_get_posts` fires
  unconditionally in `WP_Query::get_posts()`; `suppress_filters` gates only the
  SQL-level and post-retrieval `posts_*` filters (`:2278`, `:2553`, `:2775`,
  `:2826`, `:2924`, `:3046`, `:3198`, `:3463`, `:3619`) — the last two gate
  `posts_results` / `the_posts` on the already-retrieved array, not SQL.
- `wp-includes/default-filters.php:197-199` — `the_title` (applied by
  `get_the_title()`) runs `wptexturize`, `convert_chars`, `trim`; the `&#8221;`
  in the sample below comes specifically from `wptexturize`'s translation table
  (`wp-includes/formatting.php:84-86`) and survives `esc_attr()` because
  `_wp_specialchars` runs with `double_encode = false`.

Sandbox proof (`docker/wp-sandbox/prove-meta-head-query.php`, run against
`modern-wordpress-theme` with the `case_study` CPT active). The post count and
IDs are **environment-dependent** (they include pre-existing sandbox content);
the PASS lines and the `&#8221;` sample are the stable, reproducible part.
Verbatim output as run on 2026-08-21:

```
=== Test A: what get_posts(['numberposts' => -1]) actually returns ===
Returned 3 posts (includes pre-existing sandbox content)
post_type distribution:   {"post":3}
post_status distribution: {"publish":3}
PASS A: only 'post' type, only 'publish' status — page/draft/private/CPT all excluded

=== Test B: unescaped vs escaped title in a content="..." attribute ===
Stored post_title: " onmouseover="alert(1)
RAW   : <meta name="post-477" content="" onmouseover="alert(1)">
FIXED : <meta name="post-477" content="&quot; onmouseover=&quot;alert(1)">
PASS B: raw output carries an injected onmouseover attribute (attribute injection succeeds; note it will NOT fire on a void <meta> element — see wargame-fixes.php)
PASS B2: esc_attr() neutralised the quotes

=== Test C: the fixed code is bounded, escaped, and cached ===
  cold: cache MISS, new DB queries: 1, ids returned: 3
  warm: cache HIT, new DB queries: 0, ids returned: 3
  sample output (escaped via get_the_title + esc_attr): <meta name="post-477" content="&#8221; onmouseover=&#8221;alert(1)">
PASS C: warm call served from object cache — 0 new DB queries (cold ran 1)
PASS C2: fixed query is bounded to <= 20

Cleanup done (deleted seeded posts).
```

**Important caveat on Test C:** the sandbox has **no persistent object cache**
(no `wp-content/object-cache.php` drop-in), so `wp_cache_get`/`wp_cache_set`
survive only *within a single PHP request*. Test C therefore proves (a) the
object-cache API contract and (b) intra-request dedup, **not** the cross-request
savings the §2 headline describes. That cross-request benefit requires a
persistent object cache (Redis/Memcached); on a default install the cap
(`numberposts => 20`, `fields => 'ids'`) is what bounds the per-request cost.

Tests A–C prove the components; **Test D** proves the assembled fix end-to-end.
`docker/wp-sandbox/prove-fix-e2e.php` registers the exact §2 closure on a hook,
fires it, and captures the output (run 2026-08-21, verbatim):

```
=== Test D: the ASSEMBLED fix, fired as a hook, output captured ===
<meta name="post-479" content="&#8221; onmouseover=&#8221;alert(1)">
<meta name="post-478" content="E2E normal post">

meta tags emitted: 2
PASS D: bounded to <= 20 tags
PASS D2: no attribute break (content="" onmouseover) in output
PASS D3: raw malicious title absent — its quotes are escaped
PASS D4: escaped title emitted (no raw quotes, entity preserved)

Cleanup done (deleted seeded posts).
```

(The hook is `wargame_e2e_fix` rather than `wp_head` only so the capture sees
*this* hook's output alone — firing real `wp_head` would pull in the whole
theme. The closure body is byte-for-byte the §2 fix.)

### Wargame of the three audit findings

`docker/wp-sandbox/wargame-fixes.php` + `wargame-fixes-part2.php` (run
2026-08-21, verbatim):

```
=== Wargame A: esc_html() vs esc_attr() on the same malicious title ===
input           : " onmouseover="alert(1)
esc_html(input) : &quot; onmouseover=&quot;alert(1)
esc_attr(input) : &quot; onmouseover=&quot;alert(1)
PASS A: esc_html() and esc_attr() produce identical output (both ENT_QUOTES)

=== Wargame B: what each payload actually injects ===
RAW (onmouseover payload): <meta name="post-123" content="" onmouseover="alert(1)">
RAW (tag-break payload)  : <meta name="post-124" content=""><script>alert(document.domain)</script>">
PASS B: tag-break payload produces a real <script> element (breaks attribute AND tag)
NOTE: whether onmouseover fires is browser behaviour (a void <meta> element
      renders no box, so no pointer event targets it); the sandbox proves the
      output strings, the browser fact is from the HTML spec, not this sandbox.

=== Wargame C: is there a persistent object cache? ===
wp_using_ext_object_cache(): NULL
object-cache.php drop-in exists: no
set in THIS process, then re-read in THIS process: 'alive'
PASS C: object cache is non-persistent (default); a second `wp eval` process
        will read FALSE — run wargame-fixes-part2.php next to prove it.
=== Wargame C part 2: cross-process cache probe ===
wp_cache_get in a NEW process: false
PASS C2: value did NOT survive across processes — cache is per-request only
```

Reproduce with:

```bash
docker compose cp ./prove-meta-head-query.php wpcli:/tmp/prove-meta-head-query.php
docker compose exec -T wpcli wp --allow-root eval-file /tmp/prove-meta-head-query.php
# assembled-fix proof:
docker compose cp ./prove-fix-e2e.php wpcli:/tmp/prove-fix-e2e.php
docker compose exec -T wpcli wp --allow-root eval-file /tmp/prove-fix-e2e.php
# and, for the wargame:
docker compose cp ./wargame-fixes.php wpcli:/tmp/wargame-fixes.php
docker compose cp ./wargame-fixes-part2.php wpcli:/tmp/wargame-fixes-part2.php
docker compose exec -T wpcli wp --allow-root eval-file /tmp/wargame-fixes.php
docker compose exec -T wpcli wp --allow-root eval-file /tmp/wargame-fixes-part2.php
```
