<?php

return [
    'frontend' => [
        'koh/semantic-delivery-channel-detection' => [
            'target' => Koh\SemanticDelivery\Presentation\Middleware\ChannelDetectionMiddleware::class,
            'before' => [
                'typo3/cms-frontend/page-resolver',
            ],
            'after' => [
                'typo3/cms-frontend/authentication',
                'typo3/cms-frontend/site',
            ],
        ],
        'koh/semantic-delivery-distribution-feed' => [
            'target' => Koh\SemanticDelivery\Presentation\Middleware\DistributionFeedMiddleware::class,
            'before' => [
                'typo3/cms-frontend/page-resolver',
            ],
            'after' => [
                'typo3/cms-frontend/site',
            ],
        ],
        // Outside koh/structured-content's Markdown answer, which it completes.
        'koh/semantic-delivery-markdown-headers' => [
            'target' => Koh\SemanticDelivery\Presentation\Middleware\MarkdownHeadersMiddleware::class,
            'before' => [
                'koh/structured-content-markdown-negotiation',
                'typo3/cms-frontend/content-length-headers',
            ],
            'after' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ],
    ],
];
