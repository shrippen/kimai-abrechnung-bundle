<?php

namespace KimaiPlugin\AbrechnungBundle\Service;

use App\Configuration\SystemConfiguration;
use App\Plugin\PluginManager;

/**
 * What the update hint of the kit needs. The question for a newer version itself is asked by the
 * browser (kit.js), never by the server.
 */
final class UpdateCheck
{
    /** System > Settings, on until an admin turns it off. */
    public const SETTING = 'abrechnung.update_check';
    public const DEFAULT = true;

    private const PLUGIN = 'AbrechnungBundle';

    public function __construct(
        private readonly SystemConfiguration $configuration,
        private readonly PluginManager $pluginManager,
    ) {
    }

    public function isEnabled(): bool
    {
        return (bool) ($this->configuration->find(self::SETTING) ?? self::DEFAULT);
    }

    /**
     * The installed version, from composer.json.
     */
    public function version(): string
    {
        return (string) $this->pluginManager->getPlugin(self::PLUGIN)?->getMetadata()->getVersion();
    }
}
