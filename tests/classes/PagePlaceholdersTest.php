<?php

namespace Winter\Pages\Tests\Classes;

use Cms\Classes\Page as CmsPage;
use PluginTestCase;
use Winter\Pages\Classes\Controller;
use Winter\Pages\Classes\Page;
use Winter\Storm\Support\Facades\Block;

class PagePlaceholdersTest extends PluginTestCase
{
    public function testPlaceholdersAreReadFromTheStoredPutBlocks(): void
    {
        // The format setPlaceholdersAttribute() writes
        $code = "{% put sidebar %}\n<p>Sidebar</p>\n{% endput %}\n\n{% put footer %}\n<p>Line one</p>\n<p>Line two</p>\n{% endput %}";

        $this->assertSame(
            ['sidebar' => '<p>Sidebar</p>', 'footer' => "<p>Line one</p>\n<p>Line two</p>"],
            Page::parsePlaceholders($code)
        );
    }

    public function testPlaceholderContentsAreReadAsWritten(): void
    {
        $code = "{% put sidebar %}\n<p>Hello {{ 6 * 7 }} {% if true %}yes{% endif %}</p>\n{% endput %}";

        $this->assertSame(
            ['sidebar' => '<p>Hello {{ 6 * 7 }} {% if true %}yes{% endif %}</p>'],
            Page::parsePlaceholders($code)
        );

        $page = new Page;
        $page->code = $code;
        $this->assertSame(['sidebar' => '<p>Hello {{ 6 * 7 }} {% if true %}yes{% endif %}</p>'], $page->placeholders);
    }

    public function testParsePlaceholdersToleratesWhitespaceControlAndEmptyCode(): void
    {
        $this->assertSame([], Page::parsePlaceholders(null));
        $this->assertSame([], Page::parsePlaceholders(''));
        $this->assertSame(
            ['a' => 'One', 'b' => 'Two'],
            Page::parsePlaceholders("{%- put a -%}One{%- endput -%}\n{%put b%}Two{%endput%}")
        );
    }

    public function testPlaceholderBlocksAreSetWithoutRenderingTwig(): void
    {
        $staticPage = new Page;
        $staticPage->code = "{% put slot %}\n<p>SLOT-{{ 6 * 7 }}</p>\n{% endput %}\n\n"
            . "{% put other %}\na {% endput %}{% set x = 6 * 7 %}{% put other %} OUT-{{ x }}\n{% endput %}";

        $cmsPage = new CmsPage;
        $cmsPage->apiBag['staticPage'] = $staticPage;

        Block::reset();
        Controller::instance()->registerPlaceholderBlocks($cmsPage);

        $this->assertSame('<p>SLOT-{{ 6 * 7 }}</p>', Block::get('slot'));
        $this->assertSame('OUT-{{ x }}', Block::get('other'));

        Block::reset();
    }

    public function testRegisterPlaceholderBlocksIgnoresOrdinaryCmsPages(): void
    {
        Block::reset();
        Controller::instance()->registerPlaceholderBlocks(new CmsPage);

        $this->assertNull(Block::get('slot'));
    }
}
