<?php

namespace App\Tests\Service;

use App\Entity\Act;
use App\Entity\Estimate;
use App\Service\ActStatusService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ActStatusServiceTest extends KernelTestCase
{
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		self::bootKernel();

		$this->entityManager = static::getContainer()
			->get(EntityManagerInterface::class);

		$this->entityManager->beginTransaction();
	}

	protected function tearDown(): void
	{
		if ($this->entityManager->getConnection()->isTransactionActive()) {
			$this->entityManager->rollback();
		}

		parent::tearDown();
	}

	public function testCanSendAndApproveAct(): void
	{
		$act = $this->createAct();

		$service = static::getContainer()->get(ActStatusService::class);

		$service->send($act->getId());

		self::assertSame('sent', $act->getStatus());
		self::assertInstanceOf(DateTimeImmutable::class, $act->getSentAt());

		$service->approve($act->getId());

		self::assertSame('approved', $act->getStatus());
		self::assertInstanceOf(DateTimeImmutable::class, $act->getApprovedAt());
	}

	public function testCannotCancelApprovedAct(): void
	{
		$act = $this->createAct();

		$service = static::getContainer()->get(ActStatusService::class);

		$service->send($act->getId());
		$service->approve($act->getId());

		try {
			$service->cancel($act->getId());
			self::fail('Expected exception was not thrown.');
		} catch (InvalidArgumentException $exception) {
			self::assertSame(
				'Only draft or sent acts can be cancelled.',
				$exception->getMessage(),
			);
		}

		self::assertSame('approved', $act->getStatus());
	}

	private function createAct(): Act
	{
		$now = new DateTimeImmutable();

		$estimate = new Estimate()
			->setName('Test estimate')
			->setAddress('Test address')
			->setArea('100.00')
			->setVatRate('0.2000')
			->setCreatedAt($now);

		$maxNumber = $this->entityManager
			->createQuery(
				'SELECT MAX(a.number) FROM App\Entity\Act a'
			)
			->getSingleScalarResult();
		$nextNumber = ((int) $maxNumber) + 1;

		$act = new Act();
		$act
			->setEstimate($estimate)
			->setNumber($nextNumber)
			->setStatus('draft')
			->setPeriodFrom($now)
			->setPeriodTo($now)
			->setSubtotal('0.00')
			->setVatRate('0.2000')
			->setVatAmount('0.00')
			->setTotal('0.00')
			->setCreatedAt($now);

		$this->entityManager->persist($estimate);
		$this->entityManager->persist($act);
		$this->entityManager->flush();

		return $act;
	}

	public function testRejectsInvalidStatusTransitions(): void
	{
		$service = static::getContainer()->get(ActStatusService::class);
		$draftAct = $this->createAct();

		try {
			$service->approve($draftAct->getId());
			self::fail('Expected exception was not thrown.');
		} catch (InvalidArgumentException $exception) {
			self::assertSame(
				'Only sent acts can be approved.',
				$exception->getMessage(),
			);
		}

		self::assertSame('draft', $draftAct->getStatus());

		$sentAct = $this->createAct();
		$service->send($sentAct->getId());

		try {
			$service->send($sentAct->getId());
			self::fail('Expected exception was not thrown.');
		} catch (InvalidArgumentException $exception) {
			self::assertSame(
				'Only draft acts can be sent.',
				$exception->getMessage(),
			);
		}

		self::assertSame('sent', $sentAct->getStatus());
	}
}