<?php

namespace App\Service;

use App\Entity\Estimate;
use App\Entity\EstimateLine;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;

readonly class EstimateImportService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws Exception
     * @throws \Throwable
     */
    public function import(array $data): Estimate
    {
        if (
            empty($data['object'])
            || empty($data['lines'])
            || !isset($data['vat_rate'])
        ) {
            throw new \InvalidArgumentException('JSON structure is invalid.');
        }

        $estimate = new Estimate();

        $estimate
            ->setName($data['object'])
            ->setAddress('Не вказано')
            ->setArea('180.00')
            ->setVatRate((string) $data['vat_rate'])
            ->setCreatedAt(new \DateTimeImmutable());

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $this->entityManager->persist($estimate);

            foreach ($data['lines'] as $index => $lineData) {
                if (
                    !isset(
                        $lineData['name'],
                        $lineData['unit'],
                        $lineData['qty'],
                        $lineData['price']
                    )
                ) {
                    throw new \RuntimeException(sprintf('Invalid estimate line at index %d.', $index));
                }

                $line = new EstimateLine();

                $line
                    ->setEstimate($estimate)
                    ->setDescription($lineData['name'])
                    ->setUnit($lineData['unit'])
                    ->setPlannedQty(
                        number_format((float) $lineData['qty'], 3, '.', '')
                    )
                    ->setUnitPrice((string) $lineData['price'])
                    ->setPosition((int) ($lineData['id'] ?? $index + 1));

                $this->entityManager->persist($line);
            }

            $this->entityManager->flush();
            $connection->commit();

            return $estimate;
        } catch (\Throwable $exception) {
            $connection->rollBack();
            $this->entityManager->clear();

            throw $exception;
        }
    }
}
