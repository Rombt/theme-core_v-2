<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Artifacts\StaticResources;

use Rombt\ThemeCore\Artifacts\Artifact;
use Rombt\ThemeCore\Artifacts\ArtifactId;
use Rombt\ThemeCore\Artifacts\ArtifactType;
use Rombt\ThemeCore\Artifacts\Contracts\ArtifactCollectionInterface;
use Rombt\ThemeCore\Artifacts\Contracts\ArtifactGeneratorInterface;
use Rombt\ThemeCore\ThemeIR\Domains\StaticResources\StaticResourcesIr;
use Rombt\ThemeCore\ThemeIR\ThemeIR;

final readonly class StaticResourceArtifactGenerator implements ArtifactGeneratorInterface
{
    public function __construct(
        private StaticResourceReader $reader,
    ) {
    }

    public function source(): string
    {
        return ThemeIR::class;
    }

    public function generate(
        object $source,
        ArtifactCollectionInterface $artifacts,
    ): void {
        if (!$source instanceof ThemeIR) {
            return;
        }

        $ir = $source->concept(StaticResourcesIr::class);

        if (!$ir instanceof StaticResourcesIr) {
            return;
        }

        foreach ($ir->resources() as $resource) {
            foreach ($resource->files() as $file) {
                $artifacts->add(
                    new Artifact(
                        id: new ArtifactId(
                            sprintf(
                                'static-resource:%s:%s:%s',
                                $resource->id(),
                                $file->source(),
                                $file->destination(),
                            ),
                        ),
                        type: ArtifactType::FILE,
                        destination: $file->destination(),
                        content: $this->reader->read($resource, $file),
                        metadata: [
                            'architecture' => 'shared',
                            'resource' => $resource->id(),
                            'source' => $file->source(),
                            'role' => 'static-resource',
                        ],
                    ),
                );
            }
        }
    }
}
