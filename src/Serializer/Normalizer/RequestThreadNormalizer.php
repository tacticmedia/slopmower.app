<?php

declare(strict_types=1);

namespace App\Serializer\Normalizer;

use App\Application\Query\RequestThreadView;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * An item of lists.schema.json#/$defs/RequestThreadPage: the RequestSummary, then the thread fields of a full request.
 */
final class RequestThreadNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        \assert($data instanceof RequestThreadView);

        $summary = $this->normalizer->normalize($data->summary, $format, $context);
        $details = $this->normalizer->normalize([
            'thread' => $data->thread,
            'pullRequests' => $data->pullRequests,
            'allowedActions' => $data->allowedActions,
        ], $format, $context);
        \assert(\is_array($summary) && \is_array($details));

        return [...$summary, ...$details];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof RequestThreadView;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [RequestThreadView::class => true];
    }
}
