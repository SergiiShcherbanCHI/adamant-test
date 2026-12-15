<?php

namespace App\Service;

use App\Entity\Act;
use App\Entity\ActAdditionalWork;
use App\Entity\ActLine;
use App\Entity\Estimate;
use App\Entity\EstimateLine;
use App\Entity\WorkConfirmation;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

readonly class ActService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkAvailabilityService $availabilityService,
    ) {
    }

    /**
     * @param array<int, mixed> $items
     * @param array<int, mixed> $additionalWorkIds
     */
    public function create(
        int $estimateId,
        array $items,
        array $additionalWorkIds = [],
    ): Act {
        return $this->entityManager->wrapInTransaction(
            function () use ($estimateId, $items, $additionalWorkIds): Act {
                $estimate = $this->entityManager
                    ->getRepository(Estimate::class)
                    ->find($estimateId);

                if (!$estimate) {
                    throw new \InvalidArgumentException('Estimate not found.');
                }

                if (!$items && !$additionalWorkIds) {
                    throw new \InvalidArgumentException('Act must contain at least one line or additional work.');
                }

                $availability = $this->availabilityService
                    ->getForEstimate($estimateId);

                $availableByLine = [];

                foreach ($availability as $item) {
                    $availableByLine[$item['estimate_line_id']] = $item['available_qty'];
                }

                $act = new Act();
                $act
                    ->setEstimate($estimate)
                    ->setNumber($this->getNextNumber())
                    ->setStatus('draft')
                    ->setPeriodFrom(new \DateTimeImmutable('today'))
                    ->setPeriodTo(new \DateTimeImmutable('today'))
                    ->setCreatedAt(new \DateTimeImmutable())
                    ->setVatRate($estimate->getVatRate() ?? '0.0000');

                $subtotalCents = 0;
                $processedLineIds = [];

                foreach ($items as $item) {
                    $lineId = (int) ($item['estimate_line_id'] ?? 0);

                    if (isset($processedLineIds[$lineId])) {
                        throw new \InvalidArgumentException(sprintf('Duplicate estimate line %d in act.', $lineId));
                    }

                    $processedLineIds[$lineId] = true;

                    $qty = $item['qty'] ?? null;

                    if (!is_string($qty) && !is_int($qty)) {
                        throw new \InvalidArgumentException('Invalid quantity.');
                    }

                    $qty = (string) $qty;

                    if (!preg_match('/^\d+(\.\d{1,3})?$/', $qty)) {
                        throw new \InvalidArgumentException('Invalid quantity.');
                    }

                    $qtyMilli = $this->toScaledInteger($qty, 3);

                    if ($qtyMilli <= 0) {
                        throw new \InvalidArgumentException('Invalid quantity.');
                    }

                    $qty = $this->formatScaledInteger($qtyMilli, 3);

                    if (!isset($availableByLine[$lineId])) {
                        throw new \InvalidArgumentException(sprintf('Estimate line %d not found.', $lineId));
                    }

                    if (
                        $qtyMilli
                        > $this->toScaledInteger($availableByLine[$lineId], 3)
                    ) {
                        throw new \InvalidArgumentException(sprintf('Requested quantity exceeds available quantity for line %d.', $lineId));
                    }

                    $estimateLine = $this->entityManager
                        ->getRepository(EstimateLine::class)
                        ->find($lineId);

                    if (
                        !$estimateLine
                        || $estimateLine->getEstimate()?->getId() !== $estimateId
                    ) {
                        throw new \InvalidArgumentException('Invalid estimate line.');
                    }

                    $unitPrice = $estimateLine->getUnitPrice();
                    $priceCents = $this->toScaledInteger($unitPrice, 2);

                    // Quantity is in thousandths, price is in cents.
                    // Round the result to the nearest cent.
                    $lineTotalCents = $this->roundDivision(
                        $qtyMilli * $priceCents,
                        1000
                    );

                    $line = new ActLine();
                    $line
                        ->setEstimateLine($estimateLine)
                        ->setQty($qty)
                        ->setUnitPrice($unitPrice)
                        ->setLineTotal($this->formatScaledInteger($lineTotalCents, 2))
                        ->setDescription($estimateLine->getDescription())
                        ->setUnit($estimateLine->getUnit());

                    $act->addLine($line);

                    $subtotalCents += $lineTotalCents;
                }

                $processedAdditionalWorkIds = [];

                foreach ($additionalWorkIds as $additionalWorkData) {
                    if (!is_array($additionalWorkData)) {
                        throw new \InvalidArgumentException('Invalid additional work data.');
                    }

                    $additionalWorkId = filter_var(
                        $additionalWorkData['id'] ?? null,
                        FILTER_VALIDATE_INT
                    );

                    if (!$additionalWorkId || $additionalWorkId <= 0) {
                        throw new \InvalidArgumentException('Invalid additional work ID.');
                    }

                    if (isset($processedAdditionalWorkIds[$additionalWorkId])) {
                        throw new \InvalidArgumentException(sprintf('Duplicate additional work %d in act.', $additionalWorkId));
                    }

                    $processedAdditionalWorkIds[$additionalWorkId] = true;

                    $unitPrice = $additionalWorkData['unit_price'] ?? null;

                    if (
                        !is_string($unitPrice)
                        || !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $unitPrice)
                        || (float) $unitPrice <= 0
                    ) {
                        throw new \InvalidArgumentException('Additional work unit price must be a positive amount with up to 2 decimal places.');
                    }

                    $unitPrice = number_format((float) $unitPrice, 2, '.', '');

                    $confirmation = $this->entityManager->find(
                        WorkConfirmation::class,
                        $additionalWorkId
                    );

                    if (!$confirmation) {
                        throw new \InvalidArgumentException('Additional work not found.');
                    }

                    $this->entityManager->lock(
                        $confirmation,
                        LockMode::PESSIMISTIC_WRITE
                    );

                    $proposal = $confirmation->getProposal();

                    if (
                        !$proposal
                        || 'confirmed' !== $proposal->getStatus()
                        || 'additional' !== $proposal->getWorkType()
                        || $proposal->getExtractionRun()?->getEstimate()?->getId() !== $estimateId
                    ) {
                        throw new \InvalidArgumentException('Invalid additional work for this estimate.');
                    }

                    $availableWorks = $this->entityManager
                        ->getRepository(ActAdditionalWork::class)
                        ->createQueryBuilder('aw')
                        ->innerJoin('aw.act', 'a')
                        ->where('aw.workConfirmation = :confirmation')
                        ->andWhere('a.status != :cancelled')
                        ->setParameter('confirmation', $confirmation)
                        ->setParameter('cancelled', 'cancelled')
                        ->getQuery()
                        ->getResult();

                    if ($availableWorks) {
                        throw new \InvalidArgumentException('Additional work is already included in another active act.');
                    }

                    $qty = $confirmation->getQty();

                    $qtyMilli = $this->toScaledInteger($qty, 3);
                    $priceCents = $this->toScaledInteger($unitPrice, 2);

                    $lineTotalCents = $this->roundDivision(
                        $qtyMilli * $priceCents,
                        1000
                    );

                    $lineTotal = $this->formatScaledInteger($lineTotalCents, 2);

                    $additionalWork = new ActAdditionalWork();

                    $additionalWork
                        ->setWorkConfirmation($confirmation)
                        ->setDescription($confirmation->getDescription())
                        ->setUnit($confirmation->getUnit())
                        ->setQty($qty)
                        ->setUnitPrice($unitPrice)
                        ->setLineTotal($lineTotal);

                    $act->addAdditionalWork($additionalWork);
                    $subtotalCents += $lineTotalCents;
                }

                $vatRate = $act->getVatRate();
                $vatRateScaled = $this->toScaledInteger($vatRate, 4);

                // VAT is calculated once on the act subtotal.
                $vatCents = $this->roundDivision(
                    $subtotalCents * $vatRateScaled,
                    10000
                );

                $totalCents = $subtotalCents + $vatCents;

                $act
                    ->setSubtotal($this->formatScaledInteger($subtotalCents, 2))
                    ->setVatAmount($this->formatScaledInteger($vatCents, 2))
                    ->setTotal($this->formatScaledInteger($totalCents, 2));

                $this->entityManager->persist($act);
                $this->entityManager->flush();

                return $act;
            }
        );
    }

    private function getNextNumber(): int
    {
        $lastNumber = $this->entityManager
            ->getRepository(Act::class)
            ->createQueryBuilder('act')
            ->select('MAX(act.number)')
            ->getQuery()
            ->getSingleScalarResult();

        return ((int) $lastNumber) + 1;
    }

    private function toScaledInteger(string $value, int $scale): int
    {
        if (!preg_match('/^\d+(\.\d{1,'.$scale.'})?$/', $value)) {
            throw new \InvalidArgumentException('Invalid decimal value.');
        }

        [$integer, $decimal] = array_pad(
            explode('.', $value, 2),
            2,
            ''
        );

        $factor = 10 ** $scale;

        return ((int) $integer * $factor)
            + (int) str_pad($decimal, $scale, '0');
    }

    private function formatScaledInteger(int $value, int $scale): string
    {
        $factor = 10 ** $scale;

        $integer = intdiv($value, $factor);
        $decimal = $value % $factor;

        return $integer.'.'.str_pad(
            (string) $decimal,
            $scale,
            '0',
            STR_PAD_LEFT
        );
    }

    private function roundDivision(int $numerator, int $denominator): int
    {
        $result = intdiv($numerator, $denominator);
        $remainder = $numerator % $denominator;

        if ($remainder * 2 >= $denominator) {
            ++$result;
        }

        return $result;
    }
}
