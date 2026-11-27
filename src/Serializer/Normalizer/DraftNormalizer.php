<?php

declare(strict_types=1);

namespace App\Serializer\Normalizer;

use App\Domain\Event\Codec\AnchorCodec;
use App\Entity\Draft;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * draft.schema.json.
 */
final class DraftNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    public function __construct(private readonly RequestSummaryNormalizer $requestSummaries)
    {
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        \assert($data instanceof Draft);
        $anchor = $data->getAnchor();
        $request = $data->getRequest();

        $normalized = $this->normalizer->normalize([
            'id' => $data->getId(),
            'reviewId' => $data->getReview()->getId(),
            'kind' => $data->getKind(),
            'anchor' => null === $anchor ? null : AnchorCodec::encode($anchor),
            'requestId' => $request?->getId(),
            'requestSummary' => null === $request ? null : $this->requestSummaries->summary($request->getState()),
            'title' => $data->getTitle(),
            'body' => $data->getBody(),
            'requireApproval' => $data->requiresApproval(),
            'type' => $data->getType(),
            'group' => $data->getGroup(),
            'createdAt' => $data->getCreatedAt(),
            'updatedAt' => $data->getUpdatedAt(),
        ], $format, $context);
        \assert(\is_array($normalized));

        return $normalized;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Draft;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [Draft::class => true];
    }
}
