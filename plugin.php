<?php
/*
plugin_name: Djebel Redirect
plugin_uri: https://djebel.com/plugins/djebel-redirect
description: URL redirect management - supports simple and regex 301/302 redirects
version: 1.1.0
load_priority: 10
tags: redirect, seo, url
stable_version: 1.1.0
min_php_ver: 7.4
min_dj_app_ver: 1.0.0
tested_with_dj_app_ver: 1.0.0
author_name: Svetoslav Marinov (Slavi)
company_name: Orbisius
author_uri: https://orbisius.com
text_domain: djebel-redirect
license: gpl2
*/

$obj = Djebel_Plugin_Redirect::getInstance();

Dj_App_Hooks::addAction('app.core.init', [ $obj, 'maybeRedirect', ]);

/**
 * URL Redirect plugin for Djebel framework
 * Redirects a page by the rules in the site's configuration
 * See readme.md for configuration and tested examples.
 */
class Djebel_Plugin_Redirect
{
    private $plugin_id = 'djebel-redirect';
    private $redirects = [];
    private $config_loaded = false;

    // Match types in order of performance (fastest first)
    private $match_types = [
        'url_match',
        'url_starts_with',
        'url_ends_with',
        'url_contains',
        'url_regex',
    ];

    public function __construct()
    {
    }

    /**
     * Check if current URL matches a redirect rule
     * @param array $ctx
     * @return void
     */
    public function maybeRedirect($ctx = [])
    {
        $redirects = $this->getRedirects();

        if (empty($redirects)) {
            return;
        }

        $req_obj = Dj_App_Request::getInstance();
        $rel_path = $req_obj->getRelWebPath();

        // At a domain's root the page comes with no slash in front, and rules are written with one
        $rel_path = Dj_App_Util::addSlash($rel_path, Dj_App_Util::FLAG_LEADING);
        $rel_path_trimmed = Dj_App_String_Util::trim($rel_path, '/');

        // Match context for rules
        $match_ctx = [
            'path' => $rel_path,
            'path_trimmed' => $rel_path_trimmed,
        ];

        // Check each match type in order (fastest first)
        foreach ($this->match_types as $match_type) {
            $rules = empty($redirects[$match_type]) ? [] : $redirects[$match_type];

            if (empty($rules)) {
                continue;
            }

            $match_ctx['rules'] = $rules;
            $match_ctx['match_type'] = $match_type;

            $match_result = $this->checkRules($match_ctx);

            if (empty($match_result)) {
                continue;
            }

            $this->doRedirect($match_result);

            return;
        }
    }

    /**
     * Check rules for a specific match type
     * @param array $ctx rules, match_type, path, path_trimmed
     * @return mixed Target or false
     */
    private function checkRules($ctx)
    {
        $match_type = empty($ctx['match_type']) ? '' : $ctx['match_type'];

        switch ($match_type) {
            case 'url_match':
                return $this->checkMatch($ctx);

            case 'url_starts_with':
                return $this->checkStartsWith($ctx);

            case 'url_ends_with':
                return $this->checkEndsWith($ctx);

            case 'url_contains':
                return $this->checkContains($ctx);

            case 'url_regex':
                return $this->checkRegex($ctx);
        }

        return false;
    }

    /**
     * Check exact match rules (hash lookup - fastest)
     * @param array $ctx rules, path, path_trimmed
     * @return mixed
     */
    private function checkMatch($ctx)
    {
        $rules = empty($ctx['rules']) ? [] : $ctx['rules'];

        if (empty($rules)) {
            return false;
        }

        $path = empty($ctx['path']) ? '' : $ctx['path'];
        $path_trimmed = empty($ctx['path_trimmed']) ? '' : $ctx['path_trimmed'];

        $rule_keys = [ $path, $path_trimmed, '/' . $path_trimmed, ];

        foreach ($rule_keys as $rule_key) {
            if (!isset($rules[$rule_key])) {
                continue;
            }

            $target = empty($rules[$rule_key]) ? $path : $rules[$rule_key];

            return $target;
        }

        return false;
    }

    /**
     * Check starts_with rules
     * @param array $ctx rules, path
     * @return mixed
     */
    private function checkStartsWith($ctx)
    {
        $path = empty($ctx['path']) ? '' : $ctx['path'];

        if (empty($path)) {
            return false;
        }

        $rules = empty($ctx['rules']) ? [] : $ctx['rules'];

        if (empty($rules)) {
            return false;
        }

        foreach ($rules as $pattern => $target) {
            $starts_with = strpos($path, $pattern) === 0;

            if (!$starts_with) {
                continue;
            }

            $resolve_ctx = [
                'target' => $target,
                'pattern' => $pattern,
                'path' => $path,
            ];

            return $this->resolveSimpleTarget($resolve_ctx);
        }

        return false;
    }

    /**
     * Check ends_with rules
     * @param array $ctx rules, path
     * @return mixed
     */
    private function checkEndsWith($ctx)
    {
        $path = empty($ctx['path']) ? '' : $ctx['path'];

        if (empty($path)) {
            return false;
        }

        $rules = empty($ctx['rules']) ? [] : $ctx['rules'];

        if (empty($rules)) {
            return false;
        }

        foreach ($rules as $pattern => $target) {
            $pattern_len = strlen($pattern);
            $ends_with = substr($path, -$pattern_len) === $pattern;

            if (!$ends_with) {
                continue;
            }

            $resolve_ctx = [
                'target' => $target,
                'pattern' => $pattern,
                'path' => $path,
            ];

            return $this->resolveSimpleTarget($resolve_ctx);
        }

        return false;
    }

    /**
     * Check contains rules
     * @param array $ctx rules, path
     * @return mixed
     */
    private function checkContains($ctx)
    {
        $path = empty($ctx['path']) ? '' : $ctx['path'];

        if (empty($path)) {
            return false;
        }

        $rules = empty($ctx['rules']) ? [] : $ctx['rules'];

        if (empty($rules)) {
            return false;
        }

        foreach ($rules as $pattern => $target) {
            $contains = strpos($path, $pattern) !== false;

            if (!$contains) {
                continue;
            }

            $resolve_ctx = [
                'target' => $target,
                'pattern' => $pattern,
                'path' => $path,
            ];

            return $this->resolveSimpleTarget($resolve_ctx);
        }

        return false;
    }

    /**
     * Check regex rules
     * @param array $ctx rules, path
     * @return mixed
     */
    private function checkRegex($ctx)
    {
        $path = empty($ctx['path']) ? '' : $ctx['path'];

        if (empty($path)) {
            return false;
        }

        $rules = empty($ctx['rules']) ? [] : $ctx['rules'];

        if (empty($rules)) {
            return false;
        }

        foreach ($rules as $pattern => $target) {
            $match_result = preg_match($pattern, $path, $matches);

            if (!$match_result) {
                continue;
            }

            $resolve_ctx = [
                'target' => $target,
                'matches' => $matches,
            ];

            return $this->resolveRegexTarget($resolve_ctx);
        }

        return false;
    }

    /**
     * Resolve simple target (for starts_with, ends_with, contains)
     * @param array $ctx target, pattern, path
     * @return mixed
     */
    private function resolveSimpleTarget($ctx)
    {
        $target = empty($ctx['target']) ? '' : $ctx['target'];
        $pattern = empty($ctx['pattern']) ? '' : $ctx['pattern'];
        $path = empty($ctx['path']) ? '' : $ctx['path'];

        if (is_string($target)) {
            $resolved = str_replace($pattern, $target, $path);

            return $resolved;
        }

        if (!is_array($target)) {
            return $target;
        }

        $to = empty($target['to']) ? '' : $target['to'];

        if (empty($to)) {
            return $target;
        }

        $resolved_to = str_replace($pattern, $to, $path);
        $target['to'] = $resolved_to;

        return $target;
    }

    /**
     * Resolve regex target with capture groups
     * @param array $ctx target, matches
     * @return mixed
     */
    private function resolveRegexTarget($ctx)
    {
        $target = empty($ctx['target']) ? '' : $ctx['target'];
        $matches = empty($ctx['matches']) ? [] : $ctx['matches'];

        if (is_string($target)) {
            $replace_ctx = [
                'str' => $target,
                'matches' => $matches,
            ];

            return $this->applyReplacements($replace_ctx);
        }

        if (!is_array($target)) {
            return $target;
        }

        $to = empty($target['to']) ? '' : $target['to'];

        if (empty($to)) {
            return $target;
        }

        $replace_ctx = [
            'str' => $to,
            'matches' => $matches,
        ];

        $resolved_to = $this->applyReplacements($replace_ctx);
        $target['to'] = $resolved_to;

        return $target;
    }

    /**
     * Apply regex capture group replacements ($1, $2, etc.)
     * @param array $ctx str, matches
     * @return string
     */
    private function applyReplacements($ctx)
    {
        $str = empty($ctx['str']) ? '' : $ctx['str'];
        $matches = empty($ctx['matches']) ? [] : $ctx['matches'];

        if (strpos($str, '$') === false) {
            return $str;
        }

        foreach ($matches as $idx => $value) {
            if ($idx === 0) {
                continue;
            }

            $placeholder = '$' . $idx;
            $str = str_replace($placeholder, $value, $str);
        }

        return $str;
    }

    /**
     * Perform the redirect
     * @param mixed $target String URL or array with 'to' and optional 'code'
     * @return void
     */
    private function doRedirect($target)
    {
        if (is_array($target) && isset($target['active'])) {
            $is_disabled = Dj_App_Util::isDisabled($target['active']);

            if ($is_disabled) {
                return;
            }
        }

        $req_obj = Dj_App_Request::getInstance();

        // Normalize target to array format
        if (is_string($target)) {
            $target = [
                'to' => $target,
                'code' => 301,
                'qsa' => 1,
            ];
        }

        if (!is_array($target)) {
            return;
        }

        $to = empty($target['to']) ? '' : $target['to'];

        if (empty($to)) {
            return;
        }

        $code = empty($target['code']) ? 301 : (int) $target['code'];
        $redirect_url = $this->buildRedirectUrl($target);

        // Build context for hooks
        $from = $req_obj->getRelWebPath();

        $hook_ctx = [
            'from' => $from,
            'to' => $redirect_url,
            'code' => $code,
            'target' => $target,
        ];

        // Filter: allow modification of redirect before execution
        $hook_ctx = Dj_App_Hooks::applyFilter('app.plugins.redirect.before_redirect', $hook_ctx);

        // Check if redirect was cancelled by filter
        $is_cancelled = !empty($hook_ctx['cancel']);

        if ($is_cancelled) {
            return;
        }

        // Action: allow logging/other actions before redirect
        Dj_App_Hooks::doAction('app.plugins.redirect.do_redirect', $hook_ctx);

        $redirect_url = empty($hook_ctx['to']) ? $redirect_url : $hook_ctx['to'];
        $code = empty($hook_ctx['code']) ? $code : (int) $hook_ctx['code'];

        $req_obj->redirect($redirect_url, $code);
    }

    /**
     * Build full redirect URL. With qsa the visitor's query string is added to the target's own.
     * Fields a form posted are never added, since an address ends up in logs and browser history.
     * @param array $target to, qsa
     * @return string
     */
    private function buildRedirectUrl($target)
    {
        $redirect_url = empty($target['to']) ? '' : $target['to'];

        if (strpos($redirect_url, 'http') !== 0) {
            $req_obj = Dj_App_Request::getInstance();
            $redirect_url = $req_obj->url($redirect_url);
        }

        if (empty($target['qsa']) || empty($_SERVER['QUERY_STRING'])) {
            return $redirect_url;
        }

        // Drops what an address can't hold, a line break that would start a new header included
        $query_str = filter_var($_SERVER['QUERY_STRING'], FILTER_SANITIZE_URL);
        $sep = strpos($redirect_url, '?') === false ? '?' : '&';
        $redirect_url .= $sep . $query_str;

        return $redirect_url;
    }

    /**
     * Get the site's redirect rules, read once
     * @return array
     */
    public function getRedirects()
    {
        if ($this->config_loaded) {
            return $this->redirects;
        }

        $this->config_loaded = true;

        $options_obj = Dj_App_Options::getInstance();
        $redirects = [];

        foreach ($this->match_types as $match_type) {
            $rules_key = $this->plugin_id . '.' . $match_type;

            // The [plugins] section first, then rules written outside any section
            $config_keys = [ 'plugins.' . $rules_key, $rules_key, ];
            $rules = $options_obj->get($config_keys);

            if (empty($rules)) {
                continue;
            }

            $parsed_rules = $this->parseRules($rules, $match_type);

            if (!empty($parsed_rules)) {
                $redirects[$match_type] = $parsed_rules;
            }
        }

        $this->redirects = $redirects;

        return $this->redirects;
    }

    /**
     * Parse the rules of one match type
     * Format: "/target" or "/target|code=302&qsa=0"
     * @param mixed $rules
     * @param string $match_type
     * @return array
     */
    private function parseRules($rules, $match_type = '')
    {
        if (!is_array($rules)) {
            return [];
        }

        $parsed = [];

        foreach ($rules as $pattern => $target) {
            // No pipe = simple target (301 default)
            if (strpos($target, '|') === false) {
                $parsed[$pattern] = $target;

                continue;
            }

            // Split on pipe: "/target|code=302&k=v"
            $parts = explode('|', $target, 2);
            $to = $parts[0];
            $params_str = empty($parts[1]) ? '' : $parts[1];

            if (empty($params_str)) {
                $parsed[$pattern] = $to;

                continue;
            }

            parse_str($params_str, $params);
            $code = empty($params['code']) ? 301 : (int) $params['code'];
            $active = isset($params['active']) ? (int) $params['active'] : 1;
            $qsa = isset($params['qsa']) ? (int) $params['qsa'] : 1;

            $parsed[$pattern] = [
                'to' => $to,
                'code' => $code,
                'active' => $active,
                'qsa' => $qsa,
            ];
        }

        return $parsed;
    }

    /**
     * Singleton pattern
     * @return static
     */
    public static function getInstance()
    {
        static $instance = null;

        if (is_null($instance)) {
            $instance = new static();
        }

        return $instance;
    }
}
