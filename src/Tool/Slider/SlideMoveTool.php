<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Entity\AbstractEntityTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

final class SlideMoveTool extends AbstractEntityTool
{
    public function getName(): string
    {
        return 'slide_move';
    }

    public function getDescription(): string
    {
        return 'Moves a slide to another position and/or another slider of type "content".';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => $this->idProperty(),
                'slider_id' => [...$this->parentProperty(), 'description' => 'New slider; omit to only change the position.'],
                'position' => WriteSchema::position('slides of the slider'),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('Move slide', false, false, false);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $row = $this->fetchReadable((int) ($arguments['id'] ?? 0));
        $core = [];

        if (isset($arguments['slider_id'])) {
            $slider = $this->fetchParent((int) $arguments['slider_id']);

            if ('content' !== $slider['type']) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Slider %d shows only its own pictures, slides would never appear.', (int) $slider['id']), 'Choose a slider of type "content".');
            }

            $core['pid'] = (int) $slider['id'];
        }

        return WriteSchema::response($this->services->writer->move(SliderEntities::SLIDE, (int) $row['id'], $core, $context, (bool) ($arguments['dry_run'] ?? false), WriteSchema::positionArgument($arguments)));
    }

    protected function createDefinition(): EntityDefinition
    {
        return SliderEntities::slide();
    }
}
