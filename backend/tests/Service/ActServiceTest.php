<?php

namespace App\Tests\Service;

use App\Entity\Act;
use App\Entity\ChatMessage;
use App\Entity\Estimate;
use App\Entity\EstimateLine;
use App\Entity\ExtractionRun;
use App\Entity\WorkConfirmation;
use App\Entity\WorkProposal;
use App\Service\ActService;
use App\Service\ActStatusService;
use App\Service\WorkAvailabilityService;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ActServiceTest extends KernelTestCase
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

	public function testCreatesActAndReservesConfirmedQuantity(): void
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
		$this->entityManager->flush();

		$actService = static::getContainer()->get(ActService::class);

		$act = $actService->create(
			$estimate->getId(),
			[
				[
					'estimate_line_id' => $line->getId(),
					'qty' => '6.000',
				],
			],
		);

		self::assertSame('draft', $act->getStatus());
		self::assertSame(1, $act->getNumber());
		self::assertSame('600.00', $act->getSubtotal());
		self::assertSame('120.00', $act->getVatAmount());
		self::assertSame('720.00', $act->getTotal());

		self::assertCount(1, $act->getLines());

		$actLine = $act->getLines()->first();

		self::assertSame('6.000', $actLine->getQty());
		self::assertSame('100.00', $actLine->getUnitPrice());
		self::assertSame('600.00', $actLine->getLineTotal());

		$availabilityService = static::getContainer()
			->get(WorkAvailabilityService::class);

		$availability = $availabilityService->getForEstimate($estimate->getId());

		self::assertSame('4.000', $availability[0]['available_qty']);
		self::assertSame('6.000', $availability[0]['reserved_qty']);
	}


	public function testCannotCreateActWithQuantityExceedingAvailableAmount(): void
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
		$this->entityManager->flush();

		$actService = static::getContainer()->get(ActService::class);

		try {
			$actService->create(
				$estimate->getId(),
				[
					[
						'estimate_line_id' => $line->getId(),
						'qty' => '11.000',
					],
				],
			);

			self::fail('Expected InvalidArgumentException was not thrown.');
		} catch (InvalidArgumentException $exception) {
			self::assertStringContainsString(
				'exceeds available quantity',
				$exception->getMessage()
			);
		}

		self::assertSame(
			0,
			$this->entityManager->getRepository(Act::class)
				->count(['estimate' => $estimate])
		);
	}


	/**
	 * @throws ORMException
	 */
	public function testActKeepsPriceSnapshotAfterEstimatePriceChanges(): void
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
			->setPlannedQty('10.000')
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
		$this->entityManager->flush();

		$act = static::getContainer()
			->get(ActService::class)
			->create(
				$estimate->getId(),
				[
					[
						'estimate_line_id' => $line->getId(),
						'qty' => '5.000',
					],
				],
			);

		$line->setUnitPrice('150.00');
		$this->entityManager->flush();

		$this->entityManager->refresh($act);

		$actLine = $act->getLines()->first();

		self::assertSame('100.00', $actLine->getUnitPrice());
		self::assertSame('500.00', $actLine->getLineTotal());
		self::assertSame('600.00', $act->getTotal());
		self::assertSame('150.00', $line->getUnitPrice());
	}


	public function testIncludesAdditionalWorkInSubtotalAndCalculatesVatOnce(): void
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
			->setPlannedQty('10.000')
			->setUnitPrice('100.00');

		$message = new ChatMessage()
			->setEstimate($estimate)
			->setContent('Additional plastering work')
			->setSentAt($now)
			->setCreatedAt($now);

		$run = new ExtractionRun()
			->setEstimate($estimate)
			->setStartedAt($now)
			->setStatus('succeeded');

		$estimateProposal = new WorkProposal();
		$estimateProposal
			->setChatMessage($message)
			->setExtractionRun($run)
			->setEstimateLine($line)
			->setWorkType('estimate')
			->setStatus('confirmed')
			->setProposedQty('5.000')
			->setCreatedAt($now);

		$estimateConfirmation = new WorkConfirmation();
		$estimateConfirmation
			->setProposal($estimateProposal)
			->setEstimateLine($line)
			->setDescription('Brickwork')
			->setUnit('m2')
			->setQty('5.000')
			->setConfirmedAt($now);

		$proposal = new WorkProposal()
			->setChatMessage($message)
			->setExtractionRun($run)
			->setWorkType('additional')
			->setStatus('confirmed')
			->setProposedQty('2.000')
			->setCreatedAt($now);

		$confirmation = new WorkConfirmation()
			->setProposal($proposal)
			->setDescription('Plastering')
			->setUnit('m2')
			->setQty('2.000')
			->setConfirmedAt($now);

		$this->entityManager->persist($estimate);
		$this->entityManager->persist($line);
		$this->entityManager->persist($message);
		$this->entityManager->persist($run);
		$this->entityManager->persist($proposal);
		$this->entityManager->persist($confirmation);
		$this->entityManager->persist($estimateProposal);
		$this->entityManager->persist($estimateConfirmation);
		$this->entityManager->flush();

		$act = static::getContainer()
			->get(ActService::class)
			->create(
				$estimate->getId(),
				[
					[
						'estimate_line_id' => $line->getId(),
						'qty' => '5.000',
					],
				],
				[
					[
						'id' => $confirmation->getId(),
						'unit_price' => '50.00',
					],
				],
			);

		self::assertSame('500.00', $act->getLines()->first()->getLineTotal());

		self::assertCount(1, $act->getAdditionalWorks());

		self::assertSame('600.00', $act->getSubtotal());
		self::assertSame('120.00', $act->getVatAmount());
		self::assertSame('720.00', $act->getTotal());
	}

	public function testCannotAddSameAdditionalWorkToTwoActiveActs(): void
	{
		$now = new DateTimeImmutable();

		$estimate = new Estimate()
			->setName('Test estimate')
			->setAddress('Test address')
			->setArea('100.00')
			->setVatRate('0.2000')
			->setCreatedAt($now);

		$message = new ChatMessage()
			->setEstimate($estimate)
			->setContent('Additional plastering work')
			->setSentAt($now)
			->setCreatedAt($now);

		$run = new ExtractionRun()
			->setEstimate($estimate)
			->setStartedAt($now)
			->setStatus('succeeded');

		$proposal = new WorkProposal()
			->setChatMessage($message)
			->setExtractionRun($run)
			->setWorkType('additional')
			->setStatus('confirmed')
			->setProposedQty('2.000')
			->setCreatedAt($now);

		$confirmation = new WorkConfirmation();
		$confirmation
			->setProposal($proposal)
			->setDescription('Plastering')
			->setUnit('m2')
			->setQty('2.000')
			->setConfirmedAt($now);

		$this->entityManager->persist($estimate);
		$this->entityManager->persist($message);
		$this->entityManager->persist($run);
		$this->entityManager->persist($proposal);
		$this->entityManager->persist($confirmation);
		$this->entityManager->flush();

		$actService = static::getContainer()->get(ActService::class);

		$additionalWorks = [
			[
				'id' => $confirmation->getId(),
				'unit_price' => '50.00',
			],
		];

		$firstAct = $actService->create(
			$estimate->getId(),
			[],
			$additionalWorks,
		);

		self::assertCount(1, $firstAct->getAdditionalWorks());

		try {
			$actService->create(
				$estimate->getId(),
				[],
				$additionalWorks,
			);

			self::fail('Expected exception was not thrown.');
		} catch (InvalidArgumentException $exception) {
			self::assertStringContainsString(
				'already included',
				$exception->getMessage(),
			);
		}

		$acts = $this->entityManager
			->getRepository(Act::class)
			->findBy(['estimate' => $estimate]);

		self::assertCount(1, $acts);
	}

	public function testCanReuseAdditionalWorkAfterActCancellation(): void
	{
		$now = new DateTimeImmutable();

		$estimate = new Estimate()
			->setName('Test estimate')
			->setAddress('Test address')
			->setArea('100.00')
			->setVatRate('0.2000')
			->setCreatedAt($now);

		$message = new ChatMessage()
			->setEstimate($estimate)
			->setContent('Additional plastering work')
			->setSentAt($now)
			->setCreatedAt($now);

		$run = new ExtractionRun()
			->setEstimate($estimate)
			->setStartedAt($now)
			->setStatus('succeeded');

		$proposal = new WorkProposal()
			->setChatMessage($message)
			->setExtractionRun($run)
			->setWorkType('additional')
			->setStatus('confirmed')
			->setProposedQty('2.000')
			->setCreatedAt($now);

		$confirmation = new WorkConfirmation();
		$confirmation
			->setProposal($proposal)
			->setDescription('Plastering')
			->setUnit('m2')
			->setQty('2.000')
			->setConfirmedAt($now);

		$this->entityManager->persist($estimate);
		$this->entityManager->persist($message);
		$this->entityManager->persist($run);
		$this->entityManager->persist($proposal);
		$this->entityManager->persist($confirmation);
		$this->entityManager->flush();

		$actService = static::getContainer()->get(ActService::class);
		$statusService = static::getContainer()->get(ActStatusService::class);

		$additionalWorks = [
			[
				'id' => $confirmation->getId(),
				'unit_price' => '50.00',
			],
		];

		$firstAct = $actService->create(
			$estimate->getId(),
			[],
			$additionalWorks,
		);

		$statusService->cancel($firstAct->getId());

		self::assertSame('cancelled', $firstAct->getStatus());

		$secondAct = $actService->create(
			$estimate->getId(),
			[],
			$additionalWorks,
		);

		self::assertSame('draft', $secondAct->getStatus());
		self::assertNotSame($firstAct->getNumber(), $secondAct->getNumber());
		self::assertCount(1, $secondAct->getAdditionalWorks());
	}
}
