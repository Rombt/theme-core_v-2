<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Artifacts\Templates;

use InvalidArgumentException;
use Rombt\ThemeCore\Resources\ComponentResourcePathResolver;

final class ClassicTemplatePathResolver
{
    /**
     * @var array<string, string>
     */
    private const TYPE_DIRECTORIES = [
        'layout' => 'template-parts/layout',
        'post' => 'template-parts/post',
        'page' => 'template-parts/page',
        'product' => 'template-parts/product',
        'navigation' => 'template-parts/navigation',
        'form' => 'template-parts/forms',
        'common' => 'template-parts/common',
    ];

    /**
     * @var array<string, string>
     */
    private const SPECIAL_DESTINATIONS = [
        'header' => 'header.php',
        'footer' => 'footer.php',
        'sidebar' => 'sidebar.php',
    ];

    public function templateDestination(
        string $identity,
        ?string $pageTemplateDestination = null,
        ?string $rendering = null,
    ): string {
        if ($pageTemplateDestination !== null) {
            return $this->pageTemplateDestination($pageTemplateDestination);
        }

        if ($rendering !== null) {
            return self::SPECIAL_DESTINATIONS[$rendering]
                ?? sprintf('%s.php', $identity);
        }

        return self::SPECIAL_DESTINATIONS[$identity]
            ?? sprintf('%s.php', $identity);
    }

    public function pageTemplateDestination(string $destination): string
    {
        if (
            preg_match(
                '~\\Apage-templates/(?:[a-zA-Z0-9][a-zA-Z0-9._-]*/)*[a-zA-Z0-9][a-zA-Z0-9._-]*\\.php\\z~',
                $destination,
            ) !== 1
        ) {
            throw new InvalidArgumentException(
                'Classic Page Template destination must be a relative PHP path below page-templates/.',
            );
        }

        return $destination;
    }

    public function templatePartDestination(
        string $type,
        string $resourceId,
    ): string {
        ComponentResourcePathResolver::validateResourceId($resourceId);

        return sprintf(
            '%s/%s',
            $this->directory($type),
            $this->filename($resourceId),
        );
    }

    public function templatePartSlug(
        string $type,
        string $resourceId,
    ): string {
        return $this->templatePartSlugFromDestination(
            $this->templatePartDestination($type, $resourceId),
        );
    }

    public function templatePartDestinationFromConfiguration(
        string $type,
        string $resourceId,
        ?string $destination,
    ): string {
        return $destination !== null
            ? $this->validateTemplatePartDestination($destination)
            : $this->templatePartDestination($type, $resourceId);
    }

    /**
     * @param list<string> $instancePath
     */
    public function templatePartInstanceDestination(
        string $type,
        string $templateIdentity,
        array $instancePath,
    ): string {
        $identity = $templateIdentity . "\0" . implode("\0", $instancePath);
        $filename = substr(hash('sha256', $identity), 0, 20) . '.php';

        return sprintf('%s/instances/%s', $this->directory($type), $filename);
    }

    public function templatePartSlugFromDestination(
        string $destination,
    ): string {
        $destination = $this->validateTemplatePartDestination($destination);

        return substr($destination, 0, -4);
    }

    public function validateTemplatePartDestination(
        string $destination,
    ): string {
        if (
            preg_match(
                '~\\A(?:[a-zA-Z0-9][a-zA-Z0-9._-]*/)*[a-zA-Z0-9][a-zA-Z0-9._-]*\\.php\\z~',
                $destination,
            ) !== 1
        ) {
            throw new InvalidArgumentException(
                'Classic template-part destination must be a relative PHP path inside the generated theme.',
            );
        }

        return $destination;
    }

    public function specialRenderingDestination(string $rendering): string
    {
        return match ($rendering) {
            'search-form' => 'searchform.php',
            'comments' => 'comments.php',
            default => throw new InvalidArgumentException(
                sprintf('Rendering "%s" does not have a special Classic destination.', $rendering),
            ),
        };
    }

    public function directory(string $type): string
    {
        if (!isset(self::TYPE_DIRECTORIES[$type])) {
            throw new InvalidArgumentException(
                sprintf(
                    'Unknown Classic template-part type "%s".',
                    $type,
                ),
            );
        }

        return self::TYPE_DIRECTORIES[$type];
    }

    private function filename(string $resourceId): string
    {
        return $this->filenameWithoutExtension($resourceId) . '.php';
    }

    private function filenameWithoutExtension(
        string $resourceId,
    ): string {
        return str_replace('_', '-', $resourceId);
    }
}
