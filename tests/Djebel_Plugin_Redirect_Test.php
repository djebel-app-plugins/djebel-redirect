<?php
/**
 * Unit tests for Djebel_Plugin_Redirect. The shared test runner has loaded the framework and the
 * plugin by the time this runs.
 */

use PHPUnit\Framework\TestCase;

class Djebel_Plugin_Redirect_Test extends TestCase
{
    private $old_server = [];
    private $old_options = [];

    // What the visit under test asks for, read by the two filters that stand in for a request.
    private $web_path = '/';
    private $rel_web_path = '/';

    protected function setUp(): void
    {
        $options_obj = Dj_App_Options::getInstance();

        $this->old_server = $_SERVER;
        $this->old_options = $options_obj->getAll();

        Dj_App_Hooks::addFilter('app.core.request.web_path', [$this, 'filterWebPath']);
        Dj_App_Hooks::addFilter('app.core.request.relative_web_path', [$this, 'filterRelWebPath']);
        Dj_App_Hooks::addFilter('app.request.redirect_url', [$this, 'interceptRedirect']);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->old_server;

        $options_obj = Dj_App_Options::getInstance();
        $options_obj->setData($this->old_options);

        $is_web_path_removed = Dj_App_Hooks::removeFilter('app.core.request.web_path', [$this, 'filterWebPath']);
        $is_rel_web_path_removed = Dj_App_Hooks::removeFilter('app.core.request.relative_web_path', [$this, 'filterRelWebPath']);
        $is_redirect_url_removed = Dj_App_Hooks::removeFilter('app.request.redirect_url', [$this, 'interceptRedirect']);

        $this->assertTrue($is_web_path_removed && $is_rel_web_path_removed && $is_redirect_url_removed, 'no filter outlives its test');
    }

    public function filterWebPath($web_path)
    {
        return $this->web_path;
    }

    public function filterRelWebPath($rel_web_path)
    {
        return $this->rel_web_path;
    }

    /**
     * Stops a redirect before its header is sent, and hands the address to the test.
     *
     * @param string $url
     * @return string
     * @throws Dj_App_Exception
     */
    public function interceptRedirect($url)
    {
        throw new Dj_App_Exception($url);
    }

    /**
     * Where one visit is sent. Empty when no rule takes it.
     *
     * @param array $params rule (one config line), page, query, web_path (/ when left out)
     * @return string
     */
    private function findRedirect($params)
    {
        $redirect_url = '';

        $this->web_path = empty($params['web_path']) ? '/' : $params['web_path'];
        $this->rel_web_path = $params['page'];
        $_SERVER['QUERY_STRING'] = empty($params['query']) ? '' : $params['query'];

        $ini_buff = "[plugins]\n" . $params['rule'] . "\n";

        $options_obj = Dj_App_Options::getInstance();
        $options = $options_obj->parseBuffer($ini_buff);
        $options_obj->setData($options);

        // Its own instance, since the plugin reads its rules once.
        $plugin_obj = new Djebel_Plugin_Redirect();

        try {
            $plugin_obj->maybeRedirect();
        } catch (Dj_App_Exception $e) {
            $redirect_url = $e->getMessage();
        }

        return $redirect_url;
    }

    public function testAppInAFolder(): void
    {
        $visit_params = [
            'rule' => 'djebel-redirect.url_match[/old-page] = "/new-page"',
            'web_path' => '/my-app',
            'page' => '/old-page',
        ];

        $redirect_url = $this->findRedirect($visit_params);

        $this->assertEquals('/my-app/new-page', $redirect_url);

        $visit_params['page'] = '/another-page';
        $no_redirect_url = $this->findRedirect($visit_params);

        $this->assertEmpty($no_redirect_url, 'a page no rule names is left alone');
    }

    /**
     * At a domain's root the target must stay on the site: an address that starts with two
     * slashes names another host. The request gives the page with no slash in front there.
     */
    public function testAppAtTheDomainRoot(): void
    {
        $visit_params = [
            'rule' => 'djebel-redirect.url_match[/old-page] = "/new-page"',
            'page' => 'old-page',
        ];

        $redirect_url = $this->findRedirect($visit_params);

        $this->assertEquals('/new-page', $redirect_url);

        $visit_params['rule'] = 'djebel-redirect.url_match[/old-page] = "/|code=302"';
        $home_url = $this->findRedirect($visit_params);

        $this->assertEquals('/', $home_url);
    }

    public function testStartsWithRuleAtTheDomainRoot(): void
    {
        $visit_params = [
            'rule' => 'djebel-redirect.url_starts_with[/docs/v1/] = "/docs/latest/"',
            'page' => 'docs/v1/install',
        ];

        $redirect_url = $this->findRedirect($visit_params);

        $this->assertEquals('/docs/latest/install', $redirect_url);
    }

    public function testQueryIsCarriedOver(): void
    {
        $visit_params = [
            'rule' => 'djebel-redirect.url_match[/promo] = "/sale"',
            'web_path' => '/my-app',
            'page' => '/promo',
            'query' => 'id_hash=4a2fc031872d&name=%D0%98%D0%B2%D0%B0%D0%BD%20P&tags[]=a&tags[]=b',
        ];

        $redirect_url = $this->findRedirect($visit_params);

        $this->assertEquals('/my-app/sale?id_hash=4a2fc031872d&name=%D0%98%D0%B2%D0%B0%D0%BD%20P&tags[]=a&tags[]=b', $redirect_url);

        $visit_params['query'] = '';
        $bare_url = $this->findRedirect($visit_params);

        $this->assertEquals('/my-app/sale', $bare_url, 'with nothing to carry the target stays bare');

        $visit_params['query'] = 'user_id=5';
        $visit_params['rule'] = 'djebel-redirect.url_match[/promo] = "/sale|code=302"';
        $coded_rule_url = $this->findRedirect($visit_params);

        $this->assertEquals('/my-app/sale?user_id=5', $coded_rule_url, 'a rule with other settings carries it too');

        $visit_params['rule'] = 'djebel-redirect.url_starts_with[/promo] = "/sale"';
        $visit_params['page'] = '/promo/summer';
        $starts_with_url = $this->findRedirect($visit_params);

        $this->assertEquals('/my-app/sale/summer?user_id=5', $starts_with_url);
    }

    /**
     * What a form posts may be private, and an address ends up in logs and browser history.
     */
    public function testPostedFieldsAreNeverCarried(): void
    {
        $old_post = $_POST;

        try {
            $_POST = [ 'password' => 'secret', ];
            $_SERVER['REQUEST_METHOD'] = 'POST';

            $visit_params = [
                'rule' => 'djebel-redirect.url_match[/promo] = "/sale"',
                'web_path' => '/my-app',
                'page' => '/promo',
                'query' => 'user_id=5',
            ];

            $redirect_url = $this->findRedirect($visit_params);
        } finally {
            $_POST = $old_post;
        }

        $this->assertEquals('/my-app/sale?user_id=5', $redirect_url);
    }

    public function testQueryJoinsATargetsOwn(): void
    {
        $visit_params = [
            'rule' => 'djebel-redirect.url_match[/promo] = "https://example.com/sale?src=promo"',
            'page' => 'promo',
            'query' => 'user_id=5',
        ];

        $redirect_url = $this->findRedirect($visit_params);

        $this->assertEquals('https://example.com/sale?src=promo&user_id=5', $redirect_url);
    }

    public function testQsaZeroDropsTheQuery(): void
    {
        $visit_params = [
            'rule' => 'djebel-redirect.url_match[/promo] = "/sale|qsa=0"',
            'web_path' => '/my-app',
            'page' => '/promo',
            'query' => 'user_id=5',
        ];

        $redirect_url = $this->findRedirect($visit_params);

        $this->assertEquals('/my-app/sale', $redirect_url);
    }

    /**
     * A line break in the query would start a header of the visitor's own.
     */
    public function testQueryNeverCarriesALineBreak(): void
    {
        $visit_params = [
            'rule' => 'djebel-redirect.url_match[/promo] = "/sale"',
            'web_path' => '/my-app',
            'page' => '/promo',
            'query' => "a=1\r\nSet-Cookie: x=1",
        ];

        $redirect_url = $this->findRedirect($visit_params);

        $this->assertStringStartsWith('/my-app/sale?a=1', $redirect_url);
        $this->assertStringNotContainsString("\r", $redirect_url);
        $this->assertStringNotContainsString("\n", $redirect_url);
    }
}
