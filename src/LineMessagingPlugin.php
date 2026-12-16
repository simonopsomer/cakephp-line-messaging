<?php
declare(strict_types=1);

namespace LineMessaging;

use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Core\PluginApplicationInterface;
use Cake\Utility\Hash;
use LineMessaging\Client\LineApiClient;
use LineMessaging\Client\LineClientInterface;

/**
 * LineMessaging plugin: load it in `Application::bootstrap()` with `$this->addPlugin('LineMessaging');`
 */
class LineMessagingPlugin extends BasePlugin
{
    protected bool $middlewareEnabled = false;

    protected bool $routesEnabled = false;

    /**
     * Merge default configuration under whatever the app already defined: the app always wins.
     */
    public function bootstrap(PluginApplicationInterface $app): void
    {
        parent::bootstrap($app);

        $defaults = require $this->getConfigPath() . 'line_flex.php';
        Configure::write('LineMessaging', Hash::merge($defaults['LineMessaging'], (array)Configure::read('LineMessaging')));
    }

    /**
     * Make the LINE client injectable into controllers, commands and tasks.
     */
    public function services(ContainerInterface $container): void
    {
        $container->addShared(LineApiClient::class, static fn (): LineApiClient => LineApiClient::fromConfig());
        $container->addShared(LineClientInterface::class, static fn (): LineApiClient => LineApiClient::fromConfig());
    }
}
