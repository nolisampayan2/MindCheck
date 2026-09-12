<?php
declare(strict_types=1);

const MINDCHECK_PRIVATE_CONFIG_FILE = '/home/uploads/mindcheck-private/config.php';

function mindcheckConfigValue(string $name): string|false
{
    if (preg_match('/\AMINDCHECK_[A-Z0-9_]+\z/D', $name) !== 1) {
        return false;
    }

    $environmentValue = getenv($name);
    if (is_string($environmentValue)) {
        return $environmentValue;
    }

    static $privateConfigurationLoaded = false;
    static $privateConfiguration = [];

    if (!$privateConfigurationLoaded) {
        $privateConfigurationLoaded = true;

        $privateConfigurationFiles = [
            MINDCHECK_PRIVATE_CONFIG_FILE,
            dirname(__DIR__) . '/private-config/config.php',
        ];

        foreach ($privateConfigurationFiles as $privateConfigurationFile) {
            if (!file_exists($privateConfigurationFile)) {
                continue;
            }

            if (!is_file($privateConfigurationFile) || !is_readable($privateConfigurationFile)) {
                break;
            }

            try {
                $loadedConfiguration = require $privateConfigurationFile;
                if (!is_array($loadedConfiguration)) {
                    break;
                }

                $privateConfiguration = $loadedConfiguration;
            } catch (Throwable) {
                $privateConfiguration = [];
            }

            break;
        }
    }

    if (!array_key_exists($name, $privateConfiguration)) {
        return false;
    }

    $privateValue = $privateConfiguration[$name];

    return is_string($privateValue) ? $privateValue : false;
}
