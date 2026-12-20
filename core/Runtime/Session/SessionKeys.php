<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Runtime\Session;

final class SessionKeys
{
    public const PACKAGE_ID = 'theme.package_id';
    public const SELECTED_PACKAGE = 'theme.selected_package';
    public const LOADED_PACKAGE = 'theme.loaded_package';
    public const VALIDATED_PACKAGE = 'theme.validated_package';
    public const CONTENT_CONFIGURATION_PACKAGE = 'content.configuration_package';
    public const PROVISIONING_CONFIGURATION_PACKAGE = 'provisioning.configuration_package';
    public const CONTENT_PAGES_THEME_CONCEPT = 'content.pages_theme_concept';
    public const CONTENT_PLATFORM_MAPPINGS_THEME_CONCEPT = 'content.platform_mappings_theme_concept';
    public const THEME_COMPONENTS = 'theme.components';
    public const THEME_IR = 'theme.ir';
    public const THEME_BUILD_PATHS = 'theme.build_paths';
}
