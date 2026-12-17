<?php

declare(strict_types=1);

namespace K2gl\ComposerLicenseGate;

use Composer\Composer;
use Composer\DependencyResolver\Operation\InstallOperation;
use Composer\DependencyResolver\Operation\UpdateOperation;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\Installer\PackageEvent;
use Composer\Installer\PackageEvents;
use Composer\IO\IOInterface;
use Composer\Package\CompletePackageInterface;
use Composer\Package\PackageInterface;
use Composer\Plugin\PluginInterface;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use K2gl\ComposerLicenseGate\Exception\LicenseViolationException;

/**
 * Checks each package's declared license against the policy as Composer installs
 * or updates it, then checks the remaining packages before the command ends.
 * Under `enforce` mode, a violation fails the command.
 *
 * Configure via `extra.k2gl-license-gate` (see {@see Policy}).
 */
final class Plugin implements PluginInterface, EventSubscriberInterface
{
    private IOInterface $io;

    private Policy $policy;

    private LicenseChecker $checker;

    /** @var array<string, true> */
    private array $checked = [];

    public function activate(Composer $composer, IOInterface $io): void
    {
        $this->io = $io;
        $this->policy = Policy::fromExtra($composer->getPackage()->getExtra());
        $this->checker = new LicenseChecker($this->policy);
        $this->checked = [];
    }

    public function deactivate(Composer $composer, IOInterface $io): void {}

    public function uninstall(Composer $composer, IOInterface $io): void {}

    /** @return array<string, string> */
    public static function getSubscribedEvents(): array
    {
        return [
            PackageEvents::POST_PACKAGE_INSTALL => 'onPackage',
            PackageEvents::POST_PACKAGE_UPDATE => 'onPackage',
            ScriptEvents::POST_INSTALL_CMD => 'checkInstalledPackages',
            ScriptEvents::POST_UPDATE_CMD => 'checkInstalledPackages',
        ];
    }

    public function onPackage(PackageEvent $event): void
    {
        if ($this->policy->isOff()) {
            return;
        }
        $operation = $event->getOperation();
        $package = match (true) {
            $operation instanceof InstallOperation => $operation->getPackage(),
            $operation instanceof UpdateOperation => $operation->getTargetPackage(),
            default => null,
        };

        if ($package !== null) {
            $this->checkPackage($package);
        }
    }

    public function checkInstalledPackages(Event $event): void
    {
        if ($this->policy->isOff()) {
            return;
        }

        $repository = $event->getComposer()->getRepositoryManager()->getLocalRepository();

        foreach ($repository->getCanonicalPackages() as $package) {
            if (! isset($this->checked[$package->getName()])) {
                $this->checkPackage($package);
            }
        }

        $this->checked = [];
    }

    private function checkPackage(PackageInterface $package): void
    {
        $name = $package->getName();
        // getLicense() lives on CompletePackageInterface, not the base PackageInterface.
        $licenses = $package instanceof CompletePackageInterface ? array_values($package->getLicense()) : [];
        $this->report($name, $this->checker->check($name, $licenses));
        $this->checked[$name] = true;
    }

    private function report(string $package, LicenseResult $result): void
    {
        if (! $result->isViolation()) {
            if ($result->message !== '') {
                $this->io->write(sprintf('  <info>✓ license</info> %s (%s)', $package, $result->message), true, IOInterface::VERBOSE);
            }

            return;
        }
        $message = sprintf('%s — %s', $package, $result->message);

        if ($this->policy->isEnforcing()) {
            throw new LicenseViolationException($message);
        }
        $this->io->writeError(sprintf('  <warning>! license policy: %s</warning>', $message));
    }
}
