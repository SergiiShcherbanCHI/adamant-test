<?php

namespace App\Service;

use App\Entity\ChatMessage;
use App\Entity\Estimate;
use App\Entity\TeamMember;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;

readonly class MessageImportService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param array<int, mixed> $messages
     *
     * @return array{
     * imported: int,
     * skipped: int,
     * total: int
     * }
     *
     * @throws \DateInvalidTimeZoneException
     * @throws \DateMalformedStringException
     * @throws \Throwable
     * @throws Exception
     */
    public function import(Estimate $estimate, array $messages): array
    {
        if (!array_is_list($messages)) {
            throw new \InvalidArgumentException('Invalid messages JSON structure.');
        }

        $connection = $this->entityManager->getConnection();

        $imported = 0;
        $skipped = 0;

        $connection->beginTransaction();

        try {
            $teamMembers = [];

            $roles = [
                'petro' => 'foreman',
                'ivan' => 'worker',
                'oleksandr' => 'engineer',
                'olena' => 'customer',
            ];

            foreach ($messages as $index => $messageData) {
                if (
                    !is_array($messageData)
                    || empty($messageData['id'])
                    || empty($messageData['author'])
                    || empty($messageData['sent_at'])
                    || !isset($messageData['text'])
                ) {
                    throw new \RuntimeException(sprintf('Invalid message at index %d.', $index));
                }

                $author = $messageData['author'];

                if (!isset($teamMembers[$author])) {
                    $member = $this->entityManager
                        ->getRepository(TeamMember::class)
                        ->findOneBy([
                            'estimate' => $estimate,
                            'name' => $author,
                        ]);

                    if (null === $member) {
                        $member = new TeamMember();

                        $member
                            ->setEstimate($estimate)
                            ->setName($author);

                        $this->entityManager->persist($member);
                    }

                    $member->setRole($roles[$author] ?? 'participant');

                    $teamMembers[$author] = $member;
                }

                $existingMessage = $this->entityManager
                    ->getRepository(ChatMessage::class)
                    ->findOneBy([
                        'estimate' => $estimate,
                        'externalId' => $messageData['id'],
                    ]);

                if (null !== $existingMessage) {
                    ++$skipped;
                    continue;
                }

                $sentAt = new \DateTimeImmutable($messageData['sent_at']);

                $sentAt = $sentAt->setTimezone(
                    new \DateTimeZone('UTC')
                );

                $fingerprint = hash(
                    'sha256',
                    $author."\0"
                    .$sentAt->format('Y-m-d H:i:s')."\0"
                    .$messageData['text']
                );

                $message = new ChatMessage();

                $message
                    ->setEstimate($estimate)
                    ->setTeamMember($teamMembers[$author])
                    ->setExternalId($messageData['id'])
                    ->setFingerprint($fingerprint)
                    ->setContent($messageData['text'])
                    ->setSentAt($sentAt)
                    ->setRawPayload($messageData)
                    ->setCreatedAt(
                        new \DateTimeImmutable(
                            'now',
                            new \DateTimeZone('UTC')
                        )
                    );

                $this->entityManager->persist($message);

                ++$imported;
            }

            $this->entityManager->flush();
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            $this->entityManager->clear();

            throw $exception;
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'total' => count($messages),
        ];
    }
}
