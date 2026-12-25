<?php

namespace Wexample\SymfonyMailClient\Service;

use Doctrine\ORM\EntityManagerInterface;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyMailClient\Entity\MailFilter;
use Wexample\SymfonyMailClient\Entity\MailLabel;
use Wexample\SymfonyMailClient\Entity\MailRule;
use Wexample\SymfonyMailClient\Helper\MailFolderLabelHelper;
use Wexample\SymfonyMailClient\Repository\MailFilterRepository;
use Wexample\SymfonyMailClient\Repository\MailLabelRepository;
use Wexample\SymfonyMailClient\Repository\MailRuleRepository;

/**
 * An owner's rules made from the filters imported from elsewhere: one rule
 * per thing done — a label, marking read, the trash —, every account at
 * once, the conditions of the filters doing it gathered without repeats. A
 * filter asking all of several conditions cannot join a rule asking any: it
 * stays a rule of its own. A filter doing nothing kept here — junk scores —
 * is left out, and so is a condition left empty. Built again, the rules made from filters are replaced; those
 * written here stay.
 */
final readonly class MailRuleBuilderService
{
    public const string NAME_TRASH = 'Corbeille';
    public const string NAME_READ = 'Marquer lu';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MailFilterRepository $filterRepository,
        private MailLabelRepository $labelRepository,
        private MailRuleRepository $ruleRepository,
    ) {
    }

    /**
     * The rules the owner's filters make, not saved: what `build()` would write.
     *
     * @return list<array{name: string, label: ?string, markRead: bool, trash: bool, match: string, conditions: list<array{field: string, operator: string, value: string}>, origins: list<array{source: string, name: string, address: ?string}>}>
     */
    public function plan(UserEntityInterface $owner): array
    {
        $groups = [];

        /** @var MailFilter $filter */
        foreach ($this->filterRepository->findBy(['owner' => $owner, 'enabled' => true], ['source' => 'ASC', 'position' => 'ASC']) as $filter) {
            $folder = null;
            $markRead = false;
            $trash = false;

            foreach ($filter->getActions() as $action) {
                match ($action['type']) {
                    'Move to folder', 'Copy to folder' => $folder ??= $action['folder'],
                    'Mark read' => $markRead = true,
                    'Delete' => $trash = true,
                    default => null,
                };
            }

            // A folder labels what a filter files into it as it labels the mails found in it — one label for one
            // folder —, and filing into a trash throws away.
            $label = null === $folder ? null : MailFolderLabelHelper::labelOf($folder);
            $trash = $trash || (null !== $folder && MailFolderLabelHelper::isDiscarded($folder));

            if (null === $label && ! $markRead && ! $trash) {
                continue;
            }

            $conditions = $filter->getConditions();
            $alone = MailFilter::MATCH_ALL === $filter->getMatch() && count($conditions) > 1;
            $key = implode('|', [$trash ? 'trash' : '', $label ?? '', $markRead ? 'read' : '', $alone ? $filter->getId() : '']);

            $groups[$key] ??= [
                'name' => $alone ? $filter->getName() : ($trash ? self::NAME_TRASH : ($label ?? self::NAME_READ)),
                'label' => $trash ? null : $label,
                'markRead' => $markRead,
                'trash' => $trash,
                'match' => $alone ? MailRule::MATCH_ALL : MailRule::MATCH_ANY,
                'conditions' => [],
                'origins' => [],
            ];

            foreach ($conditions as $condition) {
                // A row left empty in the filter's editor asks nothing.
                if ('' === trim($condition['value'])) {
                    continue;
                }

                $groups[$key]['conditions'][$condition['field'].'|'.$condition['operator'].'|'.mb_strtolower($condition['value'])] = $condition;
            }

            $groups[$key]['origins'][] = ['source' => $filter->getSource(), 'name' => $filter->getName(), 'address' => $filter->getAddress()];
        }

        $rules = array_map(static function (array $group): array {
            $group['conditions'] = array_values($group['conditions']);

            return $group;
        }, array_values($groups));

        // The trash first, then what only marks read, then the labels by path.
        usort($rules, static fn (array $a, array $b): int => [! $a['trash'], null !== $a['label'], $a['label'] ?? '', $a['name']]
            <=> [! $b['trash'], null !== $b['label'], $b['label'] ?? '', $b['name']]);

        return $rules;
    }

    /**
     * The rules made from filters, made again; their labels added when missing.
     *
     * @return list<MailRule>
     */
    public function build(UserEntityInterface $owner): array
    {
        $this->ruleRepository->deleteOfOrigin($owner, MailRule::ORIGIN_FILTERS);
        $labels = [];

        foreach ($this->labelRepository->findOfOwner($owner) as $label) {
            $labels[$label->getPath()] = $label;
        }

        $rules = [];
        $position = 0;

        foreach ($this->plan($owner) as $planned) {
            $label = null;

            if (null !== $planned['label']) {
                $label = $labels[$planned['label']] ??= $this->createLabel($owner, $planned['label']);
            }

            $rule = $this->ruleRepository->createNewMailRule(
                $owner,
                $planned['name'],
                ++$position,
                $planned['match'],
                $planned['conditions'],
                $label,
                $planned['markRead'],
                $planned['trash'],
                MailRule::ORIGIN_FILTERS,
            );
            $rule->setOrigins($planned['origins']);
            $this->entityManager->persist($rule);
            $rules[] = $rule;
        }

        $this->entityManager->flush();

        return $rules;
    }

    private function createLabel(UserEntityInterface $owner, string $path): MailLabel
    {
        $label = $this->labelRepository->createNewMailLabel($owner, $path);
        $this->entityManager->persist($label);

        return $label;
    }
}
