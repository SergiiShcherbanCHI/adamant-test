<?php

namespace App\Service;

use App\Entity\ActLine;
use App\Entity\Estimate;
use App\Entity\EstimateLine;
use App\Entity\WorkConfirmation;
use Doctrine\ORM\EntityManagerInterface;

readonly class WorkAvailabilityService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return array<int, array{
     *     estimate_line_id: int|null,
     *     description: string,
     *     unit: string,
     *     unit_price: string,
     *     planned_qty: string,
     *     confirmed_qty: string,
     *     reserved_qty: string,
     *     available_qty: string,
     *     over_plan_qty: string
     * }>
     */
    public function getForEstimate(int $estimateId): array
    {
        $estimate = $this->entityManager
            ->getRepository(Estimate::class)
            ->find($estimateId);

        if (!$estimate) {
            throw new \InvalidArgumentException('Estimate not found.');
        }

        $estimateLines = $this->entityManager
            ->getRepository(EstimateLine::class)
            ->findBy(
                ['estimate' => $estimate],
                ['position' => 'ASC']
            );

        $confirmed = $this->getConfirmedQuantities();
        $reserved = $this->getReservedQuantities();

        $result = [];

        foreach ($estimateLines as $line) {
            $lineId = $line->getId();

            $plannedQty = $this->toMilliUnits($line->getPlannedQty());
            $confirmedQty = $this->toMilliUnits(
                $confirmed[$lineId] ?? '0.000'
            );
            $reservedQty = $this->toMilliUnits(
                $reserved[$lineId] ?? '0.000'
            );

            $availableQty = max(0, $confirmedQty - $reservedQty);
            $overPlanQty = max(0, $confirmedQty - $plannedQty);

            $result[] = [
                'estimate_line_id' => $lineId,
                'description' => $line->getDescription(),
                'unit' => $line->getUnit(),
                'unit_price' => $line->getUnitPrice(),
                'planned_qty' => $this->fromMilliUnits($plannedQty),
                'confirmed_qty' => $this->fromMilliUnits($confirmedQty),
                'reserved_qty' => $this->fromMilliUnits($reservedQty),
                'available_qty' => $this->fromMilliUnits($availableQty),
                'over_plan_qty' => $this->fromMilliUnits($overPlanQty),
            ];
        }

        return $result;
    }

    /**
     * @return array<int, string>
     */
    private function getConfirmedQuantities(): array
    {
        $rows = $this->entityManager
            ->createQueryBuilder()
            ->select(
                'IDENTITY(confirmation.estimateLine) AS line_id',
                'SUM(confirmation.qty) AS total_qty'
            )
            ->from(WorkConfirmation::class, 'confirmation')
            ->join('confirmation.proposal', 'proposal')
            ->where('proposal.status = :status')
            ->setParameter('status', 'confirmed')
            ->groupBy('confirmation.estimateLine')
            ->getQuery()
            ->getArrayResult();

        return $this->mapQuantities($rows);
    }

    /**
     * @return array<int, string>
     */
    private function getReservedQuantities(): array
    {
        $rows = $this->entityManager
            ->createQueryBuilder()
            ->select(
                'IDENTITY(line.estimateLine) AS line_id',
                'SUM(line.qty) AS total_qty'
            )
            ->from(ActLine::class, 'line')
            ->join('line.act', 'act')
            ->where('act.status IN (:statuses)')
            ->setParameter('statuses', ['draft', 'sent', 'approved'])
            ->groupBy('line.estimateLine')
            ->getQuery()
            ->getArrayResult();

        return $this->mapQuantities($rows);
    }

    /**
     * @param array<array{line_id: mixed, total_qty: mixed}> $rows
     *
     * @return array<int, string>
     */
    private function mapQuantities(array $rows): array
    {
        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row['line_id']] = (string) $row['total_qty'];
        }

        return $result;
    }

    private function toMilliUnits(string $value): int
    {
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');

        [$integer, $decimal] = array_pad(
            explode('.', $value, 2),
            2,
            ''
        );

        $units = ((int) $integer * 1000)
            + (int) str_pad(substr($decimal, 0, 3), 3, '0');

        return $negative ? -$units : $units;
    }

    private function fromMilliUnits(int $value): string
    {
        $negative = $value < 0;
        $value = abs($value);

        $result = sprintf(
            '%d.%03d',
            intdiv($value, 1000),
            $value % 1000
        );

        return $negative ? '-'.$result : $result;
    }
}
