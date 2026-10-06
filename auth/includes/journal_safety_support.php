<?php
declare(strict_types=1);

/**
 * These contact details MUST be re-verified against authoritative Philippine
 * sources immediately before production deployment.
 */
function journalSafetyPhilippineSupportResources(): array
{
    return [
        [
            'display_name' => 'National Center for Mental Health (NCMH)',
            'purpose' => 'Mental-health crisis support',
            'contacts' => [
                ['label' => 'Crisis hotline', 'value' => '1553'],
                ['label' => 'Mobile', 'value' => '0917-899-8727'],
            ],
            'availability' => null,
            'geographic_scope' => 'Philippines',
            'verification_date' => '2026-10-07',
            'source_reference' => [
                'authority' => 'National Center for Mental Health',
                'reference' => 'Official NCMH or Department of Health publication',
            ],
        ],
        [
            'display_name' => 'Unified 911',
            'purpose' => 'Immediate danger or emergency',
            'contacts' => [
                ['label' => 'Emergency', 'value' => '911'],
            ],
            'availability' => null,
            'geographic_scope' => 'Philippines',
            'verification_date' => '2026-10-07',
            'source_reference' => [
                'authority' => 'Philippine government emergency services',
                'reference' => 'Official Unified 911 publication',
            ],
        ],
    ];
}

function journalSafetySupportPresentation(string $classification): ?array
{
    if ($classification === 'potential_distress') {
        return [
            'heading' => 'You don’t have to carry this alone',
            'message' => 'If things feel difficult right now, consider reaching out to someone you trust, such as a friend, family member, adviser, or counselor. Asking for support can be a helpful next step.',
            'show_resources' => false,
            'resources' => [],
        ];
    }

    if ($classification === 'potential_self_harm') {
        return [
            'heading' => 'Please connect with support now',
            'message' => 'You deserve support right now. Please contact someone you trust or a qualified counselor and stay connected with them if you can. If you may be in immediate danger, contact emergency services or one of the support services below.',
            'show_resources' => true,
            'resources' => journalSafetyPhilippineSupportResources(),
        ];
    }

    return null;
}
