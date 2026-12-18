<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Runtime\Stages;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\ContentData\Platform\Contracts\ContentDataPlatformProviderInterface;
use Rombt\ThemeCore\ContentData\ThemeIR\ContentPlatformMappingsThemeConcept;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticContext;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\Runtime\Context\ExecutionContext;
use Rombt\ThemeCore\Runtime\Contracts\StageInterface;
use Rombt\ThemeCore\Runtime\Result\StageResult;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;
use Rombt\ThemeCore\ThemeComponents\ComponentId;
use Rombt\ThemeCore\ThemeComponents\ThemeComponentCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionsComponent;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments\PageCompositionAssignmentsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PlatformExtensions\PlatformExtensionsConfiguration;
use Throwable;
final readonly class ValidateContentPlatformMappingsStage implements StageInterface
{
    public function __construct(private ContentDataPlatformProviderInterface $provider) {}
    public function execute(ExecutionContext $context, Application $app): StageResult
    {
        try {
            $themePackage=$context->session()->package();
            $assignmentId=new DomainId('page-composition-assignments');
            if(!$themePackage->domains()->has($assignmentId)) return new StageResult(success:true);
            $contentPackage=$context->session()->getResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE);
            if(!$contentPackage instanceof ContentConfigurationPackage) throw new \RuntimeException('Page Composition Assignments are configured, but the Content Configuration Package is unavailable for platform mapping.');
            $modelId=new DomainId('content-model'); $extensionsId=new DomainId('platform-extensions');
            if(!$contentPackage->domains()->has($modelId)) throw new \RuntimeException('Content Configuration Package is missing the "content-model" domain.');
            if(!$contentPackage->domains()->has($extensionsId)) throw new \RuntimeException('Content Configuration Package is missing the "platform-extensions" domain required for platform mapping.');
            $model=$contentPackage->domains()->get($modelId)->configuration();
            $extensions=$contentPackage->domains()->get($extensionsId)->configuration();
            if(!$model instanceof ContentModelConfiguration || !$extensions instanceof PlatformExtensionsConfiguration) throw new \RuntimeException('Content Model or Platform Extensions domain has an invalid configuration type.');
            $diagnostics=$app->getContext()->get(ApplicationContextKeys::DIAGNOSTICS);
            if(!$diagnostics instanceof DiagnosticsService) throw new \RuntimeException('Diagnostics service is unavailable.');
            $validation=$this->provider->validateMappings($model,$extensions);
            foreach($validation->errors() as $error) $diagnostics->collector()->record($error);
            if(!$validation->isValid()) throw new \RuntimeException(sprintf('Content platform mappings are invalid (%d diagnostic error(s)).',count($validation->errors())));
            $assignments=$themePackage->domains()->get($assignmentId)->configuration();
            if(!$assignments instanceof PageCompositionAssignmentsConfiguration) throw new \RuntimeException('Page Composition Assignments domain has an invalid configuration type.');
            $components=$context->session()->getResource(SessionKeys::THEME_COMPONENTS);
            if(!$components instanceof ThemeComponentCollection) throw new \RuntimeException('Theme Components are unavailable for platform mapping.');
            $compositionsComponent=$components->find(new ComponentId('compositions'))?->component();
            if(!$compositionsComponent instanceof CompositionsComponent) throw new \RuntimeException('Compositions component is unavailable for platform mapping.');
            $templateIdentifiers=[]; $objectIds=array_keys($assignments->assignments()); sort($objectIds,SORT_STRING);
            foreach($objectIds as $objectId) {
                if(!$contentPackage->contentObjects()->has($objectId)) throw new \RuntimeException(sprintf('Assigned Content Object "%s" was not found in Content Configuration Package "%s".',$objectId,$contentPackage->id()->value()));
                $object=$contentPackage->contentObjects()->get($objectId);
                if($object->contentType()!=='page') throw new \RuntimeException(sprintf('WordPress Page platform mapping does not support Content Type "%s" for object "%s".',$object->contentType(),$objectId));
                $compositionId=$assignments->assignments()[$objectId];
                $composition=$compositionsComponent->compositions()->find($compositionId);
                if($composition===null) throw new \RuntimeException(sprintf('Composition "%s" assigned to Content Object "%s" was not found.',$compositionId,$objectId));
                $templateIdentifiers[$objectId]=$this->provider->resolveCompositionTemplate($composition);
            }
            $context->session()->setResource(SessionKeys::CONTENT_PLATFORM_MAPPINGS_THEME_CONCEPT,new ContentPlatformMappingsThemeConcept($templateIdentifiers));
            return new StageResult(success:true);
        } catch(Throwable $exception) {
            if($app->hasContext()) {
                $diagnostics=$app->getContext()->get(ApplicationContextKeys::DIAGNOSTICS);
                if($diagnostics instanceof DiagnosticsService) $diagnostics->create(DiagnosticLevel::ERROR,$exception->getMessage(),new DiagnosticContext(['stage'=>'content_platform_mapping']),['exception'=>$exception::class]);
            }
            return new StageResult(success:false,error:$exception);
        }
    }
}
