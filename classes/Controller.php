<?php

namespace Winter\Pages\Classes;

use Cms\Classes\CmsException;
use Cms\Classes\Page as CmsPage;
use Cms\Classes\Theme;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Winter\Storm\Parse\Syntax\Parser as SyntaxParser;
use Winter\Storm\Support\Facades\Block;
use Winter\Storm\Support\Str;

/**
 * Represents a static page controller.
 *
 * @package winter\pages
 * @author Alexey Bobkov, Samuel Georges
 */
class Controller
{
    use \Winter\Storm\Support\Traits\Singleton;

    protected $theme;

    /**
     * Initialize this singleton.
     */
    protected function init()
    {
        $this->theme = Theme::getActiveTheme();
        if (!$this->theme) {
            throw new CmsException(Lang::get('cms::lang.theme.active.not_found'));
        }
    }

    /**
     * Creates a CMS page from a static page and configures it.
     * @param string $url Specifies the static page URL.
     * @return \Cms\Classes\Page Returns the CMS page object or NULL of the requested page was not found.
     */
    public function initCmsPage($url)
    {
        $router = new Router($this->theme);
        $page = $router->findByUrl($url);

        if (!$page) {
            // Attempt to render a page preview if one exists
            if (!Str::startsWith($url, '/winter.pages/preview/')) {
                return null;
            }

            $alias = Str::after($url, '/winter.pages/preview/');
            $objectType = 'page';

            $data = Cache::get(ObjectHelper::getTypePreviewSessionCacheKey($objectType, $alias));

            if (empty($data)) {
                return null;
            }

            try {
                $page = ObjectHelper::fillObject(
                    $this->theme,
                    $objectType,
                    $data['objectPath'] ?? $data['fileName'] ?? '',
                    $data
                );
            } catch (\Throwable $e) {
                Log::error($e->getMessage(), $e->getTrace());
                return null;
            }
        }

        $viewBag = $page->viewBag;

        $cmsPage = CmsPage::inTheme($this->theme);
        $cmsPage->url = $url;
        $cmsPage->apiBag['staticPage'] = $page;

        /*
         * Transfer specific values from the content view bag to the page settings object.
         */
        $viewBagToSettings = ['title', 'layout', 'meta_title', 'meta_description', 'is_hidden'];

        foreach ($viewBagToSettings as $property) {
            $cmsPage->settings[$property] = array_get($viewBag, $property);
        }

        // Transer page ID to CMS page
        $cmsPage->settings['id'] = $page->getId();

        return $cmsPage;
    }

    /**
     * Fills the layout's placeholders with the static page's placeholder contents.
     *
     * The contents are set as layout blocks as they are, the way `{% put %}` would, without rendering the page's code
     * section as a Twig template: placeholder contents are written by content editors, so they are text like the page
     * markup. Snippets and global variables in them are still processed when the block is displayed (see
     * getPlaceholderContents()).
     */
    public function registerPlaceholderBlocks($page): void
    {
        if (!isset($page->apiBag['staticPage'])) {
            return;
        }

        $staticPage = $page->apiBag['staticPage'];

        // getTwigContent() is what the CMS template loader read when this section was rendered as Twig
        foreach (Page::parsePlaceholders($staticPage->getTwigContent()) as $name => $contents) {
            Block::set($name, $contents);
        }
    }

    /**
     * @deprecated Use registerPlaceholderBlocks(); the page's code section is no longer rendered as Twig.
     */
    public function injectPageTwig($page, $loader = null, $twig = null)
    {
        $this->registerPlaceholderBlocks($page);
    }

    public function getPageContents($page)
    {
        if (!isset($page->apiBag['staticPage'])) {
            return;
        }

        return $page->apiBag['staticPage']->getProcessedMarkup();
    }

    public function getPlaceholderContents($page, $placeholderName, $placeholderContents)
    {
        if (!isset($page->apiBag['staticPage'])) {
            return;
        }

        return $page->apiBag['staticPage']->getProcessedPlaceholderMarkup($placeholderName, $placeholderContents);
    }

    public function initPageComponents($cmsController, $page)
    {
        if (!isset($page->apiBag['staticPage'])) {
            return;
        }

        $page->apiBag['staticPage']->initCmsComponents($cmsController);
    }

    public function parseSyntaxFields($content)
    {
        try {
            return SyntaxParser::parse($content, [
                'varPrefix' => 'extraData.',
                'tagPrefix' => 'page:',
            ])->toTwig();
        } catch (Exception $ex) {
            return $content;
        }
    }
}
