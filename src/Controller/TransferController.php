<?php

namespace App\Controller;

use App\Dto\TransferRequest;
use App\Exception\TransferException;
use App\Service\SecurityService;
use App\Service\TransferService;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/v1')]
class TransferController extends AbstractController
{
    public function __construct(
        private TransferService $transferService,
        private CacheItemPoolInterface $idempotencyCache,
        private SecurityService $securityService,
        private SerializerInterface $serializer,
        private ValidatorInterface $validator
    ) {
    }

    #[Route('/transfers', name: 'api_transfer', methods: ['POST'])]
    public function transfer(Request $request): JsonResponse
    {
        $timestamp = $request->headers->get('X-Timestamp');
        $signature = $request->headers->get('X-Signature');
        $idempotencyKey = $request->headers->get('Idempotency-Key');

        if (!$timestamp || !$signature) {
            throw new AccessDeniedHttpException('Missing security headers.');
        }

        if (!$this->securityService->verifyTimestamp((int) $timestamp)) {
            throw new AccessDeniedHttpException('Request expired.');
        }

        $content = $request->getContent();
        if (!$this->securityService->verifySignature($content, (int) $timestamp, $signature)) {
            throw new AccessDeniedHttpException('Invalid signature.');
        }

        try {
            $decryptedContent = $this->securityService->decrypt($content);
        } catch (\Exception $e) {
            throw new BadRequestHttpException('Invalid payload.');
        }

        /** @var TransferRequest $transferRequest */
        $transferRequest = $this->serializer->deserialize($decryptedContent, TransferRequest::class, 'json');
        
        $violations = $this->validator->validate($transferRequest);
        if (count($violations) > 0) {
            return new JsonResponse(['errors' => (string) $violations], Response::HTTP_BAD_REQUEST);
        }

        if ($idempotencyKey) {
            $cacheItem = $this->idempotencyCache->getItem('idemp_' . $idempotencyKey);
            if ($cacheItem->isHit()) {
                return new JsonResponse($cacheItem->get(), Response::HTTP_OK);
            }
        }

        try {
            $transfer = $this->transferService->transfer(
                Uuid::fromString($transferRequest->fromAccountId),
                Uuid::fromString($transferRequest->toAccountId),
                $transferRequest->amount,
                $transferRequest->currency
            );

            $responseData = [
                'id' => $transfer->getId()->toRfc4122(),
                'status' => 'success',
                'amount' => $transfer->getAmount(),
                'currency' => $transfer->getCurrency(),
                'created_at' => $transfer->getCreatedAt()->format(\DateTimeInterface::ATOM),
            ];

            if ($idempotencyKey && isset($cacheItem)) {
                $cacheItem->set($responseData);
                $cacheItem->expiresAfter(3600);
                $this->idempotencyCache->save($cacheItem);
            }

            return new JsonResponse($responseData, Response::HTTP_CREATED);

        } catch (TransferException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }
}
