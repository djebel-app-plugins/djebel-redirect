=== Djebel Redirect ===
Contributors: Svetoslav Marinov (Slavi)
Tags: redirect, seo, url, 301, 302
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL2

URL redirect management plugin for Djebel framework. Supports simple and regex-based 301/302 redirects.

== Description ==

Djebel Redirect allows you to manage URL redirects directly from your app.ini configuration file.
It supports multiple match types, ordered from fastest to slowest for optimal performance.

== Match Types ==

The plugin checks match types in this order (fastest first):

1. url_match - Exact path match (hash lookup - fastest)
2. url_starts_with - Path starts with pattern
3. url_ends_with - Path ends with pattern
4. url_contains - Path contains pattern
5. url_regex - Regex pattern match (slowest)

== Configuration Format ==

Add redirects to your app.ini file using this format:

    djebel-redirect.{match_type}[{pattern}] = "{target}"
    djebel-redirect.{match_type}[{pattern}] = "{target}|code={status_code}"
    djebel-redirect.{match_type}[{pattern}] = "{target}|code={status_code}&active={0|1}"

Default redirect code is 301 (permanent). Use |code=302 for temporary redirects.
Use |active=0 to temporarily disable a redirect without removing it.

== Examples ==

; Exact URL match (301 by default)
djebel-redirect.url_match[/old-page] = "/new-page"

; Exact match with 302 temporary redirect
djebel-redirect.url_match[/promo] = "/sale|code=302"

; Redirect paths starting with pattern
djebel-redirect.url_starts_with[/docs/v1/] = "/docs/latest/"

; Redirect paths ending with pattern
djebel-redirect.url_ends_with[.htm] = ".html"

; Redirect paths containing pattern
djebel-redirect.url_contains[/old-section/] = "/new-section/"

; Regex pattern with capture groups
djebel-redirect.url_regex[#^/blog/(\d+)#] = "/posts/$1"

; Regex with non-greedy match
djebel-redirect.url_regex[#^/api/(.*?)/list#] = "/v2/api/$1/items"

; Regex with file extension match
djebel-redirect.url_regex[#^/files/.*\.pdf$#] = "/downloads/$0"

; Complex regex with quantifiers
djebel-redirect.url_regex[#^/archive/(\d{4})/(\d{2})/?$#] = "/blog/$1-$2|code=301"

; Temporarily disabled redirect
djebel-redirect.url_match[/maintenance] = "/home|active=0"

== Regex Notes ==

- Use # as the regex delimiter (not /)
- Capture groups are referenced as $1, $2, etc.
- $0 refers to the full match
- Supported special chars: . * ? + ^ $ ( ) { } / \

== Hooks ==

The plugin provides hooks for logging and customization:

**Filter: app.plugins.redirect.before_redirect**
Modify or cancel redirect before execution.

    Dj_App_Hooks::addFilter('app.plugins.redirect.before_redirect', [ $obj, 'onBeforeRedirect', ]);

    public function onBeforeRedirect($ctx) {
        // $ctx contains: from, to, code, target

        // Modify redirect URL
        $ctx['to'] = '/different-page';

        // Or cancel redirect
        $ctx['cancel'] = true;

        return $ctx;
    }

**Action: app.plugins.redirect.do_redirect**
Execute code before redirect (e.g., logging).

    Dj_App_Hooks::addAction('app.plugins.redirect.do_redirect', [ $obj, 'logRedirect', ]);

    public function logRedirect($ctx) {
        // $ctx contains: from, to, code, target
        // Log the redirect...
    }

== Performance Tips ==

1. Use url_match for exact paths - it's a hash lookup (O(1))
2. Use url_starts_with/url_ends_with before url_contains
3. Use url_regex only when pattern matching is required
4. Keep regex patterns simple for better performance

== Changelog ==

= 1.0.0 =
* Initial release
* Support for url_match, url_starts_with, url_ends_with, url_contains, url_regex
* Configurable redirect codes (301/302)
* Regex capture group support
