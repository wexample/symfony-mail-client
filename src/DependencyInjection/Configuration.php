<?php

namespace Wexample\SymfonyMailClient\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('wexample_symfony_mail_client');

        $treeBuilder->getRootNode()
            ->children()
                ->scalarNode('credential_type')
                    ->info('The symfony-wallet type of the credentials a mailbox is read with: its parameters `username`, `password`, `imap_host`, `imap_encryption`, `imap_port`.')
                    ->defaultValue('mailbox')
                ->end()
            ->end();

        return $treeBuilder;
    }
}
