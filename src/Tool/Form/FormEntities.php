<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Form;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;

/**
 * Forms (tl_form) and form fields (tl_form_field) of the form generator.
 */
final class FormEntities
{
    public const FIELD_TYPES = ['text', 'textarea', 'select', 'radio', 'checkbox', 'password', 'upload', 'range', 'hidden', 'captcha', 'submit', 'explanation', 'html', 'fieldsetStart', 'fieldsetStop'];

    public static function form(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_form',
            label: 'form',
            module: 'form',
            listTool: 'form_list',
            getTool: 'form_get',
            listColumns: ['title' => 'title', 'alias' => 'alias', 'jump_to' => 'jumpTo', 'send_via_email' => 'sendViaEmail', 'store_values' => 'storeValues'],
            searchColumns: ['title', 'alias'],
            filters: [
                'sendViaEmail' => EntityFilter::boolean('sendViaEmail', 'Only forms that send an e-mail.'),
                'storeValues' => EntityFilter::boolean('storeValues', 'Only forms that store the data in a table.'),
            ],
            orderBy: [['title', 'ASC']],
            fieldSchema: [
                'title' => ['type' => 'string', 'description' => 'Form title (required).'],
                'alias' => ['type' => 'string', 'description' => 'Generated from the title if empty.'],
                'jumpTo' => ['type' => 'integer', 'description' => 'ID of the page to redirect to after submitting.'],
                'confirmation' => ['type' => 'string', 'description' => 'Confirmation message shown after submitting (if no jumpTo).'],
                'sendViaEmail' => ['type' => 'boolean', 'description' => 'Send the data by e-mail (Contao core e-mail; with the Notification Center use nc_notification instead).'],
                'recipient' => ['type' => 'string', 'description' => 'Recipient address(es), comma separated (needs sendViaEmail).'],
                'subject' => ['type' => 'string'],
                'format' => ['type' => 'string', 'enum' => ['raw', 'xml', 'csv', 'csv_excel', 'email']],
                'storeValues' => ['type' => 'boolean', 'description' => 'Store the data in a database table (targetTable).'],
                'targetTable' => ['type' => 'string'],
                'nc_notification' => ['type' => 'integer', 'description' => 'ID of the Notification Center notification (only with terminal42/notification_center).'],
                'ajax' => ['type' => 'boolean'],
                'allowTags' => ['type' => 'boolean'],
                'method' => ['type' => 'string', 'enum' => ['POST', 'GET']],
                'novalidate' => ['type' => 'boolean'],
                'formID' => ['type' => 'string'],
            ],
            counts: ['field_count' => ['table' => 'tl_form_field']],
        );
    }

    public static function field(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_form_field',
            label: 'form field',
            module: 'form',
            listTool: 'form_field_list',
            getTool: 'form_field_get',
            listColumns: ['type' => 'type', 'name' => 'name', 'label' => 'label', 'mandatory' => 'mandatory', 'rgxp' => 'rgxp', 'invisible' => 'invisible'],
            searchColumns: ['name', 'label'],
            parentTable: 'tl_form',
            parentArgument: 'form_id',
            parentLabel: 'form',
            parentListTool: 'form_list',
            filters: [
                'type' => EntityFilter::equals('type', ['type' => 'string', 'enum' => self::FIELD_TYPES]),
                'mandatory' => EntityFilter::boolean('mandatory'),
                'invisible' => EntityFilter::boolean('invisible', 'Hidden fields.'),
            ],
            orderBy: [['pid', 'ASC'], ['sorting', 'ASC']],
            fieldSchema: [
                'type' => ['type' => 'string', 'description' => 'Field type (required; may be limited by the user\'s permissions), e.g. '.implode(', ', self::FIELD_TYPES).'.'],
                'name' => ['type' => 'string', 'description' => 'Field name, used as key of the submitted data and in tokens (form_<name>).'],
                'label' => ['type' => 'string'],
                'mandatory' => ['type' => 'boolean'],
                'rgxp' => ['type' => 'string', 'enum' => ['', 'digit', 'alpha', 'alnum', 'extnd', 'date', 'time', 'datim', 'phone', 'email', 'url', 'httpurl', 'custom'], 'description' => 'Input validation for text fields.'],
                'placeholder' => ['type' => 'string'],
                'options' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => ['value' => ['type' => 'string'], 'label' => ['type' => 'string'], 'default' => ['type' => 'boolean'], 'group' => ['type' => 'boolean']],
                    ],
                    'description' => 'Options of select, radio and checkbox fields.',
                ],
                'multiple' => ['type' => 'boolean'],
                'text' => ['type' => 'string', 'description' => 'Text of an explanation field (HTML).'],
                'html' => ['type' => 'string', 'description' => 'HTML code of an html field.'],
                'value' => ['type' => 'string', 'description' => 'Default value.'],
                'slabel' => ['type' => 'string', 'description' => 'Button label of a submit field.'],
                'minlength' => ['type' => 'integer'],
                'maxlength' => ['type' => 'integer'],
                'class' => ['type' => 'string'],
                'invisible' => ['type' => 'boolean'],
            ],
            sortable: true,
        );
    }
}
