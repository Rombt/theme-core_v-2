<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\ContentCompositionMappings;

use Rombt\ThemeCore\ThemeConfiguration\Contracts\DomainRegistryInterface;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\DomainRegistration;
use Rombt\ThemeCore\ThemeConfiguration\DomainRegistry;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments\PageCompositionAssignmentsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments\PageCompositionAssignmentsValidator;

final readonly class ContentCompositionDomainRegistryFactory
{
    public function extend(DomainRegistryInterface $base): DomainRegistry
    {
        $registrations = $base->all();

        $additional = [
            'page-composition-assignments' => new DomainRegistration(
                new DomainId('page-composition-assignments'),
                PageCompositionAssignmentsConfiguration::class,
                new PageCompositionAssignmentsValidator(),
            ),
            'content-composition-mappings' => new DomainRegistration(
                new DomainId('content-composition-mappings'),
                ContentCompositionMappingsConfiguration::class,
                new ContentCompositionMappingsValidator(),
            ),
        ];

        foreach ($additional as $id => $registration) {
            if (isset($registrations[$id])) {
                throw new \InvalidArgumentException(
                    sprintf('Domain "%s" is already registered.', $id),
                );
            }

            $registrations[$id] = $registration;
        }

        return new DomainRegistry($registrations);
    }
}