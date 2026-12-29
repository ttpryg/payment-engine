<?php

declare(strict_types=1);

namespace Ttpryg\PaymentEngine\Application\Service;

use DateTimeImmutable;
use PDO;
use Psr\EventDispatcher\EventDispatcherInterface;
use Ttpryg\PaymentEngine\Application\DTO\CreatePaymentRequest;
use Ttpryg\PaymentEngine\Concerns\ManagesTransactions;
use Ttpryg\PaymentEngine\Domain\Entity\Payment;
use Ttpryg\PaymentEngine\Domain\Entity\PaymentAttempt;
use Ttpryg\PaymentEngine\Domain\Entity\PaymentHistory;
use Ttpryg\PaymentEngine\Domain\Enum\AttemptStatus;
use Ttpryg\PaymentEngine\Domain\Enum\PaymentHistoryAction;
use Ttpryg\PaymentEngine\Domain\Enum\PaymentStatus;
use Ttpryg\PaymentEngine\Domain\Event\PaymentCreatedEvent;
use Ttpryg\PaymentEngine\Domain\Exception\PaymentNotFoundException;
use Ttpryg\PaymentEngine\Domain\Repository\PaymentAttemptRepositoryInterface;
use Ttpryg\PaymentEngine\Domain\Repository\PaymentHistoryRepositoryInterface;
use Ttpryg\PaymentEngine\Domain\Repository\PaymentRepositoryInterface;
use Ttpryg\PaymentEngine\Domain\ValueObject\PaymentNumber;
use Ttpryg\PaymentEngine\Domain\ValueObject\Ulid;
use Ttpryg\PaymentEngine\Infrastructure\Gateway\GatewayManager;

class PaymentService
{
    use ManagesTransactions;

    public function __construct(
        private readonly PaymentRepositoryInterface $paymentRepository,
        private readonly PaymentAttemptRepositoryInterface $paymentAttemptRepository,
        private readonly PaymentHistoryRepositoryInterface $paymentHistoryRepository,
        private readonly ?GatewayManager $gatewayManager = null,
        private readonly ?PaymentStatusService $paymentStatusService = null,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
        private readonly ?PDO $pdo = null
    ) {}

    public function createPayment(CreatePaymentRequest $request): Payment
    {
        $resolvedNumber = $request->paymentNumber ?? (string) PaymentNumber::generate();
        $resolvedId = $request->id ?? Ulid::generate(Payment::DEFAULT_ID_PREFIX);

        $payment = new Payment(
            id: $resolvedId,
            paymentNumber: $resolvedNumber,
            payable: $request->payable,
            payer: $request->payer,
            method: $request->method,
            gatewayProvider: $request->gatewayProvider,
            status: PaymentStatus::PENDING,
            amount: $request->amount,
            fee: $request->fee,
            expiresAt: $request->expiresAt,
            metadata: $request->metadata
        );

        $attempt = null;
        if ($this->gatewayManager instanceof GatewayManager && $this->gatewayManager->has($request->gatewayProvider)) {
            $gateway = $this->gatewayManager->get($request->gatewayProvider);
            $response = $gateway->createTransaction($payment);

            $attempt = new PaymentAttempt(
                id: Ulid::generate(PaymentAttempt::DEFAULT_ID_PREFIX),
                paymentId: $payment->id,
                gatewayProvider: $request->gatewayProvider,
                transactionReference: $response->transactionReference,
                status: $response->isSuccessful ? AttemptStatus::PENDING : AttemptStatus::FAILED,
                amount: $payment->totalAmount,
                rawRequest: ['gateway' => $request->gatewayProvider],
                rawResponse: $response->rawResponse
            );

            if ($response->metadata !== null) {
                $payment->metadata = array_merge($payment->metadata ?? [], $response->metadata);
            }
            if ($response->redirectUrl !== null) {
                $payment->metadata['redirect_url'] = $response->redirectUrl;
            }
            if ($response->paymentCode !== null) {
                $payment->metadata['payment_code'] = $response->paymentCode;
            }
        }

        $paymentHistory = new PaymentHistory(
            id: Ulid::generate(PaymentHistory::DEFAULT_ID_PREFIX),
            paymentId: $payment->id,
            action: PaymentHistoryAction::PAYMENT_CREATED,
            toStatus: PaymentStatus::PENDING,
            actorType: $request->actorType,
            actorId: $request->actorId,
            note: "Payment created for payable {$request->payable->type}:{$request->payable->id}",
            metadata: ['gateway_provider' => $request->gatewayProvider]
        );

        $this->runInTransaction($this->pdo, function () use ($payment, $attempt, $paymentHistory): void {
            $this->paymentRepository->save($payment);
            if ($attempt instanceof PaymentAttempt) {
                $this->paymentAttemptRepository->save($attempt);
            }
            $this->paymentHistoryRepository->save($paymentHistory);
        });

        if ($this->eventDispatcher instanceof EventDispatcherInterface) {
            $this->eventDispatcher->dispatch(new PaymentCreatedEvent($payment));
        }

        return $payment;
    }

    public function getPayment(string $id): ?Payment
    {
        return $this->paymentRepository->findById($id);
    }

    public function getPaymentByNumber(string $paymentNumber): ?Payment
    {
        return $this->paymentRepository->findByPaymentNumber($paymentNumber);
    }

    /**
     * @return Payment[]
     */
    public function getPaymentsByPayable(string $type, string $id): array
    {
        return $this->paymentRepository->findByPayable($type, $id);
    }

    /**
     * @return Payment[]
     */
    public function getPaymentsByPayer(string $type, string $id): array
    {
        return $this->paymentRepository->findByPayer($type, $id);
    }

    public function cancelPayment(string $paymentId, ?string $actorType = null, ?string $actorId = null, ?string $reason = null): Payment
    {
        if ($this->paymentStatusService instanceof PaymentStatusService) {
            return $this->paymentStatusService->cancel($paymentId, $reason, $actorType, $actorId);
        }

        $payment = $this->paymentRepository->findById($paymentId);
        if (! $payment instanceof Payment) {
            throw PaymentNotFoundException::forId($paymentId);
        }

        $fromStatus = $payment->status;
        $payment->status = PaymentStatus::CANCELLED;
        $payment->updatedAt = new DateTimeImmutable;
        $this->paymentRepository->save($payment);

        $paymentHistory = new PaymentHistory(
            id: Ulid::generate(PaymentHistory::DEFAULT_ID_PREFIX),
            paymentId: $payment->id,
            action: PaymentHistoryAction::STATUS_CHANGED,
            fromStatus: $fromStatus,
            toStatus: PaymentStatus::CANCELLED,
            actorType: $actorType,
            actorId: $actorId,
            note: $reason
        );
        $this->paymentHistoryRepository->save($paymentHistory);

        return $payment;
    }
}
