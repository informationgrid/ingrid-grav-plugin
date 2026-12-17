<?php
namespace Grav\Plugin;

use Composer\Autoload\ClassLoader;
use Grav\Common\Plugin;
use Grav\Common\Grav;
use Grav\Common\Page\Page;
use Grav\Common\Page\Pages;
use RocketTheme\Toolbox\Event\Event;

/**
 * Class InGridGravPlugin
 * @package Grav\Plugin
 */
class InGridGravPlugin extends Plugin
{

    public string $configApiUrl;
    public string $configApiUrlCatalog;

    public string $lang;

    public SearchService $service;

    /**
     * @return array
     *
     * The getSubscribedEvents() gives the core a list of events
     *     that the plugin wants to listen to. The key of each
     *     array section is the event that the plugin listens to
     *     and the value (in the form of an array) contains the
     *     callable (or function) as well as the priority. The
     *     higher the number the higher the priority.
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onPluginsInitialized' => ['onPluginsInitialized', 0],
            'onTwigTemplatePaths'      => ['onTwigTemplatePaths', 0],
            'onAdminTwigTemplatePaths' => ['onAdminTwigTemplatePaths', 0],
            'onPagesInitialized'       => ['onPagesInitialized', 0],
            'onTwigLoader'             => ['onTwigLoader', 0],
        ];
    }

    /**
     * Composer autoload
     *
     * @return ClassLoader
     */
    public function autoload(): ClassLoader
    {
        return require __DIR__ . '/vendor/autoload.php';
    }

    /**
     * Initialize the plugin
     */
    public function onPluginsInitialized(): void
    {

        // Set proxy
        $systemProxy = $this->grav['config']->get('system.http.proxy');
        if ($systemProxy) {
            $streamContext = array(
                'http' => array(
                    'proxy' => 'http://' . $systemProxy,
                )
            );
            stream_context_set_default($streamContext);
        }

        $config = $this->config();
        $this->configApiUrl = $config['ingrid_api']['url'] ?? '';
        $this->configApiUrlCatalog = $this->configApiUrl . '/portal/catalogs';
        $this->lang = $this->grav['language']->getLanguage();

        if ($this->isAdmin()) {
            $this->enable([
                'onTwigSiteVariables' => ['onTwigAdminVariables', 0]
            ]);
            return;
        }

        $uri = $this->grav['uri'];
        $uri_path = $uri->path();

        DebugHelper::debug('Incoming request URL on ingrid-grav plugin: ' . $uri_path);
        // Get rest content
        switch ($uri_path) {
            case '/rest/getMimeType':
                $paramUrl = $this->grav['uri']->query('url') ?: "";
                $paramSig = $this->grav['uri']->query('signature') ?? "";
                $paramExpires = $this->grav['uri']->query('expires') ?? "";
                if ($paramSig) {
                    $signature = hash_hmac('sha256', "url=" . urlencode($paramUrl) . '|' . $paramExpires, $this->grav['config']->get('security.salt'));
                    if ($signature == $paramSig) {
                        if ((int)$paramExpires > time()) {
                            session_write_close();
                            $this->enable([
                                'onPageInitialized' => ['renderCustomTemplateMimetype', 0],
                            ]);
                        }
                    }
                }
                break;
            case '/rest/getUrlFileSize':
                $paramUrl = $this->grav['uri']->query('url') ?: "";
                $paramSig = $this->grav['uri']->query('signature') ?? "";
                $paramExpires = $this->grav['uri']->query('expires') ?? "";
                if ($paramSig) {
                    $signature = hash_hmac('sha256', "url=" . urlencode($paramUrl) . '|' . $paramExpires, $this->grav['config']->get('security.salt'));
                    if ($signature == $paramSig) {
                        if ((int)$paramExpires > time()) {
                            session_write_close();
                            $this->enable([
                                'onPageInitialized' => ['renderCustomTemplateUrlFileSize', 0],
                            ]);
                        }
                    }
                }
                break;
            case '/rest/getUrlHttpImage':
                $paramUrl = $this->grav['uri']->query('url') ?: "";
                $paramSig = $this->grav['uri']->query('signature') ?? "";
                $paramExpires = $this->grav['uri']->query('expires') ?? "";
                if ($paramSig) {
                    $signature = hash_hmac('sha256', "url=" . urlencode($paramUrl) . '|' . $paramExpires, $this->grav['config']->get('security.salt'));
                    if ($signature == $paramSig) {
                        session_write_close();
                        $this->enable([
                            'onPageInitialized' => ['renderCustomTemplateUrlHttpImage', 0],
                        ]);
                    }
                }
                break;
            case '/rest/createDetailZip':
                // Create zip request
                session_write_close();
                $this->enable([
                    'onPageInitialized' => ['renderCustomTemplateDetailCreateZip', 0],
                ]);
                break;
            case '/rest/getDetailZip':
                // Get zip request
                session_write_close();
                $this->enable([
                    'onPageInitialized' => ['renderCustomTemplateDetailGetZip', 0],
                ]);
                break;
            case '/rest/getMapMarkers':
                session_write_close();
                $this->enable([
                    'onTwigSiteVariables' => ['onTwigSiteVariablesMapMarkers', 0],
                ]);
                break;
            case '/rest/getSearchMarkers':
                session_write_close();
                $this->enable([
                    'onTwigSiteVariables' => ['onTwigSiteVariablesSearchMarkers', 0],
                ]);
                break;
            case '/rest/getCatalogLeaf':
                session_write_close();
                $this->enable([
                    'onPageInitialized' => ['renderCustomTemplateCatalog', 0],
                ]);
                break;
            case '/rest/getBwastrs':
                session_write_close();
                $this->enable([
                    'onPageInitialized' => ['renderCustomTemplateBwastrs', 0],
                ]);
                break;
            case '/rest/downloadCSV':
                session_write_close();
                $this->enable([
                    'onPageInitialized' => ['renderCustomTemplateDownloadCSV', 0],
                ]);
                break;
            default:
                // Get page content
                $this->enable([
                    'onPageInitialized' => ['onPageInitialized', 0],
                    'onTwigExtensions' => ['onTwigExtensions', 0],
                ]);
                break;
        }
    }

    public function onTwigTemplatePaths(): void
    {
        $this->grav['twig']->twig_paths[] = __DIR__ . '/templates';
    }

    /**
     * Add the Twig template paths to the Twig loader
     */
    public function onTwigLoader(): void
    {
        $this->grav['twig']->addPath(__DIR__ . '/templates');
    }

    public function onAdminTwigTemplatePaths($event) {
        $event['paths'] = array_merge($event['paths'], [__DIR__ . '/templates']);
        return $event;
    }

    public function onPageInitialized(Event $event): void
    {
        // Check themes config for redirected pages
        $uri = $this->grav['uri'];
        $uri_path = $uri->path();
        $page = $this->grav['pages']->find(empty($uri_path) ? '/' : $uri_path);
        if ($page) {
            $theme = $this->grav['config']->get('system.pages.theme');
            $pages_to_404 = $this->grav['config']->get('themes.' . $theme . '.redirect.pages_to_404');
            $pages_to_redirect = $this->grav['config']->get('themes.' . $theme . '.redirect.pages_to_redirect');
            if (!empty($pages_to_404)) {
                if (in_array($page->rawRoute(), $pages_to_404)) {
                    $this->grav->redirect('/error');
                }
            }
            if (!empty($pages_to_redirect)) {
                foreach ($pages_to_redirect as $redirect) {
                    $redirectPath = $redirect['path'];
                    $redirectUrl = $redirect['url'];
                    $redirectParams = $redirect['params'] ?? [];
                    if (!empty($redirectPath) && !empty($redirectUrl)) {
                        if ($redirectPath == $page->rawRoute()) {
                            if (!empty($redirectParams)) {
                                $paramsExists = false;
                                foreach ($redirectParams as $redirectParamKey => $redirectParamValue) {
                                    if (str_contains($uri->query(), $redirectParamKey . '=' . $redirectParamValue)) {
                                        $paramsExists = true;
                                    } else {
                                        $paramsExists = false;
                                        break;
                                    }
                                }
                                if ($paramsExists) {
                                    $this->grav->redirect($redirectUrl);
                                }
                            } else if (!empty($this->grav['uri']->query(null, true))) {
                                $foundParams = false;
                                foreach ($this->grav['uri']->query(null, true) as $key => $value) {
                                    if (!$foundParams) {
                                        foreach ($pages_to_redirect as $tmpRedirect) {
                                            if ($tmpRedirect['path'] == $page->rawRoute()) {
                                                if (!empty($tmpRedirect['params'])) {
                                                    if (isset($tmpRedirect['params'][$key])) {
                                                        if ($tmpRedirect['params'][$key] == $value) {
                                                            $foundParams = true;
                                                            break;
                                                        }
                                                    }
                                                }
                                            }
                                        }
                                        if (!$foundParams) {
                                            $this->grav->redirect($redirectUrl);
                                        }
                                    }
                                }
                            } else {
                                $this->grav->redirect($redirectUrl);
                            }
                        }
                    }
                }
            }
        }

        $theme = $this->grav['config']->get('system.pages.theme');
        $headerUrl = $this->grav['config']->get('themes.' . $theme . '.header.url');
        if ($headerUrl) {
            $this->getPageContentZDM($page);
        } else {
            $this->getPageContent($page);
        }
    }

    private function getPageContent(?Page $page): void
    {
        if ($page) {
            // Get pages content
            switch ($page->folder()) {

                case 'datasource':
                    $this->enable([
                        'onTwigSiteVariables' => ['onTwigSiteVariablesDatasource', 0]
                    ]);
                    break;

                case 'help':
                    $this->enable([
                        'onTwigSiteVariables' => ['onTwigSiteVariablesHelp', 0]
                    ]);
                    break;

                case 'catalog':
                    $this->enable([
                        'onTwigSiteVariables' => ['onTwigSiteVariablesCatalog', 0]
                    ]);
                    break;

                case 'detail':
                    // Detaildarstellung
                    $this->enable([
                        'onTwigSiteVariables' => ['onTwigSiteVariablesDetail', 0],
                    ]);
                    break;

                case 'home':
                    // Startseite
                    $this->enable([
                        'onTwigSiteVariables' => ['onTwigSiteVariablesHome', 0],
                    ]);
                    break;

                case 'search':
                    // Suche
                    $this->enable([
                        'onTwigSiteVariables' => ['onTwigSiteVariablesSearch', 0],
                    ]);
                    break;

                case 'provider':
                    // Informationsanbieter
                    $this->enable([
                        'onTwigSiteVariables' => ['onTwigSiteVariablesProvider', 0],
                    ]);
                    break;

                case 'map':
                    // UVP legend
                    $this->enable([
                        'onTwigSiteVariables' => ['onTwigSiteVariablesMapLegend', 0],
                    ]);
                    break;

                case 'rss':
                    // Startseite
                    $this->enable([
                        'onTwigSiteVariables' => ['onTwigSiteVariablesRss', 0],
                    ]);
                    break;

                default:
                    break;
            }
        }
    }

    private function getPageContentZDM(?Page $page): void
    {
        if ($page) {
            switch ($page->folder()) {
                case 'measure':
                case 'map':
                if (!$this->isAdmin()) {
                    $layoutZDM = new LayoutZDMController($this->grav);
                    $this->grav['twig']->twig_vars['headerContent'] = $layoutZDM->getContentHeader($page->folder());
                }
                break;

                case 'detail':
                    if (!$this->isAdmin()) {
                        $detail = new DetailController($this->grav, $this->configApiUrl);
                        $detail->getContent();
                        $twig = $this->grav['twig'];
                        if (isset($detail->hit)) {
                            $twig->twig_vars['hit'] = $detail->hit;
                            $twig->twig_vars['page_custom_title'] = $detail->title ?? null;
                        } else {
                            $twig->twig_vars['hit'] = [];
                        }
                        $layoutZDM = new LayoutZDMController($this->grav);
                        $this->grav['twig']->twig_vars['headerContent'] = $layoutZDM->getContentHeader($page->folder(), $detail->title ?? null);
                        $this->grav['twig']->twig_vars['footerContent'] = $layoutZDM->getContentFooter($page->folder());
                    }
                    break;

                default:
                    break;
            }
        }
    }
    /**
     * Programmatically add a custom page.
     *
     * @param $url
     * @param $filename
     * @param null $parent
     * @param null $route
     * @return Page
     * @throws \Exception
     */
    public function addPage(string $url, string $filename, ?Page $parent = null, ?string $route = null): Page
    {
        /** @var Pages $pages */
        $pages = $this->grav['pages'];
        $page = $pages->dispatch($url);

        if (!$page) {
            $page = new Page;
            $pluginPage = new \SplFileInfo(__DIR__ . '/pages/' . $filename);

            // Check for theme override pages
            $themeFolder = $this->grav['locator']->findResource('theme://pages/plugin/' . $filename);
            if ($themeFolder) {
                $pluginPage = new \SplFileInfo($themeFolder);
            }
            if (!empty($pluginPage)) {
                $page->init($pluginPage);

                $route = $page->route();
                $routeAliases = $page->routeAliases();
                $page->rawRoute($url);
                $page->routeAliases($routeAliases);
                if ($parent) {
                    $page->parent($parent);
                } else {
                    $page->parent($pages->root());
                }
                $pages->addPage($page, $url);
                $pages->addPage($page, $route);
                foreach ($routeAliases as $routeAliase) {
                    $pages->addPage($page, $routeAliase);
                }
                if ('/' . $pages->getHomeRoute() == $url) {
                    $route = $page->route('/');
                    $pages->addPage($page, $route);
                }
            }
        }
        return $page;
    }

    public function addPageFromTheme(string $url, string $filename, ?Page $parent = null, ?string $route = null): Page
    {
        /** @var Pages $pages */
        $pages = $this->grav['pages'];
        $page = $pages->dispatch($url);

        if (!$page) {
            $page = new Page;
            $filePath = $this->grav['locator']->findResource('theme://pages/add') . '/' . $filename;
            if (file_exists($filePath)) {
                $themeFile = new \SplFileInfo($filePath);
                if (!empty($themeFile)) {
                    $page->init($themeFile);

                    $route = $page->route();
                    $routeAliases = $page->routeAliases();
                    $page->rawRoute($url);
                    $page->routeAliases($routeAliases);
                    if ($parent) {
                        $page->parent($parent);
                    } else {
                        $page->parent($pages->root());
                    }
                    $pages->addPage($page, $url);
                    $pages->addPage($page, $route);
                    foreach ($routeAliases as $routeAliase) {
                        $pages->addPage($page, $routeAliase);
                    }
                }
            }
        }
        return $page;
    }

    /**
     * [onPagesInitialized]
     *
     * @return void
     * @throws \Exception
     */
    public function onPagesInitialized(): void
    {
        if ($this->isAdmin()) {
            $this->grav['admin']->enablePages();
        }

        /** @var Pages $pages */
        $pages = $this->grav['pages'];
        $this->addPage('/catalog', 'catalog/catalog.md');
        $this->addPage('/map', 'map/map.md');
        $this->addPage('/datasource', 'datasource/datasource.md');
        $this->addPage('/detail', 'detail/detail.md');
        $this->addPage('/help', 'help/help.md');
        $this->addPage('/measure', 'measure/measure.md');
        $this->addPage('/provider', 'provider/provider.md');
        $this->addPage('/rss', 'rss/news.md');
        $page = $this->addPage('/search', 'search/modular.md');
        $this->addPage('/search/_result', 'search/_result/result.md', $page);
        $this->addPage('/search/_similar', 'search/_similar/similar.md', $page);
        $this->addPage('/search/_search', 'search/_search/home-search.md', $page);
        $this->addPage('/sitemap', 'sitemap/sitemap.md');
        $this->addPage('/home/_categories', 'home/_categories/home-categories.md', $pages->find('/home'), '/home/_categories');
        $this->addPage('/home/_news', 'home/_news/home-news.md', $pages->find('/'), '/home/_news');
        $this->addPage('/home/_search', 'home/_search/home-search.md', $pages->find('/'), '/home/_search');
        $this->addPage('/home/_hits', 'home/_hits/home-hits.md', $pages->find('/'), '/home/_hits');
        $this->addPage('/contact/success', 'contact/success/contact-success.md', $pages->find('/contact'));
    }

    /*
     * Help
     */

    public function onTwigSiteVariablesHelp(): void
    {
        if (!$this->isAdmin()) {
            $help = new HelpController($this->grav);
            $help->getContent();
            $this->grav['twig']->twig_vars['help_content'] = str_replace('<?xml version="1.0"?>', '', $help->helpContent ?: '');
            $this->grav['twig']->twig_vars['help_menu'] = str_replace('<?xml version="1.0"?>', '', $help->helpMenu ?: '');
        }
    }

    /*
     * Datasource
     */

    public function onTwigSiteVariablesDatasource(): void
    {
        if (!$this->isAdmin()) {
            $datasource = new DatasourceController($this->grav, $this->configApiUrlCatalog);
            $this->grav['twig']->twig_vars['plugs'] = $datasource->getContent();
        }
    }

    public function onTwigAdminVariables(): void
    {
        if ($this->isAdmin()) {
            $twig = $this->grav['twig'];
            try {
                $datasource = new DatasourceController($this->grav, $this->configApiUrlCatalog);
                $twig->twig_vars['datasources'] = $datasource->getAdminContent();

            } catch (\Exception $e) {
                DebugHelper::error($e->getMessage());
            }
        }
    }

    /*
     * REST: URL file size
     */

    public function renderCustomTemplateUrlFileSize(): void
    {
        $paramUrl = $this->grav['uri']->query('url') ?: "";
        $hash = $this->grav['uri']->query('hash') ?: "";
        try {
            [$status, $headers] = HttpHelper::getHeaderWithHash($paramUrl, $hash);
            if ($headers) {
                if ($status == 200) {
                    if (isset($headers['Content-Length'])) {
                        $contentLength = reset($headers['Content-Length']);
                        echo StringHelper::formatBytes($contentLength);
                    }
                }
            }
        } catch (\Exception $e) {
            DebugHelper::error('Error load file size for ' . $paramUrl . ': ' . $e->getMessage());
        }
        exit();
    }

    public function renderCustomTemplateUrlHttpImage(): void
    {
        $paramUrl = $this->grav['uri']->query('url') ?? "";
        if (!empty($paramUrl) ) {
            if (str_starts_with($paramUrl, 'http://') || str_starts_with($paramUrl, 'https://')) {
                try {
                    $ch = curl_init();
                    curl_setopt($ch, CURLOPT_COOKIESESSION, false);
                    curl_setopt($ch, CURLOPT_URL, $paramUrl);
                    curl_setopt($ch, CURLOPT_HEADER, true);
                    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                    curl_exec($ch);
                    $info = curl_getinfo($ch);
                    $redirect = $info['redirect_url'];
                    curl_close($ch);
                    if ($redirect) {
                        echo $redirect;
                    } else {
                        echo $paramUrl;
                    }
                } catch (\Exception $e) {
                    DebugHelper::error('Error load http image url redirect: ' . $e->getMessage());
                }
            }
        }
        exit();
    }
    /*
     * REST: Mime type
     */

    public function renderCustomTemplateMimetype(): void
    {
        $twig = $this->grav['twig'];
        // Use the @theme notation to reference the template in the theme
        $theme_path = $twig->addPath($this->grav['locator']->findResource('theme://templates'));
        $paramUrl = $this->grav['uri']->query('url') ?? "";

        try {
            $mimeType = MimeTypeHelper::getUrlMimetype($paramUrl);
            $output = $twig->twig()->render($theme_path . '/_rest/utils/mimetype.html.twig', [
                'mimeType' => $mimeType
            ]);
            echo trim($output);
        } catch (\Exception $e) {
            DebugHelper::error('Error load mime type: ' . $e->getMessage());
        }
        exit();
    }

    /*
     * Catalog
     */

    public function onTwigSiteVariablesCatalog(): void
    {

        if (!$this->isAdmin()) {
            $catalog = new CatalogController($this->grav, $this->configApiUrlCatalog);
            $items = $catalog->getContent();
            $this->grav['twig']->twig_vars['partners'] = $items;
            $this->grav['twig']->twig_vars['api_url'] = $catalog->configApi;
            $this->grav['twig']->twig_vars['openNodesLevel'] = $catalog->configCatalogOpenNodesLevel;
            $this->grav['twig']->twig_vars['displayPartner'] = $catalog->configCatalogDisplayPartner;
            $this->grav['twig']->twig_vars['openOnNewTab'] = $catalog->configCatalogOpenOnNewTab;
            $this->grav['twig']->twig_vars['showExpandableNodeIcon'] = $catalog->configCatalogShowExpandableNodeIcon;
            $this->grav['twig']->twig_vars['openNodes'] = $catalog->openCatalogNodes;
        }
    }

    public function renderCustomTemplateCatalog(): void
    {
        try {
            $catalog = new CatalogController($this->grav, $this->configApiUrlCatalog);
            echo $catalog->getContentLeaf();
        } catch (\Exception $e) {
            DebugHelper::error($e->getMessage());
        }
        exit();
    }

    /*
     * REST: BwaStr
     */

    public function renderCustomTemplateBwastrs(): void
    {
        try {
            $bwastr = new BwastrController($this->grav);
            echo $bwastr->getContent();
        } catch (\Exception $e) {
            DebugHelper::error($e->getMessage());
        }
        exit();
    }

    /*
     * REST: Download search result as CSV
    */

    public function renderCustomTemplateDownloadCSV(): void
    {
        if (!$this->isAdmin()) {
            try {
                $search = new SearchController($this->grav, $this->configApiUrl);
                $output = [];
                $search->getContentDownloadCSV($output);
                echo json_encode($output);
            } catch (\Exception $e) {
                DebugHelper::error($e->getMessage());
            }
        }
        exit;
    }

    /*
     * REST: ZIP
     */

    public function renderCustomTemplateDetailCreateZip(): void
    {
        try {
            $detail = new DetailController($this->grav, $this->configApiUrl);
            echo $detail->createContentZipOutput();
        } catch (\Exception $e) {
            DebugHelper::error('renderCustomTemplateDetailCreateZip: ' . $e->getMessage());
        }
        exit();
    }

    public function renderCustomTemplateDetailGetZip(): void
    {
        try {
            $detail = new DetailController($this->grav, $this->configApiUrl);
            $detail->getContentZipOutput();
        } catch (\Exception $e) {
            DebugHelper::error('renderCustomTemplateDetailGetZip: ' . $e->getMessage());
        }
        exit();
    }

    /*
     * Detail
     */

    public function onTwigSiteVariablesDetail(): void
    {

        if (!$this->isAdmin()) {
            $detail = new DetailController($this->grav, $this->configApiUrl);
            $detail->getContent();
            $twig = $this->grav['twig'];
            if (isset($detail->hit)) {
                $twig->twig_vars['detail_type'] = $detail->type;
                $twig->twig_vars['hit'] = $detail->hit;
                if ($detail->hit instanceof DetailMetadataHTML) {
                    $twig->twig_vars['page_custom_title'] = $detail->title ?? null;
                } else {
                    $twig->twig_vars['page_custom_title'] = $detail->hit->title ?? null;
                }
                $twig->twig_vars['partners'] = $detail->partners ?? [];
                $twig->twig_vars['lang'] = $detail->lang;
                $twig->twig_vars['paramsMore'] = explode(",", $this->grav['uri']->query('more'));
                $twig->twig_vars['timezone'] = !empty($detail->timezone) ? $detail->timezone : 'Europe/Berlin';
                $twig->twig_vars['csw_url'] = $this->config()['csw']['url'];
                $twig->twig_vars['rdf_url'] = $this->config()['rdf']['url'];
                $twig->twig_vars['catalog_id'] = $detail->catalogId;
                $twig->twig_vars['record_id'] = $detail->recordId;
            } else {
                $twig->twig_vars['hit'] = [];
            }
        }
    }

    /*
     * Search
     */
    public function onTwigSiteVariablesSearch(): void
    {
        if (!$this->isAdmin()) {
            $uri = $this->grav['uri'];
            $action = $uri->post('action');
            $config = $this->config();
            switch ($action) {
                case 'doAddSimilar':
                    $this->configApiUrl = $config['sns']['similar_terms']['url'];
                    $similarTerms = new SimilarTermsController($this->grav, $this->configApiUrl);
                    $url = $similarTerms->updateQueryString($uri->post());
                    $this->grav->redirect($uri->route() . $url);
                default:
                    $search = new SearchController($this->grav, $this->configApiUrl);
                    $search->getContent();
                    $twig = $this->grav['twig'];
                    $twig->twig_vars['query'] = $search->query;
                    $twig->twig_vars['selected_facets'] = $search->selectedFacets;
                    $twig->twig_vars['search_result'] = $search->results;
                    $twig->twig_vars['hitsNum'] = $search->hitsNum;
                    $twig->twig_vars['pagingUrl'] = $search->getPagingUrl($this->grav['uri']);
                    $twig->twig_vars['facetResetActionUrl'] = $search->getFacetResetActionUrl($this->grav['uri']);
                    $twig->twig_vars['search_ranking'] = $search->ranking;
                    $twig->twig_vars['csw_url'] = $this->config()['csw']['url'];
                    $twig->twig_vars['rdf_url'] = $this->config()['rdf']['url'];
                    $twig->twig_vars['display_sort_hits'] = $search->isSortHitsEnable();
                    $twig->twig_vars['FACET_ENTRIES_SEPARATOR'] = ElasticsearchService::$FACET_ENTRIES_SEPARATOR;
                    if ($search->results && $search->results->facets) {
                        $found_key = array_search('procedure', array_column($search->results->facets, 'id'));
                        if (isset($found_key)) {
                            $this->grav['twig']->twig_vars['legend'] = json_encode(array($search->results->facets[$found_key]));
                        }
                    }
                    $this->grav['twig']->twig_vars['requestLayer'] = $this->grav['uri']->query('layer') ?: "";
                    $this->grav['twig']->twig_vars['mapParamE'] = $this->grav['uri']->query('E') ?: "";
                    $this->grav['twig']->twig_vars['mapParamN'] = $this->grav['uri']->query('N') ?: "";
                    $this->grav['twig']->twig_vars['mapParamZoom'] = $this->grav['uri']->query('zoom') ?: "";
                    $this->grav['twig']->twig_vars['mapParamExtent'] = $this->grav['uri']->query('extent') ?: "";
                    $similar = new SimilarTermsController($this->grav, $config['sns']['similar_terms']['url']);
                    $twig->twig_vars['similar_terms'] = $similar->getContent();
                    break;
            }
        }
    }

    public function onTwigSiteVariablesHome(): void
    {
        if (!$this->isAdmin()) {
            $twig = $this->grav['twig'];

            $categories = new CategoryController($this->grav);
            $twig->twig_vars['categories_result'] = $categories->getContent();

            $hitsOverview = new HitOverviewController($this->grav);
            $twig->twig_vars['hits_result'] = $hitsOverview->getContent();

            $rss = new RssController($this->grav);
            $twig->twig_vars['rss_feeds'] = $rss->getContent();
        }
    }

    public function onTwigSiteVariablesProvider(): void
    {

        if (!$this->isAdmin()) {
            $provider = new ProviderController($this->grav);
            $this->grav['twig']->twig_vars['partners'] = $provider->getContent();
        }
    }

    public function onTwigSiteVariablesRss(): void
    {
        if (!$this->isAdmin()) {
            $rss = new RssController($this->grav);
            $this->grav['twig']->twig_vars['rss_feeds'] = $rss->getContent();
        }
    }

    public function onTwigSiteVariablesMapLegend(): void
    {
        if (!$this->isAdmin()) {
            $search = new SearchController($this->grav, $this->configApiUrl);
            $search->getContentMapLegend();
            if ($search->results) {
                $this->grav['twig']->twig_vars['legend'] = json_encode($search->results->facets);
                $this->grav['twig']->twig_vars['requestLayer'] = $this->grav['uri']->query('layer') ?: "";
                $this->grav['twig']->twig_vars['mapParamE'] = $this->grav['uri']->query('E') ?: "";
                $this->grav['twig']->twig_vars['mapParamN'] = $this->grav['uri']->query('N') ?: "";
                $this->grav['twig']->twig_vars['mapParamZoom'] = $this->grav['uri']->query('zoom') ?: "";
                $this->grav['twig']->twig_vars['mapParamExtent'] = $this->grav['uri']->query('extent') ?: "";
            }
        }
    }

    public function onTwigSiteVariablesMapMarkers(): void
    {
        if (!$this->isAdmin()) {
            try {
                $search = new SearchController($this->grav, $this->configApiUrl);
                $output = $search->getContentMapMarkers();
                echo json_encode($output);
            } catch (\Exception $e) {
                DebugHelper::error($e->getMessage());
            }
        }
        exit;
    }

    public function onTwigSiteVariablesSearchMarkers(): void
    {
        if (!$this->isAdmin()) {
            try {
                $search = new SearchController($this->grav, $this->configApiUrl);
                $output = $search->getContentSearchMarkers();
                echo json_encode($output);
            } catch (\Exception $e) {
                DebugHelper::error($e->getMessage());
            }
        }
        exit;
    }

    public function onTwigExtensions(): void
    {
        require_once(__DIR__ . '/twig/InGridGravTwigExtension.php');
        $this->grav['twig']->twig->addExtension(new InGridGravTwigExtension());
    }

    /*
     * Used in theme on default blueprint:
     * "data-options@: '\Grav\Plugin\InGridGravPlugin::getAdminDetailContactOrderOptions'"
     */
    public static function getAdminDetailContactOrderOptions(): array
    {
        $grav = Grav::instance();
        return array(
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_DETAIL.CONTACT_ORDER.OPTIONS.POINTOFCONTACT'),
                'value' => 'pointOfContact'
            ),
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_DETAIL.CONTACT_ORDER.OPTIONS.DISTRIBUTOR'),
                'value' => 'distributor'
            ),
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_DETAIL.CONTACT_ORDER.OPTIONS.PUBLISHER'),
                'value' => 'publisher'
            ),
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_DETAIL.CONTACT_ORDER.OPTIONS.OWNER'),
                'value' => 'owner'
            ),
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_DETAIL.CONTACT_ORDER.OPTIONS.PROCESSOR'),
                'value' => 'processor'
            ),
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_DETAIL.CONTACT_ORDER.OPTIONS.AUTHOR'),
                'value' => 'author'
            )
        );
    }

    /*
     * Used in theme on default blueprint:
     * "data-options@: '\Grav\Plugin\InGridGravPlugin::getAdminDetailSortAddressOptions'"
     */
    public static function getAdminDetailSortAddressOptions(): array
    {
        $grav = Grav::instance();
        return array(
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_DETAIL.ADDRESS_ORDER.OPTIONS.0'),
                'value' => '0'
            ),
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_DETAIL.ADDRESS_ORDER.OPTIONS.1'),
                'value' => '1'
            ),
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_DETAIL.ADDRESS_ORDER.OPTIONS.2'),
                'value' => '2'
            ),
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_DETAIL.ADDRESS_ORDER.OPTIONS.3'),
                'value' => '3'
            )
        );
    }

    /*
     * Used in theme on default blueprint:
     * "data-options@: '\Grav\Plugin\InGridGravPlugin::getAdminDetailSortSearchResultOptions'"
     */
    public static function getAdminDetailSortSearchResultOptions(): array
    {
        $grav = Grav::instance();
        return array(
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_SEARCH.SORT.OPTIONS.SCORE_ASC'),
                'value' => 'score_asc'
            ),
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_SEARCH.SORT.OPTIONS.SCORE_DESC'),
                'value' => 'score_desc'
            ),
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_SEARCH.SORT.OPTIONS.TITLE_ASC'),
                'value' => 'title_asc'
            ),
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_SEARCH.SORT.OPTIONS.TITLE_DESC'),
                'value' => 'title_desc'
            ),
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_SEARCH.SORT.OPTIONS.DATE_ASC'),
                'value' => 'date_asc'
            ),
            array(
                'text' => $grav['language']->translate('THEME.ADMIN.HIT_SEARCH.SORT.OPTIONS.DATE_DESC'),
                'value' => 'date_desc'
            ),
        );
    }

    /*
     * Used in theme on default blueprint:
     * "data-options@: '\Grav\Plugin\InGridGravPlugin::getAdminDetailSortSearchResultOptionsSelect'"
     */
    public static function getAdminDetailSortSearchResultOptionsSelect(): array
    {
        $grav = Grav::instance();
        return array(
            'score_asc' => $grav['language']->translate('THEME.ADMIN.HIT_SEARCH.SORT.OPTIONS.SCORE_ASC'),
            'score_desc' => $grav['language']->translate('THEME.ADMIN.HIT_SEARCH.SORT.OPTIONS.SCORE_DESC'),
            'title_asc' => $grav['language']->translate('THEME.ADMIN.HIT_SEARCH.SORT.OPTIONS.TITLE_ASC'),
            'title_desc' => $grav['language']->translate('THEME.ADMIN.HIT_SEARCH.SORT.OPTIONS.TITLE_DESC'),
            'date_asc' => $grav['language']->translate('THEME.ADMIN.HIT_SEARCH.SORT.OPTIONS.DATE_ASC'),
            'date_desc' => $grav['language']->translate('THEME.ADMIN.HIT_SEARCH.SORT.OPTIONS.DATE_DESC')
        );
    }


}
