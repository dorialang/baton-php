<?php

declare(strict_types=1);

namespace Doria\Baton\Commands;

use Doria\Baton\Audit\UnsafeAudit;
use Doria\Baton\Audit\UnsafeReportRenderer;
use Doria\Baton\Diagnostics\BatonError;
use Doria\Baton\Manifest\Manifest;
use Doria\Baton\Manifest\PackageTarget;
use Doria\Baton\Manifest\Schema2Manifest;
use Doria\Baton\Manifest\SelectedPackageTarget;
use Doria\Baton\Manifest\TargetSelector;
use Doria\Baton\Workspace\WorkspaceContext;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'audit', description: 'List the unsafe code of the project and its dependencies')]
final class AuditCommand extends BatonCommand
{
    private const SUBJECT = 'unsafe';

    protected function configure(): void
    {
        $this->addArgument('subject', InputArgument::OPTIONAL, 'What to list: `unsafe`');
        TargetOptions::configure($this);
        CompilerOptions::configure($this);
        DependencyOptions::configureOffline($this);
        WorkspaceOptions::configure($this, true);
    }

    protected function handle(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getArgument('subject') !== self::SUBJECT) {
            throw new BatonError(
                'B0430',
                'Audit Subject Is Missing Or Unknown',
                '`baton audit` lists unsafe code when its argument is `unsafe`.',
                ['List the unsafe code of this project and its dependencies:'],
                ['baton audit unsafe'],
            );
        }
        $selection = WorkspaceOptions::select($input, true, 'audit');
        [$binary, $library] = TargetOptions::read($input);
        if ($selection->aggregate && ($binary !== null || $library)) {
            throw new BatonError(
                'B0398',
                'Workspace Target Selection Is Invalid',
                '`audit unsafe --workspace` covers every declared member target; do not combine it with a target selector.',
            );
        }
        // Without a selector the audit covers every target, so none is ambiguous.
        $selected = $binary !== null || $library
            ? (new TargetSelector())->select(
                $selection->manifest ?? throw new \LogicException('A package audit requires one selected package.'),
                $binary,
                $library,
                'audit',
            )
            : null;
        $audit = new UnsafeAudit(
            CompilerOptions::locate($input),
            DependencyOptions::network($input),
            $output,
        );
        if ($selection->aggregate) {
            foreach ($selection->workspace?->sortedMembers() ?? [] as $member) {
                $this->addTargets($audit, $member->root, $member->manifest, null, $selection->workspace);
            }
        } elseif ($selection->manifest instanceof Manifest) {
            $audit->addSingleSource($selection->projectRoot, $selection->manifest);
        } elseif ($selection->manifest instanceof Schema2Manifest) {
            $this->addTargets($audit, $selection->projectRoot, $selection->manifest, $selected, $selection->workspace);
        }
        (new UnsafeReportRenderer())->render($audit->report(), $output);

        return self::SUCCESS;
    }

    /** Audits the selected target, or every target when none is selected. */
    private function addTargets(
        UnsafeAudit $audit,
        string $root,
        Schema2Manifest $manifest,
        ?SelectedPackageTarget $selected,
        ?WorkspaceContext $workspace,
    ): void {
        $targets = $selected === null
            ? array_map(
                static fn (PackageTarget $target): SelectedPackageTarget => new SelectedPackageTarget($target),
                $manifest->targets->all(),
            )
            : [$selected];
        foreach ($targets as $target) {
            $audit->addTarget($root, $manifest, $target, $workspace);
        }
    }
}
