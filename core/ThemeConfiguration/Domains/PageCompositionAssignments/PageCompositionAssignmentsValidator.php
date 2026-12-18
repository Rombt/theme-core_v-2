<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments;

use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\DomainValidatorInterface;

final readonly class PageCompositionAssignmentsValidator implements DomainValidatorInterface
{
    public function validate(ConfigurationDomain $domain): void
    {
        if (!$domain->configuration() instanceof PageCompositionAssignmentsConfiguration) {
            throw new \RuntimeException(
                'Invalid Page Composition Assignments configuration.',
            );
        }

        foreach ($domain->configuration()->assignments() as $objectId => $composition) {
            if (
                preg_match('/\A[a-z][a-z0-9_-]*\z/', $objectId) !== 1
                || trim($composition) === ''
            ) {
                throw new \InvalidArgumentException(
                    sprintf('Invalid assignment "%s".', $objectId),
                );
            }
        }
    }
}