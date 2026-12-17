<?php

declare(strict_types=1);

namespace K2gl\ComposerLicenseGate\Tests;

use Composer\Composer;
use Composer\Config;
use Composer\DependencyResolver\Operation\InstallOperation;
use Composer\Installer\PackageEvent;
use Composer\Installer\PackageEvents;
use Composer\IO\BufferIO;
use Composer\Package\CompletePackage;
use Composer\Package\RootPackage;
use Composer\Repository\InstalledArrayRepository;
use Composer\Repository\RepositoryManager;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use Composer\Util\HttpDownloader;
use K2gl\ComposerLicenseGate\Exception\LicenseViolationException;
use K2gl\ComposerLicenseGate\LicenseChecker;
use K2gl\ComposerLicenseGate\LicenseResult;
use K2gl\ComposerLicenseGate\Plugin;
use K2gl\ComposerLicenseGate\Policy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

use function K2gl\PHPUnitFluentAssertions\fact;

#[CoversClass(Plugin::class)]
#[CoversClass(Policy::class)]
#[CoversClass(LicenseChecker::class)]
#[CoversClass(LicenseResult::class)]
final class PluginTest extends TestCase
{
    #[TestWith([ScriptEvents::POST_INSTALL_CMD])]
    #[TestWith([ScriptEvents::POST_UPDATE_CMD])]
    public function testRejectsAnAlreadyInstalledPackage(string $event): void
    {
        [$plugin, $composer, , , $io] = $this->withInstalledPackage('enforce');
        $handler = Plugin::getSubscribedEvents()[$event];

        fact(static fn () => $plugin->$handler(new Event($event, $composer, $io)))->throws(LicenseViolationException::class);
    }

    public function testReportsAChangedPackageOnce(): void
    {
        [$plugin, $composer, $repository, $package, $io] = $this->withInstalledPackage('warn');
        $operation = new InstallOperation($package);

        $plugin->onPackage(new PackageEvent(PackageEvents::POST_PACKAGE_INSTALL, $composer, $io, true, $repository, [$operation], $operation));
        $plugin->checkInstalledPackages(new Event(ScriptEvents::POST_INSTALL_CMD, $composer, $io));

        fact(substr_count($io->getOutput(), 'example/widget'))->is(1);
    }

    /** @return array{Plugin, Composer, InstalledArrayRepository, CompletePackage, BufferIO} */
    private function withInstalledPackage(string $mode): array
    {
        $root = new RootPackage('example/project', '1.0.0.0', '1.0.0');
        $root->setExtra(['k2gl-license-gate' => ['mode' => $mode, 'deny' => ['MIT']]]);
        $package = new CompletePackage('example/widget', '1.0.0.0', '1.0.0');
        $package->setLicense(['MIT']);

        $io = new BufferIO;
        $config = new Config;
        $repository = new InstalledArrayRepository([$package]);
        $manager = new RepositoryManager($io, $config, new HttpDownloader($io, $config));
        $manager->setLocalRepository($repository);

        $composer = new Composer;
        $composer->setPackage($root);
        $composer->setConfig($config);
        $composer->setRepositoryManager($manager);

        $plugin = new Plugin;
        $plugin->activate($composer, $io);

        return [$plugin, $composer, $repository, $package, $io];
    }
}
