<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Creates or updates the language of a message (one record per message and
 * language), so the model does not need to look up language IDs first.
 */
final class NcLanguageUpsertTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'nc_language_upsert';
    }

    public function getDescription(): string
    {
        return 'Sets the texts of a message for one language (tl_nc_language): recipients, sender, CC/BCC, Reply-To, subject, text/HTML body and attachments. Creates the language if the message does not have it yet, otherwise changes only the passed fields. Tokens such as ##form_email## are listed by nc_tokens_list. Nothing is sent.';
    }

    public function getInputSchema(): array
    {
        $schema = parent::getInputSchema();

        $schema['properties'] = [
            'message_id' => $schema['properties']['message_id'],
            'language' => ['type' => 'string', 'description' => 'Language code, e.g. "de" or "en".'],
            ...array_diff_key($schema['properties'], ['message_id' => true]),
        ];

        $schema['required'] = ['message_id', 'language', 'fields'];

        return $schema;
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('Set message language', false, false, true);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $messageId = (int) $this->fetchParent((int) ($arguments['message_id'] ?? 0))['id'];
        $language = trim((string) ($arguments['language'] ?? ''));

        if ('' === $language) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Pass the language code in "language", e.g. "de".');
        }

        $fields = WriteSchema::fieldsArgument($arguments);

        if (isset($fields['language']) && $fields['language'] !== $language) {
            throw new ToolException(ErrorCode::ValidationFailed, 'The language is set by the "language" argument, not as a field.', 'To rename a language, create the new one and delete the old one in the back end.');
        }

        unset($fields['language']);

        (new GatewayPalette($this->services->connection))->forMessage('tl_nc_language', $messageId);

        $existing = $this->services->connection->fetchOne('SELECT id FROM tl_nc_language WHERE pid = ? AND language = ?', [$messageId, $language]);
        $dryRun = (bool) ($arguments['dry_run'] ?? false);

        $result = false === $existing
            ? $this->services->writer->create('tl_nc_language', ['pid' => $messageId], ['language' => $language, ...$fields], $context, $dryRun)
            : $this->services->writer->update('tl_nc_language', (int) $existing, $fields, $context, $dryRun);

        return WriteSchema::response($result);
    }

    protected function createDefinition(): EntityDefinition
    {
        return NotificationEntities::language();
    }
}
