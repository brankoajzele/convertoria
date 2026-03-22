<?php

declare(strict_types=1);

namespace App\Controller;

use App\DTO\SubmitConversionJobRequest;
use App\Enum\ConversionJobStatus;
use App\Response\ConversionJobResponseFactory;
use App\Service\JobStatusService;
use App\Service\JobSubmissionService;
use App\Storage\FileStorageInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/v1/conversion-jobs')]
final class ConversionJobController extends AbstractController
{
    public function __construct(
        private readonly JobSubmissionService $jobSubmissionService,
        private readonly JobStatusService $jobStatusService,
        private readonly ConversionJobResponseFactory $responseFactory,
        private readonly FileStorageInterface $fileStorage,
        private readonly ValidatorInterface $validator,
    ) {
    }

    #[Route('', name: 'conversion_job_submit', methods: ['POST'])]
    public function submit(Request $request): JsonResponse
    {
        $payload = new SubmitConversionJobRequest(
            (string) $request->request->get('outputFormat', ''),
            $request->files->get('file'),
        );

        $violations = $this->validator->validate($payload);
        if ($violations->count() > 0) {
            return $this->validationErrorResponse($violations);
        }

        try {
            $job = $this->jobSubmissionService->submit($payload->file, $payload->outputFormat);
        } catch (\InvalidArgumentException $exception) {
            return $this->errorResponse($exception->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json(
            $this->responseFactory->createSubmission($job),
            Response::HTTP_ACCEPTED,
        );
    }

    #[Route('', name: 'conversion_job_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $jobs = \array_map(
            fn ($job) => $this->responseFactory->createDetails($job),
            $this->jobStatusService->listLatest(),
        );

        return $this->json(['items' => $jobs]);
    }

    #[Route('/{id}', name: 'conversion_job_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $job = $this->jobStatusService->find($id);
        if ($job === null) {
            return $this->errorResponse('Conversion job not found.', Response::HTTP_NOT_FOUND);
        }

        return $this->json($this->responseFactory->createDetails($job));
    }

    #[Route('/{id}/download', name: 'conversion_job_download', methods: ['GET'])]
    public function download(string $id): Response
    {
        $job = $this->jobStatusService->find($id);
        if ($job === null) {
            return $this->errorResponse('Conversion job not found.', Response::HTTP_NOT_FOUND);
        }

        if ($job->getStatus() !== ConversionJobStatus::Completed || $job->getStoredOutputPath() === null) {
            return $this->errorResponse('Conversion job is not completed yet.', Response::HTTP_CONFLICT);
        }

        if (!$this->fileStorage->fileExists($job->getStoredOutputPath())) {
            return $this->errorResponse('Converted file is missing from storage.', Response::HTTP_NOT_FOUND);
        }

        $response = new BinaryFileResponse($this->fileStorage->resolvePath($job->getStoredOutputPath()));
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $job->buildDownloadFilename());
        $response->headers->set('Content-Type', $job->getOutputFormat()->mimeType());

        return $response;
    }

    private function validationErrorResponse(ConstraintViolationListInterface $violations): JsonResponse
    {
        $errors = [];
        foreach ($violations as $violation) {
            $errors[] = [
                'field' => $violation->getPropertyPath(),
                'message' => $violation->getMessage(),
            ];
        }

        return $this->json(
            [
                'message' => 'Validation failed.',
                'errors' => $errors,
            ],
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }

    private function errorResponse(string $message, int $status): JsonResponse
    {
        return $this->json(['message' => $message], $status);
    }
}
