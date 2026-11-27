<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Model\Digest;

/**
 * The fixed copy of a digest in one language.
 *
 * $subject and $intro are patterns: see DigestComposer for the placeholders.
 * The topic* strings replace their namesakes in a topic edition and may use
 * {topic} in addition.
 */
final readonly class DigestLabels
{
    public function __construct(
        public string $subject,
        public string $kicker,
        public string $headline,
        public string $intro,
        public string $readMore,
        public string $reason,
        public string $unsubscribe,
        public string $viewInBrowser,
        public string $imprint,
        public string $privacy,
        public string $topicSubject = '',
        public string $topicKicker = '',
        public string $topicIntro = '',
        public string $topicReason = '',
    ) {}
}
