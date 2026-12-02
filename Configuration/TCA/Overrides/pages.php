<?php

declare(strict_types=1);

defined('TYPO3') or exit;

TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTCAcolumns('pages', [
    'tx_semanticdelivery_channels' => [
        'label' => 'LLL:EXT:semantic_delivery/Resources/Private/Language/locallang.xlf:pages.channels',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectCheckBox',
            'items' => [
                ['label' => 'Website', 'value' => 'website'],
                ['label' => 'AI Agent', 'value' => 'ai-agent'],
                ['label' => 'Voice', 'value' => 'voice'],
                ['label' => 'Social Media', 'value' => 'social-media'],
            ],
            'default' => '',
        ],
    ],
    'tx_semanticdelivery_targets' => [
        'label' => 'LLL:EXT:semantic_delivery/Resources/Private/Language/locallang.xlf:pages.targets',
        'description' => 'LLL:EXT:semantic_delivery/Resources/Private/Language/locallang.xlf:pages.targets.description',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectCheckBox',
            'items' => Koh\SemanticDelivery\Application\Configuration\DistributionTargets::tcaItems(),
            'default' => '',
        ],
    ],
    'tx_semanticdelivery_gbp_summary' => [
        'label' => 'LLL:EXT:semantic_delivery/Resources/Private/Language/locallang.xlf:pages.gbp_summary',
        'description' => 'LLL:EXT:semantic_delivery/Resources/Private/Language/locallang.xlf:pages.gbp_summary.description',
        'config' => [
            'type' => 'text',
            'rows' => 6,
            'cols' => 50,
            'max' => 1500,
            'default' => '',
        ],
    ],
]);

TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addToAllTCAtypes(
    'pages',
    '--div--;LLL:EXT:semantic_delivery/Resources/Private/Language/locallang.xlf:pages.tab,tx_semanticdelivery_channels,tx_semanticdelivery_targets,tx_semanticdelivery_gbp_summary',
);
