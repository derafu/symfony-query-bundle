<?php

declare(strict_types=1);

/**
 * Derafu: Symfony Query Bundle - Integrates derafu/query with Symfony.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsQueryBundle\Fixture;

use ApiPlatform\Symfony\Bundle\ApiPlatformBundle;
use Derafu\QueryBundle\DerafuQueryBundle;
use Derafu\TranslationBundle\DerafuTranslationBundle;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

/**
 * A real Symfony application with Doctrine ORM and native translations.
 */
final class Kernel extends BaseKernel
{
    /** @param array<string, mixed> $queryConfig */
    public function __construct(private readonly string $project, private readonly array $queryConfig = [])
    {
        parent::__construct('test', true);
    }

    /**
     * {@inheritDoc}
     *
     * @return iterable<BundleInterface>
     */
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new DerafuTranslationBundle();
        yield new DerafuQueryBundle();
        if (class_exists(ApiPlatformBundle::class)) {
            yield new ApiPlatformBundle();
        }
    }

    /**
     * {@inheritDoc}
     */
    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(function (ContainerBuilder $container): void {
            $services = new YamlFileLoader($container, new FileLocator(dirname(__DIR__, 2) . '/fixtures/config'));
            $services->load('test-services.yaml');
            $framework = [
                'secret' => 'query-bundle-test-secret',
                'default_locale' => 'es',
                'translator' => ['fallbacks' => ['en']],
            ];
            if (class_exists(ApiPlatformBundle::class)) {
                $framework['serializer'] = ['enabled' => true];
                $framework['property_info'] = ['enabled' => true];
                $framework['property_access'] = ['enabled' => true];
                $framework['validation'] = ['enabled' => true];
                $framework['router'] = ['resource' => dirname(__DIR__, 2) . '/fixtures/routes.yaml'];
                $container->loadFromExtension('api_platform', [
                    'mapping' => ['paths' => [dirname(__DIR__, 2) . '/fixtures/api']],
                    'formats' => ['json' => ['application/json']],
                    'defaults' => ['pagination_enabled' => false],
                    'enable_swagger_ui' => false,
                    'enable_re_doc' => false,
                    'enable_docs' => false,
                    'enable_entrypoint' => false,
                ]);
                $services->load('api-platform-test-services.yaml');
            }
            $container->loadFromExtension('framework', $framework);
            $container->loadFromExtension('doctrine', [
                'dbal' => ['driver' => 'pdo_sqlite', 'memory' => true, 'logging' => false, 'profiling' => false],
                'orm' => ['use_schema_editor_api' => true, 'mappings' => ['QueryFixture' => [
                    'type' => 'attribute',
                    'dir' => __DIR__ . '/Entity',
                    'prefix' => 'Derafu\\TestsQueryBundle\\Fixture\\Entity',
                    'is_bundle' => false,
                ]]],
            ]);
            $container->loadFromExtension('derafu_query', $this->queryConfig);
            // Keep package services reachable so compilation cannot remove a
            // broken definition merely because a test did not request it yet.
            $container->addCompilerPass(new class () implements CompilerPassInterface {
                /**
                 * {@inheritDoc}
                 */
                public function process(ContainerBuilder $container): void
                {
                    foreach ($container->getDefinitions() as $id => $definition) {
                        if (str_starts_with($id, 'Derafu\\')) {
                            $definition->setPublic(true);
                        }
                    }
                    foreach ($container->getAliases() as $id => $alias) {
                        if (str_starts_with($id, 'Derafu\\')) {
                            $alias->setPublic(true);
                        }
                    }
                }
            });
        });
    }

    /**
     * {@inheritDoc}
     */
    public function getProjectDir(): string
    {
        return $this->project;
    }

    /**
     * {@inheritDoc}
     */
    public function getCacheDir(): string
    {
        return $this->project . '/var/cache';
    }

    /**
     * {@inheritDoc}
     */
    public function getLogDir(): string
    {
        return $this->project . '/var/log';
    }
}
