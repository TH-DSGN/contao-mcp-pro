<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;

/**
 * Sliders and slides of madeyourday/contao-rocksolid-slider.
 */
final class SliderEntities
{
    public const BUNDLE = 'RockSolidSliderBundle';

    public const PACKAGE = 'madeyourday/contao-rocksolid-slider';

    public const MODULE = 'rocksolid_slider';

    public const SLIDER = 'tl_rocksolid_slider';

    public const SLIDE = 'tl_rocksolid_slide';

    public static function slider(): EntityDefinition
    {
        return new EntityDefinition(
            table: self::SLIDER,
            label: 'slider',
            module: self::MODULE,
            listTool: 'slider_list',
            getTool: 'slider_get',
            listColumns: ['name' => 'name', 'type' => 'type'],
            searchColumns: ['name'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            filters: ['type' => EntityFilter::equals('type', ['type' => 'string', 'enum' => ['content', 'image']])],
            orderBy: [['name', 'ASC'], ['id', 'ASC']],
            fieldSchema: [
                'name' => ['type' => 'string', 'description' => 'Name in the back end (required).'],
                'type' => ['type' => 'string', 'enum' => ['content', 'image'], 'description' => '"image": only pictures, listed in multiSRC. "content": individual slides (slide_create) with texts, links, videos or content elements.'],
                'multiSRC' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Type "image" only: the images in slide order, as UUIDs or paths.'],
            ],
            counts: ['slide_count' => ['table' => self::SLIDE]],
        );
    }

    public static function slide(): EntityDefinition
    {
        return new EntityDefinition(
            table: self::SLIDE,
            label: 'slide',
            module: self::MODULE,
            listTool: 'slide_list',
            getTool: 'slide_get',
            listColumns: ['title' => 'title', 'type' => 'type', 'published' => 'published', 'start' => 'start', 'stop' => 'stop'],
            searchColumns: ['title', 'thumbTitle'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            parentTable: self::SLIDER,
            parentArgument: 'slider_id',
            parentLabel: 'slider',
            parentListTool: 'slider_list',
            filters: [
                'type' => EntityFilter::equals('type', ['type' => 'string', 'enum' => ['content', 'image', 'video']]),
                'published' => EntityFilter::boolean('published'),
            ],
            orderBy: [['pid', 'ASC'], ['sorting', 'ASC'], ['id', 'ASC']],
            fieldSchema: [
                'title' => ['type' => 'string', 'description' => 'Title of the slide.'],
                'type' => ['type' => 'string', 'enum' => ['content', 'image', 'video'], 'description' => 'Required. "content": filled with content elements (content_create with parent_table tl_rocksolid_slide).'],
                'singleSRC' => ['type' => 'string', 'description' => 'Image of an image or video slide, as UUID or path.'],
                'videoURL' => ['type' => 'string', 'description' => 'YouTube or Vimeo URL of a video slide.'],
                'linkUrl' => ['type' => 'string', 'description' => 'Link of the whole slide, e.g. "{{link_url::12}}" or a URL.'],
                'published' => ['type' => 'boolean', 'description' => 'Unpublished slides are not shown.'],
            ],
            counts: ['element_count' => ['table' => 'tl_content', 'ptable' => self::SLIDE]],
            sortable: true,
        );
    }
}
