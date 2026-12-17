# Djebel Redirect

URL redirect management for the Djebel framework, with exact, partial, and regular-expression matching for permanent and temporary redirects.

- Requires PHP 7.4 or later
- Stable version: 1.1.0
- License: GPL2

## Configuration

Add redirects to the `[plugins]` section of `app.ini` using one of these forms:

```ini
[plugins]
djebel-redirect.{match_type}[{pattern}] = "{target}"
djebel-redirect.{match_type}[{pattern}] = "{target}|code={status_code}"
djebel-redirect.{match_type}[{pattern}] = "{target}|code={status_code}&active={0|1}"
djebel-redirect.{match_type}[{pattern}] = "{target}|qsa=0"
```

The default status code is `301`. Set `code=302` for a temporary redirect. Set `active=0` to disable a rule without removing it.

The visitor's query string goes along to the target: `/promo?id=5` is sent to `/sale?id=5`. A target with a query of its own keeps it, and the visitor's is added after it. Fields posted by a form are never sent along. Set `qsa=0` to drop the query, for example when the target is another site that should not see it.

A target can't hold a `#fragment`, since `#` starts a comment in `app.ini`.

Rules written above the first section of the file still work; a match type that has rules in `[plugins]` uses only those.

Relative targets are resolved beneath the site's web path. Targets beginning with `http` are used as absolute URLs.

## Match order

The plugin checks rule groups in this order and stops after the first match:

1. `url_match` — exact path lookup
2. `url_starts_with` — path begins with the pattern
3. `url_ends_with` — path ends with the pattern
4. `url_contains` — pattern occurs anywhere in the path
5. `url_regex` — regular-expression match

Rules within the same non-exact group are checked in their configuration order.

## Examples

### Exact paths

```ini
; /old-page -> /new-page with the default 301 status
djebel-redirect.url_match[/old-page] = "/new-page"

; /promo -> /sale with a temporary 302 status
djebel-redirect.url_match[/promo] = "/sale|code=302"

; /go/offer?id=5 -> https://example.com/offers with no query
djebel-redirect.url_match[/go/offer] = "https://example.com/offers|code=302&qsa=0"
```

### Simple path replacement

The starts-with, ends-with, and contains match types replace the matching text while preserving the rest of the path.

```ini
; /docs/v1/install -> /docs/latest/install
djebel-redirect.url_starts_with[/docs/v1/] = "/docs/latest/"

; /about.htm -> /about.html
djebel-redirect.url_ends_with[.htm] = ".html"

; /products/old-section/widget -> /products/new-section/widget
djebel-redirect.url_contains[/old-section/] = "/new-section/"
```

### Regular expressions

Use a valid PHP regular expression as the pattern. `#` is a convenient delimiter because paths commonly contain `/`.

```ini
; /blog/42 -> /posts/42
djebel-redirect.url_regex[#^/blog/(\d+)$#] = "/posts/$1"

; /api/users/list -> /v2/api/users/items
djebel-redirect.url_regex[#^/api/(.*?)/list$#] = "/v2/api/$1/items"

; /files/report.pdf -> /downloads/report.pdf
djebel-redirect.url_regex[#^/files/(.*\.pdf)$#] = "/downloads/$1"

; /archive/2025/07/ -> /blog/2025-07
djebel-redirect.url_regex[#^/archive/(\d{4})/(\d{2})/?$#] = "/blog/$1-$2|code=301"
```

Numbered capture groups are expanded as `$1`, `$2`, and so on. The current implementation does not expand `$0`; add an explicit capture group when the target needs the complete matched value.

### Disabled rule

```ini
; No redirect occurs while active=0
djebel-redirect.url_match[/maintenance] = "/home|active=0"
```

## Hooks

### `app.plugins.redirect.before_redirect`

This filter can modify or cancel a redirect before it is sent:

```php
Dj_App_Hooks::addFilter('app.plugins.redirect.before_redirect', [ $obj, 'onBeforeRedirect', ]);

public function onBeforeRedirect($ctx)
{
    // $ctx contains: from, to, code, target
    $ctx['to'] = '/different-page';

    // Set this only when the redirect should be cancelled.
    // $ctx['cancel'] = true;

    return $ctx;
}
```

### `app.plugins.redirect.do_redirect`

This action runs immediately before the redirect and can be used for logging:

```php
Dj_App_Hooks::addAction('app.plugins.redirect.do_redirect', [ $obj, 'logRedirect', ]);

public function logRedirect($ctx)
{
    // $ctx contains: from, to, code, target
}
```

## Performance

- Prefer `url_match` for exact paths.
- Prefer starts-with or ends-with rules over contains rules where possible.
- Use `url_regex` only when pattern matching is required.
- Keep regular expressions anchored and specific when the whole path must match.

## Changelog

### 1.1.0

- The visitor's query string goes along to the target; `qsa=0` drops it as before
- Rules in the `[plugins]` section are read
- An app at a domain's root redirects within the site, and its starts-with and regex rules match

### 1.0.0

- Initial release
- Exact, starts-with, ends-with, contains, and regex matching
- Configurable redirect status codes
- Regex capture-group replacement
