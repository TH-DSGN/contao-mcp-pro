<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use Contao\CoreBundle\Security\ContaoCorePermissions;
use ThDsgn\ContaoMcpBundle\Tool\Content\ContentFields;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;

/**
 * Themes (tl_theme) and their page layouts (tl_layout), front end modules
 * (tl_module), image sizes (tl_image_size) and image size breakpoints
 * (tl_image_size_item). Permissions come from Contao's voters (back end module
 * "themes" plus the theme permissions "layout", "modules", "image_sizes" and the
 * allowed front end module types).
 */
final class ThemeEntities
{
    public const MODULE = 'themes';

    private const RESIZE_MODES = ['crop', 'box', 'proportional'];

    public static function theme(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_theme',
            label: 'theme',
            module: self::MODULE,
            listTool: 'theme_list',
            getTool: 'theme_get',
            listColumns: ['name' => 'name', 'author' => 'author', 'templates' => 'templates'],
            searchColumns: ['name', 'author'],
            orderBy: [['name', 'ASC']],
            fieldSchema: [
                'name' => ['type' => 'string', 'description' => 'Theme name (required, unique).'],
                'author' => ['type' => 'string', 'description' => 'Author (required).'],
                'templates' => ['type' => 'string', 'description' => 'Template folder below templates/, e.g. "templates/mytheme" (optional).'],
            ],
            counts: [
                'layout_count' => ['table' => 'tl_layout'],
                'module_count' => ['table' => 'tl_module'],
                'image_size_count' => ['table' => 'tl_image_size'],
            ],
        );
    }

    public static function layout(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_layout',
            label: 'page layout',
            module: self::MODULE,
            listTool: 'layout_list',
            getTool: 'layout_get',
            listColumns: ['name' => 'name', 'type' => 'type', 'rows' => 'rows', 'cols' => 'cols', 'template' => 'template'],
            searchColumns: ['name'],
            parentTable: 'tl_theme',
            parentArgument: 'theme_id',
            parentLabel: 'theme',
            parentListTool: 'theme_list',
            orderBy: [['pid', 'ASC'], ['name', 'ASC']],
            fieldSchema: [
                'name' => ['type' => 'string', 'description' => 'Layout name (required).'],
                'type' => ['type' => 'string', 'enum' => ['default', 'modern'], 'description' => 'Contao 5.7 and later: "default" (classic page template with columns and modules) or "modern" (Twig layout template with slots).'],
                'rows' => ['type' => 'string', 'enum' => ['1rw', '2rwh', '2rwf', '3rw'], 'description' => 'Rows: main only, with header, with footer, or header and footer.'],
                'cols' => ['type' => 'string', 'enum' => ['1cl', '2cll', '2clr', '3cl'], 'description' => 'Columns: main only, left, right, or both.'],
                'modules' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'mod' => ['type' => 'integer', 'description' => 'Module ID (see module_list), 0 = the articles of the page.'],
                            'col' => ['type' => 'string', 'description' => 'Section: header, left, right, main, footer or a custom section.'],
                            'enable' => ['type' => 'boolean'],
                        ],
                    ],
                    'description' => 'Front end modules per section, in order. Replaces the whole list: read it with layout_get first.',
                ],
                'framework' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['layout.css', 'responsive.css']], 'description' => 'Contao CSS framework parts.'],
                'external' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Style sheet files (UUIDs or paths below files/).'],
                'scripts' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'JavaScript templates (js_*).'],
                'template' => ['type' => 'string', 'description' => 'Page template, e.g. fe_page.'],
                'viewport' => ['type' => 'string'],
                'titleTag' => ['type' => 'string', 'description' => 'Title tag pattern, e.g. "{{page::pageTitle}} - {{page::rootPageTitle}}".'],
                'cssClass' => ['type' => 'string'],
                'head' => ['type' => 'string', 'description' => 'Additional <head> tags.'],
                'script' => ['type' => 'string', 'description' => 'Custom JavaScript code at the end of the page.'],
            ],
            permission: ContaoCorePermissions::USER_CAN_ACCESS_LAYOUTS,
            permissionLabel: 'page layouts (theme permission "Page layouts")',
        );
    }

    public static function module(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_module',
            label: 'front end module',
            module: self::MODULE,
            listTool: 'module_list',
            getTool: 'module_get',
            listColumns: ['name' => 'name', 'type' => 'type', 'headline' => 'headline', 'custom_template' => 'customTpl'],
            searchColumns: ['name', 'type'],
            parentTable: 'tl_theme',
            parentArgument: 'theme_id',
            parentLabel: 'theme',
            parentListTool: 'theme_list',
            filters: ['type' => EntityFilter::equals('type', ['type' => 'string', 'description' => 'Module type, e.g. navigation, customnav, html, search, login, newslist.'])],
            orderBy: [['pid', 'ASC'], ['name', 'ASC']],
            fieldSchema: [
                'name' => ['type' => 'string', 'description' => 'Module name (required).'],
                'type' => ['type' => 'string', 'description' => 'Module type (required; may be limited by the user\'s permissions), e.g. navigation, customnav, breadcrumb, sitemap, html, search, login, newslist, newsreader, eventlist, faqlist.'],
                'headline' => ContentFields::SCHEMA['headline'],
                'html' => ['type' => 'string', 'description' => 'HTML code of a custom HTML module.'],
                'pages' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Page IDs, e.g. of a custom navigation.'],
                'rootPage' => ['type' => 'integer', 'description' => 'Reference page of a navigation (needs defineRoot).'],
                'defineRoot' => ['type' => 'boolean'],
                'levelOffset' => ['type' => 'integer'],
                'showLevel' => ['type' => 'integer'],
                'jumpTo' => ['type' => 'integer', 'description' => 'ID of the redirect or reader page.'],
                'customTpl' => ['type' => 'string', 'description' => 'Custom module template.'],
                'navigationTpl' => ['type' => 'string'],
                'imgSize' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Image size as [width, height, mode], mode an image size ID or crop, box, proportional.'],
                'cssID' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '[CSS ID, CSS classes].'],
            ],
            permission: ContaoCorePermissions::USER_CAN_ACCESS_FRONTEND_MODULES,
            permissionLabel: 'front end modules (theme permission "Front end modules")',
        );
    }

    public static function imageSize(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_image_size',
            label: 'image size',
            module: self::MODULE,
            listTool: 'image_size_list',
            getTool: 'image_size_get',
            listColumns: ['name' => 'name', 'width' => 'width', 'height' => 'height', 'resize_mode' => 'resizeMode', 'densities' => 'densities', 'formats' => 'formats', 'lazy_loading' => 'lazyLoading'],
            searchColumns: ['name'],
            parentTable: 'tl_theme',
            parentArgument: 'theme_id',
            parentLabel: 'theme',
            parentListTool: 'theme_list',
            orderBy: [['pid', 'ASC'], ['name', 'ASC']],
            fieldSchema: [
                'name' => ['type' => 'string', 'description' => 'Name (required), shown in the image size selection.'],
                'width' => ['type' => 'integer'],
                'height' => ['type' => 'integer'],
                'resizeMode' => ['type' => 'string', 'enum' => self::RESIZE_MODES],
                'zoom' => ['type' => 'integer', 'description' => 'Zoom level 0-100.'],
                'densities' => ['type' => 'string', 'description' => 'Pixel densities or widths, e.g. "1x, 2x" or "200w, 400w".'],
                'sizes' => ['type' => 'string', 'description' => 'The sizes attribute, e.g. "(max-width: 600px) 100vw, 50vw".'],
                'lazyLoading' => ['type' => 'boolean'],
                'formats' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Additional formats, e.g. ["png:webp,png", "jpg:webp,jpg"].'],
                'imageQuality' => ['type' => 'integer'],
                'cssClass' => ['type' => 'string'],
                'skipIfDimensionsMatch' => ['type' => 'boolean'],
            ],
            counts: ['breakpoint_count' => ['table' => 'tl_image_size_item']],
            permission: ContaoCorePermissions::USER_CAN_ACCESS_IMAGE_SIZES,
            permissionLabel: 'image sizes (theme permission "Image sizes")',
        );
    }

    public static function imageSizeItem(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_image_size_item',
            label: 'image size breakpoint',
            module: self::MODULE,
            listTool: 'image_size_item_list',
            getTool: 'image_size_item_get',
            listColumns: ['media' => 'media', 'width' => 'width', 'height' => 'height', 'resize_mode' => 'resizeMode', 'densities' => 'densities', 'invisible' => 'invisible'],
            searchColumns: ['media'],
            parentTable: 'tl_image_size',
            parentArgument: 'image_size_id',
            parentLabel: 'image size',
            parentListTool: 'image_size_list',
            filters: ['invisible' => EntityFilter::boolean('invisible', 'Disabled breakpoints.')],
            orderBy: [['pid', 'ASC'], ['sorting', 'ASC']],
            fieldSchema: [
                'media' => ['type' => 'string', 'description' => 'Media query (required), e.g. "(max-width: 600px)".'],
                'width' => ['type' => 'integer'],
                'height' => ['type' => 'integer'],
                'resizeMode' => ['type' => 'string', 'enum' => self::RESIZE_MODES],
                'zoom' => ['type' => 'integer'],
                'densities' => ['type' => 'string'],
                'sizes' => ['type' => 'string'],
                'invisible' => ['type' => 'boolean'],
            ],
            sortable: true,
            permission: ContaoCorePermissions::USER_CAN_ACCESS_IMAGE_SIZES,
            permissionLabel: 'image sizes (theme permission "Image sizes")',
        );
    }
}
