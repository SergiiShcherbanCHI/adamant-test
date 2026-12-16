<?php

namespace App\Tests\Service;

use App\Entity\Act;
use App\Entity\ActLine;
use App\Entity\ChatMessage;
use App\Entity\Estimate;
use App\Entity\EstimateLine;
use App\Entity\ExtractionRun;
use App\Entity\WorkConfirmation;
use App\Entity\WorkProposal;
use App\Service\WorkAvailabilityService;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class WorkAvailabilityServiceTest extends KernelTestCase
{
	private EntityManagerInterface $entityManager;

	/**
	 * @throws Exception
	 */
	protected function setUp(): void
	{
		self::bootKernel();

		$this->entityManager = static::getContainer()
			->get(EntityManagerInterface::class);

		$this->entityManager->getConnection()->beginTransaction();
	}

	/**
	 * @throws Exception
	 */
	protected function tearDown(): void
	{
		if ($this->entityManager->getConnection()->isTransactionActive()) {
			$this->entityManager->getConnection()->rollBack();
		}

		parent::tearDown();
	}

	public function testCalculatesConfirmedReservedAndAvailableQuantities(): void
	{
		$now = new DateTimeImmutable();

		$estimate = new Estimate()
			->setName('Test estimate')
			->setAddress('Test address')
			->setArea('100.00')
			->setVatRate('0.2000')
			->setCreatedAt($now);

		$line = new EstimateLine()
			->setEstimate($estimate)
			->setDescription('Brickwork')
			->setUnit('m2')
			->setPlannedQty('8.000')
			->setUnitPrice('100.00');

		$message = new ChatMessage()
			->setEstimate($estimate)
			->setContent('Completed 10 square meters')
			->setSentAt($now)
			->setCreatedAt($now);

		$run = new ExtractionRun()
			->setEstimate($estimate)
			->setStartedAt($now)
			->setStatus('succeeded');

		$proposal = new WorkProposal()
			->setChatMessage($message)
			->setExtractionRun($run)
			->setEstimateLine($line)
			->setWorkType('estimate')
			->setStatus('confirmed')
			->setProposedQty('10.000')
			->setCreatedAt($now);

		$confirmation = new WorkConfirmation()
			->setProposal($proposal)
			->setEstimateLine($line)
			->setDescription('Brickwork')
			->setUnit('m2')
			->setQty('10.000')
			->setConfirmedAt($now);

		$this->entityManager->persist($estimate);
		$this->entityManager->persist($line);
		$this->entityManager->persist($message);
		$this->entityManager->persist($run);
		$this->entityManager->persist($proposal);
		$this->entityManager->persist($confirmation);

		$this->createAct($estimate, $line, 1, 'draft', '3.000', $now);
		$this->createAct($estimate, $line, 2, 'sent', '2.000', $now);
		$this->createAct($estimate, $line, 3, 'approved', '1.000', $now);
		$this->createAct($estimate, $line, 4, 'cancelled', '4.000', $now);

		$this->entityManager->flush();
		$this->entityManager->clear();

		$service = static::getContainer()->get(WorkAvailabilityService::class);

		$result = $service->getForEstimate($estimate->getId());

		self::assertCount(1, $result);
		self::assertSame('8.000', $result[0]['planned_qty']);
		self::assertSame('10.000', $result[0]['confirmed_qty']);
		self::assertSame('6.000', $result[0]['reserved_qty']);
		self::assertSame('4.000', $result[0]['available_qty']);
		self::assertSame('2.000', $result[0]['over_plan_qty']);
	}

	private function createAct(
		Estimate $estimate,
		EstimateLine $line,
		int $number,
		string $status,
		string $qty,
		DateTimeImmutable $now,
	): void {
		$act = new Act()
			->setEstimate($estimate)
			->setNumber($number)
			->setStatus($status)
			->setPeriodFrom($now)
			->setPeriodTo($now)
			->setCreatedAt($now);

		$actLine = new ActLine()
			->setEstimateLine($line)
			->setQty($qty)
			->setUnitPrice('100.00')
			->setLineTotal((string) ((float) $qty * 100))
			->setDescription('Brickwork')
			->setUnit('m2');

		$act->addLine($actLine);

		$this->entityManager->persist($act);
	}
}
