<?php

declare(strict_types=1);

namespace Wexample\SymfonyMailClient\Tests\Unit\Service;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Uid\Uuid;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyMailClient\Entity\MailLabel;
use Wexample\SymfonyMailClient\Entity\MailMessage;
use Wexample\SymfonyMailClient\Entity\MailMessageLabel;
use Wexample\SymfonyMailClient\Entity\MailRule;
use Wexample\SymfonyMailClient\Repository\MailLabelRepository;
use Wexample\SymfonyMailClient\Repository\MailMessageLabelRepository;
use Wexample\SymfonyMailClient\Repository\MailRuleRepository;
use Wexample\SymfonyMailClient\Service\MailSortService;
use Wexample\SymfonyMailClient\Tests\Unit\Fixtures\TestUser;

/**
 * The sort of one mail found in the folder `PERSO/SANTE`: what it asks of
 * the entity manager and of the base, in the order it asks it.
 */
class MailSortServiceTest extends TestCase
{
    /** @var list<string> What was asked, in order: `flush`, and `stamp` for a mail written as sorted */
    private array $asked = [];

    /** @var list<object> */
    private array $persisted = [];

    public function testAMailIsStampedSortedOnceItsLabelsAreSaved(): void
    {
        $owner = new TestUser();

        $this->service($owner, [new MailLabel($owner, 'PERSO/SANTE')])->sort($owner);

        $this->assertCount(1, array_filter($this->persisted, static fn (object $entity): bool => $entity instanceof MailMessageLabel));
        $this->assertSame(['flush', 'stamp'], $this->asked);
    }

    public function testAMailWhoseLabelsCouldNotBeSavedIsLeftToTheNextSort(): void
    {
        $owner = new TestUser();
        $service = $this->service($owner, [new MailLabel($owner, 'PERSO/SANTE')], new RuntimeException('The base refused what was waiting.'));

        try {
            $service->sort($owner);
            $this->fail('What stopped the flush is raised to whoever asked.');
        } catch (RuntimeException $exception) {
            $this->assertSame('The base refused what was waiting.', $exception->getMessage());
        }

        // Not stamped: the sort of the mails not sorted yet picks it up again.
        $this->assertNotContains('stamp', $this->asked);
    }

    public function testALabelIsMadeForTheOwnerTheEntityManagerHolds(): void
    {
        // The owner as the entity manager holds it, and the instance of it a command kept from before an import's clear().
        $held = new TestUser();
        $letGo = new TestUser();
        $letGo->setId($held->getId());

        $this->service($held)->sort($letGo);

        $labels = array_values(array_filter($this->persisted, static fn (object $entity): bool => $entity instanceof MailLabel));
        $this->assertCount(1, $labels);
        $this->assertSame('PERSO/SANTE', $labels[0]->getPath());
        // Made for the instance let go, the label would be refused when saved.
        $this->assertSame($held, $labels[0]->getOwner());
    }

    /**
     * A sort whose base holds one mail of the owner, not sorted yet.
     *
     * @param UserEntityInterface $owner The owner as the entity manager holds it
     * @param list<MailLabel> $labels The labels the owner already has
     * @param RuntimeException|null $refusal What a flush throws; none, it goes through
     */
    private function service(UserEntityInterface $owner, array $labels = [], ?RuntimeException $refusal = null): MailSortService
    {
        $id = (string) Uuid::v7();
        $chunks = [[['id' => $id, 'subject' => 'Analyses', 'mail_from' => '{"email":"labo@example.org","name":"Labo"}', 'mail_to' => '[]', 'cc' => '[]', 'text' => 'Vos résultats.']]];

        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturnCallback(static function (string $sql) use (&$chunks, $id): array {
            return match (true) {
                str_contains($sql, 'FROM mail_message WHERE') => array_shift($chunks) ?? [],
                str_contains($sql, 'FROM mail_message_location') => [['message_id' => $id, 'path' => 'PERSO/SANTE', 'address' => 'archive:master']],
                default => [],
            };
        });
        $connection->method('executeStatement')->willReturnCallback(function (string $sql): int {
            if (str_contains($sql, 'SET sorted_at')) {
                $this->asked[] = 'stamp';
            }

            return 1;
        });

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->method('getReference')->willReturnCallback(function (string $class, Uuid $id) use ($owner, &$labels): object {
            return match ($class) {
                MailMessage::class => new MailMessage($owner, 'mid:analyses@example.org'),
                MailLabel::class => array_find($labels, static fn (MailLabel $label): bool => $label->getId()->equals($id)),
                default => $owner,
            };
        });
        $entityManager->method('persist')->willReturnCallback(function (object $entity) use (&$labels): void {
            $this->persisted[] = $entity;

            if ($entity instanceof MailLabel) {
                $labels[] = $entity;
            }
        });
        $entityManager->method('flush')->willReturnCallback(function () use ($refusal): void {
            $this->asked[] = 'flush';

            if (null !== $refusal) {
                throw $refusal;
            }
        });

        $ruleRepository = $this->createStub(MailRuleRepository::class);
        $ruleRepository->method('findOfOwner')->willReturn([]);

        $labelRepository = $this->createStub(MailLabelRepository::class);
        $labelRepository->method('findOfOwner')->willReturn($labels);
        $labelRepository->method('createNewMailLabel')->willReturnCallback(
            static fn (UserEntityInterface $owner, string $path): MailLabel => new MailLabel($owner, $path)
        );

        $messageLabelRepository = $this->createStub(MailMessageLabelRepository::class);
        $messageLabelRepository->method('createNewMailMessageLabel')->willReturnCallback(
            static fn (MailMessage $message, MailLabel $label, string $origin, ?MailRule $rule = null): MailMessageLabel => new MailMessageLabel($message, $label, $origin, $rule)
        );

        return new MailSortService($entityManager, $ruleRepository, $labelRepository, $messageLabelRepository);
    }
}
